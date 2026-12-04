import React, { useEffect, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import { formatDateTime } from '../../utils/dateFormatter';

interface Props {
  account: {
    name: string;
    email: string;
    role: string;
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

  const permissionReason = !securityStatus.system_enabled
    ? 'Password change settings have not been activated by the Hospital Administrator yet.'
    : !securityStatus.user_permitted
    ? 'Your account does not currently have Administrator permission to change password.'
    : !securityStatus.smtp_configured
    ? 'Email OTP SMTP credentials are not configured yet by the Administrator.'
    : null;

  return (
    <AppLayout>
      <Head title="Password Change Settings — Guru Hospital" />

      {/* Header */}
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
          <div className="d-flex align-items-center gap-2 mb-1">
            <span className="p-2 rounded-circle bg-primary-subtle text-primary">
              <i className="bi bi-key-fill fs-5"></i>
            </span>
            <h1 className="h3 fw-bold mb-0 text-dark" style={{ letterSpacing: '-0.02em' }}>
              Password Change Settings
            </h1>
          </div>
          <p className="text-muted mb-0" style={{ fontSize: '13.5px' }}>
            Update your account password using Email OTP verification and manage active browser sessions.
          </p>
        </div>

        {account.is_admin && (
          <Link href="/admin/email-security" className="btn btn-outline-primary">
            <i className="bi bi-shield-lock me-1"></i> Configure Email &amp; Permissions
          </Link>
        )}
      </div>

      <div className="row g-4">
        {/* Main Card: Email OTP Password Change */}
        <div className="col-12 col-lg-7">
          <div className="card border-0 shadow-sm h-100" style={{ borderRadius: '20px' }}>
            <div className="card-header bg-white py-3 px-4 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2">
              <span className="fw-bold text-dark">
                <i className="bi bi-envelope-check text-primary me-2"></i>
                Change Password via Email OTP
              </span>
              <span
                className={`badge ${
                  securityStatus.can_change_password && securityStatus.smtp_configured
                    ? 'bg-success-subtle text-success border border-success-subtle'
                    : 'bg-warning-subtle text-warning-emphasis border border-warning-subtle'
                }`}
              >
                {securityStatus.can_change_password && securityStatus.smtp_configured
                  ? 'Permission Active'
                  : 'Admin Activation Required'}
              </span>
            </div>

            <div className="card-body p-4">
              {permissionReason && (
                <div className="alert alert-warning border-0 d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
                  <div className="small">
                    <i className="bi bi-shield-exclamation me-2"></i>
                    {permissionReason}
                  </div>
                  {account.is_admin && (
                    <Link href="/admin/email-security" className="btn btn-sm btn-dark">
                      Open Admin Settings
                    </Link>
                  )}
                </div>
              )}

              {/* Step 1: Request Email OTP */}
              <div className="p-3 rounded-3 border bg-light mb-4">
                <div className="d-flex flex-wrap align-items-center justify-content-between gap-3">
                  <div>
                    <div className="fw-bold text-dark small text-uppercase" style={{ letterSpacing: '0.04em' }}>
                      Step 1 &bull; Verify Registered Email
                    </div>
                    <div className="text-muted small mt-1">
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
                    disabled={
                      sendingOtp ||
                      cooldown > 0 ||
                      !securityStatus.can_change_password ||
                      !securityStatus.smtp_configured
                    }
                    className="btn btn-primary fw-semibold"
                    style={{ borderRadius: '10px', whiteSpace: 'nowrap' }}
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
              <form onSubmit={handleSubmitPassword}>
                <div className="fw-bold text-dark small text-uppercase mb-3" style={{ letterSpacing: '0.04em' }}>
                  Step 2 &bull; Enter OTP &amp; New Password
                </div>

                <div className="row g-3">
                  <div className="col-md-6">
                    <label className="form-label required fw-semibold">Current Password</label>
                    <div className="input-group">
                      <input
                        type={showCurrentPwd ? 'text' : 'password'}
                        className={`form-control ${errors.current_password ? 'is-invalid' : ''}`}
                        value={data.current_password}
                        onChange={(e) => setData('current_password', e.target.value)}
                        disabled={!securityStatus.can_change_password}
                        required
                        autoComplete="current-password"
                      />
                      <button
                        type="button"
                        className="btn btn-outline-secondary"
                        onClick={() => setShowCurrentPwd((v) => !v)}
                        tabIndex={-1}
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
                      placeholder="123456"
                      value={data.otp}
                      onChange={(e) => setData('otp', e.target.value.replace(/\D+/g, '').slice(0, 6))}
                      disabled={!securityStatus.can_change_password}
                      required
                      style={{ letterSpacing: '0.2em' }}
                    />
                    {errors.otp && <div className="invalid-feedback">{errors.otp}</div>}
                  </div>

                  <div className="col-md-6">
                    <label className="form-label required fw-semibold">New Password</label>
                    <div className="input-group">
                      <input
                        type={showNewPwd ? 'text' : 'password'}
                        className={`form-control ${errors.new_password ? 'is-invalid' : ''}`}
                        minLength={8}
                        value={data.new_password}
                        onChange={(e) => setData('new_password', e.target.value)}
                        disabled={!securityStatus.can_change_password}
                        required
                        autoComplete="new-password"
                      />
                      <button
                        type="button"
                        className="btn btn-outline-secondary"
                        onClick={() => setShowNewPwd((v) => !v)}
                        tabIndex={-1}
                      >
                        <i className={`bi ${showNewPwd ? 'bi-eye-slash' : 'bi-eye'}`}></i>
                      </button>
                    </div>
                    {errors.new_password && (
                      <div className="text-danger small mt-1">{errors.new_password}</div>
                    )}
                    <div className="form-text small">Minimum 8 characters, different from current password.</div>
                  </div>

                  <div className="col-md-6">
                    <label className="form-label required fw-semibold">Confirm New Password</label>
                    <input
                      type={showNewPwd ? 'text' : 'password'}
                      className="form-control"
                      minLength={8}
                      value={data.new_password_confirmation}
                      onChange={(e) => setData('new_password_confirmation', e.target.value)}
                      disabled={!securityStatus.can_change_password}
                      required
                      autoComplete="new-password"
                    />
                  </div>
                </div>

                <div className="form-check mt-3">
                  <input
                    id="logout_other_sessions"
                    type="checkbox"
                    className="form-check-input"
                    checked={data.logout_other_sessions}
                    onChange={(e) => setData('logout_other_sessions', e.target.checked)}
                    disabled={!securityStatus.can_change_password}
                  />
                  <label htmlFor="logout_other_sessions" className="form-check-label small fw-semibold text-dark">
                    Automatically log out all other active sessions after updating password
                  </label>
                </div>

                <div className="mt-4 d-flex justify-content-end">
                  <button
                    type="submit"
                    className="btn btn-primary px-4 fw-semibold"
                    disabled={
                      processing || !securityStatus.can_change_password || !securityStatus.smtp_configured
                    }
                  >
                    <i className="bi bi-shield-check me-1"></i>
                    {processing ? 'Updating Password...' : 'Verify OTP & Change Password'}
                  </button>
                </div>
              </form>
            </div>
          </div>
        </div>

        {/* Right Card: Session Management & Logout All Other Sessions */}
        <div className="col-12 col-lg-5">
          <div className="card border-0 shadow-sm mb-4" style={{ borderRadius: '20px' }}>
            <div className="card-header bg-white py-3 px-4 border-bottom fw-bold text-dark">
              <i className="bi bi-laptop text-danger me-2"></i>
              Active Sessions &amp; Device Security
            </div>
            <div className="card-body p-4">
              <div className="d-flex flex-column gap-2 mb-4 small">
                <div className="d-flex justify-content-between border-bottom pb-2">
                  <span className="text-muted">Signed-In User</span>
                  <span className="fw-semibold text-dark">{account.name}</span>
                </div>
                <div className="d-flex justify-content-between border-bottom pb-2">
                  <span className="text-muted">Registered Email</span>
                  <span className="fw-semibold text-dark">{account.email}</span>
                </div>
                <div className="d-flex justify-content-between border-bottom pb-2">
                  <span className="text-muted">Current Session IP</span>
                  <span className="font-monospace text-dark">{securityStatus.current_ip || '—'}</span>
                </div>
                <div className="d-flex justify-content-between border-bottom pb-2">
                  <span className="text-muted">Last Password Update</span>
                  <span className="text-dark">
                    {account.password_changed_at ? formatDateTime(account.password_changed_at) : 'Not recorded'}
                  </span>
                </div>
                {securityStatus.other_sessions_count !== null &&
                  securityStatus.other_sessions_count !== undefined && (
                    <div className="d-flex justify-content-between">
                      <span className="text-muted">Other Active Sessions</span>
                      <span className="badge bg-light text-dark border">
                        {securityStatus.other_sessions_count}
                      </span>
                    </div>
                  )}
              </div>

              <div className="p-3 rounded-3 border border-danger-subtle bg-danger-subtle mb-3">
                <div className="fw-bold text-danger-emphasis small mb-1">
                  <i className="bi bi-exclamation-octagon me-1"></i>
                  Log Out All Other Sessions
                </div>
                <p className="small text-muted mb-0">
                  Immediately sign out your account from all other browsers, tablets, or computers while keeping this current session active.
                </p>
              </div>

              <button
                type="button"
                onClick={handleLogoutOtherSessions}
                disabled={loggingOutOthers}
                className="btn btn-outline-danger w-100 fw-semibold d-inline-flex align-items-center justify-content-center gap-2"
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
    </AppLayout>
  );
}
