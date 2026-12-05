<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\MonthlyReport;
use App\Services\MonthlyReportWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MonthlyReportController extends Controller
{
    public function __construct(
        private readonly MonthlyReportWorkflowService $workflowService
    ) {}

    /**
     * Menyelesaikan laporan bulanan.
     */
    public function submit(
        Request $request,
        MonthlyReport $monthlyReport
    ): JsonResponse {
        $report = $this->workflowService->finalize(
            $monthlyReport,
            $request->user(),
            $request->only('expected_snapshot')
        );

        return response()->json([
            'message' => 'Laporan bulanan selesai.',
            'data' => $report,
        ]);
    }
}
