<?php

namespace Tests\Feature;

use App\Models\Receipt;
use App\Services\ReceiptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Support\PaymentTestHelpers;
use Tests\TestCase;

/**
 * Logos and signature scans. These tests point the receipt code at a temporary folder, so they never
 * read, overwrite or delete the real images in storage/app/private/receipt-assets.
 */
class ReceiptAssetsTest extends TestCase
{
    use RefreshDatabase;
    use PaymentTestHelpers;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'fees-assets-test-'.uniqid();
        File::ensureDirectoryExists($this->dir);
        config(['fees.receipt_assets' => $this->dir]);

        $this->setUpPayments();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /** A small PNG with transparency, a different colour for every name so the tests can tell them apart. */
    private function asset(string $name, int $red): string
    {
        $im = imagecreatetruecolor(12, 8);
        imagealphablending($im, false);
        imagesavealpha($im, true);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 255, 255, 255, 127));
        imagefilledrectangle($im, 1, 1, 9, 5, imagecolorallocatealpha($im, $red, 40, 120, 0));

        $path = $this->dir.DIRECTORY_SEPARATOR."{$name}.png";
        imagepng($im, $path);

        return base64_encode(file_get_contents($path));
    }

    private function html(string $code): string
    {
        $this->payInFull($this->activatedStudent());

        return app(ReceiptService::class)->html(
            Receipt::whereHas('body', fn ($q) => $q->where('code', $code))->firstOrFail()
        );
    }

    public function test_the_receipt_code_reads_images_from_the_configured_folder(): void
    {
        $this->assertSame($this->dir, config('fees.receipt_assets'));
    }

    public function test_the_default_folder_is_outside_the_web_root(): void
    {
        $default = require base_path('config/fees.php');

        $this->assertStringNotContainsString(public_path(), $default['receipt_assets'], 'signature files must not be downloadable by URL');
    }

    public function test_the_default_folder_is_one_that_git_and_docker_ship(): void
    {
        $default = require base_path('config/fees.php');

        // storage/ is git-ignored (so the images never reach GitHub or Render) and is wiped on every Render deploy.
        $this->assertStringStartsWith(resource_path(), $default['receipt_assets']);
        $this->assertStringNotContainsString(storage_path(), $default['receipt_assets']);
    }

    public function test_without_images_the_logo_boxes_show_and_signature_space_is_blank(): void
    {
        $html = $this->html('NACOS');

        $this->assertSame(2, substr_count($html, '<div class="logo"'), 'two LOGO placeholders');
        $this->assertStringNotContainsString('data:image/png', $html);
    }

    public function test_nacos_uses_its_own_logo_crest_and_both_signatures(): void
    {
        $logo = $this->asset('logo-nacos', 10);
        $crest = $this->asset('logo-fpi-nacos', 20);
        $finSec = $this->asset('signature-nacos-1', 30);
        $president = $this->asset('signature-nacos-2', 40);
        $other = $this->asset('logo-sot', 50);

        $html = $this->html('NACOS');

        foreach ([$logo, $crest, $finSec, $president] as $image) {
            $this->assertStringContainsString($image, $html);
        }
        $this->assertStringNotContainsString($other, $html, 'another body\'s logo must not appear');
        $this->assertStringNotContainsString('<div class="logo"', $html, 'no placeholder once real logos exist');
    }

    public function test_sot_uses_its_own_stamp_crest_and_single_signature(): void
    {
        $stamp = $this->asset('logo-sot', 60);
        $crest = $this->asset('logo-fpi-sot', 70);
        $signature = $this->asset('signature-sot-1', 80);
        $nacosCrest = $this->asset('logo-fpi-nacos', 90);

        $html = $this->html('SOT');

        foreach ([$stamp, $crest, $signature] as $image) {
            $this->assertStringContainsString($image, $html);
        }
        $this->assertStringNotContainsString($nacosCrest, $html);
    }

    public function test_jase_has_no_logos_but_has_the_receivers_signature(): void
    {
        $this->asset('logo-jase', 100);       // even if someone drops these in, JASE shows none (paper original, Figure 15)
        $this->asset('logo-fpi', 110);
        $this->asset('logo-fpi-jase', 120);
        $signature = $this->asset('signature-jase-1', 130);

        $html = $this->html('JASE');

        $this->assertStringContainsString($signature, $html);
        $this->assertStringNotContainsString('<div class="logo"', $html, 'no LOGO placeholder on JASE');
        $this->assertSame(0, substr_count($html, 'style="height: 50pt"'), 'no logo images on JASE');
    }

    public function test_a_shared_crest_is_used_when_a_body_has_no_crest_of_its_own(): void
    {
        $shared = $this->asset('logo-fpi', 140);

        $this->assertStringContainsString($shared, $this->html('NACOS'));
    }

    public function test_a_missing_signature_leaves_the_receipt_intact(): void
    {
        $this->asset('signature-nacos-1', 30);               // the President's scan is not supplied

        $html = $this->html('NACOS');

        $this->assertStringContainsString('Fin. Sec. Sign', $html);
        $this->assertStringContainsString('President Sign', $html, 'the label stays, with blank space above it');
    }

    public function test_pdfs_with_transparent_png_images_render(): void
    {
        foreach (['logo-nacos', 'logo-fpi-nacos', 'signature-nacos-1', 'signature-nacos-2', 'logo-sot', 'logo-fpi-sot', 'signature-sot-1', 'signature-jase-1'] as $i => $name) {
            $this->asset($name, 20 + $i);
        }

        $this->payInFull($this->activatedStudent());

        foreach (Receipt::all() as $receipt) {
            $pdf = app(ReceiptService::class)->render($receipt);

            $this->assertStringStartsWith('%PDF', $pdf, $receipt->receipt_code);
        }
    }

    public function test_images_are_read_at_render_time_so_replacing_a_scan_takes_effect(): void
    {
        $this->payInFull($this->activatedStudent());
        $receipt = Receipt::whereHas('body', fn ($q) => $q->where('code', 'SOT'))->firstOrFail();

        $before = app(ReceiptService::class)->html($receipt);
        $new = $this->asset('signature-sot-1', 200);
        $after = app(ReceiptService::class)->html($receipt);

        $this->assertStringNotContainsString($new, $before);
        $this->assertStringContainsString($new, $after);
    }
}
