import { useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';

interface User {
  id: number;
  name: string;
  email: string;
  role: string;
  doctor_reg_no?: string;
  department?: string;
  is_active: boolean;
  password_change_enabled?: boolean;
}

interface Props {
  users: User[];
  emailSecurity?: {
    allow_password_change?: boolean;
    is_smtp_configured?: boolean;
  };
}

const ROLE_OPTIONS = [
  { value: 'doctor', label: 'Doctor / Clinician (Can Review & Approve)' },
  { value: 'nursing_staff', label: 'Nursing Staff (Can Enter & Draft)' },
  { value: 'ot_staff', label: 'OT Staff (Can Enter OT Notes)' },
  { value: 'mrd_staff', label: 'MRD Staff (Medical Records Archive)' },
  { value: 'administrator', label: 'Administrator (Full Access)' },
  { value: 'auditor', label: 'Auditor (Read-Only Quality Audit)' },
] as const;

interface StaffUserProfileFieldsProps {
  idPrefix: string;
  values: {
    name: string;
    email: string;
    password?: string;
    role: string;
    doctor_reg_no: string;
    department: string;
    password_change_enabled: boolean;
  };
  errors: Record<string, string | undefined>;
  onChange: (field: any, value: any) => void;
  includePassword?: boolean;
  lockRole?: boolean;
}

function StaffUserProfileFields({
  idPrefix,
  values,
  errors,
  onChange,
  includePassword = false,
  lockRole = false,
}: StaffUserProfileFieldsProps) {
  return (
    <>
      <div className="mb-3">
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

      <div className="mb-3">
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
        <div className="mb-3">
          <label className="form-label required fw-semibold">Password</label>
          <input
            type="password"
            className={`form-control ${errors.password ? 'is-invalid' : ''}`}
            minLength={8}
            value={values.password ?? ''}
            onChange={(e) => onChange('password', e.target.value)}
            required
          />
          {errors.password && <div className="invalid-feedback">{errors.password}</div>}
        </div>
      )}

      <div className="mb-3">
        <label className="form-label required fw-semibold">Hospital Role</label>
        <select
          className={`form-select ${errors.role ? 'is-invalid' : ''}`}
          value={values.role}
          onChange={(e) => onChange('role', e.target.value)}
          disabled={lockRole}
          required
        >
          {ROLE_OPTIONS.map((option) => (
            <option key={option.value} value={option.value}>
              {option.label}
            </option>
          ))}
        </select>
        {lockRole && (
          <div className="form-text text-muted">
            Your own Administrator role cannot be changed from this screen.
          </div>
        )}
        {errors.role && <div className="invalid-feedback">{errors.role}</div>}
      </div>

      <div className="mb-3">
        <label className="form-label fw-semibold">
          Doctor Medical Council Reg No (if Doctor)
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

      <div className="mb-3">
        <label className="form-label fw-semibold">Department / Unit</label>
        <input
          type="text"
          className={`form-control ${errors.department ? 'is-invalid' : ''}`}
          placeholder="e.g. General Surgery, OBGYN, OT"
          value={values.department}
          onChange={(e) => onChange('department', e.target.value)}
        />
        {errors.department && <div className="invalid-feedback">{errors.department}</div>}
      </div>

      <div className="form-check form-switch mb-2">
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
    </>
  );
}

