import React, { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import StaffSelect, { ClinicalStaffMember } from '../../Components/StaffSelect';
import {
  ADMISSION_MULTILINE_KEYS,
  defaultMrdFromIp,
  digitsOnlyValue,
  handleClinicalDelimitedInputChange,
  handleNormalizedInputChange,
  sanitizePayloadDeep,
  toUpperCaseValue,
} from '../../utils/inputNormalizers';
import AdmissionStageNav from '../../Components/AdmissionStageNav';
import PatientNameInput from '../../Components/PatientNameInput';
import PaymentInsuranceFields from '../../Components/PaymentInsuranceFields';
import {
  DISCHARGE_SUMMARY_FORMAT_OPTIONS,
  isCancelledFormat,
} from '../../utils/dischargeFormatter';
import { useClinicalWorkflowOptions } from '../../hooks/useClinicalWorkflowOptions';

interface Props {
  clinicalStaff?: ClinicalStaffMember[];
}

export default function AdmissionsCreate({ clinicalStaff = [] }: Props) {
  const workflowOptions = useClinicalWorkflowOptions();
  const [customConsultant, setCustomConsultant] = useState(false);
  const { data, setData, post, transform, processing, errors } = useForm({
    patient_name: '',
    attender_name: '',
    attender_relation: 'Husband',
    uhid: '',
    ip_no: '',
    picme_no: '',
    vhn_name: '',
    phc: '',
    age: '',
    sex: '',
    address: '',
    address_line1: '',
    address_line2: '',
    address_line3: '',
    contact: '',
    admission_at: '',
    consultant: '',
    department: '',
    ward_room_no: '',
    format: 'general',
    surgery_type: '',
    diagnosis: '',
    mrd_no: '',
    payment_mode: '',
    insurance_type: '',
    insurance_company: '',
    policy_number: '',
    pre_auth_no: '',
    pre_auth_status: '',
    approved_amount: '',
    policy_holder_name: '',
    policy_holder_relation: '',
    policy_validity: '',
    next_step: 'clinical',
  });

  const isFemale = data.sex?.toLowerCase() === 'female';
  const isCancelled = isCancelledFormat(data.format);

  const handleSexChange = (newSex: string) => {
    const isNewFemale = newSex?.toLowerCase() === 'female';
    if (!isNewFemale && data.surgery_type === 'delivery') {
      setData((prev) => ({
        ...prev,
        sex: newSex,
        surgery_type: '',
      }));
    } else {
      setData('sex', newSex);
    }
  };

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    transform((current) => ({
      ...sanitizePayloadDeep(current, ADMISSION_MULTILINE_KEYS),
      next_step: isCancelledFormat(current.format) ? 'index' : current.next_step,
    }));
    post('/admissions');
  };

  return (
    <AppLayout>
      <Head title="New Admission (Stage 1) — Guru Hospital" />

      {/* 4-Stage Navigation Header */}
      <AdmissionStageNav currentStage="admission" admission={null} />

      <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
          <h1 className="h3 fw-bold mb-1 text-dark" style={{ letterSpacing: '-0.02em' }}>
            Stage 1: Patient Admission &amp; Case Setup
          </h1>
          <p className="text-muted mb-0" style={{ fontSize: '13.5px' }}>
            Enter patient demographics, admission details, format, and provisional diagnosis.
          </p>
        </div>
        <Link href="/admissions" className="btn btn-sm btn-outline-secondary">
          <i className="bi bi-arrow-left me-1"></i> Back to Archive
        </Link>
      </div>

      <form onSubmit={submit} id="admissionForm">
        {/* Section 1: Demographics */}
        <div className="card mb-3 border-0 shadow-sm">
          <div className="card-header bg-white py-2 py-md-3 fw-bold text-dark d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
              <span className="badge bg-primary me-2">1.1</span> Patient Demographics
            </div>
            <span className="text-muted small">Step 1 of 5</span>
          </div>
          <div className="card-body">
            <div className="row g-3">
              <div className="col-12 col-lg-6">
                <label className="form-label required">Patient Full Name</label>
                <PatientNameInput
                  value={data.patient_name}
                  onChange={(fullName) => setData('patient_name', fullName)}
                  error={errors.patient_name}
                  placeholder="e.g. PATIENT NAME"
                  required
                />
              </div>
              <div className="col-12 col-lg-6">
                <label className="form-label">Attender / Care Of Name</label>
                <div className={`fg-merged-name-group ${errors.attender_name || errors.attender_relation ? 'is-invalid' : ''}`}>
                  <select
                    className="form-select fg-relation-select"
                    aria-label="Relationship to Patient"
                    value={data.attender_relation || 'Husband'}
                    onChange={(e) => setData('attender_relation', e.target.value)}
                  >
                    <option value="Husband">Husband</option>
                    <option value="Father">Father</option>
                    <option value="Mother">Mother</option>
                    <option value="Son">Son</option>
                    <option value="Daughter">Daughter</option>
                    <option value="Brother">Brother</option>
                    <option value="Sister">Sister</option>
                    <option value="Spouse">Spouse</option>
                    <option value="Guardian">Guardian</option>
                    <option value="Care of (C/o)">Care of (C/o)</option>
                    <option value="Other">Other</option>
                  </select>
                  <input
                    type="text"
                    className={`form-control fg-name-text-input ${errors.attender_name ? 'is-invalid' : ''}`}
                    style={{ textTransform: 'uppercase', minWidth: 0 }}
                    aria-label="Attender / Care Of Name"
                    value={data.attender_name}
                    onChange={(e) =>
                      handleNormalizedInputChange(e, toUpperCaseValue, (val) => setData('attender_name', val))
                    }
                    placeholder="e.g. S. MURUGAN"
                  />
                </div>
                {errors.attender_name && <div className="invalid-feedback d-block">{errors.attender_name}</div>}
                {errors.attender_relation && <div className="invalid-feedback d-block">{errors.attender_relation}</div>}
              </div>
              <div className="col-12 col-md-6 col-lg-4">
                <label className="form-label required">UHID</label>
                <input
                  type="text"
                  className={`form-control ${errors.uhid ? 'is-invalid' : ''}`}
                  value={data.uhid}
                  onChange={(e) => setData('uhid', e.target.value)}
                  placeholder="e.g. 2023/3931"
                  required
                />
                {errors.uhid && <div className="invalid-feedback">{errors.uhid}</div>}
              </div>
              <div className="col-12 col-md-6 col-lg-4">
                <label className="form-label required">IP No.</label>
                <input
                  type="text"
                  className={`form-control ${errors.ip_no ? 'is-invalid' : ''}`}
                  value={data.ip_no}
                  onChange={(e) => {
                    const newIpNo = e.target.value;
                    setData((prev) => {
                      const prevAuto = defaultMrdFromIp(prev.ip_no);
                      const isAutoOrEmpty = !prev.mrd_no || prev.mrd_no === prevAuto;
                      return {
                        ...prev,
                        ip_no: newIpNo,
                        mrd_no: isAutoOrEmpty ? defaultMrdFromIp(newIpNo) : prev.mrd_no,
                      };
                    });
                  }}
                  placeholder="e.g. 2026/567"
                  required
                />
                {errors.ip_no && <div className="invalid-feedback">{errors.ip_no}</div>}
              </div>

              <div className="col-6 col-md-3 col-lg-2">
                <label className="form-label">Age</label>
                <input
                  type="text"
                  className="form-control"
                  value={data.age}
                  onChange={(e) => setData('age', e.target.value)}
                  placeholder="e.g. 23"
                />
              </div>
              <div className="col-6 col-md-3 col-lg-2">
                <label className="form-label required">Gender</label>
                <select
                  className={`form-select ${errors.sex ? 'is-invalid' : ''}`}
                  value={data.sex}
                  onChange={(e) => handleSexChange(e.target.value)}
                  required
                >
                  <option value="">Select Gender</option>
                  <option value="Female">Female</option>
                  <option value="Male">Male</option>
                  <option value="Other">Other</option>
                  <option value="Not recorded">Not recorded</option>
                </select>
                {errors.sex && <div className="invalid-feedback">{errors.sex}</div>}
              </div>
              <div className="col-12 col-md-6 col-lg-4">
                <label className="form-label">Phone / Contact</label>
                <input
                  type="tel"
                  inputMode="numeric"
                  pattern="[0-9]*"
                  maxLength={50}
                  className={`form-control ${errors.contact ? 'is-invalid' : ''}`}
                  value={data.contact}
                  onChange={(e) =>
                    handleNormalizedInputChange(e, digitsOnlyValue, (val) => setData('contact', val))
                  }
                  placeholder="e.g. 7373667465"
                />
                {errors.contact && <div className="invalid-feedback">{errors.contact}</div>}
              </div>
              <div className="col-12 col-md-6 col-lg-4">
                <label className="form-label required" htmlFor="surgeryType">Surgery / Clinical Workflow</label>
                <select
                  id="surgeryType"
                  className={`form-select ${errors.surgery_type ? 'is-invalid' : ''}`}
                  value={data.surgery_type}
                  onChange={(e) => setData('surgery_type', e.target.value)}
                  required
                >
                  <option value="">Select</option>
                  {workflowOptions.map((opt) => (
                    <option
                      key={opt.value}
                      value={opt.value}
                      disabled={opt.value === 'delivery' && !isFemale}
                    >
                      {opt.formLabel}
                      {opt.value === 'delivery' && !isFemale ? ' — (Female patients only)' : ''}
                    </option>
                  ))}
                </select>
                {!isFemale && (
                  <div className="form-text text-muted small">
                    Available when Gender is Female.
                  </div>
                )}
                {errors.surgery_type && <div className="invalid-feedback">{errors.surgery_type}</div>}
              </div>

              <div className="col-12 col-md-6 col-lg-4">
                <label className="form-label required">Address Line 1</label>
                <input
                  type="text"
                  className={`form-control ${errors.address_line1 ? 'is-invalid' : ''}`}
                  style={{ textTransform: 'uppercase' }}
                  value={data.address_line1}
                  onChange={(e) =>
                    handleNormalizedInputChange(e, toUpperCaseValue, (val) => setData('address_line1', val))
                  }
                  placeholder="e.g. DOOR NO. / STREET / BUILDING"
                  required
                />
                {errors.address_line1 && <div className="invalid-feedback">{errors.address_line1}</div>}
              </div>
              <div className="col-12 col-md-6 col-lg-4">
                <label className="form-label">Address Line 2</label>
                <input
                  type="text"
                  className="form-control"
                  style={{ textTransform: 'uppercase' }}
                  value={data.address_line2}
                  onChange={(e) =>
                    handleNormalizedInputChange(e, toUpperCaseValue, (val) => setData('address_line2', val))
                  }
                  placeholder="e.g. AREA / LOCALITY / VILLAGE"
                />
              </div>
              <div className="col-12 col-md-6 col-lg-4">
                <label className="form-label">Address Line 3</label>
                <input
                  type="text"
                  className="form-control"
                  style={{ textTransform: 'uppercase' }}
                  value={data.address_line3}
                  onChange={(e) =>
                    handleNormalizedInputChange(e, toUpperCaseValue, (val) => setData('address_line3', val))
                  }
                  placeholder="e.g. CITY / TALUK / PINCODE"
                />
              </div>

              {data.surgery_type === 'delivery' && (
                <>
                  <div className="col-md-4">
                    <label className="form-label required">
                      RCH ID (PICME No)
                      <span className="badge bg-success-subtle text-success border border-success-subtle ms-2" style={{ fontSize: '0.68rem' }}>
                        DELIVERY / OBSTETRIC
                      </span>
                    </label>
                    <input
                      type="text"
                      className={`form-control ${errors.picme_no ? 'is-invalid' : ''}`}
                      value={data.picme_no}
                      onChange={(e) => setData('picme_no', e.target.value)}
                      placeholder="e.g. 331024567890 (12-digit PICME / RCH ID)"
                      maxLength={25}
                    />
                    {errors.picme_no && <div className="invalid-feedback">{errors.picme_no}</div>}
                    <div className="form-text text-muted small">
                      Mandatory for all delivery/obstetric patients in Tamil Nadu.
                    </div>
                  </div>

                  <div className="col-md-4">
                    <label className="form-label">VHN Name (Village Health Nurse)</label>
                    <input
                      type="text"
                      className="form-control"
                      style={{ textTransform: 'uppercase' }}
                      value={data.vhn_name}
                      onChange={(e) =>
                        handleNormalizedInputChange(e, toUpperCaseValue, (val) => setData('vhn_name', val))
                      }
                      placeholder="e.g. S. LAKSHMI"
                    />
                  </div>

                  <div className="col-md-4">
                    <label className="form-label">PHC (Primary Health Centre)</label>
                    <input
                      type="text"
                      className="form-control"
                      style={{ textTransform: 'uppercase' }}
                      value={data.phc}
                      onChange={(e) =>
                        handleNormalizedInputChange(e, toUpperCaseValue, (val) => setData('phc', val))
                      }
                      placeholder="e.g. PENNAGARAM PHC"
                    />
                  </div>
                </>
              )}
            </div>
          </div>
        </div>

        {/* Section 2: Admission & Consultant Details */}
        <div className="card mb-3 border-0 shadow-sm">
          <div className="card-header bg-white py-2 py-md-3 fw-bold text-dark d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
              <span className="badge bg-primary me-2">1.2</span> Admission &amp; Ward Assignment
            </div>
            <button
              type="button"
              className="btn btn-sm btn-outline-primary fw-semibold d-inline-flex align-items-center gap-1"
              onClick={() => setCustomConsultant(!customConsultant)}
            >
              <i className={`bi ${customConsultant ? 'bi-list-ul' : 'bi-plus-circle'}`}></i>
              <span>{customConsultant ? 'Select Doctor from List' : 'Custom Consultant'}</span>
            </button>
          </div>
          <div className="card-body">
            <div className="row g-3">
              <div className="col-12 col-md-6 col-lg-4">
                <label className="form-label required">Admission Date &amp; Time</label>
                <input
                  type="datetime-local"
                  className={`form-control ${errors.admission_at ? 'is-invalid' : ''}`}
                  value={data.admission_at}
                  onChange={(e) => setData('admission_at', e.target.value)}
                  required
                />
                {errors.admission_at && <div className="invalid-feedback">{errors.admission_at}</div>}
              </div>

              <div className="col-12 col-md-6 col-lg-4">
                <StaffSelect
                  label="Consultant Doctor"
                  role="consultant_doctor"
                  value={data.consultant}
                  onChange={(val) => {
                    const match = clinicalStaff.find((s) => s.name.toUpperCase() === val.toUpperCase());
                    setData((prev) => ({
                      ...prev,
                      consultant: val,
                      department: prev.department ? prev.department : (match?.department || prev.department),
                    }));
                  }}
                  staffList={clinicalStaff}
                  placeholder="-- Select Consultant Doctor --"
                  showCustomToggle={false}
                  isCustom={customConsultant}
                  onCustomToggle={setCustomConsultant}
                  uppercase
                />
              </div>
              <div className="col-12 col-md-6 col-lg-4">
                <label className="form-label">Department / Specialty</label>
                <input
                  type="text"
                  className="form-control"
                  value={data.department}
                  onChange={(e) => setData('department', e.target.value)}
                  placeholder="e.g. Obstetrics & Gynaecology"
                />
              </div>
              <div className="col-12 col-md-6 col-lg-4">
                <label className="form-label">Ward / Bed Number</label>
                <input
                  type="text"
                  className="form-control"
                  value={data.ward_room_no}
                  onChange={(e) => setData('ward_room_no', e.target.value)}
                  placeholder="e.g. Ward A / Bed 04"
                />
              </div>
              <div className="col-12 col-md-6 col-lg-4">
                <label className="form-label">MRD File Number</label>
                <input
                  type="text"
                  className="form-control"
                  value={data.mrd_no}
                  onChange={(e) => setData('mrd_no', e.target.value)}
                  placeholder={data.ip_no ? defaultMrdFromIp(data.ip_no) : 'e.g. MRD-{IP No}'}
                />
                <div className="form-text text-muted small">
                  Auto format: <span className="font-monospace">MRD-{'{IP No}'}</span>
                </div>
              </div>
              <PaymentInsuranceFields
                data={data}
                errors={errors}
                onPatch={(patch) => setData((prev) => ({ ...prev, ...patch }))}
                syncFormat={true}
              />
            </div>
          </div>
        </div>

        {/* Section 3: Format & Diagnosis */}
        <div className="card mb-4 border-0 shadow-sm">
          <div className="card-header bg-white py-3 fw-bold text-dark">
            <span className="badge bg-primary me-2">1.3</span> Format &amp; Admission Diagnosis
          </div>
          <div className="card-body">
            <div className="row g-3">
              <div className="col-md-6">
                <label className="form-label required">Discharge Summary Format</label>
                <select
                  className="form-select"
                  value={data.format}
                  onChange={(e) => setData('format', e.target.value)}
                  required
                >
                  {DISCHARGE_SUMMARY_FORMAT_OPTIONS.map((opt) => (
                    <option key={opt.value} value={opt.value}>
                      {opt.label}
                    </option>
                  ))}
                </select>
                <div className="form-text text-muted small">
                  {isCancelled
                    ? 'Cancelled cases (denied / not willing) do not require a discharge date or Stages 2–5.'
                    : 'Determines the header style and layout for all generated documents.'}
                </div>
                {isCancelled && (
                  <div className="alert alert-warning py-2 px-3 small mb-0 mt-2 d-flex align-items-center gap-2">
                    <i className="bi bi-info-circle-fill flex-shrink-0"></i>
                    <span>
                      Discharge date, clinical assessment, test reports, surgery notes, and discharge summary are not required for cancelled admissions.
                    </span>
                  </div>
                )}
              </div>

              <div className="col-12">
                <label className="form-label required">Provisional / Admission Diagnosis</label>
                <textarea
                  className={`form-control ${errors.diagnosis ? 'is-invalid' : ''}`}
                  style={{ textTransform: 'uppercase' }}
                  rows={2}
                  value={data.diagnosis}
                  onChange={(e) =>
                    handleClinicalDelimitedInputChange(
                      e,
                      (val) => setData('diagnosis', val),
                      data.diagnosis
                    )
                  }
                  placeholder="e.g. G3P1L1A1 | TWINS | PRETERM | PROM"
                  required
                />
                {errors.diagnosis && <div className="invalid-feedback">{errors.diagnosis}</div>}
                <div className="form-text text-muted small">
                  Tip: Press Space twice to automatically insert &quot; | &quot; (always UPPERCASE).
                </div>
              </div>
            </div>
          </div>
        </div>

        {/* Action Bar */}
        <div className="fg-stage-footer-bar d-flex flex-wrap justify-content-between align-items-center gap-2 pb-2">
          <Link href="/admissions" className="btn btn-outline-secondary">
            Cancel
          </Link>
          <div className="fg-stage-footer-actions d-flex gap-2">
            <button
              type="submit"
              disabled={processing}
              className={`btn ${isCancelled ? 'btn-secondary' : 'btn-primary'} px-4 py-2 fw-semibold d-inline-flex align-items-center gap-2`}
            >
              {isCancelled ? (
                <>
                  <i className="bi bi-check-circle"></i>
                  <span>Save Cancelled Admission</span>
                </>
              ) : (
                <>
                  <span>Save &amp; Proceed to Stage 2: Clinical Assessment</span>
                  <i className="bi bi-arrow-right"></i>
                </>
              )}
            </button>
          </div>
        </div>
      </form>
    </AppLayout>
  );
}
