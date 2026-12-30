import React, { useEffect, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import Pagination from '../../Components/Pagination';
import { formatDate, formatDateTime } from '../../utils/dateFormatter';
import { downloadReportFile } from '../../utils/reportDownload';
import { openDocumentPreview } from '../../utils/documentPreviewModal';
import {
  DISCHARGE_SUMMARY_FORMAT_OPTIONS,
  formatSummaryFormatShortLabel,
  getClinicalWorkflowOption,
  isCancelledFormat,
} from '../../utils/dischargeFormatter';
import { useClinicalWorkflowOptions } from '../../hooks/useClinicalWorkflowOptions';

interface NewbornItem {
  id: number;
  sex?: string | null;
  birth_weight_kg?: number | null;
}

interface DetailedRecord {
  id: number;
  uhid: string;
  ip_no: string;
  resolved_mrd_no?: string;
  patient_name: string;
  age?: string;
  sex?: string;
  contact?: string;
  department?: string;
  ward_room_no?: string;
  consultant?: string;
  surgeon?: string;
  diagnosis?: string;
  icd_code?: string;
  procedure_done?: string;
  procedure_name?: string;
  surgery_type: string;
  format: string;
  payment_summary?: string;
  admission_at?: string;
  discharge_at?: string;
  stay_days?: number | null;
  vital_bp?: string;
  vital_pulse?: string;
  vital_spo2?: string;
  resolved_review_date?: string | null;
  suture_removal_date?: string | null;
  stent_removal_date?: string | null;
  mrd_incharge_name?: string | null;
  status: string;
  newborns?: NewbornItem[];
}

interface Props {
  metrics: {
    total_cases: number;
    discharged_count: number;
    active_in_ward: number;
    cancelled_count: number;
    at_request_count: number;
    delivery_count: number;
    surgical_count: number;
    general_surgery_count: number;
    urology_count: number;
    medical_count: number;
    observation_count: number;
    babies_total: number;
    babies_male: number;
    babies_female: number;
    babies_other: number;
    multiple_births_count: number;
    avg_birth_weight_kg: number;
    insurance_count: number;
    cash_count: number;
    avg_stay_days: number;
    mrd_signed_count: number;
    icd_coded_count: number;
  };
  abstract: {
    workflows: Array<{
      key: string;
      label: string;
      total: number;
      pct: number;
      discharged: number;
      active: number;
      cancelled: number;
    }>;
    procedures: Array<{
      name: string;
      surgery_type: string;
      surgery_type_label: string;
      total: number;
      pct: number;
      discharged: number;
      active: number;
      cancelled: number;
    }>;
    formats: Array<{ key: string; label: string; total: number; pct: number }>;
    payments: Array<{ key: string; label: string; total: number; pct: number }>;
    statuses: Array<{ key: string; label: string; total: number; pct: number }>;
    consultants: Array<{
      name: string;
      total: number;
      delivery: number;
      surgical: number;
      urology: number;
      medical: number;
      observation: number;
      discharged: number;
      active: number;
      cancelled: number;
    }>;
    obstetric: {
      total_deliveries: number;
      babies_total: number;
      male: number;
      female: number;
      other: number;
      multiple_births_count: number;
      avg_birth_weight_kg: number;
    };
    delivery_summary: {
      total_deliveries: number;
      categories: Array<{
        key: string;
        label: string;
        total: number;
        lscs: number;
        normal: number;
        mtp: number;
        other_mode: number;
        twins: number;
        babies: number;
      }>;
      modes: { lscs: number; normal: number; mtp: number; other: number };
      twins_count: number;
      total_babies: number;
      male_babies: number;
      female_babies: number;
      other_babies: number;
      avg_birth_weight_kg: number;
    };
    delivery_rows: Array<{
      admission_id: number;
      patient_name: string;
      age?: string | null;
      uhid: string;
      ip_no: string;
      mrd_no: string;
      contact: string;
      admission_at?: string | null;
      delivery_at?: string | null;
      discharge_at?: string | null;
      category: string;
      category_label: string;
      delivery_mode: string;
      delivery_mode_label: string;
      is_twins: boolean;
      is_mtp: boolean;
      diagnosis: string;
      procedure_done: string;
      doctor: string;
      pediatrician: string;
      babies_count: number;
      status: string;
      cancelled: boolean;
    }>;
    birth_rows: Array<{
      baby_id: number;
      admission_id: number;
      mother_name: string;
      mother_age?: string | null;
      uhid: string;
      ip_no: string;
      mrd_no: string;
      contact: string;
      category_label: string;
      delivery_mode_label: string;
      is_twins: boolean;
      sex: string;
      sex_label: string;
      birth_at?: string | null;
      birth_weight_kg?: number | null;
      discharge_weight_kg?: number | null;
      apgar_1_min?: string | number | null;
      apgar_5_min?: string | number | null;
      birth_vaccines_text: string;
      neonatal_care: string;
      notes: string;
      doctor: string;
      pediatrician: string;
      status: string;
    }>;
    trends: {
      granularity: 'day' | 'month';
      label: string;
      rows: Array<{
        key: string;
        label: string;
        admissions: number;
        discharged: number;
        active: number;
        cancelled: number;
        deliveries: number;
        surgeries: number;
        medical: number;
        observation: number;
      }>;
    };
  };
  records: {
    data: DetailedRecord[];
    links: Array<{ url: string | null; label: string; active: boolean }>;
    total: number;
    current_page: number;
    last_page: number;
  };
  sectionCounts: Record<string, number>;
  periodLabel: string;
  filters: {
    date_from?: string;
    date_to?: string;
    all_dates?: boolean;
    search?: string;
    surgery_type?: string;
    format?: string;
    consultant?: string;
    payment_mode?: string;
    view?: 'both' | 'abstract' | 'detailed';
    section?: string;
    sort_dir?: 'asc' | 'desc';
    per_page?: number;
  };
  clinicalStaff: Array<{ id: number; name: string; category?: string }>;
}

const SECTION_TABS = [
  { key: 'all', label: 'All Cases' },
  { key: 'discharged', label: 'Discharged' },
  { key: 'active', label: 'Active In-Ward' },
  { key: 'cancelled', label: 'Cancelled' },
  { key: 'delivery', label: 'Deliveries' },
  { key: 'surgical', label: 'Surgical / Urology' },
  { key: 'medical', label: 'Medical' },
  { key: 'observation', label: 'Observation' },
];

export default function CompleteReport({
  metrics,
  abstract,
  records,
  sectionCounts,
  periodLabel,
  filters,
  clinicalStaff,
}: Props) {
  const workflowOptions = useClinicalWorkflowOptions();
  const [search, setSearch] = useState(filters.search || '');
  const [dateFrom, setDateFrom] = useState(filters.date_from || '');
  const [dateTo, setDateTo] = useState(filters.date_to || '');
  const [allDates, setAllDates] = useState(Boolean(filters.all_dates));
  const [surgeryType, setSurgeryType] = useState(filters.surgery_type || '');
  const [format, setFormat] = useState(filters.format || '');
  const [consultant, setConsultant] = useState(filters.consultant || '');
  const [paymentMode, setPaymentMode] = useState(filters.payment_mode || '');
  const [viewMode, setViewMode] = useState<'both' | 'abstract' | 'detailed'>(filters.view || 'both');
  const [section, setSection] = useState(filters.section || 'all');
  const [sortDir, setSortDir] = useState<'asc' | 'desc'>(filters.sort_dir === 'desc' ? 'desc' : 'asc');
  const [downloading, setDownloading] = useState<'pdf' | 'image' | 'csv' | null>(null);
  const [downloadError, setDownloadError] = useState<string | null>(null);

  useEffect(() => {
    setSearch(filters.search || '');
    setDateFrom(filters.date_from || '');
    setDateTo(filters.date_to || '');
    setAllDates(Boolean(filters.all_dates));
    setSurgeryType(filters.surgery_type || '');
    setFormat(filters.format || '');
    setConsultant(filters.consultant || '');
    setPaymentMode(filters.payment_mode || '');
    setViewMode(filters.view || 'both');
    setSection(filters.section || 'all');
    setSortDir(filters.sort_dir === 'desc' ? 'desc' : 'asc');
  }, [filters]);

  const toLocalIso = (d: Date) =>
    `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

  const buildFilterQuery = (overrides: Record<string, string> = {}) => ({
    search,
    date_from: dateFrom,
    date_to: dateTo,
    all_dates: allDates ? '1' : '',
    surgery_type: surgeryType,
    format,
    consultant,
    payment_mode: paymentMode,
    view: viewMode,
    section,
    sort_dir: sortDir,
    ...overrides,
  });

  const navigate = (overrides: Record<string, string> = {}) => {
    router.get('/reports/complete', buildFilterQuery(overrides), { preserveState: true });
  };

  const handleFilter = (e: React.FormEvent) => {
    e.preventDefault();
    navigate({ page: '1' });
  };

  const applyDatePreset = (preset: 'today' | 'this_month' | 'last_month' | 'this_year' | 'all') => {
    const now = new Date();
    if (preset === 'all') {
      setAllDates(true);
      setDateFrom('');
      setDateTo('');
      navigate({ all_dates: '1', date_from: '', date_to: '', page: '1' });
      return;
    }

    let from = '';
    let to = '';
    if (preset === 'today') {
      from = toLocalIso(now);
      to = from;
    } else if (preset === 'this_month') {
      from = toLocalIso(new Date(now.getFullYear(), now.getMonth(), 1));
      to = toLocalIso(new Date(now.getFullYear(), now.getMonth() + 1, 0));
    } else if (preset === 'last_month') {
      from = toLocalIso(new Date(now.getFullYear(), now.getMonth() - 1, 1));
      to = toLocalIso(new Date(now.getFullYear(), now.getMonth(), 0));
    } else {
      from = `${now.getFullYear()}-01-01`;
      to = `${now.getFullYear()}-12-31`;
    }

    setAllDates(false);
    setDateFrom(from);
    setDateTo(to);
    navigate({ all_dates: '', date_from: from, date_to: to, page: '1' });
  };

  const handleReset = () => {
    setSearch('');
    setSurgeryType('');
    setFormat('');
    setConsultant('');
    setPaymentMode('');
    setSection('all');
    setViewMode('both');
    router.get('/reports/complete');
  };

  const handleExport = async (type: 'pdf' | 'image' | 'csv') => {
    setDownloadError(null);
    setDownloading(type);
    try {
      const params = new URLSearchParams();
      const query = buildFilterQuery({ export: type });
      Object.entries(query).forEach(([k, v]) => {
        if (v !== '' && v !== null && v !== undefined) {
          params.set(k, String(v));
        }
      });
      const ext = type === 'image' ? 'png' : type;
      await downloadReportFile(
        `/reports/complete?${params.toString()}`,
        `complete_report_${viewMode}.${ext}`
      );
    } catch {
      setDownloadError(`Could not generate ${type.toUpperCase()} export. Please try again.`);
    } finally {
      setDownloading(null);
    }
  };

  const maxTrendValue = Math.max(
    1,
    ...(abstract.trends.rows || []).map((r) => r.admissions)
  );

  return (
    <AppLayout>
      <Head title="Complete Report (Abstract & Detailed) — Guru Hospital" />

      <div className="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
        <div>
          <h1 className="h3 fw-bold mb-1 text-dark" style={{ letterSpacing: '-0.02em' }}>
            Complete Report (Abstract &amp; Detailed)
          </h1>
          <p className="text-muted mb-0 small">
            Executive summary abstract, clinical breakdowns, doctor workload, trends &amp; full patient register &bull;{' '}
            <strong className="text-dark">{periodLabel}</strong>
          </p>
        </div>

        <div className="d-flex flex-wrap gap-2">
          <button
            type="button"
            className="btn btn-sm btn-outline-success fw-semibold d-inline-flex align-items-center gap-1"
            disabled={downloading !== null}
            onClick={() => handleExport('csv')}
          >
            {downloading === 'csv' ? (
              <span className="spinner-border spinner-border-sm" role="status" />
            ) : (
              <i className="bi bi-file-earmark-spreadsheet"></i>
            )}
            <span>Export CSV</span>
          </button>
          <button
            type="button"
            className="btn btn-sm btn-outline-primary fw-semibold d-inline-flex align-items-center gap-1"
            disabled={downloading !== null}
            onClick={() => handleExport('image')}
          >
            {downloading === 'image' ? (
              <span className="spinner-border spinner-border-sm" role="status" />
            ) : (
              <i className="bi bi-image"></i>
            )}
            <span>Download PNG</span>
          </button>
          <button
            type="button"
            className="btn btn-sm btn-primary fw-semibold d-inline-flex align-items-center gap-1"
            disabled={downloading !== null}
            onClick={() => handleExport('pdf')}
          >
            {downloading === 'pdf' ? (
              <span className="spinner-border spinner-border-sm" role="status" />
            ) : (
              <i className="bi bi-file-earmark-pdf"></i>
            )}
            <span>Download PDF</span>
          </button>
        </div>
      </div>

      {downloadError && (
        <div className="alert alert-danger py-2 px-3 small mb-3">{downloadError}</div>
      )}

      {/* View Mode Switcher */}
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div className="btn-group btn-group-sm" role="group" aria-label="Report View Mode">
          {[
            { key: 'both', label: 'Abstract + Detailed', icon: 'bi-layout-split' },
            { key: 'abstract', label: 'Abstract Only', icon: 'bi-pie-chart' },
            { key: 'detailed', label: 'Detailed Only', icon: 'bi-table' },
          ].map((opt) => (
            <button
              key={opt.key}
              type="button"
              className={`btn ${viewMode === opt.key ? 'btn-primary' : 'btn-outline-secondary'}`}
              onClick={() => {
                const next = opt.key as 'both' | 'abstract' | 'detailed';
                setViewMode(next);
                navigate({ view: next, page: '1' });
              }}
            >
              <i className={`bi ${opt.icon} me-1`}></i>
              {opt.label}
            </button>
          ))}
        </div>

        <div className="d-flex flex-wrap gap-1">
          {[
            { key: 'today', label: 'Today' },
            { key: 'this_month', label: 'This Month' },
            { key: 'last_month', label: 'Last Month' },
            { key: 'this_year', label: 'This Year' },
            { key: 'all', label: 'All Dates' },
          ].map((preset) => (
            <button
              key={preset.key}
              type="button"
              className="btn btn-sm btn-light border py-1 px-2"
              style={{ fontSize: '0.78rem' }}
              onClick={() => applyDatePreset(preset.key as any)}
            >
              {preset.label}
            </button>
          ))}
        </div>
      </div>

      {/* Filters Card */}
      <form onSubmit={handleFilter} className="card border-0 shadow-sm mb-4">
        <div className="card-body py-3">
          <div className="row g-2 align-items-end">
            <div className="col-6 col-md-2">
              <label className="form-label small fw-semibold mb-1">From Date</label>
              <input
                type="date"
                className="form-control form-control-sm"
                value={dateFrom}
                onChange={(e) => {
                  setAllDates(false);
                  setDateFrom(e.target.value);
                }}
              />
            </div>
            <div className="col-6 col-md-2">
              <label className="form-label small fw-semibold mb-1">To Date</label>
              <input
                type="date"
                className="form-control form-control-sm"
                value={dateTo}
                onChange={(e) => {
                  setAllDates(false);
                  setDateTo(e.target.value);
                }}
              />
            </div>
            <div className="col-12 col-md-2">
              <label className="form-label small fw-semibold mb-1">Surgery Type / Workflow</label>
              <select
                className="form-select form-select-sm"
                value={surgeryType}
                onChange={(e) => setSurgeryType(e.target.value)}
              >
                <option value="">All Surgery Types</option>
                {workflowOptions.map((opt) => (
                  <option key={opt.value} value={opt.value}>
                    {opt.shortLabel}
                  </option>
                ))}
              </select>
            </div>
            <div className="col-12 col-md-2">
              <label className="form-label small fw-semibold mb-1">Summary Format</label>
              <select
                className="form-select form-select-sm"
                value={format}
                onChange={(e) => setFormat(e.target.value)}
              >
                <option value="">All Formats</option>
                {DISCHARGE_SUMMARY_FORMAT_OPTIONS.map((opt) => (
                  <option key={opt.value} value={opt.value}>
                    {opt.shortLabel}
                  </option>
                ))}
              </select>
            </div>
            <div className="col-6 col-md-2">
              <label className="form-label small fw-semibold mb-1">Consultant</label>
              <select
                className="form-select form-select-sm"
                value={consultant}
                onChange={(e) => setConsultant(e.target.value)}
              >
                <option value="">All Doctors</option>
                {clinicalStaff.map((s) => (
                  <option key={s.id} value={s.name}>
                    {s.name}
                  </option>
                ))}
              </select>
            </div>
            <div className="col-6 col-md-2">
              <label className="form-label small fw-semibold mb-1">Payment</label>
              <select
                className="form-select form-select-sm"
                value={paymentMode}
                onChange={(e) => setPaymentMode(e.target.value)}
              >
                <option value="">All Modes</option>
                <option value="cash">Cash / Self-Pay</option>
                <option value="insurance">Insurance / TPA</option>
              </select>
            </div>
            <div className="col-12 col-md-8">
              <label className="form-label small fw-semibold mb-1">Search</label>
              <input
                type="text"
                className="form-control form-control-sm"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Patient name, UHID, IP No, MRD, diagnosis, ICD, procedure..."
              />
            </div>
            <div className="col-12 col-md-4 d-flex gap-2">
              <button type="submit" className="btn btn-sm btn-primary flex-grow-1 fw-semibold">
                <i className="bi bi-funnel me-1"></i> Apply Filters
              </button>
              <button type="button" className="btn btn-sm btn-outline-secondary" onClick={handleReset}>
                Reset
              </button>
            </div>
          </div>
        </div>
      </form>

      {/* PART A: EXECUTIVE ABSTRACT */}
      {viewMode !== 'detailed' && (
        <section className="mb-4">
          <div className="d-flex align-items-center justify-content-between mb-2">
            <h2 className="h6 fw-bold text-uppercase text-primary mb-0" style={{ letterSpacing: '0.04em' }}>
              <i className="bi bi-pie-chart-fill me-2"></i>Part A — Executive Abstract &amp; Summary
            </h2>
            <span className="small text-muted">
              Cohort based on admission date ({periodLabel})
            </span>
          </div>

          {/* KPI Strip */}
          <div className="row g-2 mb-3">
            {[
              {
                label: 'Total Admissions',
                value: metrics.total_cases,
                sub: `Ins: ${metrics.insurance_count} • Cash: ${metrics.cash_count}`,
                color: 'text-dark',
              },
              {
                label: 'Discharged',
                value: metrics.discharged_count,
                sub: `At Request: ${metrics.at_request_count}`,
                color: 'text-primary',
              },
              {
                label: 'Active In-Ward',
                value: metrics.active_in_ward,
                sub: 'Excludes Cancelled',
                color: 'text-success',
              },
              {
                label: 'Cancelled',
                value: metrics.cancelled_count,
                sub: 'Denied / Not Willing',
                color: 'text-danger',
              },
              {
                label: 'Total Births',
                value: metrics.babies_total,
                sub: `M: ${metrics.babies_male} • F: ${metrics.babies_female} • Twins+: ${metrics.multiple_births_count}`,
                color: 'text-dark',
              },
              {
                label: 'Avg. Stay (Days)',
                value: Number(metrics.avg_stay_days || 0).toFixed(1),
                sub: `MRD: ${metrics.mrd_signed_count} • ICD: ${metrics.icd_coded_count}`,
                color: 'text-dark',
              },
            ].map((kpi) => (
              <div key={kpi.label} className="col-6 col-md-4 col-xl-2">
                <div className="card border-0 shadow-sm h-100">
                  <div className="card-body py-2 px-3">
                    <div className="text-muted text-uppercase fw-semibold" style={{ fontSize: '0.68rem' }}>
                      {kpi.label}
                    </div>
                    <div className={`h4 fw-bold mb-0 ${kpi.color}`}>{kpi.value}</div>
                    <div className="text-muted" style={{ fontSize: '0.72rem' }}>
                      {kpi.sub}
                    </div>
                  </div>
                </div>
              </div>
            ))}
          </div>

          <div className="row g-3 mb-3">
            {/* 1. Workflow Breakdown */}
            <div className="col-12 col-lg-6">
              <div className="card border-0 shadow-sm h-100">
                <div className="card-header bg-white py-2 fw-bold small text-dark">
                  1. Surgery Type / Clinical Workflow Breakdown
                </div>
                <div className="table-responsive">
                  <table className="table table-sm align-middle mb-0 small">
                    <thead className="table-light">
                      <tr>
                        <th>Surgery Type / Workflow</th>
                        <th className="text-end">Total</th>
                        <th className="text-end">Share</th>
                        <th className="text-end">Disch.</th>
                        <th className="text-end">Active</th>
                        <th className="text-end">Cancel</th>
                      </tr>
                    </thead>
                    <tbody>
                      {abstract.workflows.map((row) => (
                        <tr key={row.key}>
                          <td className="fw-semibold">
                            <div>{row.label}</div>
                            <div className="progress mt-1" style={{ height: 4 }}>
                              <div
                                className="progress-bar bg-primary"
                                style={{ width: `${Math.min(100, row.pct)}%` }}
                              />
                            </div>
                          </td>
                          <td className="text-end fw-bold">{row.total}</td>
                          <td className="text-end text-muted">{row.pct}%</td>
                          <td className="text-end text-primary">{row.discharged}</td>
                          <td className="text-end text-success">{row.active}</td>
                          <td className="text-end text-danger">{row.cancelled}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </div>
            </div>

            {/* 2. Format Breakdown */}
            <div className="col-12 col-lg-6">
              <div className="card border-0 shadow-sm h-100">
                <div className="card-header bg-white py-2 fw-bold small text-dark">
                  2. Discharge Summary Format Breakdown
                </div>
                <div className="table-responsive">
                  <table className="table table-sm align-middle mb-0 small">
                    <thead className="table-light">
                      <tr>
                        <th>Format</th>
                        <th style={{ width: '35%' }}>Distribution</th>
                        <th className="text-end">Count</th>
                        <th className="text-end">% Share</th>
                      </tr>
                    </thead>
                    <tbody>
                      {abstract.formats.map((row) => (
                        <tr key={row.key}>
                          <td className={`fw-semibold ${row.key === 'cancelled' ? 'text-danger' : ''}`}>
                            {row.label}
                          </td>
                          <td>
                            <div className="progress" style={{ height: 6 }}>
                              <div
                                className={`progress-bar ${row.key === 'cancelled' ? 'bg-danger' : 'bg-info'}`}
                                style={{ width: `${Math.min(100, row.pct)}%` }}
                              />
                            </div>
                          </td>
                          <td className="text-end fw-bold">{row.total}</td>
                          <td className="text-end text-muted">{row.pct}%</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </div>
            </div>

            {/* 3. Payment / Insurance Breakdown */}
            <div className="col-12 col-lg-6">
              <div className="card border-0 shadow-sm h-100">
                <div className="card-header bg-white py-2 fw-bold small text-dark">
                  3. Payment &amp; Insurance Breakdown
                </div>
                <div className="table-responsive">
                  <table className="table table-sm align-middle mb-0 small">
                    <thead className="table-light">
                      <tr>
                        <th>Category</th>
                        <th className="text-end">Count</th>
                        <th className="text-end">% Share</th>
                      </tr>
                    </thead>
                    <tbody>
                      {abstract.payments.map((row) => (
                        <tr key={row.key}>
                          <td>{row.label}</td>
                          <td className="text-end fw-bold">{row.total}</td>
                          <td className="text-end text-muted">{row.pct}%</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </div>
            </div>

            {/* 4. Document Status & Obstetric Abstract */}
            <div className="col-12 col-lg-6">
              <div className="card border-0 shadow-sm h-100">
                <div className="card-header bg-white py-2 fw-bold small text-dark">
                  4. Document Status &amp; Obstetric Abstract
                </div>
                <div className="table-responsive">
                  <table className="table table-sm align-middle mb-0 small">
                    <thead className="table-light">
                      <tr>
                        <th>Document Status</th>
                        <th className="text-end">Count</th>
                        <th className="text-end">% Share</th>
                      </tr>
                    </thead>
                    <tbody>
                      {abstract.statuses.map((row) => (
                        <tr key={row.key}>
                          <td>{row.label}</td>
                          <td className="text-end fw-bold">{row.total}</td>
                          <td className="text-end text-muted">{row.pct}%</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
                <div className="card-footer bg-light-subtle small text-muted py-2">
                  <strong className="text-dark">Obstetric Abstract:</strong>{' '}
                  {abstract.obstetric.total_deliveries} deliveries &bull; {abstract.obstetric.babies_total} babies (
                  {abstract.obstetric.male} Male, {abstract.obstetric.female} Female) &bull; Twins+:{' '}
                  {abstract.obstetric.multiple_births_count} &bull; Avg birth wt:{' '}
                  {Number(abstract.obstetric.avg_birth_weight_kg || 0).toFixed(2)} kg
                </div>
              </div>
            </div>

            {/* 5. Consultant / Doctor Workload */}
            <div className="col-12 col-lg-7">
              <div className="card border-0 shadow-sm h-100">
                <div className="card-header bg-white py-2 fw-bold small text-dark">
                  5. Consultant / Doctor-Wise Workload
                </div>
                <div className="table-responsive">
                  <table className="table table-sm table-hover align-middle mb-0 small">
                    <thead className="table-light">
                      <tr>
                        <th>Doctor</th>
                        <th className="text-end">Total</th>
                        <th className="text-end">Del.</th>
                        <th className="text-end">Surg.</th>
                        <th className="text-end">Uro.</th>
                        <th className="text-end">Med.</th>
                        <th className="text-end">Obs.</th>
                        <th className="text-end">Disch.</th>
                        <th className="text-end">Act.</th>
                        <th class="text-end">Can.</th>
                      </tr>
                    </thead>
                    <tbody>
                      {abstract.consultants.length === 0 ? (
                        <tr>
                          <td colSpan={10} className="text-center text-muted py-3">
                            No records for the selected period.
                          </td>
                        </tr>
                      ) : (
                        abstract.consultants.map((doc) => (
                          <tr key={doc.name}>
                            <td className="fw-semibold">{doc.name}</td>
                            <td className="text-end fw-bold">{doc.total}</td>
                            <td className="text-end">{doc.delivery}</td>
                            <td className="text-end">{doc.surgical}</td>
                            <td className="text-end">{doc.urology ?? 0}</td>
                            <td className="text-end">{doc.medical}</td>
                            <td className="text-end">{doc.observation}</td>
                            <td className="text-end text-primary">{doc.discharged}</td>
                            <td className="text-end text-success">{doc.active}</td>
                            <td className="text-end text-danger">{doc.cancelled}</td>
                          </tr>
                        ))
                      )}
                    </tbody>
                  </table>
                </div>
              </div>
            </div>

            {/* 6. Daily / Monthly Trend */}
            <div className="col-12 col-lg-5">
              <div className="card border-0 shadow-sm h-100">
                <div className="card-header bg-white py-2 fw-bold small text-dark">
                  6. {abstract.trends.label}
                </div>
                <div className="table-responsive" style={{ maxHeight: 340, overflowY: 'auto' }}>
                  <table className="table table-sm align-middle mb-0 small">
                    <thead className="table-light sticky-top">
                      <tr>
                        <th>Period</th>
                        <th style={{ width: '28%' }}>Volume</th>
                        <th className="text-end">Adm.</th>
                        <th className="text-end">Disch.</th>
                        <th className="text-end">Act.</th>
                        <th className="text-end">Can.</th>
                      </tr>
                    </thead>
                    <tbody>
                      {abstract.trends.rows.length === 0 ? (
                        <tr>
                          <td colSpan={6} className="text-center text-muted py-3">
                            No trend data for the selected period.
                          </td>
                        </tr>
                      ) : (
                        abstract.trends.rows.map((tr) => (
                          <tr key={tr.key}>
                            <td>{tr.label}</td>
                            <td>
                              <div className="progress" style={{ height: 6 }}>
                                <div
                                  className="progress-bar bg-primary"
                                  style={{ width: `${Math.round((tr.admissions / maxTrendValue) * 100)}%` }}
                                />
                              </div>
                            </td>
                            <td className="text-end fw-bold">{tr.admissions}</td>
                            <td className="text-end text-primary">{tr.discharged}</td>
                            <td className="text-end text-success">{tr.active}</td>
                            <td className="text-end text-danger">{tr.cancelled}</td>
                          </tr>
                        ))
                      )}
                    </tbody>
                  </table>
                </div>
              </div>
            </div>

            {/* 7. Procedure / Surgery Type Summary */}
            <div className="col-12">
              <div className="card border-0 shadow-sm">
                <div className="card-header bg-white py-2 fw-bold small text-dark d-flex justify-content-between align-items-center">
                  <span>7. Procedure / Surgery Type Summary</span>
                  <span className="text-muted fw-normal">{(abstract.procedures || []).length} distinct procedures</span>
                </div>
                <div className="table-responsive">
                  <table className="table table-sm table-hover align-middle mb-0 small">
                    <thead className="table-light">
                      <tr>
                        <th>Procedure / Surgery Done</th>
                        <th>Surgery Type / Workflow</th>
                        <th style={{ width: '20%' }}>Distribution</th>
                        <th className="text-end">Total</th>
                        <th className="text-end">% Share</th>
                        <th className="text-end">Disch.</th>
                        <th className="text-end">Active</th>
                        <th className="text-end">Cancel</th>
                      </tr>
                    </thead>
                    <tbody>
                      {(abstract.procedures || []).length === 0 ? (
                        <tr>
                          <td colSpan={8} className="text-center text-muted py-3">
                            No procedures recorded for the selected period.
                          </td>
                        </tr>
                      ) : (
                        abstract.procedures.map((proc) => {
                          const wfMeta = getClinicalWorkflowOption(proc.surgery_type);
                          return (
                            <tr key={`${proc.surgery_type}-${proc.name}`}>
                              <td className="fw-semibold">{proc.name}</td>
                              <td>
                                <span className={`badge ${wfMeta?.badgeClass || 'bg-light text-dark border'}`}>
                                  {proc.surgery_type_label}
                                </span>
                              </td>
                              <td>
                                <div className="progress" style={{ height: 6 }}>
                                  <div
                                    className="progress-bar bg-primary"
                                    style={{ width: `${Math.min(100, proc.pct)}%` }}
                                  />
                                </div>
                              </td>
                              <td className="text-end fw-bold">{proc.total}</td>
                              <td className="text-end text-muted">{proc.pct}%</td>
                              <td className="text-end text-primary">{proc.discharged}</td>
                              <td className="text-end text-success">{proc.active}</td>
                              <td className="text-end text-danger">{proc.cancelled}</td>
                            </tr>
                          );
                        })
                      )}
                    </tbody>
                  </table>
                </div>
              </div>
            </div>

            {/* 8. Delivery & Obstetric Report Summary */}
            <div className="col-12">
              <div className="card border-0 shadow-sm">
                <div className="card-header bg-white py-2 fw-bold small text-dark d-flex flex-wrap justify-content-between align-items-center gap-2">
                  <span>8. Delivery &amp; Obstetric Report Summary (Primi / G2–G5 / MTP / Twins)</span>
                  <div className="d-flex flex-wrap gap-1 fw-normal">
                    <span className="badge bg-primary-subtle text-primary border border-primary-subtle">
                      LSCS: {abstract.delivery_summary?.modes?.lscs ?? 0}
                    </span>
                    <span className="badge bg-success-subtle text-success border border-success-subtle">
                      Normal: {abstract.delivery_summary?.modes?.normal ?? 0}
                    </span>
                    <span className="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                      MTP: {abstract.delivery_summary?.modes?.mtp ?? 0}
                    </span>
                    <span className="badge bg-info-subtle text-info-emphasis border border-info-subtle">
                      Twins: {abstract.delivery_summary?.twins_count ?? 0}
                    </span>
                    <span className="badge bg-light text-dark border">
                      Babies: {abstract.delivery_summary?.total_babies ?? 0} (
                      {abstract.delivery_summary?.male_babies ?? 0}M /{' '}
                      {abstract.delivery_summary?.female_babies ?? 0}F)
                    </span>
                  </div>
                </div>
                <div className="table-responsive">
                  <table className="table table-sm table-hover align-middle mb-0 small">
                    <thead className="table-light">
                      <tr>
                        <th>Category</th>
                        <th className="text-end">Total</th>
                        <th className="text-end">LSCS</th>
                        <th className="text-end">Normal</th>
                        <th className="text-end">MTP</th>
                        <th className="text-end">Other Mode</th>
                        <th className="text-end">Twins</th>
                        <th className="text-end">Babies</th>
                      </tr>
                    </thead>
                    <tbody>
                      {(abstract.delivery_summary?.categories || []).map((cat) => (
                        <tr key={cat.key}>
                          <td className="fw-semibold">{cat.label}</td>
                          <td className="text-end fw-bold">{cat.total}</td>
                          <td className="text-end">{cat.lscs}</td>
                          <td className="text-end">{cat.normal}</td>
                          <td className="text-end">{cat.mtp}</td>
                          <td className="text-end">{cat.other_mode}</td>
                          <td className="text-end">{cat.twins}</td>
                          <td className="text-end">{cat.babies}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
                <div className="card-footer bg-light-subtle small text-muted py-2">
                  Average Newborn Birth Weight:{' '}
                  <strong className="text-dark">
                    {Number(abstract.delivery_summary?.avg_birth_weight_kg || 0).toFixed(2)} kg
                  </strong>
                </div>
              </div>
            </div>
          </div>
        </section>
      )}

      {/* PART B: DETAILED CASE REGISTER */}
      {viewMode !== 'abstract' && (
        <section>
          <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
            <h2 className="h6 fw-bold text-uppercase text-primary mb-0" style={{ letterSpacing: '0.04em' }}>
              <i className="bi bi-table me-2"></i>Part B — Detailed Case Register ({records.total} records)
            </h2>
            <div className="d-flex flex-wrap align-items-center gap-1">
              <button
                type="button"
                className="btn btn-sm btn-light border py-0 px-2 me-1"
                style={{ fontSize: '0.74rem' }}
                onClick={() => {
                  const next = sortDir === 'asc' ? 'desc' : 'asc';
                  setSortDir(next);
                  navigate({ sort_dir: next, page: '1' });
                }}
                title="Toggle Admission Time Sort Order"
              >
                <i className={`bi ${sortDir === 'asc' ? 'bi-sort-numeric-down' : 'bi-sort-numeric-up'} me-1`}></i>
                Admission Time: {sortDir === 'asc' ? 'Oldest First' : 'Newest First'}
              </button>
              {SECTION_TABS.map((tab) => (
                <button
                  key={tab.key}
                  type="button"
                  className={`btn btn-sm py-0 px-2 ${
                    section === tab.key ? 'btn-primary' : 'btn-outline-secondary'
                  }`}
                  style={{ fontSize: '0.74rem' }}
                  onClick={() => {
                    setSection(tab.key);
                    navigate({ section: tab.key, page: '1' });
                  }}
                >
                  {tab.label}{' '}
                  <span className="opacity-75">({sectionCounts[tab.key] ?? 0})</span>
                </button>
              ))}
            </div>
          </div>

          <div className="card border-0 shadow-sm overflow-hidden">
            <div className="table-responsive">
              <table className="table table-hover align-middle mb-0 small">
                <thead className="table-light text-muted text-uppercase" style={{ fontSize: '0.7rem' }}>
                  <tr>
                    <th className="ps-3">#</th>
                    <th>Patient / Identifiers</th>
                    <th>Admission / Stay</th>
                    <th>Consultant / Dept</th>
                    <th>Surgery Type / Format / Pay</th>
                    <th>Diagnosis / Procedure</th>
                    <th>Babies / Vitals</th>
                    <th>Follow-Up</th>
                    <th>Status</th>
                    <th className="text-end pe-3">Action</th>
                  </tr>
                </thead>
                <tbody>
                  {records.data.length === 0 ? (
                    <tr>
                      <td colSpan={10} className="text-center py-4 text-muted">
                        No cases match the selected period and slice.
                      </td>
                    </tr>
                  ) : (
                    records.data.map((item, idx) => {
                      const cancelled = isCancelledFormat(item.format);
                      const discharged = Boolean(item.discharge_at);
                      const wfMeta = getClinicalWorkflowOption(item.surgery_type);
                      const rowNum = (records.current_page - 1) * (filters.per_page || 25) + idx + 1;
                      const vitals = [
                        item.vital_bp ? `BP ${item.vital_bp}` : '',
                        item.vital_pulse ? `PR ${item.vital_pulse}` : '',
                        item.vital_spo2 ? `SpO2 ${item.vital_spo2}` : '',
                      ].filter(Boolean);

                      return (
                        <tr key={item.id}>
                          <td className="ps-3 text-muted">{rowNum}</td>
                          <td>
                            <div className="fw-bold text-dark">{item.patient_name}</div>
                            <div className="text-muted" style={{ fontSize: '0.74rem' }}>
                              {item.age ? `${item.age} Yrs / ` : ''}
                              {item.sex || '—'}
                              {item.contact ? ` • ${item.contact}` : ''}
                            </div>
                            <div className="font-monospace" style={{ fontSize: '0.72rem' }}>
                              {item.uhid} &bull; {item.ip_no}
                              {item.resolved_mrd_no ? ` • ${item.resolved_mrd_no}` : ''}
                            </div>
                          </td>
                          <td>
                            <div>{item.admission_at ? formatDateTime(item.admission_at) : '—'}</div>
                            {cancelled && !discharged ? (
                              <span className="badge bg-danger-subtle text-danger border border-danger-subtle mt-1">
                                Cancelled
                              </span>
                            ) : discharged ? (
                              <div className="text-muted" style={{ fontSize: '0.73rem' }}>
                                Out: {formatDateTime(item.discharge_at!)}
                                {item.stay_days ? ` (${item.stay_days}d)` : ''}
                              </div>
                            ) : (
                              <span className="badge bg-success-subtle text-success border border-success-subtle mt-1">
                                Active {item.stay_days ? `• Day ${item.stay_days}` : ''}
                              </span>
                            )}
                          </td>
                          <td>
                            <div className="fw-semibold">{item.consultant || '—'}</div>
                            <div className="text-muted" style={{ fontSize: '0.73rem' }}>
                              {[item.department, item.ward_room_no].filter(Boolean).join(' • ') || '—'}
                            </div>
                          </td>
                          <td>
                            <div className="d-flex flex-wrap gap-1 mb-1">
                              <span className={`badge ${wfMeta?.badgeClass || 'bg-light text-dark border'}`}>
                                {wfMeta?.shortLabel || item.surgery_type}
                              </span>
                              <span
                                className={`badge border ${
                                  cancelled
                                    ? 'bg-danger-subtle text-danger border-danger-subtle'
                                    : 'bg-light text-dark'
                                }`}
                              >
                                {formatSummaryFormatShortLabel(item.format)}
                              </span>
                            </div>
                            {item.payment_summary && item.payment_summary !== '—' && (
                              <div className="text-muted" style={{ fontSize: '0.72rem' }}>
                                {item.payment_summary}
                              </div>
                            )}
                          </td>
                          <td style={{ maxWidth: 260 }}>
                            <div className="text-dark">{item.diagnosis || '—'}</div>
                            {item.icd_code && (
                              <div className="text-muted" style={{ fontSize: '0.72rem' }}>
                                ICD: {item.icd_code}
                              </div>
                            )}
                            {(item.procedure_done || item.procedure_name) && (
                              <div className="text-muted" style={{ fontSize: '0.72rem' }}>
                                Proc: {item.procedure_done || item.procedure_name}
                              </div>
                            )}
                          </td>
                          <td>
                            {item.newborns && item.newborns.length > 0 && (
                              <div className="text-dark" style={{ fontSize: '0.73rem' }}>
                                {item.newborns
                                  .map((b) =>
                                    [b.sex || 'Baby', b.birth_weight_kg ? `${Number(b.birth_weight_kg).toFixed(2)}kg` : '']
                                      .filter(Boolean)
                                      .join(' ')
                                  )
                                  .join(', ')}
                              </div>
                            )}
                            {vitals.length > 0 && (
                              <div className="text-muted" style={{ fontSize: '0.72rem' }}>
                                {vitals.join(' • ')}
                              </div>
                            )}
                            {(!item.newborns || item.newborns.length === 0) && vitals.length === 0 && (
                              <span className="text-muted">—</span>
                            )}
                          </td>
                          <td style={{ fontSize: '0.73rem' }}>
                            {item.resolved_review_date && <div>Rev: {item.resolved_review_date}</div>}
                            {item.suture_removal_date && <div>Sut: {formatDate(item.suture_removal_date)}</div>}
                            {item.stent_removal_date && <div>Stent: {formatDate(item.stent_removal_date)}</div>}
                            {!item.resolved_review_date &&
                              !item.suture_removal_date &&
                              !item.stent_removal_date && <span className="text-muted">—</span>}
                          </td>
                          <td>
                            <span className="badge bg-light text-dark border text-uppercase" style={{ fontSize: '0.68rem' }}>
                              {item.status.replace(/_/g, ' ')}
                            </span>
                            {item.mrd_incharge_name && (
                              <div className="text-muted mt-1" style={{ fontSize: '0.7rem' }}>
                                {item.mrd_incharge_name}
                              </div>
                            )}
                          </td>
                          <td className="text-end pe-3">
                            <button
                              type="button"
                              className="btn btn-sm btn-outline-primary py-0 px-2"
                              onClick={() => openDocumentPreview(item.id)}
                              title="Preview Document Pack"
                            >
                              <i className="bi bi-file-earmark-text"></i>
                            </button>
                          </td>
                        </tr>
                      );
                    })
                  )}
                </tbody>
              </table>
            </div>
            <Pagination links={records.links} />
          </div>

          {(section === 'all' || section === 'delivery') && (
            <>
              {/* PART C: DELIVERY REPORT */}
              <div className="mt-4">
                <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                  <h2 className="h6 fw-bold text-uppercase text-primary mb-0" style={{ letterSpacing: '0.04em' }}>
                    <i className="bi bi-clipboard2-heart me-2"></i>Part C — Delivery Report ({(abstract.delivery_rows || []).length}{' '}
                    {(abstract.delivery_rows || []).length === 1 ? 'delivery' : 'deliveries'})
                  </h2>
                </div>
                <div className="card border-0 shadow-sm overflow-hidden">
                  <div className="table-responsive">
                    <table className="table table-hover align-middle mb-0 small">
                      <thead className="table-light text-muted text-uppercase" style={{ fontSize: '0.7rem' }}>
                        <tr>
                          <th className="ps-3">#</th>
                          <th>Mother / Identifiers</th>
                          <th>Admission / Delivery</th>
                          <th>Category / Mode</th>
                          <th>Diagnosis / Procedure</th>
                          <th>Obstetrician / Pediatrician</th>
                          <th className="text-end">Babies</th>
                          <th>Status</th>
                          <th className="text-end pe-3">Action</th>
                        </tr>
                      </thead>
                      <tbody>
                        {(abstract.delivery_rows || []).length === 0 ? (
                          <tr>
                            <td colSpan={9} className="text-center py-4 text-muted">
                              No delivery cases for the selected period.
                            </td>
                          </tr>
                        ) : (
                          abstract.delivery_rows.map((dr, idx) => (
                            <tr key={`del-${dr.admission_id}`}>
                              <td className="ps-3 text-muted">{idx + 1}</td>
                              <td>
                                <div className="fw-bold text-dark">{dr.patient_name}</div>
                                <div className="text-muted" style={{ fontSize: '0.73rem' }}>
                                  {dr.age ? `${dr.age} Yrs` : '—'}
                                  {dr.contact ? ` • ${dr.contact}` : ''}
                                </div>
                                <div className="font-monospace" style={{ fontSize: '0.72rem' }}>
                                  {dr.uhid} &bull; {dr.ip_no}
                                </div>
                              </td>
                              <td>
                                <div>{dr.delivery_at ? formatDateTime(dr.delivery_at) : '—'}</div>
                                <div className="text-muted" style={{ fontSize: '0.72rem' }}>
                                  Adm: {dr.admission_at ? formatDate(dr.admission_at) : '—'}
                                  {dr.discharge_at ? ` • Disch: ${formatDate(dr.discharge_at)}` : ''}
                                </div>
                              </td>
                              <td>
                                <div className="d-flex flex-wrap gap-1">
                                  <span className="badge bg-primary-subtle text-primary border border-primary-subtle">
                                    {dr.category_label}
                                  </span>
                                  <span className="badge bg-light text-dark border">
                                    {dr.delivery_mode_label}
                                  </span>
                                  {dr.is_twins && (
                                    <span className="badge bg-success-subtle text-success border border-success-subtle">
                                      Twins
                                    </span>
                                  )}
                                </div>
                              </td>
                              <td style={{ maxWidth: 260 }}>
                                <div>{dr.diagnosis || '—'}</div>
                                {dr.procedure_done && (
                                  <div className="text-muted" style={{ fontSize: '0.72rem' }}>
                                    Proc: {dr.procedure_done}
                                  </div>
                                )}
                              </td>
                              <td>
                                <div className="fw-semibold">{dr.doctor}</div>
                                {dr.pediatrician && (
                                  <div className="text-muted" style={{ fontSize: '0.72rem' }}>
                                    Ped: {dr.pediatrician}
                                  </div>
                                )}
                              </td>
                              <td className="text-end fw-bold">{dr.babies_count}</td>
                              <td>
                                {dr.cancelled ? (
                                  <span className="badge bg-danger-subtle text-danger border border-danger-subtle">
                                    Cancelled
                                  </span>
                                ) : (
                                  <span className="badge bg-light text-dark border text-uppercase" style={{ fontSize: '0.68rem' }}>
                                    {dr.status.replace(/_/g, ' ')}
                                  </span>
                                )}
                              </td>
                              <td className="text-end pe-3">
                                <button
                                  type="button"
                                  className="btn btn-sm btn-outline-primary py-0 px-2"
                                  onClick={() => openDocumentPreview(dr.admission_id)}
                                  title="Preview Document Pack"
                                >
                                  <i className="bi bi-file-earmark-text"></i>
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

              {/* PART D: BIRTH DETAILS REGISTER */}
              <div className="mt-4">
                <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                  <h2 className="h6 fw-bold text-uppercase text-primary mb-0" style={{ letterSpacing: '0.04em' }}>
                    <i className="bi bi-gender-ambiguous me-2"></i>Part D — Birth Details Register ({(abstract.birth_rows || []).length}{' '}
                    {(abstract.birth_rows || []).length === 1 ? 'baby' : 'babies'})
                  </h2>
                </div>
                <div className="card border-0 shadow-sm overflow-hidden">
                  <div className="table-responsive">
                    <table className="table table-hover align-middle mb-0 small">
                      <thead className="table-light text-muted text-uppercase" style={{ fontSize: '0.7rem' }}>
                        <tr>
                          <th className="ps-3">#</th>
                          <th>Baby Sex / Weight</th>
                          <th>Birth Date &amp; Time</th>
                          <th>Mother Details</th>
                          <th>Category / Mode</th>
                          <th>APGAR (1/5)</th>
                          <th>Birth Vaccines / Care</th>
                          <th>Obstetrician / Pediatrician</th>
                          <th className="text-end pe-3">Action</th>
                        </tr>
                      </thead>
                      <tbody>
                        {(abstract.birth_rows || []).length === 0 ? (
                          <tr>
                            <td colSpan={9} className="text-center py-4 text-muted">
                              No newborn birth records for the selected period.
                            </td>
                          </tr>
                        ) : (
                          abstract.birth_rows.map((br, idx) => (
                            <tr key={`baby-${br.baby_id}-${idx}`}>
                              <td className="ps-3 text-muted">{idx + 1}</td>
                              <td>
                                <div className="d-flex flex-wrap gap-1 mb-1">
                                  <span
                                    className={`badge border ${
                                      br.sex_label === 'Boy'
                                        ? 'bg-primary-subtle text-primary border-primary-subtle'
                                        : br.sex_label === 'Girl'
                                        ? 'bg-danger-subtle text-danger border-danger-subtle'
                                        : 'bg-light text-dark'
                                    }`}
                                  >
                                    {br.sex_label}
                                  </span>
                                  {br.is_twins && (
                                    <span className="badge bg-success-subtle text-success border border-success-subtle">
                                      Twins
                                    </span>
                                  )}
                                </div>
                                <div style={{ fontSize: '0.73rem' }}>
                                  Birth:{' '}
                                  <strong>
                                    {br.birth_weight_kg != null
                                      ? `${Number(br.birth_weight_kg).toFixed(2)} kg`
                                      : '—'}
                                  </strong>
                                </div>
                                {br.discharge_weight_kg != null && (
                                  <div className="text-muted" style={{ fontSize: '0.72rem' }}>
                                    Disch: {Number(br.discharge_weight_kg).toFixed(2)} kg
                                  </div>
                                )}
                              </td>
                              <td>{br.birth_at ? formatDateTime(br.birth_at) : '—'}</td>
                              <td>
                                <div className="fw-bold text-dark">{br.mother_name}</div>
                                <div className="text-muted" style={{ fontSize: '0.73rem' }}>
                                  {br.mother_age ? `${br.mother_age} Yrs` : '—'}
                                  {br.contact ? ` • ${br.contact}` : ''}
                                </div>
                                <div className="font-monospace" style={{ fontSize: '0.72rem' }}>
                                  {br.uhid} &bull; {br.ip_no}
                                </div>
                              </td>
                              <td>
                                <div className="fw-semibold">{br.category_label}</div>
                                <div className="text-muted" style={{ fontSize: '0.72rem' }}>
                                  {br.delivery_mode_label}
                                </div>
                              </td>
                              <td>
                                {br.apgar_1_min || br.apgar_5_min
                                  ? `${br.apgar_1_min || '—'} / ${br.apgar_5_min || '—'}`
                                  : '—'}
                              </td>
                              <td style={{ maxWidth: 220, fontSize: '0.73rem' }}>
                                {br.birth_vaccines_text && <div>{br.birth_vaccines_text}</div>}
                                {br.neonatal_care && <div className="text-muted">{br.neonatal_care}</div>}
                                {br.notes && <div className="text-muted">{br.notes}</div>}
                                {!br.birth_vaccines_text && !br.neonatal_care && !br.notes && (
                                  <span className="text-muted">—</span>
                                )}
                              </td>
                              <td>
                                <div className="fw-semibold">{br.doctor}</div>
                                {br.pediatrician && (
                                  <div className="text-muted" style={{ fontSize: '0.72rem' }}>
                                    Ped: {br.pediatrician}
                                  </div>
                                )}
                              </td>
                              <td className="text-end pe-3">
                                <button
                                  type="button"
                                  className="btn btn-sm btn-outline-primary py-0 px-2"
                                  onClick={() => openDocumentPreview(br.admission_id)}
                                  title="Preview Document Pack"
                                >
                                  <i className="bi bi-file-earmark-text"></i>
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
            </>
          )}
        </section>
      )}
    </AppLayout>
  );
}
