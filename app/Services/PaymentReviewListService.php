<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\MonthlyCharge;
use App\Models\PaymentProof;
use App\Models\Student;
use App\Models\Teacher;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;

class PaymentReviewListService
{
    public function __construct(
        private MonthlyChargeStudentFilterService $studentFilter,
        private DashboardSettingsService $settings,
        private BranchPaymentService $payments,
    ) {}

    private function rules(): array
    {
        return [
            'status' => ['nullable', 'in:all,pending,approved,rejected'],
            'q' => ['nullable', 'string', 'max:100'],
            'branch_id' => ['nullable', 'uuid'],
            'teacher_filter_id' => ['nullable', 'uuid'],
        ];
    }

    private function filterContext(Request $request): array
    {
        $actor = $this->settings->actor($request->user());
        $isBranchAdmin = $actor->role_code === 'admin';
        $valid = $request->validate($this->rules());
        $filters = [
            'status' => $valid['status'] ?? 'pending',
            'q' => trim($valid['q'] ?? ''),
            'branch_id' => $valid['branch_id'] ?? '',
            'teacher_filter_id' => $valid['teacher_filter_id'] ?? '',
        ];
        $branches = ($isBranchAdmin ? $this->settings->branches($actor) : Branch::withTrashed())->orderBy('name')->get();
        $branchId = $filters['branch_id'];
        abort_if($isBranchAdmin && $branchId !== '' && ! $branches->contains('id', $branchId), 403);
        $branchIds = $branchId !== '' ? $branches->where('id', $branchId)->pluck('id')
            : ($isBranchAdmin ? $branches->pluck('id') : null);
        $students = Student::query()->when($branchIds !== null, fn ($query) => $query->whereHas('enrollments',
            fn ($enrollment) => $enrollment->whereIn('branch_id', $branchIds)));
        $teachers = $this->studentFilter->teacherOptions($students, null, $branchIds);

        return compact('actor', 'filters', 'branches', 'teachers');
    }

    public function teacherOptions(Request $request): array
    {
        return $this->filterContext($request)['teachers']->map(fn (Teacher $teacher) => [
            'id' => $teacher->id, 'label' => $teacher->user->full_name.' · '.$teacher->user->username,
        ])->all();
    }

    public function viewData(Request $request): array
    {
        ['actor' => $actor, 'filters' => $filters, 'branches' => $branches, 'teachers' => $teachers] = $this->filterContext($request);
        $role = $actor->role_code;
        ['status' => $status, 'q' => $search, 'branch_id' => $branchId, 'teacher_filter_id' => $teacherId] = $filters;

        $proofs = PaymentProof::with(['charge.student', 'charge.branch', 'uploadedBy'])
            ->when($role === 'admin', fn ($query) => $query->whereIn('charge_id', $this->payments->charges($actor)->select('id')))
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->whereHas('charge.student', fn ($student) => $student->where('full_name', 'like', '%'.$search.'%')))
            ->when($branchId !== '', fn ($query) => $query->whereHas('charge', fn ($charge) => $charge->where('branch_id', $branchId)));

        if ($teacherId !== '') {
            $teacher = $teachers->firstWhere('id', $teacherId);
            $proofs->whereIn('charge_id', $teacher ? $this->chargeIdsForTeacher($proofs, $teacher) : []);
        }

        $query = $proofs->orderByDesc('submitted_at')->orderByDesc('id');
        $proofs = $query->paginate(15);
        if ($proofs->currentPage() > $proofs->lastPage()) {
            $proofs = $query->paginate(15, page: $proofs->lastPage(), total: $proofs->total());
        }
        $appliedFilters = array_filter($filters, fn ($value) => $value !== '');
        $proofs->appends($appliedFilters);
        $reviewList = $appliedFilters + ['page' => $proofs->currentPage()];

        return compact('role', 'proofs', 'status', 'search', 'branches', 'teachers', 'branchId', 'teacherId', 'reviewList');
    }

    public function detailQuery(Request $request): array
    {
        $context = $request->query('review_list');
        if (! is_array($context)) {
            return [];
        }

        $validator = Validator::make($context, $this->rules() + [
            'page' => ['required', 'integer', 'min:1'],
            'scroll_y' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
        ]);

        return $validator->fails() ? [] : ['review_list' => $validator->validated()];
    }

    public function navigation(Request $request, PaymentProof $proof): array
    {
        $reviewQuery = $this->detailQuery($request);
        $filters = $reviewQuery['review_list'] ?? [];
        $scroll = $filters['scroll_y'] ?? null;
        unset($filters['scroll_y']);
        $role = $request->user()->role_code;
        $returnUrl = route($role.'.payment-review.index', $filters);
        if ($filters !== []) {
            $returnUrl .= $scroll === null ? '#payment-review-'.$proof->id : '#payment-review-scroll-'.(int) $scroll;
        }

        return compact('reviewQuery', 'returnUrl');
    }

    private function chargeIdsForTeacher(Builder $proofs, Teacher $teacher): Collection
    {
        $charges = MonthlyCharge::query()
            ->whereIn('id', (clone $proofs)->select('charge_id'))
            ->get(['id', 'student_id', 'branch_id', 'charge_month']);

        return $charges->groupBy(fn (MonthlyCharge $charge) => $charge->branch_id.':'.$charge->charge_month->format('Y-m'))
            ->flatMap(function (Collection $charges) use ($teacher) {
                $firstCharge = $charges->first();
                $students = $this->studentFilter->studentsForTeacher(
                    Student::query()->whereKey($charges->pluck('student_id')->unique()->all()),
                    $teacher,
                    CarbonImmutable::instance($firstCharge->charge_month)->startOfMonth(),
                    collect([$firstCharge->branch_id]),
                )->keyBy('id');

                return $charges->filter(fn (MonthlyCharge $charge) => $students->has($charge->student_id))->pluck('id');
            });
    }
}
