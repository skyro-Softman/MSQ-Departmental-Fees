<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ArrayExport;
use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\AuditLog;
use App\Services\PaymentReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;

class PaymentReportController extends Controller
{
    /** DomPDF slows down on very large tables; larger exports should use Excel. */
    private const PDF_ROW_LIMIT = 3000;

    public function __construct(private PaymentReportService $reports)
    {
    }

    // ------------------------------------------------------------------ payments

    public function index(Request $request)
    {
        $admin = auth('admin')->user();
        $f = $this->reports->filters($request);
        $fees = $this->reports->fees($admin);

        return view('admin.reports.payments', [
            'admin' => $admin,
            'f' => $f,
            'fees' => $fees,
            'sessions' => AcademicSession::orderByDesc('name')->get(),
            'levels' => config('fees.levels'),
            'items' => $this->reports->list($admin, $f)->paginate(25)->withQueryString(),
            'summary' => $this->reports->summary($admin, $f),
            'perFee' => $fees->count() > 1 ? $this->reports->perFee($admin, $f) : collect(),
            'unpaid' => $this->reports->unpaidFor($admin, $f, $fees),
        ]);
    }

    public function export(Request $request, string $format)
    {
        $admin = auth('admin')->user();
        $f = $this->reports->filters($request);

        $items = $this->reports->list($admin, $f)->get();
        $rows = $this->reports->paymentRows($items);
        $summary = $this->reports->summary($admin, $f);

        if ($format === 'pdf' && count($rows) > self::PDF_ROW_LIMIT) {
            return $this->tooLargeForPdf();
        }

        AuditLog::record('report_export', ['report' => 'payments', 'format' => $format, 'rows' => count($rows), 'filters' => $f]);

        $name = 'payments-'.($admin->isSuper() ? 'all' : strtolower($admin->body->code ?? 'body')).'-'.now()->format('Ymd-His');

        if ($format === 'pdf') {
            return Pdf::loadView('admin.reports.table-pdf', [
                'title' => 'Payments report',
                'subtitle' => $this->describe($f),
                'headings' => PaymentReportService::PAYMENT_HEADINGS,
                'rows' => $rows,
                'totals' => [
                    'Total collected' => \App\Support\Money::naira($summary['collected']),
                    'Payments' => $summary['payments'],
                    'Students paid' => $summary['students'],
                ],
            ])->setPaper('a4', 'landscape')->download("{$name}.pdf");
        }

        return $this->spreadsheet($format, $name, PaymentReportService::PAYMENT_HEADINGS, $rows);
    }

    // ------------------------------------------------------------------ defaulters

    public function defaulters(Request $request)
    {
        $admin = auth('admin')->user();
        $fees = $this->reports->fees($admin);
        $f = $this->reports->defaulterFilters($request, $fees);

        return view('admin.reports.defaulters', [
            'admin' => $admin,
            'f' => $f,
            'fees' => $fees,
            'sessions' => AcademicSession::orderByDesc('name')->get(),
            'levels' => config('fees.levels'),
            'students' => $this->reports->defaulters($f['fee'], $f['session'], $f)->paginate(25)->withQueryString(),
        ]);
    }

    public function defaultersExport(Request $request, string $format)
    {
        $admin = auth('admin')->user();
        $fees = $this->reports->fees($admin);
        $f = $this->reports->defaulterFilters($request, $fees);

        $students = $this->reports->defaulters($f['fee'], $f['session'], $f)->get();
        $headings = $this->reports->defaulterHeadings($admin);
        $rows = $this->reports->defaulterRows($admin, $students);

        if ($format === 'pdf' && count($rows) > self::PDF_ROW_LIMIT) {
            return $this->tooLargeForPdf();
        }

        AuditLog::record('report_export', [
            'report' => 'defaulters', 'format' => $format, 'rows' => count($rows),
            'fee' => $f['fee']->name, 'session' => $f['session']->name,
        ]);

        $name = 'defaulters-'.str($f['fee']->name)->slug().'-'.now()->format('Ymd-His');

        if ($format === 'pdf') {
            return Pdf::loadView('admin.reports.table-pdf', [
                'title' => "Not yet paid: {$f['fee']->name}",
                'subtitle' => "Session {$f['session']->name}".($f['level'] ? " · {$f['level']}" : ''),
                'headings' => $headings,
                'rows' => $rows,
                'totals' => ['Students' => count($rows)],
            ])->setPaper('a4', 'portrait')->download("{$name}.pdf");
        }

        return $this->spreadsheet($format, $name, $headings, $rows);
    }

    // ------------------------------------------------------------------ helpers

    private function spreadsheet(string $format, string $name, array $headings, array $rows)
    {
        return Excel::download(
            new ArrayExport($headings, $rows),
            "{$name}.{$format}",
            $format === 'csv' ? ExcelType::CSV : ExcelType::XLSX,
        );
    }

    private function tooLargeForPdf(): RedirectResponse
    {
        return back()->with('error', 'Too many rows for a PDF. Narrow the filters, or export to Excel instead.');
    }

    /** A plain-English line for the top of a PDF. */
    private function describe(array $f): string
    {
        $parts = [];
        $parts[] = 'Status: '.($f['status'] === 'all' ? 'all' : $f['status']);

        if ($f['session'] !== 'all') {
            $parts[] = 'Session '.(AcademicSession::find((int) $f['session'])->name ?? $f['session']);
        }

        foreach (['level' => 'Level', 'from' => 'From', 'to' => 'To', 'q' => 'Search'] as $key => $label) {
            if ($f[$key]) {
                $parts[] = "{$label}: {$f[$key]}";
            }
        }

        return implode(' · ', $parts).' · Generated '.now()->format('d-m-Y H:i');
    }
}
