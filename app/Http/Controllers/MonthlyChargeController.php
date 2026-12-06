<?php

namespace App\Http\Controllers;

use App\Http\Requests\MonthlyCharge\StoreMonthlyChargeRequest;
use App\Http\Requests\MonthlyCharge\UpdateMonthlyChargeRequest;
use App\Models\Branch;
use App\Models\MonthlyCharge;
use App\Models\Student;
use App\Services\MonthlyChargeListService;
use App\Services\MonthlyChargeService;
use App\Services\MonthlyChargeStudentFilterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MonthlyChargeController extends Controller
{
    public function __construct(
        private MonthlyChargeService $monthlyChargeService
    ) {}

    public function index(Request $request, MonthlyChargeListService $list): View
    {
        return view('monthly-charges.index', $list->viewData($request));
    }

    public function teacherOptions(Request $request, MonthlyChargeListService $list): JsonResponse
    {
        return response()->json(['teachers' => $list->teacherOptions($request)]);
    }

    public function create(Request $request, MonthlyChargeStudentFilterService $filter): View
    {
        return view(
            'monthly-charges.create',
            $filter->options($request->user(), $filter->filters($request, oldInput: true), allowUnavailable: true)
        );
    }

    public function studentOptions(Request $request, MonthlyChargeStudentFilterService $filter): JsonResponse
    {
        return response()->json($filter->jsonOptions($request->user(), $filter->filters($request)))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(
        StoreMonthlyChargeRequest $request
    ): RedirectResponse {
        $data = $request->validated();
        app(MonthlyChargeStudentFilterService::class)->assertSelection($request->user(), $data);
        unset($data['teacher_filter_id']);
        $monthlyCharge = $this->monthlyChargeService->create($data);

        return redirect()
            ->route(
                'superadmin.monthly-charges.show',
                $monthlyCharge
            )
            ->with(
                'success',
                'Monthly charge berhasil dibuat.'
            );
    }

    public function show(
        Request $request,
        MonthlyCharge $monthlyCharge,
        MonthlyChargeListService $list,
        MonthlyChargeStudentFilterService $filter,
    ): View {
        $monthlyCharge->load([
            'student.portalUser',
            'branch',
            'paymentProofs.imageFile',
            'paymentProofs.uploadedBy',
            'paymentProofs.reviewedBy',
        ]);

        return view('monthly-charges.show', [
            'monthlyCharge' => $monthlyCharge,
            'returnUrl' => $list->returnUrl($request, $monthlyCharge),
            'teacherNames' => $filter->teacherNamesForCharge($monthlyCharge),
        ]);
    }

    public function edit(
        MonthlyCharge $monthlyCharge
    ): View {
        $monthlyCharge->load([
            'student.portalUser',
            'branch',
        ]);

        return view(
            'monthly-charges.edit',
            [
                'monthlyCharge' => $monthlyCharge,
                ...$this->formOptions($monthlyCharge),
            ]
        );
    }

    public function update(
        UpdateMonthlyChargeRequest $request,
        MonthlyCharge $monthlyCharge
    ): RedirectResponse {
        $monthlyCharge = $this->monthlyChargeService->update(
            $monthlyCharge,
            $request->validated()
        );

        return redirect()
            ->route(
                'superadmin.monthly-charges.show',
                $monthlyCharge
            )
            ->with(
                'success',
                'Monthly charge berhasil diperbarui.'
            );
    }

    public function destroy(
        MonthlyCharge $monthlyCharge
    ): RedirectResponse {
        $this->monthlyChargeService->delete(
            $monthlyCharge
        );

        return redirect()
            ->route(
                'superadmin.monthly-charges.index'
            )
            ->with(
                'success',
                'Monthly charge berhasil dihapus.'
            );
    }

    private function formOptions(?MonthlyCharge $current = null): array
    {
        $students = Student::query()
            ->where(function ($query) use ($current) {
                $query->where('status', 'active');

                if ($current?->student_id !== null) {
                    $query->orWhere('id', $current->student_id);
                }
            })
            ->with('portalUser')
            ->orderBy('full_name')
            ->get();

        $selectedBranchId = $current?->branch_id;
        $branches = Branch::query()
            ->where(function ($query) use ($selectedBranchId) {
                $query->where('is_active', true);

                if ($selectedBranchId !== null) {
                    $query->orWhere('id', $selectedBranchId);
                }
            })
            ->orderBy('name')
            ->get();

        return [
            'students' => $students,
            'branches' => $branches,
        ];
    }
}
