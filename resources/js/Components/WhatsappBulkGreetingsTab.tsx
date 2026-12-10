import React, { useEffect, useMemo, useRef, useState } from 'react';
import { formatDateTime } from '../utils/dateFormatter';
import {
  formatWhatsAppPhoneDisplay,
  readCsrfHeaders,
  renderWhatsappTemplateBody,
  WhatsappTemplateItem,
} from '../utils/whatsappFormatter';

export interface BroadcastSummary {
  id: number;
  title: string;
  scope: string;
  filter_workflow?: string | null;
  filter_consultant?: string | null;
  message_template: string;
  attachment_name?: string | null;
  delay_ms: number;
  status: 'running' | 'paused' | 'completed' | 'cancelled';
  total_recipients: number;
  sent_count: number;
  failed_count: number;
  skipped_count: number;
  pending_count: number;
  last_error?: string | null;
  sender_name: string;
  started_at?: string | null;
  completed_at?: string | null;
}

interface AudienceSampleRow {
  admission_id: number;
  patient_name: string;
  uhid: string;
  ip_no: string;
  consultant: string;
  phone_normalized: string;
}

interface AudiencePreview {
  total_matched: number;
  unique_count: number;
  invalid_skipped: number;
  duplicates_merged: number;
  sample: AudienceSampleRow[];
}

interface LastTickInfo {
  patient_name: string;
  phone_normalized: string;
  status: 'sent' | 'failed';
  error_message?: string | null;
}

interface Props {
  isConnected: boolean;
  consultants: string[];
  initialActiveBroadcast?: BroadcastSummary | null;
  initialRecentBroadcasts?: BroadcastSummary[];
  whatsappTemplates?: WhatsappTemplateItem[];
  onLogRecorded: (log: any) => void;
}

const GREETING_PRESETS = [
  {
    key: 'warm_wishes',
    label: 'General Wellness',
    title: 'Hospital Warm Wishes',
    message:
      'Warm greetings from *Guru Hospital*, {patient_name}! Wishing you and your family good health, happiness, and speedy well-being. For any follow-up assistance, feel free to contact our reception.',
  },
  {
    key: 'festival',
    label: 'Festival Greetings',
    title: 'Festival Wishes to Patients',
    message:
      'Happy Festive Wishes from *Guru Hospital* to you and your loved ones, {patient_name}! May this auspicious season bring peace, joy, and blessed health to your entire family.',
  },
  {
    key: 'new_year',
    label: 'New Year Wishes',
    title: 'New Year Patient Greetings',
    message:
      'Warm New Year wishes from *Guru Hospital*, {patient_name}! Thank you for trusting our care team. Wishing you a healthy, joyful, and prosperous year ahead.',
  },
  {
    key: 'maternal',
    label: 'Maternal & Baby Care',
    title: 'Maternal & Baby Wellness Greeting',
    message:
      'Warm regards from *Guru Hospital*, {patient_name}! We hope you and your little one are keeping healthy and well. Do keep up with your routine immunization and wellness visits.',
  },
];

const SCOPE_LABELS: Record<string, string> = {
  all: 'All Unique Patients (Entire Registry)',
  current_month: 'This Month Admissions',
  discharged: 'Discharged Patients',
  inpatients: 'Current Inpatients Only',
  custom_dates: 'Custom Admission Date Range',
};

const WORKFLOW_OPTIONS = [
  { value: 'all', label: 'All Clinical Workflows' },
  { value: 'delivery', label: 'Delivery / Obstetric' },
  { value: 'other', label: 'Surgical / Operative' },
  { value: 'medical', label: 'Medical Case' },
  { value: 'observation', label: 'Observation' },
];

function renderSamplePreview(template: string, sample?: AudienceSampleRow): string {
  return renderWhatsappTemplateBody(template, {
    patient_name: sample?.patient_name || 'MRS. LAKSHMI DEVI',
    uhid: sample?.uhid || 'UHID-2026-001',
    ip_no: sample?.ip_no || '2026/001',
    consultant: sample?.consultant || 'DR. K. AMBIKA JAYAPRAKASH M.S (O&G)',
  });
}

function formatDurationEstimate(count: number, delayMs: number): string {
  const totalSec = Math.max(0, Math.round((count * delayMs) / 1000));
  if (totalSec < 60) return `~${totalSec} sec`;
  const mins = Math.floor(totalSec / 60);
  const secs = totalSec % 60;
  return secs > 0 ? `~${mins}m ${secs}s` : `~${mins}m`;
}

