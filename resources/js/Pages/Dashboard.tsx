import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '../Layouts/AppLayout';
import AdmissionsDataTable, { AdmissionItem } from '../Components/AdmissionsDataTable';

interface PaginationProps {
  data: AdmissionItem[];
  current_page: number;
  last_page: number;
  total: number;
  per_page?: number;
  from?: number | null;
  to?: number | null;
  links: Array<{ url: string | null; label: string; active: boolean }>;
}

export interface AvailableDashboardMonth {
  key: string;
  label: string;
  shortLabel: string;
}

export interface MonthlySummaryData {
  totalPatients: number;
  reviewPending: number;
  approvedReady: number;
  draftsInactive: number;
  month: string;
  shortMonth: string;
  monthKey: string;
  currentMonthKey: string;
  isCurrentMonth: boolean;
  startOfMonth: string;
  endOfMonth: string;
  timezone: string;
  availableMonths: AvailableDashboardMonth[];
}

interface Props {
  counts: {
    total: number;
    draft: number;
    ready_for_review: number;
    returned_for_correction: number;
    approved: number;
    generated: number;
  };
  monthlySummary: MonthlySummaryData;
  admissions: PaginationProps;
  consultantOptions?: string[];
  filters?: {
    search?: string;
    status?: string;
    format?: string;
    surgery_type?: string;
    consultant?: string;
    date_from?: string;
    date_to?: string;
    all_dates?: boolean;
    month?: string;
    sort?: string;
    dir?: string;
    per_page?: string | number;
  };
  auth: {
    user: {
      can_edit?: boolean;
      can_generate_pdf?: boolean;
    };
  };
}

function getCurrentMonthKeyInTimezone(timezone: string): string {
  try {
    const parts = new Intl.DateTimeFormat('en-CA', {
      timeZone: timezone || 'Asia/Kolkata',
      year: 'numeric',
      month: '2-digit',
    }).formatToParts(new Date());
    const year = parts.find((p) => p.type === 'year')?.value;
    const month = parts.find((p) => p.type === 'month')?.value;
    if (year && month) {
      return `${year}-${month}`;
    }
  } catch {
    // Fallback to local calendar month if Intl timezone is unavailable
  }
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
}

