import React, { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import AdmissionStageNav from '@/Components/AdmissionStageNav';
import ActionDropdown from '@/Components/ActionDropdown';
import QuickPanelToggle, { useQuickPanelVisibility } from '@/Components/QuickPanelToggle';
import { isNonSurgicalWorkflow } from '@/utils/dischargeFormatter';
import { openDocumentPreview } from '@/utils/documentPreviewModal';
import {
  ADMISSION_MULTILINE_KEYS,
  handleClinicalDelimitedInputChange,
  sanitizePayloadDeep,
  toUpperCaseValue,
} from '@/utils/inputNormalizers';
import {
  CLINICAL_EXAM_PRESET_GROUPS,
  ExamBundleType,
  applyExamBundle,
  isExamPresetSelected,
  setExamFhrBpm,
  toggleExamPreset,
} from '@/utils/clinicalExamPresets';

interface AdmissionData {
  id: number;
  patient_name: string;
  uhid: string;
  ip_no: string;
  picme_no?: string | null;
  age?: string | null;
  sex?: string | null;
  format?: string;
  surgery_type?: string;
  department?: string | null;
  diagnosis?: string | null;
  status: string;
  clinical_history?: string | null;
  examination?: string | null;
  investigations?: string | null;
  procedure_name?: string | null;
  discharge_at?: string | null;
}

interface Props {
  admission: AdmissionData;
}

const splitClinicalHistory = (raw?: string | null): { complaints: string; hpi: string } => {
  const normalized = toUpperCaseValue((raw || '').replace(/\r\n?/g, '\n')).trim();
  if (!normalized) {
    return { complaints: '', hpi: '' };
  }
  const newlineIdx = normalized.indexOf('\n');
  if (newlineIdx === -1) {
    return { complaints: normalized, hpi: '' };
  }
  return {
    complaints: normalized.slice(0, newlineIdx).trim(),
    hpi: normalized.slice(newlineIdx + 1).trim(),
  };
};

export default function AdmissionsClinical({ admission }: Props) {
  const isDelivery = admission.surgery_type === 'delivery';
  const isMedicalOrObservation = isNonSurgicalWorkflow(admission.surgery_type);
  const clinicalContextText = `${admission.department || ''} ${admission.diagnosis || ''} ${
    admission.procedure_name || ''
  } ${admission.clinical_history || ''} ${admission.examination || ''}`;
  const isObgContext =
    isDelivery ||
    /\b(obst|gyn|o&g|obg|primi|gravida|antenatal|lscs|ftnd|aub|fibroid|cystocele|rectocele|tlh|hysterectomy|ovarian|p\/v|uterus)\b/i.test(
      clinicalContextText
    );
  const isGynaecCase =
    !isDelivery &&
    /\b(gyn|aub|fibroid|cystocele|rectocele|tlh|hysterectomy|ovarian|prolapse|bulky\s+uterus)\b/i.test(
      clinicalContextText
    );

  const defaultBundle: ExamBundleType = isDelivery
    ? 'obstetric_normal'
    : isGynaecCase
      ? 'gynaec_baseline'
      : isMedicalOrObservation
        ? 'medical_baseline'
        : 'urology_surgical';

  const defaultBundleLabel =
    defaultBundle === 'obstetric_normal'
      ? 'Fill Normal Obstetric Exam'
      : defaultBundle === 'gynaec_baseline'
        ? 'Fill Normal Gynaec Exam'
        : defaultBundle === 'medical_baseline'
          ? 'Fill Medical Baseline Exam'
          : 'Fill Urology / Surgical Normal';

  const initialHistory = splitClinicalHistory(admission.clinical_history);
  const [showObstetricPresets, setShowObstetricPresets] = useState<boolean>(isObgContext);
  const [showHpi, toggleHpi] = useQuickPanelVisibility('clinical_hpi', false);
  const [showQuickFindings, toggleQuickFindings, setShowQuickFindings] = useQuickPanelVisibility('clinical_quick_findings', false);
  const [presentingComplaints, setPresentingComplaints] = useState<string>(initialHistory.complaints);
  const [hpi, setHpi] = useState<string>(initialHistory.hpi);
  const [fhrInput, setFhrInput] = useState<string>('');
  const [fhrError, setFhrError] = useState<string>('');
  const { data, setData, put, transform, processing, errors } = useForm({
    clinical_history: toUpperCaseValue(admission.clinical_history || ''),
    examination: toUpperCaseValue(admission.examination || ''),
    next_step: 'test-reports',
  });

  const handleApplyFhr = () => {
    const raw = fhrInput.trim();
    if (!raw) return;
    const bpm = Number.parseInt(raw, 10);
    if (!Number.isFinite(bpm) || bpm < 40 || bpm > 240) {
      setFhrError('Enter FHR between 40 and 240 bpm');
      return;
    }
    setFhrError('');
    setData('examination', setExamFhrBpm(data.examination, String(bpm)));
    setFhrInput('');
  };

  const submitWithStep = (step: 'test-reports' | 'stay' | 'preview' | 'admission', e?: React.FormEvent) => {
    if (e) e.preventDefault();
    const combinedHistory = [presentingComplaints.trim(), hpi.trim()].filter(Boolean).join('\n');
    transform((current) => ({
      ...sanitizePayloadDeep(
        {
          ...current,
          clinical_history: combinedHistory,
        },
        ADMISSION_MULTILINE_KEYS
      ),
      next_step: step,
    }));
    put(`/admissions/${admission.id}/clinical`);
  };

  const handleSaveOnly = (e: React.FormEvent) => {
    submitWithStep('stay', e);
  };

  const handleSaveAndProceed = (e: React.FormEvent) => {
    submitWithStep('test-reports', e);
  };

  return (
    <AppLayout>
      <Head title={`Stage 2: Clinical Assessment — ${admission.patient_name}`} />

      {/* 5-Stage Navigation Header */}
      <AdmissionStageNav currentStage="clinical" admission={admission} />

      <div className="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
          <h1 className="h3 fw-bold mb-1 text-dark" style={{ letterSpacing: '-0.02em' }}>
            Stage 2: Clinical Assessment &amp; History
          </h1>
          <p className="text-muted mb-0">
            Record presenting complaints, history of present illness, and clinical examination findings.
          </p>
        </div>
        <div className="d-flex gap-2">
          <Link href={`/admissions/${admission.id}/edit`} className="btn btn-outline-secondary">
            <i className="bi bi-arrow-left me-1"></i> Back to Stage 1: Admission
          </Link>
          <button
            type="button"
            onClick={() => openDocumentPreview(admission.id)}
            className="btn btn-outline-secondary"
          >
            <i className="bi bi-file-earmark-text me-1"></i> Preview Documents
          </button>
        </div>
      </div>

      <form id="clinicalForm" onSubmit={handleSaveAndProceed}>
        {/* Section 2.1: Presenting Complaints & Clinical History */}
        <div className="card mb-4 border-0 shadow-sm">
          <div className="card-header bg-white py-3 fw-bold text-dark d-flex align-items-center justify-content-between">
            <div>
              <span className="badge bg-primary me-2">2.1</span> Presenting Complaints &amp; Clinical History
            </div>
            <span className="text-muted small">Step 2 of 5</span>
          </div>
          <div className="card-body">
            <div className="mb-3">
              <label className="form-label fw-semibold text-secondary">
                Presenting Complaints
              </label>
              <textarea
                className={`form-control ${errors.clinical_history ? 'is-invalid' : ''}`}
                style={{ textTransform: 'uppercase' }}
                rows={4}
                value={presentingComplaints}
                onChange={(e) =>
                  handleClinicalDelimitedInputChange(
                    e,
                    (val) => setPresentingComplaints(val),
                    presentingComplaints
                  )
                }
                placeholder="e.g. G3P1L1A1 | TWINS | EDD 22-9-2026 | ADMITTED FOR SAFE CONFINEMENT | C/O ABDOMINAL PAIN FOR 2 HOURS."
              />
              {errors.clinical_history && (
                <div className="invalid-feedback">{errors.clinical_history}</div>
              )}
              <div className="form-text text-muted">
                Document chief complaints, gestational age/parity for obstetric cases, and duration. Press Space twice to insert &quot; | &quot;.
              </div>
            </div>

            <div className="p-3 bg-light rounded-3 border">
              <div className={`d-flex flex-wrap justify-content-between align-items-center gap-2 ${showHpi ? 'mb-2' : ''}`}>
                <div className="d-flex align-items-center gap-2">
                  <label className="form-label fw-semibold text-secondary mb-0" htmlFor="clinical-hpi-textarea">
                    History of Present Illness (HPI)
                  </label>
                  {!showHpi && hpi.trim().length > 0 && (
                    <span className="badge bg-primary-subtle text-primary border border-primary-subtle" style={{ fontSize: '10.5px' }}>
                      Saved
                    </span>
                  )}
                </div>
                <QuickPanelToggle
                  visible={showHpi}
                  onToggle={toggleHpi}
                  label="History of Present Illness (HPI)"
                />
              </div>
              {showHpi && (
                <>
                  <textarea
                    id="clinical-hpi-textarea"
                    className="form-control bg-white"
                    style={{ textTransform: 'uppercase' }}
                    rows={4}
                    value={hpi}
                    onChange={(e) =>
                      handleClinicalDelimitedInputChange(e, (val) => setHpi(val), hpi)
                    }
                    placeholder="e.g. PAIN STARTED SUDDENLY 2 HOURS BACK | ASSOCIATED WITH NAUSEA | NO FEVER OR BURNING MICTURITION."
                  />
                  <div className="form-text text-muted">
                    Optional detailed symptom narrative and progression. Press Space twice to insert &quot; | &quot;.
                  </div>
                </>
              )}
            </div>
          </div>
        </div>

        {/* Section 2.2: Clinical Examination */}
        <div className="card mb-4 border-0 shadow-sm">
          <div className="card-header bg-white py-3 fw-bold text-dark d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
              <span className="badge bg-primary me-2">2.2</span> Clinical &amp; Systemic Examination
            </div>
            <div className="d-flex flex-wrap align-items-center gap-2">
              <ActionDropdown
                toggleTitle="Choose specialty normal exam template"
                toggleClassName="btn btn-outline-primary dropdown-toggle dropdown-toggle-split"
                minMenuWidth={255}
                fontSize="12.5px"
                items={[
                  { type: 'header', label: 'Department Baseline Bundles' },
                  {
                    type: 'button',
                    label: 'Obstetric Normal (O/E + CVS/RS + P/A)',
                    iconClass: 'bi bi-hospital text-primary',
                    onClick: () => setData('examination', applyExamBundle(data.examination, 'obstetric_normal')),
                  },
                  {
                    type: 'button',
                    label: 'Obstetric + P/V Normal (Closed)',
                    iconClass: 'bi bi-clipboard2-check text-primary',
                    onClick: () => {
                      setShowObstetricPresets(true);
                      setShowQuickFindings(true);
                      setData('examination', applyExamBundle(data.examination, 'obstetric_with_pv'));
                    },
                  },
                  {
                    type: 'button',
                    label: 'Gynaecology Baseline (O/E + P/A + P/V)',
                    iconClass: 'bi bi-bandaid text-success',
                    onClick: () => {
                      setShowObstetricPresets(true);
                      setShowQuickFindings(true);
                      setData('examination', applyExamBundle(data.examination, 'gynaec_baseline'));
                    },
                  },
                  { type: 'divider' },
                  {
                    type: 'button',
                    label: 'Urology / Surgical Normal (CVS, RS, Abdomen)',
                    iconClass: 'bi bi-scissors text-info',
                    onClick: () => setData('examination', applyExamBundle(data.examination, 'urology_surgical')),
                  },
                  {
                    type: 'button',
                    label: 'General Medical Baseline Exam',
                    iconClass: 'bi bi-capsule text-secondary',
                    onClick: () => setData('examination', applyExamBundle(data.examination, 'medical_baseline')),
                  },
                ]}
                primaryAction={
                  <button
                    type="button"
                    className="btn btn-outline-primary fw-semibold"
                    onClick={() => setData('examination', applyExamBundle(data.examination, defaultBundle))}
                  >
                    <i className="bi bi-check2-all me-1"></i>
                    {defaultBundleLabel}
                  </button>
                }
              />
              {!isDelivery && (
                <button
                  type="button"
                  className="btn btn-sm btn-outline-secondary"
                  onClick={() => {
                    const next = !showObstetricPresets;
                    setShowObstetricPresets(next);
                    if (next) setShowQuickFindings(true);
                  }}
                >
                  <i className={`bi ${showObstetricPresets ? 'bi-chevron-up' : 'bi-plus-circle'} me-1`}></i>
                  {showObstetricPresets ? 'Hide OBG & P/V Presets' : 'OBG & P/V Presets'}
                </button>
              )}
              {data.examination.trim().length > 0 && (
                <button
                  type="button"
                  className="btn btn-sm btn-outline-danger"
                  onClick={() => setData('examination', '')}
                >
                  <i className="bi bi-x-circle me-1"></i> Clear
                </button>
              )}
            </div>
          </div>
          <div className="card-body">
            {/* Predefined Quick Checkboxes */}
            <div className="p-3 bg-light rounded-3 border mb-3">
              <div className={`d-flex flex-wrap justify-content-between align-items-center gap-2 ${showQuickFindings ? 'mb-2' : ''}`}>
                <span className="small fw-bold text-dark">
                  <i className="bi bi-ui-checks-grid text-primary me-1"></i>
                  Quick Predefined Findings (Check boxes to add/remove)
                </span>
                <div className="d-flex align-items-center gap-2">
                  {showQuickFindings && (
                    <span className="small text-muted d-none d-sm-inline" style={{ fontSize: '11.5px' }}>
                      You can still type or edit freely below
                    </span>
                  )}
                  <QuickPanelToggle
                    visible={showQuickFindings}
                    onToggle={toggleQuickFindings}
                    label="Quick Predefined Findings"
                  />
                </div>
              </div>
              {showQuickFindings && (
              <div className="row g-3">
                {CLINICAL_EXAM_PRESET_GROUPS.filter(
                  (grp) => (grp.id !== 'obstetric' && grp.id !== 'pelvic') || showObstetricPresets
                ).map((group) => {
                  const isObgGroup = group.id === 'obstetric' || group.id === 'pelvic';
                  const colClass = isObgGroup ? 'col-12 col-md-6' : 'col-12 col-md-6 col-xl-4';

                  return (
                  <div key={group.id} className={colClass}>
                    <div className="bg-white rounded-3 border p-2 h-100">
                      <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                        <div className="small fw-bold text-secondary">
                          <i className={`bi ${group.icon} text-primary me-1`}></i>
                          {group.title}
                        </div>
                        {group.id === 'obstetric' && (
                          <div className="d-inline-flex align-items-center gap-1">
                            <span className="text-muted" style={{ fontSize: '11px' }}>FHR:</span>
                            <input
                              type="text"
                              inputMode="numeric"
                              className="form-control form-control-sm py-0 px-2"
                              style={{ width: '58px', height: '24px', fontSize: '11.5px' }}
                              placeholder="140"
                              value={fhrInput}
                              onChange={(e) => {
                                setFhrInput(e.target.value.replace(/[^\d]/g, '').slice(0, 3));
                                if (fhrError) setFhrError('');
                              }}
                              onKeyDown={(e) => {
                                if (e.key === 'Enter') {
                                  e.preventDefault();
                                  handleApplyFhr();
                                }
                              }}
                              aria-label="Fetal Heart Rate (bpm)"
                              aria-invalid={Boolean(fhrError)}
                              title={fhrError || 'Fetal Heart Rate (40-240 bpm)'}
                            />
                            <span className="text-muted" style={{ fontSize: '11px' }}>bpm</span>
                            <button
                              type="button"
                              className="btn btn-outline-primary py-0 px-2"
                              style={{ height: '24px', fontSize: '11px' }}
                              onClick={handleApplyFhr}
                              disabled={!fhrInput.trim()}
                            >
                              Set
                            </button>
                            {fhrError && (
                              <span className="text-danger ms-1" style={{ fontSize: '10.5px' }}>
                                {fhrError}
                              </span>
                            )}
                          </div>
                        )}
                      </div>
                      <div className="d-flex flex-wrap gap-2">
                        {group.items.map((preset) => {
                          const checked = isExamPresetSelected(data.examination, preset);
                          const inputId = `exam-preset-${preset.id}`;
                          return (
                            <label
                              key={preset.id}
                              htmlFor={inputId}
                              className={`d-inline-flex align-items-center gap-1 px-2 py-1 rounded-pill border small ${
                                checked
                                  ? 'bg-primary-subtle border-primary text-primary fw-semibold'
                                  : 'bg-light border-secondary-subtle text-dark'
                              }`}
                              style={{ cursor: 'pointer', fontSize: '0.8rem', userSelect: 'none' }}
                            >
                              <input
                                id={inputId}
                                type="checkbox"
                                className="form-check-input m-0"
                                checked={checked}
                                onChange={() => setData('examination', toggleExamPreset(data.examination, preset))}
                              />
                              <span>{preset.label}</span>
                            </label>
                          );
                        })}
                      </div>
                    </div>
                  </div>
                  );
                })}
              </div>
              )}
            </div>

            <div className="mb-3">
              <label className="form-label fw-semibold text-secondary">
                Clinical Examination Findings (General &amp; Systemic)
              </label>
              <textarea
                className={`form-control ${errors.examination ? 'is-invalid' : ''}`}
                style={{ textTransform: 'uppercase' }}
                rows={5}
                value={data.examination}
                onChange={(e) =>
                  handleClinicalDelimitedInputChange(
                    e,
                    (val) => setData('examination', val),
                    data.examination
                  )
                }
                placeholder={
                  isObgContext
                    ? 'e.g. O/E: NO PALLOR, MILD B/L PE (+) | CVS & RS: NAD\nP/A: UTERUS TERM | NOT ACTING | HEAD MOBILE | FHR: 136 BPM\nP/V: CERVIX UNEFFACED | OS ADMIT 1 FINGER | NO SHOW / DRAINING P/V'
                    : 'e.g. CVS: NAD\nRS: CLEAR\nABDOMEN: SOFT, NO MASS, NO FREE FLUID, NO ORGANOMEGALY'
                }
              />
              {errors.examination && (
                <div className="invalid-feedback">{errors.examination}</div>
              )}
              <div className="form-text text-muted">
                Record general physical condition, vital signs overview, cardiovascular/respiratory, and local examination. Press Space twice to insert &quot; | &quot;.
              </div>
            </div>
          </div>
        </div>

        {/* Action Buttons */}
        <div className="fg-stage-footer-bar d-flex justify-content-between align-items-center mb-5 flex-wrap gap-2">
          <Link href={`/admissions/${admission.id}/edit`} className="btn btn-outline-secondary">
            <i className="bi bi-arrow-left me-1"></i> Back to Stage 1: Admission
          </Link>

          <div className="fg-stage-footer-actions d-flex gap-2">
            <button
              type="button"
              onClick={handleSaveOnly}
              disabled={processing}
              className="btn btn-outline-primary"
            >
              <i className="bi bi-save me-1"></i> Save Changes
            </button>
            <button
              type="submit"
              disabled={processing}
              className="btn btn-primary px-4 fw-semibold"
            >
              Save &amp; Proceed to Stage 3: Test Reports <i className="bi bi-arrow-right ms-1"></i>
            </button>
          </div>
        </div>
      </form>
    </AppLayout>
  );
}