export default function Index({ users, emailSecurity }: Props) {
  const { auth } = usePage<{ auth: { user: any } }>().props;
  const currentUser = auth.user;
  const [modalOpen, setModalOpen] = useState(false);
  const [editingUser, setEditingUser] = useState<User | null>(null);

  const { data, setData, post, processing, reset, errors } = useForm({
    name: '',
    email: '',
    password: '',
    role: 'doctor',
    doctor_reg_no: '',
    department: '',
    password_change_enabled: false,
  });

  const editForm = useForm({
    name: '',
    email: '',
    role: 'doctor',
    doctor_reg_no: '',
    department: '',
    password_change_enabled: false,
  });

  const handleCreateUser = (e: React.FormEvent) => {
    e.preventDefault();
    post('/users', {
      onSuccess: () => {
        reset();
        setModalOpen(false);
      },
    });
  };

  const handleOpenEditModal = (user: User) => {
    editForm.clearErrors();
    editForm.setData({
      name: user.name ?? '',
      email: user.email ?? '',
      role: user.role ?? 'doctor',
      doctor_reg_no: user.doctor_reg_no ?? '',
      department: user.department ?? '',
      password_change_enabled: Boolean(user.password_change_enabled),
    });
    setEditingUser(user);
  };

  const handleCloseEditModal = () => {
    editForm.clearErrors();
    setEditingUser(null);
  };

  const handleUpdateUser = (e: React.FormEvent) => {
    e.preventDefault();
    if (!editingUser) return;
    editForm.put(`/users/${editingUser.id}`, {
      preserveScroll: true,
      onSuccess: () => {
        setEditingUser(null);
      },
    });
  };

  const handleToggle = (user: User) => {
    if (confirm(`Are you sure you want to ${user.is_active ? 'deactivate' : 'activate'} ${user.name}?`)) {
      router.patch(`/users/${user.id}/toggle`);
    }
  };

  const handleTogglePasswordPermission = (user: User) => {
    const nextAction = user.password_change_enabled ? 'revoke' : 'activate';
    if (confirm(`Are you sure you want to ${nextAction} self password change permission for ${user.name}?`)) {
      router.patch(`/users/${user.id}/toggle-password-permission`, {}, { preserveScroll: true });
    }
  };

  return (
    <AppLayout>
      <Head title="Staff User Management — Guru Hospital" />

      <div className="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
          <h1 className="h3 fw-bold mb-1 text-dark" style={{ letterSpacing: '-0.02em' }}>
            Hospital Staff & Role Management
          </h1>
          <p className="text-muted mb-0">
            Manage authorized users, doctor medical council registration numbers, and role-based
            permissions.
          </p>
        </div>
        <div className="d-flex flex-wrap gap-2">
          <Link href="/admin/email-security" className="btn btn-outline-secondary">
            <i className="bi bi-shield-lock me-1"></i> Email &amp; Password Settings
          </Link>
          <button
            type="button"
            className="btn btn-primary"
            onClick={() => setModalOpen(true)}
          >
            <i className="bi bi-person-plus-fill me-1"></i> Add Hospital Staff User
          </button>
        </div>
      </div>

      {emailSecurity && !emailSecurity.allow_password_change && (
        <div className="alert alert-info border-0 shadow-sm d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
          <span className="small">
            <i className="bi bi-info-circle-fill me-2"></i>
            Global <strong>Password Change via Email OTP</strong> is currently disabled in{' '}
            <Link href="/admin/email-security" className="fw-semibold">
              Email &amp; Password Settings
            </Link>. Both global activation and per-user permission are required before staff can update their passwords.
          </span>
        </div>
      )}

      <div className="card shadow-sm border-0" style={{ borderRadius: '20px' }}>
        <div className="table-responsive">
          <table className="table table-hover align-middle mb-0 fg-fit-table fg-mobile-stack-table">
            <thead className="table-light text-muted small text-uppercase">
              <tr>
                <th style={{ width: '24%' }}>Staff Name &amp; Email</th>
                <th style={{ width: '15%' }}>Role &amp; Permissions</th>
                <th style={{ width: '13%' }}>Department</th>
                <th style={{ width: '12%' }}>Doctor Reg No</th>
                <th style={{ width: '10%' }}>Status</th>
                <th style={{ width: '14%' }}>Password OTP Perm</th>
                <th style={{ width: '12%' }} className="text-end">Actions</th>
              </tr>
            </thead>
            <tbody>
              {users.map((u) => (
                <tr key={u.id}>
                  <td data-label="Staff Name & Email">
                    <div className="fw-bold text-dark">{u.name}</div>
                    <div className="text-muted small">{u.email}</div>
                  </td>
                  <td data-label="Role & Permissions">
                    <span
                      className="badge bg-secondary text-uppercase"
                      style={{ fontSize: '0.7rem' }}
                    >
                      {u.role.replace(/_/g, ' ')}
                    </span>
                  </td>
                  <td data-label="Department">
                    <span className="small">{u.department || 'General'}</span>
                  </td>
                  <td data-label="Doctor Reg No">
                    {u.doctor_reg_no ? (
                      <span className="badge bg-light text-dark border font-monospace">
                        {u.doctor_reg_no}
                      </span>
                    ) : (
                      <span className="text-muted small">—</span>
                    )}
                  </td>
                  <td data-label="Status">
                    {u.is_active ? (
                      <span className="badge badge-approved">Active</span>
                    ) : (
                      <span className="badge badge-returned_for_correction">Deactivated</span>
                    )}
                  </td>
                  <td data-label="Password OTP Perm">
                    <div className="d-flex flex-wrap align-items-center gap-1">
                      <span
                        className={`badge ${
                          u.password_change_enabled
                            ? 'bg-success-subtle text-success border border-success-subtle'
                            : 'bg-light text-muted border'
                        }`}
                        style={{ fontSize: '10.5px' }}
                      >
                        {u.password_change_enabled ? 'Activated' : 'Not Activated'}
                      </span>
                      <button
                        type="button"
                        onClick={() => handleTogglePasswordPermission(u)}
                        className={`btn btn-sm py-0 px-2 ${
                          u.password_change_enabled ? 'btn-outline-warning' : 'btn-outline-primary'
                        }`}
                        style={{ fontSize: '11px', borderRadius: '6px' }}
                      >
                        {u.password_change_enabled ? 'Revoke' : 'Activate'}
                      </button>
                    </div>
                  </td>
                  <td className="text-end" data-label="Actions">
                    <div className="d-inline-flex align-items-center justify-content-end gap-2 flex-wrap">
                      <button
                        type="button"
                        onClick={() => handleOpenEditModal(u)}
                        className="btn btn-sm btn-outline-primary"
                      >
                        <i className="bi bi-pencil-square me-1"></i>Edit
                      </button>
                      {u.id !== currentUser?.id ? (
                        <button
                          type="button"
                          onClick={() => handleToggle(u)}
                          className={`btn btn-sm ${u.is_active ? 'btn-outline-danger' : 'btn-outline-success'}`}
                        >
                          {u.is_active ? 'Deactivate' : 'Activate'}
                        </button>
                      ) : (
                        <span className="badge bg-light text-muted border">Current User</span>
                      )}
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      {/* Create User Modal */}
      {modalOpen && (
        <div
          className="modal fade show d-block"
          tabIndex={-1}
          style={{ backgroundColor: 'rgba(0,0,0,0.5)' }}
        >
          <div className="modal-dialog modal-dialog-centered">
            <form onSubmit={handleCreateUser} className="modal-content border-0 shadow-lg">
              <div className="modal-header">
                <h5 className="modal-title fw-bold" style={{ letterSpacing: '-0.01em' }}>
                  Add Hospital Staff User
                </h5>
                <button
                  type="button"
                  className="btn-close"
                  onClick={() => setModalOpen(false)}
                ></button>
              </div>
              <div className="modal-body p-4">
                <StaffUserProfileFields
                  idPrefix="new-user"
                  values={data}
                  errors={errors}
                  onChange={setData}
                  includePassword
                />
              </div>
              <div className="modal-footer">
                <button
                  type="button"
                  className="btn btn-outline-secondary"
                  onClick={() => setModalOpen(false)}
                >
                  Cancel
                </button>
                <button type="submit" className="btn btn-primary" disabled={processing}>
                  {processing ? 'Creating...' : 'Create User Account'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Edit User Modal */}
      {editingUser && (
        <div
          className="modal fade show d-block"
          tabIndex={-1}
          style={{ backgroundColor: 'rgba(0,0,0,0.5)' }}
        >
          <div className="modal-dialog modal-dialog-centered">
            <form onSubmit={handleUpdateUser} className="modal-content border-0 shadow-lg">
              <div className="modal-header">
                <h5 className="modal-title fw-bold" style={{ letterSpacing: '-0.01em' }}>
                  Edit Hospital Staff User
                </h5>
                <button
                  type="button"
                  className="btn-close"
                  onClick={handleCloseEditModal}
                ></button>
              </div>
              <div className="modal-body p-4">
                <StaffUserProfileFields
                  idPrefix="edit-user"
                  values={editForm.data}
                  errors={editForm.errors}
                  onChange={editForm.setData}
                  lockRole={editingUser.id === currentUser?.id}
                />
              </div>
              <div className="modal-footer">
                <button
                  type="button"
                  className="btn btn-outline-secondary"
                  onClick={handleCloseEditModal}
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="btn btn-primary"
                  disabled={editForm.processing}
                >
                  {editForm.processing ? 'Saving...' : 'Save Changes'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </AppLayout>
  );
}

