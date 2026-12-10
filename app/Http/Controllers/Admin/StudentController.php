<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Student;
use App\Services\StudentImportService;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class StudentController extends Controller
{
    public function __construct(private StudentImportService $importer)
    {
    }

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $level = (string) $request->query('level');

        $students = Student::query()
            ->when($q !== '', fn ($query) => $query->where(function ($w) use ($q) {
                $like = '%'.addcslashes($q, '%_\\').'%';
                $w->where('reg_no', 'like', $like)->orWhere('full_name', 'like', $like);
            }))
            ->when(in_array($level, config('fees.levels'), true), fn ($query) => $query->where('level', $level))
            ->orderBy('reg_no')
            ->paginate(25)
            ->withQueryString();

        return view('admin.students.index', [
            'students' => $students,
            'q' => $q,
            'level' => $level,
            'levels' => config('fees.levels'),
        ]);
    }

    public function importForm()
    {
        return view('admin.students.import', ['preview' => null, 'token' => null]);
    }

    /** Step 1: validate the file and show the preview. Nothing is saved yet. */
    public function importPreview(Request $request)
    {
        $request->validate([
            'file' => [
                'required', 'file', 'max:2048',
                function (string $attribute, mixed $file, \Closure $fail) {
                    $ext = strtolower($file->getClientOriginalExtension());
                    if (! in_array($ext, ['csv', 'xlsx'], true)) {
                        $fail('Upload a .csv or .xlsx file.');
                    }
                },
            ],
        ]);

        $file = $request->file('file');

        try {
            $result = $this->importer->parse($file->getRealPath(), $file->getClientOriginalExtension());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['file' => 'That file could not be read. Check that it is a valid .csv or .xlsx file.']);
        }

        $token = $this->importer->stash($result, auth('admin')->id());

        return view('admin.students.import', [
            'preview' => $result,
            'token' => $token,
            'filename' => $file->getClientOriginalName(),
        ]);
    }

    /** Step 2: insert the valid rows. */
    public function importConfirm(Request $request): RedirectResponse
    {
        $token = (string) $request->input('token');
        $result = $this->importer->recall($token, auth('admin')->id());

        if (! $result) {
            return redirect()->route('admin.students.import')
                ->withErrors(['file' => 'That import has expired. Upload the file again.']);
        }

        [$inserted, $skipped] = $this->importer->commit($result['valid']);

        AuditLog::record('student_import', [
            'rows_checked' => $result['total'],
            'inserted' => $inserted,
            'rejected' => count($result['errors']),
            'skipped_at_insert' => $skipped,
        ]);

        $this->importer->discard($token);

        $message = "Imported {$inserted} student".($inserted === 1 ? '' : 's').'.';
        if ($result['errors']) {
            $message .= ' '.count($result['errors']).' row(s) were rejected.';
        }

        return redirect()->route('admin.students.index')->with('status', $message);
    }

    public function errorReport(Request $request, string $token): StreamedResponse
    {
        $result = $this->importer->recall($token, auth('admin')->id());
        abort_unless($result, 404);

        return response()->streamDownload(function () use ($result) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['row', 'reg_no', 'full_name', 'level', 'phone', 'problem']);
            foreach ($result['errors'] as $e) {
                fputcsv($out, [$e['row'], $e['reg_no'], $e['full_name'], $e['level'], $e['phone'], $e['message']]);
            }
            fclose($out);
        }, 'student-import-errors-'.Str::substr($token, 0, 8).'.csv', ['Content-Type' => 'text/csv']);
    }

    // ----------------------------------------------------------------- FR-08

    public function edit(Student $student)
    {
        return view('admin.students.edit', ['student' => $student, 'levels' => config('fees.levels')]);
    }

    public function update(Request $request, Student $student): RedirectResponse
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'level' => ['required', Rule::in(config('fees.levels'))],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:150', Rule::unique('students', 'email')->ignore($student->id)],
        ]);

        $phone = Phone::normalize($data['phone']);

        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => 'Enter a valid Nigerian mobile number, for example 08031234567.']);
        }

        $fields = ['full_name', 'level', 'phone', 'email'];
        $before = $student->only($fields);

        $student->update([
            'full_name' => trim(preg_replace('/\s+/', ' ', $data['full_name'])),
            'level' => $data['level'],
            'phone' => $phone,
            'email' => ($data['email'] ?? '') !== '' ? strtolower($data['email']) : null,
        ]);

        $after = $student->only($fields);

        if ($before !== $after) {
            AuditLog::record('student_updated', ['reg_no' => $student->reg_no, 'before' => $before, 'after' => $after]);
        }

        return redirect()->route('admin.students.index')->with('status', "{$student->reg_no} updated.");
    }

    public function toggle(Student $student): RedirectResponse
    {
        $student->update(['is_active' => ! $student->is_active]);

        AuditLog::record($student->is_active ? 'student_reactivated' : 'student_deactivated', ['reg_no' => $student->reg_no]);

        return back()->with('status', $student->is_active ? 'Student reactivated.' : 'Student deactivated. Their session ends on their next request.');
    }

    /** For a student who lost access to their email: they activate again with reg no + phone. */
    public function resetActivation(Student $student): RedirectResponse
    {
        abort_unless($student->isActivated(), 422, 'This student has not activated yet.');

        $student->forceFill([
            'password' => null,
            'activated_at' => null,
            'remember_token' => null,
        ])->save();

        AuditLog::record('student_activation_reset', ['reg_no' => $student->reg_no]);

        return back()->with('status', 'Activation reset. The student can activate again with their reg. no. and phone number.');
    }

    public function levelForm()
    {
        $levels = config('fees.levels');
        $counts = Student::selectRaw('level, count(*) as total')->groupBy('level')->pluck('total', 'level');

        return view('admin.students.levels', ['levels' => $levels, 'counts' => $counts]);
    }

    /** Start-of-session move, one step at a time. Do the highest level first so groups do not merge. */
    public function levelMove(Request $request): RedirectResponse
    {
        $levels = config('fees.levels');

        $data = $request->validate([
            'from' => ['required', Rule::in($levels)],
            'to' => ['required', Rule::in($levels), 'different:from'],
        ]);

        $moved = Student::where('level', $data['from'])->update(['level' => $data['to'], 'updated_at' => now()]);

        AuditLog::record('level_move', ['from' => $data['from'], 'to' => $data['to'], 'students' => $moved]);

        return back()->with('status', "Moved {$moved} student".($moved === 1 ? '' : 's')." from {$data['from']} to {$data['to']}.");
    }
}
