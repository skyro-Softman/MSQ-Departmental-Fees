<?php

namespace App\Services;

use App\Models\Student;
use App\Support\Phone;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\IOFactory;

class StudentImportService
{
    public const REQUIRED = ['reg_no', 'full_name', 'level', 'phone'];

    private const ALIASES = [
        'reg_no' => ['reg_no', 'regno', 'reg_number', 'registration_no', 'registration_number', 'matric_no', 'matric_number'],
        'full_name' => ['full_name', 'fullname', 'name', 'student_name'],
        'level' => ['level', 'class'],
        'phone' => ['phone', 'phone_number', 'phone_no', 'mobile', 'telephone'],
        'email' => ['email', 'email_address'],
    ];

    /**
     * Read a CSV or XLSX file and validate it row by row. Nothing is written to the database.
     *
     * @return array{total:int, valid:array<int,array>, errors:array<int,array>}
     *
     * @throws InvalidArgumentException when a required column is missing (whole file rejected)
     */
    public function parse(string $path, string $extension): array
    {
        $reader = IOFactory::createReader(strtolower($extension) === 'csv' ? 'Csv' : 'Xlsx');
        $reader->setReadDataOnly(true);

        $matrix = $reader->load($path)->getActiveSheet()->toArray(null, true, false, false);
        $header = array_shift($matrix) ?? [];

        $map = $this->mapColumns($header);
        $missing = array_diff(self::REQUIRED, array_keys($map));

        if ($missing) {
            throw new InvalidArgumentException('Missing required column(s): '.implode(', ', $missing).'.');
        }

        $rows = [];
        foreach ($matrix as $i => $cells) {
            $row = [];
            foreach (self::ALIASES as $field => $_) {
                $row[$field] = isset($map[$field]) ? $this->cell($cells[$map[$field]] ?? null) : '';
            }

            if (implode('', $row) === '') {
                continue; // blank line
            }

            $rows[$i + 2] = $row; // spreadsheet row number: header is row 1
        }

        return $this->validateRows($rows);
    }

    /** Keep a parsed result on disk so the admin can review it and confirm. Returns a token. */
    public function stash(array $result, int $adminId): string
    {
        $token = bin2hex(random_bytes(20));

        Storage::disk('local')->put(
            "imports/{$token}.json",
            json_encode($result + ['admin_id' => $adminId], JSON_THROW_ON_ERROR),
        );

        return $token;
    }

    /** Load a stashed result. Null if the token is malformed, unknown, or belongs to another admin. */
    public function recall(string $token, int $adminId): ?array
    {
        if (! preg_match('/^[a-f0-9]{40}$/', $token)) {
            return null; // also blocks path tricks
        }

        $path = "imports/{$token}.json";

        if (! Storage::disk('local')->exists($path)) {
            return null;
        }

        $data = json_decode(Storage::disk('local')->get($path), true);

        return ($data['admin_id'] ?? null) === $adminId ? $data : null;
    }

    public function discard(string $token): void
    {
        if (preg_match('/^[a-f0-9]{40}$/', $token)) {
            Storage::disk('local')->delete("imports/{$token}.json");
        }
    }

    /**
     * Insert the valid rows. Existing reg numbers (or emails) are skipped, never overwritten.
     *
     * @return array{0:int,1:int} [inserted, skipped]
     */
    public function commit(array $validRows): array
    {
        $now = now();
        $inserted = 0;

        foreach (array_chunk($validRows, 200) as $chunk) {
            $inserted += Student::insertOrIgnore(array_map(fn (array $r) => [
                'reg_no' => $r['reg_no'],
                'full_name' => $r['full_name'],
                'level' => $r['level'],
                'phone' => $r['phone'],
                'email' => $r['email'] !== '' ? $r['email'] : null,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ], $chunk));
        }

        return [$inserted, count($validRows) - $inserted];
    }

    // ---------------------------------------------------------------------------------------

