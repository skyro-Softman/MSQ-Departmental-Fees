<?php

namespace App\Services;

use App\Models\AcademicSession;
use App\Models\Admin;
use App\Models\Fee;
use App\Models\PaymentItem;
use App\Models\Student;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Every admin-facing payment query starts from payment items and goes through
 * PaymentItem::visibleTo(), so a body admin can only ever read their own body's lines (BR-08).
 */
class PaymentReportService
{
    public const STATUSES = ['successful', 'pending', 'failed', 'abandoned', 'all'];

    // ------------------------------------------------------------------ filters

    /** Validated, defaulted filters for the payments report. */
    public function filters(Request $request): array
    {
        $rules = [
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'session' => ['nullable', 'regex:/^(all|\d+)$/'],
            'level' => ['nullable', Rule::in(config('fees.levels'))],
            'fee' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'q' => ['nullable', 'string', 'max:100'],
        ];

        if (filled($request->input('from')) && filled($request->input('to'))) {
            $rules['to'][] = 'after_or_equal:from';
        }

        $data = $request->validate($rules);
        $active = AcademicSession::active();

        return [
            'status' => $data['status'] ?? 'successful',
            'session' => $data['session'] ?? ($active ? (string) $active->id : 'all'),
            'level' => $data['level'] ?? null,
            'fee' => isset($data['fee']) ? (int) $data['fee'] : null,
            'from' => $data['from'] ?? null,
            'to' => $data['to'] ?? null,
            'q' => trim((string) ($data['q'] ?? '')) ?: null,
        ];
    }

    /** Filters for the defaulters list: one fee and one session are always chosen. */
    public function defaulterFilters(Request $request, Collection $fees): array
    {
        $data = $request->validate([
            'fee' => ['nullable', 'integer'],
            'session' => ['nullable', 'integer'],
            'level' => ['nullable', Rule::in(config('fees.levels'))],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $feeId = $data['fee'] ?? $fees->first()?->id;
        abort_unless($fees->contains('id', $feeId), 404);   // a body admin cannot pick another body's fee

        $session = isset($data['session']) ? AcademicSession::find($data['session']) : AcademicSession::active();
        abort_unless($session, 404);

        return [
            'fee' => $fees->firstWhere('id', $feeId),
            'session' => $session,
            'level' => $data['level'] ?? null,
            'q' => trim((string) ($data['q'] ?? '')) ?: null,
        ];
    }

    /** Fees this admin may report on. */
    public function fees(Admin $admin): Collection
    {
        return Fee::with('body')
            ->when(! $admin->isSuper(), fn ($q) => $q->where('body_id', $admin->body_id))
            ->orderBy('id')
            ->get();
    }

    // ------------------------------------------------------------------ payments

    /** Joined and filtered, but with no select or order so totals can reuse it. */
    public function filtered(Admin $admin, array $f): Builder
    {
        $q = PaymentItem::query()
            ->visibleTo($admin)
            ->join('payments', 'payments.id', '=', 'payment_items.payment_id')
            ->join('students', 'students.id', '=', 'payments.student_id')
            ->join('fees', 'fees.id', '=', 'payment_items.fee_id')
            ->leftJoin('receipts', 'receipts.payment_item_id', '=', 'payment_items.id');

        if ($f['status'] !== 'all') {
            $q->where('payments.status', $f['status']);
        }

        if ($f['session'] !== 'all') {
            $q->where('payments.session_id', (int) $f['session']);
        }

        if ($f['level']) {
            $q->where('students.level', $f['level']);
        }

        if ($f['fee']) {
            $q->where('payment_items.fee_id', $f['fee']);
        }

        if ($f['from']) {
            $q->whereRaw('DATE(COALESCE(payments.paid_at, payments.created_at)) >= ?', [$f['from']]);
        }

        if ($f['to']) {
            $q->whereRaw('DATE(COALESCE(payments.paid_at, payments.created_at)) <= ?', [$f['to']]);
        }

        if ($f['q']) {
            $like = '%'.addcslashes($f['q'], '%_\\').'%';

            $q->where(fn ($w) => $w->where('students.full_name', 'like', $like)
                ->orWhere('students.reg_no', 'like', $like)
                ->orWhere('receipts.receipt_code', 'like', $like));
        }

        return $q;
    }

    public function list(Admin $admin, array $f): Builder
    {
        return $this->filtered($admin, $f)
            ->select('payment_items.*')
            ->with('payment.student', 'payment.session', 'fee', 'body', 'receipt')
            ->orderByRaw('COALESCE(payments.paid_at, payments.created_at) DESC')
            ->orderByDesc('payment_items.id');
    }

    /** Totals for successful payments under the same filters (the status filter does not apply). */
    public function summary(Admin $admin, array $f): array
    {
        $paid = $this->filtered($admin, array_merge($f, ['status' => 'successful']));

        return [
            'collected' => (int) (clone $paid)->sum('payment_items.amount_kobo'),
            'payments' => (clone $paid)->count(),
            'students' => (clone $paid)->distinct()->count('payments.student_id'),
        ];
    }

    /** FR-32: totals per fee. */
    public function perFee(Admin $admin, array $f): Collection
    {
        return $this->filtered($admin, array_merge($f, ['status' => 'successful']))
            ->selectRaw('fees.id as fee_id, fees.name as fee_name, count(*) as payments, sum(payment_items.amount_kobo) as total_kobo')
            ->groupBy('fees.id', 'fees.name')
            ->orderBy('fees.id')
            ->get();
    }

    /** The "not yet paid" card: only when one fee and one session are in view. */
    public function unpaidFor(Admin $admin, array $f, Collection $fees): ?array
    {
        $fee = $f['fee'] ? $fees->firstWhere('id', $f['fee']) : ($fees->count() === 1 ? $fees->first() : null);
        $session = $f['session'] !== 'all' ? AcademicSession::find((int) $f['session']) : null;

        if (! $fee || ! $session) {
            return null;
        }

        return ['fee' => $fee, 'count' => $this->defaulters($fee, $session, ['level' => null, 'q' => null])->count()];
    }

    // ------------------------------------------------------------------ defaulters (FR-35)

    /** Active students with no successful payment of this fee for this session. */
    public function defaulters(Fee $fee, AcademicSession $session, array $f): Builder
    {
        return Student::query()
            ->where('is_active', true)
            ->whereNotExists(function ($q) use ($fee, $session) {
                $q->select(DB::raw(1))
                    ->from('payment_items')
                    ->join('payments', 'payments.id', '=', 'payment_items.payment_id')
                    ->whereColumn('payments.student_id', 'students.id')
                    ->where('payment_items.fee_id', $fee->id)
                    ->where('payments.session_id', $session->id)
                    ->whereNotNull('payment_items.paid_key');   // set only when the payment succeeded
            })
            ->when($f['level'] ?? null, fn ($q, $level) => $q->where('level', $level))
            ->when($f['q'] ?? null, function ($q, $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($w) => $w->where('full_name', 'like', $like)->orWhere('reg_no', 'like', $like));
            })
            ->orderBy('reg_no');
    }

    // ------------------------------------------------------------------ dashboard

    /** One line per fee for the active session. */
    public function dashboard(Admin $admin): Collection
    {
        $session = AcademicSession::active();

        if (! $session) {
            return collect();
        }

        return $this->fees($admin)->map(function (Fee $fee) use ($session) {
            $paid = PaymentItem::where('fee_id', $fee->id)->whereNotNull('paid_key')
                ->whereHas('payment', fn ($q) => $q->where('session_id', $session->id));

            $count = (clone $paid)->count();
            $unpaid = $this->defaulters($fee, $session, [])->count();

            return [
                'fee' => $fee,
                'collected' => (int) (clone $paid)->sum('amount_kobo'),
                'paid' => $count,
                'unpaid' => $unpaid,
                'percent' => ($count + $unpaid) > 0 ? (int) round($count * 100 / ($count + $unpaid)) : 0,
            ];
        });
    }

    /**
     * FR-37: what was collected on each of the last $days days (today included) in the active session.
     * Days with no payments are present with zero, so a chart has no gaps.
     *
     * @return array<int, array{date: \Illuminate\Support\Carbon, kobo: int, count: int}>
     */
    public function dailyCollections(Admin $admin, int $days = 14): array
    {
        $session = AcademicSession::active();
        $first = now()->startOfDay()->subDays($days - 1);

        $rows = collect();

        if ($session) {
            $rows = PaymentItem::query()
                ->visibleTo($admin)
                ->join('payments', 'payments.id', '=', 'payment_items.payment_id')
                ->where('payments.status', 'successful')
                ->where('payments.session_id', $session->id)
                ->whereRaw('DATE(payments.paid_at) >= ?', [$first->format('Y-m-d')])
                ->selectRaw('DATE(payments.paid_at) as day, sum(payment_items.amount_kobo) as total_kobo, count(*) as payments')
                ->groupByRaw('DATE(payments.paid_at)')
                ->get()
                ->keyBy('day');
        }

        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $date = $first->copy()->addDays($i);
            $row = $rows->get($date->format('Y-m-d'));

            $out[] = [
                'date' => $date,
                'kobo' => $row ? (int) $row->total_kobo : 0,
                'count' => $row ? (int) $row->payments : 0,
            ];
        }

        return $out;
    }

