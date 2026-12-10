<?php

namespace App\Services;

use App\Models\Body;
use App\Models\Receipt;
use App\Support\AmountInWords;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReceiptService
{
    /** One template per body: resources/views/receipts/{code}.blade.php. */
    public function viewName(Body $body): string
    {
        $view = 'receipts.'.strtolower($body->code);

        return view()->exists($view) ? $view : 'receipts.nacos';
    }

    /** Everything a template needs, read from the database so a re-download is identical. */
    public function data(Receipt $receipt): array
    {
        $receipt->loadMissing('body', 'item.fee', 'item.payment.student', 'item.payment.session');

        $item = $receipt->item;
        $payment = $item->payment;
        $body = $receipt->body;
        $code = strtolower($body->code);
        $kobo = (int) $item->amount_kobo;               // the fee only: the gateway charge is never printed

        $signatures = [[
            'title' => $body->signatory_title,
            'name' => $body->signatory_name,
            'image' => $this->asset("signature-{$code}-1"),
        ]];

        if ($body->second_signatory_title) {
            $signatures[] = [
                'title' => $body->second_signatory_title,
                'name' => $body->second_signatory_name,
                'image' => $this->asset("signature-{$code}-2"),
            ];
        }

        $verifyUrl = route('verify.show', $receipt->verify_token);

        return [
            'receipt' => $receipt,
            'body' => $body,
            'student' => $payment->student,
            'fee' => $item->fee,
            'session' => $payment->session,
            'figures' => number_format(intdiv($kobo, 100)),
            'koboPart' => sprintf('%02d', $kobo % 100),
            'words' => AmountInWords::naira($kobo),
            'date' => ($payment->paid_at ?? $receipt->issued_at)->format('d-m-Y'),
            'verifyUrl' => $verifyUrl,
            'qr' => $this->qrDataUri($verifyUrl),
            'logo' => $this->asset("logo-{$code}"),
            'fpiLogo' => $this->asset("logo-fpi-{$code}") ?? $this->asset('logo-fpi'),
            'signatures' => $signatures,
        ];
    }

    public function html(Receipt $receipt): string
    {
        return view($this->viewName($receipt->loadMissing('body')->body), $this->data($receipt))->render();
    }

    public function render(Receipt $receipt): string
    {
        return Pdf::loadHTML($this->html($receipt))->setPaper('a5', 'landscape')->output();
    }

    /** Path of the stored PDF, building it first if it is missing. */
    public function ensurePdf(Receipt $receipt): string
    {
        $disk = Storage::disk('local');

        if ($receipt->pdf_path && $disk->exists($receipt->pdf_path)) {
            return $receipt->pdf_path;
        }

        $path = "receipts/{$receipt->receipt_code}.pdf";
        $disk->put($path, $this->render($receipt));
        $receipt->update(['pdf_path' => $path]);

        return $path;
    }

    public function download(Receipt $receipt): StreamedResponse
    {
        return Storage::disk('local')->download(
            $this->ensurePdf($receipt),
            $receipt->receipt_code.'.pdf',
            ['Content-Type' => 'application/pdf'],
        );
    }

    /** QR code (SVG data URI) for a receipt's public verification page. */
    public function qr(Receipt $receipt): string
    {
        return $this->qrDataUri(route('verify.show', $receipt->verify_token));
    }

    private function qrDataUri(string $url): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(180, 1), new SvgImageBackEnd())))->writeString($url);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /** Optional logos and signature scans from the receipt-assets folder (config/fees.php). Null when absent. */
    private function asset(string $name): ?string
    {
        $dir = rtrim((string) config('fees.receipt_assets'), '/\\');

        foreach (['png' => 'png', 'jpg' => 'jpeg', 'jpeg' => 'jpeg'] as $ext => $mime) {
            $path = $dir.DIRECTORY_SEPARATOR."{$name}.{$ext}";

            if (is_file($path)) {
                return "data:image/{$mime};base64,".base64_encode(file_get_contents($path));
            }
        }

        return null;
    }
}
