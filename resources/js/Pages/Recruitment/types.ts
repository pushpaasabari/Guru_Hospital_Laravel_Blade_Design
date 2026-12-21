export interface LabCheckItem {
  label: string;
  status: 'pending' | 'normal' | 'abnormal' | 'reactive' | 'na';
  notes: string;
}

export interface CredentialItem {
  label: string;
  verified: boolean;
  notes: string;
}

export interface RecruitmentDocumentItem {
  id: number;
  category: string;
  category_label: string;
  title: string;
  original_name: string;
  mime_type?: string | null;
  human_size: string;
  uploaded_by_name?: string | null;
  created_at?: string | null;
}

export interface RecruitmentActivityItem {
  id: number;
  event_type: string;
  from_status?: string | null;
  to_status?: string | null;
  summary: string;
  notes?: string | null;
  acted_by_name?: string | null;
  created_at?: string | null;
}

export interface RecruitmentOptions {
  statuses: Record<string, string>;
  employment_types: Record<string, string>;
  sources: string[];
  shifts: string[];
  interview_modes: string[];
  selection_decisions: Record<string, string>;
  fitness_statuses: Record<string, string>;
  hep_b_statuses: string[];
  offer_acceptance_statuses: Record<string, string>;
  document_categories: Record<string, string>;
  blood_groups: string[];
}

export interface DoctorOption {
  id: number;
  name: string;
  qualification?: string | null;
  doctor_reg_no?: string | null;
  department?: string | null;
}

export interface ApplicationSummary {
  id: number;
  application_no: string;
  appointment_no?: string | null;
  fitness_cert_no?: string | null;
  employee_code?: string | null;
  status: string;
  status_label: string;
  application_date?: string | null;
  full_name: string;
  gender?: string | null;
  age?: number | null;
  phone: string;
  email?: string | null;
  position_applied: string;
  department: string;
  employment_type: string;
  employment_type_label: string;
  qualification?: string | null;
  experience_years?: number | null;
  registration_no?: string | null;
  total_score?: number | null;
  selection_decision?: string | null;
  fitness_status: string;
  fitness_status_label: string;
  interview_at?: string | null;
  expected_joining_date?: string | null;
  actual_joining_date?: string | null;
  documents_count: number;
}

export interface ApplicationDetail extends ApplicationSummary {
  previous_status?: string | null;
  status_reason?: string | null;
  source?: string | null;
  date_of_birth?: string | null;
  alternate_phone?: string | null;
  address?: string | null;
  emergency_contact_name?: string | null;
  emergency_contact_phone?: string | null;
  preferred_shift?: string | null;
  specialization?: string | null;
  current_employer?: string | null;
  registration_council?: string | null;
  expected_salary?: number | null;
  available_from?: string | null;
  references_info?: string | null;
  applicant_notes?: string | null;
  shortlisted_at?: string | null;
  shortlisted_by_name?: string | null;
  screening_notes?: string | null;
  interview_mode?: string | null;
  interviewer_name?: string | null;
  score_technical?: number | null;
  score_communication?: number | null;
  score_experience?: number | null;
  score_credentials?: number | null;
  selection_remarks?: string | null;
  selected_at?: string | null;
  selected_by_name?: string | null;
  fitness_exam_date?: string | null;
  fitness_doctor_name?: string | null;
  fitness_doctor_reg_no?: string | null;
  fitness_height_cm?: number | null;
  fitness_weight_kg?: number | null;
  fitness_bmi?: number | null;
  fitness_blood_group?: string | null;
  fitness_bp?: string | null;
  fitness_pulse?: string | null;
  fitness_spo2?: string | null;
  fitness_vision_left?: string | null;
  fitness_vision_right?: string | null;
  fitness_color_vision?: string | null;
  fitness_hearing?: string | null;
  fitness_general_exam?: string | null;
  fitness_systemic_exam?: string | null;
  fitness_past_history?: string | null;
  fitness_allergies?: string | null;
  fitness_current_meds?: string | null;
  fitness_lab_checks: Record<string, LabCheckItem>;
  fitness_hep_b_status?: string | null;
  fitness_immunization_notes?: string | null;
  fitness_restrictions?: string | null;
  fitness_recheck_date?: string | null;
  fitness_remarks?: string | null;
  fitness_certified_at?: string | null;
  fitness_certified_by_name?: string | null;
  appointed_designation?: string | null;
  appointed_department?: string | null;
  offered_salary?: number | null;
  appointment_date?: string | null;
  reporting_to?: string | null;
  probation_months?: number | null;
  notice_period_days?: number | null;
  assigned_shift?: string | null;
  job_summary?: string | null;
  appointment_terms?: string | null;
  offer_acceptance_status?: string | null;
  offer_accepted_at?: string | null;
  appointed_at?: string | null;
  appointed_by_name?: string | null;
  credential_checklist: Record<string, CredentialItem>;
  induction_date?: string | null;
  induction_completed?: boolean;
  joined_at?: string | null;
  onboarded_by_name?: string | null;
  attendance_member_id?: number | null;
  attendance_member?: {
    id: number;
    name: string;
    department?: string | null;
    default_shift?: string | null;
    is_active: boolean;
  } | null;
  documents: RecruitmentDocumentItem[];
  activities: RecruitmentActivityItem[];
}

export function statusBadgeClass(status: string): string {
  switch (status) {
    case 'applied':
      return 'bg-secondary-subtle text-secondary border border-secondary-subtle';
    case 'shortlisted':
      return 'bg-info-subtle text-info-emphasis border border-info-subtle';
    case 'interviewed':
      return 'bg-primary-subtle text-primary border border-primary-subtle';
    case 'selected':
      return 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
    case 'medical_fitness':
      return 'bg-info-subtle text-info-emphasis border border-info-subtle';
    case 'appointed':
      return 'bg-primary text-white';
    case 'joined':
      return 'bg-success-subtle text-success border border-success-subtle';
    case 'on_hold':
      return 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
    case 'rejected':
    case 'withdrawn':
      return 'bg-danger-subtle text-danger border border-danger-subtle';
    default:
      return 'bg-light text-dark border';
  }
}

export function fitnessBadgeClass(status: string): string {
  switch (status) {
    case 'fit':
      return 'bg-success-subtle text-success border border-success-subtle';
    case 'fit_with_restrictions':
      return 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
    case 'temporarily_unfit':
    case 'unfit':
      return 'bg-danger-subtle text-danger border border-danger-subtle';
    default:
      return 'bg-light text-muted border';
  }
}

export const PIPELINE_STAGES = [
  { key: 'application', label: '1. Application', icon: 'bi-file-earmark-person' },
  { key: 'screening', label: '2. Screening', icon: 'bi-funnel' },
  { key: 'selection', label: '3. Selection', icon: 'bi-clipboard2-check' },
  { key: 'medical_fitness', label: '4. Medical Fitness', icon: 'bi-heart-pulse' },
  { key: 'appointment', label: '5. Appointment', icon: 'bi-envelope-paper' },
  { key: 'onboarding', label: '6. Joined', icon: 'bi-person-check' },
] as const;
