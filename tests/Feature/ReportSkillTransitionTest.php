<?php

namespace Tests\Feature;

use App\Models\Guardian;
use App\Models\MonthlyReport;
use App\Models\MonthlyReportFile;
use App\Models\MonthlyReportWhatsappShare;
use App\Models\QuarterlyReport;
use App\Models\ReportWhatsappShare;
use App\Services\MonthlyReportContentService;
use App\Services\MonthlyReportPdfService;
use App\Services\QuarterlyReportContentService;
use App\Services\StudentProgressService;
use App\Support\ReportSkills;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\WhatsappReportFixtures;
use Tests\TestCase;

class ReportSkillTransitionTest extends TestCase
{
    use RefreshDatabase, WhatsappReportFixtures;

    public function test_december_monthly_form_keeps_saved_values_and_uses_four_for_parent_and_pdf(): void
    {
        $this->moveCycleTo('2026-10-01');
        $this->createGuardian();
        $november = $this->student->monthlyReports()->whereDate('report_month', '2026-11-01')->firstOrFail();
        $december = $this->student->monthlyReports()->whereDate('report_month', '2026-12-01')->firstOrFail();
        $teacher = $this->teacher->user;

        $this->actingAs($teacher)->get(route('teacher.student-progress.edit', $november))
            ->assertOk()->assertViewHas('skillLabels', ReportSkills::EIGHT)->assertSee('8 / 8');
        $edit = $this->get(route('teacher.student-progress.edit', $december))
            ->assertOk()->assertViewHas('skillLabels', ReportSkills::FOUR)->assertSee('4 / 4')
            ->assertSee('DESKRIPSI PUBLIK reading')->assertDontSee('skills[grammar]', false);

        $skills = collect(ReportSkills::FOUR)->map(fn ($label) => ['trend' => 'Stable', 'description' => 'Penilaian '.$label])->all();
        $this->put(route('teacher.student-progress.save', $december), [
            'expected_snapshot' => $edit->viewData('expectedSnapshot'), 'skills' => $skills,
        ] + $december->only(array_keys(StudentProgressService::CONTENT)))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(8, $december->reportSkills()->count());
        $this->get(route('teacher.student-progress.index', ['month' => '2026-12']))->assertOk()->assertSee('4 / 4 kategori');

        $content = app(MonthlyReportContentService::class);
        foreach ([$november, $december] as $report) {
            $this->post(route('teacher.monthly-reports.finalize', $report), ['expected_snapshot' => $content->signature($report->fresh())])
                ->assertRedirect()->assertSessionHasNoErrors();
            $this->decide($this->upload($this->charge($report->report_month->toDateString())));
        }
        $this->assertSame(MonthlyReportContentService::SNAPSHOT_VERSION, $november->fresh()->approved_snapshot['snapshot_version']);
        $this->assertSame(array_keys(ReportSkills::FOUR), array_column($december->fresh()->approved_snapshot['public_content']['skills'], 'code'));

        $novemberShare = $this->prepareWhatsapp($november, 'link');
        $decemberShare = $this->prepareWhatsapp($december, 'pdf');
        $download = $this->post(route('teacher.monthly-reports.whatsapp.download', [$december, $decemberShare]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $download->getContent());
        $file = MonthlyReportFile::findOrFail($decemberShare->file_id);
        $this->assertSame(array_keys(ReportSkills::FOUR), array_keys($file->public_snapshot['skills']));

        $this->actingAs($this->parent)->get($novemberShare->portal_url)->assertOk()->assertSee('Vocabulary');
        $this->get($decemberShare->portal_url)->assertOk()->assertViewIs('student.portal.monthly')
            ->assertSee('Penilaian Writing')->assertDontSee('Vocabulary')->assertDontSee('Grammar');
    }

    public function test_previously_finalized_december_report_preserves_its_eight_assessments(): void
    {
        $this->moveCycleTo('2026-10-01');
        $november = $this->student->monthlyReports()->whereDate('report_month', '2026-11-01')->firstOrFail();
        $december = $this->student->monthlyReports()->whereDate('report_month', '2026-12-01')->firstOrFail();
        $content = app(MonthlyReportContentService::class);
        $snapshot = $content->approvalSnapshot($december);
        $oldSnapshot = $content->approvalSnapshot($november);
        $snapshot['snapshot_version'] = $oldSnapshot['snapshot_version'];
        $snapshot['skills'] = $snapshot['public_content']['skills'] = $oldSnapshot['skills'];
        $december->forceFill([
            'status' => 'approved', 'approved_snapshot' => $snapshot,
            'approved_at' => now(), 'approved_by_user_id' => $this->teacher->user_id,
        ])->save();
        $this->decide($this->upload($this->charge('2026-12-01')));

        $this->actingAs($this->parent)->get(route('student.reports.monthly', $december))->assertOk()
            ->assertViewIs('student.portal.monthly')->assertSee('Vocabulary')->assertSee('Grammar');
        $pdf = app(MonthlyReportPdfService::class)->snapshot($december->fresh());
        $this->assertSame(array_keys(ReportSkills::EIGHT), array_keys($pdf['skills']));
        $this->assertArrayNotHasKey('snapshot_version', $pdf);
    }

    public function test_quarterly_cycle_already_underway_in_november_keeps_eight(): void
    {
        $this->moveCycleTo('2026-10-01');
        $report = $this->prepareQuarterly();

        $this->get(route('teacher.quarterly-reports.edit', $report))->assertOk()
            ->assertViewHas('skillLabels', ReportSkills::EIGHT)->assertSee('skills[grammar][score]', false);
        $this->get(route('teacher.quarterly-reports.show', $report))->assertOk()->assertSee('0 / 8 skill lengkap');
    }

    public function test_quarterly_cycle_starting_in_december_uses_four_through_whatsapp_and_portal(): void
    {
        $this->moveCycleTo('2026-12-01');
        $this->createGuardian();
        $report = $this->prepareQuarterly();
        $oldSkills = collect(ReportSkills::EIGHT)->map(fn ($label) => ['score' => 'B', 'description' => 'Penilaian awal '.$label])->all();
        $report->forceFill(['skills' => $oldSkills])->save();

        $edit = $this->get(route('teacher.quarterly-reports.edit', $report))->assertOk()
            ->assertViewHas('skillLabels', ReportSkills::FOUR)->assertSee('Penilaian awal Reading')
            ->assertDontSee('skills[grammar]', false);
        $skills = collect(ReportSkills::FOUR)->map(fn ($label) => ['score' => 'A', 'description' => 'Penilaian akhir '.$label])->all();
        $this->put(route('teacher.quarterly-reports.save', $report), [
            'skills' => $skills, 'parent_note' => 'Catatan final untuk orang tua', 'expected_snapshot' => $edit->viewData('expectedSnapshot'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($oldSkills['grammar'], $report->fresh()->skills['grammar']);

        $page = $this->get(route('teacher.quarterly-reports.show', $report))->assertOk()
            ->assertSee('4 / 4 skill lengkap')->assertSee('Preview PDF');
        $this->post(route('teacher.quarterly-reports.finalize', $report), ['expected_snapshot' => $page->viewData('expectedSnapshot')])
            ->assertRedirect()->assertSessionHasNoErrors();
        $report->refresh();
        $this->assertSame($skills, $report->approved_snapshot['skills']);
        $this->get(route('teacher.quarterly-reports.show', $report))->assertOk()->assertDontSee('format lama (4 skill)');

        foreach (app(QuarterlyReportContentService::class)->months($this->cycle) as $month) {
            $this->decide($this->upload($this->charge($month)));
        }
        $link = $this->prepareWhatsapp($report, 'link');
        $pdf = $this->prepareWhatsapp($report, 'pdf');
        $download = $this->post(route('teacher.quarterly-reports.whatsapp.download', [$report, $pdf]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $download->getContent());
        $this->assertSame($skills, $report->files()->firstOrFail()->public_snapshot['skills']);

        $this->actingAs($this->parent)->get($link->portal_url)->assertOk()->assertViewIs('student.portal.quarterly')
            ->assertSee('Penilaian akhir Listening')->assertDontSee('Vocabulary')->assertDontSee('Grammar');
        $this->get(route('student.reports.current-pdf', $report))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    private function moveCycleTo(string $startMonth): void
    {
        $start = CarbonImmutable::parse($startMonth, 'Asia/Makassar');
        $end = $start->addMonths(2);
        $this->student->update(['began_on' => $start->toDateString()]);
        $this->cycle->update(['start_month' => $start->toDateString(), 'end_month' => $end->toDateString()]);
        foreach ($this->student->monthlyReports()->orderBy('report_month')->get() as $index => $report) {
            $month = $start->addMonths($index);
            $report->forceFill(['report_month' => $month->toDateString(), 'due_on' => $month->endOfMonth()->toDateString()])->save();
        }
        $this->travelTo($end->addDays(10)->setTime(10, 0));
    }

    private function createGuardian(): void
    {
        Guardian::create([
            'id' => (string) Str::uuid(), 'student_id' => $this->student->id, 'is_primary' => true,
            'full_name' => 'Wali Siswa', 'relationship_name' => 'Orang tua', 'whatsapp_number' => '081234567899',
        ]);
    }

    private function prepareQuarterly(): QuarterlyReport
    {
        $preparation = $this->actingAs($this->teacher->user)
            ->get(route('teacher.quarterly-reports.prepare', $this->cycle))->assertOk();
        $this->post(route('teacher.quarterly-reports.store', $this->cycle), [
            'teacher_id' => $this->teacher->id, 'expected_snapshot' => $preparation->viewData('expectedSnapshot'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        return $this->cycle->quarterlyReport()->firstOrFail();
    }

    private function prepareWhatsapp(MonthlyReport|QuarterlyReport $report, string $method): MonthlyReportWhatsappShare|ReportWhatsappShare
    {
        $monthly = $report instanceof MonthlyReport;
        $routeBase = $monthly ? 'teacher.monthly-reports.whatsapp' : 'teacher.quarterly-reports.whatsapp';
        $preview = $this->actingAs($this->teacher->user)
            ->get(route($routeBase.'.index', [$report, 'method' => $method]))->assertOk();
        $key = $preview->viewData('requestKey');
        $this->post(route($routeBase.'.prepare', $report), [
            'method' => $method, 'salutation' => 'neutral', 'request_key' => $key, 'expected_snapshot' => $preview->viewData('expectedSnapshot'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $model = $monthly ? MonthlyReportWhatsappShare::class : ReportWhatsappShare::class;

        return $model::where('request_key', $key)->firstOrFail();
    }
}
