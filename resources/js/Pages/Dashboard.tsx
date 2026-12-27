import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '../Layouts/AppLayout';
import AdmissionsDataTable, { AdmissionItem } from '../Components/AdmissionsDataTable';
import DailyAdmissionsCard, { DailyAdmissionPoint } from '../Components/DailyAdmissionsCard';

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
  dailyAdmissions?: DailyAdmissionPoint[];
  todayAdmissions?: number;
  peakDay?: { date: string; day: number; count: number } | null;
  dailyAverage?: number;
  updatedAt?: string;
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

  const fetchMonthlySummary = useCallback(async (monthKey: string, silent = false) => {
    abortRef.current?.abort();
    const controller = new AbortController();
    abortRef.current = controller;

    if (!silent) {
      setIsLoadingSummary(true);
    }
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
      if (!silent) {
        setSummaryError('Unable to load summary for the selected month.');
      }
    } finally {
      if (abortRef.current === controller) {
        setIsLoadingSummary(false);
      }
    }
  }, []);

  const handleSelectDailyDate = useCallback(
    (date: string | null) => {
      const nextParams: Record<string, string | number> = {
        month: selectedMonthRef.current,
      };
      if (filters.per_page) {
        nextParams.per_page = filters.per_page;
      }
      if (date) {
        nextParams.date_from = date;
        nextParams.date_to = date;
      }
      router.get('/dashboard', nextParams, {
        only: ['admissions', 'counts', 'filters', 'consultantOptions'],
        preserveState: true,
        preserveScroll: true,
      });
    },
    [filters.per_page]
  );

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

  // Auto-refresh counts in real time (every 30s while visible, on tab focus, and on month rollover)
  useEffect(() => {
    const refreshLiveSummary = () => {
      const detectedCurrentMonth = getCurrentMonthKeyInTimezone(summary.timezone);
      if (detectedCurrentMonth !== lastKnownCurrentMonthRef.current) {
        const wasViewingCurrent = selectedMonthRef.current === lastKnownCurrentMonthRef.current;
        lastKnownCurrentMonthRef.current = detectedCurrentMonth;
        fetchMonthlySummary(wasViewingCurrent ? detectedCurrentMonth : selectedMonthRef.current, true);
        return;
      }
      if (document.visibilityState === 'visible') {
        fetchMonthlySummary(selectedMonthRef.current, true);
      }
    };

    const intervalId = window.setInterval(refreshLiveSummary, 30 * 1000);
    const handleVisibility = () => {
      if (document.visibilityState === 'visible') {
        refreshLiveSummary();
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

  const allZero =
    !isLoadingSummary &&
    summary.totalPatients === 0 &&
    summary.reviewPending === 0 &&
    summary.approvedReady === 0 &&
    summary.draftsInactive === 0;

  const summaryCards = [
    {
      key: 'approvedReady',
      title: 'Approved',
      value: summary.approvedReady,
      subtitle: 'Signed summaries',
      iconClass: 'bi-check2-circle',
      iconBg: '#f0fdf4',
      iconColor: '#15803d',
    },
    {
      key: 'draftsInactive',
      title: 'Drafts',
      value: summary.draftsInactive,
      subtitle: 'Not yet submitted for review',
      iconClass: 'bi-pencil-square',
      iconBg: '#f8fafc',
      iconColor: '#475569',
    },
  ];

  return (
    <AppLayout>
      <Head title="Dashboard" />

      {/* Top Header */}
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div>
          <h1 className="h3 fw-bold mb-0 text-dark" style={{ letterSpacing: '-0.02em' }}>
            {greeting}
          </h1>
          <p className="text-muted mb-0" style={{ fontSize: '13px' }}>
            Monthly admissions, reviews, and discharge summaries.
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

      {/* Stats Row: Daily Admissions (double width) + Approved + Drafts */}
      <div className="row g-2 g-md-3 mb-3">
        <div className="col-12 col-lg-6">
          <DailyAdmissionsCard
            monthLabel={summary.month}
            shortMonth={summary.shortMonth}
            isCurrentMonth={summary.isCurrentMonth}
            totalPatients={summary.totalPatients}
            todayAdmissions={summary.todayAdmissions ?? 0}
            peakDay={summary.peakDay ?? null}
            dailyAverage={summary.dailyAverage ?? 0}
            dailyAdmissions={summary.dailyAdmissions ?? []}
            updatedAt={summary.updatedAt}
            timezone={summary.timezone}
            selectedDate={filters.date_from && filters.date_from === filters.date_to ? filters.date_from : null}
            isLoading={isLoadingSummary}
            onRefresh={() => fetchMonthlySummary(selectedMonth)}
            onSelectDate={handleSelectDailyDate}
          />
        </div>
        {summaryCards.map((card) => (
          <div key={card.key} className="col-6 col-lg-3">
            <div className="card h-100 border-0 shadow-sm p-3 d-flex flex-column justify-content-between" style={{ borderRadius: '16px' }}>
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
