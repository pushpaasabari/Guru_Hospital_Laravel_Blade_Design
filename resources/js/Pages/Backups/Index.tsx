import { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import Pagination from '../../Components/Pagination';
import { parseBoundedInt, validateEmailList } from '../../utils/inputNormalizers';

interface BackupSettings {
  enabled: boolean;
  email_delivery_enabled: boolean;
  schedule_time: string;
  schedule_timezone: string;
  email_recipients: string;
  recipients_count: number;
  has_backup_password: boolean;
  password_hint: string;
  include_checksum_in_email: boolean;
  local_retention_days: number;
  is_smtp_configured: boolean;
  smtp_from_address: string;
  smtp_host: string;
  is_email_configured: boolean;
  last_run_at: string | null;
  last_success_at: string | null;
  last_error: string | null;
}

interface BackupItem {
  id: number;
  file_name: string;
  archive_format: string;
  is_password_protected: boolean;
  database_driver: string;
  database_name: string;
  file_size_bytes: number | null;
  human_size: string;
  sha256_checksum: string | null;
  status: 'running' | 'local_only' | 'emailed' | 'uploaded' | 'failed';
  trigger_type: string;
  triggered_by_name: string;
  has_local_file: boolean;
  emailed_to: string | null;
  emailed_at: string | null;
  local_deleted_at: string | null;
  restored_at: string | null;
  restored_by_name: string | null;
  duration_ms: number | null;
  error_message: string | null;
  started_at: string | null;
  completed_at: string | null;
  created_at: string | null;
}

interface PaginatedData<T> {
  data: T[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
  links: Array<{ url: string | null; label: string; active: boolean }>;
}

interface BackupStats {
  total_backups: number;
  emailed_count: number;
  failed_count: number;
  local_storage_human: string;
  database_driver: string;
  next_scheduled_run: string;
  cron_command: string;
}

interface Props {
  settings: BackupSettings;
  backups: PaginatedData<BackupItem>;
  stats: BackupStats;
}

function generateStrongArchivePassword(length = 16): string {
  const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%&*';
  const bytes = new Uint32Array(length);
  if (typeof crypto !== 'undefined' && crypto.getRandomValues) {
    crypto.getRandomValues(bytes);
  } else {
    for (let i = 0; i < length; i++) {
      bytes[i] = Math.floor(Math.random() * chars.length);
    }
  }
  let out = '';
  for (let i = 0; i < length; i++) {
    out += chars[bytes[i] % chars.length];
  }
  return out;
}

export default function Index({ settings, backups, stats }: Props) {
  const [runningBackup, setRunningBackup] = useState(false);
  const [showPassword, setShowPassword] = useState(false);
  const [showCronGuide, setShowCronGuide] = useState(false);
  const [copiedKey, setCopiedKey] = useState<string | null>(null);
  const [emailModalBackup, setEmailModalBackup] = useState<BackupItem | null>(null);
  const [overrideEmail, setOverrideEmail] = useState('');
  const [sendingEmail, setSendingEmail] = useState(false);

  const { data, setData, put, processing, errors } = useForm({
    enabled: settings.enabled,
    email_delivery_enabled: settings.email_delivery_enabled,
    schedule_time: settings.schedule_time || '02:00',
    schedule_timezone: settings.schedule_timezone || 'Asia/Kolkata',
    local_retention_days: settings.local_retention_days ?? 14,
    email_recipients: settings.email_recipients || '',
    backup_password: '',
    password_hint: settings.password_hint || '',
    include_checksum_in_email: settings.include_checksum_in_email ?? true,
  });

  const handleSaveSettings = (e: React.FormEvent) => {
    e.preventDefault();
    put('/backups/settings', {
      preserveScroll: true,
      onSuccess: () => {
        setData('backup_password', '');
      },
    });
  };

  const handleGeneratePassword = () => {
    setData('backup_password', generateStrongArchivePassword(16));
    setShowPassword(true);
  };

  const handleRunBackup = (localOnly: boolean) => {
    setRunningBackup(true);
    router.post(
      '/backups/run',
      { local_only: localOnly },
      {
        preserveScroll: true,
        onFinish: () => setRunningBackup(false),
      }
    );
  };

  const handleOpenEmailModal = (backup: BackupItem) => {
    setEmailModalBackup(backup);
    setOverrideEmail(settings.email_recipients || '');
  };

  const handleSendBackupEmail = (e: React.FormEvent) => {
    e.preventDefault();
    if (!emailModalBackup) return;
    setSendingEmail(true);
    router.post(
      `/backups/${emailModalBackup.id}/email`,
      { recipient_email: overrideEmail },
      {
        preserveScroll: true,
        onSuccess: () => setEmailModalBackup(null),
        onFinish: () => setSendingEmail(false),
      }
    );
  };

  const handleDeleteBackup = (backup: BackupItem) => {
    if (!confirm(`Delete local backup archive "${backup.file_name}"?`)) return;
    router.delete(`/backups/${backup.id}`, {
      preserveScroll: true,
    });
  };

  const copyText = (key: string, text: string) => {
    navigator.clipboard?.writeText(text).then(() => {
      setCopiedKey(key);
      setTimeout(() => setCopiedKey(null), 2000);
    });
  };

  const formatTimestamp = (iso: string | null) => {
    if (!iso) return '—';
    try {
      return new Date(iso).toLocaleString('en-IN', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hour12: true,
      });
    } catch {
      return iso;
    }
  };

  const renderStatusBadge = (backup: BackupItem) => {
    switch (backup.status) {
      case 'emailed':
        return (
          <div>
            <span className="badge bg-success-subtle text-success border border-success-subtle">
              <i className="bi bi-envelope-check-fill me-1"></i>Emailed
            </span>
            {backup.emailed_to && (
              <div className="text-muted small text-truncate mt-1" style={{ maxWidth: '180px', fontSize: '11px' }} title={backup.emailed_to}>
                To: {backup.emailed_to}
              </div>
            )}
          </div>
        );
      case 'uploaded':
        return (
          <span className="badge bg-secondary-subtle text-dark border">
            <i className="bi bi-archive-fill me-1"></i>Archived
          </span>
        );
      case 'local_only':
        return (
          <span className="badge bg-info-subtle text-info-emphasis border border-info-subtle">
            <i className="bi bi-hdd-fill me-1"></i>Local Protected
          </span>
        );
      case 'failed':
        return (
          <span className="badge bg-danger-subtle text-danger border border-danger-subtle">
            <i className="bi bi-exclamation-octagon-fill me-1"></i>Failed
          </span>
        );
      default:
        return (
          <span className="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
            <i className="bi bi-arrow-repeat me-1"></i>Running
          </span>
        );
    }
  };

  return (
    <AppLayout>
      <Head title="Protected Database Backups & Email Delivery — Guru Hospital" />

      {/* Header */}
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
        <div>
          <div className="d-flex flex-wrap align-items-center gap-2 mb-1">
            <span className="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1">
              Admin Configuration
            </span>
            <span className="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1 text-uppercase">
              Engine: {stats.database_driver}
            </span>
            <span className="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
              <i className="bi bi-shield-lock-fill me-1"></i>AES-256 Encrypted ZIP
            </span>
          </div>
          <h1 className="h3 fw-bold mb-1 text-dark" style={{ letterSpacing: '-0.02em' }}>
            Protected Database Backups &amp; Email Delivery
          </h1>
          <p className="text-muted mb-0">
            Generate AES-256 password-protected database archives (<code>.zip</code>) and deliver them directly to administrator email.
          </p>
        </div>

        <div className="d-flex flex-wrap gap-2">
          <Link href="/backups/restore" className="btn btn-outline-warning text-dark">
            <i className="bi bi-arrow-counterclockwise me-1"></i>
            Restore Backup
          </Link>
          <button
            type="button"
            className="btn btn-outline-secondary"
            onClick={() => handleRunBackup(true)}
            disabled={runningBackup || !settings.has_backup_password}
            title={!settings.has_backup_password ? 'Set an Archive Encryption Password below first' : 'Create password-protected ZIP locally only'}
          >
            <i className="bi bi-hdd me-1"></i>
            Local Protected Snapshot
          </button>
          <button
            type="button"
            className="btn btn-primary"
            onClick={() => handleRunBackup(false)}
            disabled={runningBackup || !settings.has_backup_password}
            title={!settings.has_backup_password ? 'Set an Archive Encryption Password below first' : 'Create AES-256 protected ZIP and email immediately'}
          >
            {runningBackup ? (
              <>
                <span className="spinner-border spinner-border-sm me-2" role="status"></span>
                Backing Up &amp; Sending...
              </>
            ) : (
              <>
                <i className="bi bi-envelope-arrow-up-fill me-1"></i>
                Backup &amp; Email Now
              </>
            )}
          </button>
        </div>
      </div>

      {/* Navigation Sub-Tabs */}
      <div className="card shadow-sm border-0 mb-4" style={{ borderRadius: '14px' }}>
        <div className="card-body p-2 d-flex flex-wrap gap-2 align-items-center justify-content-between">
          <div className="d-flex flex-wrap gap-2">
            <button
              type="button"
              className="btn btn-sm btn-primary"
              style={{ borderRadius: '8px', fontWeight: 500 }}
            >
              <i className="bi bi-database-lock me-1"></i> Backup &amp; Email Settings
            </button>
            <Link
              href="/backups/restore"
              className="btn btn-sm btn-light border-0 text-muted"
              style={{ borderRadius: '8px', fontWeight: 500 }}
            >
              <i className="bi bi-arrow-counterclockwise me-1"></i> Restore Backup
            </Link>
            <Link
              href="/admin/email-security"
              className="btn btn-sm btn-light border-0 text-muted"
              style={{ borderRadius: '8px', fontWeight: 500 }}
            >
              <i className="bi bi-envelope-at me-1"></i> SMTP Mailer Credentials
            </Link>
          </div>
          <span className="text-muted small px-2">
            Protected Archive Mode: <strong>ZIP AES-256</strong>
          </span>
        </div>
      </div>

      {/* KPI Status Cards */}
      <div className="row g-3 mb-4">
        <div className="col-sm-6 col-xl-3">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-body">
              <div className="d-flex justify-content-between align-items-start mb-2">
                <span className="text-muted small fw-semibold text-uppercase">Daily Schedule</span>
                <span className={`badge ${settings.enabled ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary'}`}>
                  {settings.enabled ? 'Enabled + Catch-Up' : 'Paused'}
                </span>
              </div>
              <div className="h4 fw-bold mb-1 text-dark">
                {settings.schedule_time} <span className="fs-6 fw-normal text-muted">{settings.schedule_timezone}</span>
              </div>
              <div className="small text-muted">
                Next run: <span className="text-dark fw-medium">{stats.next_scheduled_run}</span>
              </div>
              <div className="small text-muted mt-1" style={{ fontSize: '11px' }}>
                {(settings as { scheduler_last_seen_at?: string | null }).scheduler_last_seen_at ? (
                  <span className="text-success fw-medium">
                    <i className="bi bi-heart-pulse me-1"></i>Cron Heartbeat: {formatTimestamp((settings as { scheduler_last_seen_at?: string | null }).scheduler_last_seen_at || null)}
                  </span>
                ) : (
                  <span>
                    <i className="bi bi-arrow-repeat me-1"></i>Web Auto Catch-Up Active (Runs if OS cron is absent)
                  </span>
                )}
              </div>
            </div>
          </div>
        </div>

        <div className="col-sm-6 col-xl-3">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-body">
              <div className="d-flex justify-content-between align-items-start mb-2">
                <span className="text-muted small fw-semibold text-uppercase">Email &amp; Protection</span>
                <span className={`badge ${settings.is_email_configured ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis'}`}>
                  {settings.is_email_configured ? 'Ready' : 'Setup Needed'}
                </span>
              </div>
              <div className="fw-bold text-dark text-truncate mb-1">
                {settings.has_backup_password ? 'Password Protected (AES-256)' : 'Password Not Set'}
              </div>
              <div className="small text-muted text-truncate">
                Recipients: <strong className="text-dark">{settings.recipients_count}</strong> &middot; SMTP:{' '}
                <strong className={settings.is_smtp_configured ? 'text-success' : 'text-danger'}>
                  {settings.is_smtp_configured ? 'Active' : 'Missing'}
                </strong>
              </div>
            </div>
          </div>
        </div>

        <div className="col-sm-6 col-xl-3">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-body">
              <div className="d-flex justify-content-between align-items-start mb-2">
                <span className="text-muted small fw-semibold text-uppercase">Last Successful Run</span>
                <i className="bi bi-clock-history text-primary"></i>
              </div>
              <div className="fw-bold text-dark mb-1">
                {formatTimestamp(settings.last_success_at)}
              </div>
              <div className="small text-muted">
                Emailed: <strong className="text-dark">{stats.emailed_count}</strong> / Total: <strong className="text-dark">{stats.total_backups}</strong>
              </div>
            </div>
          </div>
        </div>

        <div className="col-sm-6 col-xl-3">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-body">
              <div className="d-flex justify-content-between align-items-start mb-2">
                <span className="text-muted small fw-semibold text-uppercase">Local Retention</span>
                <i className="bi bi-archive text-secondary"></i>
              </div>
              <div className="h4 fw-bold mb-1 text-dark">
                {settings.local_retention_days} <span className="fs-6 fw-normal text-muted">Days Kept</span>
              </div>
              <div className="small text-muted">
                Local disk usage: <strong className="text-dark">{stats.local_storage_human}</strong>
              </div>
            </div>
          </div>
        </div>
      </div>

      {(settings as { auto_backup_blocker?: string | null }).auto_backup_blocker && (
        <div className="alert alert-info d-flex align-items-start gap-2 mb-3 shadow-sm">
          <i className="bi bi-info-circle-fill fs-5 mt-1"></i>
          <div>
            <strong>Auto Backup Status:</strong> {(settings as { auto_backup_blocker?: string | null }).auto_backup_blocker}
          </div>
        </div>
      )}

      {settings.last_error && (
        <div className="alert alert-warning d-flex align-items-start gap-2 mb-4 shadow-sm">
          <i className="bi bi-exclamation-triangle-fill fs-5 mt-1"></i>
          <div>
            <strong>Last Backup Notice:</strong> {settings.last_error}
          </div>
        </div>
      )}

      {/* Configuration Form */}
      <form onSubmit={handleSaveSettings} className="card border-0 shadow-sm mb-4">
        <div className="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
          <h2 className="h5 fw-bold mb-0 text-dark">
            <i className="bi bi-sliders me-2 text-primary"></i>Email Delivery &amp; Archive Encryption Configuration
          </h2>
          <button
            type="button"
            className="btn btn-sm btn-outline-info"
            onClick={() => setShowCronGuide((prev) => !prev)}
          >
            <i className="bi bi-terminal me-1"></i>
            {showCronGuide ? 'Hide Scheduler Guide' : 'Cron & Scheduler Guide'}
          </button>
        </div>

        <div className="card-body">
          {showCronGuide && (
            <div className="bg-light border rounded p-3 mb-4">
              <div className="fw-semibold text-dark small mb-2">
                Automated Daily Scheduler Setup
              </div>
              <p className="small text-muted mb-2">
                Ensure the server cron runs Laravel&apos;s scheduler every minute so scheduled protected backups run and email automatically:
              </p>
              <div className="input-group input-group-sm" style={{ maxWidth: '640px' }}>
                <input type="text" readOnly className="form-control font-monospace bg-white" value={stats.cron_command} />
                <button
                  type="button"
                  className="btn btn-outline-secondary"
                  onClick={() => copyText('cron', stats.cron_command)}
                >
                  {copiedKey === 'cron' ? 'Copied!' : 'Copy'}
                </button>
              </div>
            </div>
          )}

          <div className="row g-4">
            {/* Left Column: Protected ZIP Password & Mail Recipients */}
            <div className="col-lg-7">
              <div className={`alert ${settings.is_smtp_configured ? 'alert-success' : 'alert-warning'} d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 px-3 mb-3`}>
                <div className="small">
                  {settings.is_smtp_configured ? (
                    <>
                      <i className="bi bi-check-circle-fill me-1"></i>
                      <strong>SMTP Mailer Ready:</strong> Sending from <code>{settings.smtp_from_address}</code> ({settings.smtp_host})
                    </>
                  ) : (
                    <>
                      <i className="bi bi-exclamation-triangle-fill me-1"></i>
                      <strong>SMTP Not Configured:</strong> Configure your mail server before sending backup emails.
                    </>
                  )}
                </div>
                <Link href="/admin/email-security" className="btn btn-sm btn-light border">
                  <i className="bi bi-gear me-1"></i>Configure SMTP
                </Link>
              </div>

              <div className="form-check form-switch mb-3">
                <input
                  id="emailDeliverySwitch"
                  type="checkbox"
                  className="form-check-input"
                  checked={data.email_delivery_enabled}
                  onChange={(e) => setData('email_delivery_enabled', e.target.checked)}
                />
                <label htmlFor="emailDeliverySwitch" className="form-check-label fw-semibold">
                  Send Protected Backup File to Email Recipients Automatically
                </label>
              </div>

              <div className="mb-3">
                <label className="form-label fw-semibold small text-uppercase">
                  Backup Recipient Email Address(es)
                </label>
                <input
                  type="text"
                  maxLength={1000}
                  className={`form-control ${errors.email_recipients ? 'is-invalid' : ''}`}
                  placeholder="admin@guruhospital.org, medicaldirector@guruhospital.org"
                  value={data.email_recipients}
                  onChange={(e) => setData('email_recipients', e.target.value)}
                />
                {data.email_recipients.trim() && !validateEmailList(data.email_recipients).valid && (
                  <div className="text-danger small mt-1">
                    Invalid email address(es): {validateEmailList(data.email_recipients).invalid.join(', ')}
                  </div>
                )}
                {errors.email_recipients && (
                  <div className="invalid-feedback">{errors.email_recipients}</div>
                )}
                <div className="form-text">
                  Separate multiple administrator emails with commas. Protected <code>.zip</code> dumps are sent as email attachments.
                </div>
              </div>

              <div className="border rounded p-3 bg-body-tertiary">
                <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                  <label className="form-label fw-bold small text-uppercase mb-0">
                    Archive Protection Password (AES-256 ZIP)
                  </label>
                  {settings.has_backup_password ? (
                    <span className="badge bg-success-subtle text-success border border-success-subtle">
                      <i className="bi bi-lock-fill me-1"></i>Encrypted Password Saved
                    </span>
                  ) : (
                    <span className="badge bg-danger-subtle text-danger border border-danger-subtle">
                      Required for Protected Backups
                    </span>
                  )}
                </div>

                <div className="input-group mb-2">
                  <input
                    type={showPassword ? 'text' : 'password'}
                    className={`form-control font-monospace ${errors.backup_password ? 'is-invalid' : ''}`}
                    placeholder={
                      settings.has_backup_password
                        ? 'Leave blank to keep existing encryption password, or enter a new one...'
                        : 'Minimum 6 characters (never included in email body)'
                    }
                    value={data.backup_password}
                    onChange={(e) => setData('backup_password', e.target.value)}
                    minLength={6}
                  />
                  <button
                    type="button"
                    className="btn btn-outline-secondary"
                    onClick={() => setShowPassword((prev) => !prev)}
                    title={showPassword ? 'Hide password' : 'Show password'}
                  >
                    <i className={`bi ${showPassword ? 'bi-eye-slash' : 'bi-eye'}`}></i>
                  </button>
                  <button
                    type="button"
                    className="btn btn-outline-primary"
                    onClick={handleGeneratePassword}
                    title="Generate strong 16-character encryption password"
                  >
                    <i className="bi bi-key-fill me-1"></i>Generate
                  </button>
                </div>
                {errors.backup_password && (
                  <div className="text-danger small mb-2">{errors.backup_password}</div>
                )}
                {data.backup_password && (
                  <div className="alert alert-info py-1 px-2 small mb-2">
                    <i className="bi bi-info-circle me-1"></i>
                    Store this password safely (or note a safe hint below). You will need it on the <strong>Restore Backup</strong> page to open or restore emailed archives.
                  </div>
                )}

                <div className="row g-2 mt-1">
                  <div className="col-md-7">
                    <label className="form-label small fw-semibold mb-1">
                      Optional Password Hint (Shown in Email &amp; Restore Page)
                    </label>
                    <input
                      type="text"
                      className="form-control form-control-sm"
                      placeholder="e.g. Stored in Hospital Vault / Admin KeePass"
                      value={data.password_hint}
                      onChange={(e) => setData('password_hint', e.target.value)}
                    />
                  </div>
                  <div className="col-md-5 d-flex align-items-end">
                    <div className="form-check mb-1">
                      <input
                        id="checksumSwitch"
                        type="checkbox"
                        className="form-check-input"
                        checked={data.include_checksum_in_email}
                        onChange={(e) => setData('include_checksum_in_email', e.target.checked)}
                      />
                      <label htmlFor="checksumSwitch" className="form-check-label small fw-medium">
                        Include SHA-256 in email
                      </label>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            {/* Right Column: Schedule & Retention */}
            <div className="col-lg-5">
              <div className="border rounded p-3 h-100 d-flex flex-column justify-content-between">
                <div>
                  <h6 className="fw-bold text-dark mb-3">
                    <i className="bi bi-calendar2-check me-2 text-primary"></i>Daily Schedule &amp; Local Retention
                  </h6>

                  <div className="form-check form-switch mb-3">
                    <input
                      id="backupEnabledSwitch"
                      type="checkbox"
                      className="form-check-input"
                      checked={data.enabled}
                      onChange={(e) => setData('enabled', e.target.checked)}
                    />
                    <label htmlFor="backupEnabledSwitch" className="form-check-label fw-semibold">
                      Enable Automated Daily Protected Backup
                    </label>
                  </div>

                  <div className="row g-3 mb-3">
                    <div className="col-6">
                      <label className="form-label small fw-semibold">Daily Backup Time</label>
                      <input
                        type="time"
                        className="form-control"
                        value={data.schedule_time}
                        onChange={(e) => setData('schedule_time', e.target.value)}
                        required
                      />
                      {errors.schedule_time && (
                        <div className="text-danger small mt-1">{errors.schedule_time}</div>
                      )}
                    </div>
                    <div className="col-6">
                      <label className="form-label small fw-semibold">Timezone</label>
                      <select
                        className="form-select"
                        value={data.schedule_timezone}
                        onChange={(e) => setData('schedule_timezone', e.target.value)}
                      >
                        <option value="Asia/Kolkata">Asia/Kolkata (IST)</option>
                        <option value="UTC">UTC</option>
                      </select>
                    </div>
                  </div>

                  <div>
                    <label className="form-label small fw-semibold">Keep Protected Archives Locally (Days)</label>
                    <input
                      type="number"
                      min={1}
                      max={365}
                      className={`form-control ${errors.local_retention_days ? 'is-invalid' : ''}`}
                      value={data.local_retention_days}
                      onChange={(e) => {
                        const parsed = parseBoundedInt(e.target.value, 1, 365);
                        setData('local_retention_days', parsed ?? 1);
                      }}
                      required
                    />
                    {errors.local_retention_days && (
                      <div className="invalid-feedback">{errors.local_retention_days}</div>
                    )}
                    <div className="form-text">
                      Older local archives are automatically pruned while always preserving your most recent successful backup.
                    </div>
                  </div>
                </div>

                <div className="mt-4 pt-3 border-top d-flex justify-content-end">
                  <button type="submit" className="btn btn-primary" disabled={processing}>
                    {processing ? (
                      <>
                        <span className="spinner-border spinner-border-sm me-2" role="status"></span>
                        Saving...
                      </>
                    ) : (
                      <>
                        <i className="bi bi-check2-circle me-1"></i>
                        Save Backup Settings
                      </>
                    )}
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </form>

      {/* Backup Execution History Table */}
      <div className="card border-0 shadow-sm">
        <div className="card-header bg-white py-3 d-flex justify-content-between align-items-center">
          <h2 className="h5 fw-bold mb-0 text-dark">
            <i className="bi bi-list-check me-2 text-primary"></i>Protected Backup History
          </h2>
          <span className="text-muted small">Showing {backups.data.length} of {backups.total} backups</span>
        </div>

        <div className="table-responsive">
          <table className="table table-hover align-middle mb-0 fg-fit-table fg-mobile-stack-table">
            <thead className="table-light">
              <tr>
                <th style={{ width: '15%' }}>Timestamp</th>
                <th style={{ width: '30%' }}>Protected Archive</th>
                <th style={{ width: '12%' }}>Engine &amp; Size</th>
                <th style={{ width: '12%' }}>Trigger</th>
                <th style={{ width: '16%' }}>Delivery Status</th>
                <th style={{ width: '15%' }} className="text-end">Actions</th>
              </tr>
            </thead>
            <tbody>
              {backups.data.length === 0 ? (
                <tr className="fg-empty-row">
                  <td colSpan={6} className="text-center py-5 text-muted">
                    <i className="bi bi-shield-lock fs-2 d-block mb-2"></i>
                    No backups recorded yet. Save an Encryption Password &amp; click <strong>Backup &amp; Email Now</strong>.
                  </td>
                </tr>
              ) : (
                backups.data.map((backup) => (
                  <tr key={backup.id}>
                    <td className="small" data-label="Timestamp">
                      <div className="fw-semibold text-dark">{formatTimestamp(backup.created_at)}</div>
                      {backup.duration_ms !== null && (
                        <div className="text-muted">{(backup.duration_ms / 1000).toFixed(2)}s</div>
                      )}
                      {backup.restored_at && (
                        <div className="text-success" style={{ fontSize: '11px' }}>
                          Restored: {formatTimestamp(backup.restored_at)}
                        </div>
                      )}
                    </td>
                    <td data-label="Protected Archive">
                      <div className="d-flex flex-wrap align-items-center gap-1">
                        <span className="font-monospace small fw-semibold text-dark">{backup.file_name}</span>
                        {backup.is_password_protected && (
                          <span className="badge bg-success-subtle text-success border border-success-subtle" style={{ fontSize: '10px' }}>
                            <i className="bi bi-lock-fill me-1"></i>AES-256
                          </span>
                        )}
                      </div>
                      {backup.sha256_checksum && (
                        <div className="text-muted font-monospace" style={{ fontSize: '11px' }}>
                          SHA-256: {backup.sha256_checksum.slice(0, 16)}...
                        </div>
                      )}
                      {backup.error_message && (
                        <div className="text-danger small mt-1">{backup.error_message}</div>
                      )}
                    </td>
                    <td className="small" data-label="Engine & Size">
                      <span className="badge bg-light text-dark border text-uppercase me-1">
                        {backup.database_driver}
                      </span>
                      <span className="fw-semibold">{backup.human_size}</span>
                    </td>
                    <td className="small" data-label="Trigger">
                      <div className="text-capitalize fw-semibold">{backup.trigger_type.replace('_', ' ')}</div>
                      <div className="text-muted">{backup.triggered_by_name}</div>
                    </td>
                    <td data-label="Delivery Status">{renderStatusBadge(backup)}</td>
                    <td className="text-end" data-label="Actions">
                      <div className="d-inline-flex flex-wrap justify-content-end gap-1">
                        {backup.has_local_file && backup.is_password_protected && (
                          <button
                            type="button"
                            className="btn btn-sm btn-outline-success"
                            onClick={() => handleOpenEmailModal(backup)}
                            title="Email protected backup ZIP"
                          >
                            <i className="bi bi-envelope"></i>
                          </button>
                        )}
                        {backup.has_local_file && (
                          <a
                            href={`/backups/${backup.id}/download`}
                            className="btn btn-sm btn-outline-primary"
                            title="Download archive"
                          >
                            <i className="bi bi-download"></i>
                          </a>
                        )}
                        {backup.has_local_file && (
                          <Link
                            href={`/backups/restore?backup_id=${backup.id}`}
                            className="btn btn-sm btn-outline-warning text-dark"
                            title="Restore from this backup"
                          >
                            <i className="bi bi-arrow-counterclockwise"></i>
                          </Link>
                        )}
                        <button
                          type="button"
                          className="btn btn-sm btn-outline-danger"
                          onClick={() => handleDeleteBackup(backup)}
                          title="Delete backup"
                        >
                          <i className="bi bi-trash"></i>
                        </button>
                      </div>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>

        <Pagination links={backups.links} />
      </div>

      {/* Email Existing Protected Backup Modal */}
      {emailModalBackup && (
        <div
          className="modal fade show d-block"
          tabIndex={-1}
          style={{ backgroundColor: 'rgba(0,0,0,0.5)', zIndex: 1060 }}
        >
          <div className="modal-dialog modal-dialog-centered">
            <form onSubmit={handleSendBackupEmail} className="modal-content border-0 shadow-lg" style={{ borderRadius: '16px' }}>
              <div className="modal-header border-bottom">
                <div>
                  <h5 className="modal-title fw-bold">Send Protected Backup by Email</h5>
                  <p className="text-muted small mb-0 font-monospace">{emailModalBackup.file_name}</p>
                </div>
                <button type="button" aria-label="Close" className="btn-close" onClick={() => setEmailModalBackup(null)}></button>
              </div>
              <div className="modal-body p-4">
                <label className="form-label small fw-bold text-uppercase">
                  Recipient Email Address(es)
                </label>
                <input
                  type="text"
                  className="form-control"
                  placeholder="admin@guruhospital.org, dr@guruhospital.org"
                  value={overrideEmail}
                  onChange={(e) => setOverrideEmail(e.target.value)}
                  required
                />
                <div className="form-text mt-2">
                  The attached ZIP remains protected with your configured AES-256 Backup Encryption Password.
                </div>
              </div>
              <div className="modal-footer border-top bg-light">
                <button type="button" className="btn btn-light border" onClick={() => setEmailModalBackup(null)} disabled={sendingEmail}>
                  Cancel
                </button>
                <button type="submit" className="btn btn-primary" disabled={sendingEmail}>
                  {sendingEmail ? (
                    <>
                      <span className="spinner-border spinner-border-sm me-2" role="status"></span>
                      Sending...
                    </>
                  ) : (
                    <>
                      <i className="bi bi-send-fill me-1"></i>Send Backup Email
                    </>
                  )}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </AppLayout>
  );
}
