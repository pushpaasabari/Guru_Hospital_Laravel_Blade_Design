import { FormEvent } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import StaffUserProfileFields, { STAFF_ROLE_OPTIONS } from '../../Components/StaffUserProfileFields';

interface Props {
  defaultRole?: string;
  canManageSuperAdmin?: boolean;
  emailSecurity?: {
    allow_password_change?: boolean;
    is_smtp_configured?: boolean;
  };
}

export default function Create({ defaultRole = 'administrator', canManageSuperAdmin = false, emailSecurity }: Props) {
  const { data, setData, post, processing, errors } = useForm({
    name: '',
    email: '',
    password: '',
    role: defaultRole,
    doctor_reg_no: '',
    department: defaultRole === 'administrator' || defaultRole === 'super_admin' ? 'Administration' : '',
    password_change_enabled: defaultRole === 'administrator' || defaultRole === 'super_admin',
  });

  const handleSelectRolePreset = (roleValue: string) => {
    const isAdminLevel = roleValue === 'administrator' || roleValue === 'super_admin';
    setData((prev) => ({
      ...prev,
      role: roleValue,
      department:
        isAdminLevel && !prev.department
          ? 'Administration'
          : !isAdminLevel && prev.department === 'Administration'
          ? ''
          : prev.department,
      password_change_enabled: isAdminLevel ? true : prev.password_change_enabled,
    }));
  };

  const handleSubmit = (e: FormEvent) => {
    e.preventDefault();
    post('/users');
  };

  const isSuperAdminRole = data.role === 'super_admin';
  const isAdminRole = data.role === 'administrator' || isSuperAdminRole;
  const rolePresetOptions = STAFF_ROLE_OPTIONS.filter(
    (opt) => opt.value !== 'super_admin' || canManageSuperAdmin
  );

  return (
    <AppLayout>
      <Head title="Create Admin / Staff User — Guru Hospital" />

      <div className="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
          <h1 className="h3 fw-bold mb-1 text-dark" style={{ letterSpacing: '-0.02em' }}>
            Create Admin / Staff User
          </h1>
          <p className="text-muted mb-0">
            Create a new Hospital Administrator or clinical staff account with role-based access permissions.
          </p>
        </div>
        <div className="d-flex flex-wrap gap-2">
          {canManageSuperAdmin && (
            <Link href="/admin/email-security" className="btn btn-outline-secondary">
              <i className="bi bi-shield-lock me-1"></i> Email &amp; Password Settings
            </Link>
          )}
          <Link href="/users" className="btn btn-outline-secondary">
            <i className="bi bi-arrow-left me-1"></i> Back to Staff Users
          </Link>
        </div>
      </div>

      <div className="row justify-content-center">
        <div className="col-12 col-xl-10">
          <form onSubmit={handleSubmit} className="card border-0 shadow-sm" style={{ borderRadius: '20px' }}>
            <div className="card-header bg-white py-3 px-4 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2">
              <div className="fw-bold text-dark d-flex align-items-center gap-2">
                <i className="bi bi-person-plus-fill text-primary"></i>
                <span>New Account Details</span>
              </div>
              <div className="d-flex flex-wrap gap-1">
                {rolePresetOptions.map((opt) => (
                  <button
                    key={opt.value}
                    type="button"
                    onClick={() => handleSelectRolePreset(opt.value)}
                    className={`btn btn-sm ${
                      data.role === opt.value ? 'btn-primary' : 'btn-outline-secondary'
                    }`}
                    style={{ fontSize: '12px', borderRadius: '8px' }}
                  >
                    {opt.value === 'super_admin'
                      ? 'Super Admin'
                      : opt.value === 'administrator'
                      ? 'Admin'
                      : opt.label.split(' (')[0]}
                  </button>
                ))}
              </div>
            </div>

            <div className="card-body p-4">
              {isAdminRole && (
                <div className="alert alert-warning border-0 bg-warning-subtle text-warning-emphasis small d-flex align-items-center gap-2 mb-4">
                  <i className="bi bi-shield-exclamation fs-5"></i>
                  <span>
                    {isSuperAdminRole ? (
                      <>
                        <strong>Super Admin Role Selected:</strong> This user will have unrestricted access
                        to Database Backups, Restore, SMTP Email Credentials, Staff Users, Templates, and Audit Logs.
                      </>
                    ) : (
                      <>
                        <strong>Administrator Role Selected:</strong> This user will have full access to
                        Staff Users, Templates, Clinical Management, and Audit Logs. Backups, Restore &amp;
                        SMTP Credentials remain Super Admin only.
                      </>
                    )}
                  </span>
                </div>
              )}

              {canManageSuperAdmin && emailSecurity && !emailSecurity.allow_password_change && (
                <div className="alert alert-info border-0 small d-flex align-items-center gap-2 mb-4">
                  <i className="bi bi-info-circle-fill"></i>
                  <span>
                    Global Email OTP password change is currently inactive in{' '}
                    <Link href="/admin/email-security" className="fw-semibold">
                      Email &amp; Password Settings
                    </Link>
                    .
                  </span>
                </div>
              )}

              <StaffUserProfileFields
                idPrefix="create-user-page"
                layout="grid"
                values={data}
                errors={errors}
                onChange={setData}
                allowSuperAdmin={canManageSuperAdmin}
                includePassword
              />
            </div>

            <div className="card-footer bg-white py-3 px-4 border-top d-flex flex-wrap justify-content-end gap-2">
              <Link href="/users" className="btn btn-outline-secondary">
                Cancel
              </Link>
              <button type="submit" className="btn btn-primary px-4" disabled={processing}>
                <i className="bi bi-check-lg me-1"></i>
                {processing
                  ? 'Creating Account...'
                  : isSuperAdminRole
                  ? 'Create Super Admin Account'
                  : isAdminRole
                  ? 'Create Admin Account'
                  : 'Create User Account'}
              </button>
            </div>
          </form>
        </div>
      </div>
    </AppLayout>
  );
}
