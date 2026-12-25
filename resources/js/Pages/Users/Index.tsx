import { useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import StaffUserProfileFields from '../../Components/StaffUserProfileFields';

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
  canManageSuperAdmin?: boolean;
  emailSecurity?: {
    allow_password_change?: boolean;
    is_smtp_configured?: boolean;
  };
}

export default function Index({ users, canManageSuperAdmin = false, emailSecurity }: Props) {
  const { auth } = usePage<{ auth: { user: any } }>().props;
  const currentUser = auth.user;
  const isSuperAdminActor = Boolean(canManageSuperAdmin || currentUser?.is_super_admin);
  const [editingUser, setEditingUser] = useState<User | null>(null);

  const editForm = useForm({
    name: '',
    email: '',
    role: 'doctor',
    doctor_reg_no: '',
    department: '',
    password_change_enabled: false,
  });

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
          {isSuperAdminActor && (
            <Link href="/admin/email-security" className="btn btn-outline-secondary">
              <i className="bi bi-shield-lock me-1"></i> Email &amp; Password Settings
            </Link>
          )}
          <Link href="/users/create" className="btn btn-primary">
            <i className="bi bi-person-plus-fill me-1"></i> Create Admin / Staff User
          </Link>
        </div>
      </div>

      {emailSecurity && !emailSecurity.allow_password_change && (
        <div className="alert alert-info border-0 shadow-sm d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
          <span className="small">
            <i className="bi bi-info-circle-fill me-2"></i>
            Global <strong>Password Change via Email OTP</strong> is currently disabled{' '}
            {isSuperAdminActor ? (
              <>
                in{' '}
                <Link href="/admin/email-security" className="fw-semibold">
                  Email &amp; Password Settings
                </Link>
              </>
            ) : (
              '(Super Admin Email & Password Settings)'
            )}
            . Both global activation and per-user permission are required before staff can update their passwords.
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
                <th style={{ width: '14%' }}>OTP Reset</th>
                <th style={{ width: '12%' }} className="text-end">Actions</th>
              </tr>
            </thead>
            <tbody>
              {users.map((u) => {
                const isTargetSuperAdmin = u.role === 'super_admin';
                const canMutateTarget = !isTargetSuperAdmin || isSuperAdminActor;
                return (
                <tr key={u.id}>
                  <td data-label="Staff Name & Email">
                    <div className="fw-bold text-dark">{u.name}</div>
                    <div className="text-muted small">{u.email}</div>
                  </td>
                  <td data-label="Role & Permissions">
                    <span
                      className={`badge text-uppercase ${
                        isTargetSuperAdmin ? 'bg-dark text-white' : 'bg-secondary'
                      }`}
                      style={{ fontSize: '0.7rem' }}
                    >
                      {isTargetSuperAdmin && <i className="bi bi-shield-fill-check me-1"></i>}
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
                  <td data-label="OTP Reset">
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
                      {canMutateTarget && (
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
                      )}
                    </div>
                  </td>
                  <td className="text-end" data-label="Actions">
                    <div className="d-inline-flex align-items-center justify-content-end gap-2 flex-wrap">
                      {canMutateTarget ? (
                        <>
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
                        </>
                      ) : (
                        <span className="badge bg-light text-muted border">Super Admin Protected</span>
                      )}
                    </div>
                  </td>
                </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      </div>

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
                  aria-label="Close" className="btn-close"
                  onClick={handleCloseEditModal}
                ></button>
              </div>
              <div className="modal-body p-4">
                <StaffUserProfileFields
                  idPrefix="edit-user"
                  values={editForm.data}
                  errors={editForm.errors}
                  onChange={editForm.setData}
                  allowSuperAdmin={isSuperAdminActor}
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

