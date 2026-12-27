import { useEffect, useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';

interface RestorableBackup {
  id: number;
  file_name: string;
  archive_format: string;
  is_password_protected: boolean;
  database_driver: string;
  database_name: string;
  human_size: string;
  sha256_checksum: string | null;
  status: string;
  trigger_type: string;
  triggered_by_name: string;
  emailed_to: string | null;
  restored_at: string | null;
  created_at: string | null;
}

interface RestoreSettingsSummary {
  has_backup_password: boolean;
  password_hint: string;
  is_email_configured: boolean;
}

interface Props {
  backups: RestorableBackup[];
  settings: RestoreSettingsSummary;
  stats: {
    database_driver: string;
    database_name: string;
    max_upload_mb: number;
    available_count: number;
  };
}

export default function Restore({ backups, settings, stats }: Props) {
  const [selectedBackup, setSelectedBackup] = useState<RestorableBackup | null>(null);
  const [showUploadPasswords, setShowUploadPasswords] = useState(false);
  const [showModalPasswords, setShowModalPasswords] = useState(false);

  const uploadForm = useForm<{
    backup_file: File | null;
    archive_password: string;
    admin_password: string;
    confirm_text: string;
  }>({
    backup_file: null,
    archive_password: '',
    admin_password: '',
    confirm_text: '',
  });

  const storedForm = useForm<{
    archive_password: string;
    admin_password: string;
    confirm_text: string;
  }>({
    archive_password: '',
    admin_password: '',
    confirm_text: '',
  });

  useEffect(() => {
    if (typeof window === 'undefined') return;
    const params = new URLSearchParams(window.location.search);
    const idParam = params.get('backup_id');
    if (idParam) {
      const found = backups.find((b) => String(b.id) === idParam);
      if (found) {
        setSelectedBackup(found);
      }
    }
  }, [backups]);

  const handleUploadRestore = (e: React.FormEvent) => {
    e.preventDefault();
    uploadForm.post('/backups/restore/upload', {
      forceFormData: true,
      preserveScroll: true,
      onSuccess: () => {
        uploadForm.reset();
      },
    });
  };

  const openStoredRestoreModal = (backup: RestorableBackup) => {
    storedForm.clearErrors();
    storedForm.reset();
    setSelectedBackup(backup);
  };

  const handleStoredRestore = (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedBackup) return;
    storedForm.post(`/backups/${selectedBackup.id}/restore`, {
      preserveScroll: true,
      onSuccess: () => {
        storedForm.reset();
        setSelectedBackup(null);
      },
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

  return (
    <AppLayout>
      <Head title="Restore Database Backup — Guru Hospital" />

      {/* Header */}
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
        <div>
          <div className="d-flex flex-wrap align-items-center gap-2 mb-1">
            <span className="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1">
              Disaster Recovery
            </span>
            <span className="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1 text-uppercase">
              Target DB: {stats.database_driver} ({stats.database_name})
            </span>
          </div>
          <h1 className="h3 fw-bold mb-1 text-dark" style={{ letterSpacing: '-0.02em' }}>
            Restore Database Backup
          </h1>
          <p className="text-muted mb-0">
            Restore Guru Hospital data from an encrypted backup ZIP received via email or saved on this server.
          </p>
        </div>

        <Link href="/backups" className="btn btn-outline-secondary">
          <i className="bi bi-arrow-left me-1"></i> Back to Backup &amp; Email Settings
        </Link>
      </div>

      {/* Navigation Sub-Tabs */}
      <div className="card shadow-sm border-0 mb-4" style={{ borderRadius: '14px' }}>
        <div className="card-body p-2 d-flex flex-wrap gap-2 align-items-center justify-content-between">
          <div className="d-flex flex-wrap gap-2">
            <Link
              href="/backups"
              className="btn btn-sm btn-light border-0 text-muted"
              style={{ borderRadius: '8px', fontWeight: 500 }}
            >
              <i className="bi bi-database-lock me-1"></i> Backup &amp; Email Settings
            </Link>
            <button
              type="button"
              className="btn btn-sm btn-primary"
              style={{ borderRadius: '8px', fontWeight: 500 }}
            >
              <i className="bi bi-arrow-counterclockwise me-1"></i> Restore Backup ({stats.available_count} on Server)
            </button>
          </div>
          {settings.password_hint && (
            <span className="text-muted small px-2">
              <i className="bi bi-key me-1"></i>Hint: <strong>{settings.password_hint}</strong>
            </span>
          )}
        </div>
      </div>

      {/* Safety Notice Banner */}
      <div className="alert alert-warning border-warning d-flex align-items-start gap-3 mb-4 shadow-sm" style={{ borderRadius: '14px' }}>
        <i className="bi bi-shield-exclamation fs-4 mt-1 text-warning-emphasis"></i>
        <div>
          <h6 className="fw-bold mb-1">Safety Protocol Before Database Restore</h6>
          <p className="mb-0 small">
            Restoring replaces the active hospital database tables with the contents of the chosen backup file. An automatic{' '}
            <strong>pre-restore safety snapshot</strong> of the current database is saved locally before execution, and Administrator verification + the Backup Archive Password (for protected <code>.zip</code> files) are required.
          </p>
        </div>
      </div>

      <div className="row g-4">
        {/* Option 1: Upload Protected Backup File from Email / Local Computer */}
        <div className="col-lg-5">
          <form onSubmit={handleUploadRestore} className="card border-0 shadow-sm h-100" style={{ borderRadius: '18px' }}>
            <div className="card-header bg-white py-3 border-bottom">
              <h2 className="h5 fw-bold mb-0 text-dark">
                <i className="bi bi-upload me-2 text-primary"></i>Upload Backup File
              </h2>
              <div className="text-muted small mt-1">
                Upload a password-protected <code>.zip</code> downloaded from email (or <code>.sql.gz</code> / <code>.sql</code>, max {stats.max_upload_mb} MB).
              </div>
            </div>

            <div className="card-body d-flex flex-column gap-3">
              <div>
                <label className="form-label small fw-bold text-uppercase required">
                  Select Backup Archive File
                </label>
                <input
                  type="file"
                  accept=".zip,.gz,.sql,.sql.gz"
                  className={`form-control ${uploadForm.errors.backup_file ? 'is-invalid' : ''}`}
                  onChange={(e) => uploadForm.setData('backup_file', e.target.files?.[0] || null)}
                  required
                />
                {uploadForm.errors.backup_file && (
                  <div className="invalid-feedback d-block">{uploadForm.errors.backup_file}</div>
                )}
              </div>

              <div>
                <label className="form-label small fw-bold text-uppercase">
                  Backup Archive Password (For Protected ZIP)
                </label>
                <div className="input-group">
                  <input
                    type={showUploadPasswords ? 'text' : 'password'}
                    className={`form-control ${uploadForm.errors.archive_password ? 'is-invalid' : ''}`}
                    placeholder="Enter AES-256 ZIP password"
                    value={uploadForm.data.archive_password}
                    onChange={(e) => uploadForm.setData('archive_password', e.target.value)}
                  />
                  <button
                    type="button"
                    className="btn btn-outline-secondary"
                    onClick={() => setShowUploadPasswords((p) => !p)}
                  >
                    <i className={`bi ${showUploadPasswords ? 'bi-eye-slash' : 'bi-eye'}`}></i>
                  </button>
                </div>
                {uploadForm.errors.archive_password && (
                  <div className="text-danger small mt-1">{uploadForm.errors.archive_password}</div>
                )}
              </div>

              <div>
                <label className="form-label small fw-bold text-uppercase required">
                  Your Administrator Password
                </label>
                <input
                  type={showUploadPasswords ? 'text' : 'password'}
                  className={`form-control ${uploadForm.errors.admin_password ? 'is-invalid' : ''}`}
                  placeholder="Enter your login password"
                  value={uploadForm.data.admin_password}
                  onChange={(e) => uploadForm.setData('admin_password', e.target.value)}
                  required
                />
                {uploadForm.errors.admin_password && (
                  <div className="invalid-feedback d-block">{uploadForm.errors.admin_password}</div>
                )}
              </div>

              <div>
                <label className="form-label small fw-bold text-uppercase required">
                  Type <code>RESTORE</code> to Confirm
                </label>
                <input
                  type="text"
                  pattern="RESTORE"
                  title="Type RESTORE in uppercase to confirm"
                  className={`form-control font-monospace ${uploadForm.errors.confirm_text ? 'is-invalid' : ''}`}
                  placeholder="RESTORE"
                  value={uploadForm.data.confirm_text}
                  onChange={(e) => uploadForm.setData('confirm_text', e.target.value.trim().toUpperCase())}
                  required
                />
                {uploadForm.errors.confirm_text && (
                  <div className="invalid-feedback d-block">{uploadForm.errors.confirm_text}</div>
                )}
              </div>

              <div className="mt-auto pt-2">
                <button
                  type="submit"
                  className="btn btn-danger w-100 fw-semibold"
                  disabled={uploadForm.processing}
                >
                  {uploadForm.processing ? (
                    <>
                      <span className="spinner-border spinner-border-sm me-2" role="status"></span>
                      Verifying &amp; Restoring Database...
                    </>
                  ) : (
                    <>
                      <i className="bi bi-arrow-counterclockwise me-1"></i>
                      Verify Archive &amp; Restore Database
                    </>
                  )}
                </button>
              </div>
            </div>
          </form>
        </div>

        {/* Option 2: Saved Server Backups Table */}
        <div className="col-lg-7">
          <div className="card border-0 shadow-sm h-100" style={{ borderRadius: '18px' }}>
            <div className="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
              <div>
                <h2 className="h5 fw-bold mb-0 text-dark">
                  <i className="bi bi-hdd-stack me-2 text-primary"></i>Restore From Saved Server Backups
                </h2>
                <div className="text-muted small mt-1">
                  Protected archives stored on this server and pre-restore safety snapshots.
                </div>
              </div>
              <span className="badge bg-light text-dark border">{backups.length} Available</span>
            </div>

            <div className="table-responsive">
              <table className="table table-hover align-middle mb-0 fg-fit-table fg-mobile-stack-table">
                <thead className="table-light">
                  <tr>
                    <th style={{ width: '24%' }}>Created</th>
                    <th style={{ width: '44%' }}>Backup Archive</th>
                    <th style={{ width: '14%' }}>Size</th>
                    <th style={{ width: '18%' }} className="text-end">Action</th>
                  </tr>
                </thead>
                <tbody>
                  {backups.length === 0 ? (
                    <tr className="fg-empty-row">
                      <td colSpan={4} className="text-center py-5 text-muted">
                        <i className="bi bi-folder-x fs-2 d-block mb-2"></i>
                        No local backup files found on server. Upload a backup file on the left or create one in{' '}
                        <Link href="/backups">Database Backups</Link>.
                      </td>
                    </tr>
                  ) : (
                    backups.map((backup) => (
                      <tr key={backup.id}>
                        <td className="small" data-label="Created">
                          <div className="fw-semibold text-dark">{formatTimestamp(backup.created_at)}</div>
                          <div className="text-muted text-capitalize">{backup.trigger_type.replace('_', ' ')}</div>
                        </td>
                        <td data-label="Backup Archive">
                          <div className="d-flex flex-wrap align-items-center gap-1">
                            <span className="font-monospace small fw-semibold text-dark">{backup.file_name}</span>
                            {backup.is_password_protected ? (
                              <span className="badge bg-success-subtle text-success border border-success-subtle" style={{ fontSize: '10px' }}>
                                <i className="bi bi-lock-fill me-1"></i>Protected
                              </span>
                            ) : (
                              <span className="badge bg-light text-secondary border" style={{ fontSize: '10px' }}>
                                {backup.archive_format}
                              </span>
                            )}
                          </div>
                          {backup.sha256_checksum && (
                            <div className="text-muted font-monospace" style={{ fontSize: '11px' }}>
                              SHA-256: {backup.sha256_checksum.slice(0, 16)}...
                            </div>
                          )}
                        </td>
                        <td className="small fw-semibold" data-label="Size">{backup.human_size}</td>
                        <td className="text-end" data-label="Action">
                          <button
                            type="button"
                            className="btn btn-sm btn-warning text-dark fw-semibold"
                            onClick={() => openStoredRestoreModal(backup)}
                          >
                            <i className="bi bi-arrow-counterclockwise me-1"></i>Restore
                          </button>
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>

      {/* Stored Backup Restore Confirmation Modal */}
      {selectedBackup && (
        <div
          className="modal fade show d-block"
          tabIndex={-1}
          style={{ backgroundColor: 'rgba(0,0,0,0.55)', zIndex: 1060 }}
        >
          <div className="modal-dialog modal-dialog-centered">
            <form onSubmit={handleStoredRestore} className="modal-content border-0 shadow-lg" style={{ borderRadius: '16px' }}>
              <div className="modal-header border-bottom">
                <div>
                  <h5 className="modal-title fw-bold text-danger">
                    <i className="bi bi-exclamation-triangle-fill me-2"></i>Confirm Database Restore
                  </h5>
                  <p className="text-muted small mb-0 font-monospace">{selectedBackup.file_name}</p>
                </div>
                <button type="button" aria-label="Close" className="btn-close" onClick={() => setSelectedBackup(null)}></button>
              </div>

              <div className="modal-body p-4 d-flex flex-column gap-3">
                <div className="alert alert-light border small mb-0">
                  Created: <strong>{formatTimestamp(selectedBackup.created_at)}</strong> &middot; Size:{' '}
                  <strong>{selectedBackup.human_size}</strong>
                </div>

                {selectedBackup.is_password_protected && (
                  <div>
                    <label className="form-label small fw-bold text-uppercase required">
                      Backup Archive Password
                    </label>
                    <div className="input-group">
                      <input
                        type={showModalPasswords ? 'text' : 'password'}
                        className={`form-control ${storedForm.errors.archive_password ? 'is-invalid' : ''}`}
                        placeholder="Enter AES-256 archive password"
                        value={storedForm.data.archive_password}
                        onChange={(e) => storedForm.setData('archive_password', e.target.value)}
                        required
                      />
                      <button
                        type="button"
                        className="btn btn-outline-secondary"
                        onClick={() => setShowModalPasswords((p) => !p)}
                      >
                        <i className={`bi ${showModalPasswords ? 'bi-eye-slash' : 'bi-eye'}`}></i>
                      </button>
                    </div>
                    {storedForm.errors.archive_password && (
                      <div className="text-danger small mt-1">{storedForm.errors.archive_password}</div>
                    )}
                  </div>
                )}

                <div>
                  <label className="form-label small fw-bold text-uppercase required">
                    Your Administrator Password
                  </label>
                  <input
                    type={showModalPasswords ? 'text' : 'password'}
                    className={`form-control ${storedForm.errors.admin_password ? 'is-invalid' : ''}`}
                    placeholder="Enter administrator login password"
                    value={storedForm.data.admin_password}
                    onChange={(e) => storedForm.setData('admin_password', e.target.value)}
                    required
                  />
                  {storedForm.errors.admin_password && (
                    <div className="invalid-feedback d-block">{storedForm.errors.admin_password}</div>
                  )}
                </div>

                <div>
                  <label className="form-label small fw-bold text-uppercase required">
                    Type <code>RESTORE</code> to Confirm
                  </label>
                  <input
                    type="text"
                    pattern="RESTORE"
                    title="Type RESTORE in uppercase to confirm"
                    className={`form-control font-monospace ${storedForm.errors.confirm_text ? 'is-invalid' : ''}`}
                    placeholder="RESTORE"
                    value={storedForm.data.confirm_text}
                    onChange={(e) => storedForm.setData('confirm_text', e.target.value.trim().toUpperCase())}
                    required
                  />
                  {storedForm.errors.confirm_text && (
                    <div className="invalid-feedback d-block">{storedForm.errors.confirm_text}</div>
                  )}
                </div>
              </div>

              <div className="modal-footer border-top bg-light">
                <button type="button" className="btn btn-light border" onClick={() => setSelectedBackup(null)} disabled={storedForm.processing}>
                  Cancel
                </button>
                <button type="submit" className="btn btn-danger fw-semibold" disabled={storedForm.processing}>
                  {storedForm.processing ? (
                    <>
                      <span className="spinner-border spinner-border-sm me-2" role="status"></span>
                      Restoring Database...
                    </>
                  ) : (
                    <>
                      <i className="bi bi-arrow-counterclockwise me-1"></i>Restore Now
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
