import { useState } from 'react';

export const STAFF_ROLE_OPTIONS = [
  { value: 'super_admin', label: 'Super Admin (Full System, Backups & SMTP)' },
  { value: 'administrator', label: 'Administrator (Users & Clinical Admin)' },
  { value: 'doctor', label: 'Doctor / Clinician (Can Review & Approve)' },
  { value: 'nursing_staff', label: 'Nursing Staff (Can Enter & Draft)' },
  { value: 'ot_staff', label: 'OT Staff (Can Enter OT Notes)' },
  { value: 'mrd_staff', label: 'MRD Staff (Medical Records Archive)' },
  { value: 'auditor', label: 'Auditor (Read-Only Quality Audit)' },
] as const;

export interface StaffUserProfileValues {
  name: string;
  email: string;
  password?: string;
  role: string;
  doctor_reg_no: string;
  department: string;
  password_change_enabled: boolean;
}

interface StaffUserProfileFieldsProps {
  idPrefix: string;
  values: StaffUserProfileValues;
  errors: Record<string, string | undefined>;
  onChange: (field: any, value: any) => void;
  includePassword?: boolean;
  lockRole?: boolean;
  allowSuperAdmin?: boolean;
  layout?: 'stack' | 'grid';
}

export default function StaffUserProfileFields({
  idPrefix,
  values,
  errors,
  onChange,
  includePassword = false,
  lockRole = false,
  allowSuperAdmin = false,
  layout = 'stack',
}: StaffUserProfileFieldsProps) {
  const [showPassword, setShowPassword] = useState(false);
  const colClass = layout === 'grid' ? 'col-12 col-md-6' : 'col-12';
  const availableRoleOptions = STAFF_ROLE_OPTIONS.filter(
    (opt) => opt.value !== 'super_admin' || allowSuperAdmin || values.role === 'super_admin'
  );

  return (
    <div className="row g-3">
      <div className={colClass}>
        <label className="form-label required fw-semibold">Full Name</label>
        <input
          type="text"
          className={`form-control ${errors.name ? 'is-invalid' : ''}`}
          placeholder="e.g. Dr. Ramesh Kumar MS"
          value={values.name}
          onChange={(e) => onChange('name', e.target.value)}
          required
        />
        {errors.name && <div className="invalid-feedback">{errors.name}</div>}
      </div>

      <div className={colClass}>
        <label className="form-label required fw-semibold">Hospital Email Address</label>
        <input
          type="email"
          className={`form-control ${errors.email ? 'is-invalid' : ''}`}
          placeholder="e.g. ramesh@guruhospital.local"
          value={values.email}
          onChange={(e) => onChange('email', e.target.value)}
          required
        />
        {errors.email && <div className="invalid-feedback">{errors.email}</div>}
      </div>

      {includePassword && (
        <div className={colClass}>
          <label className="form-label required fw-semibold">Password</label>
          <div className="fg-pwd-input-wrap">
            <input
              type={showPassword ? 'text' : 'password'}
              className={`form-control ${errors.password ? 'is-invalid' : ''}`}
              placeholder="Minimum 8 characters"
              minLength={8}
              value={values.password ?? ''}
              onChange={(e) => onChange('password', e.target.value)}
              required
            />
            <button
              type="button"
              className="fg-pwd-toggle-btn"
              onClick={() => setShowPassword((prev) => !prev)}
              aria-label={showPassword ? 'Hide password' : 'Show password'}
            >
              <i className={`bi ${showPassword ? 'bi-eye-slash' : 'bi-eye'}`}></i>
            </button>
          </div>
          {errors.password && <div className="text-danger small mt-1">{errors.password}</div>}
        </div>
      )}

      <div className={colClass}>
        <label className="form-label required fw-semibold">Hospital Role</label>
        <select
          className={`form-select ${errors.role ? 'is-invalid' : ''}`}
          value={values.role}
          onChange={(e) => onChange('role', e.target.value)}
          disabled={lockRole}
          required
        >
          {availableRoleOptions.map((option) => (
            <option key={option.value} value={option.value}>
              {option.label}
            </option>
          ))}
        </select>
        {lockRole && (
          <div className="form-text text-muted">
            Your own role cannot be changed from this screen.
          </div>
        )}
        {errors.role && <div className="invalid-feedback">{errors.role}</div>}
      </div>

      <div className={colClass}>
        <label className="form-label fw-semibold">
          Doctor Medical Council Reg No <span className="text-muted fw-normal">(if Doctor)</span>
        </label>
        <input
          type="text"
          className={`form-control ${errors.doctor_reg_no ? 'is-invalid' : ''}`}
          placeholder="e.g. TNMC-89241"
          value={values.doctor_reg_no}
          onChange={(e) => onChange('doctor_reg_no', e.target.value)}
        />
        {errors.doctor_reg_no && <div className="invalid-feedback">{errors.doctor_reg_no}</div>}
      </div>

      <div className={colClass}>
        <label className="form-label fw-semibold">Department / Unit</label>
        <input
          type="text"
          className={`form-control ${errors.department ? 'is-invalid' : ''}`}
          placeholder="e.g. Administration, General Surgery, OBGYN"
          value={values.department}
          onChange={(e) => onChange('department', e.target.value)}
        />
        {errors.department && <div className="invalid-feedback">{errors.department}</div>}
      </div>

      <div className="col-12">
        <div className="form-check form-switch mt-1">
          <input
            id={`${idPrefix}-pwd-perm`}
            type="checkbox"
            className="form-check-input"
            checked={values.password_change_enabled}
            onChange={(e) => onChange('password_change_enabled', e.target.checked)}
          />
          <label htmlFor={`${idPrefix}-pwd-perm`} className="form-check-label small fw-semibold">
            Activate Self Password Change Permission (via Email OTP)
          </label>
        </div>
      </div>
    </div>
  );
}