export default function WhatsappBulkGreetingsTab({
  isConnected,
  consultants,
  initialActiveBroadcast = null,
  initialRecentBroadcasts = [],
  whatsappTemplates = [],
  onLogRecorded,
}: Props) {
  const [scope, setScope] = useState<string>('all');
  const [workflow, setWorkflow] = useState<string>('all');
  const [consultant, setConsultant] = useState<string>('');
  const [fromDate, setFromDate] = useState<string>('');
  const [toDate, setToDate] = useState<string>('');
  const [delayMs, setDelayMs] = useState<number>(2500);

  const [title, setTitle] = useState<string>(GREETING_PRESETS[0].title);
  const [messageText, setMessageText] = useState<string>(GREETING_PRESETS[0].message);
  const [attachmentFile, setAttachmentFile] = useState<File | null>(null);

  const [preview, setPreview] = useState<AudiencePreview>({
    total_matched: 0,
    unique_count: 0,
    invalid_skipped: 0,
    duplicates_merged: 0,
    sample: [],
  });
  const [loadingPreview, setLoadingPreview] = useState(false);
  const [showSampleList, setShowSampleList] = useState(false);
  const [confirmOpen, setConfirmOpen] = useState(false);

  const [starting, setStarting] = useState(false);
  const [actionError, setActionError] = useState<string | null>(null);
  const [actionNotice, setActionNotice] = useState<string | null>(null);

  const [activeBroadcast, setActiveBroadcast] = useState<BroadcastSummary | null>(initialActiveBroadcast);
  const [recentBroadcasts, setRecentBroadcasts] = useState<BroadcastSummary[]>(initialRecentBroadcasts);
  const [lastTick, setLastTick] = useState<LastTickInfo | null>(null);

  const fileInputRef = useRef<HTMLInputElement | null>(null);
  const textAreaRef = useRef<HTMLTextAreaElement | null>(null);
  const tickInFlightRef = useRef(false);

  useEffect(() => {
    if (initialActiveBroadcast) {
      setActiveBroadcast(initialActiveBroadcast);
    }
  }, [initialActiveBroadcast]);

  useEffect(() => {
    setRecentBroadcasts(initialRecentBroadcasts);
  }, [initialRecentBroadcasts]);

  const upsertRecent = (b: BroadcastSummary) => {
    setRecentBroadcasts((prev) => [b, ...prev.filter((item) => item.id !== b.id)].slice(0, 10));
  };

  // Refresh recipient count preview whenever audience filters change
  useEffect(() => {
    let cancelled = false;
    const params = new URLSearchParams({ scope, workflow });
    if (consultant) params.set('consultant', consultant);
    if (scope === 'custom_dates') {
      if (fromDate) params.set('from_date', fromDate);
      if (toDate) params.set('to_date', toDate);
    }

    const fetchPreview = async () => {
      setLoadingPreview(true);
      try {
        const res = await fetch(`/whatsapp/broadcast/preview?${params.toString()}`, {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin',
        });
        const data = await res.json().catch(() => null);
        if (!cancelled && res.ok && data?.ok) {
          setPreview({
            total_matched: data.total_matched || 0,
            unique_count: data.unique_count || 0,
            invalid_skipped: data.invalid_skipped || 0,
            duplicates_merged: data.duplicates_merged || 0,
            sample: Array.isArray(data.sample) ? data.sample : [],
          });
        }
      } finally {
        if (!cancelled) setLoadingPreview(false);
      }
    };

    const timer = window.setTimeout(fetchPreview, 180);
    return () => {
      cancelled = true;
      window.clearTimeout(timer);
    };
  }, [scope, workflow, consultant, fromDate, toDate]);

  // Paced 1-by-1 dispatch loop while a campaign is running
  useEffect(() => {
    if (!activeBroadcast || activeBroadcast.status !== 'running') return;

    let cancelled = false;
    const delay = Math.max(2000, activeBroadcast.delay_ms || 2500);

    const timer = window.setTimeout(async () => {
      if (cancelled || tickInFlightRef.current) return;
      tickInFlightRef.current = true;
      try {
        const res = await fetch(`/whatsapp/broadcast/${activeBroadcast.id}/next`, {
          method: 'POST',
          headers: readCsrfHeaders(true),
          credentials: 'same-origin',
        });
        const data = await res.json().catch(() => null);
        if (cancelled || !data) return;

        if (data.broadcast) {
          setActiveBroadcast(data.broadcast);
          upsertRecent(data.broadcast);
        }
        if (data.log) {
          onLogRecorded(data.log);
        }
        if (data.last_recipient) {
          setLastTick(data.last_recipient);
        }

        if (!res.ok) {
          setActionError(
            data.message || 'Broadcast paused automatically because WhatsApp QR session disconnected.'
          );
        } else if (data.done && data.broadcast) {
          setActionNotice(
            `Bulk greeting "${data.broadcast.title}" finished: ${data.broadcast.sent_count} sent, ${data.broadcast.failed_count} failed.`
          );
        }
      } catch {
        if (!cancelled) {
          setActionError('Network interruption during broadcast. Click Resume to continue cleanly.');
          setActiveBroadcast((prev) => (prev ? { ...prev, status: 'paused' } : prev));
        }
      } finally {
        tickInFlightRef.current = false;
      }
    }, delay);

    return () => {
      cancelled = true;
      window.clearTimeout(timer);
    };
  }, [
    activeBroadcast?.id,
    activeBroadcast?.status,
    activeBroadcast?.sent_count,
    activeBroadcast?.failed_count,
    activeBroadcast?.skipped_count,
  ]);

  const insertMergeTag = (tag: string) => {
    const el = textAreaRef.current;
    if (!el) {
      setMessageText((prev) => (prev ? `${prev} ${tag}` : tag));
      return;
    }
    const start = el.selectionStart ?? messageText.length;
    const end = el.selectionEnd ?? messageText.length;
    const next = messageText.slice(0, start) + tag + messageText.slice(end);
    setMessageText(next);
    window.requestAnimationFrame(() => {
      el.focus();
      el.setSelectionRange(start + tag.length, start + tag.length);
    });
  };

  const handleConfirmStart = async () => {
    setStarting(true);
    setActionError(null);
    setActionNotice(null);
    setLastTick(null);

    try {
      const form = new FormData();
      form.append('title', title.trim() || 'Patient Greeting');
      form.append('scope', scope);
      form.append('workflow', workflow);
      if (consultant) form.append('consultant', consultant);
      if (scope === 'custom_dates') {
        if (fromDate) form.append('from_date', fromDate);
        if (toDate) form.append('to_date', toDate);
      }
      form.append('message_text', messageText);
      form.append('delay_ms', String(delayMs));
      if (attachmentFile) {
        form.append('attachment', attachmentFile);
      }

      const res = await fetch('/whatsapp/broadcast/start', {
        method: 'POST',
        headers: readCsrfHeaders(false),
        credentials: 'same-origin',
        body: form,
      });

      const data = await res.json().catch(() => null);
      if (!res.ok || !data?.broadcast) {
        const firstErr =
          data?.errors && typeof data.errors === 'object'
            ? Object.values(data.errors).flat().join(' ')
            : data?.message;
        setActionError(firstErr || 'Could not start bulk greeting campaign.');
        setConfirmOpen(false);
        return;
      }

      setActiveBroadcast(data.broadcast);
      upsertRecent(data.broadcast);
      setConfirmOpen(false);
      setActionNotice(
        `Broadcast started for ${data.broadcast.total_recipients} unique patients (safe paced delivery enabled).`
      );
    } catch {
      setActionError('Network error while starting bulk greeting broadcast.');
      setConfirmOpen(false);
    } finally {
      setStarting(false);
    }
  };

  const handleLifecycleAction = async (action: 'pause' | 'resume' | 'cancel') => {
    if (!activeBroadcast) return;
    setActionError(null);
    try {
      const res = await fetch(`/whatsapp/broadcast/${activeBroadcast.id}/${action}`, {
        method: 'POST',
        headers: readCsrfHeaders(true),
        credentials: 'same-origin',
      });
      const data = await res.json().catch(() => null);
      if (res.ok && data?.broadcast) {
        setActiveBroadcast(data.broadcast);
        upsertRecent(data.broadcast);
        if (action === 'cancel') {
          setActionNotice('Broadcast stopped. Remaining pending patients were skipped cleanly.');
        }
      }
    } catch {
      setActionError(`Could not ${action} broadcast right now.`);
    }
  };

  const renderedPreview = useMemo(
    () => renderSamplePreview(messageText, preview.sample[0]),
    [messageText, preview.sample]
  );

  const isRunningOrPaused =
    activeBroadcast && (activeBroadcast.status === 'running' || activeBroadcast.status === 'paused');

  const progressPercent = activeBroadcast && activeBroadcast.total_recipients > 0
    ? Math.min(
        100,
        Math.round(
          ((activeBroadcast.sent_count + activeBroadcast.failed_count + activeBroadcast.skipped_count) /
            activeBroadcast.total_recipients) *
            100
        )
      )
    : 0;

  return (
    <div className="d-flex flex-column gap-3">
      {/* Alerts */}
      {actionError && (
        <div className="alert alert-danger py-2 px-3 small mb-0 d-flex justify-content-between align-items-center gap-2">
          <div>
            <i className="bi bi-exclamation-triangle-fill me-2"></i>
            {actionError}
          </div>
          <button
            type="button"
            className="btn-close btn-sm"
            onClick={() => setActionError(null)}
            aria-label="Close"
          />
        </div>
      )}

      {actionNotice && (
        <div className="alert alert-success py-2 px-3 small mb-0 d-flex justify-content-between align-items-center gap-2">
          <div>
            <i className="bi bi-check-circle-fill me-2"></i>
            {actionNotice}
          </div>
          <button
            type="button"
            className="btn-close btn-sm"
            onClick={() => setActionNotice(null)}
            aria-label="Close"
          />
        </div>
      )}

      {/* Active Campaign Live Progress Card */}
      {activeBroadcast && (
        <div className="bg-white rounded-3 border shadow-sm p-3 p-md-4">
          <div className="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
            <div>
              <div className="d-flex align-items-center gap-2 flex-wrap">
                <h6 className="fw-bold text-dark mb-0">{activeBroadcast.title}</h6>
                <span
                  className={`badge border ${
                    activeBroadcast.status === 'running'
                      ? 'bg-success-subtle text-success border-success-subtle'
                      : activeBroadcast.status === 'paused'
                      ? 'bg-warning-subtle text-warning-emphasis border-warning-subtle'
                      : activeBroadcast.status === 'completed'
                      ? 'bg-primary-subtle text-primary border-primary-subtle'
                      : 'bg-secondary-subtle text-secondary border-secondary-subtle'
                  }`}
                >
                  {activeBroadcast.status.toUpperCase()}
                </span>
                {activeBroadcast.attachment_name && (
                  <span className="badge bg-light text-dark border">
                    <i className="bi bi-paperclip me-1"></i>
                    {activeBroadcast.attachment_name}
                  </span>
                )}
              </div>
              <div className="text-muted small mt-1">
                Safe pace: {(activeBroadcast.delay_ms / 1000).toFixed(1)}s/message &bull; Keep this page open while
                sending (pausing keeps your exact place cleanly).
              </div>
            </div>

            {isRunningOrPaused && (
              <div className="d-flex flex-wrap gap-2">
                {activeBroadcast.status === 'running' ? (
                  <button
                    type="button"
                    onClick={() => handleLifecycleAction('pause')}
                    className="btn btn-outline-warning btn-sm fw-semibold"
                  >
                    <i className="bi bi-pause-fill me-1"></i> Pause
                  </button>
                ) : (
                  <button
                    type="button"
                    disabled={!isConnected}
                    onClick={() => handleLifecycleAction('resume')}
                    className="btn btn-success btn-sm fw-semibold"
                  >
                    <i className="bi bi-play-fill me-1"></i> Resume Broadcast
                  </button>
                )}
                <button
                  type="button"
                  onClick={() => handleLifecycleAction('cancel')}
                  className="btn btn-outline-danger btn-sm fw-semibold"
                >
                  <i className="bi bi-stop-fill me-1"></i> Stop
                </button>
              </div>
            )}
          </div>

          <div className="progress mb-2" style={{ height: '14px' }}>
            <div
              className={`progress-bar ${
                activeBroadcast.status === 'running'
                  ? 'progress-bar-striped progress-bar-animated bg-success'
                  : activeBroadcast.status === 'paused'
                  ? 'bg-warning'
                  : 'bg-primary'
              }`}
              role="progressbar"
              style={{ width: `${progressPercent}%` }}
            >
              {progressPercent}%
            </div>
          </div>

          <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 small">
            <div className="d-flex flex-wrap gap-3">
              <span className="text-success fw-semibold">
                <i className="bi bi-check2-circle me-1"></i>Sent: {activeBroadcast.sent_count}
              </span>
              <span className="text-danger fw-semibold">
                <i className="bi bi-x-circle me-1"></i>Failed: {activeBroadcast.failed_count}
              </span>
              <span className="text-secondary fw-semibold">
                <i className="bi bi-hourglass-split me-1"></i>Remaining: {activeBroadcast.pending_count}
              </span>
              <span className="text-muted">Total Unique: {activeBroadcast.total_recipients}</span>
            </div>

            {lastTick && (
              <div className="text-muted" style={{ overflowWrap: 'anywhere' }}>
                Last:{' '}
                <strong className={lastTick.status === 'sent' ? 'text-success' : 'text-danger'}>
                  {lastTick.patient_name}
                </strong>{' '}
                ({formatWhatsAppPhoneDisplay(lastTick.phone_normalized)}) — {lastTick.status}
              </div>
            )}
          </div>

          {activeBroadcast.last_error && (
            <div className="alert alert-warning py-2 px-3 small mt-2 mb-0">
              <i className="bi bi-info-circle me-1"></i> {activeBroadcast.last_error}
            </div>
          )}
        </div>
      )}

      {/* Builder Card */}
      <div className="bg-white rounded-3 border shadow-sm p-3 p-md-4">
        <div className="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
          <div>
            <h5 className="fw-bold text-dark mb-1">
              <i className="bi bi-megaphone text-success me-2"></i>
              One-Click Bulk Patient Greetings (Admin Only)
            </h5>
            <p className="text-muted small mb-0">
              Automatically deduplicates repeat mobile numbers across UHIDs and sends personalized wishes with
              anti-ban rate pacing.
            </p>
          </div>
          {!isConnected && (
            <span className="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle py-2 px-3">
              <i className="bi bi-qr-code me-1"></i> Connect WhatsApp QR Above First
            </span>
          )}
        </div>

        {/* Audience Filters */}
        <div className="p-3 bg-light rounded-3 border mb-3">
          <div className="row g-2 align-items-end">
            <div className="col-12 col-md-4 col-lg-3">
              <label className="form-label small fw-semibold mb-1">Patient Audience Scope</label>
              <select className="form-select form-select-sm" value={scope} onChange={(e) => setScope(e.target.value)}>
                {Object.entries(SCOPE_LABELS).map(([val, label]) => (
                  <option key={val} value={val}>
                    {label}
                  </option>
                ))}
              </select>
            </div>

            <div className="col-6 col-md-4 col-lg-3">
              <label className="form-label small fw-semibold mb-1">Clinical Workflow</label>
              <select
                className="form-select form-select-sm"
                value={workflow}
                onChange={(e) => setWorkflow(e.target.value)}
              >
                {WORKFLOW_OPTIONS.map((opt) => (
                  <option key={opt.value} value={opt.value}>
                    {opt.label}
                  </option>
                ))}
              </select>
            </div>

            <div className="col-6 col-md-4 col-lg-3">
              <label className="form-label small fw-semibold mb-1">Consultant / Doctor</label>
              <select
                className="form-select form-select-sm"
                value={consultant}
                onChange={(e) => setConsultant(e.target.value)}
              >
                <option value="">All Consultants</option>
                {consultants.map((doc) => (
                  <option key={doc} value={doc}>
                    {doc}
                  </option>
                ))}
              </select>
            </div>

            <div className="col-12 col-md-6 col-lg-3">
              <label className="form-label small fw-semibold mb-1">Anti-Ban Pacing Speed</label>
              <select
                className="form-select form-select-sm"
                value={String(delayMs)}
                onChange={(e) => setDelayMs(Number(e.target.value))}
              >
                <option value="2500">Safe — 2.5s delay (Recommended)</option>
                <option value="4000">Gentle — 4.0s delay</option>
                <option value="6000">Extra Safe — 6.0s delay</option>
              </select>
            </div>

            {scope === 'custom_dates' && (
              <>
                <div className="col-6 col-md-3">
                  <label className="form-label small fw-semibold mb-1">From Admission Date</label>
                  <input
                    type="date"
                    className="form-control form-control-sm"
                    value={fromDate}
                    onChange={(e) => setFromDate(e.target.value)}
                  />
                </div>
                <div className="col-6 col-md-3">
                  <label className="form-label small fw-semibold mb-1">To Admission Date</label>
                  <input
                    type="date"
                    className="form-control form-control-sm"
                    value={toDate}
                    onChange={(e) => setToDate(e.target.value)}
                  />
                </div>
              </>
            )}
          </div>

          {/* Deduplication Summary Pill Strip */}
          <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3 pt-2 border-top small">
            <div className="d-flex flex-wrap align-items-center gap-2">
              <span className="badge bg-success text-white px-2 py-1">
                {loadingPreview ? 'Counting...' : `${preview.unique_count} Unique Valid Numbers`}
              </span>
              <span className="badge bg-white text-dark border px-2 py-1">
                {preview.duplicates_merged} Duplicates Merged
              </span>
              <span className="badge bg-white text-muted border px-2 py-1">
                {preview.invalid_skipped} Missing / Invalid Skipped
              </span>
              {preview.unique_count > 0 && (
                <span className="text-muted">
                  Est. total duration: <strong>{formatDurationEstimate(preview.unique_count, delayMs)}</strong>
                </span>
              )}
            </div>

            {preview.sample.length > 0 && (
              <button
                type="button"
                className="btn btn-link btn-sm p-0 text-decoration-none fw-semibold"
                onClick={() => setShowSampleList((v) => !v)}
              >
                {showSampleList ? 'Hide Recipient Preview' : `Preview First ${preview.sample.length} Patients`}
              </button>
            )}
          </div>

          {showSampleList && preview.sample.length > 0 && (
            <div className="table-responsive mt-2 bg-white border rounded-2">
              <table className="table table-sm mb-0" style={{ fontSize: '0.78rem' }}>
                <thead className="table-light">
                  <tr>
                    <th>Patient Name</th>
                    <th>UHID / IP</th>
                    <th>Consultant</th>
                    <th>WhatsApp Mobile</th>
                  </tr>
                </thead>
                <tbody>
                  {preview.sample.map((row) => (
                    <tr key={`${row.admission_id}-${row.phone_normalized}`}>
                      <td className="fw-semibold">{row.patient_name}</td>
                      <td>
                        {row.uhid} {row.ip_no ? `• ${row.ip_no}` : ''}
                      </td>
                      <td>{row.consultant || '—'}</td>
                      <td className="font-monospace text-success">
                        {formatWhatsAppPhoneDisplay(row.phone_normalized)}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>

        {/* Presets & Message Editor */}
        <div className="row g-3">
          <div className="col-12 col-lg-7">
            <div className="mb-2">
              <label className="form-label small fw-semibold mb-1">Greeting Template Presets</label>
              <div className="d-flex flex-wrap gap-2">
                {GREETING_PRESETS.map((preset) => (
                  <button
                    key={preset.key}
                    type="button"
                    className="btn btn-sm btn-outline-success py-1 px-2"
                    style={{ fontSize: '0.78rem' }}
                    onClick={() => {
                      setTitle(preset.title);
                      setMessageText(preset.message);
                    }}
                  >
                    {preset.label}
                  </button>
                ))}
                {whatsappTemplates
                  .filter((t) => t.category === 'greeting' || t.category === 'custom')
                  .map((tpl) => (
                    <button
                      key={`saved-${tpl.id}`}
                      type="button"
                      className="btn btn-sm btn-outline-primary py-1 px-2"
                      style={{ fontSize: '0.78rem' }}
                      title={tpl.description || tpl.name}
                      onClick={() => {
                        setTitle(tpl.name);
                        setMessageText(tpl.body);
                      }}
                    >
                      <i className="bi bi-bookmark-star me-1"></i>
                      {tpl.name}
                    </button>
                  ))}
              </div>
            </div>

            <div className="mb-2">
              <label className="form-label small fw-semibold mb-1">Campaign Name *</label>
              <input
                type="text"
                className="form-control form-control-sm"
                maxLength={120}
                value={title}
                onChange={(e) => setTitle(e.target.value)}
                placeholder="e.g. Pongal Wishes 2026"
              />
            </div>

            <div className="mb-2">
              <div className="d-flex flex-wrap justify-content-between align-items-center gap-1 mb-1">
                <label className="form-label small fw-semibold mb-0">Personalized Greeting Message *</label>
                <div className="d-flex flex-wrap gap-1">
                  {['{patient_name}', '{uhid}', '{doctor}'].map((tag) => (
                    <button
                      key={tag}
                      type="button"
                      className="btn btn-xs btn-light border py-0 px-2"
                      style={{ fontSize: '0.72rem' }}
                      onClick={() => insertMergeTag(tag)}
                    >
                      +{tag}
                    </button>
                  ))}
                </div>
              </div>
              <textarea
                ref={textAreaRef}
                className="form-control form-control-sm"
                rows={4}
                maxLength={4000}
                value={messageText}
                onChange={(e) => setMessageText(e.target.value)}
                placeholder="Write a warm hospital greeting using {patient_name}..."
              />
            </div>

            <div>
              <label className="form-label small fw-semibold mb-1">
                Optional Greeting Card Image / PDF (.jpg, .png, .webp, .pdf)
              </label>
              <div className="d-flex gap-2 align-items-center">
                <input
                  ref={fileInputRef}
                  type="file"
                  className="form-control form-control-sm"
                  accept=".jpg,.jpeg,.png,.webp,.pdf"
                  onChange={(e) => setAttachmentFile(e.target.files?.[0] || null)}
                />
                {attachmentFile && (
                  <button
                    type="button"
                    className="btn btn-outline-danger btn-sm"
                    onClick={() => {
                      setAttachmentFile(null);
                      if (fileInputRef.current) fileInputRef.current.value = '';
                    }}
                  >
                    Clear
                  </button>
                )}
              </div>
            </div>
          </div>

          {/* Right Live Preview & Single-Click Launch */}
          <div className="col-12 col-lg-5 d-flex flex-column justify-content-between gap-3">
            <div className="p-3 rounded-3 border bg-light flex-grow-1">
              <div className="small fw-bold text-dark mb-2">
                <i className="bi bi-whatsapp text-success me-1"></i>
                Live Sample for Recipient #1
              </div>
              <div
                className="rounded-3 p-3 shadow-sm small"
                style={{
                  backgroundColor: '#dcfce7',
                  border: '1px solid #bbf7d0',
                  whiteSpace: 'pre-wrap',
                  overflowWrap: 'anywhere',
                  color: '#0f172a',
                }}
              >
                {attachmentFile && (
                  <div className="fw-semibold text-success mb-1 text-break">
                    <i className="bi bi-image me-1"></i> {attachmentFile.name}
                  </div>
                )}
                {renderedPreview || 'Enter a greeting message to preview.'}
              </div>
              <div className="text-muted mt-2" style={{ fontSize: '0.73rem' }}>
                Sample target:{' '}
                <strong>{preview.sample[0]?.patient_name || 'Sample Patient'}</strong>
                {preview.sample[0] ? ` (${formatWhatsAppPhoneDisplay(preview.sample[0].phone_normalized)})` : ''}
              </div>
            </div>

            <button
              type="button"
              disabled={
                !isConnected ||
                Boolean(isRunningOrPaused) ||
                preview.unique_count === 0 ||
                !messageText.trim() ||
                !title.trim()
              }
              onClick={() => setConfirmOpen(true)}
              className="btn btn-success w-100 py-2 fw-bold shadow-sm d-flex align-items-center justify-content-center gap-2"
            >
              <i className="bi bi-send-check-fill"></i>
              <span>
                {isRunningOrPaused
                  ? 'Broadcast In Progress Above...'
                  : `Send Greeting to ${preview.unique_count} Patient${preview.unique_count === 1 ? '' : 's'}`}
              </span>
            </button>
          </div>
        </div>
      </div>

      {/* Recent Bulk Campaigns History */}
      <div className="bg-white rounded-3 border shadow-sm overflow-hidden">
        <div className="p-3 border-bottom">
          <h6 className="fw-bold text-dark mb-0">Recent Bulk Greeting Campaigns</h6>
        </div>
        <div className="table-responsive">
          <table className="table table-hover align-middle mb-0" style={{ fontSize: '0.84rem' }}>
            <thead className="table-light text-muted small text-uppercase">
              <tr>
                <th>Campaign</th>
                <th>Audience</th>
                <th>Results</th>
                <th>Status</th>
                <th>Started</th>
              </tr>
            </thead>
            <tbody>
              {recentBroadcasts.length === 0 ? (
                <tr>
                  <td colSpan={5} className="text-center py-4 text-muted">
                    No bulk patient greeting broadcasts sent yet.
                  </td>
                </tr>
              ) : (
                recentBroadcasts.map((b) => (
                  <tr key={b.id}>
                    <td>
                      <div className="fw-semibold text-dark">{b.title}</div>
                      {b.attachment_name && (
                        <div className="small text-primary">
                          <i className="bi bi-paperclip"></i> {b.attachment_name}
                        </div>
                      )}
                    </td>
                    <td>
                      <div>{SCOPE_LABELS[b.scope] || b.scope}</div>
                      <div className="small text-muted">{b.total_recipients} unique patients</div>
                    </td>
                    <td>
                      <span className="text-success fw-semibold">{b.sent_count} sent</span>
                      {b.failed_count > 0 && <span className="text-danger ms-2">{b.failed_count} failed</span>}
                      {b.skipped_count > 0 && <span className="text-muted ms-2">{b.skipped_count} skipped</span>}
                    </td>
                    <td>
                      <span className="badge bg-light text-dark border text-uppercase">{b.status}</span>
                    </td>
                    <td className="small text-muted">
                      {b.sender_name} &bull; {b.started_at ? formatDateTime(b.started_at) : '—'}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* Confirmation Modal */}
      {confirmOpen && (
        <div
          className="modal d-block"
          tabIndex={-1}
          role="dialog"
          style={{ backgroundColor: 'rgba(15, 23, 42, 0.55)', zIndex: 1060 }}
        >
          <div className="modal-dialog modal-dialog-centered">
            <div className="modal-content border-0 shadow-lg" style={{ borderRadius: '14px' }}>
              <div className="modal-header border-0 pb-0">
                <h5 className="modal-title fw-bold text-dark">
                  <i className="bi bi-megaphone-fill text-success me-2"></i>
                  Confirm Bulk Greeting Broadcast
                </h5>
                <button
                  type="button"
                  className="btn-close"
                  onClick={() => !starting && setConfirmOpen(false)}
                  aria-label="Close"
                />
              </div>
              <div className="modal-body">
                <p className="small text-muted mb-3">
                  You are about to send an in-app WhatsApp greeting to{' '}
                  <strong className="text-dark">{preview.unique_count} unique patients</strong> under scope{' '}
                  <strong className="text-dark">{SCOPE_LABELS[scope] || scope}</strong>.
                </p>

                <ul className="list-group list-group-flush small border rounded-3 mb-3">
                  <li className="list-group-item d-flex justify-content-between">
                    <span className="text-muted">Campaign Title</span>
                    <strong>{title}</strong>
                  </li>
                  <li className="list-group-item d-flex justify-content-between">
                    <span className="text-muted">Duplicates Merged</span>
                    <span>{preview.duplicates_merged}</span>
                  </li>
                  <li className="list-group-item d-flex justify-content-between">
                    <span className="text-muted">Safe Anti-Ban Pacing</span>
                    <span>
                      {(delayMs / 1000).toFixed(1)}s / message ({formatDurationEstimate(preview.unique_count, delayMs)})
                    </span>
                  </li>
                  {attachmentFile && (
                    <li className="list-group-item d-flex justify-content-between">
                      <span className="text-muted">Attached Card</span>
                      <span className="text-break ms-2">{attachmentFile.name}</span>
                    </li>
                  )}
                </ul>

                <div className="p-2 bg-light rounded-3 border small" style={{ whiteSpace: 'pre-wrap' }}>
                  {renderedPreview}
                </div>
              </div>
              <div className="modal-footer border-0 pt-0">
                <button
                  type="button"
                  className="btn btn-sm btn-light border"
                  disabled={starting}
                  onClick={() => setConfirmOpen(false)}
                >
                  Cancel
                </button>
                <button
                  type="button"
                  className="btn btn-sm btn-success fw-semibold px-3"
                  disabled={starting}
                  onClick={handleConfirmStart}
                >
                  {starting ? (
                    <>
                      <span className="spinner-border spinner-border-sm me-2" role="status" />
                      Starting...
                    </>
                  ) : (
                    <>
                      <i className="bi bi-whatsapp me-1"></i>
                      Confirm &amp; Start Broadcast
                    </>
                  )}
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
