import { useEffect, useRef, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import { formatDate, formatDateTime } from '../../utils/dateFormatter';
import {
  ApplicationDetail,
  CredentialItem,
  DoctorOption,
  LabCheckItem,
  PIPELINE_STAGES,
  RecruitmentOptions,
  fitnessBadgeClass,
  statusBadgeClass,
} from './types';

interface Props {
  application: ApplicationDetail;
  options: RecruitmentOptions;
  departments: string[];
  doctors: DoctorOption[];
  today: string;
  permissions: {
    can_manage: boolean;
    can_assess_fitness: boolean;
  };
}

type TabKey =
  | 'application'
  | 'screening'
  | 'selection'
  | 'medical_fitness'
  | 'appointment'
  | 'onboarding'
  | 'documents'
  | 'timeline';

function resolveInitialTab(status: string): TabKey {
  if (typeof window !== 'undefined') {
    const param = new URLSearchParams(window.location.search).get('tab');
    const valid: TabKey[] = [
      'application',
      'screening',
      'selection',
      'medical_fitness',
      'appointment',
      'onboarding',
      'documents',
      'timeline',
    ];
    if (param && valid.includes(param as TabKey)) {
      return param as TabKey;
    }
  }

  switch (status) {
    case 'applied':
      return 'screening';
    case 'shortlisted':
    case 'interviewed':
      return 'selection';
    case 'selected':
    case 'medical_fitness':
      return 'medical_fitness';
    case 'appointed':
      return 'onboarding';
    case 'joined':
      return 'onboarding';
    default:
      return 'application';
  }
}

export default function RecruitmentShow({
  application,
  options,
  departments,
  doctors,
  today,
  permissions,
}: Props) {
  const [activeTab, setActiveTab] = useState<TabKey>(() => resolveInitialTab(application.status));
  const [statusModalOpen, setStatusModalOpen] = useState(false);
  const [pdfMenuOpen, setPdfMenuOpen] = useState(false);
  const pdfMenuRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!pdfMenuOpen) return;
    const handleOutside = (e: MouseEvent) => {
      if (pdfMenuRef.current && !pdfMenuRef.current.contains(e.target as Node)) {
        setPdfMenuOpen(false);
      }
    };
    const handleEsc = (e: KeyboardEvent) => {
      if (e.key === 'Escape') setPdfMenuOpen(false);
    };
    document.addEventListener('mousedown', handleOutside);
    document.addEventListener('keydown', handleEsc);
    return () => {
      document.removeEventListener('mousedown', handleOutside);
      document.removeEventListener('keydown', handleEsc);
    };
  }, [pdfMenuOpen]);

  useEffect(() => {
    const param = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('tab') : null;
    if (param) {
      setActiveTab(resolveInitialTab(application.status));
    }
  }, [application.status]);

  // Forms
  const appForm = useForm({
    application_date: application.application_date || today,
    source: application.source || '',
    full_name: application.full_name || '',
    gender: application.gender || '',
    date_of_birth: application.date_of_birth || '',
    age: application.age !== null && application.age !== undefined ? String(application.age) : '',
    phone: application.phone || '',
    alternate_phone: application.alternate_phone || '',
    email: application.email || '',
    address: application.address || '',
    emergency_contact_name: application.emergency_contact_name || '',
    emergency_contact_phone: application.emergency_contact_phone || '',
    position_applied: application.position_applied || '',
    department: application.department || '',
    employment_type: application.employment_type || 'full_time',
    preferred_shift: application.preferred_shift || 'General',
    qualification: application.qualification || '',
    specialization: application.specialization || '',
    experience_years:
      application.experience_years !== null && application.experience_years !== undefined
        ? String(application.experience_years)
        : '',
    current_employer: application.current_employer || '',
    registration_no: application.registration_no || '',
    registration_council: application.registration_council || '',
    expected_salary:
      application.expected_salary !== null && application.expected_salary !== undefined
        ? String(application.expected_salary)
        : '',
    available_from: application.available_from || '',
    references_info: application.references_info || '',
    applicant_notes: application.applicant_notes || '',
  });

  const screeningForm = useForm({
    action: 'shortlist',
    screening_notes: application.screening_notes || '',
  });

  const selectionForm = useForm({
    interview_at: application.interview_at ? String(application.interview_at).slice(0, 16) : '',
    interview_mode: application.interview_mode || 'In-Person',
    interviewer_name: application.interviewer_name || '',
    score_technical:
      application.score_technical !== null && application.score_technical !== undefined
        ? String(application.score_technical)
        : '',
    score_communication:
      application.score_communication !== null && application.score_communication !== undefined
        ? String(application.score_communication)
        : '',
    score_experience:
      application.score_experience !== null && application.score_experience !== undefined
        ? String(application.score_experience)
        : '',
    score_credentials:
      application.score_credentials !== null && application.score_credentials !== undefined
        ? String(application.score_credentials)
        : '',
    selection_decision: application.selection_decision || '',
    selection_remarks: application.selection_remarks || '',
    advance_status: true,
  });

  const fitnessForm = useForm({
    fitness_status: application.fitness_status || 'pending',
    fitness_exam_date: application.fitness_exam_date || today,
    fitness_doctor_name: application.fitness_doctor_name || '',
    fitness_doctor_reg_no: application.fitness_doctor_reg_no || '',
    fitness_height_cm:
      application.fitness_height_cm !== null && application.fitness_height_cm !== undefined
        ? String(application.fitness_height_cm)
        : '',
    fitness_weight_kg:
      application.fitness_weight_kg !== null && application.fitness_weight_kg !== undefined
        ? String(application.fitness_weight_kg)
        : '',
    fitness_blood_group: application.fitness_blood_group || '',
    fitness_bp: application.fitness_bp || '',
    fitness_pulse: application.fitness_pulse || '',
    fitness_spo2: application.fitness_spo2 || '',
    fitness_vision_left: application.fitness_vision_left || '',
    fitness_vision_right: application.fitness_vision_right || '',
    fitness_color_vision: application.fitness_color_vision || '',
    fitness_hearing: application.fitness_hearing || '',
    fitness_general_exam: application.fitness_general_exam || '',
    fitness_systemic_exam: application.fitness_systemic_exam || '',
    fitness_past_history: application.fitness_past_history || '',
    fitness_allergies: application.fitness_allergies || '',
    fitness_current_meds: application.fitness_current_meds || '',
    fitness_lab_checks: application.fitness_lab_checks as Record<string, LabCheckItem>,
    fitness_hep_b_status: application.fitness_hep_b_status || '',
    fitness_immunization_notes: application.fitness_immunization_notes || '',
    fitness_restrictions: application.fitness_restrictions || '',
    fitness_recheck_date: application.fitness_recheck_date || '',
    fitness_remarks: application.fitness_remarks || '',
  });

  const appointmentForm = useForm({
    appointed_designation: application.appointed_designation || application.position_applied || '',
    appointed_department: application.appointed_department || application.department || '',
    offered_salary:
      application.offered_salary !== null && application.offered_salary !== undefined
        ? String(application.offered_salary)
        : application.expected_salary !== null && application.expected_salary !== undefined
        ? String(application.expected_salary)
        : '',
    appointment_date: application.appointment_date || today,
    expected_joining_date: application.expected_joining_date || application.available_from || '',
    reporting_to: application.reporting_to || '',
    probation_months:
      application.probation_months !== null && application.probation_months !== undefined
        ? String(application.probation_months)
        : '6',
    notice_period_days:
      application.notice_period_days !== null && application.notice_period_days !== undefined
        ? String(application.notice_period_days)
        : '30',
    assigned_shift: application.assigned_shift || application.preferred_shift || 'General',
    job_summary: application.job_summary || '',
    appointment_terms: application.appointment_terms || '',
    offer_acceptance_status: application.offer_acceptance_status || 'pending',
    offer_accepted_at: application.offer_accepted_at || '',
    issue_order: true,
  });

  const onboardingForm = useForm({
    actual_joining_date: application.actual_joining_date || application.expected_joining_date || today,
    induction_date: application.induction_date || '',
    induction_completed: Boolean(application.induction_completed),
    credential_checklist: application.credential_checklist as Record<string, CredentialItem>,
    mark_as_joined: false,
  });

  const docForm = useForm<{
    category: string;
    title: string;
    document_file: File | null;
  }>({
    category: 'resume',
    title: '',
    document_file: null,
  });

  const statusForm = useForm({
    status: application.status,
    status_reason: '',
  });

  // Live computed metrics
  const scoreNums = [
    selectionForm.data.score_technical,
    selectionForm.data.score_communication,
    selectionForm.data.score_experience,
    selectionForm.data.score_credentials,
  ];
  const hasAnyScore = scoreNums.some((v) => v !== '');
  const liveScoreTotal = hasAnyScore
    ? scoreNums.reduce((sum, v) => sum + (v === '' ? 0 : Math.min(10, Math.max(0, Number(v) || 0))), 0)
    : null;

  const liveBmi = (() => {
    const h = Number(fitnessForm.data.fitness_height_cm);
    const w = Number(fitnessForm.data.fitness_weight_kg);
    if (!h || !w || h <= 0) return null;
    const m = h / 100;
    return (w / (m * m)).toFixed(1);
  })();

  const verifiedCount = Object.values(onboardingForm.data.credential_checklist || {}).filter((c) => c.verified).length;
  const totalChecklistCount = Object.keys(onboardingForm.data.credential_checklist || {}).length;

  const submitScreening = (action: 'shortlist' | 'save' | 'hold' | 'reject') => {
    screeningForm.transform((d) => ({ ...d, action }));
    screeningForm.put(`/recruitment/${application.id}/screening`, { preserveScroll: true });
  };

  const submitSelection = (advanceStatus: boolean) => {
    selectionForm.transform((d) => ({ ...d, advance_status: advanceStatus }));
    selectionForm.put(`/recruitment/${application.id}/selection`, { preserveScroll: true });
  };

  const submitAppointment = (issueOrder: boolean) => {
    appointmentForm.transform((d) => ({ ...d, issue_order: issueOrder }));
    appointmentForm.put(`/recruitment/${application.id}/appointment`, { preserveScroll: true });
  };

  const submitOnboarding = (markJoined: boolean) => {
    onboardingForm.transform((d) => ({ ...d, mark_as_joined: markJoined }));
    onboardingForm.put(`/recruitment/${application.id}/onboarding`, { preserveScroll: true });
  };

  const handleDelete = () => {
    if (confirm(`Delete application ${application.application_no} (${application.full_name}) and all uploaded documents?`)) {
      router.delete(`/recruitment/${application.id}`);
    }
  };

  const updateLabCheck = (key: string, patch: Partial<LabCheckItem>) => {
    fitnessForm.setData('fitness_lab_checks', {
      ...fitnessForm.data.fitness_lab_checks,
      [key]: {
        ...fitnessForm.data.fitness_lab_checks[key],
        ...patch,
      },
    });
  };

  const updateCredentialCheck = (key: string, patch: Partial<CredentialItem>) => {
    onboardingForm.setData('credential_checklist', {
      ...onboardingForm.data.credential_checklist,
      [key]: {
        ...onboardingForm.data.credential_checklist[key],
        ...patch,
      },
    });
  };

  const stageIndex = (st: string) => {
    switch (st) {
      case 'applied':
        return 0;
      case 'shortlisted':
        return 1;
      case 'interviewed':
      case 'selected':
        return 2;
      case 'medical_fitness':
        return 3;
      case 'appointed':
        return 4;
      case 'joined':
        return 5;
      default:
        return -1;
    }
  };
  const currentStageIdx = stageIndex(application.status);

  return (
    <AppLayout>
      <Head title={`${application.full_name} — Recruitment — Guru Hospital`} />

      {/* Candidate Hero Card */}
      <div className="card border-0 shadow-sm mb-3" style={{ borderRadius: '16px', overflow: 'visible', zIndex: 20 }}>
        <div className="card-body p-3 p-md-4">
          <div className="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
              <div className="d-flex flex-wrap align-items-center gap-2 mb-1">
                <span className="badge bg-light text-primary border font-monospace">{application.application_no}</span>
                <span className={`badge ${statusBadgeClass(application.status)}`}>{application.status_label}</span>
                <span className={`badge ${fitnessBadgeClass(application.fitness_status)}`}>
                  <i className="bi bi-heart-pulse me-1"></i>
                  {application.fitness_status_label}
                </span>
                {application.appointment_no && (
                  <span className="badge bg-light text-dark border font-monospace">Apt: {application.appointment_no}</span>
                )}
                {application.employee_code && (
                  <span className="badge bg-success text-white font-monospace">Emp: {application.employee_code}</span>
                )}
              </div>
              <h1 className="h3 fw-bold text-dark mb-1">{application.full_name}</h1>
              <div className="text-muted small">
                <strong className="text-dark">{application.position_applied}</strong> &bull; {application.department} &bull;{' '}
                {application.employment_type_label} &bull; <i className="bi bi-telephone me-1"></i>
                {application.phone}
                {application.email ? ` • ${application.email}` : ''}
              </div>
            </div>

            <div className="d-flex flex-wrap gap-2">
              <Link href="/recruitment" className="btn btn-sm btn-outline-secondary">
                <i className="bi bi-arrow-left me-1"></i> All Applications
              </Link>

              <div className="position-relative" ref={pdfMenuRef}>
                <button
                  className="btn btn-sm btn-dark dropdown-toggle fw-semibold"
                  type="button"
                  onClick={() => setPdfMenuOpen((prev) => !prev)}
                  aria-expanded={pdfMenuOpen}
                >
                  <i className="bi bi-file-earmark-pdf me-1"></i> Printable PDFs
                </button>
                {pdfMenuOpen && (
                  <ul
                    className="dropdown-menu dropdown-menu-end show shadow-sm"
                    style={{ right: 0, top: '100%', marginTop: '4px', minWidth: '235px', maxWidth: 'calc(100vw - 40px)', zIndex: 1055 }}
                  >
                    <li>
                      <a className="dropdown-item" href={`/recruitment/${application.id}/pdf/application-form?inline=1`} target="_blank" rel="noreferrer" onClick={() => setPdfMenuOpen(false)}>
                        <i className="bi bi-file-earmark-person me-2 text-primary"></i>1. Application Form
                      </a>
                    </li>
                    <li>
                      <a className="dropdown-item" href={`/recruitment/${application.id}/pdf/selection-sheet?inline=1`} target="_blank" rel="noreferrer" onClick={() => setPdfMenuOpen(false)}>
                        <i className="bi bi-clipboard2-check me-2 text-info"></i>2. Selection Sheet
                      </a>
                    </li>
                    <li>
                      <a className="dropdown-item" href={`/recruitment/${application.id}/pdf/medical-fitness?inline=1`} target="_blank" rel="noreferrer" onClick={() => setPdfMenuOpen(false)}>
                        <i className="bi bi-heart-pulse me-2 text-danger"></i>3. Medical Fitness Certificate
                      </a>
                    </li>
                    <li>
                      <a className="dropdown-item" href={`/recruitment/${application.id}/pdf/appointment-order?inline=1`} target="_blank" rel="noreferrer" onClick={() => setPdfMenuOpen(false)}>
                        <i className="bi bi-envelope-paper me-2 text-success"></i>4. Appointment Order
                      </a>
                    </li>
                    <li><hr className="dropdown-divider" /></li>
                    <li>
                      <a className="dropdown-item fw-semibold" href={`/recruitment/${application.id}/pdf/dossier?inline=1`} target="_blank" rel="noreferrer" onClick={() => setPdfMenuOpen(false)}>
                        <i className="bi bi-collection me-2"></i>Complete 4-in-1 Dossier
                      </a>
                    </li>
                  </ul>
                )}
              </div>

              {permissions.can_manage && (
                <>
                  <button type="button" className="btn btn-sm btn-outline-warning text-dark" onClick={() => setStatusModalOpen(true)}>
                    <i className="bi bi-arrow-left-right me-1"></i> Stage
                  </button>
                  <button type="button" className="btn btn-sm btn-outline-danger" onClick={handleDelete} title="Delete Application">
                    <i className="bi bi-trash"></i>
                  </button>
                </>
              )}
            </div>
          </div>

          {application.status_reason && ['on_hold', 'rejected', 'withdrawn'].includes(application.status) && (
            <div className="alert alert-warning py-2 px-3 small mb-0 mt-3">
              <strong>Status Note:</strong> {application.status_reason}
            </div>
          )}
        </div>
      </div>

      {/* 6-Stage Progress Stepper + Docs/Timeline Tabs */}
      <div className="card border-0 shadow-sm mb-3" style={{ borderRadius: '14px' }}>
        <div className="card-body p-2 p-md-3">
          <div className="d-flex flex-wrap gap-2">
            {PIPELINE_STAGES.map((stage, idx) => {
              const isActive = activeTab === stage.key;
              const isDone = currentStageIdx >= idx;
              return (
                <button
                  key={stage.key}
                  type="button"
                  onClick={() => setActiveTab(stage.key)}
                  className={`btn btn-sm d-inline-flex align-items-center gap-2 ${
                    isActive
                      ? 'btn-primary text-white fw-semibold'
                      : isDone
                      ? 'btn-success-subtle text-success border border-success-subtle'
                      : 'btn-light text-dark border'
                  }`}
                  style={{ borderRadius: '10px' }}
                >
                  <i className={`bi ${isDone && !isActive ? 'bi-check-circle-fill' : stage.icon}`}></i>
                  <span>{stage.label}</span>
                </button>
              );
            })}

            <button
              type="button"
              onClick={() => setActiveTab('documents')}
              className={`btn btn-sm d-inline-flex align-items-center gap-2 ${
                activeTab === 'documents' ? 'btn-dark text-white' : 'btn-light text-dark border'
              }`}
              style={{ borderRadius: '10px' }}
            >
              <i className="bi bi-paperclip"></i>
              <span>Documents ({application.documents.length})</span>
            </button>

            <button
              type="button"
              onClick={() => setActiveTab('timeline')}
              className={`btn btn-sm d-inline-flex align-items-center gap-2 ${
                activeTab === 'timeline' ? 'btn-dark text-white' : 'btn-light text-dark border'
              }`}
              style={{ borderRadius: '10px' }}
            >
              <i className="bi bi-clock-history"></i>
              <span>Timeline ({application.activities.length})</span>
            </button>
          </div>
        </div>
      </div>

      {/* TAB 1: Application Details */}
      {activeTab === 'application' && (
        <form
          onSubmit={(e) => {
            e.preventDefault();
            appForm.put(`/recruitment/${application.id}`, { preserveScroll: true });
          }}
        >
          <div className="card border-0 shadow-sm mb-4" style={{ borderRadius: '14px' }}>
            <div className="card-header bg-white py-3 fw-bold text-dark d-flex justify-content-between align-items-center">
              <span>1. Candidate Application Profile</span>
              <a href={`/recruitment/${application.id}/pdf/application-form?inline=1`} target="_blank" rel="noreferrer" className="btn btn-sm btn-outline-secondary">
                <i className="bi bi-printer me-1"></i> Application PDF
              </a>
            </div>
            <div className="card-body">
              <div className="row g-3">
                <div className="col-md-4">
                  <label className="form-label required">Full Name</label>
                  <input type="text" className="form-control" disabled={!permissions.can_manage} value={appForm.data.full_name} onChange={(e) => appForm.setData('full_name', e.target.value)} required />
                </div>
                <div className="col-md-4">
                  <label className="form-label required">Position Applied</label>
                  <input type="text" className="form-control" disabled={!permissions.can_manage} value={appForm.data.position_applied} onChange={(e) => appForm.setData('position_applied', e.target.value)} required />
                </div>
                <div className="col-md-4">
                  <label className="form-label required">Department</label>
                  <input type="text" list="show-depts-list" className="form-control" disabled={!permissions.can_manage} value={appForm.data.department} onChange={(e) => appForm.setData('department', e.target.value)} required />
                  <datalist id="show-depts-list">
                    {departments.map((d) => <option key={d} value={d} />)}
                  </datalist>
                </div>
                <div className="col-md-3">
                  <label className="form-label">Application Date</label>
                  <input type="date" className="form-control" disabled={!permissions.can_manage} value={appForm.data.application_date} onChange={(e) => appForm.setData('application_date', e.target.value)} />
                </div>
                <div className="col-md-3">
                  <label className="form-label">Employment Type</label>
                  <select className="form-select" disabled={!permissions.can_manage} value={appForm.data.employment_type} onChange={(e) => appForm.setData('employment_type', e.target.value)}>
                    {Object.entries(options.employment_types).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                  </select>
                </div>
                <div className="col-md-3">
                  <label className="form-label">Preferred Shift</label>
                  <select className="form-select" disabled={!permissions.can_manage} value={appForm.data.preferred_shift} onChange={(e) => appForm.setData('preferred_shift', e.target.value)}>
                    {options.shifts.map((s) => <option key={s} value={s}>{s}</option>)}
                  </select>
                </div>
                <div className="col-md-3">
                  <label className="form-label">Source</label>
                  <select className="form-select" disabled={!permissions.can_manage} value={appForm.data.source} onChange={(e) => appForm.setData('source', e.target.value)}>
                    <option value="">Select</option>
                    {options.sources.map((s) => <option key={s} value={s}>{s}</option>)}
                  </select>
                </div>
                <div className="col-md-2">
                  <label className="form-label">Gender</label>
                  <select className="form-select" disabled={!permissions.can_manage} value={appForm.data.gender} onChange={(e) => appForm.setData('gender', e.target.value)}>
                    <option value="">Select</option>
                    <option value="Female">Female</option>
                    <option value="Male">Male</option>
                    <option value="Other">Other</option>
                  </select>
                </div>
                <div className="col-md-2">
                  <label className="form-label">Age</label>
                  <input type="number" className="form-control" disabled={!permissions.can_manage} value={appForm.data.age} onChange={(e) => appForm.setData('age', e.target.value)} />
                </div>
                <div className="col-md-2">
                  <label className="form-label">DOB</label>
                  <input type="date" className="form-control" disabled={!permissions.can_manage} value={appForm.data.date_of_birth} onChange={(e) => appForm.setData('date_of_birth', e.target.value)} />
                </div>
                <div className="col-md-3">
                  <label className="form-label required">Mobile</label>
                  <input type="text" className="form-control" disabled={!permissions.can_manage} value={appForm.data.phone} onChange={(e) => appForm.setData('phone', e.target.value)} required />
                </div>
                <div className="col-md-3">
                  <label className="form-label">Email</label>
                  <input type="email" className="form-control" disabled={!permissions.can_manage} value={appForm.data.email} onChange={(e) => appForm.setData('email', e.target.value)} />
                </div>
                <div className="col-md-4">
                  <label className="form-label">Qualification</label>
                  <input type="text" className="form-control" disabled={!permissions.can_manage} value={appForm.data.qualification} onChange={(e) => appForm.setData('qualification', e.target.value)} />
                </div>
                <div className="col-md-2">
                  <label className="form-label">Exp (Years)</label>
                  <input type="number" step="0.5" className="form-control" disabled={!permissions.can_manage} value={appForm.data.experience_years} onChange={(e) => appForm.setData('experience_years', e.target.value)} />
                </div>
                <div className="col-md-3">
                  <label className="form-label">Reg. No.</label>
                  <input type="text" className="form-control" disabled={!permissions.can_manage} value={appForm.data.registration_no} onChange={(e) => appForm.setData('registration_no', e.target.value)} />
                </div>
                <div className="col-md-3">
                  <label className="form-label">Council</label>
                  <input type="text" className="form-control" disabled={!permissions.can_manage} value={appForm.data.registration_council} onChange={(e) => appForm.setData('registration_council', e.target.value)} />
                </div>
                <div className="col-md-6">
                  <label className="form-label">Address</label>
                  <textarea rows={2} className="form-control" disabled={!permissions.can_manage} value={appForm.data.address} onChange={(e) => appForm.setData('address', e.target.value)} />
                </div>
                <div className="col-md-3">
                  <label className="form-label">Current / Last Employer</label>
                  <input type="text" className="form-control" disabled={!permissions.can_manage} value={appForm.data.current_employer} onChange={(e) => appForm.setData('current_employer', e.target.value)} />
                </div>
                <div className="col-md-3">
                  <label className="form-label">Expected Salary (Rs./mo)</label>
                  <input type="number" className="form-control" disabled={!permissions.can_manage} value={appForm.data.expected_salary} onChange={(e) => appForm.setData('expected_salary', e.target.value)} />
                </div>
                <div className="col-md-6">
                  <label className="form-label">References</label>
                  <textarea rows={2} className="form-control" disabled={!permissions.can_manage} value={appForm.data.references_info} onChange={(e) => appForm.setData('references_info', e.target.value)} />
                </div>
                <div className="col-md-6">
                  <label className="form-label">Applicant Notes</label>
                  <textarea rows={2} className="form-control" disabled={!permissions.can_manage} value={appForm.data.applicant_notes} onChange={(e) => appForm.setData('applicant_notes', e.target.value)} />
                </div>
              </div>
            </div>
            {permissions.can_manage && (
              <div className="card-footer bg-white text-end py-3">
                <button type="submit" className="btn btn-dark fw-semibold" disabled={appForm.processing}>
                  {appForm.processing ? 'Saving...' : 'Save Application Details'}
                </button>
              </div>
            )}
          </div>
        </form>
      )}

      {/* TAB 2: Screening & Shortlisting */}
      {activeTab === 'screening' && (
        <div className="card border-0 shadow-sm mb-4" style={{ borderRadius: '14px' }}>
          <div className="card-header bg-white py-3 fw-bold text-dark">
            2. Application Screening &amp; Shortlisting
          </div>
          <div className="card-body">
            {application.shortlisted_at && (
              <div className="alert alert-success py-2 px-3 small">
                <i className="bi bi-check-circle me-1"></i>
                Shortlisted on <strong>{formatDateTime(application.shortlisted_at)}</strong>
                {application.shortlisted_by_name ? ` by ${application.shortlisted_by_name}` : ''}.
              </div>
            )}
            <label className="form-label fw-semibold">Screening Remarks (Qualifications, Experience, License Check)</label>
            <textarea
              rows={4}
              className="form-control"
              disabled={!permissions.can_manage}
              value={screeningForm.data.screening_notes}
              onChange={(e) => screeningForm.setData('screening_notes', e.target.value)}
              placeholder="Note eligibility check, verified council registration, shift availability, salary fit..."
            />
          </div>
          {permissions.can_manage && (
            <div className="card-footer bg-white d-flex flex-wrap justify-content-between gap-2 py-3">
              <div className="d-flex flex-wrap gap-2">
                <button type="button" className="btn btn-outline-warning text-dark" disabled={screeningForm.processing} onClick={() => submitScreening('hold')}>
                  Put on Hold
                </button>
                <button type="button" className="btn btn-outline-danger" disabled={screeningForm.processing} onClick={() => submitScreening('reject')}>
                  Reject Application
                </button>
              </div>
              <div className="d-flex flex-wrap gap-2">
                <button type="button" className="btn btn-outline-secondary" disabled={screeningForm.processing} onClick={() => submitScreening('save')}>
                  Save Notes
                </button>
                <button type="button" className="btn btn-success fw-semibold" disabled={screeningForm.processing} onClick={() => submitScreening('shortlist')}>
                  <i className="bi bi-check2-circle me-1"></i> Shortlist Candidate
                </button>
              </div>
            </div>
          )}
        </div>
      )}

      {/* TAB 3: Interview & Selection */}
      {activeTab === 'selection' && (
        <div className="card border-0 shadow-sm mb-4" style={{ borderRadius: '14px' }}>
          <div className="card-header bg-white py-3 fw-bold text-dark d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>3. Interview &amp; Selection Evaluation</span>
            <div className="d-flex align-items-center gap-2">
              {liveScoreTotal !== null && (
                <span className="badge bg-primary fs-6">Total Score: {liveScoreTotal} / 40</span>
              )}
              <a href={`/recruitment/${application.id}/pdf/selection-sheet?inline=1`} target="_blank" rel="noreferrer" className="btn btn-sm btn-outline-secondary">
                <i className="bi bi-printer me-1"></i> Selection PDF
              </a>
            </div>
          </div>
          <div className="card-body">
            <div className="row g-3 mb-3">
              <div className="col-md-4">
                <label className="form-label">Interview Date &amp; Time</label>
                <input type="datetime-local" className="form-control" disabled={!permissions.can_manage} value={selectionForm.data.interview_at} onChange={(e) => selectionForm.setData('interview_at', e.target.value)} />
              </div>
              <div className="col-md-4">
                <label className="form-label">Interview Mode</label>
                <select className="form-select" disabled={!permissions.can_manage} value={selectionForm.data.interview_mode} onChange={(e) => selectionForm.setData('interview_mode', e.target.value)}>
                  {options.interview_modes.map((m) => <option key={m} value={m}>{m}</option>)}
                </select>
              </div>
              <div className="col-md-4">
                <label className="form-label">Interviewer / Panel Name</label>
                <input type="text" className="form-control" disabled={!permissions.can_manage} value={selectionForm.data.interviewer_name} onChange={(e) => selectionForm.setData('interviewer_name', e.target.value)} placeholder="e.g. Dr. Ambika MS / Nursing Supt." />
              </div>
            </div>

            <div className="row g-3 p-3 bg-light rounded-3 border mb-3">
              <div className="col-12 fw-semibold small text-uppercase text-muted">Scoring Matrix (0–10 each)</div>
              {[
                { key: 'score_technical', label: 'Clinical / Technical Skills' },
                { key: 'score_communication', label: 'Communication & Attitude' },
                { key: 'score_experience', label: 'Experience & Role Fit' },
                { key: 'score_credentials', label: 'Education & Credentials' },
              ].map((item) => (
                <div key={item.key} className="col-6 col-md-3">
                  <label className="form-label small fw-semibold">{item.label}</label>
                  <input
                    type="number"
                    min="0"
                    max="10"
                    className="form-control"
                    disabled={!permissions.can_manage}
                    value={selectionForm.data[item.key as keyof typeof selectionForm.data] as string}
                    onChange={(e) => selectionForm.setData(item.key as any, e.target.value)}
                    placeholder="0–10"
                  />
                </div>
              ))}
            </div>

            <div className="row g-3">
              <div className="col-md-4">
                <label className="form-label fw-semibold">Selection Decision</label>
                <select className="form-select" disabled={!permissions.can_manage} value={selectionForm.data.selection_decision} onChange={(e) => selectionForm.setData('selection_decision', e.target.value)}>
                  <option value="">-- Pending Decision --</option>
                  {Object.entries(options.selection_decisions).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                </select>
              </div>
              <div className="col-md-8">
                <label className="form-label fw-semibold">Panel Remarks / Conditions</label>
                <textarea rows={2} className="form-control" disabled={!permissions.can_manage} value={selectionForm.data.selection_remarks} onChange={(e) => selectionForm.setData('selection_remarks', e.target.value)} />
              </div>
            </div>
          </div>
          {permissions.can_manage && (
            <div className="card-footer bg-white d-flex flex-wrap justify-content-end gap-2 py-3">
              <button type="button" className="btn btn-outline-secondary" disabled={selectionForm.processing} onClick={() => submitSelection(false)}>
                Save Draft Evaluation
              </button>
              <button type="button" className="btn btn-primary fw-semibold" disabled={selectionForm.processing} onClick={() => submitSelection(true)}>
                <i className="bi bi-check2-all me-1"></i> Save Decision &amp; Update Stage
              </button>
            </div>
          )}
        </div>
      )}

      {/* TAB 4: Pre-Employment Medical Fitness */}
      {activeTab === 'medical_fitness' && (
        <form
          onSubmit={(e) => {
            e.preventDefault();
            fitnessForm.put(`/recruitment/${application.id}/medical-fitness`, { preserveScroll: true });
          }}
        >
          <div className="card border-0 shadow-sm mb-4" style={{ borderRadius: '14px' }}>
            <div className="card-header bg-white py-3 fw-bold text-dark d-flex flex-wrap justify-content-between align-items-center gap-2">
              <div>
                <i className="bi bi-heart-pulse-fill text-danger me-2"></i>
                4. Pre-Employment Medical Fitness Examination
                {application.fitness_cert_no && (
                  <span className="badge bg-light text-dark border ms-2 font-monospace">Cert: {application.fitness_cert_no}</span>
                )}
              </div>
              <a href={`/recruitment/${application.id}/pdf/medical-fitness?inline=1`} target="_blank" rel="noreferrer" className="btn btn-sm btn-outline-danger">
                <i className="bi bi-file-earmark-medical me-1"></i> Medical Fitness PDF
              </a>
            </div>
            <div className="card-body">
              <div className="alert alert-info py-2 px-3 small mb-3">
                <i className="bi bi-shield-lock me-1"></i>
                <strong>Confidential Occupational Health Record:</strong> Accessible only to authorized Medical Officers, Administrators, and Auditors. Official PDF requires physical signature &amp; seal by the examining Medical Officer.
              </div>

              <div className="row g-3 mb-3">
                <div className="col-md-3">
                  <label className="form-label">Exam Date</label>
                  <input type="date" className="form-control" disabled={!permissions.can_assess_fitness} value={fitnessForm.data.fitness_exam_date} onChange={(e) => fitnessForm.setData('fitness_exam_date', e.target.value)} />
                </div>
                <div className="col-md-5">
                  <label className="form-label">Examining Doctor / Medical Officer</label>
                  <input
                    type="text"
                    list="fitness-doctors-list"
                    className="form-control"
                    disabled={!permissions.can_assess_fitness}
                    value={fitnessForm.data.fitness_doctor_name}
                    onChange={(e) => {
                      const val = e.target.value;
                      const match = doctors.find((d) => d.name.toLowerCase() === val.toLowerCase());
                      fitnessForm.setData((prev) => ({
                        ...prev,
                        fitness_doctor_name: val,
                        fitness_doctor_reg_no: match?.doctor_reg_no || prev.fitness_doctor_reg_no,
                      }));
                    }}
                    placeholder="Select or type examining doctor name"
                  />
                  <datalist id="fitness-doctors-list">
                    {doctors.map((d) => <option key={d.id} value={d.name} />)}
                  </datalist>
                </div>
                <div className="col-md-4">
                  <label className="form-label">Doctor Reg. No.</label>
                  <input type="text" className="form-control" disabled={!permissions.can_assess_fitness} value={fitnessForm.data.fitness_doctor_reg_no} onChange={(e) => fitnessForm.setData('fitness_doctor_reg_no', e.target.value)} placeholder="e.g. TNMC 80822" />
                </div>
              </div>

              <div className="row g-3 p-3 bg-light rounded-3 border mb-3">
                <div className="col-12 fw-semibold small text-uppercase text-muted">Anthropometry, Vitals &amp; Sensory Exam</div>
                <div className="col-6 col-sm-4 col-md-3 col-xl-2">
                  <label className="form-label small">Height (cm)</label>
                  <input type="number" step="0.1" min={50} max={250} className="form-control form-control-sm" disabled={!permissions.can_assess_fitness} value={fitnessForm.data.fitness_height_cm} onChange={(e) => fitnessForm.setData('fitness_height_cm', e.target.value)} />
                </div>
                <div className="col-6 col-sm-4 col-md-3 col-xl-2">
                  <label className="form-label small">Weight (kg)</label>
                  <input type="number" step="0.1" min={20} max={300} className="form-control form-control-sm" disabled={!permissions.can_assess_fitness} value={fitnessForm.data.fitness_weight_kg} onChange={(e) => fitnessForm.setData('fitness_weight_kg', e.target.value)} />
                </div>
                <div className="col-6 col-sm-4 col-md-3 col-xl-2">
                  <label className="form-label small">BMI (Auto)</label>
                  <div className="form-control form-control-sm bg-white fw-bold text-primary">{liveBmi || application.fitness_bmi || '—'}</div>
                </div>
                <div className="col-6 col-sm-4 col-md-3 col-xl-2">
                  <label className="form-label small">Blood Group</label>
                  <select className="form-select form-select-sm" disabled={!permissions.can_assess_fitness} value={fitnessForm.data.fitness_blood_group} onChange={(e) => fitnessForm.setData('fitness_blood_group', e.target.value)}>
                    <option value="">Select</option>
                    {options.blood_groups.map((bg) => <option key={bg} value={bg}>{bg}</option>)}
                  </select>
                </div>
                <div className="col-6 col-sm-4 col-md-4 col-xl-4">
                  <label className="form-label small">BP (mmHg)</label>
                  <input type="text" className="form-control form-control-sm" disabled={!permissions.can_assess_fitness} value={fitnessForm.data.fitness_bp} onChange={(e) => fitnessForm.setData('fitness_bp', e.target.value)} placeholder="120/80 mmHg" />
                </div>
                <div className="col-6 col-sm-4 col-md-4 col-xl-2">
                  <label className="form-label small">Pulse</label>
                  <input type="text" className="form-control form-control-sm" disabled={!permissions.can_assess_fitness} value={fitnessForm.data.fitness_pulse} onChange={(e) => fitnessForm.setData('fitness_pulse', e.target.value)} placeholder="76 /min" />
                </div>
                <div className="col-6 col-sm-4 col-md-4 col-xl-2">
                  <label className="form-label small">SpO2</label>
                  <input type="text" className="form-control form-control-sm" disabled={!permissions.can_assess_fitness} value={fitnessForm.data.fitness_spo2} onChange={(e) => fitnessForm.setData('fitness_spo2', e.target.value)} placeholder="99% RA" />
                </div>
                <div className="col-6 col-sm-4 col-md-3 col-xl-2">
                  <label className="form-label small">Vision (Left)</label>
                  <input type="text" className="form-control form-control-sm" disabled={!permissions.can_assess_fitness} value={fitnessForm.data.fitness_vision_left} onChange={(e) => fitnessForm.setData('fitness_vision_left', e.target.value)} placeholder="e.g. 6/6" />
                </div>
                <div className="col-6 col-sm-4 col-md-3 col-xl-2">
                  <label className="form-label small">Vision (Right)</label>
                  <input type="text" className="form-control form-control-sm" disabled={!permissions.can_assess_fitness} value={fitnessForm.data.fitness_vision_right} onChange={(e) => fitnessForm.setData('fitness_vision_right', e.target.value)} placeholder="e.g. 6/6" />
                </div>
                <div className="col-6 col-sm-4 col-md-3 col-xl-2">
                  <label className="form-label small">Colour Vision</label>
                  <input type="text" className="form-control form-control-sm" disabled={!permissions.can_assess_fitness} value={fitnessForm.data.fitness_color_vision} onChange={(e) => fitnessForm.setData('fitness_color_vision', e.target.value)} placeholder="Normal / Defective" />
                </div>
                <div className="col-6 col-sm-4 col-md-3 col-xl-2">
                  <label className="form-label small">Hearing</label>
                  <input type="text" className="form-control form-control-sm" disabled={!permissions.can_assess_fitness} value={fitnessForm.data.fitness_hearing} onChange={(e) => fitnessForm.setData('fitness_hearing', e.target.value)} placeholder="Normal / Impaired" />
                </div>
              </div>

              <div className="row g-3 mb-3">
                <div className="col-md-4">
                  <label className="form-label small fw-semibold">Past Medical / Surgical History</label>
                  <textarea rows={2} className="form-control form-control-sm" disabled={!permissions.can_assess_fitness} value={fitnessForm.data.fitness_past_history} onChange={(e) => fitnessForm.setData('fitness_past_history', e.target.value)} />
                </div>
                <div className="col-md-4">
                  <label className="form-label small fw-semibold">Known Allergies</label>
                  <textarea rows={2} className="form-control form-control-sm" disabled={!permissions.can_assess_fitness} value={fitnessForm.data.fitness_allergies} onChange={(e) => fitnessForm.setData('fitness_allergies', e.target.value)} />
                </div>
                <div className="col-md-4">
                  <label className="form-label small fw-semibold">Current Medications</label>
                  <textarea rows={2} className="form-control form-control-sm" disabled={!permissions.can_assess_fitness} value={fitnessForm.data.fitness_current_meds} onChange={(e) => fitnessForm.setData('fitness_current_meds', e.target.value)} />
                </div>
                <div className="col-md-6">
                  <label className="form-label small fw-semibold">General Physical Examination</label>
                  <textarea rows={2} className="form-control form-control-sm" disabled={!permissions.can_assess_fitness} value={fitnessForm.data.fitness_general_exam} onChange={(e) => fitnessForm.setData('fitness_general_exam', e.target.value)} placeholder="Conscious, well-oriented, no pallor/icterus/cyanosis/clubbing..." />
                </div>
                <div className="col-md-6">
                  <label className="form-label small fw-semibold">Systemic Examination (CVS / RS / CNS / Abdomen / MSK)</label>
                  <textarea rows={2} className="form-control form-control-sm" disabled={!permissions.can_assess_fitness} value={fitnessForm.data.fitness_systemic_exam} onChange={(e) => fitnessForm.setData('fitness_systemic_exam', e.target.value)} placeholder="CVS: S1 S2 heard, RS: NVBS+, CNS: NFND..." />
                </div>
              </div>

              <div className="mb-3">
                <div className="fw-semibold small text-uppercase text-muted mb-2">Screening Investigations Checklist</div>
                {/* Desktop Table */}
                <div className="d-none d-md-block table-responsive border rounded-3">
                  <table className="table table-sm align-middle mb-0">
                    <thead className="table-light">
                      <tr className="small text-muted">
                        <th style={{ width: '36%' }}>Investigation</th>
                        <th style={{ width: '26%' }}>Result / Status</th>
                        <th>Findings / Remarks</th>
                      </tr>
                    </thead>
                    <tbody>
                      {Object.entries(fitnessForm.data.fitness_lab_checks).map(([key, item]) => (
                        <tr key={key}>
                          <td className="small fw-semibold">{item.label}</td>
                          <td>
                            <select
                              className="form-select form-select-sm"
                              disabled={!permissions.can_assess_fitness}
                              value={item.status}
                              onChange={(e) => updateLabCheck(key, { status: e.target.value as LabCheckItem['status'] })}
                            >
                              <option value="pending">Pending</option>
                              <option value="normal">Normal / Non-Reactive</option>
                              <option value="abnormal">Abnormal</option>
                              <option value="reactive">Reactive</option>
                              <option value="na">Not Applicable (N/A)</option>
                            </select>
                          </td>
                          <td>
                            <input
                              type="text"
                              className="form-control form-control-sm"
                              disabled={!permissions.can_assess_fitness}
                              value={item.notes}
                              onChange={(e) => updateLabCheck(key, { notes: e.target.value })}
                              placeholder="Optional value / note"
                            />
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>

                {/* Mobile Stacked Cards */}
                <div className="d-md-none d-flex flex-column gap-2">
                  {Object.entries(fitnessForm.data.fitness_lab_checks).map(([key, item]) => (
                    <div key={key} className="border rounded-3 p-2 bg-white">
                      <div className="small fw-semibold text-dark mb-1">{item.label}</div>
                      <select
                        className="form-select form-select-sm mb-2"
                        disabled={!permissions.can_assess_fitness}
                        value={item.status}
                        onChange={(e) => updateLabCheck(key, { status: e.target.value as LabCheckItem['status'] })}
                      >
                        <option value="pending">Pending</option>
                        <option value="normal">Normal / Non-Reactive</option>
                        <option value="abnormal">Abnormal</option>
                        <option value="reactive">Reactive</option>
                        <option value="na">Not Applicable (N/A)</option>
                      </select>
                      <input
                        type="text"
                        className="form-control form-control-sm"
                        disabled={!permissions.can_assess_fitness}
                        value={item.notes}
                        onChange={(e) => updateLabCheck(key, { notes: e.target.value })}
                        placeholder="Optional value / note"
                      />
                    </div>
                  ))}
                </div>
              </div>

              <div className="row g-3 mb-3">
                <div className="col-md-4">
                  <label className="form-label fw-semibold">Hepatitis B Vaccination Status</label>
                  <select className="form-select" disabled={!permissions.can_assess_fitness} value={fitnessForm.data.fitness_hep_b_status} onChange={(e) => fitnessForm.setData('fitness_hep_b_status', e.target.value)}>
                    <option value="">Select</option>
                    {options.hep_b_statuses.map((s) => <option key={s} value={s}>{s}</option>)}
                  </select>
                </div>
                <div className="col-md-8">
                  <label className="form-label fw-semibold">Other Immunizations / Booster Notes</label>
                  <input type="text" className="form-control" disabled={!permissions.can_assess_fitness} value={fitnessForm.data.fitness_immunization_notes} onChange={(e) => fitnessForm.setData('fitness_immunization_notes', e.target.value)} placeholder="e.g. TT, Influenza, Typhoid, MMR, COVID-19..." />
                </div>
              </div>

              <div className="p-3 rounded-3 border bg-light-subtle">
                <div className="row g-3">
                  <div className="col-md-4">
                    <label className="form-label fw-bold required">Medical Fitness Verdict</label>
                    <select className="form-select fw-semibold" disabled={!permissions.can_assess_fitness} value={fitnessForm.data.fitness_status} onChange={(e) => fitnessForm.setData('fitness_status', e.target.value)}>
                      {Object.entries(options.fitness_statuses).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                    </select>
                  </div>
                  <div className="col-md-4">
                    <label className="form-label fw-semibold">Re-Evaluation Date (if Temp. Unfit)</label>
                    <input type="date" className="form-control" disabled={!permissions.can_assess_fitness} value={fitnessForm.data.fitness_recheck_date} onChange={(e) => fitnessForm.setData('fitness_recheck_date', e.target.value)} />
                  </div>
                  <div className="col-md-4">
                    <label className="form-label fw-semibold">Restrictions / Conditions</label>
                    <input type="text" className="form-control" disabled={!permissions.can_assess_fitness} value={fitnessForm.data.fitness_restrictions} onChange={(e) => fitnessForm.setData('fitness_restrictions', e.target.value)} placeholder="e.g. Avoid heavy lifting / wear glasses" />
                  </div>
                  <div className="col-12">
                    <label className="form-label fw-semibold">Medical Officer Remarks</label>
                    <textarea rows={2} className="form-control" disabled={!permissions.can_assess_fitness} value={fitnessForm.data.fitness_remarks} onChange={(e) => fitnessForm.setData('fitness_remarks', e.target.value)} />
                  </div>
                </div>
              </div>
            </div>
            {permissions.can_assess_fitness && (
              <div className="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
                <span className="small text-muted">
                  {application.fitness_certified_at
                    ? `Last updated ${formatDateTime(application.fitness_certified_at)}${application.fitness_certified_by_name ? ` by ${application.fitness_certified_by_name}` : ''}`
                    : 'Saving a verdict issues a certificate reference number.'}
                </span>
                <button type="submit" className="btn btn-dark fw-semibold" disabled={fitnessForm.processing}>
                  {fitnessForm.processing ? 'Saving...' : 'Save Medical Fitness Assessment'}
                </button>
              </div>
            )}
          </div>
        </form>
      )}

      {/* TAB 5: Appointment Order */}
      {activeTab === 'appointment' && (
        <div className="card border-0 shadow-sm mb-4" style={{ borderRadius: '14px' }}>
          <div className="card-header bg-white py-3 fw-bold text-dark d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
              5. Appointment Order &amp; Offer Terms
              {application.appointment_no && (
                <span className="badge bg-primary ms-2 font-monospace">{application.appointment_no}</span>
              )}
            </div>
            <a href={`/recruitment/${application.id}/pdf/appointment-order?inline=1`} target="_blank" rel="noreferrer" className="btn btn-sm btn-outline-success">
              <i className="bi bi-file-earmark-text me-1"></i> Appointment Order PDF
            </a>
          </div>
          <div className="card-body">
            {!['fit', 'fit_with_restrictions'].includes(application.fitness_status) && (
              <div className="alert alert-warning py-2 px-3 small mb-3">
                <i className="bi bi-exclamation-triangle me-1"></i>
                <strong>Heads up:</strong> Candidate medical fitness status is currently <strong>{application.fitness_status_label}</strong>. Ensure fitness clearance is completed before final joining.
              </div>
            )}

            <div className="row g-3">
              <div className="col-md-4">
                <label className="form-label required">Appointed Designation</label>
                <input type="text" className="form-control" disabled={!permissions.can_manage} value={appointmentForm.data.appointed_designation} onChange={(e) => appointmentForm.setData('appointed_designation', e.target.value)} required />
              </div>
              <div className="col-md-4">
                <label className="form-label required">Department</label>
                <input type="text" list="apt-depts-list" className="form-control" disabled={!permissions.can_manage} value={appointmentForm.data.appointed_department} onChange={(e) => appointmentForm.setData('appointed_department', e.target.value)} required />
                <datalist id="apt-depts-list">
                  {departments.map((d) => <option key={d} value={d} />)}
                </datalist>
              </div>
              <div className="col-md-4">
                <label className="form-label">Monthly Gross Salary (Rs.)</label>
                <input type="number" step="100" min={0} max={9999999} className="form-control" disabled={!permissions.can_manage} value={appointmentForm.data.offered_salary} onChange={(e) => appointmentForm.setData('offered_salary', e.target.value)} />
              </div>
              <div className="col-md-3">
                <label className="form-label required">Appointment Date</label>
                <input type="date" className="form-control" disabled={!permissions.can_manage} value={appointmentForm.data.appointment_date} onChange={(e) => appointmentForm.setData('appointment_date', e.target.value)} required />
              </div>
              <div className="col-md-3">
                <label className="form-label">Expected Joining Date</label>
                <input type="date" min={appointmentForm.data.appointment_date || undefined} className="form-control" disabled={!permissions.can_manage} value={appointmentForm.data.expected_joining_date} onChange={(e) => appointmentForm.setData('expected_joining_date', e.target.value)} />
              </div>
              <div className="col-md-3">
                <label className="form-label">Assigned Shift</label>
                <select className="form-select" disabled={!permissions.can_manage} value={appointmentForm.data.assigned_shift} onChange={(e) => appointmentForm.setData('assigned_shift', e.target.value)}>
                  {options.shifts.map((s) => <option key={s} value={s}>{s}</option>)}
                </select>
              </div>
              <div className="col-md-3">
                <label className="form-label">Reporting To</label>
                <input type="text" className="form-control" disabled={!permissions.can_manage} value={appointmentForm.data.reporting_to} onChange={(e) => appointmentForm.setData('reporting_to', e.target.value)} placeholder="e.g. Nursing Superintendent" />
              </div>
              <div className="col-md-3">
                <label className="form-label">Probation (Months)</label>
                <input type="number" min="0" max="36" className="form-control" disabled={!permissions.can_manage} value={appointmentForm.data.probation_months} onChange={(e) => appointmentForm.setData('probation_months', e.target.value)} />
              </div>
              <div className="col-md-3">
                <label className="form-label">Notice Period (Days)</label>
                <input type="number" min="0" max="365" className="form-control" disabled={!permissions.can_manage} value={appointmentForm.data.notice_period_days} onChange={(e) => appointmentForm.setData('notice_period_days', e.target.value)} />
              </div>
              <div className="col-md-3">
                <label className="form-label">Offer Acceptance</label>
                <select className="form-select" disabled={!permissions.can_manage} value={appointmentForm.data.offer_acceptance_status} onChange={(e) => appointmentForm.setData('offer_acceptance_status', e.target.value)}>
                  {Object.entries(options.offer_acceptance_statuses).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                </select>
              </div>
              <div className="col-md-3">
                <label className="form-label">Accepted Date</label>
                <input type="date" className="form-control" disabled={!permissions.can_manage} value={appointmentForm.data.offer_accepted_at} onChange={(e) => appointmentForm.setData('offer_accepted_at', e.target.value)} />
              </div>
              <div className="col-12">
                <label className="form-label">Job Summary / Key Responsibilities</label>
                <textarea rows={3} className="form-control" disabled={!permissions.can_manage} value={appointmentForm.data.job_summary} onChange={(e) => appointmentForm.setData('job_summary', e.target.value)} placeholder="Core clinical/administrative responsibilities..." />
              </div>
              <div className="col-12">
                <label className="form-label">Terms &amp; Conditions (Optional override for PDF)</label>
                <textarea rows={4} className="form-control" disabled={!permissions.can_manage} value={appointmentForm.data.appointment_terms} onChange={(e) => appointmentForm.setData('appointment_terms', e.target.value)} placeholder="Leave blank to use Guru Hospital's standard appointment terms in the PDF." />
              </div>
            </div>
          </div>
          {permissions.can_manage && (
            <div className="card-footer bg-white d-flex flex-wrap justify-content-end gap-2 py-3">
              <button type="button" className="btn btn-outline-secondary" disabled={appointmentForm.processing} onClick={() => submitAppointment(false)}>
                Save Draft Details
              </button>
              <button type="button" className="btn btn-dark fw-semibold" disabled={appointmentForm.processing} onClick={() => submitAppointment(true)}>
                <i className="bi bi-envelope-paper me-1"></i> Save &amp; Issue Appointment Order
              </button>
            </div>
          )}
        </div>
      )}

      {/* TAB 6: Onboarding & Joining */}
      {activeTab === 'onboarding' && (
        <div className="card border-0 shadow-sm mb-4" style={{ borderRadius: '14px' }}>
          <div className="card-header bg-white py-3 fw-bold text-dark d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
              6. Joining, Credential Verification &amp; Induction
              {application.employee_code && (
                <span className="badge bg-success ms-2 font-monospace">Emp ID: {application.employee_code}</span>
              )}
            </div>
            <span className="badge bg-light text-dark border">
              {verifiedCount} / {totalChecklistCount} credentials verified
            </span>
          </div>
          <div className="card-body">
            {/* Sync to Attendance Roster banner */}
            <div className="p-3 bg-light rounded-3 border d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
              <div>
                <div className="fw-bold text-dark">
                  <i className="bi bi-calendar2-check text-success me-1"></i> Daily Attendance Roster Integration
                </div>
                <div className="small text-muted">
                  {application.attendance_member
                    ? `Linked to Attendance Roster: ${application.attendance_member.name} (${application.attendance_member.department || 'General'} • ${application.attendance_member.default_shift || 'General'})`
                    : 'Add this hired staff member directly into the Daily Staff Attendance roster in one click.'}
                </div>
              </div>
              {application.attendance_member ? (
                <Link href="/attendance" className="btn btn-sm btn-outline-success fw-semibold">
                  <i className="bi bi-box-arrow-up-right me-1"></i> Open Attendance
                </Link>
              ) : (
                permissions.can_manage && (
                  <button
                    type="button"
                    className="btn btn-sm btn-success fw-semibold"
                    onClick={() => router.post(`/recruitment/${application.id}/sync-attendance`, {}, { preserveScroll: true })}
                  >
                    <i className="bi bi-person-plus me-1"></i> Add to Attendance Roster
                  </button>
                )
              )}
            </div>

            <div className="row g-3 mb-3">
              <div className="col-md-4">
                <label className="form-label">Actual Joining Date</label>
                <input type="date" className="form-control" disabled={!permissions.can_manage} value={onboardingForm.data.actual_joining_date} onChange={(e) => onboardingForm.setData('actual_joining_date', e.target.value)} />
              </div>
              <div className="col-md-4">
                <label className="form-label">Induction / Orientation Date</label>
                <input type="date" className="form-control" disabled={!permissions.can_manage} value={onboardingForm.data.induction_date} onChange={(e) => onboardingForm.setData('induction_date', e.target.value)} />
              </div>
              <div className="col-md-4 d-flex align-items-end">
                <div className="form-check form-switch mb-2">
                  <input
                    id="inductionCompletedSwitch"
                    type="checkbox"
                    className="form-check-input"
                    disabled={!permissions.can_manage}
                    checked={onboardingForm.data.induction_completed}
                    onChange={(e) => onboardingForm.setData('induction_completed', e.target.checked)}
                  />
                  <label htmlFor="inductionCompletedSwitch" className="form-check-label fw-semibold">
                    Hospital Induction Completed
                  </label>
                </div>
              </div>
            </div>

            <div className="fw-semibold small text-uppercase text-muted mb-2">Credential &amp; Joining Document Checklist</div>
            {/* Desktop Table */}
            <div className="d-none d-md-block table-responsive border rounded-3">
              <table className="table table-sm align-middle mb-0">
                <thead className="table-light">
                  <tr className="small text-muted">
                    <th style={{ width: '50%' }}>Document / Requirement</th>
                    <th style={{ width: '14%' }} className="text-center">Verified</th>
                    <th>Notes</th>
                  </tr>
                </thead>
                <tbody>
                  {Object.entries(onboardingForm.data.credential_checklist).map(([key, item]) => (
                    <tr key={key}>
                      <td className="small fw-semibold">{item.label}</td>
                      <td className="text-center">
                        <input
                          type="checkbox"
                          className="form-check-input"
                          disabled={!permissions.can_manage}
                          checked={item.verified}
                          onChange={(e) => updateCredentialCheck(key, { verified: e.target.checked })}
                        />
                      </td>
                      <td>
                        <input
                          type="text"
                          className="form-control form-control-sm"
                          disabled={!permissions.can_manage}
                          value={item.notes}
                          onChange={(e) => updateCredentialCheck(key, { notes: e.target.value })}
                          placeholder="Copy verified / pending date..."
                        />
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>

            {/* Mobile Stacked Cards */}
            <div className="d-md-none d-flex flex-column gap-2">
              {Object.entries(onboardingForm.data.credential_checklist).map(([key, item]) => (
                <div key={key} className="border rounded-3 p-2 bg-white">
                  <div className="form-check mb-2">
                    <input
                      id={`cred-mob-${key}`}
                      type="checkbox"
                      className="form-check-input"
                      disabled={!permissions.can_manage}
                      checked={item.verified}
                      onChange={(e) => updateCredentialCheck(key, { verified: e.target.checked })}
                    />
                    <label htmlFor={`cred-mob-${key}`} className="form-check-label small fw-semibold text-dark">
                      {item.label}
                    </label>
                  </div>
                  <input
                    type="text"
                    className="form-control form-control-sm"
                    disabled={!permissions.can_manage}
                    value={item.notes}
                    onChange={(e) => updateCredentialCheck(key, { notes: e.target.value })}
                    placeholder="Copy verified / pending date..."
                  />
                </div>
              ))}
            </div>
          </div>
          {permissions.can_manage && (
            <div className="card-footer bg-white d-flex flex-wrap justify-content-end gap-2 py-3">
              <button type="button" className="btn btn-outline-secondary" disabled={onboardingForm.processing} onClick={() => submitOnboarding(false)}>
                Save Checklist
              </button>
              <button type="button" className="btn btn-success fw-semibold" disabled={onboardingForm.processing} onClick={() => submitOnboarding(true)}>
                <i className="bi bi-person-check me-1"></i> {application.status === 'joined' ? 'Update Joined Record' : 'Mark as Joined & Assign Emp ID'}
              </button>
            </div>
          )}
        </div>
      )}

      {/* TAB 7: Documents */}
      {activeTab === 'documents' && (
        <div className="card border-0 shadow-sm mb-4" style={{ borderRadius: '14px' }}>
          <div className="card-header bg-white py-3 fw-bold text-dark">
            Candidate Documents &amp; Scanned Certificates
          </div>
          <div className="card-body">
            {permissions.can_manage && (
              <form
                className="row g-2 align-items-end p-3 bg-light rounded-3 border mb-4"
                onSubmit={(e) => {
                  e.preventDefault();
                  docForm.post(`/recruitment/${application.id}/documents`, {
                    forceFormData: true,
                    preserveScroll: true,
                    onSuccess: () => docForm.reset('title', 'document_file'),
                  });
                }}
              >
                <div className="col-md-3">
                  <label className="form-label small fw-semibold">Category</label>
                  <select className="form-select form-select-sm" value={docForm.data.category} onChange={(e) => docForm.setData('category', e.target.value)}>
                    {Object.entries(options.document_categories).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                  </select>
                </div>
                <div className="col-md-3">
                  <label className="form-label small fw-semibold">Title (Optional)</label>
                  <input type="text" className="form-control form-control-sm" value={docForm.data.title} onChange={(e) => docForm.setData('title', e.target.value)} placeholder="e.g. B.Sc Degree Scan" />
                </div>
                <div className="col-md-4">
                  <label className="form-label small fw-semibold required">File (PDF/JPG/PNG/DOCX, max 10MB)</label>
                  <input
                    type="file"
                    className="form-control form-control-sm"
                    accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx"
                    onChange={(e) => docForm.setData('document_file', e.target.files?.[0] || null)}
                    required
                  />
                </div>
                <div className="col-md-2">
                  <button type="submit" className="btn btn-sm btn-dark w-100 fw-semibold" disabled={docForm.processing}>
                    <i className="bi bi-upload me-1"></i> Upload
                  </button>
                </div>
              </form>
            )}

            {application.documents.length === 0 ? (
              <div className="text-center text-muted py-4">No candidate documents uploaded yet.</div>
            ) : (
              <div className="table-responsive">
                <table className="table table-hover align-middle mb-0">
                  <thead className="table-light">
                    <tr className="small text-muted text-uppercase">
                      <th>Document</th>
                      <th>Category</th>
                      <th>Size</th>
                      <th>Uploaded</th>
                      <th className="text-end">Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    {application.documents.map((doc) => (
                      <tr key={doc.id}>
                        <td>
                          <div className="fw-semibold text-dark">{doc.title}</div>
                          <div className="small text-muted">{doc.original_name}</div>
                        </td>
                        <td><span className="badge bg-light text-dark border">{doc.category_label}</span></td>
                        <td className="small text-muted">{doc.human_size}</td>
                        <td className="small text-muted">
                          {doc.created_at ? formatDateTime(doc.created_at) : '—'}
                          {doc.uploaded_by_name ? ` • ${doc.uploaded_by_name}` : ''}
                        </td>
                        <td className="text-end">
                          <div className="d-inline-flex gap-1">
                            <a href={`/recruitment/${application.id}/documents/${doc.id}`} className="btn btn-sm btn-outline-primary">
                              <i className="bi bi-download"></i>
                            </a>
                            {permissions.can_manage && (
                              <button
                                type="button"
                                className="btn btn-sm btn-outline-danger"
                                onClick={() => {
                                  if (confirm(`Delete '${doc.title}'?`)) {
                                    router.delete(`/recruitment/${application.id}/documents/${doc.id}`, { preserveScroll: true });
                                  }
                                }}
                              >
                                <i className="bi bi-trash"></i>
                              </button>
                            )}
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>
        </div>
      )}

      {/* TAB 8: Timeline */}
      {activeTab === 'timeline' && (
        <div className="card border-0 shadow-sm mb-4" style={{ borderRadius: '14px' }}>
          <div className="card-header bg-white py-3 fw-bold text-dark">
            Recruitment Activity Timeline
          </div>
          <div className="card-body">
            {application.activities.length === 0 ? (
              <div className="text-muted text-center py-4">No activity recorded yet.</div>
            ) : (
              <div className="d-flex flex-column gap-3">
                {application.activities.map((act) => (
                  <div key={act.id} className="border-start border-3 border-primary ps-3 py-1">
                    <div className="fw-semibold text-dark">{act.summary}</div>
                    <div className="small text-muted">
                      {act.created_at ? formatDateTime(act.created_at) : '—'}
                      {act.acted_by_name ? ` • by ${act.acted_by_name}` : ''}
                    </div>
                    {act.notes && <div className="small text-secondary mt-1">{act.notes}</div>}
                  </div>
                ))}
              </div>
            )}
          </div>
        </div>
      )}

      {/* Status Override Modal */}
      {statusModalOpen && (
        <div className="modal show d-block" style={{ background: 'rgba(15, 23, 42, 0.45)' }} role="dialog" aria-modal="true">
          <div className="modal-dialog modal-dialog-centered">
            <form
              className="modal-content border-0 shadow"
              onSubmit={(e) => {
                e.preventDefault();
                statusForm.patch(`/recruitment/${application.id}/status`, {
                  preserveScroll: true,
                  onSuccess: () => setStatusModalOpen(false),
                });
              }}
            >
              <div className="modal-header">
                <h5 className="modal-title fw-bold">Update Recruitment Stage</h5>
                <button type="button" aria-label="Close" className="btn-close" onClick={() => setStatusModalOpen(false)}></button>
              </div>
              <div className="modal-body">
                <div className="mb-3">
                  <label className="form-label fw-semibold">Stage / Status</label>
                  <select className="form-select" value={statusForm.data.status} onChange={(e) => statusForm.setData('status', e.target.value)}>
                    {Object.entries(options.statuses).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                  </select>
                </div>
                <div>
                  <label className="form-label fw-semibold">Reason / Notes</label>
                  <textarea rows={3} className="form-control" value={statusForm.data.status_reason} onChange={(e) => statusForm.setData('status_reason', e.target.value)} placeholder="Optional note explaining stage change..." />
                </div>
              </div>
              <div className="modal-footer">
                <button type="button" className="btn btn-outline-secondary" onClick={() => setStatusModalOpen(false)}>Cancel</button>
                <button type="submit" className="btn btn-dark fw-semibold" disabled={statusForm.processing}>Update Stage</button>
              </div>
            </form>
          </div>
        </div>
      )}
    </AppLayout>
  );
}
