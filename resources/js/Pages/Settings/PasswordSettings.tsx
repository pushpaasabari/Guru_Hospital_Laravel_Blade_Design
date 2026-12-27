import React, { useEffect, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import { formatDateTime } from '../../utils/dateFormatter';

interface Props {
  account: {
    name: string;
    email: string;
    role: string;
    is_super_admin?: boolean;
    is_admin: boolean;
    password_changed_at?: string | null;
  };
  securityStatus: {
    system_enabled: boolean;
    user_permitted: boolean;
    can_change_password: boolean;
    smtp_configured: boolean;
    otp_expiry_minutes: number;
    otp_max_attempts: number;
    cooldown_seconds: number;
    active_otp_expires_at?: string | null;
    session_driver: string;
    other_sessions_count?: number | null;
    current_ip?: string | null;
  };
}

export default function PasswordSettings({ account, securityStatus }: Props) {
  const [cooldown, setCooldown] = useState<number>(securityStatus.cooldown_seconds || 0);
  const [sendingOtp, setSendingOtp] = useState(false);
  const [loggingOutOthers, setLoggingOutOthers] = useState(false);
  const [showCurrentPwd, setShowCurrentPwd] = useState(false);
  const [showNewPwd, setShowNewPwd] = useState(false);

  useEffect(() => {
    setCooldown(securityStatus.cooldown_seconds || 0);
  }, [securityStatus.cooldown_seconds]);

  useEffect(() => {
    if (cooldown <= 0) return;
    const timer = window.setInterval(() => {
      setCooldown((prev) => (prev > 0 ? prev - 1 : 0));
    }, 1000);
    return () => window.clearInterval(timer);
  }, [cooldown]);

  const { data, setData, post, processing, reset, errors } = useForm({
    current_password: '',
    otp: '',
    new_password: '',
    new_password_confirmation: '',
    logout_other_sessions: true,
  });

  const [editingAdminEmail, setEditingAdminEmail] = useState(false);
  const [showEmailCurrentPwd, setShowEmailCurrentPwd] = useState(false);
  const emailForm = useForm<{
    email: string;
    current_password: string;
    email_current_password?: string;
  }>({
    email: account.email,
    current_password: '',
  });

  const handleToggleAdminEmailEdit = () => {
    emailForm.clearErrors();
    emailForm.setData({
      email: account.email,
      current_password: '',
    });
    setShowEmailCurrentPwd(false);
    setEditingAdminEmail((prev) => !prev);
  };

  const handleAdminEmailSubmit = (e: { preventDefault: () => void }) => {
    e.preventDefault();
    emailForm.put('/settings/password/email', {
      preserveScroll: true,
      onSuccess: () => {
        emailForm.reset('current_password');
        setShowEmailCurrentPwd(false);
        setEditingAdminEmail(false);
      },
    });
  };

  const handleSendOtp = () => {
    if (sendingOtp || cooldown > 0 || !securityStatus.can_change_password) return;
    setSendingOtp(true);
    router.post(
      '/settings/password/send-otp',
      {},
      {
        preserveScroll: true,
        onFinish: () => setSendingOtp(false),
      }
    );
  };

  const handleSubmitPassword = (e: React.FormEvent) => {
    e.preventDefault();
    post('/settings/password', {
      preserveScroll: true,
      onSuccess: () => {
        reset('current_password', 'otp', 'new_password', 'new_password_confirmation');
      },
    });
  };

  const handleLogoutOtherSessions = () => {
    if (
      loggingOutOthers ||
      !confirm('Sign out every other browser and device currently logged into your account?')
    ) {
      return;
    }
    setLoggingOutOthers(true);
    router.post(
      '/settings/password/logout-other-sessions',
      {},
      {
        preserveScroll: true,
        onFinish: () => setLoggingOutOthers(false),
      }
    );
  };

  const isPasswordFlowReady =
    securityStatus.can_change_password && securityStatus.smtp_configured;

  const permissionReason = !securityStatus.system_enabled
    ? 'Password change settings have not been activated by the Super Admin yet.'
    : !securityStatus.user_permitted
    ? 'Your account does not currently have Administrator permission to change password.'
    : !securityStatus.smtp_configured
    ? 'Email OTP SMTP credentials are not configured yet by the Super Admin.'
    : null;

  return (
    <AppLayout>
      <Head title="Password Change Settings — Guru Hospital" />

      {/* Page Header */}
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
          <div className="d-flex align-items-center gap-2 mb-1">
            <span
              className="p-2 rounded-circle d-inline-flex align-items-center justify-content-center"
              style={{ background: '#e6f4f5', color: '#0f5c63', width: '38px', height: '38px' }}
            >
              <i className="bi bi-key-fill fs-6"></i>
            </span>
            <div>
              <h1 className="h3 fw-bold mb-0 text-dark" style={{ letterSpacing: '-0.02em' }}>
                Password Change Settings
              </h1>
              <p className="text-muted mb-0" style={{ fontSize: '13px' }}>
                Update your account password using Email OTP verification and manage active browser sessions.
              </p>
            </div>
          </div>
        </div>

        {account.is_super_admin && (
          <Link
            href="/admin/email-security"
            className="btn btn-outline-primary d-inline-flex align-items-center gap-2"
            style={{ borderRadius: '10px', fontSize: '13px', fontWeight: 600 }}
          >
            <i className="bi bi-shield-lock"></i>
            <span>Configure Email &amp; Permissions</span>
          </Link>
        )}
      </div>

      {/* Top Status Strip */}
      <div className="row g-3 mb-4">
        <div className="col-12 col-sm-4">
          <div className="card border-0 shadow-sm p-3 h-100" style={{ borderRadius: '16px' }}>
            <div className="d-flex align-items-center justify-content-between">
              <div>
                <div className="text-muted text-uppercase fw-semibold" style={{ fontSize: '10.5px', letterSpacing: '0.05em' }}>
                  Admin Permission
                </div>
                <div className="fw-bold mt-1" style={{ fontSize: '14px' }}>
                  {securityStatus.can_change_password ? (
                    <span className="text-success">Activated</span>
                  ) : (
                    <span className="text-warning-emphasis">Awaiting Activation</span>
                  )}
                </div>
              </div>
              <span
                className="p-2 rounded-circle d-inline-flex align-items-center justify-content-center"
                style={{
                  width: '36px',
                  height: '36px',
                  background: securityStatus.can_change_password ? '#dcfce7' : '#fef3c7',
                  color: securityStatus.can_change_password ? '#15803d' : '#b45309',
                }}
              >
                <i className={`bi ${securityStatus.can_change_password ? 'bi-shield-check' : 'bi-shield-lock'}`}></i>
              </span>
            </div>
          </div>
        </div>

        <div className="col-6 col-sm-4">
          <div className="card border-0 shadow-sm p-3 h-100" style={{ borderRadius: '16px' }}>
            <div className="d-flex align-items-center justify-content-between">
              <div>
                <div className="text-muted text-uppercase fw-semibold" style={{ fontSize: '10.5px', letterSpacing: '0.05em' }}>
                  Email OTP Service
                </div>
                <div className="fw-bold mt-1" style={{ fontSize: '14px' }}>
                  {securityStatus.smtp_configured ? (
                    <span className="text-success">Ready ({securityStatus.otp_expiry_minutes}m)</span>
                  ) : (
                    <span className="text-danger">Not Configured</span>
                  )}
                </div>
              </div>
              <span
                className="p-2 rounded-circle d-inline-flex align-items-center justify-content-center"
                style={{
                  width: '36px',
                  height: '36px',
                  background: securityStatus.smtp_configured ? '#e0f2fe' : '#fee2e2',
                  color: securityStatus.smtp_configured ? '#0369a1' : '#b91c1c',
                }}
              >
                <i className="bi bi-envelope-check"></i>
              </span>
            </div>
          </div>
        </div>

        <div className="col-6 col-sm-4">
          <div className="card border-0 shadow-sm p-3 h-100" style={{ borderRadius: '16px' }}>
            <div className="d-flex align-items-center justify-content-between">
              <div>
                <div className="text-muted text-uppercase fw-semibold" style={{ fontSize: '10.5px', letterSpacing: '0.05em' }}>
                  Other Active Sessions
                </div>
                <div className="fw-bold mt-1 text-dark" style={{ fontSize: '14px' }}>
                  {securityStatus.other_sessions_count !== null &&
                  securityStatus.other_sessions_count !== undefined
                    ? `${securityStatus.other_sessions_count} device(s)`
                    : 'Session Guard Active'}
                </div>
              </div>
              <span
                className="p-2 rounded-circle d-inline-flex align-items-center justify-content-center"
                style={{
                  width: '36px',
                  height: '36px',
                  background: '#f1f5f9',
                  color: '#334155',
                }}
              >
                <i className="bi bi-laptop"></i>
              </span>
            </div>
          </div>
        </div>
      </div>

      <div className="row g-4 align-items-stretch">
        {/* Main Card: Email OTP Password Change */}
        <div className="col-12 col-lg-7">
          <div className="card border-0 shadow-sm h-100" style={{ borderRadius: '20px' }}>
            <div className="card-header bg-white py-3 px-4 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2">
              <div className="d-flex align-items-center gap-2">
                <i className="bi bi-envelope-check text-primary"></i>
                <span className="fw-bold text-dark">Change Password via Email OTP</span>
              </div>
              <span
                className={`badge rounded-pill px-2 py-1 ${
                  isPasswordFlowReady
                    ? 'bg-success-subtle text-success border border-success-subtle'
                    : 'bg-warning-subtle text-warning-emphasis border border-warning-subtle'
                }`}
                style={{ fontSize: '10.5px' }}
              >
                {isPasswordFlowReady ? 'Permission Active' : 'Admin Activation Required'}
              </span>
            </div>

            <div className="card-body p-4 d-flex flex-column">
              {permissionReason && (
                <div
                  className="p-3 mb-4 rounded-3 d-flex flex-wrap align-items-center justify-content-between gap-2"
                  style={{
                    backgroundColor: '#fffbeb',
                    border: '1px solid #fde68a',
                    color: '#92400e',
                  }}
                >
                  <div className="small d-flex align-items-center gap-2">
                    <i className="bi bi-shield-exclamation fs-6 flex-shrink-0"></i>
                    <span>{permissionReason}</span>
                  </div>
                  {account.is_super_admin && (
                    <Link
                      href="/admin/email-security"
                      className="btn btn-sm fw-semibold"
                      style={{
                        backgroundColor: '#0f172a',
                        color: '#ffffff',
                        borderRadius: '8px',
                        whiteSpace: 'nowrap',
                      }}
                    >
                      Open Admin Settings
                    </Link>
                  )}
                </div>
              )}

              {/* Step 1: Request Email OTP */}
              <div className="fg-security-step-box mb-4">
                <div className="d-flex flex-wrap align-items-center justify-content-between gap-3">
                  <div className="min-w-0">
                    <div className="d-flex align-items-center gap-2 mb-1">
                      <span className="fg-security-step-badge">1</span>
                      <span className="fw-bold text-dark" style={{ fontSize: '13px' }}>
                        Verify Registered Email
                      </span>
                    </div>
                    <div className="text-muted small">
                      OTP will be sent to <strong className="text-dark">{account.email}</strong> (valid for{' '}
                      {securityStatus.otp_expiry_minutes} min).
                    </div>
                    {securityStatus.active_otp_expires_at && (
                      <div className="text-success small fw-semibold mt-1">
                        <i className="bi bi-check-circle-fill me-1"></i>
                        Active OTP issued &bull; Expires {formatDateTime(securityStatus.active_otp_expires_at)}
                      </div>
                    )}
                  </div>

                  <button
                    type="button"
                    onClick={handleSendOtp}
                    disabled={sendingOtp || cooldown > 0 || !isPasswordFlowReady}
                    className={`btn fw-semibold px-3 ${
                      isPasswordFlowReady ? 'btn-primary' : 'btn-light border text-muted'
                    }`}
                    style={{ borderRadius: '10px', whiteSpace: 'nowrap', fontSize: '13px' }}
                  >
                    <i className="bi bi-send me-1"></i>
                    {sendingOtp
                      ? 'Sending OTP...'
                      : cooldown > 0
                      ? `Resend in ${cooldown}s`
                      : 'Send Email OTP'}
                  </button>
                </div>
              </div>

              {/* Step 2: Enter Current Password, Email OTP, and New Password */}
              <form onSubmit={handleSubmitPassword} className="flex-grow-1 d-flex flex-column">
                <div className="d-flex align-items-center gap-2 mb-3">
                  <span className="fg-security-step-badge">2</span>
                  <span className="fw-bold text-dark" style={{ fontSize: '13px' }}>
                    Enter OTP &amp; New Password
                  </span>
                </div>

                <div className="row g-3">
                  <div className="col-md-6">
                    <label className="form-label required fw-semibold">Current Password</label>
                    <div className="fg-pwd-input-wrap">
                      <input
                        type={showCurrentPwd ? 'text' : 'password'}
                        className={`form-control ${errors.current_password ? 'is-invalid' : ''}`}
                        value={data.current_password}
                        onChange={(e) => setData('current_password', e.target.value)}
                        disabled={!isPasswordFlowReady}
                        placeholder="Enter current password"
                        required
                        autoComplete="current-password"
                      />
                      <button
                        type="button"
                        className="fg-pwd-toggle-btn"
                        onClick={() => setShowCurrentPwd((v) => !v)}
                        aria-label={showCurrentPwd ? 'Hide current password' : 'Show current password'}
                      >
                        <i className={`bi ${showCurrentPwd ? 'bi-eye-slash' : 'bi-eye'}`}></i>
                      </button>
                    </div>
                    {errors.current_password && (
                      <div className="text-danger small mt-1">{errors.current_password}</div>
                    )}
                  </div>

                  <div className="col-md-6">
                    <label className="form-label required fw-semibold">6-Digit Email OTP</label>
                    <input
                      type="text"
                      inputMode="numeric"
                      maxLength={6}
                      pattern="\d{6}"
                      className={`form-control font-monospace fw-bold ${errors.otp ? 'is-invalid' : ''}`}
                      placeholder="••••••"
                      value={data.otp}
                      onChange={(e) => setData('otp', e.target.value.replace(/\D+/g, '').slice(0, 6))}
                      disabled={!isPasswordFlowReady}
                      required
                      style={{ letterSpacing: '0.24em' }}
                    />
                    {errors.otp && <div className="invalid-feedback">{errors.otp}</div>}
                  </div>

                  <div className="col-md-6">
                    <label className="form-label required fw-semibold">New Password</label>
                    <div className="fg-pwd-input-wrap">
                      <input
                        type={showNewPwd ? 'text' : 'password'}
                        className={`form-control ${errors.new_password ? 'is-invalid' : ''}`}
                        minLength={8}
                        value={data.new_password}
                        onChange={(e) => setData('new_password', e.target.value)}
                        disabled={!isPasswordFlowReady}
                        placeholder="Minimum 8 characters"
                        required
                        autoComplete="new-password"
                      />
                      <button
                        type="button"
                        className="fg-pwd-toggle-btn"
                        onClick={() => setShowNewPwd((v) => !v)}
                        aria-label={showNewPwd ? 'Hide new password' : 'Show new password'}
                      >
                        <i className={`bi ${showNewPwd ? 'bi-eye-slash' : 'bi-eye'}`}></i>
                      </button>
                    </div>
                    {errors.new_password && (
                      <div className="text-danger small mt-1">{errors.new_password}</div>
                    )}
                  </div>

                  <div className="col-md-6">
                    <label className="form-label required fw-semibold">Confirm New Password</label>
                    <input
                      type={showNewPwd ? 'text' : 'password'}
                      className={`form-control ${
                        (data.new_password_confirmation && data.new_password_confirmation !== data.new_password) ||
                        errors.new_password_confirmation
                          ? 'is-invalid'
                          : ''
                      }`}
                      minLength={8}
                      value={data.new_password_confirmation}
                      onChange={(e) => setData('new_password_confirmation', e.target.value)}
                      disabled={!isPasswordFlowReady}
                      placeholder="Re-enter new password"
                      required
                      autoComplete="new-password"
                    />
                    {data.new_password_confirmation && data.new_password_confirmation !== data.new_password && (
                      <div className="text-danger small mt-1">Passwords do not match.</div>
                    )}
                    {errors.new_password_confirmation && (
                      <div className="text-danger small mt-1">{errors.new_password_confirmation}</div>
                    )}
                  </div>
                </div>

                <div className="form-text small text-muted mt-2">
                  Password must be at least 8 characters and different from your current password.
                </div>

                <div className="mt-3 pt-3 border-top d-flex flex-wrap align-items-center justify-content-between gap-3">
                  <div className="form-check m-0">
                    <input
                      id="logout_other_sessions"
                      type="checkbox"
                      className="form-check-input"
                      checked={data.logout_other_sessions}
                      onChange={(e) => setData('logout_other_sessions', e.target.checked)}
                      disabled={!isPasswordFlowReady}
                    />
                    <label htmlFor="logout_other_sessions" className="form-check-label small fw-medium text-dark">
                      Log out all other active sessions after changing password
                    </label>
                  </div>

                  <button
                    type="submit"
                    className={`btn px-4 fw-semibold ${
                      isPasswordFlowReady ? 'btn-primary' : 'btn-light border text-muted'
                    }`}
                    style={{ borderRadius: '10px', whiteSpace: 'nowrap' }}
                    disabled={processing || !isPasswordFlowReady}
                  >
                    <i className="bi bi-shield-check me-1"></i>
                    {processing ? 'Updating...' : 'Verify OTP & Change Password'}
                  </button>
                </div>
              </form>
            </div>
          </div>
        </div>

        {/* Right Card: Session Management & Logout All Other Sessions */}
        <div className="col-12 col-lg-5">
          <div className="card border-0 shadow-sm h-100" style={{ borderRadius: '20px' }}>
            <div className="card-header bg-white py-3 px-4 border-bottom d-flex align-items-center gap-2 fw-bold text-dark">
              <i className="bi bi-laptop text-danger"></i>
              <span>Active Sessions &amp; Device Security</span>
            </div>

            <div className="card-body p-4 d-flex flex-column justify-content-between">
              <div className="small">
                <div className="fg-security-session-row">
                  <span className="text-muted d-flex align-items-center gap-2">
                    <i className="bi bi-person text-secondary"></i> Signed-In User
                  </span>
                  <span className="fw-semibold text-dark">{account.name}</span>
                </div>

                <div className="fg-security-session-row">
                  <span className="text-muted d-flex align-items-center gap-2">
                    <i className="bi bi-envelope text-secondary"></i> Registered Email
                  </span>
                  <div className="d-flex align-items-center gap-2">
                    <span className="fw-semibold text-dark">{account.email}</span>
                    {account.is_admin && (
                      <button
                        type="button"
                        onClick={handleToggleAdminEmailEdit}
                        className="btn btn-sm btn-outline-secondary py-0 px-2"
                        style={{ fontSize: '11px', borderRadius: '6px' }}
                      >
                        {editingAdminEmail ? 'Cancel' : 'Change'}
                      </button>
                    )}
                  </div>
                </div>
                {account.is_admin && editingAdminEmail && (
                  <form
                    onSubmit={handleAdminEmailSubmit}
                    className="p-3 my-2 rounded-3 border bg-light-subtle"
                  >
                    <div className="small fw-semibold text-dark mb-2 d-flex align-items-center gap-1">
                      <i className="bi bi-envelope-check text-primary"></i>
                      Update Administrator Email
                    </div>
                    <div className="mb-2">
                      <label className="form-label small fw-semibold mb-1">
                        New Email Address
                      </label>
                      <input
                        type="email"
                        className={`form-control form-control-sm ${
                          emailForm.errors.email ? 'is-invalid' : ''
                        }`}
                        value={emailForm.data.email}
                        onChange={(e) => emailForm.setData('email', e.target.value)}
                        placeholder="admin@guruhospital.com"
                        required
                      />
                      {emailForm.errors.email && (
                        <div className="invalid-feedback">{emailForm.errors.email}</div>
                      )}
                    </div>
                    <div className="mb-2">
                      <label className="form-label small fw-semibold mb-1">
                        Confirm Current Password
                      </label>
                      <div className="fg-pwd-input-wrap">
                        <input
                          type={showEmailCurrentPwd ? 'text' : 'password'}
                          className={`form-control form-control-sm ${
                            emailForm.errors.email_current_password ||
                            emailForm.errors.current_password
                              ? 'is-invalid'
                              : ''
                          }`}
                          value={emailForm.data.current_password}
                          onChange={(e) =>
                            emailForm.setData('current_password', e.target.value)
                          }
                          placeholder="Enter current admin password"
                          required
                        />
                        <button
                          type="button"
                          className="fg-pwd-toggle-btn"
                          onClick={() => setShowEmailCurrentPwd((prev) => !prev)}
                          aria-label={
                            showEmailCurrentPwd
                              ? 'Hide current password'
                              : 'Show current password'
                          }
                        >
                          <i
                            className={`bi ${
                              showEmailCurrentPwd ? 'bi-eye-slash' : 'bi-eye'
                            }`}
                          ></i>
                        </button>
                      </div>
                      {(emailForm.errors.email_current_password ||
                        emailForm.errors.current_password) && (
                        <div className="text-danger small mt-1">
                          {emailForm.errors.email_current_password ||
                            emailForm.errors.current_password}
                        </div>
                      )}
                    </div>
                    <div className="d-flex justify-content-end gap-2 mt-3">
                      <button
                        type="button"
                        onClick={handleToggleAdminEmailEdit}
                        className="btn btn-sm btn-outline-secondary"
                        disabled={emailForm.processing}
                      >
                        Cancel
                      </button>
                      <button
                        type="submit"
                        className="btn btn-sm btn-dark"
                        disabled={emailForm.processing}
                      >
                        {emailForm.processing ? 'Saving...' : 'Save Email'}
                      </button>
                    </div>
                  </form>
                )}

                <div className="fg-security-session-row">
                  <span className="text-muted d-flex align-items-center gap-2">
                    <i className="bi bi-globe2 text-secondary"></i> Current Session IP
                  </span>
                  <span className="font-monospace text-dark">{securityStatus.current_ip || '—'}</span>
                </div>

                <div className="fg-security-session-row">
                  <span className="text-muted d-flex align-items-center gap-2">
                    <i className="bi bi-clock-history text-secondary"></i> Last Password Update
                  </span>
                  <span className="text-dark">
                    {account.password_changed_at ? formatDateTime(account.password_changed_at) : 'Not recorded'}
                  </span>
                </div>

                {securityStatus.other_sessions_count !== null &&
                  securityStatus.other_sessions_count !== undefined && (
                    <div className="fg-security-session-row">
                      <span className="text-muted d-flex align-items-center gap-2">
                        <i className="bi bi-pc-display-horizontal text-secondary"></i> Other Active Sessions
                      </span>
                      <span
                        className={`badge rounded-pill ${
                          securityStatus.other_sessions_count > 0
                            ? 'bg-danger-subtle text-danger border border-danger-subtle'
                            : 'bg-light text-dark border'
                        }`}
                      >
                        {securityStatus.other_sessions_count}
                      </span>
                    </div>
                  )}
              </div>

              <div className="mt-4">
                <div
                  className="p-3 rounded-3 mb-3"
                  style={{
                    backgroundColor: '#fef2f2',
                    border: '1px solid #fecaca',
                  }}
                >
                  <div className="fw-bold text-danger small mb-1 d-flex align-items-center gap-1">
                    <i className="bi bi-exclamation-octagon-fill"></i>
                    <span>Log Out All Other Sessions</span>
                  </div>
                  <p className="small mb-0" style={{ color: '#7f1d1d', lineHeight: 1.45 }}>
                    Immediately sign out your account from all other browsers, tablets, or computers while keeping this current session active.
                  </p>
                </div>

                <button
                  type="button"
                  onClick={handleLogoutOtherSessions}
                  disabled={loggingOutOthers}
                  className="btn btn-outline-danger w-100 fw-semibold d-inline-flex align-items-center justify-content-center gap-2 py-2"
                  style={{ borderRadius: '10px' }}
                >
                  <i className="bi bi-box-arrow-right"></i>
                  <span>
                    {loggingOutOthers ? 'Logging Out Other Sessions...' : 'Log Out All Other Sessions'}
                  </span>
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </AppLayout>
  );
}
