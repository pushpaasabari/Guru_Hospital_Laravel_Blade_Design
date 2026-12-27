import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import Pagination from '../../Components/Pagination';
import WhatsappBulkGreetingsTab, {
  BroadcastSummary,
  TomorrowRemindersPreviewData,
  WhatsappReminderSettingsData,
} from '../../Components/WhatsappBulkGreetingsTab';
import WhatsappFormattedText from '../../Components/WhatsappFormattedText';
import { formatDate, formatDateTime } from '../../utils/dateFormatter';
import { buildDischargeIntimationMessage } from '../../utils/dischargeIntimation';
import { getPatientNameInitial, isSafeUrl } from '../../utils/inputNormalizers';
import {
  buildFollowUpReminderMessage,
  formatWhatsAppPhoneDisplay,
  normalizeWhatsAppPhone,
  readCsrfHeaders,
  renderWhatsappTemplateBody,
  sendWhatsAppInApp,
  WhatsappCategory,
  WhatsappTemplateItem,
} from '../../utils/whatsappFormatter';

interface BridgeStatus {
  ok: boolean;
  bridge_running?: boolean;
  status: 'offline' | 'disconnected' | 'connecting' | 'qr' | 'connected' | 'logged_out' | 'error';
  qr_data_url?: string | null;
  connected_user?: {
    id: string;
    name: string;
    phone: string;
  } | null;
  last_error?: string | null;
  chats_count?: number;
}

interface LogItem {
  id: number;
  admission_id?: number | null;
  patient_name: string;
  uhid?: string | null;
  ip_no?: string | null;
  phone_raw: string;
  phone_normalized: string;
  category: WhatsappCategory;
  message_text: string;
  source?: string | null;
  delivery_mode?: string;
  status?: string;
  attachment_name?: string | null;
  attachment_mime?: string | null;
  attachment_is_image?: boolean;
  attachment_url?: string | null;
  error_message?: string | null;
  sender_name: string;
  launched_at?: string | null;
}

interface PatientOption {
  id: number;
  patient_name: string;
  uhid: string;
  ip_no: string;
  age?: string | null;
  sex?: string | null;
  attender_name?: string | null;
  attender_relation?: string | null;
  address?: string | null;
  address_line1?: string | null;
  address_line2?: string | null;
  address_line3?: string | null;
  contact?: string | null;
  picme_no?: string | null;
  vhn_name?: string | null;
  phc?: string | null;
  diagnosis?: string | null;
  findings?: string | null;
  procedure_done?: string | null;
  procedure_name?: string | null;
  discharge_condition?: string | null;
  consultant?: string | null;
  follow_up?: string | null;
  suture_removal_date?: string | null;
  stent_removal_date?: string | null;
  phone_normalized?: string;
  sent_count?: number;
  last_sent_at?: string | null;
}

interface Props {
  logs: {
    data: LogItem[];
    links: Array<{ url: string | null; label: string; active: boolean }>;
    total: number;
  };
  metrics: {
    total_sent: number;
    sent_today: number;
    discharge_intimations: number;
    follow_up_reminders: number;
    greetings_sent?: number;
    custom_messages: number;
  };
  filters: {
    search: string;
    category: string;
  };
  recentPatients: PatientOption[];
  prefillAdmissionId?: number | null;
  bridgeStatus: BridgeStatus;
  isAdmin: boolean;
  activeBroadcast?: BroadcastSummary | null;
  recentBroadcasts?: BroadcastSummary[];
  broadcastConsultants?: string[];
  whatsappTemplates?: WhatsappTemplateItem[];
  reminderSettings?: WhatsappReminderSettingsData | null;
  tomorrowRemindersPreview?: TomorrowRemindersPreviewData | null;
  schedulerActive?: boolean;
}

const CATEGORY_BADGE: Record<string, { label: string; badgeClass: string }> = {
  discharge_intimation: {
    label: 'Discharge Intimation',
    badgeClass: 'bg-primary-subtle text-primary border-primary-subtle',
  },
  follow_up_reminder: {
    label: 'Follow-Up Reminder',
    badgeClass: 'bg-success-subtle text-success border-success-subtle',
  },
  greeting: {
    label: 'Bulk Greeting',
    badgeClass: 'bg-info-subtle text-info-emphasis border-info-subtle',
  },
  custom: {
    label: 'Custom Message',
    badgeClass: 'bg-secondary-subtle text-secondary border-secondary-subtle',
  },
};

function isImageFileName(name?: string | null): boolean {
  if (!name) return false;
  return /\.(jpe?g|png|webp)$/i.test(name.trim());
}

function getAttachmentIconClass(name?: string | null, isImage?: boolean): string {
  if (isImage || isImageFileName(name)) return 'bi-file-earmark-image';
  if (name && /\.pdf$/i.test(name.trim())) return 'bi-file-earmark-pdf';
  return 'bi-paperclip';
}

