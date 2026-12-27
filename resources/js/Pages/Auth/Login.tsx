import { useEffect, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import OrbitalBackground from '../../Components/OrbitalBackground';

interface LoginProps {
  smtpReady?: boolean;
  otpExpiryMinutes?: number;
  openForgotPassword?: boolean;
}

export default function Login({
  smtpReady = false,
  otpExpiryMinutes = 10,
  openForgotPassword = false,
}: LoginProps) {
  const { flash } = usePage<{
    flash: {
      status?: string;
      error?: string;
      forgot_email?: string;
      forgot_otp_sent?: boolean;
      forgot_cooldown?: number;
    };
  }>().props;

  const { data, setData, post, processing, errors } = useForm({
    email: '',
    password: '',
    remember: false,
  });

  const [showPassword, setShowPassword] = useState(false);

  // Forgot Password via Email OTP Modal state
  const [forgotModalOpen, setForgotModalOpen] = useState<boolean>(Boolean(openForgotPassword));
  const [forgotStep, setForgotStep] = useState<'request' | 'reset'>(
    flash?.forgot_otp_sent ? 'reset' : 'request'
  );
  const [forgotCooldown, setForgotCooldown] = useState<number>(flash?.forgot_cooldown || 0);
  const [sendingForgotOtp, setSendingForgotOtp] = useState(false);
  const [showNewPwd, setShowNewPwd] = useState(false);
  const [showConfirmPwd, setShowConfirmPwd] = useState(false);
  const [forgotOtpErrors, setForgotOtpErrors] = useState<Record<string, string>>({});

  const forgotForm = useForm({
    email: flash?.forgot_email || '',
    otp: '',
    new_password: '',
    new_password_confirmation: '',
  });

  useEffect(() => {
    if (flash?.forgot_otp_sent) {
      setForgotModalOpen(true);
      setForgotStep('reset');
      if (flash.forgot_email) {
        forgotForm.setData('email', flash.forgot_email);
      }
    }
    if (typeof flash?.forgot_cooldown === 'number' && flash.forgot_cooldown > 0) {
      setForgotCooldown(flash.forgot_cooldown);
    }
  }, [flash?.forgot_otp_sent, flash?.forgot_email, flash?.forgot_cooldown]);

  useEffect(() => {
    if (forgotCooldown <= 0) return;
    const timer = window.setInterval(() => {
      setForgotCooldown((prev) => (prev > 0 ? prev - 1 : 0));
    }, 1000);
    return () => window.clearInterval(timer);
  }, [forgotCooldown]);

  useEffect(() => {
    if (!forgotModalOpen) return;
    const onKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape') {
        setForgotModalOpen(false);
      }
    };
    document.addEventListener('keydown', onKeyDown);
    return () => document.removeEventListener('keydown', onKeyDown);
  }, [forgotModalOpen]);

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    post('/login');
  };

  const handleOpenForgotModal = () => {
    setForgotOtpErrors({});
    forgotForm.clearErrors();
    forgotForm.setData({
      email: data.email || 'admin@guruhospital.local',
      otp: '',
      new_password: '',
      new_password_confirmation: '',
    });
    setForgotStep('request');
    setForgotModalOpen(true);
  };

  const handleCloseForgotModal = () => {
    setForgotModalOpen(false);
    setForgotOtpErrors({});
  };

  const handleSendForgotOtp = (e?: React.FormEvent) => {
    if (e) e.preventDefault();
    if (sendingForgotOtp || forgotCooldown > 0) return;

    setSendingForgotOtp(true);
    setForgotOtpErrors({});

    router.post(
      '/forgot-password/send-otp',
      { email: forgotForm.data.email },
      {
        preserveState: true,
        preserveScroll: true,
        onError: (errs) => {
          setForgotOtpErrors(errs);
        },
        onSuccess: () => {
          setForgotStep('reset');
        },
        onFinish: () => setSendingForgotOtp(false),
      }
    );
  };

  const handleResetPassword = (e: React.FormEvent) => {
    e.preventDefault();
    setForgotOtpErrors({});

    forgotForm.post('/forgot-password/reset', {
      preserveScroll: true,
      onError: (errs) => {
        setForgotOtpErrors(errs);
      },
      onSuccess: () => {
        setData({
          ...data,
          email: forgotForm.data.email,
          password: '',
        });
        forgotForm.reset('otp', 'new_password', 'new_password_confirmation');
        setForgotStep('request');
        setForgotModalOpen(false);
      },
    });
  };

  const combinedForgotEmailError = forgotOtpErrors.forgot_email || forgotOtpErrors.email;

  return (
    <div className="fg-auth-page" style={{ minHeight: '100vh', background: 'var(--fg-page, #f4f5f7)', display: 'flex', flexDirection: 'column' }}>
      <Head title="Sign In" />

      {/* Top Header Navigation Bar */}
      <header
        className="bg-white border-bottom shadow-sm"
        style={{ width: '100%', position: 'relative', zIndex: 10 }}
      >
        <div
          className="d-flex align-items-center justify-content-between px-3 px-sm-4 py-2"
          style={{ maxWidth: '1300px', margin: '0 auto' }}
        >
          <div className="d-flex align-items-center">
            <img
              src="/images/guru-hospital-logo.png"
              alt="Guru Hospital"
              style={{ height: '48px', width: 'auto', objectFit: 'contain' }}
            />
          </div>
          <span className="text-muted small fw-medium d-none d-md-inline">
            Guru Hospital · Dharmapuri
          </span>
        </div>
      </header>

      {/* Main Centered Hero with Orbital Canvas */}
      <main
        className="flex-grow-1 d-flex align-items-center justify-content-center position-relative py-5 px-3"
        style={{ overflow: 'hidden' }}
      >
        <div className="fg-orbital-wrapper position-relative d-flex align-items-center justify-content-center w-100">
          <OrbitalBackground />

          <div className="fg-auth-card">
            {/* Top Official Hospital Seal Overlapping Card Top Border */}
            <div
              className="fg-auth-badge-top"
              title="Guru Hospital"
              style={{
                border: '2px solid #831661',
                padding: '2px',
                background: '#ffffff',
                boxShadow: '0 4px 16px rgba(131, 22, 97, 0.18)',
              }}
            >
              <img
                src="/images/guru-logo-emblem.png"
                alt="Guru Hospital"
                style={{ width: '100%', height: '100%', objectFit: 'contain' }}
              />
            </div>

            <h1 className="fg-auth-title">Welcome back</h1>
            <p className="fg-auth-subtitle">
              Sign in to continue to Guru Hospital.
            </p>

            {flash?.status && !forgotModalOpen && (
              <div className="alert alert-success py-2 small mb-3 border-0" style={{ borderRadius: '10px' }}>
                <i className="bi bi-check-circle-fill me-1"></i> {flash.status}
              </div>
            )}

            {errors.email && (
              <div className="alert alert-danger py-2 small mb-3 border-0" style={{ borderRadius: '10px' }}>
                <i className="bi bi-exclamation-circle-fill me-1"></i> {errors.email}
              </div>
            )}

            <form onSubmit={submit} id="loginForm">
              <div className="mb-3">
                <div className="fg-auth-input-group">
                  <i className="bi bi-envelope fg-auth-input-icon"></i>
                  <input
                    type="email"
                    name="email"
                    id="emailInput"
                    className="form-control"
                    value={data.email}
                    onChange={(e) => setData('email', e.target.value)}
                    required
                    autoFocus
                    placeholder="Email Address"
                  />
                </div>
              </div>

              <div className="mb-2">
                <div className="fg-auth-input-group position-relative">
                  <i className="bi bi-lock fg-auth-input-icon"></i>
                  <input
                    type={showPassword ? 'text' : 'password'}
                    name="password"
                    id="passwordInput"
                    className="form-control"
                    value={data.password}
                    onChange={(e) => setData('password', e.target.value)}
                    required
                    placeholder="Password"
                  />
                  <button
                    type="button"
                    className="fg-auth-input-toggle"
                    onClick={() => setShowPassword(!showPassword)}
                    aria-label={showPassword ? 'Hide password' : 'Show password'}
                  >
                    <i className={`bi ${showPassword ? 'bi-eye-slash' : 'bi-eye'}`}></i>
                  </button>
                </div>
              </div>

              <div className="d-flex justify-content-end mb-3">
                <button
                  type="button"
                  onClick={handleOpenForgotModal}
                  className="btn btn-link p-0 text-decoration-none fw-semibold small"
                  style={{ fontSize: '12.5px', color: '#0f5c63', minHeight: '32px' }}
                  id="forgotPasswordBtn"
                >
                  Forgot Password?
                </button>
              </div>

              <button
                type="submit"
                className="btn-auth-black"
                disabled={processing}
              >
                {processing ? 'Signing in...' : 'Sign In'}
              </button>
            </form>
          </div>
        </div>
      </main>

      {/* Forgot Password via Email OTP Modal */}
      {forgotModalOpen && (
        <div
          className="modal fade show d-block"
          tabIndex={-1}
          role="dialog"
          aria-modal="true"
          aria-label="Forgot Password Recovery"
          style={{
            backgroundColor: 'rgba(15, 23, 42, 0.65)',
            backdropFilter: 'blur(4px)',
            zIndex: 1060,
          }}
          onMouseDown={(e) => {
            if (e.target === e.currentTarget) handleCloseForgotModal();
          }}
        >
          <div className="modal-dialog modal-dialog-centered">
            <div className="modal-content border-0 shadow-lg" style={{ borderRadius: '20px', overflow: 'hidden' }}>
              <div className="modal-header border-bottom px-4 pt-3 pb-3">
                <div className="d-flex align-items-center gap-2">
                  <span
                    className="p-2 rounded-circle d-inline-flex align-items-center justify-content-center"
                    style={{ background: '#e6f4f5', color: '#0f5c63', width: '36px', height: '36px' }}
                  >
                    <i className="bi bi-envelope-check-fill"></i>
                  </span>
                  <div>
                    <h5 className="modal-title fw-bold mb-0" style={{ letterSpacing: '-0.01em' }}>
                      Reset Forgotten Password
                    </h5>
                    <div className="text-muted small" style={{ fontSize: '12px' }}>
                      Verify your registered hospital email using a 6-digit OTP
                    </div>
                  </div>
                </div>
                <button
                  type="button"
                  className="btn-close"
                  aria-label="Close"
                  onClick={handleCloseForgotModal}
                ></button>
              </div>

              <div className="modal-body p-4">
                {!smtpReady && (
                  <div className="alert alert-warning border-0 small d-flex align-items-start gap-2 mb-3">
                    <i className="bi bi-exclamation-triangle-fill mt-1 flex-shrink-0"></i>
                    <span>
                      Hospital SMTP email credentials are not configured yet. Please ask your{' '}
                      <strong>Super Admin</strong> to configure SMTP in{' '}
                      <em>Email &amp; Password Settings</em> before requesting a recovery OTP.
                    </span>
                  </div>
                )}

                {flash?.status && (
                  <div className="alert alert-success border-0 small py-2 mb-3">
                    <i className="bi bi-check-circle-fill me-1"></i> {flash.status}
                  </div>
                )}

                {combinedForgotEmailError && (
                  <div className="alert alert-danger border-0 small py-2 mb-3">
                    <i className="bi bi-exclamation-circle-fill me-1"></i> {combinedForgotEmailError}
                  </div>
                )}

                {forgotStep === 'request' ? (
                  <form onSubmit={handleSendForgotOtp} id="forgotSendOtpForm">
                    <div className="mb-3">
                      <label htmlFor="forgot_email" className="form-label required fw-semibold">
                        Registered Hospital Email
                      </label>
                      <input
                        id="forgot_email"
                        type="email"
                        className={`form-control ${combinedForgotEmailError ? 'is-invalid' : ''}`}
                        placeholder="e.g. admin@guruhospital.local"
                        value={forgotForm.data.email}
                        onChange={(e) => forgotForm.setData('email', e.target.value)}
                        required
                        autoFocus
                      />
                      <div className="form-text text-muted">
                        A single-use 6-digit verification code (valid {otpExpiryMinutes} minutes) will be sent to this email.
                      </div>
                    </div>

                    <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2">
                      <button
                        type="button"
                        className="btn btn-link p-0 small text-decoration-none"
                        onClick={() => {
                          setForgotOtpErrors({});
                          setForgotStep('reset');
                        }}
                      >
                        Already have an OTP? Enter code &rarr;
                      </button>

                      <div className="d-flex gap-2 ms-auto">
                        <button
                          type="button"
                          className="btn btn-outline-secondary btn-sm"
                          onClick={handleCloseForgotModal}
                        >
                          Cancel
                        </button>
                        <button
                          type="submit"
                          className="btn btn-primary btn-sm fw-semibold px-3"
                          disabled={sendingForgotOtp || forgotCooldown > 0 || !forgotForm.data.email.trim()}
                        >
                          {sendingForgotOtp
                            ? 'Sending OTP...'
                            : forgotCooldown > 0
                            ? `Resend in ${forgotCooldown}s`
                            : 'Send 6-Digit Email OTP'}
                        </button>
                      </div>
                    </div>
                  </form>
                ) : (
                  <form onSubmit={handleResetPassword} id="forgotResetForm">
                    <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2 rounded-3 bg-light border mb-3">
                      <div className="small text-dark min-w-0 text-truncate">
                        OTP for: <strong>{forgotForm.data.email}</strong>
                      </div>
                      <button
                        type="button"
                        className="btn btn-sm btn-outline-primary py-1 px-2"
                        style={{ fontSize: '11.5px' }}
                        onClick={() => handleSendForgotOtp()}
                        disabled={sendingForgotOtp || forgotCooldown > 0}
                      >
                        {sendingForgotOtp
                          ? 'Sending...'
                          : forgotCooldown > 0
                          ? `Resend (${forgotCooldown}s)`
                          : 'Resend OTP'}
                      </button>
                    </div>

                    <div className="mb-3">
                      <label htmlFor="forgot_email_confirm" className="form-label required fw-semibold">
                        Registered Hospital Email
                      </label>
                      <input
                        id="forgot_email_confirm"
                        type="email"
                        className={`form-control ${combinedForgotEmailError ? 'is-invalid' : ''}`}
                        value={forgotForm.data.email}
                        onChange={(e) => forgotForm.setData('email', e.target.value)}
                        required
                      />
                    </div>

                    <div className="mb-3">
                      <label htmlFor="forgot_otp" className="form-label required fw-semibold">
                        6-Digit Verification OTP
                      </label>
                      <input
                        id="forgot_otp"
                        type="text"
                        inputMode="numeric"
                        maxLength={6}
                        className={`form-control font-monospace fw-bold ${
                          forgotOtpErrors.forgot_otp || forgotOtpErrors.otp ? 'is-invalid' : ''
                        }`}
                        style={{ letterSpacing: '0.25em', fontSize: '16px' }}
                        placeholder="000000"
                        value={forgotForm.data.otp}
                        onChange={(e) =>
                          forgotForm.setData('otp', e.target.value.replace(/\D+/g, '').slice(0, 6))
                        }
                        required
                        autoFocus
                      />
                      {(forgotOtpErrors.forgot_otp || forgotOtpErrors.otp) && (
                        <div className="text-danger small mt-1">
                          {forgotOtpErrors.forgot_otp || forgotOtpErrors.otp}
                        </div>
                      )}
                    </div>

                    <div className="mb-3">
                      <label htmlFor="forgot_new_password" className="form-label required fw-semibold">
                        New Password
                      </label>
                      <div className="fg-pwd-input-wrap">
                        <input
                          id="forgot_new_password"
                          type={showNewPwd ? 'text' : 'password'}
                          minLength={8}
                          className={`form-control ${forgotOtpErrors.new_password ? 'is-invalid' : ''}`}
                          placeholder="Minimum 8 characters"
                          value={forgotForm.data.new_password}
                          onChange={(e) => forgotForm.setData('new_password', e.target.value)}
                          autoComplete="new-password"
                          required
                        />
                        <button
                          type="button"
                          className="fg-pwd-toggle-btn"
                          onClick={() => setShowNewPwd((v) => !v)}
                          aria-label={showNewPwd ? 'Hide password' : 'Show password'}
                        >
                          <i className={`bi ${showNewPwd ? 'bi-eye-slash' : 'bi-eye'}`}></i>
                        </button>
                      </div>
                      {forgotOtpErrors.new_password && (
                        <div className="text-danger small mt-1">{forgotOtpErrors.new_password}</div>
                      )}
                    </div>

                    <div className="mb-3">
                      <label htmlFor="forgot_confirm_password" className="form-label required fw-semibold">
                        Confirm New Password
                      </label>
                      <div className="fg-pwd-input-wrap">
                        <input
                          id="forgot_confirm_password"
                          type={showConfirmPwd ? 'text' : 'password'}
                          minLength={8}
                          className={`form-control ${
                            (forgotForm.data.new_password_confirmation &&
                              forgotForm.data.new_password_confirmation !== forgotForm.data.new_password) ||
                            forgotForm.errors.new_password_confirmation
                              ? 'is-invalid'
                              : ''
                          }`}
                          placeholder="Re-enter new password"
                          value={forgotForm.data.new_password_confirmation}
                          onChange={(e) =>
                            forgotForm.setData('new_password_confirmation', e.target.value)
                          }
                          autoComplete="new-password"
                          required
                        />
                        <button
                          type="button"
                          className="fg-pwd-toggle-btn"
                          onClick={() => setShowConfirmPwd((v) => !v)}
                          aria-label={showConfirmPwd ? 'Hide confirm password' : 'Show confirm password'}
                        >
                          <i className={`bi ${showConfirmPwd ? 'bi-eye-slash' : 'bi-eye'}`}></i>
                        </button>
                      </div>
                      {forgotForm.data.new_password_confirmation &&
                        forgotForm.data.new_password_confirmation !== forgotForm.data.new_password && (
                          <div className="text-danger small mt-1">Passwords do not match.</div>
                        )}
                      {forgotForm.errors.new_password_confirmation && (
                        <div className="text-danger small mt-1">{forgotForm.errors.new_password_confirmation}</div>
                      )}
                    </div>

                    <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2">
                      <button
                        type="button"
                        className="btn btn-sm btn-link p-0 text-decoration-none"
                        onClick={() => {
                          setForgotOtpErrors({});
                          setForgotStep('request');
                        }}
                      >
                        &larr; Change email
                      </button>

                      <div className="d-flex gap-2 ms-auto">
                        <button
                          type="button"
                          className="btn btn-outline-secondary btn-sm"
                          onClick={handleCloseForgotModal}
                        >
                          Cancel
                        </button>
                        <button
                          type="submit"
                          className="btn btn-primary btn-sm fw-semibold px-3"
                          disabled={forgotForm.processing}
                        >
                          {forgotForm.processing ? 'Resetting...' : 'Reset Password'}
                        </button>
                      </div>
                    </div>
                  </form>
                )}
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
