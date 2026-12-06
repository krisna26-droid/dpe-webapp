<?php

namespace Tests\Feature;

use App\Models\Guardian;
use App\Models\MonthlyReportWhatsappShare;
use App\Models\ReportWhatsappShare;
use App\Services\MonthlyReportContentService;
use App\Services\PortalPaymentService;
use App\Services\QuarterlyReportContentService;
use App\Services\ReportWhatsappService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\WhatsappReportFixtures;
use Tests\TestCase;

class TeacherReportFinalizationTest extends TestCase
{
    use RefreshDatabase, WhatsappReportFixtures;

    public function test_monthly_portal_and_whatsapp_open_after_branch_admin_validates_payment(): void
    {
        $this->student->update(['full_name' => 'Nabila Lestári']);
        $report = $this->monthly();
        $proof = $this->upload($this->charge());
        $finalize = route('teacher.monthly-reports.finalize', $report);
        $portal = route('student.reports.monthly', $report);

        $this->actingAs($this->teacher->user)->post($finalize, [
            'expected_snapshot' => app(MonthlyReportContentService::class)->signature($report),
        ])->assertRedirect(route('teacher.monthly-reports.show', $report));
        $this->assertSame($this->teacher->user_id, $report->fresh()->approved_by_user_id);
        $this->get(route('teacher.monthly-reports.show', $report))->assertSee('Menunggu Pembayaran');
        $this->actingAs($this->parent)->get($portal)->assertViewIs('student.portal.locked');

        $this->actingAs($this->admin)->post(route('admin.payments.review', $proof), [
            'status' => 'approved',
            'expected_snapshot' => app(PortalPaymentService::class)->proofSignature($proof),
        ])->assertRedirect();
        $this->assertSame('approved', $proof->fresh()->status);
        $this->actingAs($this->parent)->get($portal)->assertViewIs('student.portal.monthly')
            ->assertSee('PESAN PUBLIK')->assertDontSee('RAHASIA TEACHER BULANAN');

        $this->actingAs($this->teacher->user)->get(route('teacher.monthly-reports.show', $report))
            ->assertSee('Siap Dikirim')->assertSee('Kirim via WhatsApp');
        $this->actingAs($this->superadmin)->get(route('superadmin.monthly-reports.show', $report))
            ->assertSee('PESAN PUBLIK')->assertSee('Siap Dikirim')->assertDontSee('Selesaikan Laporan');
        $this->post($finalize)->assertForbidden();
        $this->assertDatabaseCount('monthly_report_whatsapp_shares', 0);

        Guardian::create([
            'id' => (string) Str::uuid(), 'student_id' => $this->student->id, 'is_primary' => true,
            'full_name' => 'Wali Siswa', 'relationship_name' => 'Orang tua', 'whatsapp_number' => '081234567899',
        ]);
        $this->student->update(['full_name' => 'Nama Siswa Terbaru']);
        $preview = $this->actingAs($this->teacher->user)
            ->get(route('teacher.monthly-reports.whatsapp.index', [$report, 'method' => 'pdf']))->assertOk();
        $key = $preview->viewData('requestKey');
        $this->post(route('teacher.monthly-reports.whatsapp.prepare', $report), [
            'method' => 'pdf', 'salutation' => 'neutral',
            'request_key' => $key, 'expected_snapshot' => $preview->viewData('expectedSnapshot'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $share = MonthlyReportWhatsappShare::where('request_key', $key)->firstOrFail();
        $disposition = 'attachment; filename="Nabila Lestari - Rapor Bulanan Juli 2026.pdf"; filename*='
            ."utf-8''".rawurlencode('Nabila Lestári - Rapor Bulanan Juli 2026.pdf');
        $download = $this->post(route('teacher.monthly-reports.whatsapp.download', [$report, $share]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Disposition', $disposition);
        $this->assertStringStartsWith('%PDF-', $download->getContent());
    }

    public function test_quarterly_requires_three_validated_months_and_opens_before_whatsapp_confirmation(): void
    {
        $teacher = $this->teacher->user;
        $preparation = $this->actingAs($teacher)
            ->get(route('teacher.quarterly-reports.prepare', $this->cycle))->assertOk();
        $this->post(route('teacher.quarterly-reports.store', $this->cycle), [
            'teacher_id' => $this->teacher->id,
            'expected_snapshot' => $preparation->viewData('expectedSnapshot'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $report = $this->cycle->quarterlyReport()->firstOrFail();
        $edit = $this->get(route('teacher.quarterly-reports.edit', $report))->assertOk();
        $skills = collect(QuarterlyReportContentService::SKILLS)
            ->map(fn ($name) => ['score' => 'B', 'description' => 'Perkembangan '.$name])->all();
        $this->put(route('teacher.quarterly-reports.save', $report), [
            'skills' => $skills, 'parent_note' => 'NOTE FINAL PUBLIK',
            'expected_snapshot' => $edit->viewData('expectedSnapshot'),
        ])->assertRedirect(route('teacher.quarterly-reports.edit', $report))->assertSessionHasNoErrors();
        Guardian::create([
            'id' => (string) Str::uuid(), 'student_id' => $this->student->id, 'is_primary' => true,
            'full_name' => 'Wali Siswa', 'relationship_name' => 'Orang tua', 'whatsapp_number' => '081234567899',
        ]);

        $this->decide($this->upload($this->charge('2026-07-01')));
        $this->decide($this->upload($this->charge('2026-08-01')));
        $lastProof = $this->upload($this->charge('2026-09-01'));
        $confirmation = $this->get(route('teacher.quarterly-reports.confirm', [$report, 'finalize']))->assertOk();
        $this->post(route('teacher.quarterly-reports.finalize', $report), [
            'expected_snapshot' => $confirmation->viewData('expectedSnapshot'),
        ])->assertRedirect(route('teacher.quarterly-reports.show', $report))->assertSessionHasNoErrors();

        $portal = route('student.reports.quarterly', $report);
        $pdf = route('student.reports.current-pdf', $report);
        $this->actingAs($this->parent)->get($portal)->assertViewIs('student.portal.locked');
        $this->get($pdf)->assertForbidden();
        $this->decide($lastProof);

        $this->get($portal)->assertViewIs('student.portal.quarterly')->assertSee('NOTE FINAL PUBLIK');
        $this->get($pdf)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertDatabaseCount('quarterly_report_files', 0);
        $this->assertDatabaseCount('report_whatsapp_shares', 0);
        $this->assertSame(3, $this->student->monthlyReports()->where('status', 'draft')->count());

        $service = app(ReportWhatsappService::class);
        $context = $service->context($teacher, $report);
        $options = ['method' => 'pdf', 'salutation' => 'neutral'];
        $key = (string) Str::uuid();
        $message = $service->message($context, $options['method'], $options['salutation']);
        $payload = $options + [
            'request_key' => $key, 'expected_snapshot' => $service->previewSignature($context, $options, $key, $message),
        ];
        $this->actingAs($teacher)->post(route('teacher.quarterly-reports.whatsapp.prepare', $report), $payload)
            ->assertRedirect()->assertSessionHasNoErrors();
        $share = ReportWhatsappShare::where('request_key', $key)->firstOrFail();
        $this->assertDatabaseCount('quarterly_report_files', 1);
        $this->post(route('teacher.quarterly-reports.whatsapp.download', [$report, $share]))->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="Siswa Portal - Rapor 3 Bulanan Juli-September 2026.pdf"');
        $this->post(route('teacher.quarterly-reports.whatsapp.open', [$report, $share]))->assertRedirect();
        $this->post(route('teacher.quarterly-reports.whatsapp.confirm', [$report, $share]), [
            'sent_confirmed' => '1',
        ])->assertRedirect();

        $this->actingAs($this->superadmin)->get(route('superadmin.quarterly-reports.show', $report))
            ->assertSee('NOTE FINAL PUBLIK')->assertSee('Pengiriman Dikonfirmasi')->assertDontSee('Selesaikan Rapor');
        $this->post(route('superadmin.quarterly-reports.whatsapp.prepare', $report), $payload)->assertForbidden();
    }
}
