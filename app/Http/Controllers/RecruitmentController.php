<?php

namespace App\Http\Controllers;

use App\Models\ClinicalStaff;
use App\Models\RecruitmentDocument;
use App\Models\StaffApplication;
use App\Models\StaffAttendanceMember;
use App\Models\User;
use App\Services\AuditService;
use App\Services\DocumentPackPdfService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use App\Support\CsvSanitizer;
use App\Support\SecurityInputSanitizer;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RecruitmentController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->authorizeView($request);

        $search = trim((string) $request->query('search', ''));
        $statusFilter = trim((string) $request->query('status', 'all'));
        $departmentFilter = trim((string) $request->query('department', ''));
        $fitnessFilter = trim((string) $request->query('fitness_status', ''));
        $employmentFilter = trim((string) $request->query('employment_type', ''));
        $fromDate = trim((string) $request->query('from_date', ''));
        $toDate = trim((string) $request->query('to_date', ''));

        $query = $this->buildFilteredQuery(
            $search,
            $statusFilter,
            $departmentFilter,
            $fitnessFilter,
            $employmentFilter,
            $fromDate,
            $toDate
        );

        $applications = $query
            ->withCount('documents')
            ->latest('application_date')
            ->latest('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (StaffApplication $app) => $this->serializeApplicationSummary($app));

        // Unfiltered counts for KPI & tab badges
        $statusCounts = StaffApplication::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $totalCount = (int) array_sum($statusCounts);
        $metrics = [
            'total' => $totalCount,
            'applied' => (int) ($statusCounts['applied'] ?? 0),
            'shortlisted' => (int) ($statusCounts['shortlisted'] ?? 0),
            'interviewed' => (int) ($statusCounts['interviewed'] ?? 0),
            'selected' => (int) ($statusCounts['selected'] ?? 0),
            'medical_fitness' => (int) ($statusCounts['medical_fitness'] ?? 0),
            'appointed' => (int) ($statusCounts['appointed'] ?? 0),
            'joined' => (int) ($statusCounts['joined'] ?? 0),
            'on_hold' => (int) ($statusCounts['on_hold'] ?? 0),
            'rejected' => (int) ($statusCounts['rejected'] ?? 0),
            'withdrawn' => (int) ($statusCounts['withdrawn'] ?? 0),
            'fitness_pending' => (int) StaffApplication::query()
                ->whereIn('status', ['selected', 'medical_fitness'])
                ->where('fitness_status', 'pending')
                ->count(),
            'medically_fit' => (int) StaffApplication::query()
                ->whereIn('fitness_status', ['fit', 'fit_with_restrictions'])
                ->count(),
        ];

        $departments = StaffApplication::query()
            ->whereNotNull('department')
            ->where('department', '!=', '')
            ->distinct()
            ->orderBy('department')
            ->pluck('department')
            ->values()
            ->all();

        return Inertia::render('Recruitment/Index', [
            'applications' => $applications,
            'metrics' => $metrics,
            'departments' => $departments,
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
                'department' => $departmentFilter,
                'fitness_status' => $fitnessFilter,
                'employment_type' => $employmentFilter,
                'from_date' => $fromDate,
                'to_date' => $toDate,
            ],
            'options' => $this->sharedOptions(),
            'permissions' => [
                'can_manage' => $user->canManageRecruitment(),
                'can_assess_fitness' => $user->canAssessMedicalFitness(),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorizeManage($request);

        return Inertia::render('Recruitment/Create', [
            'options' => $this->sharedOptions(),
            'departments' => $this->knownDepartments(),
            'today' => now('Asia/Kolkata')->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->authorizeManage($request);
        $validated = $this->validateApplicationPayload($request);

        $application = DB::transaction(function () use ($validated, $user) {
            $validated['application_no'] = StaffApplication::generateSequenceNumber('application_no', 'APP');
            $validated['status'] = StaffApplication::STATUS_APPLIED;
            $validated['created_by'] = $user->id;
            $validated['updated_by'] = $user->id;
            $validated['fitness_lab_checks'] = StaffApplication::DEFAULT_LAB_CHECKS;
            $validated['credential_checklist'] = StaffApplication::DEFAULT_CREDENTIAL_CHECKLIST;

            $app = StaffApplication::create($validated);

            $app->recordActivity(
                'application_created',
                "Application {$app->application_no} received for {$app->position_applied} ({$app->department})",
                $validated['applicant_notes'] ?? null,
                null,
                StaffApplication::STATUS_APPLIED,
                $user->id
            );

            AuditService::log(
                'recruitment.application_created',
                'StaffApplication',
                $app->id,
                "Staff application {$app->application_no} created for {$app->full_name} ({$app->position_applied})"
            );

            return $app;
        });

        return redirect()->route('recruitment.show', $application)
            ->with('status', "Application {$application->application_no} recorded for {$application->full_name}.");
    }

    public function show(Request $request, StaffApplication $application): Response
    {
        $user = $this->authorizeView($request);

        $application->load([
            'documents.uploader:id,name',
            'activities.actor:id,name',
            'creator:id,name',
            'shortlistedByUser:id,name',
            'selectedByUser:id,name',
            'fitnessCertifiedByUser:id,name',
            'appointedByUser:id,name',
            'onboardedByUser:id,name',
            'attendanceMember:id,name,department,default_shift,is_active',
        ]);

        $doctors = ClinicalStaff::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'qualification', 'doctor_reg_no', 'department'])
            ->map(fn (ClinicalStaff $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'qualification' => $s->qualification,
                'doctor_reg_no' => $s->doctor_reg_no,
                'department' => $s->department,
            ])
            ->values()
            ->all();

        return Inertia::render('Recruitment/Show', [
            'application' => $this->serializeApplicationDetail($application),
            'options' => $this->sharedOptions(),
            'departments' => $this->knownDepartments(),
            'doctors' => $doctors,
            'today' => now('Asia/Kolkata')->toDateString(),
            'permissions' => [
                'can_manage' => $user->canManageRecruitment(),
                'can_assess_fitness' => $user->canAssessMedicalFitness(),
            ],
        ]);
    }

    public function update(Request $request, StaffApplication $application): RedirectResponse
    {
        $user = $this->authorizeManage($request);
        $validated = $this->validateApplicationPayload($request);
        $validated['updated_by'] = $user->id;

        $application->update($validated);
        $application->recordActivity(
            'application_updated',
            'Applicant profile & credentials updated',
            null,
            $application->status,
            $application->status,
            $user->id
        );

        AuditService::log(
            'recruitment.application_updated',
            'StaffApplication',
            $application->id,
            "Updated application {$application->application_no} ({$application->full_name})"
        );

        return redirect()->route('recruitment.show', [$application, 'tab' => 'application'])
            ->with('status', 'Applicant details updated successfully.');
    }

    public function updateScreening(Request $request, StaffApplication $application): RedirectResponse
    {
        $user = $this->authorizeManage($request);

        $validated = $request->validate([
            'action' => ['required', Rule::in(['shortlist', 'save', 'hold', 'reject'])],
            'screening_notes' => ['nullable', 'string', 'max:4000'],
        ]);

        $fromStatus = $application->status;
        $toStatus = match ($validated['action']) {
            'shortlist' => StaffApplication::STATUS_SHORTLISTED,
            'hold' => StaffApplication::STATUS_ON_HOLD,
            'reject' => StaffApplication::STATUS_REJECTED,
            default => $fromStatus,
        };

        $update = [
            'screening_notes' => $this->cleanText($validated['screening_notes'] ?? null),
            'updated_by' => $user->id,
        ];

        if ($validated['action'] === 'shortlist') {
            $update['status'] = $toStatus;
            $update['previous_status'] = $fromStatus !== $toStatus ? $fromStatus : $application->previous_status;
            $update['shortlisted_at'] = $application->shortlisted_at ?? now();
            $update['shortlisted_by'] = $user->id;
        } elseif (in_array($validated['action'], ['hold', 'reject'], true)) {
            $update['status'] = $toStatus;
            $update['previous_status'] = $fromStatus !== $toStatus ? $fromStatus : $application->previous_status;
            $update['status_reason'] = $update['screening_notes'];
        }

        $application->update($update);
        $summary = match ($validated['action']) {
            'shortlist' => 'Candidate shortlisted after screening',
            'hold' => 'Candidate placed on hold during screening',
            'reject' => 'Candidate rejected during screening',
            default => 'Screening notes saved',
        };

        $application->recordActivity('screening_updated', $summary, $update['screening_notes'], $fromStatus, $toStatus, $user->id);
        AuditService::log('recruitment.screening_updated', 'StaffApplication', $application->id, "{$summary}: {$application->application_no}");

        return redirect()->route('recruitment.show', [$application, 'tab' => 'screening'])
            ->with('status', "{$summary}.");
    }

    public function updateSelection(Request $request, StaffApplication $application): RedirectResponse
    {
        $user = $this->authorizeManage($request);

        $validated = $request->validate([
            'interview_at' => ['nullable', 'date'],
            'interview_mode' => ['nullable', 'string', 'max:40'],
            'interviewer_name' => ['nullable', 'string', 'max:200'],
            'score_technical' => ['nullable', 'integer', 'min:0', 'max:10'],
            'score_communication' => ['nullable', 'integer', 'min:0', 'max:10'],
            'score_experience' => ['nullable', 'integer', 'min:0', 'max:10'],
            'score_credentials' => ['nullable', 'integer', 'min:0', 'max:10'],
            'selection_decision' => ['nullable', Rule::in(array_keys(StaffApplication::SELECTION_DECISIONS))],
            'selection_remarks' => ['nullable', 'string', 'max:4000'],
            'advance_status' => ['nullable', 'boolean'],
        ]);

        $scores = [
            $validated['score_technical'] ?? null,
            $validated['score_communication'] ?? null,
            $validated['score_experience'] ?? null,
            $validated['score_credentials'] ?? null,
        ];
        $hasAnyScore = collect($scores)->contains(fn ($v) => $v !== null);
        $totalScore = $hasAnyScore ? (int) collect($scores)->sum(fn ($v) => (int) ($v ?? 0)) : null;

        $fromStatus = $application->status;
        $toStatus = $fromStatus;
        $decision = $validated['selection_decision'] ?? null;

        if (!empty($validated['advance_status'])) {
            if ($decision === 'selected') {
                $toStatus = in_array($fromStatus, ['appointed', 'joined'], true) ? $fromStatus : StaffApplication::STATUS_SELECTED;
            } elseif ($decision === 'rejected') {
                $toStatus = StaffApplication::STATUS_REJECTED;
            } elseif ($decision === 'hold' || $decision === 'waitlisted') {
                $toStatus = StaffApplication::STATUS_ON_HOLD;
            } else {
                $toStatus = in_array($fromStatus, ['applied', 'shortlisted'], true) ? StaffApplication::STATUS_INTERVIEWED : $fromStatus;
            }
        } elseif ($fromStatus === StaffApplication::STATUS_APPLIED || $fromStatus === StaffApplication::STATUS_SHORTLISTED) {
            if (!empty($validated['interview_at']) || $hasAnyScore) {
                $toStatus = StaffApplication::STATUS_INTERVIEWED;
            }
        }

        $update = [
            'interview_at' => $validated['interview_at'] ?? null,
            'interview_mode' => $this->cleanText($validated['interview_mode'] ?? null),
            'interviewer_name' => $this->cleanText($validated['interviewer_name'] ?? null),
            'score_technical' => $validated['score_technical'] ?? null,
            'score_communication' => $validated['score_communication'] ?? null,
            'score_experience' => $validated['score_experience'] ?? null,
            'score_credentials' => $validated['score_credentials'] ?? null,
            'total_score' => $totalScore,
            'selection_decision' => $decision,
            'selection_remarks' => $this->cleanText($validated['selection_remarks'] ?? null),
            'status' => $toStatus,
            'updated_by' => $user->id,
        ];

        if ($toStatus !== $fromStatus) {
            $update['previous_status'] = $fromStatus;
        }

        if ($decision === 'selected' && $toStatus === StaffApplication::STATUS_SELECTED) {
            $update['selected_at'] = now();
            $update['selected_by'] = $user->id;
            $update['appointed_designation'] = $application->appointed_designation ?: $application->position_applied;
            $update['appointed_department'] = $application->appointed_department ?: $application->department;
        }

        if (in_array($toStatus, [StaffApplication::STATUS_REJECTED, StaffApplication::STATUS_ON_HOLD], true)) {
            $update['status_reason'] = $update['selection_remarks'];
        }

        $application->update($update);

        $summary = $decision
            ? 'Interview & selection updated — Decision: '.(StaffApplication::SELECTION_DECISIONS[$decision] ?? $decision)
                .($totalScore !== null ? " (Score: {$totalScore}/40)" : '')
            : 'Interview evaluation saved'.($totalScore !== null ? " (Score: {$totalScore}/40)" : '');

        $application->recordActivity('selection_updated', $summary, $update['selection_remarks'], $fromStatus, $toStatus, $user->id);
        AuditService::log('recruitment.selection_updated', 'StaffApplication', $application->id, "{$summary}: {$application->application_no}");

        return redirect()->route('recruitment.show', [$application, 'tab' => 'selection'])
            ->with('status', "{$summary}.");
    }

    public function updateMedicalFitness(Request $request, StaffApplication $application): RedirectResponse
    {
        $user = $this->authorizeMedicalFitness($request);

        $validated = $request->validate([
            'fitness_status' => ['required', Rule::in(array_keys(StaffApplication::FITNESS_STATUSES))],
            'fitness_exam_date' => ['nullable', 'date'],
            'fitness_doctor_name' => ['nullable', 'string', 'max:160'],
            'fitness_doctor_reg_no' => ['nullable', 'string', 'max:80'],
            'fitness_height_cm' => ['nullable', 'numeric', 'min:50', 'max:250'],
            'fitness_weight_kg' => ['nullable', 'numeric', 'min:20', 'max:300'],
            'fitness_blood_group' => ['nullable', 'string', 'max:15'],
            'fitness_bp' => ['nullable', 'string', 'max:30'],
            'fitness_pulse' => ['nullable', 'string', 'max:30'],
            'fitness_spo2' => ['nullable', 'string', 'max:30'],
            'fitness_vision_left' => ['nullable', 'string', 'max:40'],
            'fitness_vision_right' => ['nullable', 'string', 'max:40'],
            'fitness_color_vision' => ['nullable', 'string', 'max:40'],
            'fitness_hearing' => ['nullable', 'string', 'max:40'],
            'fitness_general_exam' => ['nullable', 'string', 'max:3000'],
            'fitness_systemic_exam' => ['nullable', 'string', 'max:3000'],
            'fitness_past_history' => ['nullable', 'string', 'max:3000'],
            'fitness_allergies' => ['nullable', 'string', 'max:1000'],
            'fitness_current_meds' => ['nullable', 'string', 'max:1000'],
            'fitness_lab_checks' => ['nullable', 'array'],
            'fitness_lab_checks.*.status' => ['nullable', Rule::in(['pending', 'normal', 'abnormal', 'reactive', 'na'])],
            'fitness_lab_checks.*.notes' => ['nullable', 'string', 'max:255'],
            'fitness_hep_b_status' => ['nullable', 'string', 'max:40'],
            'fitness_immunization_notes' => ['nullable', 'string', 'max:2000'],
            'fitness_restrictions' => ['nullable', 'string', 'max:2000'],
            'fitness_recheck_date' => ['nullable', 'date'],
            'fitness_remarks' => ['nullable', 'string', 'max:3000'],
        ]);

        $heightCm = isset($validated['fitness_height_cm']) && $validated['fitness_height_cm'] !== null
            ? (float) $validated['fitness_height_cm']
            : null;
        $weightKg = isset($validated['fitness_weight_kg']) && $validated['fitness_weight_kg'] !== null
            ? (float) $validated['fitness_weight_kg']
            : null;
        $bmi = null;
        if ($heightCm && $weightKg && $heightCm > 0) {
            $hMeters = $heightCm / 100;
            $bmi = round($weightKg / ($hMeters * $hMeters), 1);
        }

        // Normalize lab checks against allowed catalog
        $incomingLabs = is_array($validated['fitness_lab_checks'] ?? null) ? $validated['fitness_lab_checks'] : [];
        $normalizedLabs = [];
        foreach (StaffApplication::DEFAULT_LAB_CHECKS as $key => $meta) {
            $entry = is_array($incomingLabs[$key] ?? null) ? $incomingLabs[$key] : [];
            $labStatus = (string) ($entry['status'] ?? 'pending');
            $normalizedLabs[$key] = [
                'label' => $meta['label'],
                'status' => in_array($labStatus, ['pending', 'normal', 'abnormal', 'reactive', 'na'], true)
                    ? $labStatus
                    : 'pending',
                'notes' => trim((string) ($entry['notes'] ?? '')),
            ];
        }

        $fromStatus = $application->status;
        $toStatus = $fromStatus;
        $verdict = $validated['fitness_status'];

        if ($verdict !== 'pending' && in_array($fromStatus, [
            StaffApplication::STATUS_APPLIED,
            StaffApplication::STATUS_SHORTLISTED,
            StaffApplication::STATUS_INTERVIEWED,
            StaffApplication::STATUS_SELECTED,
            StaffApplication::STATUS_ON_HOLD,
        ], true)) {
            $toStatus = StaffApplication::STATUS_MEDICAL_FITNESS;
        }

        $update = [
            'fitness_status' => $verdict,
            'fitness_exam_date' => $validated['fitness_exam_date'] ?? ($verdict !== 'pending' ? now('Asia/Kolkata')->toDateString() : null),
            'fitness_doctor_name' => $this->cleanText($validated['fitness_doctor_name'] ?? ($user->isDoctor() ? $user->name : null)),
            'fitness_doctor_reg_no' => $this->cleanText($validated['fitness_doctor_reg_no'] ?? ($user->isDoctor() ? $user->doctor_reg_no : null)),
            'fitness_height_cm' => $heightCm,
            'fitness_weight_kg' => $weightKg,
            'fitness_bmi' => $bmi,
            'fitness_blood_group' => $this->cleanText($validated['fitness_blood_group'] ?? null),
            'fitness_bp' => $this->cleanText($validated['fitness_bp'] ?? null),
            'fitness_pulse' => $this->cleanText($validated['fitness_pulse'] ?? null),
            'fitness_spo2' => $this->cleanText($validated['fitness_spo2'] ?? null),
            'fitness_vision_left' => $this->cleanText($validated['fitness_vision_left'] ?? null),
            'fitness_vision_right' => $this->cleanText($validated['fitness_vision_right'] ?? null),
            'fitness_color_vision' => $this->cleanText($validated['fitness_color_vision'] ?? null),
            'fitness_hearing' => $this->cleanText($validated['fitness_hearing'] ?? null),
            'fitness_general_exam' => $this->cleanText($validated['fitness_general_exam'] ?? null),
            'fitness_systemic_exam' => $this->cleanText($validated['fitness_systemic_exam'] ?? null),
            'fitness_past_history' => $this->cleanText($validated['fitness_past_history'] ?? null),
            'fitness_allergies' => $this->cleanText($validated['fitness_allergies'] ?? null),
            'fitness_current_meds' => $this->cleanText($validated['fitness_current_meds'] ?? null),
            'fitness_lab_checks' => $normalizedLabs,
            'fitness_hep_b_status' => $this->cleanText($validated['fitness_hep_b_status'] ?? null),
            'fitness_immunization_notes' => $this->cleanText($validated['fitness_immunization_notes'] ?? null),
            'fitness_restrictions' => $this->cleanText($validated['fitness_restrictions'] ?? null),
            'fitness_recheck_date' => $validated['fitness_recheck_date'] ?? null,
            'fitness_remarks' => $this->cleanText($validated['fitness_remarks'] ?? null),
            'status' => $toStatus,
            'updated_by' => $user->id,
        ];

        if ($toStatus !== $fromStatus) {
            $update['previous_status'] = $fromStatus;
        }

        DB::transaction(function () use ($application, &$update, $verdict, $user) {
            if ($verdict !== 'pending') {
                if (!$application->fitness_cert_no) {
                    $update['fitness_cert_no'] = StaffApplication::generateSequenceNumber('fitness_cert_no', 'GH-MF');
                }
                $update['fitness_certified_at'] = now();
                $update['fitness_certified_by'] = $user->id;
            }
            $application->update($update);
        });

        $verdictLabel = StaffApplication::FITNESS_STATUSES[$verdict] ?? $verdict;
        $summary = "Medical fitness updated — {$verdictLabel}"
            .($application->fitness_cert_no ? " (Cert: {$application->fitness_cert_no})" : '');

        $application->recordActivity('medical_fitness_updated', $summary, $update['fitness_remarks'], $fromStatus, $toStatus, $user->id);
        AuditService::log('recruitment.medical_fitness_updated', 'StaffApplication', $application->id, "{$summary}: {$application->application_no}");

        return redirect()->route('recruitment.show', [$application, 'tab' => 'medical_fitness'])
            ->with('status', "{$summary}.");
    }

    public function updateAppointment(Request $request, StaffApplication $application): RedirectResponse
    {
        $user = $this->authorizeManage($request);

        $validated = $request->validate([
            'appointed_designation' => ['required', 'string', 'max:160'],
            'appointed_department' => ['required', 'string', 'max:120'],
            'offered_salary' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'appointment_date' => ['required', 'date'],
            'expected_joining_date' => ['nullable', 'date'],
            'reporting_to' => ['nullable', 'string', 'max:160'],
            'probation_months' => ['nullable', 'integer', 'min:0', 'max:36'],
            'notice_period_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'assigned_shift' => ['nullable', 'string', 'max:30'],
            'job_summary' => ['nullable', 'string', 'max:5000'],
            'appointment_terms' => ['nullable', 'string', 'max:8000'],
            'offer_acceptance_status' => ['required', Rule::in(array_keys(StaffApplication::OFFER_ACCEPTANCE_STATUSES))],
            'offer_accepted_at' => ['nullable', 'date'],
            'issue_order' => ['nullable', 'boolean'],
        ]);

        $fromStatus = $application->status;
        $toStatus = $fromStatus;
        $issueOrder = !empty($validated['issue_order']);

        if ($issueOrder && $fromStatus !== StaffApplication::STATUS_JOINED) {
            $toStatus = StaffApplication::STATUS_APPOINTED;
        }
        if ($validated['offer_acceptance_status'] === 'declined' && $fromStatus !== StaffApplication::STATUS_JOINED) {
            $toStatus = StaffApplication::STATUS_WITHDRAWN;
        }

        $update = [
            'appointed_designation' => trim($validated['appointed_designation']),
            'appointed_department' => trim($validated['appointed_department']),
            'offered_salary' => $validated['offered_salary'] ?? null,
            'appointment_date' => $validated['appointment_date'],
            'expected_joining_date' => $validated['expected_joining_date'] ?? null,
            'reporting_to' => $this->cleanText($validated['reporting_to'] ?? null),
            'probation_months' => $validated['probation_months'] ?? null,
            'notice_period_days' => $validated['notice_period_days'] ?? null,
            'assigned_shift' => $this->cleanText($validated['assigned_shift'] ?? 'General'),
            'job_summary' => $this->cleanText($validated['job_summary'] ?? null),
            'appointment_terms' => $this->cleanText($validated['appointment_terms'] ?? null),
            'offer_acceptance_status' => $validated['offer_acceptance_status'],
            'offer_accepted_at' => $validated['offer_accepted_at'] ?? ($validated['offer_acceptance_status'] === 'accepted' ? now('Asia/Kolkata')->toDateString() : null),
            'status' => $toStatus,
            'updated_by' => $user->id,
        ];

        if ($toStatus !== $fromStatus) {
            $update['previous_status'] = $fromStatus;
        }

        DB::transaction(function () use ($application, &$update, $issueOrder, $user) {
            if ($issueOrder || !$application->appointment_no) {
                $update['appointment_no'] = $application->appointment_no
                    ?: StaffApplication::generateSequenceNumber('appointment_no', 'GH-APT');
                $update['appointed_at'] = $application->appointed_at ?? now();
                $update['appointed_by'] = $user->id;
            }
            $application->update($update);
        });

        $summary = $issueOrder
            ? "Appointment order {$application->appointment_no} issued for {$application->appointed_designation}"
            : 'Appointment details saved';

        $application->recordActivity('appointment_updated', $summary, null, $fromStatus, $toStatus, $user->id);
        AuditService::log('recruitment.appointment_updated', 'StaffApplication', $application->id, "{$summary} ({$application->application_no})");

        return redirect()->route('recruitment.show', [$application, 'tab' => 'appointment'])
            ->with('status', "{$summary}.");
    }

    public function updateOnboarding(Request $request, StaffApplication $application): RedirectResponse
    {
        $user = $this->authorizeManage($request);

        $validated = $request->validate([
            'actual_joining_date' => ['nullable', 'date'],
            'induction_date' => ['nullable', 'date'],
            'induction_completed' => ['nullable', 'boolean'],
            'credential_checklist' => ['nullable', 'array'],
            'credential_checklist.*.verified' => ['nullable', 'boolean'],
            'credential_checklist.*.notes' => ['nullable', 'string', 'max:255'],
            'mark_as_joined' => ['nullable', 'boolean'],
        ]);

        $incoming = is_array($validated['credential_checklist'] ?? null) ? $validated['credential_checklist'] : [];
        $normalized = [];
        foreach (StaffApplication::DEFAULT_CREDENTIAL_CHECKLIST as $key => $meta) {
            $entry = is_array($incoming[$key] ?? null) ? $incoming[$key] : [];
            $normalized[$key] = [
                'label' => $meta['label'],
                'verified' => !empty($entry['verified']),
                'notes' => trim((string) ($entry['notes'] ?? '')),
            ];
        }

        $fromStatus = $application->status;
        $markJoined = !empty($validated['mark_as_joined']);
        $toStatus = $markJoined ? StaffApplication::STATUS_JOINED : $fromStatus;

        $update = [
            'actual_joining_date' => $validated['actual_joining_date'] ?? ($markJoined ? now('Asia/Kolkata')->toDateString() : null),
            'induction_date' => $validated['induction_date'] ?? null,
            'induction_completed' => !empty($validated['induction_completed']),
            'credential_checklist' => $normalized,
            'status' => $toStatus,
            'updated_by' => $user->id,
        ];

        if ($toStatus !== $fromStatus) {
            $update['previous_status'] = $fromStatus;
        }

        DB::transaction(function () use ($application, &$update, $markJoined, $user) {
            if ($markJoined) {
                $update['employee_code'] = $application->employee_code
                    ?: StaffApplication::generateSequenceNumber('employee_code', 'GH-EMP');
                $update['joined_at'] = $application->joined_at ?? now();
                $update['onboarded_by'] = $user->id;
            }
            $application->update($update);
        });

        $summary = $markJoined
            ? "Candidate marked as Joined (Employee ID: {$application->employee_code})"
            : 'Onboarding checklist updated';

        $application->recordActivity('onboarding_updated', $summary, null, $fromStatus, $toStatus, $user->id);
        AuditService::log('recruitment.onboarding_updated', 'StaffApplication', $application->id, "{$summary} ({$application->application_no})");

        return redirect()->route('recruitment.show', [$application, 'tab' => 'onboarding'])
            ->with('status', "{$summary}.");
    }

    public function syncToAttendance(Request $request, StaffApplication $application): RedirectResponse
    {
        $user = $this->authorizeManage($request);

        if ($application->attendance_member_id && StaffAttendanceMember::whereKey($application->attendance_member_id)->exists()) {
            return redirect()->route('recruitment.show', [$application, 'tab' => 'onboarding'])
                ->with('status', 'This staff member is already linked to the Daily Attendance roster.');
        }

        $member = DB::transaction(function () use ($application, $user) {
            $existing = StaffAttendanceMember::query()
                ->where('name', $application->full_name)
                ->when($application->phone, fn ($q) => $q->where('phone', $application->phone))
                ->first();

            if (!$existing) {
                $existing = StaffAttendanceMember::create([
                    'name' => $application->full_name,
                    'role_label' => $application->appointed_designation ?: $application->position_applied,
                    'department' => $application->appointed_department ?: $application->department,
                    'phone' => $application->phone,
                    'default_shift' => $application->assigned_shift ?: ($application->preferred_shift ?: 'General'),
                    'is_active' => true,
                    'created_by' => $user->id,
                ]);
            }

            $application->update([
                'attendance_member_id' => $existing->id,
                'updated_by' => $user->id,
            ]);

            $application->recordActivity(
                'attendance_synced',
                "Added & linked to Daily Attendance Roster ({$existing->name})",
                null,
                $application->status,
                $application->status,
                $user->id
            );

            AuditService::log(
                'recruitment.attendance_synced',
                'StaffApplication',
                $application->id,
                "Synced recruited staff {$application->full_name} to attendance roster (Member #{$existing->id})"
            );

            return $existing;
        });

        return redirect()->route('recruitment.show', [$application, 'tab' => 'onboarding'])
            ->with('status', "'{$member->name}' is now linked to the Daily Attendance roster.");
    }

    public function updateStatus(Request $request, StaffApplication $application): RedirectResponse
    {
        $user = $this->authorizeManage($request);

        $validated = $request->validate([
            'status' => ['required', Rule::in(StaffApplication::STATUSES)],
            'status_reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $fromStatus = $application->status;
        $toStatus = $validated['status'];

        if ($toStatus === $fromStatus && empty($validated['status_reason'])) {
            return back();
        }

        $application->update([
            'status' => $toStatus,
            'previous_status' => $fromStatus !== $toStatus ? $fromStatus : $application->previous_status,
            'status_reason' => $this->cleanText($validated['status_reason'] ?? null),
            'updated_by' => $user->id,
        ]);

        $fromLabel = StaffApplication::STATUS_LABELS[$fromStatus] ?? $fromStatus;
        $toLabel = StaffApplication::STATUS_LABELS[$toStatus] ?? $toStatus;
        $summary = "Stage changed: {$fromLabel} → {$toLabel}";

        $application->recordActivity('status_changed', $summary, $this->cleanText($validated['status_reason'] ?? null), $fromStatus, $toStatus, $user->id);
        AuditService::log('recruitment.status_changed', 'StaffApplication', $application->id, "{$summary} ({$application->application_no})");

        return back()->with('status', "{$summary}.");
    }

    public function storeDocument(Request $request, StaffApplication $application): RedirectResponse
    {
        $user = $this->authorizeManage($request);

        $validated = $request->validate([
            'category' => ['required', Rule::in(array_keys(RecruitmentDocument::CATEGORIES))],
            'title' => ['nullable', 'string', 'max:160'],
            'document_file' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx'],
        ]);

        $file = $request->file('document_file');
        $rawOriginalName = basename((string) $file->getClientOriginalName());
        $originalName = SecurityInputSanitizer::cleanText($rawOriginalName, 255) ?: 'document';
        $extension = strtolower($file->getClientOriginalExtension() ?: 'bin');
        $safeBase = Str::slug(pathinfo($originalName, PATHINFO_FILENAME)) ?: 'document';
        $storedName = $safeBase.'_'.uniqid().'.'.$extension;
        $diskPath = $file->storeAs("recruitment/{$application->id}", $storedName, 'local');

        $title = SecurityInputSanitizer::cleanText((string) ($validated['title'] ?? ''), 160);
        if ($title === '') {
            $title = RecruitmentDocument::CATEGORIES[$validated['category']] ?? $originalName;
        }

        $doc = $application->documents()->create([
            'category' => $validated['category'],
            'title' => $title,
            'original_name' => $originalName,
            'disk_path' => $diskPath,
            'mime_type' => $file->getMimeType() ?: $file->getClientMimeType(),
            'file_size_bytes' => (int) $file->getSize(),
            'uploaded_by' => $user->id,
        ]);

        $application->recordActivity(
            'document_uploaded',
            "Uploaded document: {$doc->title} ({$originalName})",
            null,
            $application->status,
            $application->status,
            $user->id
        );

        AuditService::log(
            'recruitment.document_uploaded',
            'RecruitmentDocument',
            $doc->id,
            "Uploaded '{$doc->title}' for application {$application->application_no}"
        );

        return redirect()->route('recruitment.show', [$application, 'tab' => 'documents'])
            ->with('status', "Document '{$doc->title}' uploaded.");
    }

    public function downloadDocument(Request $request, StaffApplication $application, RecruitmentDocument $document): StreamedResponse
    {
        $this->authorizeView($request);

        if ((int) $document->application_id !== (int) $application->id) {
            abort(404);
        }

        if (!Storage::disk('local')->exists($document->disk_path)) {
            abort(404, 'Document file is no longer available on disk.');
        }

        return Storage::disk('local')->download($document->disk_path, $document->original_name);
    }

    public function destroyDocument(Request $request, StaffApplication $application, RecruitmentDocument $document): RedirectResponse
    {
        $user = $this->authorizeManage($request);

        if ((int) $document->application_id !== (int) $application->id) {
            abort(404);
        }

        if ($document->disk_path && Storage::disk('local')->exists($document->disk_path)) {
            Storage::disk('local')->delete($document->disk_path);
        }

        $title = $document->title;
        $document->delete();

        $application->recordActivity(
            'document_deleted',
            "Removed document: {$title}",
            null,
            $application->status,
            $application->status,
            $user->id
        );

        AuditService::log(
            'recruitment.document_deleted',
            'StaffApplication',
            $application->id,
            "Deleted document '{$title}' from {$application->application_no}"
        );

        return redirect()->route('recruitment.show', [$application, 'tab' => 'documents'])
            ->with('status', "Document '{$title}' deleted.");
    }

    public function pdf(
        Request $request,
        StaffApplication $application,
        DocumentPackPdfService $pdfService,
        ?string $type = 'dossier'
    ): HttpResponse {
        $this->authorizeView($request);

        $application->load([
            'shortlistedByUser:id,name',
            'selectedByUser:id,name',
            'fitnessCertifiedByUser:id,name,doctor_reg_no',
            'appointedByUser:id,name',
            'onboardedByUser:id,name',
        ]);

        $normalizedType = strtolower(trim((string) ($type ?: 'dossier')));
        $safeAppNo = preg_replace('/[^A-Za-z0-9_\-]/', '_', $application->application_no);
        $safeName = trim((string) preg_replace('/_+/', '_', preg_replace('/[^A-Za-z0-9_\-]/', '_', $application->full_name)), '_');

        $aptRef = $application->appointment_no ?: $application->application_no;
        $map = [
            'application-form' => [
                'view' => 'pdf.recruitment.application-form',
                'title' => "GURU HOSPITAL — Employment Application Form ({$application->application_no})",
                'file' => "Guru_Application_{$safeAppNo}_{$safeName}.pdf",
            ],
            'selection-sheet' => [
                'view' => 'pdf.recruitment.selection-sheet',
                'title' => "GURU HOSPITAL — Interview & Selection Sheet ({$application->application_no})",
                'file' => "Guru_Selection_{$safeAppNo}_{$safeName}.pdf",
            ],
            'medical-fitness' => [
                'view' => 'pdf.recruitment.medical-fitness',
                'title' => "GURU HOSPITAL — Pre-Employment Medical Fitness ({$application->application_no})",
                'file' => "Guru_Medical_Fitness_{$safeAppNo}_{$safeName}.pdf",
            ],
            'appointment-order' => [
                'view' => 'pdf.recruitment.appointment-order',
                'title' => "GURU HOSPITAL — Appointment Order ({$aptRef})",
                'file' => "Guru_Appointment_{$safeAppNo}_{$safeName}.pdf",
            ],
            'dossier' => [
                'view' => 'pdf.recruitment.dossier',
                'title' => "GURU HOSPITAL — Staff Recruitment Dossier ({$application->application_no})",
                'file' => "Guru_Recruitment_Dossier_{$safeAppNo}_{$safeName}.pdf",
            ],
        ];

        $meta = $map[$normalizedType] ?? $map['dossier'];
        $html = view($meta['view'], [
            'application' => $application,
            'labChecks' => $application->resolvedLabChecks(),
            'credentialChecklist' => $application->resolvedCredentialChecklist(),
            'logoBase64' => $this->logoBase64(),
        ])->render();

        $output = $pdfService->generatePortraitPdfWithPlaywright($html, $meta['title']);
        $isInline = $request->boolean('inline') || $request->query('mode') === 'inline';
        $disposition = $isInline ? 'inline' : 'attachment';

        AuditService::log(
            'recruitment.pdf_exported',
            'StaffApplication',
            $application->id,
            "Exported recruitment PDF ({$normalizedType}) for {$application->application_no}"
        );

        return response($output, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$meta['file']}\"",
            'Content-Length' => strlen($output),
            'Cache-Control' => 'private, no-cache, no-store, must-revalidate',
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $this->authorizeManage($request);

        $rows = $this->buildFilteredQuery(
            trim((string) $request->query('search', '')),
            trim((string) $request->query('status', 'all')),
            trim((string) $request->query('department', '')),
            trim((string) $request->query('fitness_status', '')),
            trim((string) $request->query('employment_type', '')),
            trim((string) $request->query('from_date', '')),
            trim((string) $request->query('to_date', ''))
        )
            ->latest('application_date')
            ->latest('id')
            ->get();

        $filename = 'staff_recruitment_'.date('Y-m-d_His').'.csv';

        AuditService::log(
            'recruitment.csv_exported',
            'StaffApplication',
            null,
            "Exported {$rows->count()} staff recruitment record(s) as CSV"
        );

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, CsvSanitizer::row([
                'Application No', 'Application Date', 'Full Name', 'Gender', 'Age', 'Phone', 'Email',
                'Position Applied', 'Department', 'Employment Type', 'Qualification', 'Experience (Yrs)',
                'Registration No', 'Source', 'Stage / Status', 'Interview Date', 'Score (/40)',
                'Selection Decision', 'Medical Fitness', 'Fitness Cert No', 'Fitness Exam Date',
                'Appointment No', 'Appointment Date', 'Offered Salary', 'Expected Joining',
                'Actual Joining', 'Employee Code', 'Induction Completed',
            ]));

            foreach ($rows as $app) {
                fputcsv($out, CsvSanitizer::row([
                    $app->application_no,
                    $app->application_date?->format('d.m.Y') ?? '',
                    $app->full_name,
                    $app->gender ?? '',
                    $app->age ?? '',
                    $app->phone,
                    $app->email ?? '',
                    $app->position_applied,
                    $app->department,
                    $app->employment_type_label,
                    $app->qualification ?? '',
                    $app->experience_years ?? '',
                    $app->registration_no ?? '',
                    $app->source ?? '',
                    $app->status_label,
                    $app->interview_at?->format('d.m.Y h:i A') ?? '',
                    $app->total_score ?? '',
                    $app->selection_decision ? (StaffApplication::SELECTION_DECISIONS[$app->selection_decision] ?? $app->selection_decision) : '',
                    $app->fitness_status_label,
                    $app->fitness_cert_no ?? '',
                    $app->fitness_exam_date?->format('d.m.Y') ?? '',
                    $app->appointment_no ?? '',
                    $app->appointment_date?->format('d.m.Y') ?? '',
                    $app->offered_salary ?? '',
                    $app->expected_joining_date?->format('d.m.Y') ?? '',
                    $app->actual_joining_date?->format('d.m.Y') ?? '',
                    $app->employee_code ?? '',
                    $app->induction_completed ? 'Yes' : 'No',
                ]));
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function destroy(Request $request, StaffApplication $application): RedirectResponse
    {
        $this->authorizeManage($request);

        $appNo = $application->application_no;
        $name = $application->full_name;
        $folder = "recruitment/{$application->id}";

        $application->delete();

        if (Storage::disk('local')->exists($folder)) {
            Storage::disk('local')->deleteDirectory($folder);
        }

        AuditService::log(
            'recruitment.application_deleted',
            'StaffApplication',
            null,
            "Deleted staff application {$appNo} ({$name})"
        );

        return redirect()->route('recruitment.index')
            ->with('status', "Application {$appNo} ({$name}) removed.");
    }

    private function validateApplicationPayload(Request $request): array
    {
        $validated = $request->validate([
            'application_date' => ['required', 'date'],
            'source' => ['nullable', 'string', 'max:60'],
            'full_name' => ['required', 'string', 'max:160'],
            'gender' => ['nullable', Rule::in(['Female', 'Male', 'Other'])],
            'date_of_birth' => ['nullable', 'date'],
            'age' => ['nullable', 'integer', 'min:16', 'max:90'],
            'phone' => ['required', 'string', 'max:30'],
            'alternate_phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:160'],
            'address' => ['nullable', 'string', 'max:1500'],
            'emergency_contact_name' => ['nullable', 'string', 'max:160'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:30'],
            'position_applied' => ['required', 'string', 'max:160'],
            'department' => ['required', 'string', 'max:120'],
            'employment_type' => ['required', Rule::in(array_keys(StaffApplication::EMPLOYMENT_TYPES))],
            'preferred_shift' => ['nullable', 'string', 'max:30'],
            'qualification' => ['nullable', 'string', 'max:255'],
            'specialization' => ['nullable', 'string', 'max:160'],
            'experience_years' => ['nullable', 'numeric', 'min:0', 'max:60'],
            'current_employer' => ['nullable', 'string', 'max:160'],
            'registration_no' => ['nullable', 'string', 'max:80'],
            'registration_council' => ['nullable', 'string', 'max:160'],
            'expected_salary' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'available_from' => ['nullable', 'date'],
            'references_info' => ['nullable', 'string', 'max:2000'],
            'applicant_notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $validated['full_name'] = trim($validated['full_name']);
        $validated['phone'] = trim($validated['phone']);
        $validated['position_applied'] = trim($validated['position_applied']);
        $validated['department'] = trim($validated['department']);
        $validated['preferred_shift'] = $this->cleanText($validated['preferred_shift'] ?? 'General') ?: 'General';

        return $validated;
    }

    private function buildFilteredQuery(
        string $search,
        string $statusFilter,
        string $departmentFilter,
        string $fitnessFilter,
        string $employmentFilter,
        string $fromDate,
        string $toDate
    ): Builder {
        return StaffApplication::query()
            ->when($statusFilter !== '' && $statusFilter !== 'all', function (Builder $q) use ($statusFilter) {
                if ($statusFilter === 'closed') {
                    $q->whereIn('status', ['rejected', 'withdrawn', 'on_hold']);
                } else {
                    $q->where('status', $statusFilter);
                }
            })
            ->when($departmentFilter !== '', fn (Builder $q) => $q->where('department', $departmentFilter))
            ->when($fitnessFilter !== '', fn (Builder $q) => $q->where('fitness_status', $fitnessFilter))
            ->when($employmentFilter !== '', fn (Builder $q) => $q->where('employment_type', $employmentFilter))
            ->when($fromDate !== '', fn (Builder $q) => $q->whereDate('application_date', '>=', $fromDate))
            ->when($toDate !== '', fn (Builder $q) => $q->whereDate('application_date', '<=', $toDate))
            ->when($search !== '', function (Builder $q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function (Builder $sub) use ($like) {
                    $sub->where('application_no', 'like', $like)
                        ->orWhere('full_name', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('position_applied', 'like', $like)
                        ->orWhere('department', 'like', $like)
                        ->orWhere('qualification', 'like', $like)
                        ->orWhere('registration_no', 'like', $like)
                        ->orWhere('appointment_no', 'like', $like)
                        ->orWhere('fitness_cert_no', 'like', $like)
                        ->orWhere('employee_code', 'like', $like);
                });
            });
    }

    private function serializeApplicationSummary(StaffApplication $app): array
    {
        return [
            'id' => $app->id,
            'application_no' => $app->application_no,
            'appointment_no' => $app->appointment_no,
            'fitness_cert_no' => $app->fitness_cert_no,
            'employee_code' => $app->employee_code,
            'status' => $app->status,
            'status_label' => $app->status_label,
            'application_date' => $app->application_date?->format('Y-m-d'),
            'full_name' => $app->full_name,
            'gender' => $app->gender,
            'age' => $app->age,
            'phone' => $app->phone,
            'email' => $app->email,
            'position_applied' => $app->position_applied,
            'department' => $app->department,
            'employment_type' => $app->employment_type,
            'employment_type_label' => $app->employment_type_label,
            'qualification' => $app->qualification,
            'experience_years' => $app->experience_years,
            'registration_no' => $app->registration_no,
            'total_score' => $app->total_score,
            'selection_decision' => $app->selection_decision,
            'fitness_status' => $app->fitness_status,
            'fitness_status_label' => $app->fitness_status_label,
            'interview_at' => $app->interview_at?->format('Y-m-d\TH:i'),
            'expected_joining_date' => $app->expected_joining_date?->format('Y-m-d'),
            'actual_joining_date' => $app->actual_joining_date?->format('Y-m-d'),
            'documents_count' => (int) ($app->documents_count ?? 0),
        ];
    }

    private function serializeApplicationDetail(StaffApplication $app): array
    {
        return [
            ...$app->toArray(),
            'status_label' => $app->status_label,
            'fitness_status_label' => $app->fitness_status_label,
            'employment_type_label' => $app->employment_type_label,
            'fitness_lab_checks' => $app->resolvedLabChecks(),
            'credential_checklist' => $app->resolvedCredentialChecklist(),
            'documents' => $app->documents->map(fn (RecruitmentDocument $d) => [
                'id' => $d->id,
                'category' => $d->category,
                'category_label' => RecruitmentDocument::CATEGORIES[$d->category] ?? $d->category,
                'title' => $d->title,
                'original_name' => $d->original_name,
                'mime_type' => $d->mime_type,
                'human_size' => $d->humanFileSize(),
                'uploaded_by_name' => $d->uploader?->name,
                'created_at' => $d->created_at?->toIso8601String(),
            ])->values()->all(),
            'activities' => $app->activities->map(fn ($a) => [
                'id' => $a->id,
                'event_type' => $a->event_type,
                'from_status' => $a->from_status,
                'to_status' => $a->to_status,
                'summary' => $a->summary,
                'notes' => $a->notes,
                'acted_by_name' => $a->actor?->name,
                'created_at' => $a->created_at?->toIso8601String(),
            ])->values()->all(),
            'shortlisted_by_name' => $app->shortlistedByUser?->name,
            'selected_by_name' => $app->selectedByUser?->name,
            'fitness_certified_by_name' => $app->fitnessCertifiedByUser?->name,
            'appointed_by_name' => $app->appointedByUser?->name,
            'onboarded_by_name' => $app->onboardedByUser?->name,
            'attendance_member' => $app->attendanceMember ? [
                'id' => $app->attendanceMember->id,
                'name' => $app->attendanceMember->name,
                'department' => $app->attendanceMember->department,
                'default_shift' => $app->attendanceMember->default_shift,
                'is_active' => (bool) $app->attendanceMember->is_active,
            ] : null,
        ];
    }

    private function sharedOptions(): array
    {
        return [
            'statuses' => StaffApplication::STATUS_LABELS,
            'employment_types' => StaffApplication::EMPLOYMENT_TYPES,
            'sources' => StaffApplication::APPLICATION_SOURCES,
            'shifts' => StaffAttendanceMember::SHIFTS,
            'interview_modes' => StaffApplication::INTERVIEW_MODES,
            'selection_decisions' => StaffApplication::SELECTION_DECISIONS,
            'fitness_statuses' => StaffApplication::FITNESS_STATUSES,
            'hep_b_statuses' => StaffApplication::HEP_B_STATUSES,
            'offer_acceptance_statuses' => StaffApplication::OFFER_ACCEPTANCE_STATUSES,
            'document_categories' => RecruitmentDocument::CATEGORIES,
            'blood_groups' => ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-', 'Unknown'],
        ];
    }

    private function knownDepartments(): array
    {
        $defaults = [
            'Obstetrics & Gynaecology',
            'Urology',
            'General Surgery',
            'General Medicine',
            'Paediatrics',
            'Anaesthesiology',
            'Nursing',
            'Operation Theatre (OT)',
            'Laboratory',
            'Pharmacy',
            'Radiology / Imaging',
            'Medical Records (MRD)',
            'Front Office / Reception',
            'Accounts & Billing',
            'Administration & HR',
            'Housekeeping',
            'Security & Maintenance',
        ];

        $existing = StaffApplication::query()
            ->whereNotNull('department')
            ->where('department', '!=', '')
            ->distinct()
            ->pluck('department')
            ->all();

        $merged = array_values(array_unique(array_merge($defaults, $existing)));
        sort($merged);

        return $merged;
    }

    private function logoBase64(): string
    {
        $logoPath = public_path('images/guru-hospital-logo.png');
        return is_file($logoPath)
            ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoPath))
            : '';
    }

    private function cleanText(?string $value): ?string
    {
        return SecurityInputSanitizer::cleanNullableMultilineText($value);
    }

    private function authorizeView(Request $request): User
    {
        $user = $request->user();
        if (!$user || !$user->canViewRecruitment()) {
            abort(403, 'You do not have permission to access Staff Recruitment.');
        }

        return $user;
    }

    private function authorizeManage(Request $request): User
    {
        $user = $request->user();
        if (!$user || !$user->canManageRecruitment()) {
            abort(403, 'Only Administrators can manage staff recruitment applications and appointments.');
        }

        return $user;
    }

    private function authorizeMedicalFitness(Request $request): User
    {
        $user = $request->user();
        if (!$user || !$user->canAssessMedicalFitness()) {
            abort(403, 'Only Administrators or Medical Officers / Doctors can record pre-employment medical fitness.');
        }

        return $user;
    }
}