export default function Index({
  logs,
  metrics,
  filters,
  recentPatients,
  prefillAdmissionId,
  bridgeStatus: initialBridgeStatus,
  isAdmin,
  activeBroadcast = null,
  recentBroadcasts = [],
  broadcastConsultants = [],
  whatsappTemplates = [],
  reminderSettings = null,
  tomorrowRemindersPreview = null,
  schedulerActive = false,
}: Props) {
  const [bridgeStatus, setBridgeStatus] = useState<BridgeStatus>(initialBridgeStatus);
  const [connectingBridge, setConnectingBridge] = useState(false);
  const [disconnectingBridge, setDisconnectingBridge] = useState(false);

  const [activeTab, setActiveTab] = useState<'inbox' | 'broadcast' | 'logs'>('inbox');
  const [patientsList, setPatientsList] = useState<PatientOption[]>(recentPatients);
  const [patientSearch, setPatientSearch] = useState('');
  const [loadingPatients, setLoadingPatients] = useState(false);
  const [patientMessages, setPatientMessages] = useState<LogItem[]>([]);
  const [loadingMessages, setLoadingMessages] = useState(false);
  const [mobileShowThread, setMobileShowThread] = useState(false);

  const [logRows, setLogRows] = useState<LogItem[]>(logs.data);
  const [liveMetrics, setLiveMetrics] = useState(metrics);
  const [search, setSearch] = useState(filters.search || '');
  const [categoryFilter, setCategoryFilter] = useState(filters.category || 'all');

  const [selectedAdmissionId, setSelectedAdmissionId] = useState<string>(
    prefillAdmissionId ? String(prefillAdmissionId) : ''
  );
  const [recipientName, setRecipientName] = useState('');
  const [phone, setPhone] = useState('');
  const [category, setCategory] = useState<WhatsappCategory>('discharge_intimation');
  const [selectedTemplateKey, setSelectedTemplateKey] = useState<string>('discharge_intimation');
  const [attachPdf, setAttachPdf] = useState<'' | 'discharge-summary' | 'pack'>('');
  const [attachmentFile, setAttachmentFile] = useState<File | null>(null);
  const [messageText, setMessageText] = useState('');
  const [sending, setSending] = useState(false);
  const [sendError, setSendError] = useState<string | null>(null);
  const [sendNotice, setSendNotice] = useState<string | null>(null);
  const [lightboxImage, setLightboxImage] = useState<{ url: string; name: string } | null>(null);
  const [failedPreviewUrls, setFailedPreviewUrls] = useState<Record<string, boolean>>({});
  const [composerPreviewUrl, setComposerPreviewUrl] = useState<string | null>(null);

  const fileInputRef = useRef<HTMLInputElement | null>(null);
  const threadEndRef = useRef<HTMLDivElement | null>(null);

  useEffect(() => {
    if (!attachmentFile || !/^image\/(jpe?g|png|webp)$/i.test(attachmentFile.type)) {
      setComposerPreviewUrl(null);
      return;
    }
    const url = URL.createObjectURL(attachmentFile);
    setComposerPreviewUrl(url);
    return () => {
      URL.revokeObjectURL(url);
    };
  }, [attachmentFile]);

  useEffect(() => {
    if (!lightboxImage) return;
    const onKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape') setLightboxImage(null);
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [lightboxImage]);

  const markPreviewFailed = (url: string) => {
    setFailedPreviewUrls((prev) => (prev[url] ? prev : { ...prev, [url]: true }));
  };

  useEffect(() => {
    setLogRows(logs.data);
  }, [logs.data]);

  useEffect(() => {
    setLiveMetrics(metrics);
  }, [metrics]);

  useEffect(() => {
    setBridgeStatus(initialBridgeStatus);
  }, [initialBridgeStatus]);

  const recordLogLocally = (savedLog: LogItem) => {
    setLogRows((prev) => [savedLog, ...prev.filter((row) => row.id !== savedLog.id)]);
    if (savedLog.status === 'sent') {
      setLiveMetrics((m) => ({
        ...m,
        total_sent: m.total_sent + 1,
        sent_today: m.sent_today + 1,
        discharge_intimations: m.discharge_intimations + (savedLog.category === 'discharge_intimation' ? 1 : 0),
        follow_up_reminders: m.follow_up_reminders + (savedLog.category === 'follow_up_reminder' ? 1 : 0),
        custom_messages: m.custom_messages + (savedLog.category === 'custom' ? 1 : 0),
      }));
    }
  };

  // Auto-poll QR / connection status while connecting or displaying QR
  useEffect(() => {
    if (bridgeStatus.status !== 'qr' && bridgeStatus.status !== 'connecting') return;

    const timer = window.setInterval(async () => {
      try {
        const res = await fetch('/whatsapp/bridge/status', {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin',
        });
        if (!res.ok) return;
        const data: BridgeStatus = await res.json();
        setBridgeStatus(data);
      } catch {}
    }, 2500);

    return () => window.clearInterval(timer);
  }, [bridgeStatus.status]);

  // Sync live patient directory when initial props refresh
  useEffect(() => {
    if (!patientSearch.trim()) {
      setPatientsList(recentPatients);
    }
  }, [recentPatients]);

  // Live search Hospital Patients list via /whatsapp/patients
  useEffect(() => {
    const q = patientSearch.trim();
    if (!q) {
      setPatientsList(recentPatients);
      return;
    }

    let cancelled = false;
    const timer = window.setTimeout(async () => {
      setLoadingPatients(true);
      try {
        const res = await fetch(`/whatsapp/patients?search=${encodeURIComponent(q)}`, {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin',
        });
        if (!res.ok) return;
        const payload = await res.json();
        if (!cancelled && Array.isArray(payload.patients)) {
          setPatientsList(payload.patients);
        }
      } catch {
      } finally {
        if (!cancelled) setLoadingPatients(false);
      }
    }, 220);

    return () => {
      cancelled = true;
      window.clearTimeout(timer);
    };
  }, [patientSearch, recentPatients]);

  // Fetch hospital-dispatched messages only (never pulls personal WhatsApp chats)
  const loadPatientMessages = async (admId?: string | number | null, targetPhone?: string) => {
    const norm = normalizeWhatsAppPhone(targetPhone || '');
    if (!admId && !norm) {
      setPatientMessages([]);
      return;
    }

    setLoadingMessages(true);
    try {
      const params = new URLSearchParams();
      if (admId) params.set('admission_id', String(admId));
      if (norm) params.set('phone', norm);
      const res = await fetch(`/whatsapp/patient-messages?${params.toString()}`, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
      });
      if (!res.ok) return;
      const payload = await res.json();
      if (Array.isArray(payload.messages)) {
        setPatientMessages(payload.messages);
      }
    } catch {
    } finally {
      setLoadingMessages(false);
    }
  };

  useEffect(() => {
    loadPatientMessages(selectedAdmissionId || null, phone);
  }, [selectedAdmissionId, phone]);

  useEffect(() => {
    threadEndRef.current?.scrollIntoView({ behavior: 'smooth', block: 'end' });
  }, [patientMessages.length, selectedAdmissionId]);

  const applyTemplateFromPatient = (
    patient: PatientOption | undefined,
    templateKey: string,
    explicitCategory?: WhatsappCategory
  ) => {
    if (patient) {
      setRecipientName(patient.patient_name);
      setPhone(patient.contact || '');
    }

    if (templateKey.startsWith('tpl:')) {
      const tplId = Number(templateKey.slice(4));
      const savedTpl = whatsappTemplates.find((t) => t.id === tplId);
      if (savedTpl) {
        setCategory(savedTpl.category);
        setMessageText(renderWhatsappTemplateBody(savedTpl.body, patient));
        return;
      }
    }

    if (!patient) return;
    const nextCat = explicitCategory || category;

    if (nextCat === 'discharge_intimation') {
      setMessageText(buildDischargeIntimationMessage(patient));
    } else if (nextCat === 'follow_up_reminder') {
      const scheduledIso = patient.stent_removal_date || patient.suture_removal_date;
      const typeLabel = patient.stent_removal_date
        ? 'Stent Removal'
        : patient.suture_removal_date
        ? 'Suture Removal'
        : 'Follow-Up Review';

      setMessageText(
        buildFollowUpReminderMessage({
          patient_name: patient.patient_name,
          uhid: patient.uhid,
          ip_no: patient.ip_no,
          type_label: typeLabel,
          scheduled_date_display: scheduledIso ? formatDate(scheduledIso) : undefined,
          doctor_name: patient.consultant,
          procedure_done: patient.procedure_done || patient.procedure_name,
          follow_up: patient.follow_up,
        })
      );
    }
  };

  useEffect(() => {
    if (prefillAdmissionId) {
      const found = recentPatients.find((p) => p.id === prefillAdmissionId);
      if (found) {
        applyTemplateFromPatient(found, 'discharge_intimation', 'discharge_intimation');
      }
    }
  }, [prefillAdmissionId]);

  const handleConnectQr = async () => {
    setConnectingBridge(true);
    setSendError(null);
    try {
      const res = await fetch('/whatsapp/bridge/connect', {
        method: 'POST',
        headers: readCsrfHeaders(true),
        credentials: 'same-origin',
      });
      const data = await res.json().catch(() => null);
      if (data) {
        setBridgeStatus(data);
      }
    } catch {
      setSendError('Could not contact local WhatsApp QR bridge.');
    } finally {
      setConnectingBridge(false);
    }
  };

  const handleDisconnectBridge = async () => {
    setDisconnectingBridge(true);
    try {
      const res = await fetch('/whatsapp/bridge/logout', {
        method: 'POST',
        headers: readCsrfHeaders(true),
        credentials: 'same-origin',
      });
      const data = await res.json().catch(() => null);
      if (data) {
        setBridgeStatus(data);
      }
    } finally {
      setDisconnectingBridge(false);
    }
  };

  const findPatientById = (idStr: string) =>
    patientsList.find((p) => String(p.id) === idStr) ||
    recentPatients.find((p) => String(p.id) === idStr);

  const handlePatientSelect = (idStr: string) => {
    setSelectedAdmissionId(idStr);
    setSendError(null);
    if (!idStr) {
      setAttachPdf('');
      return;
    }
    const patient = findPatientById(idStr);
    applyTemplateFromPatient(patient, selectedTemplateKey, category);
  };

  const handleSelectSidebarPatient = (patient: PatientOption) => {
    setSelectedAdmissionId(String(patient.id));
    applyTemplateFromPatient(patient, selectedTemplateKey, category);
    setMobileShowThread(true);
    setSendError(null);
  };

  const handleTemplateSelect = (nextKey: string) => {
    setSelectedTemplateKey(nextKey);
    setSendError(null);
    const patient = selectedAdmissionId ? findPatientById(selectedAdmissionId) : undefined;
    if (nextKey.startsWith('tpl:')) {
      applyTemplateFromPatient(patient, nextKey);
      return;
    }
    const nextCat = nextKey as WhatsappCategory;
    setCategory(nextCat);
    if (patient && nextCat !== 'custom') {
      applyTemplateFromPatient(patient, nextKey, nextCat);
    }
  };

  const handleSendInPage = async (e: React.FormEvent) => {
    e.preventDefault();
    if (sending) return;

    setSending(true);
    setSendError(null);
    setSendNotice(null);

    const res = await sendWhatsAppInApp({
      phone,
      message: messageText,
      category,
      admissionId: selectedAdmissionId ? Number(selectedAdmissionId) : null,
      patientName: recipientName.trim() || null,
      source: 'whatsapp_hub',
      attachPdf,
      attachmentFile,
    });

    setSending(false);

    if (res.log) {
      recordLogLocally(res.log);
      setPatientMessages((prev) => [...prev.filter((m) => m.id !== res.log.id), res.log]);
    }

    if (!res.ok) {
      setSendError(res.message || 'Unable to send message.');
      return;
    }

    setSendNotice(`Message sent directly to ${formatWhatsAppPhoneDisplay(phone)} via linked WhatsApp!`);
    setMessageText('');
    setAttachPdf('');
    setAttachmentFile(null);
    if (fileInputRef.current) fileInputRef.current.value = '';

    if (selectedAdmissionId) {
      setPatientsList((prev) =>
        prev.map((p) =>
          String(p.id) === selectedAdmissionId ? { ...p, sent_count: (p.sent_count || 0) + 1 } : p
        )
      );
    }

    loadPatientMessages(selectedAdmissionId || null, phone);
  };

  const applyLogFilters = (overrides: { search?: string; category?: string } = {}) => {
    const query: Record<string, string> = {};
    const nextSearch = overrides.search ?? search;
    const nextCat = overrides.category ?? categoryFilter;
    if (nextSearch.trim()) query.search = nextSearch.trim();
    if (nextCat && nextCat !== 'all') query.category = nextCat;

    router.get('/whatsapp', query, { preserveState: true, preserveScroll: true });
  };

  const normalizedDisplay = formatWhatsAppPhoneDisplay(phone);
  const isConnected = bridgeStatus.status === 'connected';
  const selectedPatient = useMemo(
    () => (selectedAdmissionId ? findPatientById(selectedAdmissionId) || null : null),
    [selectedAdmissionId, patientsList, recentPatients]
  );

  return (
    <AppLayout>
      <Head title="WhatsApp Messages" />

      <div className="d-flex flex-column gap-3">
        {/* Header & Live Connection Strip */}
        <div className="d-flex flex-column flex-xl-row justify-content-between align-items-xl-center gap-3">
          <div>
            <h1 className="h4 fw-bold text-dark mb-1">
              <i className="bi bi-whatsapp text-success me-2"></i>
              WhatsApp Messages
            </h1>
            <p className="text-muted small mb-0">
              Link the hospital WhatsApp device once to send discharge summaries, reminders, and greetings.
            </p>
          </div>

          <div className="d-flex flex-wrap align-items-center gap-2 flex-shrink-0">
            {isAdmin && (
              <Link href="/whatsapp-templates" className="btn btn-outline-secondary btn-sm">
                <i className="bi bi-chat-square-text me-1"></i> Manage Templates
              </Link>
            )}
            {isConnected ? (
              <>
                <span className="badge bg-success-subtle text-success border border-success-subtle py-2 px-3">
                  <i className="bi bi-check-circle-fill me-1"></i>
                  Linked: {bridgeStatus.connected_user?.name || 'WhatsApp'}{' '}
                  {bridgeStatus.connected_user?.phone ? `(+${bridgeStatus.connected_user.phone})` : ''}
                </span>
                {isAdmin && (
                  <button
                    type="button"
                    onClick={handleDisconnectBridge}
                    disabled={disconnectingBridge}
                    className="btn btn-outline-danger btn-sm"
                  >
                    {disconnectingBridge ? 'Unlinking...' : 'Unlink Device'}
                  </button>
                )}
              </>
            ) : (
              isAdmin && (
                <button
                  type="button"
                  onClick={handleConnectQr}
                  disabled={connectingBridge}
                  className="btn btn-success btn-sm px-3 fw-semibold"
                >
                  {connectingBridge ? (
                    <>
                      <span className="spinner-border spinner-border-sm me-2" role="status" />
                      Starting QR Session...
                    </>
                  ) : (
                    <>
                      <i className="bi bi-qr-code-scan me-1"></i> Connect / Show WhatsApp QR
                    </>
                  )}
                </button>
              )
            )}
          </div>
        </div>

        {/* KPI Strip */}
        <div className="row g-2 g-md-3">
          <div className="col-6 col-md-3">
            <div className="bg-white rounded-3 border shadow-sm p-3 h-100">
              <div className="text-muted small fw-semibold text-uppercase">Sent Today</div>
              <div className="fs-4 fw-bold text-success mt-1">{liveMetrics.sent_today}</div>
              <div className="text-muted" style={{ fontSize: '0.75rem' }}>Direct WhatsApp dispatches</div>
            </div>
          </div>
          <div className="col-6 col-md-3">
            <div className="bg-white rounded-3 border shadow-sm p-3 h-100">
              <div className="text-muted small fw-semibold text-uppercase">Total Sent</div>
              <div className="fs-4 fw-bold text-dark mt-1">{liveMetrics.total_sent}</div>
              <div className="text-muted" style={{ fontSize: '0.75rem' }}>All logged messages</div>
            </div>
          </div>
          <div className="col-6 col-md-3">
            <div className="bg-white rounded-3 border shadow-sm p-3 h-100">
              <div className="text-muted small fw-semibold text-uppercase">Discharges</div>
              <div className="fs-4 fw-bold text-primary mt-1">{liveMetrics.discharge_intimations}</div>
              <div className="text-muted" style={{ fontSize: '0.75rem' }}>Intimations &amp; PDFs</div>
            </div>
          </div>
          <div className="col-6 col-md-3">
            <div className="bg-white rounded-3 border shadow-sm p-3 h-100">
              <div className="text-muted small fw-semibold text-uppercase">Follow-Ups</div>
              <div className="fs-4 fw-bold text-dark mt-1">{liveMetrics.follow_up_reminders}</div>
              <div className="text-muted" style={{ fontSize: '0.75rem' }}>Schedule reminders</div>
            </div>
          </div>
        </div>

        {/* Live QR Pairing Card (shown directly inside page until linked) */}
        {!isConnected && (
          <div className="bg-white rounded-3 border shadow-sm p-3 p-md-4">
            <div className="row g-3 align-items-center">
              <div className="col-md-auto text-center">
                {bridgeStatus.status === 'qr' && isSafeUrl(bridgeStatus.qr_data_url, { allowDataImage: true }) ? (
                  <div className="p-2 bg-white border rounded-3 d-inline-block shadow-sm">
                    <img
                      src={bridgeStatus.qr_data_url!}
                      alt="Scan WhatsApp QR Code"
                      style={{ width: 220, height: 220 }}
                    />
                  </div>
                ) : (
                  <div
                    className="rounded-3 border bg-light d-flex flex-column align-items-center justify-content-center mx-auto"
                    style={{ width: 220, height: 220 }}
                  >
                    <i className="bi bi-qr-code fs-1 text-success opacity-75 mb-2"></i>
                    <span className="small text-muted px-3">
                      {bridgeStatus.status === 'connecting'
                        ? 'Generating live QR code...'
                        : 'QR code ready on Connect'}
                    </span>
                  </div>
                )}
              </div>

              <div className="col-md">
                <h5 className="fw-bold text-dark mb-2">
                  Link Hospital WhatsApp Device (In-Page)
                </h5>
                <ol className="text-muted small ps-3 mb-3 d-flex flex-column gap-1">
                  <li>Open <strong>WhatsApp</strong> on your hospital mobile phone.</li>
                  <li>Go to <strong>Menu (⋮) &rarr; Linked Devices &rarr; Link a Device</strong>.</li>
                  <li>
                    {isAdmin ? (
                      <>Click <strong>Connect / Show WhatsApp QR</strong> and scan the QR image shown on the left.</>
                    ) : (
                      <>Ask your Administrator to scan the QR code here once to activate hospital-wide sending.</>
                    )}
                  </li>
                </ol>

                {bridgeStatus.last_error && (
                  <div className="alert alert-warning py-2 px-3 small mb-2">
                    <i className="bi bi-info-circle me-1"></i> {bridgeStatus.last_error}
                  </div>
                )}

                {isAdmin && (
                  <button
                    type="button"
                    onClick={handleConnectQr}
                    disabled={connectingBridge}
                    className="btn btn-success btn-sm px-3 fw-semibold"
                  >
                    {connectingBridge
                      ? 'Generating QR...'
                      : bridgeStatus.status === 'qr'
                      ? 'Refresh QR Code'
                      : 'Connect / Show WhatsApp QR'}
                  </button>
                )}
              </div>
            </div>
          </div>
        )}

        {/* Workspace Tab Switcher */}
        <div className="d-flex flex-wrap gap-2">
          <button
            type="button"
            onClick={() => setActiveTab('inbox')}
            className={`btn btn-sm fw-semibold ${activeTab === 'inbox' ? 'btn-dark' : 'btn-outline-secondary'}`}
          >
            <i className="bi bi-chat-left-text me-1"></i> Patient Messenger &amp; PDF Sender
          </button>
          {isAdmin && (
            <button
              type="button"
              onClick={() => setActiveTab('broadcast')}
              className={`btn btn-sm fw-semibold ${activeTab === 'broadcast' ? 'btn-success text-white' : 'btn-outline-success'}`}
            >
              <i className="bi bi-megaphone me-1"></i> Bulk Greetings (All Patients)
              {activeBroadcast?.status === 'running' && (
                <span className="badge bg-light text-success ms-2">LIVE</span>
              )}
            </button>
          )}
          <button
            type="button"
            onClick={() => setActiveTab('logs')}
            className={`btn btn-sm fw-semibold ${activeTab === 'logs' ? 'btn-dark' : 'btn-outline-secondary'}`}
          >
            <i className="bi bi-clock-history me-1"></i> Dispatch Audit Log ({liveMetrics.total_sent})
          </button>
        </div>

        {activeTab === 'broadcast' && isAdmin ? (
          <WhatsappBulkGreetingsTab
            isConnected={isConnected}
            consultants={broadcastConsultants}
            initialActiveBroadcast={activeBroadcast}
            initialRecentBroadcasts={recentBroadcasts}
            whatsappTemplates={whatsappTemplates}
            initialReminderSettings={reminderSettings}
            initialTomorrowRemindersPreview={tomorrowRemindersPreview}
            schedulerActive={schedulerActive}
            onLogRecorded={recordLogLocally}
            onPreviewImage={(url, name) => setLightboxImage({ url, name })}
          />
        ) : activeTab === 'inbox' ? (
          <div className="fg-chat-shell fg-chat-shell--compact-mobile shadow-sm" style={{ height: 'auto', maxHeight: 'none' }}>
            {/* Left Searchable Hospital Patients Directory (No Personal Chats) */}
            <aside className={`fg-chat-sidebar ${mobileShowThread ? 'd-none d-md-flex' : 'd-flex'}`}>
              <div className="p-3 border-bottom bg-white">
                <div className="d-flex justify-content-between align-items-center mb-2 gap-1">
                  <span className="fw-bold small text-dark">
                    Hospital Patients ({patientsList.length})
                  </span>
                  <div className="d-flex align-items-center gap-1">
                    {loadingPatients && (
                      <span className="spinner-border spinner-border-sm text-success" role="status" />
                    )}
                    <button
                      type="button"
                      className="btn btn-outline-success btn-sm py-0 px-2 d-md-none"
                      style={{ fontSize: '0.72rem' }}
                      onClick={() => {
                        setSelectedAdmissionId('');
                        setRecipientName('');
                        setPhone('');
                        setMobileShowThread(true);
                      }}
                    >
                      + Custom
                    </button>
                  </div>
                </div>
                <div className="input-group input-group-sm">
                  <span className="input-group-text bg-light border-end-0 text-muted">
                    <i className="bi bi-search"></i>
                  </span>
                  <input
                    type="search"
                    className="form-control border-start-0"
                    placeholder="Search patient, UHID, IP, mobile..."
                    value={patientSearch}
                    onChange={(e) => setPatientSearch(e.target.value)}
                  />
                </div>
              </div>

              <div className="flex-grow-1 overflow-auto" style={{ maxHeight: 540 }}>
                {patientsList.length === 0 ? (
                  <div className="p-4 text-center text-muted small">
                    <i className="bi bi-person-x fs-3 d-block mb-2 opacity-50"></i>
                    No matching hospital patient records found.
                  </div>
                ) : (
                  patientsList.map((p) => {
                    const isActive = String(p.id) === selectedAdmissionId;
                    const displayPhone = formatWhatsAppPhoneDisplay(p.contact);
                    return (
                      <button
                        key={p.id}
                        type="button"
                        onClick={() => handleSelectSidebarPatient(p)}
                        className={`w-100 text-start border-0 border-bottom px-3 py-2 d-flex align-items-start gap-2 ${
                          isActive ? 'bg-white border-start border-3 border-success' : 'bg-transparent'
                        }`}
                      >
                        <div
                          className="rounded-circle bg-success-subtle text-success d-flex align-items-center justify-content-center fw-bold flex-shrink-0"
                          style={{ width: 36, height: 36, fontSize: '0.8rem' }}
                        >
                          {getPatientNameInitial(p.patient_name)}
                        </div>
                        <div className="flex-grow-1 min-w-0">
                          <div className="d-flex justify-content-between align-items-center gap-1">
                            <span className="fw-semibold text-dark text-truncate" style={{ fontSize: '0.85rem' }}>
                              {p.patient_name}
                            </span>
                            {(p.sent_count || 0) > 0 && (
                              <span className="badge rounded-pill bg-success-subtle text-success border border-success-subtle">
                                {p.sent_count} sent
                              </span>
                            )}
                          </div>
                          <div className="text-muted text-truncate" style={{ fontSize: '0.73rem' }}>
                            {p.ip_no || p.uhid} &bull; {displayPhone || 'No mobile'}
                          </div>
                        </div>
                      </button>
                    );
                  })
                )}
              </div>
            </aside>

            {/* Right Active Patient Dispatch Thread + Composer */}
            <section className={`fg-chat-thread ${!mobileShowThread ? 'd-none d-md-flex' : 'd-flex'}`}>
              {/* Header */}
              <div className="px-3 py-2 border-bottom bg-white d-flex align-items-center justify-content-between gap-2">
                <div className="d-flex align-items-center gap-2 min-w-0">
                  {mobileShowThread && (
                    <button
                      type="button"
                      className="btn btn-outline-secondary btn-sm d-md-none"
                      onClick={() => setMobileShowThread(false)}
                    >
                      <i className="bi bi-arrow-left"></i>
                    </button>
                  )}
                  <div className="min-w-0">
                    <div className="fw-bold text-dark text-truncate">
                      {selectedPatient?.patient_name || recipientName || 'New Patient / Staff Message'}
                    </div>
                    <div className="text-muted small text-truncate" style={{ fontSize: '0.75rem' }}>
                      {selectedPatient ? `${selectedPatient.uhid} • IP: ${selectedPatient.ip_no} • ` : ''}
                      {normalizedDisplay || 'Select patient record or enter WhatsApp mobile below'}
                    </div>
                  </div>
                </div>
                <span className={`badge border flex-shrink-0 ${isConnected ? 'bg-success-subtle text-success border-success-subtle' : 'bg-light text-secondary'}`}>
                  {isConnected ? 'In-Page Live Session' : 'Waiting for QR Link'}
                </span>
              </div>

              {/* Hospital-Dispatched Conversation History */}
              <div className="fg-chat-messages d-flex flex-column gap-2" style={{ minHeight: 220, maxHeight: 420 }}>
                {loadingMessages && patientMessages.length === 0 ? (
                  <div className="text-center text-muted my-auto small">
                    <span className="spinner-border spinner-border-sm me-2" role="status" />
                    Loading hospital message history...
                  </div>
                ) : patientMessages.length > 0 ? (
                  patientMessages.map((msg) => {
                    const catMeta = CATEGORY_BADGE[msg.category] ?? CATEGORY_BADGE.custom;
                    const isFailed = msg.status === 'failed';
                    const canShowImage = Boolean(
                      msg.attachment_is_image && msg.attachment_url && !failedPreviewUrls[msg.attachment_url]
                    );
                    const iconClass = getAttachmentIconClass(msg.attachment_name, msg.attachment_is_image);
                    return (
                      <div key={msg.id} className="d-flex flex-column align-items-end">
                        <div
                          className="rounded-3 px-3 py-2 shadow-sm small"
                          style={{
                            maxWidth: '84%',
                            backgroundColor: isFailed ? '#fef2f2' : '#dcfce7',
                            border: isFailed ? '1px solid #fecaca' : '1px solid #bbf7d0',
                            color: '#0f172a',
                            whiteSpace: 'pre-wrap',
                            overflowWrap: 'anywhere',
                            wordBreak: 'break-word',
                          }}
                        >
                          <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                            <span className={`badge border ${catMeta.badgeClass}`} style={{ fontSize: '0.68rem' }}>
                              {catMeta.label}
                            </span>
                            {isFailed && (
                              <span className="badge bg-danger text-white" style={{ fontSize: '0.66rem' }}>
                                Failed
                              </span>
                            )}
                          </div>
                          {canShowImage && msg.attachment_url && (
                            <div className="mb-2">
                              <button
                                type="button"
                                onClick={() =>
                                  setLightboxImage({
                                    url: msg.attachment_url!,
                                    name: msg.attachment_name || 'Attachment image',
                                  })
                                }
                                className="d-block p-0 border-0 bg-transparent text-start w-100"
                                style={{ cursor: 'zoom-in' }}
                                title="Click to view full image"
                              >
                                <img
                                  src={isSafeUrl(msg.attachment_url) ? msg.attachment_url! : undefined}
                                  alt={msg.attachment_name || 'WhatsApp attachment'}
                                  onError={() => markPreviewFailed(msg.attachment_url!)}
                                  className="rounded-2 border d-block"
                                  style={{
                                    width: '100%',
                                    maxWidth: 280,
                                    maxHeight: 220,
                                    objectFit: 'cover',
                                    backgroundColor: '#ffffff',
                                  }}
                                />
                              </button>
                              {msg.attachment_name && (
                                <div className="text-success fw-semibold mt-1 text-break" style={{ fontSize: '0.73rem' }}>
                                  <i className="bi bi-image me-1"></i>
                                  {msg.attachment_name}
                                </div>
                              )}
                            </div>
                          )}
                          {!canShowImage && msg.attachment_name && (
                            <div className="fw-semibold text-success mb-1 text-break">
                              {isSafeUrl(msg.attachment_url) ? (
                                <a
                                  href={msg.attachment_url!}
                                  target="_blank"
                                  rel="noreferrer"
                                  className="text-success text-decoration-none"
                                >
                                  <i className={`bi ${iconClass} me-1`}></i>
                                  {msg.attachment_name}
                                </a>
                              ) : (
                                <>
                                  <i className={`bi ${iconClass} me-1`}></i>
                                  {msg.attachment_name}
                                </>
                              )}
                            </div>
                          )}
                          <div>
                            <WhatsappFormattedText text={msg.message_text} />
                          </div>
                          {msg.error_message && (
                            <div className="text-danger mt-1" style={{ fontSize: '0.72rem' }}>
                              {msg.error_message}
                            </div>
                          )}
                          <div className="text-muted text-end mt-1" style={{ fontSize: '0.68rem' }}>
                            {msg.sender_name} &bull; {msg.launched_at ? formatDateTime(msg.launched_at) : ''}
                          </div>
                        </div>
                      </div>
                    );
                  })
                ) : (
                  <div className="text-center text-muted my-auto small">
                    {selectedAdmissionId || normalizedDisplay
                      ? 'No hospital WhatsApp messages dispatched for this patient yet. Compose below to send directly.'
                      : 'Select a patient from the Hospital Patients list on the left or pick one below.'}
                  </div>
                )}
                <div ref={threadEndRef} />
              </div>

              {/* Embedded In-Page Composer */}
              <form onSubmit={handleSendInPage} className="p-3 border-top bg-white">
                {sendError && (
                  <div className="alert alert-danger py-2 px-3 small mb-2">{sendError}</div>
                )}
                {sendNotice && (
                  <div className="alert alert-success py-2 px-3 small mb-2">{sendNotice}</div>
                )}

                <div className="row g-2 mb-2">
                  <div className="col-12 col-xl-5">
                    <label className="form-label small fw-semibold mb-1">Patient Auto-Fill</label>
                    <select
                      className="form-select form-select-sm"
                      value={selectedAdmissionId}
                      onChange={(e) => handlePatientSelect(e.target.value)}
                    >
                      <option value="">-- Pick admitted/discharged patient --</option>
                      {recentPatients.map((p) => (
                        <option key={p.id} value={String(p.id)}>
                          {p.patient_name} ({p.ip_no || p.uhid}){p.contact ? ` — ${p.contact}` : ''}
                        </option>
                      ))}
                    </select>
                  </div>

                  <div className="col-12 col-sm-6 col-xl-4">
                    <label className="form-label small fw-semibold mb-1">
                      WhatsApp Mobile *{' '}
                      {normalizedDisplay && <span className="text-success fw-normal">({normalizedDisplay})</span>}
                    </label>
                    <input
                      type="tel"
                      inputMode="numeric"
                      maxLength={40}
                      className="form-control form-control-sm"
                      placeholder="10-digit mobile"
                      value={phone}
                      onChange={(e) => setPhone(e.target.value)}
                      required
                    />
                  </div>

                  <div className="col-12 col-sm-6 col-xl-3">
                    <label className="form-label small fw-semibold mb-1">Template</label>
                    <select
                      className="form-select form-select-sm"
                      value={selectedTemplateKey}
                      onChange={(e) => handleTemplateSelect(e.target.value)}
                    >
                      <optgroup label="Built-In Formats">
                        <option value="discharge_intimation">Discharge Intimation</option>
                        <option value="follow_up_reminder">Follow-Up Reminder</option>
                        <option value="custom">Custom Message</option>
                      </optgroup>
                      {whatsappTemplates.length > 0 && (
                        <optgroup label="Saved Hospital Templates">
                          {whatsappTemplates.map((tpl) => (
                            <option key={tpl.id} value={`tpl:${tpl.id}`}>
                              {tpl.name}
                            </option>
                          ))}
                        </optgroup>
                      )}
                    </select>
                  </div>
                </div>

                <div className="row g-2 mb-2 align-items-center">
                  <div className="col-12 col-xl-6">
                    <label className="form-label small fw-semibold mb-1">Attach Official Patient PDF</label>
                    <select
                      className="form-select form-select-sm"
                      value={attachPdf}
                      onChange={(e) => {
                        setAttachPdf(e.target.value as '' | 'discharge-summary' | 'pack');
                        if (e.target.value) setAttachmentFile(null);
                      }}
                      disabled={!selectedAdmissionId}
                    >
                      <option value="">No PDF attachment (Text / File only)</option>
                      <option value="discharge-summary">1. Discharge Summary PDF</option>
                      <option value="pack">Complete 3-in-1 Document Pack PDF</option>
                    </select>
                  </div>

                  <div className="col-12 col-md-6">
                    <label className="form-label small fw-semibold mb-1">Or Upload Custom File</label>
                    <div className="d-flex gap-2 align-items-center">
                      <input
                        ref={fileInputRef}
                        type="file"
                        className="form-control form-control-sm"
                        accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.csv,.txt,.zip"
                        onChange={(e) => {
                          const f = e.target.files?.[0] || null;
                          setAttachmentFile(f);
                          if (f) setAttachPdf('');
                        }}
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
                    {composerPreviewUrl && attachmentFile && (
                      <div className="d-flex align-items-center gap-2 mt-2 p-2 rounded-2 bg-light border">
                        <button
                          type="button"
                          onClick={() =>
                            setLightboxImage({ url: composerPreviewUrl, name: attachmentFile.name })
                          }
                          className="p-0 border-0 bg-transparent flex-shrink-0"
                          style={{ cursor: 'zoom-in' }}
                          title="Preview selected image"
                        >
                          <img
                            src={composerPreviewUrl}
                            alt={attachmentFile.name}
                            className="rounded-2 border"
                            style={{ width: 52, height: 52, objectFit: 'cover' }}
                          />
                        </button>
                        <div className="small text-muted min-w-0">
                          <div className="fw-semibold text-dark text-truncate">{attachmentFile.name}</div>
                          <div>Image ready to send with message</div>
                        </div>
                      </div>
                    )}
                  </div>
                </div>

                <div className="d-flex flex-column flex-sm-row gap-2 align-items-stretch align-items-sm-end">
                  <textarea
                    className="form-control form-control-sm flex-grow-1"
                    rows={3}
                    placeholder="Type WhatsApp message directly inside the hospital app (no new tab)..."
                    value={messageText}
                    onChange={(e) => setMessageText(e.target.value)}
                    maxLength={4000}
                  />
                  <button
                    type="submit"
                    className="btn btn-success px-4 py-2 fw-semibold flex-shrink-0"
                    disabled={sending || !normalizeWhatsAppPhone(phone) || (!messageText.trim() && !attachPdf && !attachmentFile)}
                  >
                    {sending ? (
                      <>
                        <span className="spinner-border spinner-border-sm me-2" role="status" />
                        Sending...
                      </>
                    ) : (
                      <>
                        <i className="bi bi-whatsapp me-1"></i> Send In-App
                      </>
                    )}
                  </button>
                </div>
              </form>
            </section>
          </div>
        ) : (
          /* Dispatch Audit Log Table */
          <div className="bg-white rounded-3 border shadow-sm overflow-hidden">
            <div className="p-3 border-bottom d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-2">
              <div>
                <h6 className="fw-bold text-dark mb-0">WhatsApp Dispatch Audit History</h6>
                <div className="text-muted small">All in-app direct sends, PDF dispatches &amp; delivery statuses</div>
              </div>

              <div className="d-flex flex-wrap gap-2">
                <select
                  className="form-select form-select-sm"
                  style={{ width: 'auto', minWidth: '175px' }}
                  value={categoryFilter}
                  onChange={(e) => {
                    setCategoryFilter(e.target.value);
                    applyLogFilters({ category: e.target.value });
                  }}
                >
                  <option value="all">All Categories</option>
                  <option value="discharge_intimation">Discharge Intimation</option>
                  <option value="follow_up_reminder">Follow-Up Reminder</option>
                  <option value="greeting">Bulk Greeting</option>
                  <option value="custom">Custom Message</option>
                </select>

                <form
                  onSubmit={(e) => {
                    e.preventDefault();
                    applyLogFilters({ search });
                  }}
                  className="d-flex gap-1"
                >
                  <input
                    type="search"
                    className="form-control form-control-sm"
                    style={{ minWidth: '185px' }}
                    placeholder="Search phone, patient..."
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                  />
                  <button type="submit" className="btn btn-outline-dark btn-sm px-3">
                    Go
                  </button>
                </form>
              </div>
            </div>

            <div className="table-responsive">
              <table className="table table-hover align-middle mb-0" style={{ fontSize: '0.85rem' }}>
                <thead className="table-light text-muted small text-uppercase">
                  <tr>
                    <th>Patient / Recipient</th>
                    <th>Phone</th>
                    <th>Type &amp; Attachment</th>
                    <th>Message Preview</th>
                    <th>Status &amp; Sender</th>
                  </tr>
                </thead>
                <tbody>
                  {logRows.length === 0 ? (
                    <tr>
                      <td colSpan={5} className="text-center py-5 text-muted">
                        No WhatsApp messages logged yet.
                      </td>
                    </tr>
                  ) : (
                    logRows.map((row) => {
                      const meta = CATEGORY_BADGE[row.category] ?? CATEGORY_BADGE.custom;
                      const isFailed = row.status === 'failed';
                      return (
                        <tr key={row.id}>
                          <td>
                            <div className="fw-semibold text-dark">{row.patient_name}</div>
                            {(row.uhid || row.ip_no) && (
                              <div className="text-muted small">
                                {row.uhid ? `UHID: ${row.uhid}` : ''} {row.ip_no ? `• IP: ${row.ip_no}` : ''}
                              </div>
                            )}
                          </td>
                          <td className="font-monospace">{formatWhatsAppPhoneDisplay(row.phone_normalized)}</td>
                          <td>
                            <span className={`badge border ${meta.badgeClass}`}>{meta.label}</span>
                            {row.attachment_name && (
                              <div className="d-flex flex-column align-items-start gap-1 mt-1">
                                {row.attachment_is_image && row.attachment_url && !failedPreviewUrls[row.attachment_url] ? (
                                  <button
                                    type="button"
                                    onClick={() =>
                                      setLightboxImage({
                                        url: row.attachment_url!,
                                        name: row.attachment_name || 'Attachment image',
                                      })
                                    }
                                    className="p-0 border-0 bg-transparent flex-shrink-0"
                                    style={{ cursor: 'zoom-in' }}
                                    title="Click to preview image"
                                  >
                                    <img
                                      src={isSafeUrl(row.attachment_url) ? row.attachment_url! : undefined}
                                      alt={row.attachment_name}
                                      onError={() => markPreviewFailed(row.attachment_url!)}
                                      className="rounded-2 border d-block"
                                      style={{ width: 64, height: 42, objectFit: 'cover' }}
                                    />
                                  </button>
                                ) : null}
                                <div className="small text-primary" style={{ maxWidth: 210, overflowWrap: 'anywhere' }}>
                                  {isSafeUrl(row.attachment_url) ? (
                                    <a
                                      href={row.attachment_url!}
                                      target="_blank"
                                      rel="noreferrer"
                                      className="text-primary text-decoration-none"
                                    >
                                      <i className={`bi ${getAttachmentIconClass(row.attachment_name, row.attachment_is_image)} me-1`}></i>
                                      {row.attachment_name}
                                    </a>
                                  ) : (
                                    <>
                                      <i className={`bi ${getAttachmentIconClass(row.attachment_name, row.attachment_is_image)} me-1`}></i>
                                      {row.attachment_name}
                                    </>
                                  )}
                                </div>
                              </div>
                            )}
                          </td>
                          <td style={{ maxWidth: 320 }}>
                            <div className="text-truncate text-muted small">{row.message_text}</div>
                            {row.error_message && (
                              <div className="text-danger" style={{ fontSize: '0.72rem' }}>
                                {row.error_message}
                              </div>
                            )}
                          </td>
                          <td>
                            <span className={`badge border ${isFailed ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success'}`}>
                              {isFailed ? 'Failed' : 'Sent Direct'}
                            </span>
                            <div className="text-muted mt-1" style={{ fontSize: '0.72rem' }}>
                              {row.sender_name} &bull; {row.launched_at ? formatDateTime(row.launched_at) : '—'}
                            </div>
                          </td>
                        </tr>
                      );
                    })
                  )}
                </tbody>
              </table>
            </div>

            <div className="p-3 border-top">
              <Pagination links={logs.links} />
            </div>
          </div>
        )}
      </div>

      {/* Attachment Image Lightbox Modal */}
      {lightboxImage && (
        <div
          className="modal d-block"
          tabIndex={-1}
          role="dialog"
          aria-modal="true"
          style={{ backgroundColor: 'rgba(15, 23, 42, 0.78)', zIndex: 1070 }}
          onClick={() => setLightboxImage(null)}
        >
          <div
            className="modal-dialog modal-dialog-centered modal-lg"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="modal-content border-0 shadow-lg overflow-hidden" style={{ borderRadius: '14px' }}>
              <div className="modal-header py-2 px-3 bg-white border-bottom d-flex justify-content-between align-items-center gap-2">
                <h6 className="modal-title fw-semibold text-dark text-truncate flex-grow-1 min-w-0 mb-0">
                  <i className="bi bi-image text-success me-2"></i>
                  {lightboxImage.name}
                </h6>
                <div className="d-flex align-items-center gap-2 flex-shrink-0">
                  {isSafeUrl(lightboxImage.url) && (
                    <a
                      href={lightboxImage.url}
                      target="_blank"
                      rel="noreferrer"
                      className="btn btn-outline-secondary btn-sm py-0 px-2"
                    >
                      <i className="bi bi-box-arrow-up-right me-1"></i>Open
                    </a>
                  )}
                  <button
                    type="button"
                    className="btn-close btn-sm m-0"
                    onClick={() => setLightboxImage(null)}
                    aria-label="Close"
                  />
                </div>
              </div>
              <div className="modal-body p-3 bg-dark bg-opacity-10 text-center">
                {isSafeUrl(lightboxImage.url) && (
                  <img
                    src={lightboxImage.url}
                    alt={lightboxImage.name}
                    className="img-fluid rounded-2 shadow-sm"
                    style={{ maxHeight: '72vh', objectFit: 'contain' }}
                  />
                )}
              </div>
            </div>
          </div>
        </div>
      )}
    </AppLayout>
  );
}