    private function validateRows(array $rows): array
    {
        $existingRegNos = $this->existing('reg_no', array_column($rows, 'reg_no'), true);
        $existingEmails = $this->existing('email', array_filter(array_column($rows, 'email')), false);

        $seenRegNos = [];
        $seenEmails = [];
        $valid = [];
        $errors = [];

        foreach ($rows as $rowNo => $row) {
            $messages = [];

            $regNo = Student::normalizeRegNo($row['reg_no']);
            $name = trim(preg_replace('/\s+/', ' ', $row['full_name']));
            $level = $this->normalizeLevel($row['level']);
            $phone = Phone::normalize($row['phone']);
            $email = strtolower(trim($row['email']));

            if ($regNo === '') {
                $messages[] = 'Reg. no. is missing';
            } elseif (! preg_match(config('fees.reg_no_pattern'), $regNo)) {
                $messages[] = 'Reg. no. format is not valid';
            } elseif (isset($seenRegNos[$regNo])) {
                $messages[] = 'Duplicate reg. no. in file';
            } elseif (isset($existingRegNos[$regNo])) {
                $messages[] = 'Already in the student list (not overwritten)';
            }

            if ($name === '') {
                $messages[] = 'Full name is missing';
            } elseif (mb_strlen($name) > 150) {
                $messages[] = 'Full name is too long';
            }

            if (trim($row['level']) === '') {
                $messages[] = 'Level is missing';
            } elseif ($level === null) {
                $messages[] = 'Level must be ND I, ND II, HND I or HND II';
            }

            if (trim($row['phone']) === '') {
                $messages[] = 'Phone number is missing';
            } elseif ($phone === null) {
                $messages[] = 'Phone number is not a valid Nigerian mobile number';
            }

            if ($email !== '') {
                if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
                    $messages[] = 'Email is not valid';
                } elseif (isset($seenEmails[$email]) || isset($existingEmails[$email])) {
                    $messages[] = 'Email is already used by another student';
                }
            }

            if ($regNo !== '') {
                $seenRegNos[$regNo] = true; // first occurrence wins, later ones are flagged
            }

            if ($messages) {
                $errors[] = [
                    'row' => $rowNo,
                    'reg_no' => $regNo,
                    'full_name' => $name,
                    'level' => trim($row['level']),
                    'phone' => trim($row['phone']),
                    'message' => implode('; ', $messages),
                ];

                continue;
            }

            if ($email !== '') {
                $seenEmails[$email] = true;
            }

            $valid[] = [
                'row' => $rowNo,
                'reg_no' => $regNo,
                'full_name' => $name,
                'level' => $level,
                'phone' => $phone,
                'email' => $email,
            ];
        }

        return ['total' => count($rows), 'valid' => $valid, 'errors' => $errors];
    }

    /** @return array<string,true> */
    private function existing(string $column, array $values, bool $isRegNo): array
    {
        $values = array_values(array_unique(array_filter(array_map(
            fn ($v) => $isRegNo ? Student::normalizeRegNo($v) : strtolower(trim((string) $v)),
            $values,
        ))));

        $found = [];
        foreach (array_chunk($values, 500) as $chunk) {
            foreach (Student::whereIn($column, $chunk)->pluck($column) as $value) {
                $found[$value] = true;
            }
        }

        return $found;
    }

    /** @return array<string,int> canonical field => column index */
    private function mapColumns(array $header): array
    {
        $map = [];

        foreach ($header as $index => $title) {
            $key = strtolower(trim((string) $title, " \t\n\r\0\x0B\xEF\xBB\xBF"));
            $key = trim(preg_replace('/[^a-z0-9]+/', '_', $key), '_');

            foreach (self::ALIASES as $field => $aliases) {
                if (! isset($map[$field]) && in_array($key, $aliases, true)) {
                    $map[$field] = $index;
                }
            }
        }

        return $map;
    }

    /** Spreadsheet cells can come back as int/float; turn them into clean strings. */
    private function cell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_float($value) && floor($value) === $value) {
            return sprintf('%.0f', $value);
        }

        return trim((string) $value);
    }

    private function normalizeLevel(string $raw): ?string
    {
        $raw = strtoupper(trim($raw));

        if (! preg_match('/^(HND|ND)\s*-?\s*(II|I|2|1)$/', $raw, $m)) {
            return null;
        }

        return $m[1].' '.(in_array($m[2], ['II', '2'], true) ? 'II' : 'I');
    }
}
