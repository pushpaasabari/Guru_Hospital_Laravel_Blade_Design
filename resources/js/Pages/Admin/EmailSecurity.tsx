import React, { useMemo, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import { formatDateTime } from '../../utils/dateFormatter';

interface EmailSecuritySettingsData {
  mailer: string;
  smtp_host: string;
  smtp_port: number;
  smtp_encryption: string;
  smtp_username: string;
  has_smtp_password: boolean;
  from_address: string;
  from_name: string;
  reply_to_address: string;
  allow_password_change: boolean;
  otp_expiry_minutes: number;
  otp_max_attempts: number;
  is_smtp_configured: boolean;
  last_test_status?: string | null;
  last_test_message?: string | null;
  last_tested_at?: string | null;
}

interface StaffPermissionRow {
  id: number;
  name: string;
  email: string;
  role: string;
  department?: string | null;
  is_active: boolean;
  password_change_enabled: boolean;
  password_changed_at?: string | null;
}

interface Props {
  settings: EmailSecuritySettingsData;
  staffUsers: StaffPermissionRow[];
  stats: {
    total_users: number;
    permitted_users: number;
    smtp_ready: boolean;
  };
}

export default function EmailSecurity({ settings, staffUsers, stats }: Props) {
  const { auth } = usePage<{ auth: { user: { email?: string; name?: string } | null } }>().props;
  const [showSmtpPassword, setShowSmtpPassword] = useState(false);
  const [userSearch, setUserSearch] = useState('');

  const { data, setData, put, processing, errors } = useForm({
    mailer: settings.mailer || 'smtp',
    smtp_host: settings.smtp_host || '',
    smtp_port: String(settings.smtp_port || 587),
    smtp_encryption: settings.smtp_encryption || 'tls',
    smtp_username: settings.smtp_username || '',
    smtp_password: '',
    clear_smtp_password: false,
    from_address: settings.from_address || '',
    from_name: settings.from_name || 'Guru Hospital',
    reply_to_address: settings.reply_to_address || '',
    allow_password_change: Boolean(settings.allow_password_change),
    otp_expiry_minutes: String(settings.otp_expiry_minutes || 10),
    otp_max_attempts: String(settings.otp_max_attempts || 5),
  });

  const testForm = useForm({
    test_recipient_email: auth.user?.email || '',
  });

  const handleSaveSettings = (e: React.FormEvent) => {
    e.preventDefault();
    put('/admin/email-security', {
      preserveScroll: true,
      onSuccess: () => {
        setData('smtp_password', '');
        setData('clear_smtp_password', false);
      },
    });
  };

  const handleSendTestEmail = (e: React.FormEvent) => {
    e.preventDefault();
    testForm.post('/admin/email-security/test-email', {
      preserveScroll: true,
    });
  };

  const handleToggleUserPermission = (staff: StaffPermissionRow) => {
    const verb = staff.password_change_enabled ? 'revoke' : 'activate';
    if (confirm(`Are you sure you want to ${verb} password change permission for ${staff.name}?`)) {
      router.patch(`/users/${staff.id}/toggle-password-permission`, {}, { preserveScroll: true });
    }
  };

  const handleActivateAllStaff = () => {
    if (confirm('Activate self password change permission (with Email OTP) for all active staff accounts?')) {
      router.post('/admin/email-security/activate-all-staff', {}, { preserveScroll: true });
    }
  };

  const filteredStaff = useMemo(() => {
    const q = userSearch.trim().toLowerCase();
    if (!q) return staffUsers;
    return staffUsers.filter(
      (u) =>
        u.name.toLowerCase().includes(q) ||
        u.email.toLowerCase().includes(q) ||
        u.role.toLowerCase().includes(q) ||
        (u.department || '').toLowerCase().includes(q)
    );
  }, [staffUsers, userSearch]);

  return (
    <AppLayout>
      <Head title="Email Credentials & Password Security — Guru Hospital" />

      {/* Page Header */}
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
          <div className="d-flex align-items-center gap-2 mb-1">
            <span className="p-2 rounded-circle bg-primary-subtle text-primary">
              <i className="bi bi-shield-lock fs-5"></i>
            </span>
            <h1 className="h3 fw-bold mb-0 text-dark" style={{ letterSpacing: '-0.02em' }}>
              Email Credentials &amp; Password Security
            </h1>
          </div>
          <p className="text-muted mb-0" style={{ fontSize: '13.5px' }}>
            Configure SMTP email credentials in the database for sending OTPs and activate staff password change permissions.
          </p>
        </div>

        <div className="d-flex flex-wrap gap-2">
          <Link href="/settings/password" className="btn btn-outline-primary">
            <i className="bi bi-key me-1"></i> My Password Settings
          </Link>
          <Link href="/users" className="btn btn-outline-secondary">
            <i className="bi bi-people me-1"></i> Staff Users
          </Link>
        </div>
      </div>

      {/* Status Summary Row */}
      <div className="row g-3 mb-4">
        <div className="col-6 col-md-4">
          <div className="card border-0 shadow-sm p-3 h-100" style={{ borderRadius: '18px' }}>
            <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
              Password Change Policy
            </div>
            <div className="mt-1 d-flex align-items-center gap-2">
              <span
                className={`badge ${
                  settings.allow_password_change
                    ? 'bg-success-subtle text-success border border-success-subtle'
                    : 'bg-warning-subtle text-warning-emphasis border border-warning-subtle'
                }`}
              >
                {settings.allow_password_change ? 'Activated by Admin' : 'Disabled'}
              </span>
            </div>
          </div>
        </div>

        <div className="col-6 col-md-4">
          <div className="card border-0 shadow-sm p-3 h-100" style={{ borderRadius: '18px' }}>
            <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
              SMTP Email Mailer
            </div>
            <div className="mt-1 d-flex align-items-center gap-2">
              <span
                className={`badge ${
                  stats.smtp_ready
                    ? 'bg-success-subtle text-success border border-success-subtle'
                    : 'bg-danger-subtle text-danger border border-danger-subtle'
                }`}
              >
                {stats.smtp_ready ? 'Configured in DB' : 'SMTP Not Configured'}
              </span>
            </div>
          </div>
        </div>

        <div className="col-12 col-md-4">
          <div className="card border-0 shadow-sm p-3 h-100" style={{ borderRadius: '18px' }}>
            <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
              Permitted Staff Accounts
            </div>
            <div className="mt-1 fw-bold fs-5 text-dark">
              {stats.permitted_users} <span className="text-muted fs-6 fw-normal">/ {stats.total_users} users</span>
            </div>
          </div>
        </div>
      </div>

      <div className="row g-4 mb-4">
        {/* Left Form: SMTP Email Credentials & Global Policy */}
        <div className="col-12 col-lg-7">
          <div className="card border-0 shadow-sm h-100" style={{ borderRadius: '20px' }}>
            <div className="card-header bg-white py-3 px-4 border-bottom d-flex align-items-center justify-content-between">
              <span className="fw-bold text-dark">
                <i className="bi bi-envelope-at text-primary me-2"></i>
                SMTP Email Credentials &amp; OTP Activation
              </span>
              {settings.has_smtp_password && (
                <span className="badge bg-success-subtle text-success border border-success-subtle">
                  <i className="bi bi-lock-fill me-1"></i> Password Encrypted in DB
                </span>
              )}
            </div>

            <form onSubmit={handleSaveSettings} className="card-body p-4">
              {/* Master Activation Switch */}
              <div
                className={`p-3 mb-4 rounded-3 border ${
                  data.allow_password_change
                    ? 'bg-success-subtle border-success-subtle'
                    : 'bg-light border-secondary-subtle'
                }`}
              >
                <div className="form-check form-switch mb-1">
                  <input
                    id="allow_password_change"
                    type="checkbox"
                    className="form-check-input"
                    checked={data.allow_password_change}
                    onChange={(e) => setData('allow_password_change', e.target.checked)}
                  />
                  <label htmlFor="allow_password_change" className="form-check-label fw-bold text-dark">
                    Activate Password Change Settings (via Email OTP)
                  </label>
                </div>
                <div className="small text-muted">
                  When enabled, staff users who also have their individual permission activated below can request a 6-digit Email OTP to update their password.
                </div>
              </div>

              <div className="row g-3">
                <div className="col-md-6">
                  <label className="form-label fw-semibold">SMTP Host</label>
                  <input
                    type="text"
                    className={`form-control ${errors.smtp_host ? 'is-invalid' : ''}`}
                    placeholder="e.g. smtp.gmail.com"
                    value={data.smtp_host}
                    onChange={(e) => setData('smtp_host', e.target.value.replace(/\s+/g, ''))}
                  />
                  {errors.smtp_host && <div className="invalid-feedback">{errors.smtp_host}</div>}
                </div>

                <div className="col-6 col-md-3">
                  <label className="form-label fw-semibold">SMTP Port</label>
                  <input
                    type="number"
                    min={1}
                    max={65535}
                    className={`form-control ${errors.smtp_port ? 'is-invalid' : ''}`}
                    value={data.smtp_port}
                    onChange={(e) => setData('smtp_port', e.target.value.replace(/\D+/g, ''))}
                    required
                  />
                  {errors.smtp_port && <div className="invalid-feedback">{errors.smtp_port}</div>}
                </div>

                <div className="col-6 col-md-3">
                  <label className="form-label fw-semibold">Encryption</label>
                  <select
                    className={`form-select ${errors.smtp_encryption ? 'is-invalid' : ''}`}
                    value={data.smtp_encryption}
                    onChange={(e) => {
                      const enc = e.target.value;
                      setData((prev) => ({
                        ...prev,
                        smtp_encryption: enc,
                        smtp_port: enc === 'ssl' ? '465' : enc === 'tls' ? '587' : prev.smtp_port,
                      }));
                    }}
                  >
                    <option value="tls">TLS (587)</option>
                    <option value="ssl">SSL (465)</option>
                    <option value="none">None</option>
                  </select>
                  {errors.smtp_encryption && <div className="invalid-feedback">{errors.smtp_encryption}</div>}
                </div>

                <div className="col-md-6">
                  <label className="form-label fw-semibold">SMTP Username / Login Email</label>
                  <input
                    type="text"
                    className={`form-control ${errors.smtp_username ? 'is-invalid' : ''}`}
                    placeholder="e.g. noreply@guruhospital.com"
                    value={data.smtp_username}
                    onChange={(e) => setData('smtp_username', e.target.value)}
                  />
                  {errors.smtp_username && <div className="invalid-feedback">{errors.smtp_username}</div>}
                </div>

                <div className="col-md-6">
                  <label className="form-label fw-semibold">SMTP Password / App Password</label>
                  <div className="fg-pwd-input-wrap">
                    <input
                      type={showSmtpPassword ? 'text' : 'password'}
                      className={`form-control ${errors.smtp_password ? 'is-invalid' : ''}`}
                      placeholder={
                        settings.has_smtp_password
                          ? 'Saved (leave blank to keep unchanged)'
                          : 'Enter SMTP password / app password'
                      }
                      value={data.smtp_password}
                      onChange={(e) => setData('smtp_password', e.target.value)}
                      autoComplete="new-password"
                    />
                    <button
                      type="button"
                      className="fg-pwd-toggle-btn"
                      onClick={() => setShowSmtpPassword((v) => !v)}
                      title="Toggle password visibility"
                      aria-label="Toggle SMTP password visibility"
                    >
                      <i className={`bi ${showSmtpPassword ? 'bi-eye-slash' : 'bi-eye'}`}></i>
                    </button>
                  </div>
                  {errors.smtp_password && <div className="text-danger small mt-1">{errors.smtp_password}</div>}
                  {settings.has_smtp_password && (
                    <div className="form-check mt-1">
                      <input
                        id="clear_smtp_password"
                        type="checkbox"
                        className="form-check-input"
                        checked={data.clear_smtp_password}
                        onChange={(e) => setData('clear_smtp_password', e.target.checked)}
                      />
                      <label htmlFor="clear_smtp_password" className="form-check-label small text-danger">
                        Clear saved SMTP password
                      </label>
                    </div>
                  )}
                </div>

                <div className="col-md-6">
                  <label className="form-label fw-semibold">Sender From Email</label>
                  <input
                    type="email"
                    className={`form-control ${errors.from_address ? 'is-invalid' : ''}`}
                    placeholder="e.g. noreply@guruhospital.com"
                    value={data.from_address}
                    onChange={(e) => setData('from_address', e.target.value.trim())}
                  />
                  {errors.from_address && <div className="invalid-feedback">{errors.from_address}</div>}
                </div>

                <div className="col-md-6">
                  <label className="form-label fw-semibold">Sender Display Name</label>
                  <input
                    type="text"
                    className={`form-control ${errors.from_name ? 'is-invalid' : ''}`}
                    placeholder="Guru Hospital"
                    value={data.from_name}
                    onChange={(e) => setData('from_name', e.target.value)}
                    required
                  />
                  {errors.from_name && <div className="invalid-feedback">{errors.from_name}</div>}
                </div>

                <div className="col-md-6">
                  <label className="form-label fw-semibold">Reply-To Email (Optional)</label>
                  <input
                    type="email"
                    className={`form-control ${errors.reply_to_address ? 'is-invalid' : ''}`}
                    placeholder="e.g. admin@guruhospital.com"
                    value={data.reply_to_address}
                    onChange={(e) => setData('reply_to_address', e.target.value.trim())}
                  />
                  {errors.reply_to_address && <div className="invalid-feedback">{errors.reply_to_address}</div>}
                </div>

                <div className="col-6 col-md-3">
                  <label className="form-label fw-semibold">OTP Expiry (min)</label>
                  <input
                    type="number"
                    min={3}
                    max={30}
                    className={`form-control ${errors.otp_expiry_minutes ? 'is-invalid' : ''}`}
                    value={data.otp_expiry_minutes}
                    onChange={(e) => setData('otp_expiry_minutes', e.target.value.replace(/\D+/g, ''))}
                    required
                  />
                  {errors.otp_expiry_minutes && (
                    <div className="invalid-feedback">{errors.otp_expiry_minutes}</div>
                  )}
                </div>

                <div className="col-6 col-md-3">
                  <label className="form-label fw-semibold">Max OTP Attempts</label>
                  <input
                    type="number"
                    min={3}
                    max={10}
                    className={`form-control ${errors.otp_max_attempts ? 'is-invalid' : ''}`}
                    value={data.otp_max_attempts}
                    onChange={(e) => setData('otp_max_attempts', e.target.value.replace(/\D+/g, ''))}
                    required
                  />
                  {errors.otp_max_attempts && (
                    <div className="invalid-feedback">{errors.otp_max_attempts}</div>
                  )}
                </div>
              </div>

              <div className="mt-4 d-flex justify-content-end">
                <button type="submit" className="btn btn-primary px-4" disabled={processing}>
                  <i className="bi bi-check2-circle me-1"></i>
                  {processing ? 'Saving...' : 'Save Email & Password Settings'}
                </button>
              </div>
            </form>
          </div>
        </div>

        {/* Right Column: Live Test Email Delivery */}
        <div className="col-12 col-lg-5">
          <div className="card border-0 shadow-sm mb-4" style={{ borderRadius: '20px' }}>
            <div className="card-header bg-white py-3 px-4 border-bottom fw-bold text-dark">
              <i className="bi bi-send-check text-success me-2"></i>
              Test OTP Email Delivery
            </div>
            <form onSubmit={handleSendTestEmail} className="card-body p-4">
              <p className="text-muted small mb-3">
                Verify your saved database SMTP credentials by sending a test OTP email to an inbox you can check.
              </p>

              <div className="mb-3">
                <label className="form-label fw-semibold">Test Recipient Email</label>
                <input
                  type="email"
                  className={`form-control ${testForm.errors.test_recipient_email ? 'is-invalid' : ''}`}
                  value={testForm.data.test_recipient_email}
                  onChange={(e) => testForm.setData('test_recipient_email', e.target.value.trim())}
                  placeholder="admin@guruhospital.com"
                  required
                />
                {testForm.errors.test_recipient_email && (
                  <div className="invalid-feedback">{testForm.errors.test_recipient_email}</div>
                )}
              </div>

              <button
                type="submit"
                className="btn btn-outline-success w-100 fw-semibold"
                disabled={testForm.processing || !settings.is_smtp_configured}
              >
                <i className="bi bi-envelope-paper me-1"></i>
                {testForm.processing ? 'Sending Test Email...' : 'Send Test OTP Email'}
              </button>

              {settings.last_tested_at && (
                <div
                  className={`mt-3 p-3 rounded-3 small border ${
                    settings.last_test_status === 'success'
                      ? 'bg-success-subtle border-success-subtle text-success-emphasis'
                      : 'bg-danger-subtle border-danger-subtle text-danger-emphasis'
                  }`}
                >
                  <div className="fw-bold mb-1">
                    Last Test: {settings.last_test_status === 'success' ? 'Succeeded' : 'Failed'}
                  </div>
                  <div>{settings.last_test_message}</div>
                  <div className="text-muted mt-1" style={{ fontSize: '11px' }}>
                    {formatDateTime(settings.last_tested_at)}
                  </div>
                </div>
              )}
            </form>
          </div>

          <div className="card border-0 shadow-sm p-4" style={{ borderRadius: '20px', background: '#f8fafc' }}>
            <h6 className="fw-bold text-dark mb-2">
              <i className="bi bi-info-circle text-primary me-1"></i> Security Controls Applied
            </h6>
            <ul className="small text-muted mb-0 ps-3 d-flex flex-column gap-1">
              <li>All form inputs are trimmed, sanitized, and validated before saving.</li>
              <li>SMTP password is stored encrypted with Laravel <code>Crypt</code> and never exposed back to the browser.</li>
              <li>Generated OTP codes are hashed (one-way) in DB, expire automatically, and lock after failed attempts.</li>
            </ul>
          </div>
        </div>
      </div>

      {/* Staff Permission Matrix */}
      <div className="card border-0 shadow-sm" style={{ borderRadius: '20px' }}>
        <div className="card-header bg-white py-3 px-4 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2">
          <div>
            <h5 className="fw-bold mb-0 text-dark">Staff Password Change Permissions</h5>
            <div className="text-muted small">
              Activate or revoke self-service Email OTP password change access for individual hospital users.
            </div>
          </div>

          <div className="d-flex flex-wrap align-items-center gap-2">
            <input
              type="search"
              className="form-control form-control-sm"
              style={{ width: '220px' }}
              placeholder="Search staff name, email, role..."
              value={userSearch}
              onChange={(e) => setUserSearch(e.target.value)}
            />
            <button
              type="button"
              onClick={handleActivateAllStaff}
              className="btn btn-sm btn-primary"
              style={{ borderRadius: '8px' }}
            >
              <i className="bi bi-check2-all me-1"></i> Activate All Active Staff
            </button>
          </div>
        </div>

        <div className="table-responsive">
          <table className="table table-hover align-middle mb-0 fg-fit-table fg-mobile-stack-table">
            <thead className="table-light text-muted small text-uppercase">
              <tr>
                <th style={{ width: '28%' }}>Staff Name &amp; Email</th>
                <th style={{ width: '16%' }}>Role &amp; Dept</th>
                <th style={{ width: '13%' }}>Account</th>
                <th style={{ width: '17%' }}>Last Password Change</th>
                <th style={{ width: '14%' }}>OTP Permission</th>
                <th style={{ width: '12%' }} className="text-end">Action</th>
              </tr>
            </thead>
            <tbody>
              {filteredStaff.map((staff) => (
                <tr key={staff.id}>
                  <td data-label="Staff Name & Email">
                    <div className="fw-bold text-dark">{staff.name}</div>
                    <div className="text-muted small">{staff.email}</div>
                  </td>
                  <td data-label="Role & Dept">
                    <span className="badge bg-secondary text-uppercase" style={{ fontSize: '10px' }}>
                      {staff.role.replace(/_/g, ' ')}
                    </span>
                    <div className="text-muted small mt-0.5">{staff.department || 'General'}</div>
                  </td>
                  <td data-label="Account">
                    {staff.is_active ? (
                      <span className="badge badge-approved">Active</span>
                    ) : (
                      <span className="badge badge-returned_for_correction">Deactivated</span>
                    )}
                  </td>
                  <td data-label="Last Password Change">
                    <span className="small text-muted">
                      {staff.password_changed_at ? formatDateTime(staff.password_changed_at) : 'Default / Not changed'}
                    </span>
                  </td>
                  <td data-label="OTP Permission">
                    <span
                      className={`badge ${
                        staff.password_change_enabled
                          ? 'bg-success-subtle text-success border border-success-subtle'
                          : 'bg-light text-muted border'
                      }`}
                    >
                      {staff.password_change_enabled ? 'Activated' : 'Not Activated'}
                    </span>
                  </td>
                  <td className="text-end" data-label="Action">
                    <button
                      type="button"
                      onClick={() => handleToggleUserPermission(staff)}
                      className={`btn btn-sm ${
                        staff.password_change_enabled ? 'btn-outline-danger' : 'btn-outline-success'
                      }`}
                      style={{ borderRadius: '8px' }}
                    >
                      {staff.password_change_enabled ? 'Revoke' : 'Activate'}
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </AppLayout>
  );
}
