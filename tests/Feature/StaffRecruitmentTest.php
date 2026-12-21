<?php

namespace Tests\Feature;

use App\Models\StaffApplication;
use App\Models\StaffAttendanceMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffRecruitmentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $doctor;
    private User $nurse;
    private User $auditor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'HR Admin',
            'email' => 'hr.admin@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'administrator',
            'is_active' => true,
        ]);

        $this->doctor = User::create([
            'name' => 'Dr. Arun MD',
            'email' => 'mo@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'doctor',
            'doctor_reg_no' => 'TNMC-99881',
            'is_active' => true,
        ]);

        $this->nurse = User::create([
            'name' => 'Nurse Anitha',
            'email' => 'nurse@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'nursing_staff',
            'is_active' => true,
        ]);

        $this->auditor = User::create([
            'name' => 'Quality Auditor',
            'email' => 'auditor@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'auditor',
            'is_active' => true,
        ]);
    }

    public function test_role_based_access_control_for_staff_recruitment(): void
    {
        $this->get(route('recruitment.index'))->assertRedirect(route('login'));

        $app = StaffApplication::create([
            'application_no' => 'APP-2026-0001',
            'status' => StaffApplication::STATUS_APPLIED,
            'application_date' => '2026-12-20',
            'full_name' => 'Kavitha R',
            'phone' => '9876543210',
            'position_applied' => 'Staff Nurse',
            'department' => 'Nursing',
            'employment_type' => 'full_time',
            'created_by' => $this->admin->id,
        ]);

        // Nursing staff cannot access recruitment records
        $this->actingAs($this->nurse)->get(route('recruitment.index'))->assertForbidden();
        $this->actingAs($this->nurse)->get(route('recruitment.show', $app))->assertForbidden();
        $this->actingAs($this->nurse)->post(route('recruitment.store'), [])->assertForbidden();

        // Auditor is strictly read-only
        $this->actingAs($this->auditor)->get(route('recruitment.index'))->assertOk();
        $this->actingAs($this->auditor)->get(route('recruitment.show', $app))->assertOk();
        $this->actingAs($this->auditor)->get(route('recruitment.create'))->assertForbidden();
        $this->actingAs($this->auditor)->put(route('recruitment.medical-fitness', $app), ['fitness_status' => 'fit'])->assertForbidden();
        $this->actingAs($this->auditor)->put(route('recruitment.appointment', $app), [])->assertForbidden();
        $this->actingAs($this->auditor)->delete(route('recruitment.destroy', $app))->assertForbidden();

        // Doctor can view and certify medical fitness, but cannot manage HR appointment/deletion
        $this->actingAs($this->doctor)->get(route('recruitment.index'))->assertOk();
        $this->actingAs($this->doctor)->get(route('recruitment.show', $app))->assertOk();
        $this->actingAs($this->doctor)->get(route('recruitment.create'))->assertForbidden();
        $this->actingAs($this->doctor)->put(route('recruitment.appointment', $app), [])->assertForbidden();
        $this->actingAs($this->doctor)->delete(route('recruitment.destroy', $app))->assertForbidden();
    }

    public function test_full_recruitment_lifecycle_from_application_to_medical_fitness_appointment_and_attendance_sync(): void
    {
        // 1. Admin creates application
        $createResp = $this->actingAs($this->admin)->post(route('recruitment.store'), [
            'application_date' => '2026-12-18',
            'source' => 'Walk-In',
            'full_name' => 'Divya Bharathi S',
            'gender' => 'Female',
            'age' => 26,
            'phone' => '9840012345',
            'email' => 'divya.s@example.com',
            'address' => '14 Gandhi Nagar, Dharmapuri',
            'position_applied' => 'Staff Nurse',
            'department' => 'Nursing',
            'employment_type' => 'full_time',
            'preferred_shift' => 'Morning',
            'qualification' => 'B.Sc Nursing',
            'experience_years' => 3.5,
            'registration_no' => 'TNNMC-55432',
            'registration_council' => 'Tamil Nadu Nurses and Midwives Council',
            'expected_salary' => 24000,
        ]);

        $app = StaffApplication::firstOrFail();
        $createResp->assertRedirect(route('recruitment.show', $app));
        $this->assertMatchesRegularExpression('/^APP-\d{4}-\d{4}$/', $app->application_no);
        $this->assertSame('applied', $app->status);

        // 2. Screening -> Shortlist
        $this->actingAs($this->admin)->put(route('recruitment.screening', $app), [
            'action' => 'shortlist',
            'screening_notes' => 'B.Sc Nursing & valid TNNMC registration checked.',
        ])->assertRedirect(route('recruitment.show', [$app, 'tab' => 'screening']));

        $this->assertSame('shortlisted', $app->fresh()->status);

        // 3. Selection / Interview scoring
        $this->actingAs($this->admin)->put(route('recruitment.selection', $app), [
            'interview_at' => '2026-12-19T11:00',
            'interview_mode' => 'In-Person',
            'interviewer_name' => 'Dr. Ambika MS / Nursing Supt.',
            'score_technical' => 8,
            'score_communication' => 9,
            'score_experience' => 7,
            'score_credentials' => 8,
            'selection_decision' => 'selected',
            'selection_remarks' => 'Strong OT & labour ward experience.',
            'advance_status' => true,
        ])->assertRedirect(route('recruitment.show', [$app, 'tab' => 'selection']));

        $app->refresh();
        $this->assertSame('selected', $app->status);
        $this->assertSame(32, $app->total_score);

        // 4. Medical Officer records Pre-Employment Medical Fitness (auto BMI + cert no)
        $this->actingAs($this->doctor)->put(route('recruitment.medical-fitness', $app), [
            'fitness_status' => 'fit',
            'fitness_exam_date' => '2026-12-20',
            'fitness_doctor_name' => 'Dr. Arun MD',
            'fitness_doctor_reg_no' => 'TNMC-99881',
            'fitness_height_cm' => 165,
            'fitness_weight_kg' => 60,
            'fitness_blood_group' => 'O+',
            'fitness_bp' => '118/76 mmHg',
            'fitness_pulse' => '74/min',
            'fitness_spo2' => '99%',
            'fitness_vision_left' => '6/6',
            'fitness_vision_right' => '6/6',
            'fitness_color_vision' => 'Normal',
            'fitness_hearing' => 'Normal',
            'fitness_general_exam' => 'Well nourished, no pallor/icterus.',
            'fitness_systemic_exam' => 'CVS/RS/CNS/Abdomen clinically normal.',
            'fitness_hep_b_status' => 'Completed (3 Doses)',
            'fitness_lab_checks' => [
                'cbc_hb' => ['status' => 'normal', 'notes' => 'Hb 12.8 g/dL'],
                'blood_sugar' => ['status' => 'normal', 'notes' => 'RBS 94 mg/dL'],
                'chest_xray' => ['status' => 'normal', 'notes' => 'Normal lung fields'],
                'urine_routine' => ['status' => 'normal', 'notes' => 'Clear'],
                'hbsag' => ['status' => 'normal', 'notes' => 'Non-Reactive'],
                'hiv' => ['status' => 'normal', 'notes' => 'Non-Reactive'],
                'hcv' => ['status' => 'normal', 'notes' => 'Non-Reactive'],
                'ecg' => ['status' => 'na', 'notes' => 'Age < 35'],
            ],
            'fitness_remarks' => 'Medically fit for nursing duties.',
        ])->assertRedirect(route('recruitment.show', [$app, 'tab' => 'medical_fitness']));

        $app->refresh();
        $this->assertSame('medical_fitness', $app->status);
        $this->assertSame('fit', $app->fitness_status);
        $this->assertEquals(22.0, $app->fitness_bmi);
        $this->assertMatchesRegularExpression('/^GH-MF-\d{4}-\d{4}$/', (string) $app->fitness_cert_no);

        // 5. Issue Appointment Order
        $this->actingAs($this->admin)->put(route('recruitment.appointment', $app), [
            'appointed_designation' => 'Staff Nurse (Labour & OT)',
            'appointed_department' => 'Nursing',
            'offered_salary' => 23000,
            'appointment_date' => '2026-12-20',
            'expected_joining_date' => '2026-12-26',
            'reporting_to' => 'Nursing Superintendent',
            'probation_months' => 6,
            'notice_period_days' => 30,
            'assigned_shift' => 'Morning',
            'job_summary' => 'Patient monitoring, medication administration, and OT assistance.',
            'offer_acceptance_status' => 'accepted',
            'offer_accepted_at' => '2026-12-20',
            'issue_order' => true,
        ])->assertRedirect(route('recruitment.show', [$app, 'tab' => 'appointment']));

        $app->refresh();
        $this->assertSame('appointed', $app->status);
        $this->assertMatchesRegularExpression('/^GH-APT-\d{4}-\d{4}$/', (string) $app->appointment_no);

        // 6. Mark as Joined & Sync to Daily Attendance Roster (idempotent)
        $this->actingAs($this->admin)->put(route('recruitment.onboarding', $app), [
            'actual_joining_date' => '2026-12-26',
            'induction_date' => '2026-12-26',
            'induction_completed' => true,
            'credential_checklist' => [
                'id_proof' => ['verified' => true, 'notes' => 'Aadhaar checked'],
                'medical_fitness_cert' => ['verified' => true, 'notes' => 'Signed copy filed'],
            ],
            'mark_as_joined' => true,
        ])->assertRedirect(route('recruitment.show', [$app, 'tab' => 'onboarding']));

        $app->refresh();
        $this->assertSame('joined', $app->status);
        $this->assertMatchesRegularExpression('/^GH-EMP-\d{4}-\d{4}$/', (string) $app->employee_code);
        $this->assertTrue($app->induction_completed);

        $this->actingAs($this->admin)->post(route('recruitment.sync-attendance', $app))
            ->assertRedirect(route('recruitment.show', [$app, 'tab' => 'onboarding']));
        $this->actingAs($this->admin)->post(route('recruitment.sync-attendance', $app))
            ->assertRedirect(route('recruitment.show', [$app, 'tab' => 'onboarding']));

        $this->assertSame(1, StaffAttendanceMember::where('name', 'Divya Bharathi S')->count());
        $this->assertNotNull($app->fresh()->attendance_member_id);

        // 7. Index metrics & CSV export
        $this->actingAs($this->admin)->get(route('recruitment.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Recruitment/Index')
                ->where('metrics.total', 1)
                ->where('metrics.joined', 1)
                ->where('metrics.medically_fit', 1)
            );

        $csvResp = $this->actingAs($this->admin)->get(route('recruitment.export'));
        $csvResp->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('content-type'));
        $csvBody = $csvResp->streamedContent();
        $this->assertStringContainsString('Divya Bharathi S', $csvBody);
        $this->assertStringContainsString((string) $app->fitness_cert_no, $csvBody);
        $this->assertStringContainsString((string) $app->appointment_no, $csvBody);
        $this->assertStringContainsString((string) $app->employee_code, $csvBody);
    }

    public function test_document_upload_download_delete_and_pdf_generation(): void
    {
        Storage::fake('local');

        $app = StaffApplication::create([
            'application_no' => 'APP-2026-0042',
            'status' => StaffApplication::STATUS_MEDICAL_FITNESS,
            'application_date' => '2026-12-20',
            'full_name' => 'Prakash M',
            'phone' => '9988776655',
            'position_applied' => 'Lab Technician',
            'department' => 'Laboratory',
            'employment_type' => 'full_time',
            'fitness_status' => 'fit',
            'fitness_cert_no' => 'GH-MF-2026-0042',
            'fitness_doctor_name' => 'Dr. Arun MD',
            'appointment_no' => 'GH-APT-2026-0042',
            'appointment_date' => '2026-12-20',
            'created_by' => $this->admin->id,
        ]);

        // Upload document
        $this->actingAs($this->admin)->post(route('recruitment.documents.store', $app), [
            'category' => 'resume',
            'title' => 'Prakash Resume',
            'document_file' => UploadedFile::fake()->create('prakash_resume.pdf', 120, 'application/pdf'),
        ])->assertRedirect(route('recruitment.show', [$app, 'tab' => 'documents']));

        $doc = $app->documents()->firstOrFail();
        Storage::disk('local')->assertExists($doc->disk_path);

        // Authorized download works
        $this->actingAs($this->auditor)->get(route('recruitment.documents.download', [$app, $doc]))->assertOk();

        // Delete removes DB record and file from disk
        $this->actingAs($this->admin)->delete(route('recruitment.documents.destroy', [$app, $doc]))
            ->assertRedirect(route('recruitment.show', [$app, 'tab' => 'documents']));
        Storage::disk('local')->assertMissing($doc->disk_path);

        // All printable recruitment Blade templates render cleanly
        foreach (['application-form', 'selection-sheet', 'medical-fitness', 'appointment-order', 'dossier'] as $tpl) {
            $html = view("pdf.recruitment.{$tpl}", [
                'application' => $app,
                'labChecks' => $app->resolvedLabChecks(),
                'credentialChecklist' => $app->resolvedCredentialChecklist(),
                'logoBase64' => '',
            ])->render();
            $this->assertStringContainsString('Prakash M', $html);
        }

        // Real Playwright portrait PDF generation returns valid PDF bytes
        $pdfResp = $this->actingAs($this->admin)->get(route('recruitment.pdf', [$app, 'dossier']));
        $pdfResp->assertOk();
        $this->assertSame('application/pdf', $pdfResp->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', (string) $pdfResp->getContent());
    }
}
