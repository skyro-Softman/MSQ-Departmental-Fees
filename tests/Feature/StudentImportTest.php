<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Body;
use App\Models\Student;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudentImportTest extends TestCase
{
    use RefreshDatabase;

    private Admin $super;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->super = Admin::where('role', 'super')->firstOrFail();
    }

    private function csv(): UploadedFile
    {
        $csv = "reg_no,full_name,level,phone\n"
            ."CST/ND/26/0001,Ibrahim Musa,ND I,08031111111\n"
            ."CST/ND/26/0002,Blessing Eze,ND I,08032222222\n"
            ."CST/ND/26/0002,Blessing Eze,ND I,08032222222\n"      // duplicate in file
            ."CST/HND/25/0031,Sadiq Bello,,08033333333\n"          // level missing
            ."CST/HND/25/0032,Ruth Adamu,HND I,8034444444\n";      // phone lost its zero

        return UploadedFile::fake()->createWithContent('students.csv', $csv);
    }

    public function test_preview_flags_bad_rows_and_confirm_imports_only_valid_ones(): void
    {
        $preview = $this->actingAs($this->super, 'admin')
            ->post('/admin/students/import', ['file' => $this->csv()]);

        $preview->assertOk();
        $result = $preview->viewData('preview');
        $this->assertCount(3, $result['valid']);
        $this->assertCount(2, $result['errors']);
        $this->assertSame(0, Student::count(), 'preview must not write students');

        $this->actingAs($this->super, 'admin')
            ->post('/admin/students/import/confirm', ['token' => $preview->viewData('token')])
            ->assertRedirect('/admin/students');

        $this->assertSame(3, Student::count());
        $this->assertSame('08034444444', Student::where('reg_no', 'CST/HND/25/0032')->value('phone'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'student_import', 'admin_id' => $this->super->id]);
    }

    public function test_existing_students_are_flagged_and_never_overwritten(): void
    {
        Student::create([
            'reg_no' => 'CST/ND/26/0001', 'full_name' => 'Original Name',
            'level' => 'ND II', 'phone' => '08039999999',
        ]);

        $preview = $this->actingAs($this->super, 'admin')
            ->post('/admin/students/import', ['file' => $this->csv()]);

        $this->assertCount(2, $preview->viewData('preview')['valid']);

        $this->actingAs($this->super, 'admin')
            ->post('/admin/students/import/confirm', ['token' => $preview->viewData('token')]);

        $this->assertSame('Original Name', Student::where('reg_no', 'CST/ND/26/0001')->value('full_name'));
    }

    public function test_file_missing_a_required_column_is_rejected_whole(): void
    {
        $file = UploadedFile::fake()->createWithContent('bad.csv', "reg_no,full_name,level\nCST/ND/26/0001,Ibrahim Musa,ND I\n");

        $this->actingAs($this->super, 'admin')
            ->post('/admin/students/import', ['file' => $file])
            ->assertSessionHasErrors('file');
    }

    public function test_other_file_types_are_refused(): void
    {
        $file = UploadedFile::fake()->createWithContent('payload.php', '<?php echo 1;');

        $this->actingAs($this->super, 'admin')
            ->post('/admin/students/import', ['file' => $file])
            ->assertSessionHasErrors('file');
    }

    public function test_another_admin_cannot_confirm_someone_elses_import(): void
    {
        $preview = $this->actingAs($this->super, 'admin')
            ->post('/admin/students/import', ['file' => $this->csv()]);

        $other = Admin::create([
            'name' => 'Second Super', 'email' => 'second@example.test',
            'password' => 'Passw0rd-long', 'role' => 'super',
        ]);

        $this->actingAs($other, 'admin')
            ->post('/admin/students/import/confirm', ['token' => $preview->viewData('token')])
            ->assertSessionHasErrors('file');

        $this->assertSame(0, Student::count());
    }

    public function test_body_admin_cannot_reach_student_management(): void
    {
        $bodyAdmin = Admin::create([
            'body_id' => Body::where('code', 'NACOS')->value('id'),
            'name' => 'NACOS Fin Sec', 'email' => 'finsec@example.test',
            'password' => 'Passw0rd-long', 'role' => 'body',
        ]);

        $this->actingAs($bodyAdmin, 'admin')->get('/admin/students')->assertForbidden();
        $this->actingAs($bodyAdmin, 'admin')->get('/admin/students/import')->assertForbidden();
        $this->actingAs($bodyAdmin, 'admin')->post('/admin/students/import/confirm', ['token' => 'x'])->assertForbidden();
    }

    public function test_guests_are_sent_to_the_right_login_page(): void
    {
        $this->get('/admin/students')->assertRedirect('/login');
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_successful_admin_login_is_audited_and_failed_login_is_not(): void
    {
        Admin::create([
            'name' => 'Known Password', 'email' => 'known@example.test',
            'password' => 'Passw0rd-long', 'role' => 'super',
        ]);

        $this->post('/login', ['login' => 'known@example.test', 'password' => 'wrong'])
            ->assertSessionHasErrors('login');
        $this->assertSame(0, AuditLog::where('action', 'login')->count());

        $this->post('/login', ['login' => 'known@example.test', 'password' => 'Passw0rd-long'])
            ->assertRedirect('/admin');
        $this->assertSame(1, AuditLog::where('action', 'login')->count());
    }
}