    // ------------------------------------------------------------------ export rows

    public const PAYMENT_HEADINGS = [
        'Name', 'Reg. no.', 'Level', 'Fee', 'Amount (₦)', 'Date and time', 'Receipt no.', 'Gateway reference', 'Status',
    ];

    public function paymentRows(Collection $items): array
    {
        return $items->map(fn (PaymentItem $i) => [
            $i->payment->student->full_name,
            $i->payment->student->reg_no,
            $i->payment->student->level,
            $i->fee->name,
            round($i->amount_kobo / 100, 2),
            ($i->payment->paid_at ?? $i->payment->created_at)->format('d-m-Y H:i'),
            $i->receipt?->receipt_code ?? '',
            $i->payment->reference,
            ucfirst($i->payment->status),
        ])->all();
    }

    public function defaulterHeadings(Admin $admin): array
    {
        return $admin->isSuper()
            ? ['Reg. no.', 'Name', 'Level', 'Phone', 'Email', 'Account']
            : ['Reg. no.', 'Name', 'Level', 'Account'];
    }

    /** Phone and email are for the super admin only; a body admin gets what is needed to chase a payment. */
    public function defaulterRows(Admin $admin, Collection $students): array
    {
        return $students->map(function (Student $s) use ($admin) {
            $account = $s->isActivated() ? 'Activated' : 'Not activated';

            return $admin->isSuper()
                ? [$s->reg_no, $s->full_name, $s->level, $s->phone, $s->email ?? '', $account]
                : [$s->reg_no, $s->full_name, $s->level, $account];
        })->all();
    }
}
