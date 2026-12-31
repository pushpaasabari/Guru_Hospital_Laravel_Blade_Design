import React, { useEffect, useMemo, useRef, useState } from 'react';
import { formatDateTime } from '../utils/dateFormatter';
import { isSafeUrl } from '../utils/inputNormalizers';
import WhatsappFormattedText from './WhatsappFormattedText';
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
  attachment_mime?: string | null;
  attachment_is_image?: boolean;
  attachment_url?: string | null;
  delay_ms: number;
  status: 'scheduled' | 'running' | 'paused' | 'completed' | 'cancelled';
  scheduled_at?: string | null;
  is_due?: boolean;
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

export interface WhatsappReminderSettingsData {
  enabled: boolean;
  send_time: string;
  timezone: string;
  send_review: boolean;
  send_suture_removal: boolean;
  send_stent_removal: boolean;
  delay_ms: number;
  last_run_date?: string | null;
  last_run_at?: string | null;
  last_summary?: string | null;
}

export interface TomorrowRemindersPreviewData {
  target_date: string;
  target_date_display: string;
  target_date_label: string;
  pending_count: number;
  already_sent_count: number;
  invalid_phone_count: number;
  counts_by_type: {
    review?: number;
    suture_removal?: number;
    stent_removal?: number;
  };
  sample: Array<{
    admission_id: number;
    type: string;
    type_label: string;
    scheduled_date_display: string;
    patient_name: string;
    doctor_name: string;
    phone_normalized: string;
  }>;
}

interface Props {
  isConnected: boolean;
  consultants: string[];
  initialActiveBroadcast?: BroadcastSummary | null;
  initialRecentBroadcasts?: BroadcastSummary[];
  whatsappTemplates?: WhatsappTemplateItem[];
  initialReminderSettings?: WhatsappReminderSettingsData | null;
  initialTomorrowRemindersPreview?: TomorrowRemindersPreviewData | null;
  schedulerActive?: boolean;
  onLogRecorded: (log: any) => void;
  onPreviewImage?: (url: string, name: string) => void;
}

const GREETING_PRESETS = [
  {
    key: 'warm_wishes',
    label: 'General Wellness',
    title: 'Hospital Warm Wishes',
    headline: 'Warm Wishes from Guru Hospital!',
    message:
      'Warm greetings to you and your family, {patient_name}! Wishing you good health, happiness, and well-being. For any follow-up assistance, feel free to contact our reception.',
    footer: 'Reply STOP to unsubscribe',
  },
  {
    key: 'festival',
    label: 'Festival Greetings',
    title: 'Festival Wishes to Patients',
    headline: '🌾 Celebrate Pongal with Guru Hospital! 🌟',
    message:
      '_Wishing you and your loved ones, {patient_name}, peace, joy, and blessed good health this festive season!_',
    footer: 'Reply STOP to unsubscribe',
  },
  {
    key: 'new_year',
    label: 'New Year Wishes',
    title: 'New Year Patient Greetings',
    headline: '✨ Happy New Year from Guru Hospital! ✨',
    message:
      '_Thank you for trusting our care team, {patient_name}. Wishing you a healthy, joyful, and prosperous year ahead._',
    footer: 'Reply STOP to unsubscribe',
  },
  {
    key: 'maternal',
    label: 'Maternal & Baby Care',
    title: 'Maternal & Baby Wellness Greeting',
    headline: 'Warm Regards from Guru Hospital!',
    message:
      '_We hope you and your little one are keeping healthy and well, {patient_name}. Do keep up with your routine immunization and wellness visits._',
    footer: 'Reply STOP to unsubscribe',
  },
];

interface WhatsappGroupMember {
  id: string;
  phone: string;
  name: string;
  is_admin: boolean;
  role: string;
}

interface WhatsappGroupItem {
  id: string;
  subject: string;
  size: number;
  is_community: boolean;
  is_announce: boolean;
  self_excluded: number;
  hidden_count: number;
  duplicates_merged: number;
  admin_count: number;
  resolvable_count: number;
  members: WhatsappGroupMember[];
}

const SCOPE_LABELS: Record<string, string> = {
  all: 'All Unique Patients (Entire Registry)',
  current_month: 'This Month Admissions',
  discharged: 'Discharged Patients',
  inpatients: 'Current Inpatients Only',
  custom_dates: 'Custom Admission Date Range',
  clinical_staff: 'Clinical Staff (Doctors / OT / Nurses)',
  other_staff: 'Other Staff (Admin / Non-Clinical)',
  all_staff: 'All Hospital Staff (Clinical + Other)',
  whatsapp_group: 'WhatsApp Group Members (Individual Send)',
  custom_numbers: 'Custom Number Group (Testing)',
};

const STAFF_SCOPES = new Set(['clinical_staff', 'other_staff', 'all_staff']);

const STAFF_SCOPE_DESCRIPTIONS: Record<string, string> = {
  clinical_staff: 'Active Clinical Staff directory (doctors, surgeons, anaesthetists, pediatricians, OT technicians, nurses) deduplicated by phone.',
  other_staff: 'Active non-clinical staff from Daily Attendance (excluding anyone listed in Clinical Staff directory).',
  all_staff: 'Combined active Clinical Staff + Other Staff deduplicated across both directories.',
};

const CUSTOM_NUMBERS_STORAGE_KEY = 'gh_wa_test_numbers_v1';
const DEFAULT_HOSPITAL_CONTACT = '04342-262266 | +91-7418084266';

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

function composeCardMessage(
  headline: string,
  body: string,
  footer: string,
  ctaLabel: string,
  ctaUrl: string,
  contactNumber: string
): string {
  const parts: string[] = [];
  const cleanHeadline = headline.trim().replace(/^[*_]+|[*_]+$/g, '').trim();
  const cleanBody = body.trim();
  const cleanFooter = footer.trim();
  const cleanLabel = ctaLabel.trim();
  const cleanUrl = ctaUrl.trim();
  const cleanContact = contactNumber.trim();

  if (cleanHeadline) {
    parts.push(`*_${cleanHeadline}_*`);
  }
  if (cleanBody) {
    parts.push(cleanBody);
  }
  if (cleanFooter) {
    parts.push(cleanFooter);
  }
  if (cleanUrl && /^https?:\/\//i.test(cleanUrl)) {
    parts.push(cleanLabel ? `↗ *${cleanLabel}:* ${cleanUrl}` : cleanUrl);
  }
  if (cleanContact) {
    parts.push(`📞 *Contact:* ${cleanContact}`);
  }

  return parts.join('\n\n');
}

function formatDurationEstimate(count: number, delayMs: number): string {
  const totalSec = Math.max(0, Math.round((count * delayMs) / 1000));
  if (totalSec < 60) return `~${totalSec} sec`;
  const mins = Math.floor(totalSec / 60);
  const secs = totalSec % 60;
  return secs > 0 ? `~${mins}m ${secs}s` : `~${mins}m`;
}

function formatFileSize(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

const IMAGE_OPTIMIZE_THRESHOLD_BYTES = 1.5 * 1024 * 1024;
const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;

async function optimizeGreetingImage(file: File): Promise<{ file: File; optimizedFrom?: number }> {
  if (!/^image\/(jpe?g|png|webp)$/i.test(file.type) || file.size <= IMAGE_OPTIMIZE_THRESHOLD_BYTES) {
    return { file };
  }

  return new Promise((resolve) => {
    const objectUrl = URL.createObjectURL(file);
    const img = new Image();
    img.onload = () => {
      try {
        const maxSide = 1600;
        let width = img.naturalWidth || img.width;
        let height = img.naturalHeight || img.height;
        if (!width || !height) {
          URL.revokeObjectURL(objectUrl);
          resolve({ file });
          return;
        }
        if (Math.max(width, height) > maxSide) {
          const scale = maxSide / Math.max(width, height);
          width = Math.max(1, Math.round(width * scale));
          height = Math.max(1, Math.round(height * scale));
        }

        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        const ctx = canvas.getContext('2d');
        if (!ctx) {
          URL.revokeObjectURL(objectUrl);
          resolve({ file });
          return;
        }
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, width, height);
        ctx.drawImage(img, 0, 0, width, height);

        canvas.toBlob(
          (blob) => {
            URL.revokeObjectURL(objectUrl);
            if (!blob || blob.size >= file.size) {
              resolve({ file });
              return;
            }
            const baseName = file.name.replace(/\.[^.]+$/, '') || 'greeting-card';
            const compressed = new File([blob], `${baseName}.jpg`, {
              type: 'image/jpeg',
              lastModified: Date.now(),
            });
            resolve({ file: compressed, optimizedFrom: file.size });
          },
          'image/jpeg',
          0.86
        );
      } catch {
        URL.revokeObjectURL(objectUrl);
        resolve({ file });
      }
    };
    img.onerror = () => {
      URL.revokeObjectURL(objectUrl);
      resolve({ file });
    };
    img.src = objectUrl;
  });
}

