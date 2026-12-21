import { Head, Link, useForm } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import { RecruitmentOptions } from './types';

interface Props {
  options: RecruitmentOptions;
  departments: string[];
  today: string;
}

export default function RecruitmentCreate({ options, departments, today }: Props) {
  const { data, setData, post, processing, errors } = useForm({
    application_date: today,
    source: 'Walk-In',
    full_name: '',
    gender: '',
    date_of_birth: '',
    age: '',
    phone: '',
    alternate_phone: '',
    email: '',
    address: '',
    emergency_contact_name: '',
    emergency_contact_phone: '',
    position_applied: '',
    department: departments[0] || 'Nursing',
    employment_type: 'full_time',
    preferred_shift: 'General',
    qualification: '',
    specialization: '',
    experience_years: '',
    current_employer: '',
    registration_no: '',
    registration_council: '',
    expected_salary: '',
    available_from: '',
    references_info: '',
    applicant_notes: '',
  });

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    post('/recruitment');
  };

  return (
    <AppLayout>
      <Head title="New Staff Application — Guru Hospital" />

      <div className="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
          <h1 className="h3 fw-bold mb-1 text-dark" style={{ letterSpacing: '-0.02em' }}>
            New Staff Job Application
          </h1>
          <p className="text-muted mb-0">
            Capture candidate details, qualifications, registration, and experience to start screening and selection.
          </p>
        </div>
        <Link href="/recruitment" className="btn btn-outline-secondary">
          <i className="bi bi-arrow-left me-1"></i> Back to Recruitment
        </Link>
      </div>

      <form onSubmit={handleSubmit}>
        <div className="card border-0 shadow-sm mb-4" style={{ borderRadius: '14px' }}>
          <div className="card-header bg-white py-3 fw-bold text-dark">
            <span className="badge bg-primary me-2">1</span> Position &amp; Application Details
          </div>
          <div className="card-body">
            <div className="row g-3">
              <div className="col-md-4">
                <label className="form-label required">Position Applied For</label>
                <input
                  type="text"
                  list="common-positions-list"
                  className={`form-control ${errors.position_applied ? 'is-invalid' : ''}`}
                  value={data.position_applied}
                  onChange={(e) => setData('position_applied', e.target.value)}
                  placeholder="e.g. Staff Nurse / Duty Medical Officer"
                  required
                />
                <datalist id="common-positions-list">
                  {[
                    'Staff Nurse',
                    'Duty Medical Officer',
                    'Consultant Doctor',
                    'OT Technician',
                    'Lab Technician',
                    'Pharmacist',
                    'Radiographer / X-Ray Tech',
                    'MRD Executive',
                    'Front Office Executive',
                    'Billing Executive',
                    'Hospital Administrator',
                    'Ward Boy / Nursing Assistant',
                    'Housekeeping Staff',
                    'Security Guard',
                  ].map((pos) => (
                    <option key={pos} value={pos} />
                  ))}
                </datalist>
                {errors.position_applied && <div className="invalid-feedback">{errors.position_applied}</div>}
              </div>

              <div className="col-md-4">
                <label className="form-label required">Department</label>
                <input
                  type="text"
                  list="recruitment-departments-list"
                  className={`form-control ${errors.department ? 'is-invalid' : ''}`}
                  value={data.department}
                  onChange={(e) => setData('department', e.target.value)}
                  required
                />
                <datalist id="recruitment-departments-list">
                  {departments.map((d) => (
                    <option key={d} value={d} />
                  ))}
                </datalist>
                {errors.department && <div className="invalid-feedback">{errors.department}</div>}
              </div>

              <div className="col-md-4">
                <label className="form-label required">Application Date</label>
                <input
                  type="date"
                  className={`form-control ${errors.application_date ? 'is-invalid' : ''}`}
                  value={data.application_date}
                  onChange={(e) => setData('application_date', e.target.value)}
                  required
                />
              </div>

              <div className="col-md-3">
                <label className="form-label required">Employment Type</label>
                <select
                  className="form-select"
                  value={data.employment_type}
                  onChange={(e) => setData('employment_type', e.target.value)}
                >
                  {Object.entries(options.employment_types).map(([key, label]) => (
                    <option key={key} value={key}>
                      {label}
                    </option>
                  ))}
                </select>
              </div>

              <div className="col-md-3">
                <label className="form-label">Preferred Shift</label>
                <select
                  className="form-select"
                  value={data.preferred_shift}
                  onChange={(e) => setData('preferred_shift', e.target.value)}
                >
                  {options.shifts.map((s) => (
                    <option key={s} value={s}>
                      {s}
                    </option>
                  ))}
                </select>
              </div>

              <div className="col-md-3">
                <label className="form-label">Application Source</label>
                <select
                  className="form-select"
                  value={data.source}
                  onChange={(e) => setData('source', e.target.value)}
                >
                  {options.sources.map((s) => (
                    <option key={s} value={s}>
                      {s}
                    </option>
                  ))}
                </select>
              </div>

              <div className="col-md-3">
                <label className="form-label">Expected Salary (Rs./mo)</label>
                <input
                  type="number"
                  min="0"
                  step="100"
                  className="form-control"
                  value={data.expected_salary}
                  onChange={(e) => setData('expected_salary', e.target.value)}
                  placeholder="e.g. 22000"
                />
              </div>
            </div>
          </div>
        </div>

        <div className="card border-0 shadow-sm mb-4" style={{ borderRadius: '14px' }}>
          <div className="card-header bg-white py-3 fw-bold text-dark">
            <span className="badge bg-primary me-2">2</span> Personal &amp; Contact Information
          </div>
          <div className="card-body">
            <div className="row g-3">
              <div className="col-md-5">
                <label className="form-label required">Full Name</label>
                <input
                  type="text"
                  className={`form-control ${errors.full_name ? 'is-invalid' : ''}`}
                  value={data.full_name}
                  onChange={(e) => setData('full_name', e.target.value)}
                  placeholder="Full name as per ID proof"
                  required
                />
                {errors.full_name && <div className="invalid-feedback">{errors.full_name}</div>}
              </div>

              <div className="col-md-2">
                <label className="form-label">Gender</label>
                <select className="form-select" value={data.gender} onChange={(e) => setData('gender', e.target.value)}>
                  <option value="">Select</option>
                  <option value="Female">Female</option>
                  <option value="Male">Male</option>
                  <option value="Other">Other</option>
                </select>
              </div>

              <div className="col-md-3">
                <label className="form-label">Date of Birth</label>
                <input
                  type="date"
                  className="form-control"
                  value={data.date_of_birth}
                  onChange={(e) => setData('date_of_birth', e.target.value)}
                />
              </div>

              <div className="col-md-2">
                <label className="form-label">Age</label>
                <input
                  type="number"
                  min="16"
                  max="90"
                  className="form-control"
                  value={data.age}
                  onChange={(e) => setData('age', e.target.value)}
                  placeholder="Yrs"
                />
              </div>

              <div className="col-md-4">
                <label className="form-label required">Mobile Number</label>
                <input
                  type="text"
                  className={`form-control ${errors.phone ? 'is-invalid' : ''}`}
                  value={data.phone}
                  onChange={(e) => setData('phone', e.target.value)}
                  placeholder="e.g. 9876543210"
                  required
                />
                {errors.phone && <div className="invalid-feedback">{errors.phone}</div>}
              </div>

              <div className="col-md-4">
                <label className="form-label">Alternate Phone</label>
                <input
                  type="text"
                  className="form-control"
                  value={data.alternate_phone}
                  onChange={(e) => setData('alternate_phone', e.target.value)}
                />
              </div>

              <div className="col-md-4">
                <label className="form-label">Email Address</label>
                <input
                  type="email"
                  className={`form-control ${errors.email ? 'is-invalid' : ''}`}
                  value={data.email}
                  onChange={(e) => setData('email', e.target.value)}
                />
              </div>

              <div className="col-md-6">
                <label className="form-label">Residential Address</label>
                <textarea
                  rows={2}
                  className="form-control"
                  value={data.address}
                  onChange={(e) => setData('address', e.target.value)}
                />
              </div>

              <div className="col-md-3">
                <label className="form-label">Emergency Contact Name</label>
                <input
                  type="text"
                  className="form-control"
                  value={data.emergency_contact_name}
                  onChange={(e) => setData('emergency_contact_name', e.target.value)}
                />
              </div>

              <div className="col-md-3">
                <label className="form-label">Emergency Contact Phone</label>
                <input
                  type="text"
                  className="form-control"
                  value={data.emergency_contact_phone}
                  onChange={(e) => setData('emergency_contact_phone', e.target.value)}
                />
              </div>
            </div>
          </div>
        </div>

        <div className="card border-0 shadow-sm mb-4" style={{ borderRadius: '14px' }}>
          <div className="card-header bg-white py-3 fw-bold text-dark">
            <span className="badge bg-primary me-2">3</span> Qualifications, Registration &amp; Experience
          </div>
          <div className="card-body">
            <div className="row g-3">
              <div className="col-md-4">
                <label className="form-label">Qualification / Degree</label>
                <input
                  type="text"
                  className="form-control"
                  value={data.qualification}
                  onChange={(e) => setData('qualification', e.target.value)}
                  placeholder="e.g. B.Sc Nursing / GNM / MBBS / B.Pharm"
                />
              </div>
              <div className="col-md-4">
                <label className="form-label">Specialization</label>
                <input
                  type="text"
                  className="form-control"
                  value={data.specialization}
                  onChange={(e) => setData('specialization', e.target.value)}
                  placeholder="e.g. OT / ICU / Labour Room"
                />
              </div>
              <div className="col-md-4">
                <label className="form-label">Total Experience (Years)</label>
                <input
                  type="number"
                  min="0"
                  max="60"
                  step="0.5"
                  className="form-control"
                  value={data.experience_years}
                  onChange={(e) => setData('experience_years', e.target.value)}
                  placeholder="e.g. 2.5"
                />
              </div>

              <div className="col-md-4">
                <label className="form-label">Current / Previous Employer</label>
                <input
                  type="text"
                  className="form-control"
                  value={data.current_employer}
                  onChange={(e) => setData('current_employer', e.target.value)}
                />
              </div>
              <div className="col-md-4">
                <label className="form-label">Council / License Reg. No.</label>
                <input
                  type="text"
                  className="form-control"
                  value={data.registration_no}
                  onChange={(e) => setData('registration_no', e.target.value)}
                  placeholder="e.g. TNMC / TNNMC Reg No"
                />
              </div>
              <div className="col-md-4">
                <label className="form-label">Registering Council / Board</label>
                <input
                  type="text"
                  className="form-control"
                  value={data.registration_council}
                  onChange={(e) => setData('registration_council', e.target.value)}
                  placeholder="e.g. TNNMC / Tamil Nadu Medical Council"
                />
              </div>

              <div className="col-md-4">
                <label className="form-label">Available From</label>
                <input
                  type="date"
                  className="form-control"
                  value={data.available_from}
                  onChange={(e) => setData('available_from', e.target.value)}
                />
              </div>
              <div className="col-md-4">
                <label className="form-label">References</label>
                <textarea
                  rows={2}
                  className="form-control"
                  value={data.references_info}
                  onChange={(e) => setData('references_info', e.target.value)}
                  placeholder="Name, designation, hospital, phone..."
                />
              </div>
              <div className="col-md-4">
                <label className="form-label">Applicant / Intake Notes</label>
                <textarea
                  rows={2}
                  className="form-control"
                  value={data.applicant_notes}
                  onChange={(e) => setData('applicant_notes', e.target.value)}
                />
              </div>
            </div>
          </div>
        </div>

        <div className="fg-stage-footer-bar d-flex flex-wrap justify-content-between align-items-center gap-2 pb-2">
          <Link href="/recruitment" className="btn btn-outline-secondary">
            Cancel
          </Link>
          <button type="submit" className="btn btn-dark fw-semibold px-4" disabled={processing}>
            {processing ? 'Saving...' : 'Save Application & Open Profile'}
          </button>
        </div>
      </form>
    </AppLayout>
  );
}
