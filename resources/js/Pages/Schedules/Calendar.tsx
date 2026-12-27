import React, { useEffect, useMemo, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import { downloadReportFile } from '../../utils/reportDownload';
import { useClinicalWorkflowOptions } from '../../hooks/useClinicalWorkflowOptions';
import { sanitizeTelHref } from '../../utils/inputNormalizers';
import { openDocumentPreview } from '../../utils/documentPreviewModal';
import {
  buildFollowUpReminderMessage,
  formatWhatsAppPhoneDisplay,
  normalizeWhatsAppPhone,
  sendWhatsAppInApp,
} from '../../utils/whatsappFormatter';

export type ScheduleType = 'stent_removal' | 'review' | 'suture_removal';

export interface ScheduleEvent {
  id: string;
  admission_id: number;
  type: ScheduleType;
  type_label: string;
  scheduled_date: string;
  scheduled_date_display: string;
  day_short: string;
  day_full: string;
  is_estimated: boolean;
  is_overdue: boolean;
  is_today: boolean;
  source_note: string;
  patient_name: string;
  uhid: string;
  ip_no: string;
  mrd_no: string;
  age: string | null;
  sex: string | null;
  contact: string | null;
  attender_name: string | null;
  attender_relation: string | null;
  doctor_name: string;
  doctors: string[];
  department: string | null;
  procedure_done: string | null;
  diagnosis: string | null;
  discharge_at: string | null;
  follow_up: string | null;
  discharge_advice: string | null;
  stent_removal_date: string | null;
  suture_removal_date: string | null;
  surgery_type: string;
  format: string;
  status: string;
}

interface DayCell {
  date: string;
  label: string;
  display: string;
  dayShort: string;
  dayFull: string;
  dayNum: string;
  isToday: boolean;
  inCurrentMonth: boolean;
  weekend: boolean;
}

interface CalendarWeek {
  weekStart: string;
  weekEnd: string;
  weekLabel: string;
  days: DayCell[];
}

interface DoctorGroup {
  doctor_name: string;
  department: string | null;
  total_count: number;
  counts: {
    stent_removal: number;
    review: number;
    suture_removal: number;
    overdue: number;
    today: number;
  };
  daily_counts: Record<
    string,
    { total: number; stent_removal: number; review: number; suture_removal: number }
  >;
  days: Record<string, ScheduleEvent[]>;
  events: ScheduleEvent[];
}

interface SummaryCounts {
  total: number;
  stent_removal: number;
  review: number;
  suture_removal: number;
  overdue: number;
  today: number;
  doctors_count: number;
}

interface CalendarPayload {
  view: 'month' | 'week';
  today: string;
  timezone: string;
  monthKey: string;
  monthLabel: string;
  prevMonthKey: string;
  nextMonthKey: string;
  weekStart: string;
  weekEnd: string;
  weekLabel: string;
  weekFilenameSlug: string;
  prevWeekStart: string;
  nextWeekStart: string;
  currentWeekStart: string;
  currentMonthKey: string;
  weekDays: DayCell[];
  calendarWeeks: CalendarWeek[];
  events: ScheduleEvent[];
  weeklyEvents: ScheduleEvent[];
  eventsByDate: Record<string, ScheduleEvent[]>;
  doctorGroups: DoctorGroup[];
  summary: SummaryCounts;
  monthSummary: SummaryCounts;
  weekSummary: SummaryCounts;
  availableDoctors: string[];
  filters: {
    view: 'month' | 'week';
    month: string;
    week: string;
    type: string;
    doctor: string;
    surgery_type: string;
    search: string;
  };
}

interface Props {
  calendar: CalendarPayload;
}

const TYPE_META: Record<
  ScheduleType,
  {
    label: string;
    shortLabel: string;
    bg: string;
    border: string;
    color: string;
    icon: string;
    dotClass: string;
  }
> = {
  stent_removal: {
    label: 'Stent Removal',
    shortLabel: 'Stent',
    bg: '#fef3c7',
    border: '#fcd34d',
    color: '#92400e',
    icon: 'bi-capsule',
    dotClass: 'fg-cal-dot-stent',
  },
  review: {
    label: 'Review / Follow-Up',
    shortLabel: 'Review',
    bg: '#e0f2fe',
    border: '#7dd3fc',
    color: '#075985',
    icon: 'bi-clipboard2-pulse',
    dotClass: 'fg-cal-dot-review',
  },
  suture_removal: {
    label: 'Suture Removal',
    shortLabel: 'Suture',
    bg: '#d1fae5',
    border: '#6ee7b7',
    color: '#065f46',
    icon: 'bi-bandaid',
    dotClass: 'fg-cal-dot-suture',
  },
};

function formatHumanDate(isoDate: string): string {
  if (!isoDate) return '';
  const d = new Date(`${isoDate}T00:00:00`);
  if (Number.isNaN(d.getTime())) return isoDate;
  return d.toLocaleDateString('en-GB', {
    weekday: 'short',
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  });
}

function getDefaultMobileDate(calendar: CalendarPayload): string {
  if (calendar.today && calendar.today.startsWith(calendar.monthKey)) {
    return calendar.today;
  }
  const firstMonthEvent = calendar.events.find((ev) =>
    ev.scheduled_date.startsWith(calendar.monthKey)
  );
  if (firstMonthEvent) {
    return firstMonthEvent.scheduled_date;
  }
  return `${calendar.monthKey}-01`;
}

function ScheduleEventCard({
  ev,
  showDoctor = true,
  showDate = true,
  onSendWhatsApp,
  sendingWhatsAppId,
}: {
  ev: ScheduleEvent;
  showDoctor?: boolean;
  showDate?: boolean;
  onSendWhatsApp?: (ev: ScheduleEvent) => void;
  sendingWhatsAppId?: string | null;
}) {
  const meta = TYPE_META[ev.type];
  const demographics = [ev.age ? `${ev.age} Yrs` : null, ev.sex].filter(Boolean).join(' • ');

  return (
    <div
      className={`fg-cal-event-card ${ev.is_today ? 'is-today' : ''}`}
    >
      <div className="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
        <div className="d-flex flex-wrap align-items-center gap-1">
          <span
            className="badge border"
            style={{
              background: meta.bg,
              color: meta.color,
              borderColor: meta.border,
              fontSize: '11px',
            }}
          >
            <i className={`bi ${meta.icon} me-1`}></i>
            {ev.type_label}
          </span>
          {ev.is_today && (
            <span className="badge bg-primary" style={{ fontSize: '10px' }}>
              Due Today
            </span>
          )}
        </div>

        {showDate && (
          <div className="text-end small">
            <span className="fw-bold text-dark">{ev.scheduled_date_display}</span>{' '}
            <span className="text-muted">({ev.day_short})</span>
          </div>
        )}
      </div>

      <div className="mb-2">
        <div className="fw-bold text-dark" style={{ fontSize: '14.5px' }}>
          {ev.patient_name}
        </div>
        {(demographics || ev.uhid || ev.ip_no) && (
          <div className="small text-muted d-flex flex-wrap gap-2 mt-1">
            {demographics && <span>{demographics}</span>}
            {ev.uhid && <span className="font-monospace">UHID: {ev.uhid}</span>}
            {ev.ip_no && <span className="font-monospace">IP: {ev.ip_no}</span>}
          </div>
        )}
      </div>

      {showDoctor && (
        <div className="small mb-2 d-flex align-items-center gap-1 text-dark">
          <i className="bi bi-person-badge text-primary"></i>
          <span className="fw-semibold">{ev.doctor_name}</span>
          {ev.department && <span className="text-muted">&bull; {ev.department}</span>}
        </div>
      )}

      {(ev.procedure_done || ev.follow_up || ev.source_note) && (
        <div className="p-2 rounded bg-light small mb-2">
          {ev.procedure_done && <div className="fw-semibold text-dark">{ev.procedure_done}</div>}
          {ev.follow_up && <div className="text-secondary mt-1">{ev.follow_up}</div>}
          <div className="text-muted mt-1" style={{ fontSize: '11px' }}>
            {ev.source_note}
            {ev.discharge_at ? ` • DOD: ${ev.discharge_at}` : ''}
          </div>
        </div>
      )}

      <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-1">
        <div>
          {ev.contact && sanitizeTelHref(ev.contact) ? (
            <a
              href={sanitizeTelHref(ev.contact)}
              className="btn btn-sm btn-outline-success py-1 px-2"
              style={{ fontSize: '12px' }}
            >
              <i className="bi bi-telephone me-1"></i>
              {ev.contact}
            </a>
          ) : ev.contact ? (
            <span className="small text-muted">{ev.contact}</span>
          ) : (
            <span className="small text-muted">No contact no.</span>
          )}
        </div>

        <div className="d-flex flex-wrap gap-2">
          {normalizeWhatsAppPhone(ev.contact) && onSendWhatsApp && (
            <button
              type="button"
              disabled={sendingWhatsAppId === ev.id}
              onClick={() => onSendWhatsApp(ev)}
              className="btn btn-sm btn-outline-success py-1 px-2"
              style={{ fontSize: '12px' }}
              title="Send follow-up reminder in-app via WhatsApp"
            >
              {sendingWhatsAppId === ev.id ? (
                <span className="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
              ) : (
                <i className="bi bi-whatsapp me-1"></i>
              )}
              {sendingWhatsAppId === ev.id ? 'Sending...' : 'WhatsApp'}
            </button>
          )}
          <button
            type="button"
            onClick={() => openDocumentPreview(ev.admission_id)}
            className="btn btn-sm btn-outline-dark py-1 px-2"
            style={{ fontSize: '12px' }}
          >
            <i className="bi bi-eye me-1"></i>Review
          </button>
          <Link
            href={
              ev.type === 'stent_removal'
                ? `/admissions/${ev.admission_id}/surgery`
                : `/admissions/${ev.admission_id}/discharge`
            }
            className="btn btn-sm btn-outline-primary py-1 px-2"
            style={{ fontSize: '12px' }}
          >
            <i className="bi bi-pencil-square me-1"></i>Edit
          </Link>
        </div>
      </div>
    </div>
  );
}

export default function ScheduleCalendar({ calendar }: Props) {
  const workflowOptions = useClinicalWorkflowOptions();
  const [viewMode, setViewMode] = useState<'month' | 'week'>(calendar.view || 'month');
  const [monthValue, setMonthValue] = useState<string>(calendar.filters.month || calendar.monthKey);
  const [weekValue, setWeekValue] = useState<string>(calendar.filters.week || calendar.weekStart);
  const [typeFilter, setTypeFilter] = useState<string>(calendar.filters.type || 'all');
  const [doctorFilter, setDoctorFilter] = useState<string>(calendar.filters.doctor || '');
  const [surgeryTypeFilter, setSurgeryTypeFilter] = useState<string>(calendar.filters.surgery_type || '');
  const [searchTerm, setSearchTerm] = useState<string>(calendar.filters.search || '');
  const [selectedDay, setSelectedDay] = useState<string | null>(null);
  const [dailyExportDate, setDailyExportDate] = useState<string>(
    () => calendar.today || new Date().toISOString().slice(0, 10)
  );
  const [mobileSelectedDate, setMobileSelectedDate] = useState<string>(() =>
    getDefaultMobileDate(calendar)
  );
  const [mobileAgendaScope, setMobileAgendaScope] = useState<'day' | 'month'>('day');
  const [showMobileFilters, setShowMobileFilters] = useState<boolean>(false);
  const [mobileDoctorDay, setMobileDoctorDay] = useState<Record<string, string>>({});
  const [downloadingKey, setDownloadingKey] = useState<string | null>(null);
  const [downloadError, setDownloadError] = useState<string | null>(null);
  const [waSendingId, setWaSendingId] = useState<string | null>(null);
  const [waNotice, setWaNotice] = useState<{
    ok: boolean;
    text: string;
    bridgeRequired?: boolean;
  } | null>(null);

  const handleSendFollowUpWhatsApp = async (ev: ScheduleEvent) => {
    setWaNotice(null);
    setWaSendingId(ev.id);
    const res = await sendWhatsAppInApp({
      phone: ev.contact,
      message: buildFollowUpReminderMessage(ev),
      category: 'follow_up_reminder',
      admissionId: ev.admission_id,
      patientName: ev.patient_name,
      source: 'follow_up_calendar',
    });
    setWaSendingId(null);
    if (!res.ok) {
      setWaNotice({
        ok: false,
        text: res.message || `Could not send WhatsApp reminder to ${ev.patient_name}.`,
        bridgeRequired: Boolean(res.bridgeRequired),
      });
    } else {
      setWaNotice({
        ok: true,
        text:
          res.message ||
          `Sent follow-up reminder in-app to ${ev.patient_name} (${formatWhatsAppPhoneDisplay(ev.contact)}).`,
      });
    }
  };

  useEffect(() => {
    setViewMode(calendar.view || 'month');
    setMonthValue(calendar.filters.month || calendar.monthKey);
    setWeekValue(calendar.filters.week || calendar.weekStart);
    setTypeFilter(calendar.filters.type || 'all');
    setDoctorFilter(calendar.filters.doctor || '');
    setSurgeryTypeFilter(calendar.filters.surgery_type || '');
    setSearchTerm(calendar.filters.search || '');
    setMobileDoctorDay({});
    setMobileSelectedDate((prev) =>
      prev && prev.startsWith(calendar.monthKey) ? prev : getDefaultMobileDate(calendar)
    );
  }, [calendar.view, calendar.monthKey, calendar.weekStart, calendar.filters]);

  const navigateWith = (overrides: Partial<CalendarPayload['filters']> = {}) => {
    const nextParams = {
      view: overrides.view ?? viewMode,
      month: overrides.month ?? monthValue,
      week: overrides.week ?? weekValue,
      type: overrides.type ?? typeFilter,
      doctor: overrides.doctor ?? doctorFilter,
      surgery_type: overrides.surgery_type ?? surgeryTypeFilter,
      search: overrides.search ?? searchTerm,
    };

    if (overrides.view) setViewMode(overrides.view);
    if (overrides.month !== undefined) setMonthValue(overrides.month);
    if (overrides.week !== undefined) setWeekValue(overrides.week);
    if (overrides.type !== undefined) setTypeFilter(overrides.type);
    if (overrides.doctor !== undefined) setDoctorFilter(overrides.doctor);
    if (overrides.surgery_type !== undefined) setSurgeryTypeFilter(overrides.surgery_type);
    if (overrides.search !== undefined) setSearchTerm(overrides.search);

    router.get('/schedule-calendar', nextParams, {
      preserveState: true,
      preserveScroll: true,
    });
  };

  const handleFilterSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    navigateWith();
  };

  const handleResetFilters = () => {
    setTypeFilter('all');
    setDoctorFilter('');
    setSurgeryTypeFilter('');
    setSearchTerm('');
    navigateWith({
      view: viewMode,
      month: calendar.currentMonthKey,
      week: calendar.currentWeekStart,
      type: 'all',
      doctor: '',
      surgery_type: '',
      search: '',
    });
  };

  const buildScheduleExportParams = (
    format: 'pdf' | 'image' | 'csv',
    periodParams: Record<string, string>,
    doctorOverride?: string
  ) => {
    const params = new URLSearchParams({
      format,
      type: typeFilter || 'all',
      ...periodParams,
    });
    const resolvedDoc = doctorOverride !== undefined ? doctorOverride : doctorFilter;
    if (resolvedDoc) params.set('doctor', resolvedDoc);
    if (surgeryTypeFilter) params.set('surgery_type', surgeryTypeFilter);
    if (searchTerm.trim()) params.set('search', searchTerm.trim());
    return params;
  };

  const buildWeeklyExportUrl = (
    format: 'pdf' | 'image' | 'csv',
    weekOverride?: string,
    doctorOverride?: string
  ) => {
    const params = buildScheduleExportParams(
      format,
      { week: weekOverride || calendar.weekStart },
      doctorOverride
    );
    return `/schedule-calendar/weekly-export?${params.toString()}`;
  };

  const buildDailyExportUrl = (
    format: 'pdf' | 'image' | 'csv',
    dateOverride?: string,
    doctorOverride?: string
  ) => {
    const targetDate = dateOverride || dailyExportDate || calendar.today;
    const params = buildScheduleExportParams(
      format,
      { date: targetDate },
      doctorOverride
    );
    return `/schedule-calendar/daily-export?${params.toString()}`;
  };

  const triggerBinaryScheduleDownload = async (
    url: string,
    filename: string,
    activeKey: string,
    errorLabel: string
  ) => {
    setDownloadingKey(activeKey);
    setDownloadError(null);
    try {
      await downloadReportFile(url, filename);
    } catch {
      setDownloadError(errorLabel);
    } finally {
      setDownloadingKey(null);
    }
  };

  const handleWeeklyBinaryDownload = (
    format: 'pdf' | 'image',
    weekOverride?: string,
    doctorOverride?: string,
    buttonKey?: string
  ) => {
    const ext = format === 'pdf' ? 'pdf' : 'png';
    const targetWeek = weekOverride || calendar.weekStart;
    return triggerBinaryScheduleDownload(
      buildWeeklyExportUrl(format, targetWeek, doctorOverride),
      `weekly_doctor_schedule_${targetWeek}.${ext}`,
      buttonKey || `${format}_${targetWeek}_${doctorOverride || 'all'}`,
      `Could not generate the Weekly Doctor-Wise ${format.toUpperCase()}. Please check your session or try again.`
    );
  };

  const handleDailyBinaryDownload = (
    format: 'pdf' | 'image',
    dateOverride?: string,
    doctorOverride?: string,
    buttonKey?: string
  ) => {
    const ext = format === 'pdf' ? 'pdf' : 'png';
    const targetDate = dateOverride || dailyExportDate || calendar.today;
    return triggerBinaryScheduleDownload(
      buildDailyExportUrl(format, targetDate, doctorOverride),
      `daily_doctor_schedule_${targetDate}.${ext}`,
      buttonKey || `day_${format}_${targetDate}_${doctorOverride || 'all'}`,
      `Could not generate the One-Day ${format.toUpperCase()} for ${formatHumanDate(targetDate)}. Please check your session or try again.`
    );
  };

  const openDayDetailModal = (dateIso: string) => {
    setDailyExportDate(dateIso);
    setSelectedDay(dateIso);
  };

  const handleExportCsv = () => {
    window.location.href = buildWeeklyExportUrl('csv');
  };

  const selectedDayEvents = useMemo<ScheduleEvent[]>(() => {
    if (!selectedDay) return [];
    return calendar.eventsByDate[selectedDay] || [];
  }, [selectedDay, calendar.eventsByDate]);

  const selectedDayLabel = useMemo(() => formatHumanDate(selectedDay || ''), [selectedDay]);

  const findWeekForDate = (isoDate: string): CalendarWeek | undefined =>
    calendar.calendarWeeks.find((w) => w.days.some((d) => d.date === isoDate));

  const selectedDayWeekStart = useMemo(() => {
    if (!selectedDay) return calendar.weekStart;
    return findWeekForDate(selectedDay)?.weekStart || calendar.weekStart;
  }, [selectedDay, calendar.calendarWeeks, calendar.weekStart]);

  const mobileActiveWeek = useMemo(
    () => findWeekForDate(mobileSelectedDate) || calendar.calendarWeeks[0],
    [mobileSelectedDate, calendar.calendarWeeks]
  );

  const mobileDayEvents = useMemo<ScheduleEvent[]>(
    () => calendar.eventsByDate[mobileSelectedDate] || [],
    [mobileSelectedDate, calendar.eventsByDate]
  );

  const mobileMonthEvents = useMemo<ScheduleEvent[]>(
    () => calendar.events.filter((ev) => ev.scheduled_date.startsWith(calendar.monthKey)),
    [calendar.events, calendar.monthKey]
  );

  const activeAdvancedFilterCount = useMemo(() => {
    let count = 0;
    if (doctorFilter) count++;
    if (typeFilter && typeFilter !== 'all') count++;
    if (surgeryTypeFilter) count++;
    if (searchTerm.trim()) count++;
    return count;
  }, [doctorFilter, typeFilter, surgeryTypeFilter, searchTerm]);

  const activeSummary = calendar.summary;
  const periodLabel = viewMode === 'week' ? `Week: ${calendar.weekLabel}` : calendar.monthLabel;

  return (
    <AppLayout>
      <Head title="Follow-Up & Removal Schedule Calendar" />

      {/* Page Header + Weekly & One-Day Doctor-Wise Export Buttons */}
      <div className="d-flex flex-column flex-xl-row justify-content-between align-items-xl-center gap-2 mb-3 no-print">
        <div className="min-w-0">
          <h1 className="h3 fw-bold text-dark mb-1 d-flex align-items-center gap-2">
            <i className="bi bi-calendar2-week text-primary"></i>
            <span>Follow-Up &amp; Removal Schedule Calendar</span>
          </h1>
          <p className="text-muted small mb-0">
            Track <strong>Stent Removal</strong>, <strong>Clinical Review / Follow-Up</strong>, and{' '}
            <strong>Suture Removal</strong> schedules &amp; generate weekly or one-day doctor-wise reports.
          </p>
        </div>

        <div className="d-flex flex-column align-items-stretch align-items-xl-end gap-2 flex-shrink-0">
          <div className="fg-mobile-wrap-group d-flex flex-wrap align-items-center justify-content-xl-end gap-2">
            <span
              className="px-2 py-1 bg-light border rounded-pill small fw-semibold text-dark text-nowrap"
              title="Active 7-day Monday to Sunday window used for Weekly Doctor-Wise PDF & Image exports"
            >
              <i className="bi bi-calendar-range text-primary me-1"></i>
              {calendar.weekLabel}
            </span>
            <button
              type="button"
              onClick={() => handleWeeklyBinaryDownload('pdf', calendar.weekStart, doctorFilter, 'top_pdf')}
              disabled={downloadingKey !== null}
              className="btn btn-sm btn-danger d-flex align-items-center justify-content-center gap-1 shadow-sm"
              style={{ borderRadius: '9px', fontSize: '12.5px' }}
            >
              {downloadingKey === 'top_pdf' ? (
                <>
                  <span className="spinner-border spinner-border-sm me-1" role="status"></span>
                  Generating...
                </>
              ) : (
                <>
                  <i className="bi bi-file-earmark-pdf"></i> Weekly PDF
                </>
              )}
            </button>

            <button
              type="button"
              onClick={() => handleWeeklyBinaryDownload('image', calendar.weekStart, doctorFilter, 'top_img')}
              disabled={downloadingKey !== null}
              className="btn btn-sm btn-primary d-flex align-items-center justify-content-center gap-1 shadow-sm"
              style={{ borderRadius: '9px', fontSize: '12.5px' }}
            >
              {downloadingKey === 'top_img' ? (
                <>
                  <span className="spinner-border spinner-border-sm me-1" role="status"></span>
                  Generating...
                </>
              ) : (
                <>
                  <i className="bi bi-file-earmark-image"></i> Weekly Image
                </>
              )}
            </button>

            <button
              type="button"
              onClick={handleExportCsv}
              className="btn btn-sm btn-outline-secondary d-flex align-items-center justify-content-center gap-1 shadow-sm"
              style={{ borderRadius: '9px', fontSize: '12.5px' }}
            >
              <i className="bi bi-download"></i> CSV
            </button>

            <button
              type="button"
              onClick={() => window.print()}
              className="btn btn-sm btn-light border d-flex align-items-center justify-content-center gap-1 shadow-sm"
              style={{ borderRadius: '9px', fontSize: '12.5px' }}
            >
              <i className="bi bi-printer"></i> Print
            </button>
          </div>

          <div
            className="fg-mobile-wrap-group d-flex flex-wrap flex-xl-nowrap align-items-center justify-content-xl-end gap-2 bg-white border rounded-3 px-2 py-1 shadow-sm"
            title="Generate doctor-wise follow-up PDF or PNG Image for a single date"
          >
            <span className="small fw-semibold text-dark d-inline-flex align-items-center gap-1 px-1 text-nowrap">
              <i className="bi bi-calendar-day text-primary"></i>
              <span>One Day:</span>
            </span>
            <input
              type="date"
              className="form-control form-control-sm"
              style={{ width: 'auto' }}
              value={dailyExportDate}
              onChange={(e) => setDailyExportDate(e.target.value)}
              aria-label="Select date for one-day export"
            />
            <button
              type="button"
              onClick={() =>
                handleDailyBinaryDownload('pdf', dailyExportDate, doctorFilter, 'top_day_pdf')
              }
              disabled={downloadingKey !== null || !dailyExportDate}
              className="btn btn-sm btn-outline-danger d-flex align-items-center justify-content-center gap-1 text-nowrap"
              style={{ borderRadius: '8px', fontSize: '12.5px' }}
            >
              {downloadingKey === 'top_day_pdf' ? (
                <>
                  <span className="spinner-border spinner-border-sm me-1" role="status"></span>
                  Day PDF...
                </>
              ) : (
                <>
                  <i className="bi bi-file-earmark-pdf"></i> One-Day PDF
                </>
              )}
            </button>
            <button
              type="button"
              onClick={() =>
                handleDailyBinaryDownload('image', dailyExportDate, doctorFilter, 'top_day_img')
              }
              disabled={downloadingKey !== null || !dailyExportDate}
              className="btn btn-sm btn-outline-primary d-flex align-items-center justify-content-center gap-1 text-nowrap"
              style={{ borderRadius: '8px', fontSize: '12.5px' }}
            >
              {downloadingKey === 'top_day_img' ? (
                <>
                  <span className="spinner-border spinner-border-sm me-1" role="status"></span>
                  Day Image...
                </>
              ) : (
                <>
                  <i className="bi bi-file-earmark-image"></i> One-Day Image
                </>
              )}
            </button>
          </div>
        </div>
      </div>

      {downloadError && (
        <div className="alert alert-warning alert-dismissible d-flex justify-content-between align-items-center shadow-sm no-print">
          <span>
            <i className="bi bi-exclamation-triangle-fill me-2"></i>
            {downloadError}
          </span>
          <button
            type="button"
            className="btn-close"
            onClick={() => setDownloadError(null)}
            aria-label="Close"
          />
        </div>
      )}

      {waNotice && (
        <div
          className={`alert ${waNotice.ok ? 'alert-success' : 'alert-danger'} d-flex flex-wrap justify-content-between align-items-center gap-2 shadow-sm no-print`}
        >
          <div className="d-flex align-items-center gap-2">
            <i className={`bi ${waNotice.ok ? 'bi-whatsapp' : 'bi-exclamation-circle-fill'}`}></i>
            <span>{waNotice.text}</span>
          </div>
          <div className="d-flex align-items-center gap-2">
            {waNotice.bridgeRequired && (
              <Link href="/whatsapp" className="btn btn-sm btn-outline-danger py-0 px-2 fw-semibold">
                Connect WhatsApp QR
              </Link>
            )}
            <button
              type="button"
              className="btn-close"
              onClick={() => setWaNotice(null)}
              aria-label="Close"
            />
          </div>
        </div>
      )}

      {/* 4 Summary Metric Cards (Click to quick-filter category) */}
      <div className="row g-2 g-md-3 mb-3 mb-md-4">
        <div className="col-6 col-md-3">
          <button
            type="button"
            onClick={() => navigateWith({ type: 'all' })}
            className="card h-100 w-100 text-start border-0 shadow-sm p-2 p-md-3"
            style={{
              borderRadius: '16px',
              outline: typeFilter === 'all' ? '2px solid #2563eb' : '1px solid #e2e8f0',
              background: '#ffffff',
            }}
          >
            <div className="d-flex flex-wrap justify-content-between align-items-center gap-1">
              <span className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '10.5px' }}>
                Total Scheduled
              </span>
              <span
                className="badge bg-light text-dark border d-none d-sm-inline-block text-truncate"
                style={{ fontSize: '10px', maxWidth: '100%' }}
              >
                {periodLabel}
              </span>
            </div>
            <div className="h3 fw-bold text-dark mt-2 mb-0">{activeSummary.total}</div>
            <div className="text-muted small mt-1" style={{ fontSize: '11px' }}>
              {activeSummary.doctors_count} doc(s) &bull; {activeSummary.today} today
            </div>
          </button>
        </div>

        <div className="col-6 col-md-3">
          <button
            type="button"
            onClick={() =>
              navigateWith({ type: typeFilter === 'stent_removal' ? 'all' : 'stent_removal' })
            }
            className="card h-100 w-100 text-start border-0 shadow-sm p-2 p-md-3"
            style={{
              borderRadius: '16px',
              outline: typeFilter === 'stent_removal' ? '2px solid #d97706' : '1px solid #e2e8f0',
              background: '#ffffff',
            }}
          >
            <div className="d-flex flex-wrap justify-content-between align-items-center gap-1">
              <span className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '10.5px' }}>
                Stent Removal
              </span>
              <span
                className="badge"
                style={{
                  background: TYPE_META.stent_removal.bg,
                  color: TYPE_META.stent_removal.color,
                  fontSize: '10px',
                }}
              >
                <i className="bi bi-capsule me-1"></i>Stent
              </span>
            </div>
            <div className="h3 fw-bold mt-2 mb-0" style={{ color: '#b45309' }}>
              {activeSummary.stent_removal}
            </div>
            <div className="text-muted small mt-1" style={{ fontSize: '11px' }}>
              {calendar.weekSummary.stent_removal} in selected week
            </div>
          </button>
        </div>

        <div className="col-6 col-md-3">
          <button
            type="button"
            onClick={() => navigateWith({ type: typeFilter === 'review' ? 'all' : 'review' })}
            className="card h-100 w-100 text-start border-0 shadow-sm p-2 p-md-3"
            style={{
              borderRadius: '16px',
              outline: typeFilter === 'review' ? '2px solid #0284c7' : '1px solid #e2e8f0',
              background: '#ffffff',
            }}
          >
            <div className="d-flex flex-wrap justify-content-between align-items-center gap-1">
              <span className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '10.5px' }}>
                Review
              </span>
              <span
                className="badge"
                style={{
                  background: TYPE_META.review.bg,
                  color: TYPE_META.review.color,
                  fontSize: '10px',
                }}
              >
                <i className="bi bi-clipboard2-pulse me-1"></i>OPD
              </span>
            </div>
            <div className="h3 fw-bold mt-2 mb-0" style={{ color: '#0369a1' }}>
              {activeSummary.review}
            </div>
            <div className="text-muted small mt-1" style={{ fontSize: '11px' }}>
              {calendar.weekSummary.review} in selected week
            </div>
          </button>
        </div>

        <div className="col-6 col-md-3">
          <button
            type="button"
            onClick={() =>
              navigateWith({ type: typeFilter === 'suture_removal' ? 'all' : 'suture_removal' })
            }
            className="card h-100 w-100 text-start border-0 shadow-sm p-2 p-md-3"
            style={{
              borderRadius: '16px',
              outline: typeFilter === 'suture_removal' ? '2px solid #059669' : '1px solid #e2e8f0',
              background: '#ffffff',
            }}
          >
            <div className="d-flex flex-wrap justify-content-between align-items-center gap-1">
              <span className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '10.5px' }}>
                Suture Removal
              </span>
              <span
                className="badge"
                style={{
                  background: TYPE_META.suture_removal.bg,
                  color: TYPE_META.suture_removal.color,
                  fontSize: '10px',
                }}
              >
                <i className="bi bi-bandaid me-1"></i>Suture
              </span>
            </div>
            <div className="h3 fw-bold mt-2 mb-0" style={{ color: '#047857' }}>
              {activeSummary.suture_removal}
            </div>
            <div className="text-muted small mt-1" style={{ fontSize: '11px' }}>
              {calendar.weekSummary.suture_removal} in selected week
            </div>
          </button>
        </div>
      </div>

      {/* Calendar Navigation & Filters Card */}
      <div className="card border-0 shadow-sm mb-3 mb-md-4 no-print" style={{ borderRadius: '16px' }}>
        <div className="card-body p-3">
          {/* Row 1: View Switcher + Date Period Controls */}
          <div className="d-flex flex-column flex-lg-row justify-content-between align-items-stretch align-items-lg-center gap-3 pb-3 mb-3 border-bottom">
            <div className="btn-group fg-cal-view-switch" role="group" aria-label="Calendar View Mode">
              <button
                type="button"
                className={`btn btn-sm fw-semibold flex-fill flex-lg-grow-0 ${
                  viewMode === 'month' ? 'btn-dark' : 'btn-outline-secondary'
                }`}
                onClick={() => navigateWith({ view: 'month' })}
              >
                <i className="bi bi-calendar3 me-1"></i> Month Calendar
              </button>
              <button
                type="button"
                className={`btn btn-sm fw-semibold flex-fill flex-lg-grow-0 ${
                  viewMode === 'week' ? 'btn-dark' : 'btn-outline-secondary'
                }`}
                onClick={() => navigateWith({ view: 'week' })}
              >
                <i className="bi bi-person-badge me-1"></i> Weekly Doctor View
              </button>
            </div>

            {viewMode === 'month' ? (
              <div className="d-flex flex-column flex-md-row align-items-stretch align-items-md-center gap-2">
                <div className="d-flex align-items-center justify-content-between gap-2">
                  <button
                    type="button"
                    className="btn btn-sm btn-outline-secondary"
                    onClick={() => navigateWith({ month: calendar.prevMonthKey, week: '' })}
                  >
                    <i className="bi bi-chevron-left"></i> Prev
                  </button>
                  <span className="fw-bold text-dark text-center px-2">{calendar.monthLabel}</span>
                  <button
                    type="button"
                    className="btn btn-sm btn-outline-secondary"
                    onClick={() => navigateWith({ month: calendar.nextMonthKey, week: '' })}
                  >
                    Next <i className="bi bi-chevron-right"></i>
                  </button>
                </div>

                <div className="d-flex align-items-center gap-2">
                  <input
                    type="month"
                    className="form-control form-control-sm flex-grow-1"
                    style={{ minWidth: '140px' }}
                    value={monthValue}
                    onChange={(e) => {
                      if (e.target.value) {
                        navigateWith({ month: e.target.value, week: '' });
                      }
                    }}
                    aria-label="Jump to month"
                  />
                  <button
                    type="button"
                    className="btn btn-sm btn-light border fw-semibold flex-shrink-0"
                    onClick={() =>
                      navigateWith({
                        month: calendar.currentMonthKey,
                        week: calendar.currentWeekStart,
                      })
                    }
                  >
                    Today
                  </button>
                </div>
              </div>
            ) : (
              <div className="d-flex flex-column flex-md-row align-items-stretch align-items-md-center gap-2">
                <div className="d-flex align-items-center justify-content-between gap-2">
                  <button
                    type="button"
                    className="btn btn-sm btn-outline-secondary"
                    onClick={() => navigateWith({ view: 'week', week: calendar.prevWeekStart })}
                  >
                    <i className="bi bi-chevron-left"></i> Prev Week
                  </button>
                  <span className="fw-bold text-dark text-center small px-1">{calendar.weekLabel}</span>
                  <button
                    type="button"
                    className="btn btn-sm btn-outline-secondary"
                    onClick={() => navigateWith({ view: 'week', week: calendar.nextWeekStart })}
                  >
                    Next <i className="bi bi-chevron-right"></i>
                  </button>
                </div>

                <div className="d-flex align-items-center gap-2">
                  <input
                    type="date"
                    className="form-control form-control-sm flex-grow-1"
                    style={{ minWidth: '140px' }}
                    value={weekValue}
                    onChange={(e) => {
                      if (e.target.value) {
                        navigateWith({ view: 'week', week: e.target.value });
                      }
                    }}
                    aria-label="Pick any date in target week"
                    title="Pick any date to jump to that week (Mon-Sun)"
                  />
                  <button
                    type="button"
                    className="btn btn-sm btn-light border fw-semibold flex-shrink-0"
                    onClick={() => navigateWith({ view: 'week', week: calendar.currentWeekStart })}
                  >
                    This Week
                  </button>
                </div>
              </div>
            )}
          </div>

          {/* Mobile Quick Type Chips + Filter Toggle */}
          <div className="d-md-none mb-2">
            <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
              <div className="d-flex flex-wrap gap-1 flex-grow-1 min-w-0">
                <button
                  type="button"
                  onClick={() => navigateWith({ type: 'all' })}
                  className={`btn btn-sm rounded-pill ${
                    typeFilter === 'all' ? 'btn-dark' : 'btn-outline-secondary'
                  }`}
                  style={{ fontSize: '11.5px' }}
                >
                  All ({activeSummary.total})
                </button>
                {(Object.keys(TYPE_META) as ScheduleType[]).map((key) => (
                  <button
                    key={key}
                    type="button"
                    onClick={() => navigateWith({ type: key })}
                    className={`btn btn-sm rounded-pill border ${
                      typeFilter === key ? 'fw-bold' : ''
                    }`}
                    style={{
                      fontSize: '11.5px',
                      background: typeFilter === key ? TYPE_META[key].bg : '#ffffff',
                      borderColor: typeFilter === key ? TYPE_META[key].color : '#cbd5e1',
                      color: typeFilter === key ? TYPE_META[key].color : '#475569',
                    }}
                  >
                    {TYPE_META[key].shortLabel} ({activeSummary[key]})
                  </button>
                ))}
              </div>

              <button
                type="button"
                className="btn btn-sm btn-outline-dark flex-shrink-0 d-inline-flex align-items-center gap-1"
                onClick={() => setShowMobileFilters((prev) => !prev)}
              >
                <i className="bi bi-funnel"></i>
                <span>Filters</span>
                {activeAdvancedFilterCount > 0 && (
                  <span className="badge bg-primary rounded-pill">{activeAdvancedFilterCount}</span>
                )}
              </button>
            </div>
          </div>

          {/* Filter Form (Always visible on md+, collapsible on mobile) */}
          <form
            onSubmit={handleFilterSubmit}
            className={`row g-2 align-items-end ${showMobileFilters ? 'd-flex' : 'd-none d-md-flex'}`}
          >
            <div className="col-12 col-md-6 col-xl-3">
              <label className="form-label small fw-semibold text-muted mb-1">
                Doctor / Consultant
              </label>
              <select
                className="form-select form-select-sm fg-responsive-select"
                value={doctorFilter}
                onChange={(e) => navigateWith({ doctor: e.target.value })}
              >
                <option value="">All Doctors (Doctor-Wise)</option>
                {calendar.availableDoctors.map((doc) => (
                  <option key={doc} value={doc}>
                    {doc}
                  </option>
                ))}
              </select>
            </div>

            <div className="col-6 col-md-3 col-xl-2">
              <label className="form-label small fw-semibold text-muted mb-1">Schedule Type</label>
              <select
                className="form-select form-select-sm fg-responsive-select"
                value={typeFilter}
                onChange={(e) => navigateWith({ type: e.target.value })}
              >
                <option value="all">All Types</option>
                <option value="stent_removal">Stent Removal</option>
                <option value="review">Review / Follow-Up</option>
                <option value="suture_removal">Suture Removal</option>
              </select>
            </div>

            <div className="col-6 col-md-3 col-xl-2">
              <label className="form-label small fw-semibold text-muted mb-1">Workflow</label>
              <select
                className="form-select form-select-sm fg-responsive-select"
                value={surgeryTypeFilter}
                onChange={(e) => navigateWith({ surgery_type: e.target.value })}
              >
                <option value="">All Workflows</option>
                {workflowOptions.map((opt) => (
                  <option key={opt.value} value={opt.value}>
                    {opt.label}
                  </option>
                ))}
              </select>
            </div>

            <div className="col-12 col-md-8 col-xl-3">
              <label className="form-label small fw-semibold text-muted mb-1">
                Search Patient / UHID / IP
              </label>
              <input
                type="text"
                className="form-control form-control-sm"
                placeholder="Name, UHID, IP, MRD, contact..."
                value={searchTerm}
                onChange={(e) => setSearchTerm(e.target.value)}
              />
            </div>

            <div className="col-12 col-md-4 col-xl-2 d-flex gap-2">
              <button type="submit" className="btn btn-sm btn-dark flex-grow-1">
                Apply
              </button>
              <button
                type="button"
                className="btn btn-sm btn-outline-secondary"
                onClick={handleResetFilters}
              >
                Reset
              </button>
            </div>
          </form>
        </div>
      </div>

      {/* MONTH CALENDAR VIEW */}
      {viewMode === 'month' && (
        <>
          {/* MOBILE MONTH VIEW (< 768px): Zero horizontal scroll, interactive 7-col dot grid + Agenda feed */}
          <div className="d-md-none d-flex flex-column gap-3 mb-4">
            <div className="card border-0 shadow-sm p-3" style={{ borderRadius: '16px' }}>
              <div className="d-flex justify-content-between align-items-center mb-2">
                <div className="fw-bold text-dark small">
                  <i className="bi bi-calendar3 text-primary me-1"></i>
                  {calendar.monthLabel}
                </div>
                <div className="d-flex align-items-center gap-2" style={{ fontSize: '10.5px' }}>
                  <span className="d-inline-flex align-items-center gap-1 text-muted">
                    <span className="fg-cal-dot fg-cal-dot-stent"></span>Stent
                  </span>
                  <span className="d-inline-flex align-items-center gap-1 text-muted">
                    <span className="fg-cal-dot fg-cal-dot-review"></span>Review
                  </span>
                  <span className="d-inline-flex align-items-center gap-1 text-muted">
                    <span className="fg-cal-dot fg-cal-dot-suture"></span>Suture
                  </span>
                </div>
              </div>

              <div className="fg-cal-mobile-grid mb-1">
                {['M', 'T', 'W', 'T', 'F', 'S', 'S'].map((dLabel, idx) => (
                  <div key={idx} className="fg-cal-mobile-weekday">
                    {dLabel}
                  </div>
                ))}
              </div>

              <div className="fg-cal-mobile-grid">
                {calendar.calendarWeeks.flatMap((week) =>
                  week.days.map((day) => {
                    const dayEvents = calendar.eventsByDate[day.date] || [];
                    const hasStent = dayEvents.some((ev) => ev.type === 'stent_removal');
                    const hasReview = dayEvents.some((ev) => ev.type === 'review');
                    const hasSuture = dayEvents.some((ev) => ev.type === 'suture_removal');
                    const isSelected = mobileSelectedDate === day.date && mobileAgendaScope === 'day';

                    return (
                      <button
                        key={day.date}
                        type="button"
                        onClick={() => {
                          setMobileSelectedDate(day.date);
                          setDailyExportDate(day.date);
                          setMobileAgendaScope('day');
                        }}
                        className={`fg-cal-mobile-day ${
                          !day.inCurrentMonth ? 'is-outside' : ''
                        } ${day.isToday ? 'is-today' : ''} ${isSelected ? 'is-selected' : ''}`}
                      >
                        <div className="d-flex align-items-center justify-content-center gap-1 w-100">
                          <span>{Number(day.dayNum)}</span>
                        </div>
                        <div className="fg-cal-dot-row">
                          {hasStent && <span className="fg-cal-dot fg-cal-dot-stent"></span>}
                          {hasReview && <span className="fg-cal-dot fg-cal-dot-review"></span>}
                          {hasSuture && <span className="fg-cal-dot fg-cal-dot-suture"></span>}
                        </div>
                        {dayEvents.length > 0 && (
                          <span
                            className="text-muted fw-bold"
                            style={{ fontSize: '9px', lineHeight: 1 }}
                          >
                            {dayEvents.length}
                          </span>
                        )}
                      </button>
                    );
                  })
                )}
              </div>

              {/* Selected Week Quick Actions on Mobile */}
              {mobileActiveWeek && (
                <div className="mt-3 pt-2 border-top d-flex flex-column gap-2 no-print">
                  <div className="d-flex justify-content-between align-items-center small">
                    <span className="fw-semibold text-dark">
                      Selected Week: {mobileActiveWeek.weekLabel}
                    </span>
                    <button
                      type="button"
                      className="btn btn-link btn-sm p-0 text-decoration-none fw-semibold text-nowrap flex-shrink-0"
                      onClick={() =>
                        navigateWith({ view: 'week', week: mobileActiveWeek.weekStart })
                      }
                    >
                      Doctor View &rarr;
                    </button>
                  </div>
                  <div className="fg-mobile-wrap-group">
                    <button
                      type="button"
                      className="btn btn-danger btn-sm"
                      disabled={downloadingKey !== null}
                      onClick={() =>
                        handleDailyBinaryDownload(
                          'pdf',
                          mobileSelectedDate,
                          doctorFilter,
                          `mob_day_pdf_${mobileSelectedDate}`
                        )
                      }
                    >
                      <i className="bi bi-file-earmark-pdf me-1"></i>
                      {downloadingKey === `mob_day_pdf_${mobileSelectedDate}`
                        ? 'Day PDF...'
                        : 'One-Day PDF'}
                    </button>
                    <button
                      type="button"
                      className="btn btn-primary btn-sm"
                      disabled={downloadingKey !== null}
                      onClick={() =>
                        handleDailyBinaryDownload(
                          'image',
                          mobileSelectedDate,
                          doctorFilter,
                          `mob_day_img_${mobileSelectedDate}`
                        )
                      }
                    >
                      <i className="bi bi-file-earmark-image me-1"></i>
                      {downloadingKey === `mob_day_img_${mobileSelectedDate}`
                        ? 'Day Image...'
                        : 'One-Day Image'}
                    </button>
                    <button
                      type="button"
                      className="btn btn-outline-danger btn-sm"
                      disabled={downloadingKey !== null}
                      onClick={() =>
                        handleWeeklyBinaryDownload(
                          'pdf',
                          mobileActiveWeek.weekStart,
                          doctorFilter,
                          `mob_pdf_${mobileActiveWeek.weekStart}`
                        )
                      }
                    >
                      <i className="bi bi-file-earmark-pdf me-1"></i>
                      {downloadingKey === `mob_pdf_${mobileActiveWeek.weekStart}`
                        ? 'PDF...'
                        : 'This Week PDF'}
                    </button>
                    <button
                      type="button"
                      className="btn btn-outline-primary btn-sm"
                      disabled={downloadingKey !== null}
                      onClick={() =>
                        handleWeeklyBinaryDownload(
                          'image',
                          mobileActiveWeek.weekStart,
                          doctorFilter,
                          `mob_img_${mobileActiveWeek.weekStart}`
                        )
                      }
                    >
                      <i className="bi bi-file-earmark-image me-1"></i>
                      {downloadingKey === `mob_img_${mobileActiveWeek.weekStart}`
                        ? 'Image...'
                        : 'This Week Image'}
                    </button>
                  </div>
                </div>
              )}
            </div>

            {/* Mobile Agenda Mode Toggle: Selected Day vs Full Month List */}
            <div className="btn-group w-100 shadow-sm" role="group" aria-label="Mobile agenda scope">
              <button
                type="button"
                className={`btn btn-sm fw-semibold ${
                  mobileAgendaScope === 'day' ? 'btn-primary' : 'btn-white bg-white border'
                }`}
                onClick={() => setMobileAgendaScope('day')}
              >
                {formatHumanDate(mobileSelectedDate)} ({mobileDayEvents.length})
              </button>
              <button
                type="button"
                className={`btn btn-sm fw-semibold ${
                  mobileAgendaScope === 'month' ? 'btn-primary' : 'btn-white bg-white border'
                }`}
                onClick={() => setMobileAgendaScope('month')}
              >
                All in Month ({mobileMonthEvents.length})
              </button>
            </div>

            {/* Mobile Schedule Cards Feed */}
            <div className="d-flex flex-column gap-2">
              {mobileAgendaScope === 'day' ? (
                mobileDayEvents.length === 0 ? (
                  <div className="card border-0 shadow-sm p-4 text-center" style={{ borderRadius: '14px' }}>
                    <i className="bi bi-calendar-check fs-3 text-muted mb-1"></i>
                    <div className="fw-semibold text-dark small">
                      No schedules on {formatHumanDate(mobileSelectedDate)}
                    </div>
                    {mobileMonthEvents.length > 0 && (
                      <button
                        type="button"
                        className="btn btn-sm btn-outline-primary mt-2 align-self-center"
                        onClick={() => setMobileAgendaScope('month')}
                      >
                        View all {mobileMonthEvents.length} schedules in {calendar.monthLabel}
                      </button>
                    )}
                  </div>
                ) : (
                  mobileDayEvents.map((ev) => (
                    <ScheduleEventCard
                      key={ev.id}
                      ev={ev}
                      showDoctor
                      showDate={false}
                      onSendWhatsApp={handleSendFollowUpWhatsApp}
                      sendingWhatsAppId={waSendingId}
                    />
                  ))
                )
              ) : mobileMonthEvents.length === 0 ? (
                <div className="card border-0 shadow-sm p-4 text-center" style={{ borderRadius: '14px' }}>
                  <i className="bi bi-calendar-x fs-3 text-muted mb-1"></i>
                  <div className="fw-semibold text-dark small">
                    No schedules found in {calendar.monthLabel}
                  </div>
                </div>
              ) : (
                mobileMonthEvents.map((ev) => (
                  <ScheduleEventCard
                    key={ev.id}
                    ev={ev}
                    showDoctor
                    showDate
                    onSendWhatsApp={handleSendFollowUpWhatsApp}
                    sendingWhatsAppId={waSendingId}
                  />
                ))
              )}
            </div>
          </div>

          {/* DESKTOP MONTH VIEW (>= 768px): Full 7-Column Calendar + Weekly Export Column */}
          <div
            className="card border-0 shadow-sm mb-4 d-none d-md-block"
            style={{ borderRadius: '16px', overflow: 'hidden' }}
          >
            <div className="card-header bg-white py-3 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom">
              <div className="fw-bold text-dark">
                <i className="bi bi-calendar3 text-primary me-2"></i>
                {calendar.monthLabel} &mdash; Monthly Follow-Up Calendar
              </div>
              <div className="d-flex flex-wrap align-items-center gap-2 small">
                {(Object.keys(TYPE_META) as ScheduleType[]).map((key) => (
                  <span
                    key={key}
                    className="px-2 py-1 rounded-pill fw-semibold"
                    style={{
                      background: TYPE_META[key].bg,
                      color: TYPE_META[key].color,
                      border: `1px solid ${TYPE_META[key].border}`,
                      fontSize: '11.5px',
                    }}
                  >
                    <i className={`bi ${TYPE_META[key].icon} me-1`}></i>
                    {TYPE_META[key].label}
                  </span>
                ))}
              </div>
            </div>

            <div className="table-responsive fg-keep-scroll">
              <table className="table table-bordered mb-0" style={{ tableLayout: 'fixed', minWidth: '960px' }}>
                <thead className="table-light">
                  <tr>
                    {['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map((dayName) => (
                      <th
                        key={dayName}
                        className="text-center small text-uppercase text-muted py-2"
                        style={{ width: '13%' }}
                      >
                        {dayName}
                      </th>
                    ))}
                    <th
                      className="text-center small text-uppercase text-muted py-2 no-print"
                      style={{ width: '9%' }}
                    >
                      Weekly Export
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {calendar.calendarWeeks.map((week) => {
                    const isActiveWeek = week.weekStart === calendar.weekStart;
                    const weekEventCount = week.days.reduce(
                      (acc, d) => acc + (calendar.eventsByDate[d.date]?.length || 0),
                      0
                    );

                    return (
                      <tr key={week.weekStart} className={isActiveWeek ? 'bg-light' : ''}>
                        {week.days.map((day) => {
                          const dayEvents = calendar.eventsByDate[day.date] || [];
                          const visibleEvents = dayEvents.slice(0, 3);
                          const hiddenCount = Math.max(0, dayEvents.length - 3);

                          return (
                            <td
                              key={day.date}
                              onClick={() => openDayDetailModal(day.date)}
                              style={{
                                height: '132px',
                                verticalAlign: 'top',
                                cursor: 'pointer',
                                background: day.isToday
                                  ? '#eff6ff'
                                  : day.inCurrentMonth
                                  ? '#ffffff'
                                  : '#f8fafc',
                                padding: '6px',
                              }}
                            >
                              <div className="d-flex justify-content-between align-items-center mb-1">
                                <span
                                  className={`fw-bold small ${
                                    day.isToday
                                      ? 'badge bg-primary text-white rounded-pill px-2'
                                      : day.inCurrentMonth
                                      ? 'text-dark'
                                      : 'text-muted'
                                  }`}
                                >
                                  {day.dayNum}
                                  {day.isToday ? ' Today' : ''}
                                </span>
                                {dayEvents.length > 0 && (
                                  <span
                                    className="badge bg-light text-dark border"
                                    style={{ fontSize: '10px' }}
                                  >
                                    {dayEvents.length}
                                  </span>
                                )}
                              </div>

                              <div className="d-flex flex-column gap-1">
                                {visibleEvents.map((ev) => {
                                  const meta = TYPE_META[ev.type];
                                  return (
                                    <button
                                      key={ev.id}
                                      type="button"
                                      onClick={(e) => {
                                        e.stopPropagation();
                                        openDayDetailModal(day.date);
                                      }}
                                      className="text-start border rounded text-truncate d-block w-100"
                                      style={{
                                        background: meta.bg,
                                        borderColor: meta.border,
                                        color: meta.color,
                                        fontSize: '11px',
                                        lineHeight: 1.35,
                                        padding: '2px 5px',
                                      }}
                                      title={`${ev.type_label}: ${ev.patient_name} (${ev.doctor_name})`}
                                    >
                                      <span className="fw-bold">[{meta.shortLabel}]</span>{' '}
                                      <span>{ev.patient_name}</span>
                                    </button>
                                  );
                                })}

                                {hiddenCount > 0 && (
                                  <button
                                    type="button"
                                    onClick={(e) => {
                                      e.stopPropagation();
                                      openDayDetailModal(day.date);
                                    }}
                                    className="btn btn-link btn-sm p-0 text-start text-primary fw-semibold text-decoration-none"
                                    style={{ fontSize: '11px' }}
                                  >
                                    +{hiddenCount} more schedule(s)
                                  </button>
                                )}
                              </div>
                            </td>
                          );
                        })}

                        <td
                          className="align-middle text-center no-print"
                          style={{
                            background: isActiveWeek ? '#eff6ff' : '#fafbfc',
                            padding: '6px',
                          }}
                        >
                          <div className="small fw-semibold text-muted mb-1" style={{ fontSize: '10px' }}>
                            {weekEventCount} visit{weekEventCount === 1 ? '' : 's'}
                          </div>
                          <div className="d-grid gap-1">
                            <button
                              type="button"
                              className="btn btn-outline-dark btn-sm py-1 px-1 text-nowrap"
                              style={{ fontSize: '10.5px', borderRadius: '7px' }}
                              onClick={() => navigateWith({ view: 'week', week: week.weekStart })}
                              title={`Open Doctor-Wise View for ${week.weekLabel}`}
                            >
                              Week View
                            </button>
                            <button
                              type="button"
                              className="btn btn-outline-danger btn-sm py-1 px-1"
                              style={{ fontSize: '10.5px', borderRadius: '7px' }}
                              disabled={downloadingKey !== null}
                              onClick={() =>
                                handleWeeklyBinaryDownload(
                                  'pdf',
                                  week.weekStart,
                                  doctorFilter,
                                  `row_pdf_${week.weekStart}`
                                )
                              }
                              title={`Download Weekly Doctor PDF (${week.weekLabel})`}
                            >
                              {downloadingKey === `row_pdf_${week.weekStart}` ? '...' : 'PDF'}
                            </button>
                            <button
                              type="button"
                              className="btn btn-outline-primary btn-sm py-1 px-1"
                              style={{ fontSize: '10.5px', borderRadius: '7px' }}
                              disabled={downloadingKey !== null}
                              onClick={() =>
                                handleWeeklyBinaryDownload(
                                  'image',
                                  week.weekStart,
                                  doctorFilter,
                                  `row_img_${week.weekStart}`
                                )
                              }
                              title={`Download Weekly Doctor Image (${week.weekLabel})`}
                            >
                              {downloadingKey === `row_img_${week.weekStart}` ? '...' : 'Image'}
                            </button>
                          </div>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          </div>
        </>
      )}

      {/* WEEKLY DOCTOR-WISE VIEW */}
      {viewMode === 'week' && (
        <div className="d-flex flex-column gap-3 gap-md-4 mb-4">
          {calendar.doctorGroups.length === 0 ? (
            <div className="card border-0 shadow-sm p-4 p-md-5 text-center" style={{ borderRadius: '16px' }}>
              <i className="bi bi-calendar-x display-5 text-muted mb-2"></i>
              <h5 className="fw-bold text-dark">No Scheduled Visits for {calendar.weekLabel}</h5>
              <p className="text-muted small mb-0">
                Try switching to another week or clearing active Doctor / Workflow / Type filters.
              </p>
            </div>
          ) : (
            calendar.doctorGroups.map((group) => {
              const activeDayFilter = mobileDoctorDay[group.doctor_name] || '';
              const filteredMobileEvents = activeDayFilter
                ? group.events.filter((ev) => ev.scheduled_date === activeDayFilter)
                : group.events;

              return (
                <div
                  key={group.doctor_name}
                  className="card border-0 shadow-sm"
                  style={{ borderRadius: '16px', overflow: 'hidden' }}
                >
                  {/* Doctor Header Bar */}
                  <div className="card-header bg-white py-3 px-3 px-md-4 d-flex flex-column flex-md-row justify-content-between align-items-stretch align-items-md-center gap-2 border-bottom">
                    <div className="d-flex flex-wrap align-items-center gap-2">
                      <span className="badge bg-dark rounded-circle p-2">
                        <i className="bi bi-person-badge"></i>
                      </span>
                      <div>
                        <div className="fw-bold text-dark fs-6">{group.doctor_name}</div>
                        {group.department && (
                          <div className="text-muted small">{group.department}</div>
                        )}
                      </div>
                      <span className="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill">
                        {group.total_count} Scheduled
                      </span>
                      {group.counts.stent_removal > 0 && (
                        <span
                          className="badge rounded-pill"
                          style={{
                            background: TYPE_META.stent_removal.bg,
                            color: TYPE_META.stent_removal.color,
                          }}
                        >
                          {group.counts.stent_removal} Stent
                        </span>
                      )}
                      {group.counts.review > 0 && (
                        <span
                          className="badge rounded-pill"
                          style={{
                            background: TYPE_META.review.bg,
                            color: TYPE_META.review.color,
                          }}
                        >
                          {group.counts.review} Review
                        </span>
                      )}
                      {group.counts.suture_removal > 0 && (
                        <span
                          className="badge rounded-pill"
                          style={{
                            background: TYPE_META.suture_removal.bg,
                            color: TYPE_META.suture_removal.color,
                          }}
                        >
                          {group.counts.suture_removal} Suture
                        </span>
                      )}
                    </div>

                    {/* Single-Doctor Weekly PDF & Image Export Buttons */}
                    <div className="fg-mobile-wrap-group d-flex flex-wrap gap-2 no-print">
                      <button
                        type="button"
                        className="btn btn-sm btn-outline-danger d-flex align-items-center justify-content-center gap-1"
                        disabled={downloadingKey !== null}
                        onClick={() =>
                          handleWeeklyBinaryDownload(
                            'pdf',
                            calendar.weekStart,
                            group.doctor_name,
                            `doc_pdf_${group.doctor_name}`
                          )
                        }
                      >
                        {downloadingKey === `doc_pdf_${group.doctor_name}` ? (
                          <span className="spinner-border spinner-border-sm" role="status"></span>
                        ) : (
                          <i className="bi bi-file-earmark-pdf"></i>
                        )}
                        <span>Doctor PDF</span>
                      </button>

                      <button
                        type="button"
                        className="btn btn-sm btn-outline-primary d-flex align-items-center justify-content-center gap-1"
                        disabled={downloadingKey !== null}
                        onClick={() =>
                          handleWeeklyBinaryDownload(
                            'image',
                            calendar.weekStart,
                            group.doctor_name,
                            `doc_img_${group.doctor_name}`
                          )
                        }
                      >
                        {downloadingKey === `doc_img_${group.doctor_name}` ? (
                          <span className="spinner-border spinner-border-sm" role="status"></span>
                        ) : (
                          <i className="bi bi-file-earmark-image"></i>
                        )}
                        <span>Doctor Image</span>
                      </button>
                    </div>
                  </div>

                  {/* Mobile/Tablet 7-Day Filter Chips (single horizontal scroller, no orphan rows) */}
                  <div className="fg-cal-week-chips border-bottom bg-light d-lg-none">
                    <button
                      type="button"
                      onClick={() =>
                        setMobileDoctorDay((prev) => ({ ...prev, [group.doctor_name]: '' }))
                      }
                      className={`fg-cal-week-chip ${activeDayFilter === '' ? 'is-active' : ''}`}
                    >
                      <div className="small fw-bold text-dark">All Week</div>
                      <div className="mt-1">
                        <span className="badge bg-dark text-white rounded-pill">
                          {group.total_count}
                        </span>
                      </div>
                    </button>
                    {calendar.weekDays.map((day) => {
                      const dc = group.daily_counts[day.date] || {
                        total: 0,
                        stent_removal: 0,
                        review: 0,
                        suture_removal: 0,
                      };
                      const isDayActive = activeDayFilter === day.date;
                      return (
                        <button
                          key={day.date}
                          type="button"
                          onClick={() =>
                            setMobileDoctorDay((prev) => ({
                              ...prev,
                              [group.doctor_name]: isDayActive ? '' : day.date,
                            }))
                          }
                          className={`fg-cal-week-chip ${day.isToday ? 'is-today' : ''} ${
                            isDayActive ? 'is-active' : ''
                          }`}
                        >
                          <div className="small fw-bold text-dark">
                            {day.dayShort} {day.dayNum}
                          </div>
                          <div className="small mt-1">
                            {dc.total > 0 ? (
                              <span className="badge bg-dark text-white rounded-pill">
                                {dc.total}
                              </span>
                            ) : (
                              <span className="text-muted">&mdash;</span>
                            )}
                          </div>
                        </button>
                      );
                    })}
                  </div>

                  {/* Desktop 7-Day Load Strip */}
                  <div
                    className="border-bottom bg-light d-none d-lg-grid"
                    style={{ gridTemplateColumns: 'repeat(7, minmax(0, 1fr))' }}
                  >
                    {calendar.weekDays.map((day) => {
                      const dc = group.daily_counts[day.date] || {
                        total: 0,
                        stent_removal: 0,
                        review: 0,
                        suture_removal: 0,
                      };
                      return (
                        <button
                          key={day.date}
                          type="button"
                          onClick={() => openDayDetailModal(day.date)}
                          className="border-0 border-end p-2 text-center"
                          style={{
                            cursor: 'pointer',
                            background: day.isToday
                              ? '#eff6ff'
                              : dc.total > 0
                              ? '#ffffff'
                              : 'transparent',
                          }}
                          title={`Inspect & export one-day schedule for ${day.dayShort} ${day.label}`}
                        >
                          <div className="small fw-bold text-dark">
                            {day.dayShort} {day.label}
                          </div>
                          <div className="small mt-1">
                            {dc.total > 0 ? (
                              <span className="badge bg-dark text-white rounded-pill">
                                {dc.total} visit{dc.total > 1 ? 's' : ''}
                              </span>
                            ) : (
                              <span className="text-muted">&mdash;</span>
                            )}
                          </div>
                        </button>
                      );
                    })}
                  </div>

                  {/* Mobile Patient Schedule Cards (< 768px) */}
                  <div className="d-md-none p-3 d-flex flex-column gap-2 bg-light-subtle">
                    {filteredMobileEvents.length === 0 ? (
                      <div className="text-center py-3 text-muted small">
                        No visits scheduled on {formatHumanDate(activeDayFilter)} for {group.doctor_name}.
                      </div>
                    ) : (
                      filteredMobileEvents.map((ev) => (
                        <ScheduleEventCard
                          key={ev.id}
                          ev={ev}
                          showDoctor={false}
                          showDate={activeDayFilter === ''}
                          onSendWhatsApp={handleSendFollowUpWhatsApp}
                          sendingWhatsAppId={waSendingId}
                        />
                      ))
                    )}
                  </div>

                  {/* Desktop Weekly Chronological Schedule Table (>= 768px) */}
                  <div className="table-responsive d-none d-md-block">
                    <table className="table table-hover align-middle mb-0" style={{ fontSize: '13px' }}>
                      <thead className="table-light">
                        <tr>
                          <th>Date &amp; Day</th>
                          <th>Schedule Type</th>
                          <th>Patient Details</th>
                          <th>UHID / IP / MRD</th>
                          <th>Contact</th>
                          <th>Procedure &amp; Note</th>
                          <th className="text-end no-print">Actions</th>
                        </tr>
                      </thead>
                      <tbody>
                        {group.events.map((ev) => {
                          const meta = TYPE_META[ev.type];
                          return (
                            <tr key={ev.id}>
                              <td>
                                <div className="fw-bold text-dark">{ev.scheduled_date_display}</div>
                                <div className="small text-muted">{ev.day_full}</div>
                                {ev.is_today && (
                                  <span className="badge bg-primary mt-1" style={{ fontSize: '10px' }}>
                                    Due Today
                                  </span>
                                )}
                              </td>
                              <td>
                                <span
                                  className="badge border"
                                  style={{
                                    background: meta.bg,
                                    color: meta.color,
                                    borderColor: meta.border,
                                    fontSize: '11px',
                                  }}
                                >
                                  <i className={`bi ${meta.icon} me-1`}></i>
                                  {ev.type_label}
                                </span>
                                <div className="small text-muted mt-1" style={{ fontSize: '11px' }}>
                                  {ev.source_note}
                                </div>
                              </td>
                              <td>
                                <div className="fw-bold text-dark">{ev.patient_name}</div>
                                <div className="small text-muted">
                                  {[ev.age ? `${ev.age} Yrs` : null, ev.sex]
                                    .filter(Boolean)
                                    .join(' • ')}
                                </div>
                              </td>
                              <td className="font-monospace small">
                                <div>UHID: {ev.uhid || '—'}</div>
                                <div>IP: {ev.ip_no || '—'}</div>
                                <div>MRD: {ev.mrd_no || '—'}</div>
                              </td>
                              <td>
                                <div className="fw-semibold text-dark">{ev.contact || '—'}</div>
                                {ev.attender_name && (
                                  <div className="small text-muted">
                                    {ev.attender_name}
                                    {ev.attender_relation ? ` (${ev.attender_relation})` : ''}
                                  </div>
                                )}
                              </td>
                              <td>
                                {ev.procedure_done && (
                                  <div className="fw-semibold text-dark">{ev.procedure_done}</div>
                                )}
                                {ev.discharge_at && (
                                  <div className="small text-muted">DOD: {ev.discharge_at}</div>
                                )}
                                {ev.follow_up && (
                                  <div className="small text-secondary">{ev.follow_up}</div>
                                )}
                              </td>
                              <td className="text-end no-print">
                                <div className="d-inline-flex gap-1">
                                  {normalizeWhatsAppPhone(ev.contact) && (
                                    <button
                                      type="button"
                                      disabled={waSendingId === ev.id}
                                      onClick={() => handleSendFollowUpWhatsApp(ev)}
                                      className="btn btn-sm btn-outline-success"
                                      title="Send follow-up reminder in-app via WhatsApp"
                                    >
                                      {waSendingId === ev.id ? (
                                        <span className="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                                      ) : (
                                        <i className="bi bi-whatsapp"></i>
                                      )}
                                    </button>
                                  )}
                                  <button
                                    type="button"
                                    onClick={() => openDocumentPreview(ev.admission_id)}
                                    className="btn btn-sm btn-outline-dark"
                                    title="Preview Document Pack"
                                  >
                                    <i className="bi bi-eye"></i>
                                  </button>
                                  <Link
                                    href={
                                      ev.type === 'stent_removal'
                                        ? `/admissions/${ev.admission_id}/surgery`
                                        : `/admissions/${ev.admission_id}/discharge`
                                    }
                                    className="btn btn-sm btn-outline-primary"
                                    title="Update Schedule Date"
                                  >
                                    <i className="bi bi-pencil-square"></i>
                                  </Link>
                                </div>
                              </td>
                            </tr>
                          );
                        })}
                      </tbody>
                    </table>
                  </div>
                </div>
              );
            })
          )}
        </div>
      )}

      {/* Selected Day Schedule Drawer / Modal */}
      {selectedDay && (
        <div
          className="modal show d-block no-print"
          style={{ backgroundColor: 'rgba(15, 23, 42, 0.55)', zIndex: 1055 }}
          role="dialog"
          aria-modal="true"
          onClick={() => setSelectedDay(null)}
        >
          <div
            className="modal-dialog modal-xl modal-fullscreen-sm-down modal-dialog-centered modal-dialog-scrollable"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="modal-content border-0 shadow-lg" style={{ borderRadius: '18px' }}>
              <div className="modal-header bg-white border-bottom py-3 px-3 px-md-4 flex-wrap gap-2">
                <div className="flex-grow-1">
                  <h5 className="modal-title fw-bold text-dark mb-0">
                    <i className="bi bi-calendar-event text-primary me-2"></i>
                    Schedule for {selectedDayLabel}
                  </h5>
                  <div className="small text-muted">
                    {selectedDayEvents.length} scheduled item(s) across Stent Removal, Review &amp; Suture Removal
                  </div>
                </div>
                <div className="d-flex flex-wrap align-items-center gap-2">
                  <button
                    type="button"
                    className="btn btn-sm btn-danger"
                    disabled={downloadingKey !== null}
                    onClick={() =>
                      handleDailyBinaryDownload('pdf', selectedDay, doctorFilter, 'modal_day_pdf')
                    }
                  >
                    <i className="bi bi-file-earmark-pdf me-1"></i>
                    {downloadingKey === 'modal_day_pdf' ? 'Generating...' : 'One-Day PDF'}
                  </button>
                  <button
                    type="button"
                    className="btn btn-sm btn-primary"
                    disabled={downloadingKey !== null}
                    onClick={() =>
                      handleDailyBinaryDownload('image', selectedDay, doctorFilter, 'modal_day_img')
                    }
                  >
                    <i className="bi bi-file-earmark-image me-1"></i>
                    {downloadingKey === 'modal_day_img' ? 'Generating...' : 'One-Day Image'}
                  </button>
                  <button
                    type="button"
                    className="btn btn-sm btn-outline-danger"
                    disabled={downloadingKey !== null}
                    onClick={() =>
                      handleWeeklyBinaryDownload('pdf', selectedDayWeekStart, doctorFilter, 'modal_pdf')
                    }
                  >
                    <i className="bi bi-file-earmark-pdf me-1"></i>
                    {downloadingKey === 'modal_pdf' ? 'Generating...' : 'This Week PDF'}
                  </button>
                  <button
                    type="button"
                    className="btn btn-sm btn-outline-primary"
                    disabled={downloadingKey !== null}
                    onClick={() =>
                      handleWeeklyBinaryDownload('image', selectedDayWeekStart, doctorFilter, 'modal_img')
                    }
                  >
                    <i className="bi bi-file-earmark-image me-1"></i>
                    {downloadingKey === 'modal_img' ? 'Generating...' : 'This Week Image'}
                  </button>
                  <button
                    type="button"
                    className="btn-close"
                    onClick={() => setSelectedDay(null)}
                    aria-label="Close"
                  />
                </div>
              </div>

              <div className="modal-body p-3 p-md-4">
                {waNotice && (
                  <div
                    className={`alert ${waNotice.ok ? 'alert-success' : 'alert-danger'} d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 small mb-3`}
                  >
                    <div className="d-flex align-items-center gap-2">
                      <i className={`bi ${waNotice.ok ? 'bi-whatsapp' : 'bi-exclamation-circle-fill'}`}></i>
                      <span>{waNotice.text}</span>
                    </div>
                    <div className="d-flex align-items-center gap-2">
                      {waNotice.bridgeRequired && (
                        <Link href="/whatsapp" className="btn btn-sm btn-outline-danger py-0 px-2 fw-semibold">
                          Connect WhatsApp QR
                        </Link>
                      )}
                      <button
                        type="button"
                        className="btn-close"
                        onClick={() => setWaNotice(null)}
                        aria-label="Close"
                      />
                    </div>
                  </div>
                )}
                {selectedDayEvents.length === 0 ? (
                  <div className="text-center py-4 text-muted">
                    <i className="bi bi-calendar-check fs-2 d-block mb-2"></i>
                    No Stent Removal, Review, or Suture Removal schedules match on {selectedDayLabel}.
                  </div>
                ) : (
                  <>
                    {/* Mobile Cards Inside Modal */}
                    <div className="d-md-none d-flex flex-column gap-2">
                      {selectedDayEvents.map((ev) => (
                        <ScheduleEventCard
                          key={ev.id}
                          ev={ev}
                          showDoctor
                          showDate={false}
                          onSendWhatsApp={handleSendFollowUpWhatsApp}
                          sendingWhatsAppId={waSendingId}
                        />
                      ))}
                    </div>

                    {/* Desktop Table Inside Modal */}
                    <div className="table-responsive d-none d-md-block">
                      <table className="table table-hover align-middle mb-0" style={{ fontSize: '13px' }}>
                        <thead className="table-light">
                          <tr>
                            <th>Type</th>
                            <th>Doctor</th>
                            <th>Patient Details</th>
                            <th>UHID / IP / MRD</th>
                            <th>Contact</th>
                            <th>Procedure &amp; Notes</th>
                            <th className="text-end">Open</th>
                          </tr>
                        </thead>
                        <tbody>
                          {selectedDayEvents.map((ev) => {
                            const meta = TYPE_META[ev.type];
                            return (
                              <tr key={ev.id}>
                                <td>
                                  <span
                                    className="badge border"
                                    style={{
                                      background: meta.bg,
                                      color: meta.color,
                                      borderColor: meta.border,
                                    }}
                                  >
                                    <i className={`bi ${meta.icon} me-1`}></i>
                                    {ev.type_label}
                                  </span>
                                  <div className="small text-muted mt-1">{ev.source_note}</div>
                                </td>
                                <td>
                                  <div className="fw-semibold text-dark">{ev.doctor_name}</div>
                                  {ev.department && (
                                    <div className="small text-muted">{ev.department}</div>
                                  )}
                                </td>
                                <td>
                                  <div className="fw-bold text-dark">{ev.patient_name}</div>
                                  <div className="small text-muted">
                                    {[ev.age ? `${ev.age} Yrs` : null, ev.sex]
                                      .filter(Boolean)
                                      .join(' • ')}
                                  </div>
                                </td>
                                <td className="font-monospace small">
                                  <div>UHID: {ev.uhid || '—'}</div>
                                  <div>IP: {ev.ip_no || '—'}</div>
                                </td>
                                <td>{ev.contact || '—'}</td>
                                <td>
                                  <div className="fw-semibold">{ev.procedure_done || '—'}</div>
                                  {ev.follow_up && (
                                    <div className="small text-muted">{ev.follow_up}</div>
                                  )}
                                </td>
                                <td className="text-end">
                                  <div className="d-inline-flex gap-1">
                                    {normalizeWhatsAppPhone(ev.contact) && (
                                      <button
                                        type="button"
                                        disabled={waSendingId === ev.id}
                                        onClick={() => handleSendFollowUpWhatsApp(ev)}
                                        className="btn btn-sm btn-outline-success"
                                        title="Send follow-up reminder in-app via WhatsApp"
                                      >
                                        {waSendingId === ev.id ? (
                                          <span className="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                                        ) : (
                                          <i className="bi bi-whatsapp"></i>
                                        )}
                                      </button>
                                    )}
                                    <button
                                      type="button"
                                      onClick={() => openDocumentPreview(ev.admission_id)}
                                      className="btn btn-sm btn-outline-dark"
                                    >
                                      Review
                                    </button>
                                    <Link
                                      href={
                                        ev.type === 'stent_removal'
                                          ? `/admissions/${ev.admission_id}/surgery`
                                          : `/admissions/${ev.admission_id}/discharge`
                                      }
                                      className="btn btn-sm btn-outline-primary"
                                    >
                                      Edit
                                    </Link>
                                  </div>
                                </td>
                              </tr>
                            );
                          })}
                        </tbody>
                      </table>
                    </div>
                  </>
                )}
              </div>

              <div className="modal-footer bg-light border-top py-2 px-3 px-md-4">
                <button
                  type="button"
                  className="btn btn-sm btn-secondary"
                  onClick={() => setSelectedDay(null)}
                >
                  Close
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </AppLayout>
  );
}
