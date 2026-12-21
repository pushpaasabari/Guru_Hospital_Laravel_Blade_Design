<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class StaffApplication extends Model
{
    public const STATUS_APPLIED = 'applied';
    public const STATUS_SHORTLISTED = 'shortlisted';
    public const STATUS_INTERVIEWED = 'interviewed';
    public const STATUS_SELECTED = 'selected';
    public const STATUS_MEDICAL_FITNESS = 'medical_fitness';
    public const STATUS_APPOINTED = 'appointed';
    public const STATUS_JOINED = 'joined';
    public const STATUS_ON_HOLD = 'on_hold';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_WITHDRAWN = 'withdrawn';

    public const STATUSES = [
        self::STATUS_APPLIED,
        self::STATUS_SHORTLISTED,
        self::STATUS_INTERVIEWED,
        self::STATUS_SELECTED,
        self::STATUS_MEDICAL_FITNESS,
        self::STATUS_APPOINTED,
        self::STATUS_JOINED,
        self::STATUS_ON_HOLD,
        self::STATUS_REJECTED,
        self::STATUS_WITHDRAWN,
    ];

    public const STATUS_LABELS = [
        self::STATUS_APPLIED => 'Application Received',
        self::STATUS_SHORTLISTED => 'Shortlisted',
        self::STATUS_INTERVIEWED => 'Interviewed',
        self::STATUS_SELECTED => 'Selected',
        self::STATUS_MEDICAL_FITNESS => 'Medical Fitness',
        self::STATUS_APPOINTED => 'Appointed',
        self::STATUS_JOINED => 'Joined / Onboarded',
        self::STATUS_ON_HOLD => 'On Hold',
        self::STATUS_REJECTED => 'Rejected',
        self::STATUS_WITHDRAWN => 'Withdrawn',
    ];

    public const EMPLOYMENT_TYPES = [
        'full_time' => 'Full-Time',
        'part_time' => 'Part-Time',
        'visiting' => 'Visiting / Consultant',
        'contract' => 'Contract',
        'intern' => 'Trainee / Intern',
    ];

    public const APPLICATION_SOURCES = [
        'Walk-In',
        'Staff Referral',
        'Newspaper / Print Ad',
        'Job Portal',
        'Campus Placement',
        'Agency',
        'Direct Email / WhatsApp',
        'Other',
    ];

    public const INTERVIEW_MODES = [
        'In-Person',
        'Video Call',
        'Phone',
        'Practical / Skill Test',
    ];

    public const SELECTION_DECISIONS = [
        'selected' => 'Selected',
        'waitlisted' => 'Waitlisted',
        'hold' => 'On Hold',
        'rejected' => 'Not Selected / Rejected',
    ];

    public const FITNESS_STATUSES = [
        'pending' => 'Pending Examination',
        'fit' => 'Medically Fit',
        'fit_with_restrictions' => 'Fit with Restrictions',
        'temporarily_unfit' => 'Temporarily Unfit',
        'unfit' => 'Medically Unfit',
    ];

    public const HEP_B_STATUSES = [
        'Not Vaccinated',
        'Partial (Dose 1/2)',
        'Completed (3 Doses)',
        'Booster Given',
        'Unknown',
    ];

    public const OFFER_ACCEPTANCE_STATUSES = [
        'pending' => 'Pending Response',
        'accepted' => 'Accepted',
        'declined' => 'Declined',
    ];

    public const DEFAULT_LAB_CHECKS = [
        'cbc_hb' => ['label' => 'CBC / Haemoglobin', 'status' => 'pending', 'notes' => ''],
        'blood_sugar' => ['label' => 'Blood Sugar (RBS / FBS)', 'status' => 'pending', 'notes' => ''],
        'chest_xray' => ['label' => 'Chest X-Ray (CXR PA)', 'status' => 'pending', 'notes' => ''],
        'urine_routine' => ['label' => 'Urine Routine & Microscopy', 'status' => 'pending', 'notes' => ''],
        'hbsag' => ['label' => 'HBsAg Screening', 'status' => 'pending', 'notes' => ''],
        'hiv' => ['label' => 'HIV Screening (Confidential)', 'status' => 'pending', 'notes' => ''],
        'hcv' => ['label' => 'HCV Screening', 'status' => 'pending', 'notes' => ''],
        'ecg' => ['label' => 'ECG (if age > 35 / indicated)', 'status' => 'pending', 'notes' => ''],
    ];

    public const DEFAULT_CREDENTIAL_CHECKLIST = [
        'application_signed' => ['label' => 'Signed Application Form', 'verified' => false, 'notes' => ''],
        'id_proof' => ['label' => 'Government ID Proof (Aadhaar / Voter ID)', 'verified' => false, 'notes' => ''],
        'pan_bank' => ['label' => 'PAN Card & Bank Account Details', 'verified' => false, 'notes' => ''],
        'educational_certs' => ['label' => 'Educational Qualification Certificates', 'verified' => false, 'notes' => ''],
        'council_reg' => ['label' => 'Council / Professional Registration (if applicable)', 'verified' => false, 'notes' => ''],
        'experience_letter' => ['label' => 'Previous Experience / Relieving Letter', 'verified' => false, 'notes' => ''],
        'photos' => ['label' => 'Passport-Size Photographs', 'verified' => false, 'notes' => ''],
        'signed_appointment' => ['label' => 'Signed Appointment Order & Job Description', 'verified' => false, 'notes' => ''],
        'medical_fitness_cert' => ['label' => 'Signed Pre-Employment Medical Fitness Certificate', 'verified' => false, 'notes' => ''],
        'code_of_conduct' => ['label' => 'Confidentiality & Code of Conduct Acknowledgment', 'verified' => false, 'notes' => ''],
    ];

    protected $fillable = [
        'application_no',
        'appointment_no',
        'fitness_cert_no',
        'employee_code',
        'status',
        'previous_status',
        'status_reason',
        'application_date',
        'source',
        'full_name',
        'gender',
        'date_of_birth',
        'age',
        'phone',
        'alternate_phone',
        'email',
        'address',
        'emergency_contact_name',
        'emergency_contact_phone',
        'position_applied',
        'department',
        'employment_type',
        'preferred_shift',
        'qualification',
        'specialization',
        'experience_years',
        'current_employer',
        'registration_no',
        'registration_council',
        'expected_salary',
        'available_from',
        'references_info',
        'applicant_notes',
        'shortlisted_at',
        'shortlisted_by',
        'screening_notes',
        'interview_at',
        'interview_mode',
        'interviewer_name',
        'score_technical',
        'score_communication',
        'score_experience',
        'score_credentials',
        'total_score',
        'selection_decision',
        'selection_remarks',
        'selected_at',
        'selected_by',
        'fitness_status',
        'fitness_exam_date',
        'fitness_doctor_name',
        'fitness_doctor_reg_no',
        'fitness_height_cm',
        'fitness_weight_kg',
        'fitness_bmi',
        'fitness_blood_group',
        'fitness_bp',
        'fitness_pulse',
        'fitness_spo2',
        'fitness_vision_left',
        'fitness_vision_right',
        'fitness_color_vision',
        'fitness_hearing',
        'fitness_general_exam',
        'fitness_systemic_exam',
        'fitness_past_history',
        'fitness_allergies',
        'fitness_current_meds',
        'fitness_lab_checks',
        'fitness_hep_b_status',
        'fitness_immunization_notes',
        'fitness_restrictions',
        'fitness_recheck_date',
        'fitness_remarks',
        'fitness_certified_at',
        'fitness_certified_by',
        'appointed_designation',
        'appointed_department',
        'offered_salary',
        'appointment_date',
        'expected_joining_date',
        'actual_joining_date',
        'reporting_to',
        'probation_months',
        'notice_period_days',
        'assigned_shift',
        'job_summary',
        'appointment_terms',
        'offer_acceptance_status',
        'offer_accepted_at',
        'appointed_at',
        'appointed_by',
        'credential_checklist',
        'induction_date',
        'induction_completed',
        'joined_at',
        'onboarded_by',
        'attendance_member_id',
        'clinical_staff_id',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'application_date' => 'date:Y-m-d',
            'date_of_birth' => 'date:Y-m-d',
            'available_from' => 'date:Y-m-d',
            'shortlisted_at' => 'datetime',
            'interview_at' => 'datetime:Y-m-d\TH:i',
            'selected_at' => 'datetime',
            'fitness_exam_date' => 'date:Y-m-d',
            'fitness_recheck_date' => 'date:Y-m-d',
            'fitness_certified_at' => 'datetime',
            'fitness_lab_checks' => 'array',
            'appointment_date' => 'date:Y-m-d',
            'expected_joining_date' => 'date:Y-m-d',
            'actual_joining_date' => 'date:Y-m-d',
            'offer_accepted_at' => 'date:Y-m-d',
            'appointed_at' => 'datetime',
            'credential_checklist' => 'array',
            'induction_date' => 'date:Y-m-d',
            'induction_completed' => 'boolean',
            'joined_at' => 'datetime',
            'age' => 'integer',
            'experience_years' => 'float',
            'expected_salary' => 'float',
            'offered_salary' => 'float',
            'score_technical' => 'integer',
            'score_communication' => 'integer',
            'score_experience' => 'integer',
            'score_credentials' => 'integer',
            'total_score' => 'integer',
            'fitness_height_cm' => 'float',
            'fitness_weight_kg' => 'float',
            'fitness_bmi' => 'float',
            'probation_months' => 'integer',
            'notice_period_days' => 'integer',
        ];
    }

    public function documents(): HasMany
    {
        return $this->hasMany(RecruitmentDocument::class, 'application_id')->latest('id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(RecruitmentActivity::class, 'application_id')->latest('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function shortlistedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shortlisted_by');
    }

    public function selectedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'selected_by');
    }

    public function fitnessCertifiedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fitness_certified_by');
    }

    public function appointedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'appointed_by');
    }

    public function onboardedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'onboarded_by');
    }

    public function attendanceMember(): BelongsTo
    {
        return $this->belongsTo(StaffAttendanceMember::class, 'attendance_member_id');
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst(str_replace('_', ' ', (string) $this->status));
    }

    public function getFitnessStatusLabelAttribute(): string
    {
        return self::FITNESS_STATUSES[$this->fitness_status] ?? ucfirst(str_replace('_', ' ', (string) $this->fitness_status));
    }

    public function getEmploymentTypeLabelAttribute(): string
    {
        return self::EMPLOYMENT_TYPES[$this->employment_type] ?? ucfirst(str_replace('_', ' ', (string) $this->employment_type));
    }

    public function resolvedLabChecks(): array
    {
        $saved = is_array($this->fitness_lab_checks) ? $this->fitness_lab_checks : [];
        $merged = [];
        foreach (self::DEFAULT_LAB_CHECKS as $key => $default) {
            $item = is_array($saved[$key] ?? null) ? $saved[$key] : [];
            $status = (string) ($item['status'] ?? 'pending');
            $merged[$key] = [
                'label' => $default['label'],
                'status' => in_array($status, ['pending', 'normal', 'abnormal', 'reactive', 'na'], true)
                    ? $status
                    : 'pending',
                'notes' => (string) ($item['notes'] ?? ''),
            ];
        }

        return $merged;
    }

    public function resolvedCredentialChecklist(): array
    {
        $saved = is_array($this->credential_checklist) ? $this->credential_checklist : [];
        $merged = [];
        foreach (self::DEFAULT_CREDENTIAL_CHECKLIST as $key => $default) {
            $item = is_array($saved[$key] ?? null) ? $saved[$key] : [];
            $merged[$key] = [
                'label' => $default['label'],
                'verified' => (bool) ($item['verified'] ?? false),
                'notes' => (string) ($item['notes'] ?? ''),
            ];
        }

        return $merged;
    }

    public static function generateSequenceNumber(string $column, string $prefix): string
    {
        $year = date('Y');
        $stem = "{$prefix}-{$year}-";

        $last = DB::table('staff_applications')
            ->where($column, 'like', $stem.'%')
            ->orderByDesc($column)
            ->value($column);

        $nextNum = 1;
        if (is_string($last) && preg_match('/(\d+)$/', $last, $m)) {
            $nextNum = ((int) $m[1]) + 1;
        }

        do {
            $candidate = $stem.str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT);
            $exists = DB::table('staff_applications')->where($column, $candidate)->exists();
            $nextNum++;
        } while ($exists);

        return $candidate;
    }

    public function recordActivity(
        string $eventType,
        string $summary,
        ?string $notes = null,
        ?string $fromStatus = null,
        ?string $toStatus = null,
        ?int $userId = null
    ): RecruitmentActivity {
        return $this->activities()->create([
            'event_type' => $eventType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'summary' => $summary,
            'notes' => $notes,
            'acted_by' => $userId,
        ]);
    }
}