export default function Dashboard({ counts, monthlySummary, admissions, consultantOptions = [], filters = {}, auth }: Props) {
  const [summary, setSummary] = useState<MonthlySummaryData>(monthlySummary);
  const [selectedMonth, setSelectedMonth] = useState<string>(monthlySummary.monthKey);
  const [isLoadingSummary, setIsLoadingSummary] = useState<boolean>(false);
  const [summaryError, setSummaryError] = useState<string | null>(null);

  const abortRef = useRef<AbortController | null>(null);
  const lastKnownCurrentMonthRef = useRef<string>(monthlySummary.currentMonthKey);
  const selectedMonthRef = useRef<string>(monthlySummary.monthKey);

  useEffect(() => {
    setSummary(monthlySummary);
    setSelectedMonth(monthlySummary.monthKey);
    lastKnownCurrentMonthRef.current = monthlySummary.currentMonthKey;
    selectedMonthRef.current = monthlySummary.monthKey;
  }, [monthlySummary]);

  const fetchMonthlySummary = useCallback(async (monthKey: string) => {
    abortRef.current?.abort();
    const controller = new AbortController();
    abortRef.current = controller;

    setIsLoadingSummary(true);
    setSummaryError(null);

    try {
      const response = await fetch(`/dashboard/summary?month=${encodeURIComponent(monthKey)}`, {
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
        },
        signal: controller.signal,
      });

      if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
      }

      const data: MonthlySummaryData = await response.json();
      setSummary(data);
      setSelectedMonth(data.monthKey);
      selectedMonthRef.current = data.monthKey;
      lastKnownCurrentMonthRef.current = data.currentMonthKey;
    } catch (err: any) {
      if (err?.name === 'AbortError') return;
      setSummaryError('Unable to load summary for the selected month.');
    } finally {
      if (abortRef.current === controller) {
        setIsLoadingSummary(false);
      }
    }
  }, []);

  const handleMonthChange = (nextMonthKey: string) => {
    setSelectedMonth(nextMonthKey);
    selectedMonthRef.current = nextMonthKey;
    fetchMonthlySummary(nextMonthKey);
    router.get(
      '/dashboard',
      { month: nextMonthKey, ...(filters.per_page ? { per_page: filters.per_page } : {}) },
      {
        only: ['admissions', 'counts', 'filters', 'consultantOptions'],
        preserveState: true,
        preserveScroll: true,
      }
    );
  };

  // Auto-refresh counts when the calendar month rolls over (e.g. midnight on the 1st in hospital timezone)
  useEffect(() => {
    const checkMonthRollover = () => {
      const detectedCurrentMonth = getCurrentMonthKeyInTimezone(summary.timezone);
      if (detectedCurrentMonth !== lastKnownCurrentMonthRef.current) {
        const wasViewingCurrent = selectedMonthRef.current === lastKnownCurrentMonthRef.current;
        lastKnownCurrentMonthRef.current = detectedCurrentMonth;
        fetchMonthlySummary(wasViewingCurrent ? detectedCurrentMonth : selectedMonthRef.current);
      }
    };

    const intervalId = window.setInterval(checkMonthRollover, 60 * 1000);
    const handleVisibility = () => {
      if (document.visibilityState === 'visible') {
        checkMonthRollover();
      }
    };
    document.addEventListener('visibilitychange', handleVisibility);

    return () => {
      window.clearInterval(intervalId);
      document.removeEventListener('visibilitychange', handleVisibility);
      abortRef.current?.abort();
    };
  }, [fetchMonthlySummary, summary.timezone]);

  // Dynamic greeting based on current time
  const currentHour = new Date().getHours();
  const greeting = currentHour < 12 ? 'Good Morning!' : currentHour < 18 ? 'Good Afternoon!' : 'Good Evening!';

  const periodTag = summary.isCurrentMonth ? 'This Month' : summary.shortMonth;
  const allZero =
    !isLoadingSummary &&
    summary.totalPatients === 0 &&
    summary.reviewPending === 0 &&
    summary.approvedReady === 0 &&
    summary.draftsInactive === 0;

  const summaryCards = [
    {
      key: 'totalPatients',
      title: 'Total Patients',
      value: summary.totalPatients,
      subtitle: `Inpatient Records · ${periodTag}`,
      iconClass: 'bi-people-fill',
      iconBg: '#eff6ff',
      iconColor: '#2563eb',
    },
    {
      key: 'reviewPending',
      title: 'Review Pending',
      value: summary.reviewPending,
      subtitle: `Awaiting Doctor Approval · ${periodTag}`,
      iconClass: 'bi-clock-history',
      iconBg: '#fffbeb',
      iconColor: '#d97706',
    },
    {
      key: 'approvedReady',
      title: 'Approved & Ready',
      value: summary.approvedReady,
      subtitle: `Clinically Signed Packs · ${periodTag}`,
      iconClass: 'bi-check2-circle',
      iconBg: '#f0fdf4',
      iconColor: '#16a34a',
    },
    {
      key: 'draftsInactive',
      title: 'Drafts Inactive',
      value: summary.draftsInactive,
      subtitle: `Incomplete Clinical Intake · ${periodTag}`,
      iconClass: 'bi-pencil-square',
      iconBg: '#f8fafc',
      iconColor: '#64748b',
    },
  ];

  return (
    <AppLayout>
      <Head title="Clinical Document Workflow Dashboard — Guru Hospital" />

      {/* Top Greeting Header */}
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div>
          <h1 className="h3 fw-bold mb-0 text-dark" style={{ letterSpacing: '-0.02em' }}>
            {greeting}
          </h1>
          <p className="text-muted mb-0" style={{ fontSize: '13px' }}>
            Here&apos;s what&apos;s happening in your organization today.
          </p>
        </div>
        {auth.user?.can_edit && (
          <Link href="/admissions/create" className="btn btn-primary btn-sm px-3 shadow-sm" style={{ borderRadius: '10px' }}>
            <i className="bi bi-plus-circle me-1"></i> New Admission
          </Link>
        )}
      </div>

      {/* Month Scope Label & Selector Bar */}
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div className="d-flex flex-wrap align-items-center gap-2">
          <span
            className="badge bg-white text-dark border shadow-none px-3 py-2 d-inline-flex align-items-center gap-2"
            style={{ fontSize: '12px', fontWeight: 600 }}
          >
            <i className="bi bi-calendar3 text-primary"></i>
            <span>
              {summary.isCurrentMonth
                ? `This Month (${summary.shortMonth})`
                : `${summary.month}`}
            </span>
          </span>
          {allZero && (
            <span className="text-muted small" style={{ fontSize: '12px' }}>
              No activity recorded in {summary.shortMonth}.
            </span>
          )}
          {summaryError && (
            <span className="text-danger small d-inline-flex align-items-center gap-1" style={{ fontSize: '12px' }}>
              <i className="bi bi-exclamation-circle"></i>
              {summaryError}
              <button
                type="button"
                onClick={() => fetchMonthlySummary(selectedMonth)}
                className="btn btn-link btn-sm p-0 ms-1 text-decoration-none"
              >
                Retry
              </button>
            </span>
          )}
        </div>

        <div className="d-flex align-items-center gap-2">
          {!summary.isCurrentMonth && (
            <button
              type="button"
              onClick={() => handleMonthChange(summary.currentMonthKey)}
              className="btn btn-sm btn-outline-secondary"
              style={{ borderRadius: '8px', fontSize: '12px' }}
              disabled={isLoadingSummary}
            >
              This Month
            </button>
          )}
          <div className="d-flex align-items-center gap-2">
            <label htmlFor="dashboard-month-select" className="text-muted small mb-0 fw-medium" style={{ fontSize: '12px' }}>
              Month:
            </label>
            <select
              id="dashboard-month-select"
              className="form-select form-select-sm shadow-none"
              style={{ width: 'auto', minWidth: '195px', borderRadius: '10px', fontSize: '12.5px' }}
              value={selectedMonth}
              onChange={(e) => handleMonthChange(e.target.value)}
              disabled={isLoadingSummary}
              aria-label="Filter dashboard summary cards by month"
            >
              {summary.availableMonths.map((opt) => (
                <option key={opt.key} value={opt.key}>
                  {opt.key === summary.currentMonthKey ? `${opt.label} (Current)` : opt.label}
                </option>
              ))}
            </select>
          </div>
        </div>
      </div>

      {/* 4 Metric Stats Cards */}
      <div className="row g-2 g-md-3 mb-3">
        {summaryCards.map((card) => (
          <div key={card.key} className="col-6 col-lg-3">
            <div className="card h-100 border-0 shadow-sm p-2 p-md-3" style={{ borderRadius: '16px' }}>
              <div className="d-flex align-items-center justify-content-between mb-2">
                <span
                  className="text-muted small text-uppercase fw-semibold"
                  style={{ fontSize: '11px', letterSpacing: '0.05em' }}
                >
                  {card.title}
                </span>
                <span
                  className="p-2 rounded-circle"
                  style={{ background: card.iconBg, color: card.iconColor }}
                >
                  <i className={`bi ${card.iconClass}`}></i>
                </span>
              </div>

              {isLoadingSummary ? (
                <div className="h3 fw-bold mb-1 placeholder-glow" style={{ minHeight: '34px' }}>
                  <span className="placeholder col-4 rounded"></span>
                </div>
              ) : (
                <div
                  className={`h3 fw-bold mb-1 ${card.value === 0 ? 'text-muted' : 'text-dark'}`}
                  data-testid={`summary-card-${card.key}`}
                >
                  {card.value}
                </div>
              )}

              <div className="text-muted small" style={{ fontSize: '12px' }}>
                {card.subtitle}
              </div>
            </div>
          </div>
        ))}
      </div>

      {/* Dynamic Inpatient Admissions DataTable */}
      <AdmissionsDataTable
        admissions={admissions}
        counts={counts}
        consultantOptions={consultantOptions}
        filters={filters}
        auth={auth}
      />
    </AppLayout>
  );
}
