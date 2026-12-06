<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchAdminAssignment;
use App\Models\ClassGroup;
use App\Models\ClassGroupMembership;
use App\Models\LessonSession;
use App\Models\MonthlyCharge;
use App\Models\MonthlyReport;
use App\Models\Program;
use App\Models\ReportCycle;
use App\Models\SessionStudent;
use App\Models\Student;
use App\Models\StudentAttendanceAudit;
use App\Models\StudentEnrollment;
use App\Models\StudentTeacherAssignment;
use App\Models\Teacher;
use App\Models\TeacherBranchAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MonthlyChargeTeacherFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;
    private User $admin;
    private Branch $branch;
    private Branch $foreign;
    private Program $program;
    private Teacher $teacherA;
    private Teacher $teacherB;
    private Teacher $foreignTeacher;
    private Student $studentA;
    private Student $studentB;
    private Student $shared;
    private Student $unassigned;
    private Student $foreignStudent;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-15 10:00:00');
        $this->superadmin = $this->account('superadmin', 'Super Admin');
        $this->admin = $this->account('admin', 'Admin Cabang');
        $this->branch = $this->branch('Cabang Saya');
        $this->foreign = $this->branch('Cabang Luar');
        BranchAdminAssignment::create(['id' => (string) Str::uuid(), 'admin_user_id' => $this->admin->id,
            'branch_id' => $this->branch->id, 'starts_on' => '2026-01-01']);
        $this->program = Program::create(['id' => (string) Str::uuid(), 'code' => 'EN', 'name' => 'English', 'class_type' => 'private', 'is_active' => true]);
        $this->teacherA = $this->teacher('Guru A', $this->branch);
        $this->teacherB = $this->teacher('Guru B', $this->branch);
        $this->foreignTeacher = $this->teacher('Guru Luar Rahasia', $this->foreign);
        $this->studentA = $this->student('Siswa Guru A');
        $this->studentB = $this->student('Siswa Guru B');
        $this->shared = $this->student('Siswa Dua Guru');
        $this->unassigned = $this->student('Siswa Belum Ada Guru');
        $this->foreignStudent = $this->student('Siswa Luar Rahasia', $this->foreign);
        foreach ([$this->studentA, $this->shared, $this->foreignStudent] as $s) { $this->assign($s, $this->teacherA); }
        foreach ([$this->studentB, $this->shared] as $s) { $this->assign($s, $this->teacherB); }
        $this->assign($this->foreignStudent, $this->foreignTeacher);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function account(string $role, string $name): User
    {
        return User::create(['id' => (string) Str::uuid(), 'username' => 'akun_'.Str::random(12),
            'password_hash' => 'fixture-password', 'full_name' => $name, 'role_code' => $role, 'is_active' => true]);
    }

    private function branch(string $name): Branch
    {
        return Branch::create(['id' => (string) Str::uuid(), 'code' => Str::random(10), 'name' => $name,
            'timezone_name' => 'Asia/Makassar', 'payment_recap_day' => 25, 'is_active' => true]);
    }

    private function teacher(string $name, Branch $branch): Teacher
    {
        $teacher = Teacher::create(['id' => (string) Str::uuid(), 'user_id' => $this->account('teacher', $name)->id,
            'whatsapp_number' => '081234567890', 'is_active' => true]);
        TeacherBranchAssignment::create(['id' => (string) Str::uuid(), 'teacher_id' => $teacher->id,
            'branch_id' => $branch->id, 'starts_on' => '2026-01-01']);

        return $teacher;
    }

    private function student(string $name, ?Branch $branch = null): Student
    {
        $student = Student::create(['id' => (string) Str::uuid(), 'portal_user_id' => $this->account('student', $name)->id,
            'full_name' => $name, 'began_on' => '2026-01-01', 'status' => 'active']);
        StudentEnrollment::create(['id' => (string) Str::uuid(), 'student_id' => $student->id,
            'branch_id' => ($branch ?? $this->branch)->id, 'program_id' => $this->program->id, 'starts_on' => '2026-01-01']);

        return $student;
    }

    private function assign(Student $student, Teacher $teacher, ?string $ends = null): void
    {
        StudentTeacherAssignment::create(['id' => (string) Str::uuid(), 'student_id' => $student->id,
            'teacher_id' => $teacher->id, 'starts_on' => '2026-01-01', 'ends_on' => $ends, 'is_report_owner' => false]);
    }

    private function recordCharge(Student $student, Branch $branch, string $month): MonthlyCharge
    {
        return MonthlyCharge::create([
            'id' => (string) Str::uuid(),
            'student_id' => $student->id,
            'branch_id' => $branch->id,
            'charge_month' => $month,
        ]);
    }

    private function filters(?Teacher $teacher = null, string $month = '2026-11-01'): array
    {
        return ['teacher_filter_id' => $teacher?->id ?? '', 'charge_month' => $month];
    }

    private function data(?Student $student = null, ?Teacher $teacher = null): array
    {
        return $this->filters($teacher) + ['student_id' => ($student ?? $this->studentA)->id,
            'branch_id' => $this->branch->id, 'amount_idr' => 500000, 'due_on' => '2026-11-20'];
    }

    public static function roles(): array { return [['admin'], ['superadmin']]; }

    private function expectedA(string $role): array
    {
        return $role === 'admin' ? [$this->studentA->id, $this->shared->id]
            : [$this->studentA->id, $this->shared->id, $this->foreignStudent->id];
    }

    #[DataProvider('roles')]
    public function test_create_and_dynamic_options_filter_by_teacher_without_creating_charges(string $role): void
    {
        $this->actingAs($this->$role);
        $page = $this->get(route($role.'.monthly-charges.create', $this->filters($this->teacherA)))->assertOk()
            ->assertSee('name="teacher_filter_id"', false)->assertSee('Tagihan tetap ditujukan ke siswa yang dipilih.');
        $this->assertEqualsCanonicalizing($this->expectedA($role), $page->viewData('students')->pluck('id')->all());
        $response = $this->getJson(route($role.'.monthly-charges.student-options', $this->filters($this->teacherB)))->assertOk();
        $this->assertEqualsCanonicalizing([$this->studentB->id, $this->shared->id], array_column($response->json('students'), 'id'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertDatabaseCount('monthly_charges', 0);
    }

    #[DataProvider('roles')]
    public function test_empty_teacher_filter_keeps_unassigned_students_available(string $role): void
    {
        $response = $this->actingAs($this->$role)->getJson(route($role.'.monthly-charges.student-options', $this->filters()))->assertOk();
        $this->assertContains($this->unassigned->id, array_column($response->json('students'), 'id'));
        $this->post(route($role.'.monthly-charges.store'), $this->data($this->unassigned))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('monthly_charges', ['student_id' => $this->unassigned->id]);
    }

    #[DataProvider('roles')]
    public function test_selected_teacher_never_becomes_the_charge_recipient(string $role): void
    {
        $this->actingAs($this->$role)->post(route($role.'.monthly-charges.store'), $this->data(teacher: $this->teacherA))
            ->assertRedirect()->assertSessionHasNoErrors();
        $charge = MonthlyCharge::sole();
        $this->assertSame($this->studentA->id, $charge->student_id);
        $this->assertSame('2026-11-01', $charge->charge_month->toDateString());
        $this->assertSame('500000.00', $charge->amount_idr);
        $this->assertArrayNotHasKey('teacher_filter_id', $charge->getAttributes());
        $this->assertDatabaseMissing('monthly_charges', ['student_id' => $this->teacherA->id]);
        $this->assertDatabaseMissing('monthly_charges', ['student_id' => $this->teacherA->user_id]);
    }

    #[DataProvider('roles')]
    public function test_forged_or_stale_student_teacher_combinations_cannot_be_saved(string $role): void
    {
        $this->actingAs($this->$role);
        $this->postJson(route($role.'.monthly-charges.store'), $this->data($this->studentB, $this->teacherA))
            ->assertUnprocessable()->assertJsonValidationErrors('student_id');
        StudentTeacherAssignment::where('student_id', $this->studentA->id)->delete();
        $this->postJson(route($role.'.monthly-charges.store'), $this->data(teacher: $this->teacherA))
            ->assertUnprocessable()->assertJsonValidationErrors('student_id');
        $data = $this->data(teacher: $this->teacherA); $data['student_id'] = $this->teacherA->user_id;
        $this->postJson(route($role.'.monthly-charges.store'), $data)->assertUnprocessable()->assertJsonValidationErrors('student_id');
        $this->assertDatabaseCount('monthly_charges', 0);
    }

    public function test_admin_options_and_forged_filter_cannot_disclose_another_branch(): void
    {
        $this->actingAs($this->admin);
        $response = $this->getJson(route('admin.monthly-charges.student-options', $this->filters($this->teacherA)))->assertOk();
        $this->assertNotContains($this->foreignStudent->id, array_column($response->json('students'), 'id'));
        $this->assertNotContains($this->foreignTeacher->id, array_column($response->json('teachers'), 'id'));
        $this->getJson(route('admin.monthly-charges.student-options', $this->filters($this->foreignTeacher)))
            ->assertUnprocessable()->assertJsonValidationErrors('teacher_filter_id')->assertDontSee('Guru Luar Rahasia');
        $this->postJson(route('admin.monthly-charges.store'), $this->data($this->foreignStudent, $this->teacherA))
            ->assertUnprocessable()->assertJsonValidationErrors('student_id');
        $this->assertDatabaseCount('monthly_charges', 0);
    }

    #[DataProvider('roles')]
    public function test_assignment_dates_and_inactive_or_deleted_students_are_respected(string $role): void
    {
        StudentTeacherAssignment::where('student_id', $this->studentA->id)->update(['ends_on' => '2026-10-31']);
        $this->shared->update(['status' => 'inactive']);
        $this->foreignStudent->delete();
        $response = $this->actingAs($this->$role)->getJson(route($role.'.monthly-charges.student-options', $this->filters($this->teacherA)))
            ->assertOk()->assertJsonCount(0, 'students');
        $response = $this->getJson(route($role.'.monthly-charges.student-options', $this->filters($this->teacherA, '2026-10-15')))->assertOk();
        $this->assertSame([$this->studentA->id], array_column($response->json('students'), 'id'));
        $this->teacherA->user->update(['is_active' => false]);
        $this->getJson(route($role.'.monthly-charges.student-options', $this->filters($this->teacherA)))
            ->assertUnprocessable()->assertJsonValidationErrors('teacher_filter_id');
    }

    #[DataProvider('roles')]
    public function test_class_and_lesson_participants_follow_the_existing_siswa_binaan_rules(string $role): void
    {
        $classStudent = $this->student('Siswa Dari Kelas');
        $lessonStudent = $this->student('Siswa Dari Pertemuan');
        $group = ClassGroup::create(['id' => (string) Str::uuid(), 'branch_id' => $this->branch->id,
            'program_id' => $this->program->id, 'default_teacher_id' => $this->teacherA->id,
            'code' => 'GROUP-A', 'name' => 'Kelas A', 'is_active' => true]);
        ClassGroupMembership::create(['id' => (string) Str::uuid(), 'student_id' => $classStudent->id,
            'class_group_id' => $group->id, 'starts_on' => '2026-11-01']);
        $lesson = LessonSession::create(['id' => (string) Str::uuid(), 'branch_id' => $this->branch->id,
            'program_id' => $this->program->id, 'teacher_id' => $this->teacherA->id,
            'planned_start_at' => '2026-11-10 10:00:00', 'planned_end_at' => '2026-11-10 11:00:00', 'status' => 'completed']);
        SessionStudent::create(['session_id' => $lesson->id, 'student_id' => $lessonStudent->id]);
        $response = $this->actingAs($this->$role)->getJson(route($role.'.monthly-charges.student-options', $this->filters($this->teacherA)))->assertOk();
        $this->assertEqualsCanonicalizing([...$this->expectedA($role), $classStudent->id, $lessonStudent->id], array_column($response->json('students'), 'id'));
        $lesson->update(['status' => 'cancelled']);
        $response = $this->getJson(route($role.'.monthly-charges.student-options', $this->filters($this->teacherA)))->assertOk();
        $this->assertNotContains($lessonStudent->id, array_column($response->json('students'), 'id'));
    }

    public function test_branch_filter_prioritizes_period_owner_and_regular_teacher_over_makeup(): void
    {
        StudentTeacherAssignment::where('student_id', $this->shared->id)->where('teacher_id', $this->teacherA->id)
            ->update(['is_report_owner' => true, 'ends_on' => '2026-11-30']);
        $regular = $this->student('Siswa Kelas Reguler A');
        $group = ClassGroup::create([
            'id' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'program_id' => $this->program->id,
            'default_teacher_id' => $this->teacherA->id, 'code' => 'REG-A', 'name' => 'Reguler A', 'is_active' => true,
        ]);
        ClassGroupMembership::create([
            'id' => (string) Str::uuid(), 'class_group_id' => $group->id, 'student_id' => $regular->id, 'starts_on' => '2026-11-01',
        ]);
        $makeup = LessonSession::create([
            'id' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'program_id' => $this->program->id,
            'teacher_id' => $this->teacherB->id, 'class_group_id' => $group->id,
            'planned_start_at' => '2026-11-14 10:00:00', 'planned_end_at' => '2026-11-14 11:00:00', 'status' => 'completed',
        ]);
        SessionStudent::create(['session_id' => $makeup->id, 'student_id' => $regular->id, 'attendance_status' => 'present']);
        StudentAttendanceAudit::create([
            'session_id' => $makeup->id, 'student_id' => $regular->id, 'actor_user_id' => $this->teacherB->user_id,
            'event_type' => 'makeup_participant_added', 'happened_at' => now(),
        ]);

        $this->actingAs($this->admin);
        $novemberA = $this->getJson(route('admin.monthly-charges.student-options', $this->filters($this->teacherA)))->assertOk();
        $this->assertEqualsCanonicalizing([...$this->expectedA('admin'), $regular->id], array_column($novemberA->json('students'), 'id'));
        $novemberB = $this->getJson(route('admin.monthly-charges.student-options', $this->filters($this->teacherB)))->assertOk();
        $this->assertSame([$this->studentB->id], array_column($novemberB->json('students'), 'id'));
        $this->postJson(route('admin.monthly-charges.store'), $this->data($regular, $this->teacherB))
            ->assertUnprocessable()->assertJsonValidationErrors('student_id');
        $decemberB = $this->getJson(route('admin.monthly-charges.student-options', $this->filters($this->teacherB, '2026-12-01')))->assertOk();
        $this->assertContains($this->shared->id, array_column($decemberB->json('students'), 'id'));
    }

    public function test_teacher_who_only_owns_a_report_is_available_to_admin_consistently_with_siswa_binaan(): void
    {
        $reportTeacher = $this->teacher('Guru Pemilik Rapor', $this->foreign);
        $cycle = ReportCycle::forceCreate(['id' => (string) Str::uuid(), 'student_id' => $this->unassigned->id,
            'cycle_number' => 1, 'start_month' => '2026-11-01', 'end_month' => '2027-01-01', 'share_due_on' => '2027-02-01']);
        MonthlyReport::forceCreate(['id' => (string) Str::uuid(), 'student_id' => $this->unassigned->id,
            'branch_id' => $this->branch->id, 'teacher_id' => $reportTeacher->id, 'cycle_id' => $cycle->id,
            'report_month' => '2026-11-01', 'due_on' => '2026-11-30', 'video_target' => 4, 'status' => 'draft']);
        $this->actingAs($this->admin)->getJson(route('admin.monthly-charges.student-options', $this->filters($reportTeacher)))
            ->assertOk()->assertJsonPath('students.0.id', $this->unassigned->id)->assertJsonCount(1, 'students');
    }

    #[DataProvider('roles')]
    public function test_validation_errors_keep_teacher_month_and_student_choices(string $role): void
    {
        $data = $this->data(teacher: $this->teacherA); $data['amount_idr'] = -1;
        $url = route($role.'.monthly-charges.create');
        $this->actingAs($this->$role)->from($url)->post(route($role.'.monthly-charges.store'), $data)
            ->assertRedirect($url)->assertSessionHasErrors('amount_idr')->assertSessionHasInput('teacher_filter_id', $this->teacherA->id);
        $response = $this->get($url)->assertOk();
        $this->assertSame($this->teacherA->id, $response->viewData('chargeFilters')['teacher_filter_id']);
        $this->assertEqualsCanonicalizing($this->expectedA($role), $response->viewData('students')->pluck('id')->all());
    }

    public function test_legacy_edit_keeps_its_current_inactive_student_and_has_no_teacher_filter(): void
    {
        $charge = MonthlyCharge::create(['id' => (string) Str::uuid(), 'student_id' => $this->studentA->id,
            'branch_id' => $this->branch->id, 'charge_month' => '2026-11-01']);
        $this->studentA->update(['status' => 'inactive']);
        foreach (['admin', 'superadmin'] as $role) {
            $this->actingAs($this->$role)->get(route($role.'.monthly-charges.edit', $charge))->assertOk()
                ->assertDontSee('name="teacher_filter_id"', false)->assertViewHas('students', fn ($students) => $students->contains('id', $this->studentA->id));
        }
    }

    #[DataProvider('roles')]
    public function test_charge_list_combines_billing_month_name_primary_teacher_and_status_filters(string $role): void
    {
        $charge = $this->recordCharge($this->studentA, $this->branch, '2026-11-30');
        $previousCharge = $this->recordCharge($this->studentA, $this->branch, '2026-10-01');
        $this->recordCharge($this->studentB, $this->branch, '2026-10-01');
        $this->recordCharge($this->foreignStudent, $this->foreign, '2026-11-01');
        StudentTeacherAssignment::where('student_id', $this->shared->id)->where('teacher_id', $this->teacherA->id)
            ->update(['is_report_owner' => true]);

        $branch = $role === 'superadmin' ? $this->branch : $this->foreign;
        $index = $role.'.monthly-charges.index';
        $this->actingAs($this->$role);

        $page = $this->get(route($index, ['branch_id' => $branch->id]))->assertOk()
            ->assertSee($this->studentA->full_name)
            ->assertSee($this->studentB->full_name)
            ->assertDontSee($this->foreignStudent->full_name)
            ->assertViewHas('filters', fn ($filters) => $filters['month'] === '2026-11');
        if ($role === 'superadmin') {
            $page->assertSee('name="branch_id"', false);
        } else {
            $page->assertDontSee('name="branch_id"', false)->assertDontSee($this->foreignTeacher->user->full_name);
        }

        $created = $this->get(route($index, [
            'branch_id' => $branch->id,
            'teacher_filter_id' => $this->teacherA->id,
            'charge_status' => 'created',
        ]))->assertOk()->assertSee(route($role.'.monthly-charges.show', $charge), false)
            ->assertDontSee(route($role.'.monthly-charges.show', $previousCharge), false)
            ->assertSee('Belum dibayar');
        $this->assertSame([$this->studentA->id], $created->viewData('students')->pluck('id')->all());

        $missing = $this->get(route($index, [
            'month' => '2026-11',
            'branch_id' => $branch->id,
            'teacher_filter_id' => $this->teacherB->id,
            'charge_status' => 'missing',
            'q' => 'SISWA',
        ]))->assertOk()->assertDontSee($this->shared->full_name);
        $this->assertSame([$this->studentB->id], $missing->viewData('students')->pluck('id')->all());

        $searched = $this->get(route($index, [
            'month' => '2026-10',
            'branch_id' => $branch->id,
            'charge_status' => 'created',
            'q' => 'guRu b',
        ]))->assertOk();
        $this->assertSame([$this->studentB->id], $searched->viewData('students')->pluck('id')->all());
    }

    public function test_unbilled_list_requires_an_active_enrollment_and_checks_for_a_charge_across_branches(): void
    {
        $this->recordCharge($this->studentA, $this->foreign, '2026-11-01');
        $this->studentB->enrollments()->update(['ends_on' => '2026-10-31']);
        $this->shared->update(['status' => 'inactive']);

        $page = $this->actingAs($this->admin)->get(route('admin.monthly-charges.index', ['charge_status' => 'missing']))
            ->assertOk()->assertDontSee($this->foreignStudent->full_name);

        $this->assertSame([$this->unassigned->id], $page->viewData('students')->pluck('id')->all());
        $this->assertDatabaseCount('monthly_charges', 1);
    }

    #[DataProvider('roles')]
    public function test_charge_detail_carries_applied_filters_page_and_scroll_position(string $role): void
    {
        for ($i = 1; $i <= 16; $i++) {
            $student = $this->student(sprintf('Siswa Uji Posisi %02d', $i));
            $this->assign($student, $this->teacherA);
            $lastCharge = $this->recordCharge($student, $this->branch, '2026-10-31');
        }

        $filters = ['month' => '2026-10', 'q' => 'Uji Posisi', 'teacher_filter_id' => $this->teacherA->id, 'charge_status' => 'created'];
        if ($role === 'superadmin') {
            $filters['branch_id'] = $this->branch->id;
        }
        $filters['page'] = 2;
        $index = route($role.'.monthly-charges.index', $filters);
        $detailRoute = $role.'.monthly-charges.show';

        $this->actingAs($this->$role)->get($index)->assertOk()
            ->assertSee(route($detailRoute, [$lastCharge, 'charge_list' => $filters]))
            ->assertSee('id="monthly-charge-'.$lastCharge->id.'"', false);
        $this->get(route($detailRoute, [$lastCharge, 'charge_list' => $filters + ['scroll_y' => 1428]]))
            ->assertOk()->assertViewHas('returnUrl', $index.'#monthly-charge-scroll-1428')
            ->assertViewHas('teacherNames', ['Guru A']);
        $this->get(route($detailRoute, [$lastCharge, 'charge_list' => $filters]))->assertOk()
            ->assertViewHas('returnUrl', $index.'#monthly-charge-'.$lastCharge->id);
        $this->get(route($detailRoute, [$lastCharge, 'charge_list' => ['page' => 'invalid', 'q' => 'https://example.test']]))
            ->assertOk()->assertViewHas('returnUrl', route($role.'.monthly-charges.index'));
    }

    #[DataProvider('roles')]
    public function test_detail_shows_the_report_owner_for_the_charge_month(string $role): void
    {
        StudentTeacherAssignment::where('student_id', $this->shared->id)->where('teacher_id', $this->teacherA->id)
            ->update(['is_report_owner' => true, 'ends_on' => '2026-10-31']);
        StudentTeacherAssignment::where('student_id', $this->shared->id)->where('teacher_id', $this->teacherB->id)
            ->update(['is_report_owner' => true, 'starts_on' => '2026-11-01']);
        $old = $this->recordCharge($this->shared, $this->branch, '2026-10-31');
        $current = $this->recordCharge($this->shared, $this->branch, '2026-11-01');
        $unassigned = $this->recordCharge($this->unassigned, $this->branch, '2026-11-01');
        $detail = $role.'.monthly-charges.show';

        $this->actingAs($this->$role)->get(route($detail, $old))->assertOk()
            ->assertSee('Guru pengampu')->assertViewHas('teacherNames', ['Guru A']);
        $this->get(route($detail, $current))->assertOk()->assertViewHas('teacherNames', ['Guru B']);
        $this->get(route($detail, $unassigned))->assertOk()->assertSee('Guru belum ditetapkan');
    }

    public function test_detail_uses_the_regular_session_teacher_when_there_is_no_other_assignment(): void
    {
        foreach ([[$this->teacherA, 10], [$this->teacherB, 11]] as [$teacher, $day]) {
            $session = LessonSession::create([
                'id' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'program_id' => $this->program->id,
                'teacher_id' => $teacher->id, 'planned_start_at' => '2026-11-'.$day.' 10:00:00',
                'planned_end_at' => '2026-11-'.$day.' 11:00:00', 'status' => 'completed',
            ]);
            SessionStudent::create(['session_id' => $session->id, 'student_id' => $this->unassigned->id, 'attendance_status' => 'present']);
            if ($teacher->is($this->teacherB)) {
                StudentAttendanceAudit::create([
                    'session_id' => $session->id, 'student_id' => $this->unassigned->id, 'actor_user_id' => $teacher->user_id,
                    'event_type' => 'makeup_participant_added', 'happened_at' => now(),
                ]);
            }
        }
        $charge = $this->recordCharge($this->unassigned, $this->branch, '2026-11-01');

        $this->actingAs($this->admin)->get(route('admin.monthly-charges.show', $charge))->assertOk()
            ->assertViewHas('teacherNames', ['Guru A']);
    }

    public function test_created_list_keeps_all_legacy_charges_for_a_deleted_student(): void
    {
        $first = $this->recordCharge($this->studentA, $this->branch, '2026-10-01');
        $second = $this->recordCharge($this->studentA, $this->branch, '2026-10-21');
        $this->studentA->delete();

        $this->actingAs($this->superadmin)->get(route('superadmin.monthly-charges.index', [
            'month' => '2026-10',
            'charge_status' => 'created',
        ]))->assertOk()
            ->assertSee($this->studentA->full_name)
            ->assertSee(route('superadmin.monthly-charges.show', $first), false)
            ->assertSee(route('superadmin.monthly-charges.show', $second), false);
    }

    #[DataProvider('roles')]
    public function test_teacher_dropdowns_offer_teachers_for_the_visible_branch(string $role): void
    {
        $this->actingAs($role === 'admin' ? $this->admin : $this->superadmin);
        $filters = ['branch_id' => $this->branch->id, 'month' => '2026-11'];
        foreach (['monthly-charges.teacher-options', 'payment-review.teacher-options'] as $endpoint) {
            $this->getJson(route($role.'.'.$endpoint, $filters))->assertOk()
                ->assertJsonPath('teachers.*.id', [$this->teacherA->id, $this->teacherB->id]);
        }

        $foreignFilters = ['branch_id' => $this->foreign->id, 'month' => '2026-11'];
        if ($role === 'admin') {
            $this->getJson(route('admin.payment-review.teacher-options', $foreignFilters))->assertForbidden();
            $this->getJson(route('admin.monthly-charges.teacher-options', $foreignFilters))->assertOk()
                ->assertJsonPath('teachers.*.id', [$this->teacherA->id, $this->teacherB->id]);
        } else {
            foreach (['monthly-charges.teacher-options', 'payment-review.teacher-options'] as $endpoint) {
                $this->getJson(route('superadmin.'.$endpoint, $foreignFilters))->assertOk()
                    ->assertJsonPath('teachers.*.id', [$this->teacherA->id, $this->foreignTeacher->id]);
            }
        }
    }

    public function test_options_endpoint_rejects_unprivileged_roles_and_invalid_inputs(): void
    {
        $this->getJson(route('admin.monthly-charges.student-options'))->assertUnauthorized();
        foreach (['teacher', 'student'] as $role) {
            foreach (['admin', 'superadmin'] as $prefix) {
                $this->actingAs($this->account($role, 'Akun Biasa'))->getJson(route($prefix.'.monthly-charges.student-options'))->assertForbidden();
            }
        }
        foreach (['admin', 'superadmin'] as $role) {
            $this->actingAs($this->$role);
            $this->getJson(route($role.'.monthly-charges.student-options', ['charge_month' => ['invalid']]))->assertUnprocessable()->assertJsonValidationErrors('charge_month');
            $this->getJson(route($role.'.monthly-charges.student-options', ['teacher_filter_id' => 'invalid']))->assertUnprocessable()->assertJsonValidationErrors('teacher_filter_id');
        }
    }
}