export default function WhatsappBulkGreetingsTab({
  isConnected,
  consultants,
  initialActiveBroadcast = null,
  initialRecentBroadcasts = [],
  whatsappTemplates = [],
  initialReminderSettings = null,
  initialTomorrowRemindersPreview = null,
  schedulerActive = false,
  onLogRecorded,
  onPreviewImage,
}: Props) {
  const [scope, setScope] = useState<string>('all');
  const [workflow, setWorkflow] = useState<string>('all');
  const [consultant, setConsultant] = useState<string>('');
  const [fromDate, setFromDate] = useState<string>('');
  const [toDate, setToDate] = useState<string>('');
  const [customNumbers, setCustomNumbers] = useState<string>(() => {
    try {
      return typeof window !== 'undefined' ? window.localStorage.getItem(CUSTOM_NUMBERS_STORAGE_KEY) || '' : '';
    } catch {
      return '';
    }
  });
  const [waGroups, setWaGroups] = useState<WhatsappGroupItem[]>([]);
  const [loadingGroups, setLoadingGroups] = useState<boolean>(false);
  const [groupsError, setGroupsError] = useState<string>('');
  const [selectedGroupJid, setSelectedGroupJid] = useState<string>('');
  const [excludeGroupAdmins, setExcludeGroupAdmins] = useState<boolean>(false);
  const [excludedGroupPhones, setExcludedGroupPhones] = useState<Record<string, boolean>>({});
  const [groupMemberSearch, setGroupMemberSearch] = useState<string>('');
  const [delayMs, setDelayMs] = useState<number>(6000);
  const [scheduledAt, setScheduledAt] = useState<string>('');

  const [reminderSettings, setReminderSettings] = useState<WhatsappReminderSettingsData>(
    initialReminderSettings || {
      enabled: true,
      send_time: '09:00',
      timezone: 'Asia/Kolkata',
      send_review: true,
      send_suture_removal: true,
      send_stent_removal: true,
      delay_ms: 6000,
    }
  );
  const [reminderPreview, setReminderPreview] = useState<TomorrowRemindersPreviewData | null>(
    initialTomorrowRemindersPreview
  );
  const [savingReminders, setSavingReminders] = useState<boolean>(false);
  const [runningReminders, setRunningReminders] = useState<boolean>(false);
  const [showReminderSample, setShowReminderSample] = useState<boolean>(false);
  const [reminderNotice, setReminderNotice] = useState<string>('');
  const [reminderError, setReminderError] = useState<string>('');
  const autoPromoteAttemptedRef = useRef<Set<number>>(new Set());
  const autoReminderAttemptedRef = useRef<boolean>(false);

  const [title, setTitle] = useState<string>(GREETING_PRESETS[0].title);
  const [headline, setHeadline] = useState<string>(GREETING_PRESETS[0].headline);
  const [messageText, setMessageText] = useState<string>(GREETING_PRESETS[0].message);
  const [footerText, setFooterText] = useState<string>(GREETING_PRESETS[0].footer);
  const [includeFooter, setIncludeFooter] = useState<boolean>(false);
  const [ctaLabel, setCtaLabel] = useState<string>('Explore More');
  const [ctaUrl, setCtaUrl] = useState<string>('');
  const [contactNumber, setContactNumber] = useState<string>(DEFAULT_HOSPITAL_CONTACT);
  const [attachmentFile, setAttachmentFile] = useState<File | null>(null);
  const [attachmentNote, setAttachmentNote] = useState<string>('');
  const [preparingAttachment, setPreparingAttachment] = useState<boolean>(false);
  const [attachmentPreviewUrl, setAttachmentPreviewUrl] = useState<string | null>(null);
  const [failedPreviewUrls, setFailedPreviewUrls] = useState<Record<string, boolean>>({});

  useEffect(() => {
    if (!attachmentFile || !/^image\/(jpe?g|png|webp)$/i.test(attachmentFile.type)) {
      setAttachmentPreviewUrl(null);
      return;
    }
    const url = URL.createObjectURL(attachmentFile);
    setAttachmentPreviewUrl(url);
    return () => {
      URL.revokeObjectURL(url);
    };
  }, [attachmentFile]);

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

  useEffect(() => {
    try {
      if (typeof window !== 'undefined') {
        window.localStorage.setItem(CUSTOM_NUMBERS_STORAGE_KEY, customNumbers);
      }
    } catch {}
  }, [customNumbers]);

  const loadWhatsappGroups = async () => {
    setLoadingGroups(true);
    setGroupsError('');
    try {
      const res = await fetch('/whatsapp/bridge/groups', {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
      });
      const data = await res.json().catch(() => null);
      if (!res.ok || !data?.ok) {
        setWaGroups([]);
        setGroupsError(data?.error || 'Connect WhatsApp QR first to load joined groups.');
        return;
      }
      const list: WhatsappGroupItem[] = Array.isArray(data.groups) ? data.groups : [];
      setWaGroups(list);
      setSelectedGroupJid((prev) => {
        if (prev && list.some((g) => g.id === prev)) return prev;
        return list[0]?.id || '';
      });
    } catch {
      setGroupsError('Could not load WhatsApp groups. Ensure the WhatsApp bridge is running.');
      setWaGroups([]);
    } finally {
      setLoadingGroups(false);
    }
  };

  useEffect(() => {
    if (scope === 'whatsapp_group' && isConnected && waGroups.length === 0 && !loadingGroups) {
      loadWhatsappGroups();
    }
  }, [scope, isConnected]);

  const selectedGroup = useMemo(
    () => waGroups.find((g) => g.id === selectedGroupJid) || null,
    [waGroups, selectedGroupJid]
  );

  const visibleGroupMembers = useMemo(() => {
    if (!selectedGroup) return [];
    const q = groupMemberSearch.trim().toLowerCase();
    return selectedGroup.members.filter((m) => {
      if (excludeGroupAdmins && m.is_admin) return false;
      if (!q) return true;
      return m.name.toLowerCase().includes(q) || m.phone.includes(q);
    });
  }, [selectedGroup, excludeGroupAdmins, groupMemberSearch]);

  const excludedPhonesList = useMemo(
    () => Object.keys(excludedGroupPhones).filter((p) => excludedGroupPhones[p]),
    [excludedGroupPhones]
  );

  // Refresh recipient count preview whenever audience filters change
  useEffect(() => {
    let cancelled = false;

    const fetchPreview = async () => {
      if (scope === 'whatsapp_group') {
        if (!selectedGroup) {
          if (!cancelled) {
            setPreview({
              total_matched: 0,
              unique_count: 0,
              invalid_skipped: 0,
              duplicates_merged: 0,
              sample: [],
            });
            setLoadingPreview(false);
          }
          return;
        }
        const included = selectedGroup.members.filter(
          (m) => !(excludeGroupAdmins && m.is_admin) && !excludedGroupPhones[m.phone]
        );
        const skippedCount =
          selectedGroup.hidden_count +
          (excludeGroupAdmins ? selectedGroup.members.filter((m) => m.is_admin).length : 0);
        if (!cancelled) {
          setPreview({
            total_matched: selectedGroup.members.length + selectedGroup.hidden_count,
            unique_count: included.length,
            invalid_skipped: skippedCount,
            duplicates_merged: selectedGroup.duplicates_merged,
            sample: included.slice(0, 15).map((m, i) => ({
              admission_id: i,
              patient_name: m.name,
              uhid: 'WA-GROUP',
              ip_no: m.role,
              consultant: selectedGroup.subject,
              phone_normalized: m.phone,
            })),
          });
          setLoadingPreview(false);
        }
        return;
      }

      if (scope === 'custom_numbers' && !customNumbers.trim()) {
        if (!cancelled) {
          setPreview({
            total_matched: 0,
            unique_count: 0,
            invalid_skipped: 0,
            duplicates_merged: 0,
            sample: [],
          });
          setLoadingPreview(false);
        }
        return;
      }

      setLoadingPreview(true);
      try {
        let res: Response;
        if (scope === 'custom_numbers') {
          res = await fetch('/whatsapp/broadcast/preview', {
            method: 'POST',
            headers: readCsrfHeaders(true),
            credentials: 'same-origin',
            body: JSON.stringify({
              scope: 'custom_numbers',
              custom_numbers: customNumbers,
            }),
          });
        } else {
          const params = new URLSearchParams({ scope });
          if (!STAFF_SCOPES.has(scope)) {
            params.set('workflow', workflow);
            if (consultant) params.set('consultant', consultant);
            if (scope === 'custom_dates') {
              if (fromDate) params.set('from_date', fromDate);
              if (toDate) params.set('to_date', toDate);
            }
          }
          res = await fetch(`/whatsapp/broadcast/preview?${params.toString()}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
          });
        }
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
  }, [
    scope,
    workflow,
    consultant,
    fromDate,
    toDate,
    customNumbers,
    selectedGroup,
    excludeGroupAdmins,
    excludedGroupPhones,
  ]);

  const isRunningOrPaused =
    activeBroadcast && (activeBroadcast.status === 'running' || activeBroadcast.status === 'paused');

  // Auto-promote due scheduled campaigns when the WhatsApp Hub is open (fallback when server cron is absent)
  useEffect(() => {
    if (!isConnected || isRunningOrPaused) return;

    const checkDueScheduled = async () => {
      const nowMs = Date.now();
      const dueItem = recentBroadcasts.find((b) => {
        if (b.status !== 'scheduled' || autoPromoteAttemptedRef.current.has(b.id)) return false;
        if (b.is_due) return true;
        if (!b.scheduled_at) return false;
        const ts = Date.parse(b.scheduled_at);
        return Number.isFinite(ts) && ts <= nowMs;
      });

      if (!dueItem) return;
      autoPromoteAttemptedRef.current.add(dueItem.id);

      try {
        const res = await fetch(`/whatsapp/broadcast/${dueItem.id}/send-now`, {
          method: 'POST',
          headers: readCsrfHeaders(true),
          credentials: 'same-origin',
        });
        const data = await res.json().catch(() => null);
        if (res.ok && data?.broadcast && data.broadcast.status === 'running') {
          upsertRecent(data.broadcast);
          setActiveBroadcast(data.broadcast);
          setActionNotice(`Scheduled message "${data.broadcast.title}" is now sending automatically.`);
        }
      } catch {
        autoPromoteAttemptedRef.current.delete(dueItem.id);
      }
    };

    checkDueScheduled();
    const timer = window.setInterval(checkDueScheduled, 15000);
    return () => window.clearInterval(timer);
  }, [isConnected, isRunningOrPaused, recentBroadcasts]);

  // Paced 1-by-1 dispatch loop while a campaign is running
  useEffect(() => {
    if (!activeBroadcast || activeBroadcast.status !== 'running') return;

    let cancelled = false;
    const delay = Math.max(2000, activeBroadcast.delay_ms || 6000);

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
      if (scope === 'custom_numbers') {
        form.append('custom_numbers', customNumbers);
      }
      if (scope === 'whatsapp_group') {
        form.append('group_jid', selectedGroupJid);
        form.append('exclude_admins', excludeGroupAdmins ? '1' : '0');
        form.append('excluded_phones', JSON.stringify(excludedPhonesList));
      }
      const composedMessage = composeCardMessage(
        headline,
        messageText,
        includeFooter ? footerText : '',
        ctaLabel,
        ctaUrl,
        contactNumber
      );
      form.append('message_text', composedMessage);
      form.append('delay_ms', String(delayMs));
      if (scheduledAt.trim()) {
        form.append('scheduled_at', scheduledAt.trim());
      }
      if (attachmentFile) {
        form.append('attachment', attachmentFile);
      }

      const res = await fetch('/whatsapp/broadcast/start', {
        method: 'POST',
        headers: readCsrfHeaders(false),
        credentials: 'same-origin',
        body: form,
      });

      const rawText = await res.text().catch(() => '');
      let data: any = null;
      try {
        data = rawText ? JSON.parse(rawText) : null;
      } catch {
        data = null;
      }

      if (!res.ok || !data?.broadcast) {
        const firstErr =
          data?.errors && typeof data.errors === 'object'
            ? Object.values(data.errors).flat().join(' ')
            : data?.message;
        let fallbackMsg = `Could not start bulk greeting campaign (HTTP ${res.status}).`;
        if (res.status === 413) {
          fallbackMsg =
            'Upload failed (HTTP 413 — file too large for server limit). Try compressing the image under 1.5 MB or using JPG/WebP.';
        } else if (res.status === 419) {
          fallbackMsg = 'Session expired (HTTP 419). Please refresh the page and try again.';
        } else if (res.status === 401 || res.status === 403) {
          fallbackMsg = `Permission denied (HTTP ${res.status}). Sign in as an Admin and try again.`;
        } else if (res.status >= 500) {
          fallbackMsg = `Server error (HTTP ${res.status}) while starting broadcast. Check server logs (storage/logs/laravel.log) or try a smaller image.`;
        }
        setActionError(firstErr || fallbackMsg);
        setConfirmOpen(false);
        return;
      }

      const isScheduledResp = data.broadcast.status === 'scheduled';
      if (!isScheduledResp) {
        setActiveBroadcast(data.broadcast);
      }
      upsertRecent(data.broadcast);
      setConfirmOpen(false);
      setScheduledAt('');
      setActionNotice(
        isScheduledResp
          ? `Scheduled "${data.broadcast.title}" for ${data.broadcast.total_recipients} recipient(s) at ${data.broadcast.scheduled_at ? formatDateTime(data.broadcast.scheduled_at) : 'the chosen time'} (${(data.broadcast.delay_ms / 1000).toFixed(1)}s pace).`
          : `Broadcast started for ${data.broadcast.total_recipients} recipient(s) (${(data.broadcast.delay_ms / 1000).toFixed(1)}s safe pace).`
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

  const activeFooter = includeFooter ? footerText : '';

  const composedTemplate = useMemo(
    () => composeCardMessage(headline, messageText, activeFooter, ctaLabel, ctaUrl, contactNumber),
    [headline, messageText, activeFooter, ctaLabel, ctaUrl, contactNumber]
  );

  const renderedPreview = useMemo(
    () => renderSamplePreview(composedTemplate, preview.sample[0]),
    [composedTemplate, preview.sample]
  );

  const renderedHeadline = useMemo(
    () => renderSamplePreview(headline.trim().replace(/^[*_]+|[*_]+$/g, '').trim(), preview.sample[0]),
    [headline, preview.sample]
  );
  const renderedBody = useMemo(
    () => renderSamplePreview(messageText.trim(), preview.sample[0]),
    [messageText, preview.sample]
  );
  const renderedFooter = useMemo(
    () => renderSamplePreview(activeFooter.trim(), preview.sample[0]),
    [activeFooter, preview.sample]
  );
  const hasValidCtaUrl = Boolean(ctaUrl.trim() && /^https?:\/\//i.test(ctaUrl.trim()));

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

  const handleScheduledAction = async (id: number, action: 'send-now' | 'cancel') => {
    setActionError(null);
    setActionNotice(null);
    try {
      const res = await fetch(`/whatsapp/broadcast/${id}/${action}`, {
        method: 'POST',
        headers: readCsrfHeaders(true),
        credentials: 'same-origin',
      });
      const data = await res.json().catch(() => null);
      if (res.ok && data?.broadcast) {
        upsertRecent(data.broadcast);
        if (action === 'send-now') {
          setActiveBroadcast(data.broadcast);
          setActionNotice(`Started scheduled message "${data.broadcast.title}".`);
        } else {
          setActionNotice(`Cancelled scheduled message "${data.broadcast.title}".`);
        }
      } else {
        setActionError(data?.message || 'Unable to update scheduled message.');
      }
    } catch {
      setActionError('Network error while updating scheduled message.');
    }
  };

  const handleSaveReminderSettings = async () => {
    setSavingReminders(true);
    setReminderError('');
    setReminderNotice('');
    try {
      const res = await fetch('/whatsapp/reminders/settings', {
        method: 'PUT',
        headers: readCsrfHeaders(true),
        credentials: 'same-origin',
        body: JSON.stringify({
          enabled: reminderSettings.enabled,
          send_time: reminderSettings.send_time,
          send_review: reminderSettings.send_review,
          send_suture_removal: reminderSettings.send_suture_removal,
          send_stent_removal: reminderSettings.send_stent_removal,
          delay_ms: reminderSettings.delay_ms,
        }),
      });
      const data = await res.json().catch(() => null);
      if (res.ok && data?.settings) {
        setReminderSettings(data.settings);
        if (data.preview) setReminderPreview(data.preview);
        setReminderNotice('Automatic day-prior reminder settings saved.');
      } else {
        const firstErr =
          data?.errors && typeof data.errors === 'object'
            ? Object.values(data.errors).flat().join(' ')
            : data?.message;
        setReminderError(firstErr || 'Could not save reminder settings.');
      }
    } catch {
      setReminderError('Network error while saving reminder settings.');
    } finally {
      setSavingReminders(false);
    }
  };

  const handleRunRemindersNow = async () => {
    setRunningReminders(true);
    setReminderError('');
    setReminderNotice('');
    try {
      const res = await fetch('/whatsapp/reminders/run-now', {
        method: 'POST',
        headers: readCsrfHeaders(true),
        credentials: 'same-origin',
      });
      const data = await res.json().catch(() => null);
      if (data?.settings) setReminderSettings(data.settings);
      if (data?.preview) setReminderPreview(data.preview);
      if (res.ok && data?.ok) {
        setReminderNotice(data.summary || 'Day-prior reminders processed.');
      } else {
        setReminderError(data?.summary || data?.message || 'Unable to send reminders right now.');
      }
    } catch {
      setReminderError('Network error while sending day-prior reminders.');
    } finally {
      setRunningReminders(false);
    }
  };

  // Auto-run due day-prior reminders once when admin opens this tab if server cron has not run them yet
  useEffect(() => {
    if (!isConnected || autoReminderAttemptedRef.current || !reminderSettings.enabled) return;
    if ((reminderPreview?.pending_count ?? 0) === 0) return;

    const tz = reminderSettings.timezone || 'Asia/Kolkata';
    let todayIso = '';
    let hhmm = '';
    try {
      const nowDate = new Date();
      todayIso = new Intl.DateTimeFormat('en-CA', { timeZone: tz, year: 'numeric', month: '2-digit', day: '2-digit' }).format(nowDate);
      hhmm = new Intl.DateTimeFormat('en-GB', { timeZone: tz, hour: '2-digit', minute: '2-digit', hour12: false }).format(nowDate);
    } catch {
      return;
    }

    if (reminderSettings.last_run_date === todayIso) return;
    if (hhmm < (reminderSettings.send_time || '09:00')) return;

    autoReminderAttemptedRef.current = true;
    handleRunRemindersNow();
  }, [isConnected, reminderSettings.enabled, reminderSettings.last_run_date, reminderSettings.send_time, reminderPreview?.pending_count]);

  return (
    <div className="d-flex flex-column gap-3">
      {/* Automatic Day-Prior Reminders Card (Review, Suture Removal, Stent Removal) */}
      <div className="bg-white rounded-3 border shadow-sm p-3 p-md-4">
        <div className="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
          <div>
            <h6 className="fw-bold text-dark mb-1 d-flex flex-wrap align-items-center gap-2">
              <span>
                <i className="bi bi-alarm-fill text-primary me-2"></i>
                Automatic Day-Prior Reminders (Review, Suture &amp; Stent Removal)
              </span>
              <span
                className={`badge rounded-pill border ${
                  schedulerActive
                    ? 'bg-success-subtle text-success border-success-subtle'
                    : 'bg-warning-subtle text-warning-emphasis border-warning-subtle'
                }`}
                style={{ fontSize: '0.68rem', fontWeight: 600 }}
                title={
                  schedulerActive
                    ? 'Server cron scheduler is actively ticking.'
                    : 'Server cron not detected yet — scheduled messages auto-send while this page is open. Enable `php artisan schedule:run` every minute on the server for unattended sending.'
                }
              >
                {schedulerActive ? 'Server Cron Active' : 'Cron Inactive (Keep Tab Open or Set Up Cron)'}
              </span>
            </h6>
            <p className="text-muted small mb-0">
              Automatically sends WhatsApp reminders 1 day before scheduled appointments using Extra Safe pacing
              (6.0s default) with duplicate prevention.
            </p>
          </div>
          <div className="form-check form-switch m-0">
            <input
              id="wa-auto-rem-enabled"
              className="form-check-input"
              type="checkbox"
              role="switch"
              checked={reminderSettings.enabled}
              onChange={(e) => setReminderSettings((p) => ({ ...p, enabled: e.target.checked }))}
            />
            <label className="form-check-label small fw-semibold" htmlFor="wa-auto-rem-enabled">
              {reminderSettings.enabled ? 'Auto-Send Enabled' : 'Paused'}
            </label>
          </div>
        </div>

        {reminderError && (
          <div className="alert alert-danger py-2 px-3 small mb-2">{reminderError}</div>
        )}
        {reminderNotice && (
          <div className="alert alert-success py-2 px-3 small mb-2">{reminderNotice}</div>
        )}

        <div className="row g-2 align-items-end mb-2">
          <div className="col-6 col-md-3 col-lg-2">
            <label className="form-label small fw-semibold mb-1">Daily Send Time</label>
            <input
              type="time"
              className="form-control form-control-sm"
              value={reminderSettings.send_time}
              onChange={(e) => setReminderSettings((p) => ({ ...p, send_time: e.target.value }))}
            />
          </div>
          <div className="col-6 col-md-4 col-lg-3">
            <label className="form-label small fw-semibold mb-1">Anti-Ban Pacing Speed</label>
            <select
              className="form-select form-select-sm"
              value={String(reminderSettings.delay_ms)}
              onChange={(e) => setReminderSettings((p) => ({ ...p, delay_ms: Number(e.target.value) }))}
            >
              <option value="6000">Extra Safe — 6.0s delay (Default)</option>
              <option value="4000">Gentle — 4.0s delay</option>
              <option value="2500">Safe — 2.5s delay</option>
            </select>
          </div>
          <div className="col-12 col-md-5 col-lg-7 d-flex flex-wrap align-items-center gap-3 pt-2">
            <div className="form-check m-0">
              <input
                id="wa-rem-review"
                className="form-check-input"
                type="checkbox"
                checked={reminderSettings.send_review}
                onChange={(e) => setReminderSettings((p) => ({ ...p, send_review: e.target.checked }))}
              />
              <label className="form-check-label small" htmlFor="wa-rem-review">Review / Follow-Up</label>
            </div>
            <div className="form-check m-0">
              <input
                id="wa-rem-suture"
                className="form-check-input"
                type="checkbox"
                checked={reminderSettings.send_suture_removal}
                onChange={(e) => setReminderSettings((p) => ({ ...p, send_suture_removal: e.target.checked }))}
              />
              <label className="form-check-label small" htmlFor="wa-rem-suture">Suture Removal</label>
            </div>
            <div className="form-check m-0">
              <input
                id="wa-rem-stent"
                className="form-check-input"
                type="checkbox"
                checked={reminderSettings.send_stent_removal}
                onChange={(e) => setReminderSettings((p) => ({ ...p, send_stent_removal: e.target.checked }))}
              />
              <label className="form-check-label small" htmlFor="wa-rem-stent">Stent Removal</label>
            </div>
          </div>
        </div>

        <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 p-2 px-3 bg-light rounded-3 border small mb-2">
          <div className="d-flex flex-wrap align-items-center gap-2">
            <span className="fw-semibold text-dark">
              Tomorrow ({reminderPreview?.target_date_display || '—'}):
            </span>
            <span className="badge bg-primary text-white">
              {reminderPreview?.pending_count ?? 0} Due
            </span>
            <span className="badge bg-white text-dark border">
              Review: {reminderPreview?.counts_by_type?.review ?? 0}
            </span>
            <span className="badge bg-white text-dark border">
              Suture: {reminderPreview?.counts_by_type?.suture_removal ?? 0}
            </span>
            <span className="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
              Stent: {reminderPreview?.counts_by_type?.stent_removal ?? 0}
            </span>
            {(reminderPreview?.already_sent_count ?? 0) > 0 && (
              <span className="badge bg-success-subtle text-success border border-success-subtle">
                {reminderPreview?.already_sent_count} Already Sent
              </span>
            )}
            {(reminderPreview?.invalid_phone_count ?? 0) > 0 && (
              <span className="badge bg-white text-muted border">
                {reminderPreview?.invalid_phone_count} No Phone
              </span>
            )}
          </div>
          <div className="d-flex flex-wrap align-items-center gap-2">
            {(reminderPreview?.sample?.length ?? 0) > 0 && (
              <button
                type="button"
                className="btn btn-link btn-sm p-0 text-decoration-none"
                onClick={() => setShowReminderSample((v) => !v)}
              >
                {showReminderSample ? 'Hide Preview' : 'Preview List'}
              </button>
            )}
            <button
              type="button"
              className="btn btn-sm btn-primary"
              disabled={savingReminders}
              onClick={handleSaveReminderSettings}
            >
              {savingReminders ? 'Saving...' : 'Save Settings'}
            </button>
            <button
              type="button"
              className="btn btn-sm btn-outline-success fw-semibold"
              disabled={!isConnected || runningReminders || (reminderPreview?.pending_count ?? 0) === 0}
              onClick={handleRunRemindersNow}
            >
              {runningReminders ? 'Sending...' : 'Send Tomorrow Now'}
            </button>
          </div>
        </div>

        {showReminderSample && (reminderPreview?.sample?.length ?? 0) > 0 && (
          <div className="table-responsive bg-white border rounded-2 mb-2">
            <table className="table table-sm mb-0" style={{ fontSize: '0.78rem' }}>
              <thead className="table-light">
                <tr>
                  <th>Patient</th>
                  <th>Type</th>
                  <th>Consultant</th>
                  <th>Mobile</th>
                </tr>
              </thead>
              <tbody>
                {reminderPreview!.sample.map((row) => (
                  <tr key={`${row.admission_id}-${row.type}`}>
                    <td className="fw-semibold">{row.patient_name}</td>
                    <td>{row.type_label}</td>
                    <td>{row.doctor_name || '—'}</td>
                    <td className="font-monospace text-success">{formatWhatsAppPhoneDisplay(row.phone_normalized)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}

        {reminderSettings.last_summary && (
          <div className="text-muted" style={{ fontSize: '0.75rem' }}>
            <i className="bi bi-clock-history me-1"></i>
            Last run: {reminderSettings.last_summary}
            {reminderSettings.last_run_at ? ` (${formatDateTime(reminderSettings.last_run_at)})` : ''}
          </div>
        )}
      </div>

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
                  <span className="badge bg-light text-dark border d-inline-flex align-items-center gap-1">
                    {activeBroadcast.attachment_is_image &&
                      isSafeUrl(activeBroadcast.attachment_url) &&
                      !failedPreviewUrls[activeBroadcast.attachment_url!] && (
                        <img
                          src={activeBroadcast.attachment_url!}
                          alt={activeBroadcast.attachment_name}
                          onError={() =>
                            setFailedPreviewUrls((p) => ({ ...p, [activeBroadcast.attachment_url!]: true }))
                          }
                          onClick={() => onPreviewImage?.(activeBroadcast.attachment_url!, activeBroadcast.attachment_name!)}
                          className="rounded-1 border"
                          style={{ width: 20, height: 20, objectFit: 'cover', cursor: 'zoom-in' }}
                        />
                      )}
                    <i className={`bi ${activeBroadcast.attachment_is_image ? 'bi-image' : 'bi-paperclip'}`}></i>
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
              <label className="form-label small fw-semibold mb-1">Recipient Group / Scope</label>
              <select className="form-select form-select-sm" value={scope} onChange={(e) => setScope(e.target.value)}>
                <optgroup label="Patient Groups">
                  <option value="all">{SCOPE_LABELS.all}</option>
                  <option value="current_month">{SCOPE_LABELS.current_month}</option>
                  <option value="discharged">{SCOPE_LABELS.discharged}</option>
                  <option value="inpatients">{SCOPE_LABELS.inpatients}</option>
                  <option value="custom_dates">{SCOPE_LABELS.custom_dates}</option>
                </optgroup>
                <optgroup label="Staff Groups">
                  <option value="clinical_staff">{SCOPE_LABELS.clinical_staff}</option>
                  <option value="other_staff">{SCOPE_LABELS.other_staff}</option>
                  <option value="all_staff">{SCOPE_LABELS.all_staff}</option>
                </optgroup>
                <optgroup label="WhatsApp Groups">
                  <option value="whatsapp_group">{SCOPE_LABELS.whatsapp_group}</option>
                </optgroup>
                <optgroup label="Testing">
                  <option value="custom_numbers">{SCOPE_LABELS.custom_numbers}</option>
                </optgroup>
              </select>
            </div>

            {scope !== 'custom_numbers' && scope !== 'whatsapp_group' && !STAFF_SCOPES.has(scope) && (
              <>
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
              </>
            )}

            <div className="col-12 col-md-6 col-lg-3">
              <label className="form-label small fw-semibold mb-1">Anti-Ban Pacing Speed</label>
              <select
                className="form-select form-select-sm"
                value={String(delayMs)}
                onChange={(e) => setDelayMs(Number(e.target.value))}
              >
                <option value="6000">Extra Safe — 6.0s delay (Default)</option>
                <option value="4000">Gentle — 4.0s delay</option>
                <option value="2500">Safe — 2.5s delay</option>
              </select>
            </div>

            <div className="col-12 col-md-6 col-lg-3">
              <label className="form-label small fw-semibold mb-1">Schedule Date &amp; Time (Optional)</label>
              <input
                type="datetime-local"
                className="form-control form-control-sm"
                value={scheduledAt}
                onChange={(e) => setScheduledAt(e.target.value)}
                title="Leave blank to send immediately"
              />
            </div>

            {STAFF_SCOPES.has(scope) && (
              <div className="col-12 col-lg-5 d-flex align-items-end">
                <div
                  className="rounded-2 bg-primary-subtle text-primary-emphasis border border-primary-subtle py-1 px-2 small w-100"
                  style={{ lineHeight: 1.35 }}
                >
                  <i className="bi bi-people-fill me-1"></i>
                  {STAFF_SCOPE_DESCRIPTIONS[scope]}
                </div>
              </div>
            )}

            {scope === 'custom_numbers' && (
              <div className="col-12 col-lg-5 d-flex align-items-end">
                <div
                  className="rounded-2 bg-info-subtle text-info-emphasis border border-info-subtle py-1 px-2 small w-100"
                  style={{ lineHeight: 1.35 }}
                >
                  <i className="bi bi-flask me-1"></i>
                  <strong>Test Mode:</strong> Real patient records untouched (max 100 numbers).
                </div>
              </div>
            )}

            {scope === 'whatsapp_group' && (
              <div className="col-12">
                <div className="alert alert-warning py-2 px-3 small mb-2 d-flex align-items-start gap-2">
                  <i className="bi bi-shield-exclamation flex-shrink-0 mt-1"></i>
                  <div>
                    <strong>Anti-Ban Reminder:</strong> Messaging group members privately (1-to-1) carries higher spam-report risk than messaging saved patients. Keep <strong>Extra Safe (6.0s+)</strong> pacing, exclude admins if not needed, and send in small batches.
                  </div>
                </div>

                <div className="row g-2 align-items-end mb-2">
                  <div className="col-12 col-md-6">
                    <label className="form-label small fw-semibold mb-1">
                      Select Joined WhatsApp Group *
                    </label>
                    <div className="d-flex gap-2">
                      <select
                        className="form-select form-select-sm"
                        value={selectedGroupJid}
                        disabled={!isConnected || loadingGroups}
                        onChange={(e) => {
                          setSelectedGroupJid(e.target.value);
                          setExcludedGroupPhones({});
                          setGroupMemberSearch('');
                        }}
                      >
                        {waGroups.length === 0 ? (
                          <option value="">
                            {!isConnected
                              ? 'Connect WhatsApp QR first...'
                              : loadingGroups
                              ? 'Loading groups...'
                              : 'No joined groups found'}
                          </option>
                        ) : (
                          waGroups.map((g) => (
                            <option key={g.id} value={g.id}>
                              {g.subject} ({g.resolvable_count} sendable / {g.size} total)
                              {g.is_announce ? ' [Announce]' : ''}
                              {g.is_community ? ' [Community]' : ''}
                            </option>
                          ))
                        )}
                      </select>
                      <button
                        type="button"
                        className="btn btn-sm btn-outline-primary flex-shrink-0"
                        disabled={!isConnected || loadingGroups}
                        onClick={loadWhatsappGroups}
                        title="Refresh joined groups from WhatsApp"
                      >
                        {loadingGroups ? (
                          <span className="spinner-border spinner-border-sm" role="status" />
                        ) : (
                          <i className="bi bi-arrow-clockwise"></i>
                        )}
                      </button>
                    </div>
                  </div>

                  <div className="col-12 col-md-6 d-flex flex-wrap align-items-center gap-3 pb-1">
                    <div className="form-check mb-0">
                      <input
                        id="wa-exclude-group-admins"
                        type="checkbox"
                        className="form-check-input"
                        checked={excludeGroupAdmins}
                        onChange={(e) => setExcludeGroupAdmins(e.target.checked)}
                      />
                      <label htmlFor="wa-exclude-group-admins" className="form-check-label small fw-semibold">
                        Skip Group Admins
                        {selectedGroup ? ` (${selectedGroup.admin_count})` : ''}
                      </label>
                    </div>
                    {selectedGroup && selectedGroup.hidden_count > 0 && (
                      <span className="badge bg-secondary-subtle text-secondary border small">
                        {selectedGroup.hidden_count} hidden phone(s) skipped
                      </span>
                    )}
                  </div>
                </div>

                {groupsError && (
                  <div className="alert alert-danger py-1 px-2 small mb-2">{groupsError}</div>
                )}

                {selectedGroup && (
                  <div className="bg-white border rounded-2 p-2">
                    <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                      <input
                        type="text"
                        className="form-control form-control-sm"
                        style={{ maxWidth: 260 }}
                        placeholder="Search member name or phone..."
                        value={groupMemberSearch}
                        onChange={(e) => setGroupMemberSearch(e.target.value)}
                      />
                      <div className="d-flex align-items-center gap-2">
                        <button
                          type="button"
                          className="btn btn-link btn-sm p-0 text-decoration-none"
                          style={{ fontSize: '0.75rem' }}
                          onClick={() => setExcludedGroupPhones({})}
                        >
                          Select All
                        </button>
                        <span className="text-muted small">&bull;</span>
                        <button
                          type="button"
                          className="btn btn-link btn-sm text-danger p-0 text-decoration-none"
                          style={{ fontSize: '0.75rem' }}
                          onClick={() => {
                            const next: Record<string, boolean> = {};
                            selectedGroup.members.forEach((m) => {
                              next[m.phone] = true;
                            });
                            setExcludedGroupPhones(next);
                          }}
                        >
                          Clear All
                        </button>
                      </div>
                    </div>

                    <div
                      className="border rounded-2 overflow-auto"
                      style={{ maxHeight: 210 }}
                    >
                      {visibleGroupMembers.length === 0 ? (
                        <div className="text-center text-muted small py-3">
                          No matching sendable members in this group.
                        </div>
                      ) : (
                        visibleGroupMembers.map((member) => {
                          const isChecked = !excludedGroupPhones[member.phone];
                          return (
                            <label
                              key={member.phone}
                              className="d-flex align-items-center justify-content-between px-2 py-1 border-bottom small mb-0"
                              style={{ cursor: 'pointer' }}
                            >
                              <span className="d-flex align-items-center gap-2">
                                <input
                                  type="checkbox"
                                  className="form-check-input mt-0"
                                  checked={isChecked}
                                  onChange={(e) => {
                                    const checked = e.target.checked;
                                    setExcludedGroupPhones((prev) => {
                                      const copy = { ...prev };
                                      if (checked) {
                                        delete copy[member.phone];
                                      } else {
                                        copy[member.phone] = true;
                                      }
                                      return copy;
                                    });
                                  }}
                                />
                                <span className="fw-semibold text-dark">{member.name}</span>
                                {member.is_admin && (
                                  <span className="badge bg-primary-subtle text-primary border border-primary-subtle" style={{ fontSize: '0.65rem' }}>
                                    {member.role}
                                  </span>
                                )}
                              </span>
                              <span className="font-monospace text-success" style={{ fontSize: '0.75rem' }}>
                                {formatWhatsAppPhoneDisplay(member.phone)}
                              </span>
                            </label>
                          );
                        })
                      )}
                    </div>
                  </div>
                )}
              </div>
            )}

            {scope === 'custom_numbers' && (
              <div className="col-12">
                <div className="d-flex justify-content-between align-items-center mb-1">
                  <label className="form-label small fw-semibold mb-0">
                    Custom Test WhatsApp Numbers *
                  </label>
                  {customNumbers.trim() && (
                    <button
                      type="button"
                      className="btn btn-link btn-sm text-danger p-0 text-decoration-none"
                      style={{ fontSize: '0.75rem' }}
                      onClick={() => setCustomNumbers('')}
                    >
                      Clear Numbers
                    </button>
                  )}
                </div>
                <textarea
                  className="form-control form-control-sm font-monospace"
                  rows={3}
                  maxLength={4000}
                  value={customNumbers}
                  onChange={(e) => setCustomNumbers(e.target.value)}
                  placeholder={'Enter 1 number per line or comma-separated:\n9876543210\nSabari: 9443322110\n+91 91234 56789 - Test Staff'}
                />
                <div className="text-muted mt-1" style={{ fontSize: '0.73rem' }}>
                  Optional names (e.g. <code>Name: 9876543210</code>) personalize <code>{'{patient_name}'}</code>.
                  Saved locally in your browser for quick repeat testing; duplicates are merged automatically.
                </div>
              </div>
            )}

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
                {showSampleList
                  ? 'Hide Recipient Preview'
                  : `Preview First ${preview.sample.length} ${STAFF_SCOPES.has(scope) ? 'Staff Members' : scope === 'whatsapp_group' ? 'Group Members' : scope === 'custom_numbers' ? 'Recipients' : 'Patients'}`}
              </button>
            )}
          </div>

          {showSampleList && preview.sample.length > 0 && (
            <div className="table-responsive mt-2 bg-white border rounded-2">
              <table className="table table-sm mb-0" style={{ fontSize: '0.78rem' }}>
                <thead className="table-light">
                  <tr>
                    <th>{STAFF_SCOPES.has(scope) ? 'Staff Name' : 'Patient Name'}</th>
                    <th>{STAFF_SCOPES.has(scope) ? 'Group / Role' : 'UHID / IP'}</th>
                    <th>{STAFF_SCOPES.has(scope) ? 'Department' : 'Consultant'}</th>
                    <th>WhatsApp Mobile</th>
                  </tr>
                </thead>
                <tbody>
                  {preview.sample.map((row) => (
                    <tr key={`${row.admission_id ?? row.uhid}-${row.phone_normalized}`}>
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
                      setHeadline(preset.headline);
                      setMessageText(preset.message);
                      setFooterText(preset.footer);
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
                        setHeadline('');
                        setMessageText(tpl.body);
                        setFooterText('');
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
              <label className="form-label small fw-semibold mb-1">
                Card Headline <span className="text-muted fw-normal">(Bold &amp; Italic top line)</span>
              </label>
              <input
                type="text"
                className="form-control form-control-sm"
                maxLength={160}
                value={headline}
                onChange={(e) => setHeadline(e.target.value)}
                placeholder="e.g. 🌾 Celebrate Pongal with Guru Hospital! 🌟"
              />
            </div>

            <div className="mb-2">
              <div className="d-flex flex-wrap justify-content-between align-items-center gap-1 mb-1">
                <label className="form-label small fw-semibold mb-0">Personalized Greeting Body *</label>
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
                rows={3}
                maxLength={3500}
                value={messageText}
                onChange={(e) => setMessageText(e.target.value)}
                placeholder="Write a warm hospital greeting using {patient_name}... (use *bold* or _italic_)"
              />
            </div>

            <div className="row g-2 mb-2">
              <div className="col-12 col-sm-6">
                <div className="d-flex justify-content-between align-items-center mb-1">
                  <label htmlFor="wa-footer-text" className="form-label small fw-semibold mb-0">
                    Footer / Unsubscribe Line
                  </label>
                  <div className="form-check mb-0 d-flex align-items-center gap-1">
                    <input
                      id="wa-include-footer"
                      type="checkbox"
                      className="form-check-input mt-0"
                      checked={includeFooter}
                      onChange={(e) => setIncludeFooter(e.target.checked)}
                    />
                    <label
                      htmlFor="wa-include-footer"
                      className="form-check-label text-muted"
                      style={{ fontSize: '0.72rem' }}
                    >
                      {includeFooter ? 'Enabled' : 'Disabled'}
                    </label>
                  </div>
                </div>
                <input
                  id="wa-footer-text"
                  type="text"
                  className="form-control form-control-sm"
                  maxLength={120}
                  value={footerText}
                  disabled={!includeFooter}
                  onChange={(e) => setFooterText(e.target.value)}
                  placeholder={includeFooter ? 'e.g. Reply STOP to unsubscribe' : 'Footer disabled'}
                />
              </div>
              <div className="col-12 col-sm-6">
                <label className="form-label small fw-semibold mb-1">
                  Action Link Label <span className="text-muted fw-normal">(Optional)</span>
                </label>
                <input
                  type="text"
                  className="form-control form-control-sm"
                  maxLength={40}
                  value={ctaLabel}
                  onChange={(e) => setCtaLabel(e.target.value)}
                  placeholder="e.g. Explore More"
                />
              </div>
              <div className="col-12">
                <label className="form-label small fw-semibold mb-1">
                  Action Link URL <span className="text-muted fw-normal">(Optional, https://...)</span>
                </label>
                <input
                  type="url"
                  className="form-control form-control-sm"
                  maxLength={300}
                  value={ctaUrl}
                  onChange={(e) => setCtaUrl(e.target.value)}
                  placeholder="https://guruhospital.example"
                />
              </div>
              <div className="col-12">
                <label className="form-label small fw-semibold mb-1">
                  Hospital Contact Number <span className="text-muted fw-normal">(Added at bottom)</span>
                </label>
                <input
                  type="text"
                  className="form-control form-control-sm"
                  maxLength={120}
                  value={contactNumber}
                  onChange={(e) => setContactNumber(e.target.value)}
                  placeholder="e.g. 04342-262266 | +91-7418084266"
                />
              </div>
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
                  disabled={preparingAttachment}
                  onChange={async (e) => {
                    const picked = e.target.files?.[0] || null;
                    setActionError(null);
                    setAttachmentNote('');
                    if (!picked) {
                      setAttachmentFile(null);
                      return;
                    }
                    const isImage = /^image\/(jpe?g|png|webp)$/i.test(picked.type);
                    if (!isImage && picked.size > MAX_UPLOAD_BYTES) {
                      setAttachmentFile(null);
                      e.target.value = '';
                      setActionError(
                        `Attachment "${picked.name}" is ${formatFileSize(picked.size)}. Maximum allowed PDF size is 10 MB.`
                      );
                      return;
                    }
                    if (isImage && picked.size > IMAGE_OPTIMIZE_THRESHOLD_BYTES) {
                      setPreparingAttachment(true);
                      const result = await optimizeGreetingImage(picked);
                      setPreparingAttachment(false);
                      setAttachmentFile(result.file);
                      if (result.optimizedFrom) {
                        setAttachmentNote(
                          `Optimized for WhatsApp: ${formatFileSize(result.file.size)} (compressed from ${formatFileSize(result.optimizedFrom)}).`
                        );
                      } else {
                        setAttachmentNote(`Selected: ${formatFileSize(result.file.size)}.`);
                      }
                      return;
                    }
                    setAttachmentFile(picked);
                    setAttachmentNote(`Selected: ${formatFileSize(picked.size)}.`);
                  }}
                />
                {attachmentFile && (
                  <button
                    type="button"
                    className="btn btn-outline-danger btn-sm"
                    onClick={() => {
                      setAttachmentFile(null);
                      setAttachmentNote('');
                      if (fileInputRef.current) fileInputRef.current.value = '';
                    }}
                  >
                    Clear
                  </button>
                )}
              </div>
              {preparingAttachment && (
                <div className="text-primary mt-1" style={{ fontSize: '0.73rem' }}>
                  Optimizing large greeting image for fast upload...
                </div>
              )}
              {!preparingAttachment && attachmentNote && (
                <div className="text-muted mt-1" style={{ fontSize: '0.73rem' }}>
                  {attachmentNote}
                </div>
              )}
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
                className="rounded-3 bg-white border shadow-sm overflow-hidden small"
                style={{ maxWidth: 340, color: '#0f172a' }}
              >
                {attachmentPreviewUrl && attachmentFile && (
                  <button
                    type="button"
                    onClick={() => onPreviewImage?.(attachmentPreviewUrl, attachmentFile.name)}
                    className="d-block p-0 border-0 bg-transparent text-start w-100"
                    style={{ cursor: 'zoom-in' }}
                    title="Click to preview greeting card image"
                  >
                    <img
                      src={attachmentPreviewUrl}
                      alt={attachmentFile.name}
                      className="d-block w-100"
                      style={{
                        maxHeight: 200,
                        objectFit: 'cover',
                        backgroundColor: '#f8fafc',
                      }}
                    />
                  </button>
                )}
                {!attachmentPreviewUrl && attachmentFile && (
                  <div className="px-3 pt-2 fw-semibold text-success text-break">
                    <i className="bi bi-file-earmark-pdf me-1"></i> {attachmentFile.name}
                  </div>
                )}
                <div className="px-3 py-2 d-flex flex-column gap-1">
                  {renderedHeadline && (
                    <div className="fw-bold fst-italic" style={{ fontSize: '0.9rem', lineHeight: 1.35 }}>
                      {renderedHeadline}
                    </div>
                  )}
                  <div style={{ lineHeight: 1.4 }}>
                    {renderedBody ? (
                      <WhatsappFormattedText text={renderedBody} />
                    ) : (
                      <span className="text-muted">Enter a greeting message to preview.</span>
                    )}
                  </div>
                  {renderedFooter && (
                    <div className="text-muted mt-1" style={{ fontSize: '0.75rem' }}>
                      {renderedFooter}
                    </div>
                  )}
                </div>
                {hasValidCtaUrl && (
                  <div className="border-top py-2 px-3 text-center fw-semibold text-success">
                    <a
                      href={ctaUrl.trim()}
                      target="_blank"
                      rel="noreferrer"
                      className="text-success text-decoration-none d-inline-flex align-items-center gap-1"
                    >
                      <i className="bi bi-box-arrow-up-right"></i>
                      <span>{ctaLabel.trim() || 'Explore More'}</span>
                    </a>
                  </div>
                )}
                {contactNumber.trim() && (
                  <div className="border-top bg-light-subtle px-3 py-2 text-center text-dark" style={{ fontSize: '0.78rem' }}>
                    📞 <strong>Contact:</strong> {contactNumber.trim()}
                  </div>
                )}
              </div>
              <div className="text-muted mt-2" style={{ fontSize: '0.72rem', lineHeight: 1.35 }}>
                Sample target:{' '}
                <strong>{preview.sample[0]?.patient_name || 'Sample Patient'}</strong>
                {preview.sample[0] ? ` (${formatWhatsAppPhoneDisplay(preview.sample[0].phone_normalized)})` : ''}
                {hasValidCtaUrl && (
                  <div className="mt-1">
                    <i className="bi bi-info-circle me-1"></i>
                    On linked WhatsApp Web, the action link sends as a clickable URL line inside the caption. Native Meta button cards require the Official WhatsApp Business Cloud API.
                  </div>
                )}
              </div>
            </div>

            <button
              type="button"
              disabled={
                (!isConnected && !scheduledAt.trim()) ||
                (!scheduledAt.trim() && Boolean(isRunningOrPaused)) ||
                preview.unique_count === 0 ||
                !messageText.trim() ||
                !title.trim()
              }
              onClick={() => setConfirmOpen(true)}
              className={`btn w-100 py-2 fw-bold shadow-sm d-flex align-items-center justify-content-center gap-2 ${
                scheduledAt.trim() ? 'btn-primary' : 'btn-success'
              }`}
            >
              <i className={`bi ${scheduledAt.trim() ? 'bi-calendar-check-fill' : 'bi-send-check-fill'}`}></i>
              <span>
                {!scheduledAt.trim() && isRunningOrPaused
                  ? 'Broadcast In Progress Above...'
                  : scheduledAt.trim()
                  ? `Schedule for ${preview.unique_count} Recipient${preview.unique_count === 1 ? '' : 's'} (${formatDateTime(scheduledAt)})`
                  : scope === 'whatsapp_group'
                  ? `Send Individually to ${preview.unique_count} Group Member${preview.unique_count === 1 ? '' : 's'}`
                  : scope === 'custom_numbers'
                  ? `Send Test Greeting to ${preview.unique_count} Number${preview.unique_count === 1 ? '' : 's'}`
                  : STAFF_SCOPES.has(scope)
                  ? `Send Message to ${preview.unique_count} Staff Member${preview.unique_count === 1 ? '' : 's'}`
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
                        <div className="d-flex align-items-center gap-2 mt-1">
                          {b.attachment_is_image && b.attachment_url && !failedPreviewUrls[b.attachment_url] && (
                            <button
                              type="button"
                              onClick={() => onPreviewImage?.(b.attachment_url!, b.attachment_name!)}
                              className="p-0 border-0 bg-transparent flex-shrink-0"
                              style={{ cursor: 'zoom-in' }}
                              title="Click to preview greeting card"
                            >
                              <img
                                src={isSafeUrl(b.attachment_url) ? b.attachment_url! : undefined}
                                alt={b.attachment_name}
                                onError={() =>
                                  setFailedPreviewUrls((p) => ({ ...p, [b.attachment_url!]: true }))
                                }
                                className="rounded-2 border"
                                style={{ width: 40, height: 40, objectFit: 'cover' }}
                              />
                            </button>
                          )}
                          <div className="small text-primary text-break">
                            {isSafeUrl(b.attachment_url) ? (
                              <a href={b.attachment_url!} target="_blank" rel="noreferrer" className="text-primary text-decoration-none">
                                <i className={`bi ${b.attachment_is_image ? 'bi-image' : 'bi-paperclip'} me-1`}></i>
                                {b.attachment_name}
                              </a>
                            ) : (
                              <>
                                <i className={`bi ${b.attachment_is_image ? 'bi-image' : 'bi-paperclip'} me-1`}></i>
                                {b.attachment_name}
                              </>
                            )}
                          </div>
                        </div>
                      )}
                    </td>
                    <td>
                      <div>{SCOPE_LABELS[b.scope] || b.scope}</div>
                      <div className="small text-muted">
                        {b.total_recipients}{' '}
                        {STAFF_SCOPES.has(b.scope)
                          ? 'unique staff'
                          : b.scope === 'whatsapp_group'
                          ? `group members${b.filter_consultant ? ` (${b.filter_consultant})` : ''}`
                          : b.scope === 'custom_numbers'
                          ? 'test numbers'
                          : 'unique patients'}
                      </div>
                    </td>
                    <td>
                      <span className="text-success fw-semibold">{b.sent_count} sent</span>
                      {b.failed_count > 0 && <span className="text-danger ms-2">{b.failed_count} failed</span>}
                      {b.skipped_count > 0 && <span className="text-muted ms-2">{b.skipped_count} skipped</span>}
                    </td>
                    <td>
                      <span
                        className={`badge border text-uppercase ${
                          b.status === 'scheduled'
                            ? 'bg-primary-subtle text-primary border-primary-subtle'
                            : b.status === 'completed'
                            ? 'bg-success-subtle text-success border-success-subtle'
                            : 'bg-light text-dark'
                        }`}
                      >
                        {b.status}
                      </span>
                      {b.status === 'scheduled' && (
                        <>
                          {(b.is_due || (b.scheduled_at && Date.parse(b.scheduled_at) <= Date.now())) && !isConnected && (
                            <div className="text-danger mt-1" style={{ fontSize: '0.68rem' }}>
                              Overdue — connect QR to send
                            </div>
                          )}
                          <div className="d-flex gap-1 mt-1">
                            <button
                              type="button"
                              className="btn btn-sm btn-outline-success py-0 px-2"
                              style={{ fontSize: '0.7rem' }}
                              disabled={!isConnected || Boolean(isRunningOrPaused)}
                              onClick={() => handleScheduledAction(b.id, 'send-now')}
                            >
                              Send Now
                            </button>
                            <button
                              type="button"
                              className="btn btn-sm btn-outline-danger py-0 px-2"
                              style={{ fontSize: '0.7rem' }}
                              onClick={() => handleScheduledAction(b.id, 'cancel')}
                            >
                              Cancel
                            </button>
                          </div>
                        </>
                      )}
                    </td>
                    <td className="small text-muted">
                      {b.sender_name} &bull;{' '}
                      {b.status === 'scheduled' && b.scheduled_at
                        ? `Scheduled: ${formatDateTime(b.scheduled_at)}`
                        : b.started_at
                        ? formatDateTime(b.started_at)
                        : '—'}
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
                  <strong className="text-dark">
                    {preview.unique_count} unique{' '}
                    {scope === 'whatsapp_group'
                      ? `group member(s)${selectedGroup ? ` from "${selectedGroup.subject}"` : ''}`
                      : scope === 'custom_numbers'
                      ? 'test number(s)'
                      : STAFF_SCOPES.has(scope)
                      ? 'staff member(s)'
                      : 'patients'}
                  </strong>{' '}
                  under scope <strong className="text-dark">{SCOPE_LABELS[scope] || scope}</strong>.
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

                {attachmentPreviewUrl && attachmentFile && (
                  <div className="mb-2 text-center">
                    <img
                      src={attachmentPreviewUrl}
                      alt={attachmentFile.name}
                      className="rounded-2 border img-fluid"
                      style={{ maxHeight: 180, objectFit: 'contain' }}
                    />
                  </div>
                )}

                <div className="p-2 bg-light rounded-3 border small" style={{ whiteSpace: 'pre-wrap' }}>
                  <WhatsappFormattedText text={renderedPreview} />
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
