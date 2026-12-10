<?php

namespace Database\Seeders;

use App\Models\AcademicSession;
use App\Models\Admin;
use App\Models\Body;
use App\Models\Fee;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $bodies = [
            [
                'code' => 'NACOS',
                'name' => 'Nigeria Association of Computer Science Students (NACOS)',
                'receipt_prefix' => 'NACOS',
                'address' => "Federal Polytechnic Idah, Chapter\nP.M.B 1037 Idah, Kogi State",
                'signatory_title' => 'Fin. Sec. Sign',
                'second_signatory_title' => 'President Sign',
                'subaccount' => 'ACCT_73q0sdyqnxbl042',
                'fee' => ['NACOS fee', 100000],
            ],
            [
                'code' => 'SOT',
                'name' => 'School of Technology Students Association',
                'receipt_prefix' => 'SOT',
                'address' => "The Federal Polytechnic, Idah\nP.M.B 1037 Idah, Kogi State",
                'signatory_title' => 'Authorized Signatory',
                'second_signatory_title' => null,
                'subaccount' => 'ACCT_cl2b1e1pjrfn8mz',
                'fee' => ['SOT fee', 50000],
            ],
            [
                'code' => 'JASE',
                'name' => 'Journal of Applied Science and The Environment (JASE)',
                'receipt_prefix' => 'JASE',
                'address' => "Dean's Office, School of Technology\nThe Federal Polytechnic,\nP.M.B. 1037,\nIdah, Kogi State, Nigeria.",
                'signatory_title' => "Receiver's Sign.",
                'second_signatory_title' => null,
                'subaccount' => 'ACCT_1sbppqdb5wvgq4y',
                'fee' => ['Journal (JASE)', 70000],
            ],
        ];

        foreach ($bodies as $row) {
            [$feeName, $amount] = $row['fee'];
            $subaccount = $row['subaccount'];
            unset($row['fee'], $row['subaccount']);

            // Re-runnable: never resets last_receipt_no on an existing body.
            $body = Body::updateOrCreate(['code' => $row['code']], $row);

            // Paystack test-mode subaccounts. Only filled in when empty, so a code changed
            // later on the Fees page is never overwritten by re-seeding.
            if (! $body->gateway_subaccount) {
                $body->update(['gateway_subaccount' => $subaccount]);
            }

            Fee::updateOrCreate(
                ['body_id' => $body->id, 'name' => $feeName],
                ['amount_kobo' => $amount, 'is_active' => true],
            );
        }

        AcademicSession::updateOrCreate(['name' => '2026/2027'], ['is_active' => true]);

        $cfg = config('fees.super_admin');
        $password = $cfg['password'] ?: Str::password(14, symbols: false);

        if (! Admin::where('email', $cfg['email'])->exists()) {
            Admin::create([
                'name' => $cfg['name'],
                'email' => strtolower($cfg['email']),
                'password' => $password,
                'role' => 'super',
                'body_id' => null,
            ]);

            if (! $cfg['password'] && $this->command) {
                $this->command->warn("Super admin created: {$cfg['email']} / {$password}  (change it after first login)");
            }
        }
    }
}
