<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Student;
use App\Services\PaymentReportService;
use App\Support\BarChart;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public const RANGES = [7, 14, 30];

    public function index(Request $request, PaymentReportService $reports)
    {
        $admin = auth('admin')->user()->load('body');

        $days = (int) $request->query('days');
        $days = in_array($days, self::RANGES, true) ? $days : 14;

        $daily = $reports->dailyCollections($admin, $days);

        return view('admin.dashboard', [
            'admin' => $admin,
            'studentCount' => Student::count(),
            'activatedCount' => Student::whereNotNull('activated_at')->count(),
            'session' => AcademicSession::active(),
            'lines' => $reports->dashboard($admin),
            'days' => $days,
            'ranges' => self::RANGES,
            'daily' => $daily,
            'chart' => BarChart::layout(array_column($daily, 'kobo')),
        ]);
    }
}
