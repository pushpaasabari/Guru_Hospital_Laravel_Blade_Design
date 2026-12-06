import React, { useEffect, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import { downloadReportFile } from '../../utils/reportDownload';
import { DISCHARGE_SUMMARY_FORMAT_OPTIONS } from '../../utils/dischargeFormatter';
import { openDocumentPreview } from '../../utils/documentPreviewModal';

export type DeliveryCategoryKey =
  | 'all'
  | 'primi'
  | 'g2'
  | 'g3'
  | 'g4'
  | 'g5'
  | 'mtp'
  | 'twins'
  | 'other';

interface NewbornSummary {
  id: number;
  sex: string;
  birth_weight_kg?: number | string | null;
  apgar_1_min?: string | null;
  apgar_5_min?: string | null;
}

interface DeliveryRow {
  id: number;
  patient_name: string;
  uhid: string;
  ip_no: string;
  mrd_no: string;
  age?: string | null;
  admission_date_display: string;
  delivery_date_display: string;
  discharge_date_display: string;
  diagnosis: string;
  icd_code: string;
  procedure_done: string;
  surgeon: string;
  pediatrician_name: string;
  format: string;
  status: string;
  category: Exclude<DeliveryCategoryKey, 'all'>;
  category_label: string;
  gravida_label?: string | null;
  is_mtp: boolean;
  is_twins: boolean;
  delivery_mode: string;
  delivery_mode_label: string;
  has_sterilisation: boolean;
  babies_count: number;
  male_babies: number;
  female_babies: number;
  newborns: NewbornSummary[];
}

interface CategoryBreakdownRow {
  key: Exclude<DeliveryCategoryKey, 'all'>;
  label: string;
  description: string;
  total: number;
  share_pct: number;
  lscs_count: number;
  normal_count: number;
  mtp_mode_count: number;
  other_mode_count: number;
  sterilisation_count: number;
  twins_count: number;
  babies_count: number;
  male_babies: number;
  female_babies: number;
}

interface MonthlyBreakdownRow {
  month_key: string;
  month_label: string;
  month_short: string;
  year: number;
  month_num: number;
  total_cases: number;
  primi_count: number;
  g2_count: number;
  g3_count: number;
  g4_count: number;
  g5_count: number;
  mtp_count: number;
  other_count: number;
  twins_count: number;
  lscs_count: number;
  normal_count: number;
  sterilisation_count: number;
  babies_count: number;
  male_babies: number;
  female_babies: number;
}

interface Props {
  rows: DeliveryRow[];
  categoryBreakdown: CategoryBreakdownRow[];
  monthlyBreakdown: MonthlyBreakdownRow[];
  twinsSummary: CategoryBreakdownRow;
  availableYears: number[];
  metrics: {
    total_cases: number;
    primi_count: number;
    g2_count: number;
    g3_count: number;
    g4_count: number;
    g5_count: number;
    mtp_count: number;
    twins_count: number;
    other_count: number;
    lscs_count: number;
    normal_count: number;
    sterilisation_count: number;
    total_babies: number;
    male_babies: number;
    female_babies: number;
  };
  doctors: string[];
  filters: {
    category: string;
    delivery_mode: string;
    date_basis: string;
    year: string;
    month: string;
    date_from: string;
    date_to: string;
    doctor: string;
    format: string;
    search: string;
    baby_sex: string;
  };
}

const CATEGORY_STYLE: Record<
  Exclude<DeliveryCategoryKey, 'all'>,
  { bg: string; border: string; color: string; accent: string; sub: string }
> = {
  primi: {
    bg: '#fce7f3',
    border: '#f9a8d4',
    color: '#9d174d',
    accent: '#db2777',
    sub: 'Primigravida / G1',
  },
  g2: {
    bg: '#e0f2fe',
    border: '#7dd3fc',
    color: '#0369a1',
    accent: '#0284c7',
    sub: 'Gravida 2',
  },
  g3: {
    bg: '#ede9fe',
    border: '#c4b5fd',
    color: '#6d28d9',
    accent: '#7c3aed',
    sub: 'Gravida 3',
  },
  g4: {
    bg: '#fef3c7',
    border: '#fcd34d',
    color: '#92400e',
    accent: '#d97706',
    sub: 'Gravida 4',
  },
  g5: {
    bg: '#ffedd5',
    border: '#fdba74',
    color: '#9a3412',
    accent: '#ea580c',
    sub: 'Gravida 5 / 5+',
  },
  mtp: {
    bg: '#fee2e2',
    border: '#fca5a5',
    color: '#991b1b',
    accent: '#dc2626',
    sub: 'Med. Termination',
  },
  twins: {
    bg: '#f3e8ff',
    border: '#d8b4fe',
    color: '#6b21a8',
    accent: '#9333ea',
    sub: 'Twin Gestation / Birth',
  },
  other: {
    bg: '#f1f5f9',
    border: '#cbd5e1',
    color: '#475569',
    accent: '#64748b',
    sub: 'Gravida Unspecified',
  },
};

function CategoryBadge({ category, label }: { category: Exclude<DeliveryCategoryKey, 'all'>; label: string }) {
  const st = CATEGORY_STYLE[category] || CATEGORY_STYLE.other;
  return (
    <span
      className="badge border text-uppercase"
      style={{
        background: st.bg,
        borderColor: st.border,
        color: st.color,
        fontSize: '11px',
      }}
    >
      {label}
    </span>
  );
}

export default function DeliveryReport({
  rows,
  categoryBreakdown,
  monthlyBreakdown,
  twinsSummary,
  availableYears,
  metrics,
  doctors,
  filters,
}: Props) {
  const [category, setCategory] = useState<string>(filters.category || 'all');
  const [deliveryMode, setDeliveryMode] = useState<string>(filters.delivery_mode || '');
  const [dateBasis, setDateBasis] = useState<string>(filters.date_basis || 'admission');
  const [yearFilter, setYearFilter] = useState<string>(filters.year || 'all');
  const [monthFilter, setMonthFilter] = useState<string>(filters.month || 'all');
  const [dateFrom, setDateFrom] = useState<string>(filters.date_from || '');
  const [dateTo, setDateTo] = useState<string>(filters.date_to || '');
  const [doctor, setDoctor] = useState<string>(filters.doctor || '');
  const [format, setFormat] = useState<string>(filters.format || '');
  const [babySex, setBabySex] = useState<string>(filters.baby_sex || '');
  const [search, setSearch] = useState<string>(filters.search || '');
  const [showMobileFilters, setShowMobileFilters] = useState<boolean>(false);
  const [showEmptyMobileMonths, setShowEmptyMobileMonths] = useState<boolean>(false);
  const [downloading, setDownloading] = useState<'pdf' | 'image' | null>(null);
  const [downloadError, setDownloadError] = useState<string | null>(null);

  useEffect(() => {
    setCategory(filters.category || 'all');
    setDeliveryMode(filters.delivery_mode || '');
    setDateBasis(filters.date_basis || 'admission');
    setYearFilter(filters.year || 'all');
    setMonthFilter(filters.month || 'all');
    setDateFrom(filters.date_from || '');
    setDateTo(filters.date_to || '');
    setDoctor(filters.doctor || '');
    setFormat(filters.format || '');
    setBabySex(filters.baby_sex || '');
    setSearch(filters.search || '');
  }, [filters]);

  const buildQueryParams = (overrides: Record<string, string> = {}) => {
    const next: Record<string, string> = {
      category: overrides.category ?? category,
      delivery_mode: overrides.delivery_mode ?? deliveryMode,
      date_basis: overrides.date_basis ?? dateBasis,
      year: overrides.year ?? yearFilter,
      month: overrides.month ?? monthFilter,
      date_from: overrides.date_from ?? dateFrom,
      date_to: overrides.date_to ?? dateTo,
      doctor: overrides.doctor ?? doctor,
      format: overrides.format ?? format,
      baby_sex: overrides.baby_sex ?? babySex,
      search: overrides.search ?? search,
    };

    const clean: Record<string, string> = {};
    Object.entries(next).forEach(([k, v]) => {
      if (
        v !== '' &&
        !(k === 'category' && v === 'all') &&
        !(k === 'date_basis' && v === 'admission')
      ) {
        clean[k] = v;
      }
    });
    return clean;
  };

  const applyCategory = (nextCat: string) => {
    setCategory(nextCat);
    router.get('/reports/delivery', buildQueryParams({ category: nextCat }), {
      preserveState: true,
      preserveScroll: true,
    });
  };

  const applyYear = (nextYear: string) => {
    setYearFilter(nextYear);
    setMonthFilter('all');
    setDateFrom('');
    setDateTo('');
    router.get(
      '/reports/delivery',
      buildQueryParams({ year: nextYear, month: 'all', date_from: '', date_to: '' }),
      { preserveState: true, preserveScroll: true }
    );
  };

  const applyMonth = (nextMonth: string) => {
    setMonthFilter(nextMonth);
    setDateFrom('');
    setDateTo('');
    router.get('/reports/delivery', buildQueryParams({ month: nextMonth, date_from: '', date_to: '' }), {
      preserveState: true,
      preserveScroll: true,
    });
  };

  const handleFilterSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    router.get('/reports/delivery', buildQueryParams(), { preserveState: true });
  };

  const handleReset = () => {
    setCategory('all');
    setDeliveryMode('');
    setDateBasis('admission');
    setDateFrom('');
    setDateTo('');
    setDoctor('');
    setFormat('');
    setBabySex('');
    setSearch('');
    router.get('/reports/delivery');
  };

  const buildExportUrl = (exportType: 'pdf' | 'image' | 'csv' | 'month_csv') => {
    const params = new URLSearchParams(buildQueryParams());
    params.set('export', exportType);
    return `/reports/delivery?${params.toString()}`;
  };

  const handleDownloadBinary = async (type: 'pdf' | 'image') => {
    setDownloading(type);
    setDownloadError(null);
    const ext = type === 'pdf' ? 'pdf' : 'png';
    try {
      await downloadReportFile(buildExportUrl(type), `delivery_report_${category}.${ext}`);
    } catch {
      setDownloadError(`Unable to generate Delivery Report ${type.toUpperCase()}. Please try again.`);
    } finally {
      setDownloading(null);
    }
  };

  const handleExportCsv = () => {
    window.location.href = buildExportUrl('csv');
  };

  const primaryCards: Array<{
    key: Exclude<DeliveryCategoryKey, 'other'>;
    label: string;
    count: number;
    sub: string;
    bg: string;
    border: string;
    color: string;
    accent: string;
  }> = [
    {
      key: 'all',
      label: 'All',
      count: metrics.total_cases,
      sub: 'Total Cases',
      bg: '#f1f5f9',
      border: '#cbd5e1',
      color: '#0f172a',
      accent: '#2563eb',
    },
    { key: 'primi', label: 'Primi', count: metrics.primi_count, ...CATEGORY_STYLE.primi },
    { key: 'g2', label: 'G2', count: metrics.g2_count, ...CATEGORY_STYLE.g2 },
    { key: 'g3', label: 'G3', count: metrics.g3_count, ...CATEGORY_STYLE.g3 },
    { key: 'g4', label: 'G4', count: metrics.g4_count, ...CATEGORY_STYLE.g4 },
    { key: 'g5', label: 'G5', count: metrics.g5_count, ...CATEGORY_STYLE.g5 },
    { key: 'mtp', label: 'MTP', count: metrics.mtp_count, ...CATEGORY_STYLE.mtp },
    { key: 'twins', label: 'Twins', count: metrics.twins_count, ...CATEGORY_STYLE.twins },
  ];

  const activeAdvancedFilterCount = [
    deliveryMode,
    dateBasis !== 'admission' ? dateBasis : '',
    dateFrom,
    dateTo,
    doctor,
    format,
    babySex,
  ].filter(Boolean).length;

  const mobileMonthsToShow = showEmptyMobileMonths
    ? monthlyBreakdown
    : monthlyBreakdown.filter((m) => m.total_cases > 0 || monthFilter === m.month_key);
  const hiddenZeroMonthsCount = Math.max(0, monthlyBreakdown.length - mobileMonthsToShow.length);
  const activeMonthRow = monthlyBreakdown.find((m) => m.month_key === monthFilter);

  return (
    <AppLayout>
      <Head title="Delivery Report (Primi, G2–G5, MTP & Twins) — Guru Hospital" />

      {/* Header */}
      <div className="d-flex flex-column flex-xl-row justify-content-between align-items-xl-center gap-3 mb-4 no-print">
        <div>
          <div className="d-flex align-items-center gap-2 mb-1">
            <span className="p-2 rounded-circle" style={{ background: '#fce7f3', color: '#db2777' }}>
              <i className="bi bi-clipboard2-heart fs-5"></i>
            </span>
            <h1 className="h3 fw-bold mb-0 text-dark" style={{ letterSpacing: '-0.02em' }}>
              Delivery Report (Primi, G2–G5, MTP &amp; Twins)
            </h1>
          </div>
          <p className="text-muted mb-0" style={{ fontSize: '13.5px' }}>
            Obstetric delivery &amp; termination census grouped by Primi, G2, G3, G4, G5, MTP, and Twins
          </p>
        </div>

        <div className="fg-mobile-wrap-group d-flex flex-wrap align-items-center gap-2">
          <button
            type="button"
            onClick={() => handleDownloadBinary('pdf')}
            disabled={downloading !== null}
            className="btn btn-danger d-flex align-items-center justify-content-center gap-1 shadow-sm"
            style={{ borderRadius: '10px', fontSize: '13px' }}
          >
            {downloading === 'pdf' ? (
              <>
                <span className="spinner-border spinner-border-sm me-1" role="status"></span>
                Generating PDF...
              </>
            ) : (
              <>
                <i className="bi bi-file-earmark-pdf"></i> Download PDF
              </>
            )}
          </button>

          <button
            type="button"
            onClick={() => handleDownloadBinary('image')}
            disabled={downloading !== null}
            className="btn btn-primary d-flex align-items-center justify-content-center gap-1 shadow-sm"
            style={{ borderRadius: '10px', fontSize: '13px' }}
          >
            {downloading === 'image' ? (
              <>
                <span className="spinner-border spinner-border-sm me-1" role="status"></span>
                Generating Image...
              </>
            ) : (
              <>
                <i className="bi bi-file-earmark-image"></i> Download Image
              </>
            )}
          </button>

          <button
            type="button"
            onClick={handleExportCsv}
            className="btn btn-outline-secondary d-flex align-items-center justify-content-center gap-1 shadow-sm"
            style={{ borderRadius: '10px', fontSize: '13px' }}
          >
            <i className="bi bi-download"></i> Export CSV
          </button>

          <button
            type="button"
            onClick={() => window.print()}
            className="btn btn-light border d-flex align-items-center justify-content-center gap-1 shadow-sm"
            style={{ borderRadius: '10px', fontSize: '13px' }}
          >
            <i className="bi bi-printer"></i> Print
          </button>
        </div>
      </div>

      {downloadError && (
        <div className="alert alert-warning alert-dismissible d-flex justify-content-between align-items-center shadow-sm no-print">
          <span>
            <i className="bi bi-exclamation-triangle-fill me-2"></i>
            {downloadError}
          </span>
          <button type="button" className="btn-close" onClick={() => setDownloadError(null)} aria-label="Close" />
        </div>
      )}

      {/* 8 Classification Cards (4x2 on phone/tablet, 8-up on xl) */}
      <div className="fg-delivery-cards-grid mb-3">
        {primaryCards.map((card) => {
          const isSelected = category === card.key;
          return (
            <button
              key={card.key}
              type="button"
              onClick={() => applyCategory(card.key === 'all' ? 'all' : isSelected ? 'all' : card.key)}
              className="card h-100 w-100 text-start border-0 shadow-sm fg-deliv-mini-card"
              style={{
                background: '#ffffff',
                outline: isSelected ? `2px solid ${card.accent}` : '1px solid #e2e8f0',
              }}
            >
              <div className="d-flex justify-content-between align-items-center gap-1">
                <span
                  className="badge border text-uppercase"
                  style={{
                    background: card.bg,
                    borderColor: card.border,
                    color: card.color,
                    fontSize: '10px',
                    padding: '2px 6px',
                  }}
                >
                  {card.label}
                </span>
                {isSelected && (
                  <i
                    className="bi bi-check-circle-fill d-none d-sm-inline"
                    style={{ color: card.accent, fontSize: '12px' }}
                  ></i>
                )}
              </div>
              <div className="fs-4 fw-bold mt-1 mt-md-2 mb-0" style={{ color: card.color }}>
                {card.count}
              </div>
              <div className="text-muted small mt-1 d-none d-sm-block text-truncate" style={{ fontSize: '11px' }}>
                {card.sub}
              </div>
            </button>
          );
        })}
      </div>

      {/* Overall Summary Strip (Scrollable Chips on Phone, Bar on md+) */}
      <div className="fg-deliv-stat-chips d-md-none mb-3">
        <div className="fg-deliv-stat-chip">
          <span className="text-muted">LSCS:</span> <strong className="text-dark">{metrics.lscs_count}</strong>
        </div>
        <div className="fg-deliv-stat-chip">
          <span className="text-muted">Normal:</span> <strong className="text-success">{metrics.normal_count}</strong>
        </div>
        <div className="fg-deliv-stat-chip">
          <span className="text-muted">Twins:</span> <strong style={{ color: '#6b21a8' }}>{metrics.twins_count}</strong>
        </div>
        <div className="fg-deliv-stat-chip">
          <span className="text-muted">Steril.:</span> <strong className="text-primary">{metrics.sterilisation_count}</strong>
        </div>
        <div className="fg-deliv-stat-chip">
          <span className="text-muted">Babies:</span>{' '}
          <strong className="text-dark">
            {metrics.total_babies} ({metrics.male_babies}M/{metrics.female_babies}F)
          </strong>
        </div>
      </div>

      <div className="card border-0 shadow-sm mb-4 d-none d-md-block" style={{ borderRadius: '14px' }}>
        <div className="card-body py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-3 small">
          <div>
            <span className="text-muted">Total Obstetric / MTP Cases:</span>{' '}
            <strong className="text-dark">{metrics.total_cases}</strong>
          </div>
          <div>
            <span className="text-muted">LSCS:</span>{' '}
            <strong className="text-dark">{metrics.lscs_count}</strong>
          </div>
          <div>
            <span className="text-muted">Normal / Vaginal:</span>{' '}
            <strong className="text-success">{metrics.normal_count}</strong>
          </div>
          <div>
            <span className="text-muted">Twins:</span>{' '}
            <strong style={{ color: '#6b21a8' }}>{metrics.twins_count}</strong>
          </div>
          <div>
            <span className="text-muted">Sterilisation:</span>{' '}
            <strong className="text-primary">{metrics.sterilisation_count}</strong>
          </div>
          <div>
            <span className="text-muted">Live Babies:</span>{' '}
            <strong className="text-dark">
              {metrics.total_babies} ({metrics.male_babies}M / {metrics.female_babies}F)
            </strong>
          </div>
        </div>
      </div>

      {/* Category-Wise Breakdown Table / Mobile Micro-Grid Cards */}
      <div className="card border-0 shadow-sm mb-3 mb-md-4" style={{ borderRadius: '16px', overflow: 'hidden' }}>
        <div className="card-header bg-white py-3 px-3 px-md-4 border-bottom d-flex justify-content-between align-items-center">
          <div>
            <h5 className="card-title mb-0 fw-bold text-dark" style={{ fontSize: '15px' }}>
              Obstetric Classification Breakdown
            </h5>
            <div className="text-muted small">
              Tap any category (Primi, G2–G5, MTP, Twins) to filter below
            </div>
          </div>
        </div>

        {/* Mobile Category Cards (Fixes broken tfoot & avoids 9-row stacked cards) */}
        <div className="d-md-none p-2 bg-light-subtle d-flex flex-column gap-2">
          {categoryBreakdown.map((item) => {
            const isSelected = category === item.key;
            return (
              <button
                key={item.key}
                type="button"
                onClick={() => applyCategory(isSelected ? 'all' : item.key)}
                className="fg-cal-event-card text-start w-100"
                style={{
                  outline: isSelected ? `2px solid ${CATEGORY_STYLE[item.key]?.accent || '#2563eb'}` : 'none',
                }}
              >
                <div className="d-flex justify-content-between align-items-center mb-2">
                  <div className="d-flex align-items-center gap-2">
                    <CategoryBadge category={item.key} label={item.label} />
                    <span className="small text-muted">{item.share_pct.toFixed(1)}%</span>
                  </div>
                  <div className="fw-bold text-dark small">
                    {item.total} Case{item.total === 1 ? '' : 's'}
                  </div>
                </div>
                <div className="fg-deliv-micro-grid">
                  <div className="fg-deliv-micro-cell">
                    <div className="fg-deliv-micro-lbl">LSCS</div>
                    <div className="fg-deliv-micro-val">{item.lscs_count}</div>
                  </div>
                  <div className="fg-deliv-micro-cell">
                    <div className="fg-deliv-micro-lbl">Normal</div>
                    <div className="fg-deliv-micro-val text-success">{item.normal_count}</div>
                  </div>
                  <div className="fg-deliv-micro-cell">
                    <div className="fg-deliv-micro-lbl">Twins</div>
                    <div className="fg-deliv-micro-val" style={{ color: '#6b21a8' }}>
                      {item.twins_count}
                    </div>
                  </div>
                  <div className="fg-deliv-micro-cell">
                    <div className="fg-deliv-micro-lbl">Babies</div>
                    <div className="fg-deliv-micro-val">
                      {item.babies_count}
                    </div>
                  </div>
                </div>
              </button>
            );
          })}

          <button
            type="button"
            onClick={() => applyCategory(category === 'twins' ? 'all' : 'twins')}
            className="fg-cal-event-card text-start w-100"
            style={{
              background: '#faf5ff',
              borderColor: '#d8b4fe',
              outline: category === 'twins' ? '2px solid #9333ea' : 'none',
            }}
          >
            <div className="d-flex justify-content-between align-items-center">
              <div className="d-flex align-items-center gap-2">
                <CategoryBadge category="twins" label="Twins Subset" />
                <span className="small text-muted">{twinsSummary.share_pct.toFixed(1)}%</span>
              </div>
              <span className="fw-bold small" style={{ color: '#6b21a8' }}>
                {twinsSummary.total} Case{twinsSummary.total === 1 ? '' : 's'} &bull;{' '}
                {twinsSummary.babies_count} Babies
              </span>
            </div>
          </button>
        </div>

        {/* Desktop Table */}
        <div className="table-responsive d-none d-md-block">
          <table className="table table-hover align-middle mb-0" style={{ fontSize: '13px' }}>
            <thead className="table-light text-muted small text-uppercase">
              <tr>
                <th className="ps-4">Category</th>
                <th className="text-end">Total Cases</th>
                <th className="text-end">Share %</th>
                <th className="text-end">LSCS</th>
                <th className="text-end">Normal / FTND</th>
                <th className="text-end">MTP / Evac.</th>
                <th className="text-end">Twins</th>
                <th className="text-end">Sterilisation</th>
                <th className="text-end pe-4">Babies (M / F)</th>
              </tr>
            </thead>
            <tbody>
              {categoryBreakdown.map((item) => (
                <tr
                  key={item.key}
                  onClick={() => applyCategory(category === item.key ? 'all' : item.key)}
                  style={{ cursor: 'pointer' }}
                  className={category === item.key ? 'table-active' : ''}
                >
                  <td className="ps-4" data-label="Category">
                    <CategoryBadge category={item.key} label={item.label} />
                    <span className="text-muted small ms-2">{item.description}</span>
                  </td>
                  <td className="text-end fw-bold" data-label="Total Cases">
                    {item.total}
                  </td>
                  <td className="text-end text-muted" data-label="Share %">
                    {item.share_pct.toFixed(1)}%
                  </td>
                  <td className="text-end" data-label="LSCS">
                    {item.lscs_count}
                  </td>
                  <td className="text-end text-success fw-semibold" data-label="Normal / FTND">
                    {item.normal_count}
                  </td>
                  <td className="text-end text-danger fw-semibold" data-label="MTP / Evac.">
                    {item.mtp_mode_count}
                  </td>
                  <td className="text-end fw-semibold" style={{ color: '#6b21a8' }} data-label="Twins">
                    {item.twins_count}
                  </td>
                  <td className="text-end text-primary" data-label="Sterilisation">
                    {item.sterilisation_count}
                  </td>
                  <td className="text-end pe-4" data-label="Babies">
                    {item.babies_count} ({item.male_babies}M / {item.female_babies}F)
                  </td>
                </tr>
              ))}
            </tbody>
            <tfoot className="table-light fw-bold">
              <tr>
                <td className="ps-4">Total Matching Records</td>
                <td className="text-end">{metrics.total_cases}</td>
                <td className="text-end">{metrics.total_cases > 0 ? '100.0%' : '0.0%'}</td>
                <td className="text-end">{metrics.lscs_count}</td>
                <td className="text-end text-success">{metrics.normal_count}</td>
                <td className="text-end text-danger">{metrics.mtp_count}</td>
                <td className="text-end" style={{ color: '#6b21a8' }}>{metrics.twins_count}</td>
                <td className="text-end text-primary">{metrics.sterilisation_count}</td>
                <td className="text-end pe-4">
                  {metrics.total_babies} ({metrics.male_babies}M / {metrics.female_babies}F)
                </td>
              </tr>
              <tr
                onClick={() => applyCategory(category === 'twins' ? 'all' : 'twins')}
                style={{ cursor: 'pointer', background: category === 'twins' ? '#f3e8ff' : '#faf5ff' }}
              >
                <td className="ps-4">
                  <CategoryBadge category="twins" label="Twins Subset" />
                  <span className="text-muted fw-normal small ms-2">{twinsSummary.description}</span>
                </td>
                <td className="text-end">{twinsSummary.total}</td>
                <td className="text-end text-muted fw-normal">{twinsSummary.share_pct.toFixed(1)}%</td>
                <td className="text-end">{twinsSummary.lscs_count}</td>
                <td className="text-end text-success">{twinsSummary.normal_count}</td>
                <td className="text-end text-danger">{twinsSummary.mtp_mode_count}</td>
                <td className="text-end" style={{ color: '#6b21a8' }}>{twinsSummary.twins_count}</td>
                <td className="text-end text-primary">{twinsSummary.sterilisation_count}</td>
                <td className="text-end pe-4">
                  {twinsSummary.babies_count} ({twinsSummary.male_babies}M / {twinsSummary.female_babies}F)
                </td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>

      {/* Month-Wise Obstetric Breakdown Table / Compact Mobile Cards */}
      <div className="card border-0 shadow-sm mb-3 mb-md-4" style={{ borderRadius: '16px', overflow: 'hidden' }}>
        <div className="card-header bg-white py-3 px-3 px-md-4 border-bottom d-flex flex-column flex-md-row justify-content-between align-items-stretch align-items-md-center gap-2">
          <div>
            <h5 className="card-title mb-0 fw-bold text-dark d-flex align-items-center gap-2" style={{ fontSize: '15px' }}>
              <i className="bi bi-calendar3-range text-primary"></i>
              <span>
                Month-Wise Delivery Breakdown ({yearFilter === 'all' ? 'All Years' : yearFilter})
              </span>
            </h5>
            <div className="text-muted small">
              Tap any month to filter Primi, G2–G5, MTP &amp; Twins cases
            </div>
          </div>

          <div className="d-flex flex-wrap align-items-center gap-2 no-print">
            <select
              className="form-select form-select-sm fw-semibold flex-grow-1 flex-md-grow-0"
              style={{ minWidth: '120px' }}
              value={yearFilter}
              onChange={(e) => applyYear(e.target.value)}
              aria-label="Filter by Year"
            >
              <option value="all">All Years</option>
              {availableYears.map((yr) => (
                <option key={yr} value={String(yr)}>
                  Year {yr}
                </option>
              ))}
            </select>

            {monthFilter !== 'all' && (
              <button
                type="button"
                onClick={() => applyMonth('all')}
                className="btn btn-sm btn-primary"
              >
                All Months
              </button>
            )}

            <button
              type="button"
              onClick={() => {
                window.location.href = buildExportUrl('month_csv');
              }}
              className="btn btn-sm btn-outline-secondary d-flex align-items-center gap-1"
            >
              <i className="bi bi-download"></i> Month CSV
            </button>
          </div>
        </div>

        {/* Mobile Month-Wise Compact Micro-Grid Cards */}
        <div className="d-md-none p-2 bg-light-subtle d-flex flex-column gap-2">
          {mobileMonthsToShow.length === 0 ? (
            <div className="text-center py-4 text-muted small">
              No monthly obstetric data available for the selected filters.
            </div>
          ) : (
            mobileMonthsToShow.map((mb) => {
              const isActiveMonth = monthFilter === mb.month_key;
              return (
                <button
                  key={mb.month_key}
                  type="button"
                  onClick={() => applyMonth(isActiveMonth ? 'all' : mb.month_key)}
                  className="fg-cal-event-card text-start w-100"
                  style={{
                    outline: isActiveMonth ? '2px solid #2563eb' : 'none',
                    background: isActiveMonth ? '#eff6ff' : '#ffffff',
                  }}
                >
                  <div className="d-flex justify-content-between align-items-center gap-2 mb-2">
                    <div className="d-flex align-items-center gap-2">
                      <span className="fw-bold text-dark">{mb.month_label}</span>
                      {isActiveMonth && (
                        <span className="badge bg-primary" style={{ fontSize: '10px' }}>
                          Active
                        </span>
                      )}
                    </div>
                    <div className="small fw-bold text-dark">
                      {mb.total_cases} Case{mb.total_cases === 1 ? '' : 's'}
                      <span className="text-muted fw-normal ms-1">
                        • {mb.babies_count} Baby ({mb.male_babies}M/{mb.female_babies}F)
                      </span>
                    </div>
                  </div>

                  <div className="fg-deliv-micro-grid">
                    <div className="fg-deliv-micro-cell">
                      <div className="fg-deliv-micro-lbl">Primi</div>
                      <div className="fg-deliv-micro-val" style={{ color: mb.primi_count ? '#9d174d' : '#94a3b8' }}>
                        {mb.primi_count}
                      </div>
                    </div>
                    <div className="fg-deliv-micro-cell">
                      <div className="fg-deliv-micro-lbl">G2</div>
                      <div className="fg-deliv-micro-val" style={{ color: mb.g2_count ? '#0369a1' : '#94a3b8' }}>
                        {mb.g2_count}
                      </div>
                    </div>
                    <div className="fg-deliv-micro-cell">
                      <div className="fg-deliv-micro-lbl">G3</div>
                      <div className="fg-deliv-micro-val" style={{ color: mb.g3_count ? '#6d28d9' : '#94a3b8' }}>
                        {mb.g3_count}
                      </div>
                    </div>
                    <div className="fg-deliv-micro-cell">
                      <div className="fg-deliv-micro-lbl">G4</div>
                      <div className="fg-deliv-micro-val" style={{ color: mb.g4_count ? '#92400e' : '#94a3b8' }}>
                        {mb.g4_count}
                      </div>
                    </div>
                    <div className="fg-deliv-micro-cell">
                      <div className="fg-deliv-micro-lbl">G5</div>
                      <div className="fg-deliv-micro-val" style={{ color: mb.g5_count ? '#9a3412' : '#94a3b8' }}>
                        {mb.g5_count}
                      </div>
                    </div>
                    <div className="fg-deliv-micro-cell">
                      <div className="fg-deliv-micro-lbl">MTP</div>
                      <div className="fg-deliv-micro-val" style={{ color: mb.mtp_count ? '#991b1b' : '#94a3b8' }}>
                        {mb.mtp_count}
                      </div>
                    </div>
                    <div className="fg-deliv-micro-cell">
                      <div className="fg-deliv-micro-lbl">Twins</div>
                      <div className="fg-deliv-micro-val" style={{ color: mb.twins_count ? '#6b21a8' : '#94a3b8' }}>
                        {mb.twins_count}
                      </div>
                    </div>
                    <div className="fg-deliv-micro-cell">
                      <div className="fg-deliv-micro-lbl">LSCS / N</div>
                      <div className="fg-deliv-micro-val">
                        {mb.lscs_count}/{mb.normal_count}
                      </div>
                    </div>
                  </div>
                </button>
              );
            })
          )}

          {(hiddenZeroMonthsCount > 0 || showEmptyMobileMonths) && monthlyBreakdown.length > 0 && (
            <button
              type="button"
              onClick={() => setShowEmptyMobileMonths((prev) => !prev)}
              className="btn btn-sm btn-light border fw-semibold"
            >
              {showEmptyMobileMonths
                ? 'Hide Empty Months'
                : `Show All ${monthlyBreakdown.length} Months (${hiddenZeroMonthsCount} empty)`}
            </button>
          )}
        </div>

        {/* Desktop Month-Wise Table */}
        <div className="table-responsive d-none d-md-block">
          <table className="table table-hover align-middle mb-0" style={{ fontSize: '12.5px' }}>
            <thead className="table-light text-muted small text-uppercase">
              <tr>
                <th className="ps-4">Month</th>
                <th className="text-end">Total</th>
                <th className="text-end">Primi</th>
                <th className="text-end">G2</th>
                <th className="text-end">G3</th>
                <th className="text-end">G4</th>
                <th className="text-end">G5</th>
                <th className="text-end">MTP</th>
                <th className="text-end">Twins</th>
                <th className="text-end">LSCS</th>
                <th className="text-end">Normal</th>
                <th className="text-end pe-4">Babies (M / F)</th>
              </tr>
            </thead>
            <tbody>
              {monthlyBreakdown.length === 0 ? (
                <tr className="fg-empty-row">
                  <td colSpan={12} className="text-center py-4 text-muted small">
                    No monthly obstetric data available for the selected filters.
                  </td>
                </tr>
              ) : (
                monthlyBreakdown.map((mb) => {
                  const isActiveMonth = monthFilter === mb.month_key;
                  return (
                    <tr
                      key={mb.month_key}
                      onClick={() => applyMonth(isActiveMonth ? 'all' : mb.month_key)}
                      style={{ cursor: 'pointer' }}
                      className={
                        isActiveMonth
                          ? 'table-primary fw-semibold'
                          : mb.total_cases === 0
                          ? 'text-muted'
                          : ''
                      }
                    >
                      <td className="ps-4 fw-bold text-dark" data-label="Month">
                        {mb.month_label}
                        {isActiveMonth && (
                          <span className="badge bg-primary ms-2" style={{ fontSize: '10px' }}>
                            Active
                          </span>
                        )}
                      </td>
                      <td className="text-end fw-bold" data-label="Total">
                        {mb.total_cases}
                      </td>
                      <td className="text-end" style={{ color: '#9d174d' }} data-label="Primi">
                        {mb.primi_count}
                      </td>
                      <td className="text-end" style={{ color: '#0369a1' }} data-label="G2">
                        {mb.g2_count}
                      </td>
                      <td className="text-end" style={{ color: '#6d28d9' }} data-label="G3">
                        {mb.g3_count}
                      </td>
                      <td className="text-end" style={{ color: '#92400e' }} data-label="G4">
                        {mb.g4_count}
                      </td>
                      <td className="text-end" style={{ color: '#9a3412' }} data-label="G5">
                        {mb.g5_count}
                      </td>
                      <td className="text-end text-danger fw-semibold" data-label="MTP">
                        {mb.mtp_count}
                      </td>
                      <td className="text-end fw-semibold" style={{ color: '#6b21a8' }} data-label="Twins">
                        {mb.twins_count}
                      </td>
                      <td className="text-end" data-label="LSCS">
                        {mb.lscs_count}
                      </td>
                      <td className="text-end text-success" data-label="Normal">
                        {mb.normal_count}
                      </td>
                      <td className="text-end pe-4" data-label="Babies">
                        {mb.babies_count} ({mb.male_babies}M / {mb.female_babies}F)
                      </td>
                    </tr>
                  );
                })
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* Interactive Filter Card */}
      <div className="card border-0 shadow-sm mb-3 mb-md-4 no-print" style={{ borderRadius: '16px' }}>
        <div className="card-body p-3">
          {/* Category Quick Tabs */}
          <div className="fg-mobile-scroll-tabs d-flex flex-wrap gap-2 pb-3 mb-3 border-bottom">
            {primaryCards.map((card) => {
              const isSelected = category === card.key;
              return (
                <button
                  key={card.key}
                  type="button"
                  onClick={() => applyCategory(card.key)}
                  className="btn btn-sm rounded-pill border fw-semibold"
                  style={{
                    background: isSelected ? card.bg : '#ffffff',
                    borderColor: isSelected ? card.accent : '#cbd5e1',
                    color: isSelected ? card.color : '#475569',
                  }}
                >
                  {card.label} ({card.count})
                </button>
              );
            })}
            {metrics.other_count > 0 && (
              <button
                type="button"
                onClick={() => applyCategory('other')}
                className={`btn btn-sm rounded-pill ${
                  category === 'other' ? 'btn-secondary' : 'btn-outline-secondary'
                }`}
              >
                Unspecified ({metrics.other_count})
              </button>
            )}
          </div>

          {/* Mobile Compact Quick-Search + Expand Filters Row */}
          <div className="d-md-none d-flex align-items-center gap-2 mb-2">
            <input
              type="text"
              className="form-control form-control-sm flex-grow-1"
              placeholder="Search name, UHID, IP, MTP..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              onKeyDown={(e) => {
                if (e.key === 'Enter') {
                  e.preventDefault();
                  router.get('/reports/delivery', buildQueryParams(), { preserveState: true });
                }
              }}
            />
            <button
              type="button"
              className="btn btn-sm btn-dark flex-shrink-0"
              onClick={() => router.get('/reports/delivery', buildQueryParams(), { preserveState: true })}
              title="Search"
            >
              <i className="bi bi-search"></i>
            </button>
            <button
              type="button"
              className="btn btn-sm btn-outline-dark flex-shrink-0 d-inline-flex align-items-center gap-1"
              onClick={() => setShowMobileFilters((prev) => !prev)}
            >
              <i className="bi bi-sliders"></i>
              <span>Filters</span>
              {activeAdvancedFilterCount > 0 && (
                <span className="badge bg-primary rounded-pill">{activeAdvancedFilterCount}</span>
              )}
            </button>
          </div>

          <form
            onSubmit={handleFilterSubmit}
            className={`row g-2 align-items-end ${showMobileFilters ? 'd-flex pt-2 border-top' : 'd-none d-md-flex'}`}
          >
            <div className="col-12 col-sm-6 col-md-3">
              <label className="form-label small text-muted mb-1">
                Search Mother / UHID / Diagnosis
              </label>
              <input
                type="text"
                className="form-control form-control-sm"
                placeholder="Name, UHID, IP, PRIMI, MTP..."
                value={search}
                onChange={(e) => setSearch(e.target.value)}
              />
            </div>

            <div className="col-6 col-sm-3 col-md-2">
              <label className="form-label small text-muted mb-1">Date Basis</label>
              <select
                className="form-select form-select-sm"
                value={dateBasis}
                onChange={(e) => setDateBasis(e.target.value)}
              >
                <option value="admission">Admission Date</option>
                <option value="procedure">Delivery / Proc. Date</option>
                <option value="discharge">Discharge Date</option>
              </select>
            </div>

            <div className="col-6 col-sm-3 col-md-2">
              <label className="form-label small text-muted mb-1">From Date</label>
              <input
                type="date"
                className="form-control form-control-sm"
                value={dateFrom}
                onChange={(e) => {
                  setMonthFilter('all');
                  setDateFrom(e.target.value);
                }}
              />
            </div>

            <div className="col-6 col-sm-3 col-md-2">
              <label className="form-label small text-muted mb-1">To Date</label>
              <input
                type="date"
                className="form-control form-control-sm"
                value={dateTo}
                onChange={(e) => {
                  setMonthFilter('all');
                  setDateTo(e.target.value);
                }}
              />
            </div>

            <div className="col-6 col-sm-3 col-md-3">
              <label className="form-label small text-muted mb-1">Delivery Mode</label>
              <select
                className="form-select form-select-sm"
                value={deliveryMode}
                onChange={(e) => setDeliveryMode(e.target.value)}
              >
                <option value="">All Modes</option>
                <option value="lscs">LSCS</option>
                <option value="normal">Normal / Vaginal / FTND</option>
                <option value="mtp">MTP / Evacuation</option>
              </select>
            </div>

            <div className="col-6 col-sm-4 col-md-3">
              <label className="form-label small text-muted mb-1">Doctor / Obstetrician</label>
              <select
                className="form-select form-select-sm"
                value={doctor}
                onChange={(e) => setDoctor(e.target.value)}
              >
                <option value="">All Doctors</option>
                {doctors.map((doc) => (
                  <option key={doc} value={doc}>
                    {doc}
                  </option>
                ))}
              </select>
            </div>

            <div className="col-6 col-sm-4 col-md-2">
              <label className="form-label small text-muted mb-1">Scheme / Format</label>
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

            <div className="col-6 col-sm-4 col-md-2">
              <label className="form-label small text-muted mb-1">Baby Gender</label>
              <select
                className="form-select form-select-sm"
                value={babySex}
                onChange={(e) => setBabySex(e.target.value)}
              >
                <option value="">All</option>
                <option value="male">Male / Boy</option>
                <option value="female">Female / Girl</option>
              </select>
            </div>

            <div className="col-12 col-md-5 d-flex justify-content-end gap-2">
              <button type="submit" className="btn btn-sm btn-dark px-3">
                <i className="bi bi-funnel me-1"></i> Apply Filter
              </button>
              <button type="button" onClick={handleReset} className="btn btn-sm btn-outline-secondary px-3">
                Reset
              </button>
            </div>
          </form>
        </div>
      </div>

      {/* Patient-Wise Obstetric Register */}
      <div className="card border-0 shadow-sm" style={{ borderRadius: '16px', overflow: 'hidden' }}>
        <div className="card-header bg-white py-3 px-3 px-md-4 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div className="d-flex flex-wrap align-items-center gap-2">
            <h5 className="card-title mb-0 fw-bold text-dark" style={{ fontSize: '15px' }}>
              Patient-Wise Delivery &amp; MTP Register ({rows.length} record{rows.length === 1 ? '' : 's'})
            </h5>
            {activeMonthRow && (
              <button
                type="button"
                onClick={() => applyMonth('all')}
                className="btn btn-sm bg-primary-subtle border border-primary-subtle text-primary rounded-pill py-0 px-2"
                style={{ fontSize: '11.5px' }}
              >
                {activeMonthRow.month_short} &times;
              </button>
            )}
            {category !== 'all' && (
              <button
                type="button"
                onClick={() => applyCategory('all')}
                className="btn btn-sm btn-light border rounded-pill py-0 px-2"
                style={{ fontSize: '11.5px' }}
              >
                {category.toUpperCase()} &times;
              </button>
            )}
          </div>
        </div>

        {/* Mobile Cards */}
        <div className="d-md-none p-3 d-flex flex-column gap-2 bg-light-subtle">
          {rows.length === 0 ? (
            <div className="text-center py-4 text-muted small">
              No delivery or MTP records match the selected filters.
            </div>
          ) : (
            rows.map((row) => (
              <div key={row.id} className="fg-cal-event-card">
                <div className="d-flex justify-content-between align-items-start gap-2 mb-2">
                  <div className="d-flex flex-wrap gap-1 align-items-center">
                    <CategoryBadge category={row.category} label={row.category_label} />
                    {row.is_twins && <CategoryBadge category="twins" label="Twins" />}
                    {row.is_mtp && row.gravida_label && (
                      <span className="badge bg-light text-dark border" style={{ fontSize: '10px' }}>
                        {row.gravida_label}
                      </span>
                    )}
                    {row.has_sterilisation && (
                      <span className="badge bg-info-subtle text-info border border-info-subtle" style={{ fontSize: '10px' }}>
                        + Sterilisation
                      </span>
                    )}
                  </div>
                  <span className="small text-muted">{row.delivery_date_display || row.admission_date_display}</span>
                </div>
                <div className="fw-bold text-dark">{row.patient_name}</div>
                <div className="small text-muted mb-1">
                  {row.age ? `${row.age} Yrs • ` : ''}
                  <span className="font-monospace">UHID: {row.uhid}</span> &bull;{' '}
                  <span className="font-monospace">IP: {row.ip_no}</span>
                </div>
                {row.diagnosis && (
                  <div className="small text-dark p-2 rounded bg-light mb-1">{row.diagnosis}</div>
                )}
                <div className="small text-secondary mb-2">
                  <strong>{row.procedure_done}</strong> ({row.delivery_mode_label})
                  {row.surgeon ? ` • ${row.surgeon}` : ''}
                </div>
                <div className="d-flex justify-content-between align-items-center">
                  <span className="small fw-semibold">
                    {row.babies_count > 0
                      ? `${row.babies_count} Baby (${row.male_babies}M/${row.female_babies}F)`
                      : row.is_mtp
                      ? 'MTP Case'
                      : '—'}
                  </span>
                  <div className="d-flex gap-1">
                    <button
                      type="button"
                      onClick={() => openDocumentPreview(row.id)}
                      className="btn btn-sm btn-outline-dark py-1 px-2"
                      style={{ fontSize: '12px' }}
                    >
                      <i className="bi bi-eye me-1"></i>Review
                    </button>
                    <Link
                      href={`/admissions/${row.id}/edit`}
                      className="btn btn-sm btn-outline-primary py-1 px-2"
                      style={{ fontSize: '12px' }}
                    >
                      <i className="bi bi-pencil-square me-1"></i>Edit
                    </Link>
                  </div>
                </div>
              </div>
            ))
          )}
        </div>

        {/* Desktop Table */}
        <div className="table-responsive d-none d-md-block">
          <table className="table table-hover align-middle mb-0" style={{ fontSize: '12.5px' }}>
            <thead className="table-light text-muted small text-uppercase">
              <tr>
                <th className="ps-4" style={{ width: '11%' }}>Category</th>
                <th style={{ width: '19%' }}>Mother Details</th>
                <th style={{ width: '13%' }}>Dates</th>
                <th style={{ width: '21%' }}>Diagnosis &amp; ICD</th>
                <th style={{ width: '18%' }}>Procedure / Team</th>
                <th style={{ width: '10%' }}>Babies</th>
                <th className="text-end pe-4 no-print" style={{ width: '8%' }}>Actions</th>
              </tr>
            </thead>
            <tbody>
              {rows.length === 0 ? (
                <tr>
                  <td colSpan={7} className="text-center py-5 text-muted">
                    No delivery or MTP records match the selected filters.
                  </td>
                </tr>
              ) : (
                rows.map((row) => (
                  <tr key={row.id}>
                    <td className="ps-4">
                      <div className="d-flex flex-wrap gap-1">
                        <CategoryBadge category={row.category} label={row.category_label} />
                        {row.is_twins && <CategoryBadge category="twins" label="Twins" />}
                      </div>
                      {row.is_mtp && row.gravida_label && (
                        <div className="small text-muted mt-1">Gravida: {row.gravida_label}</div>
                      )}
                      {row.has_sterilisation && (
                        <div className="small text-primary fw-semibold mt-1">+ Sterilisation</div>
                      )}
                    </td>
                    <td>
                      <div className="fw-bold text-dark">{row.patient_name}</div>
                      <div className="text-muted small font-monospace">
                        UHID: {row.uhid} &bull; IP: {row.ip_no}
                      </div>
                      <div className="text-muted small">
                        {row.age ? `${row.age} Yrs • ` : ''}MRD: {row.mrd_no}
                      </div>
                    </td>
                    <td className="small">
                      {row.admission_date_display && <div>DOA: {row.admission_date_display}</div>}
                      {row.delivery_date_display && (
                        <div className="fw-semibold text-dark">Del: {row.delivery_date_display}</div>
                      )}
                      {row.discharge_date_display && (
                        <div className="text-muted">DOD: {row.discharge_date_display}</div>
                      )}
                    </td>
                    <td>
                      <div className="fw-semibold text-dark">{row.diagnosis || '—'}</div>
                      {row.icd_code && (
                        <div className="small font-monospace text-primary">ICD: {row.icd_code}</div>
                      )}
                    </td>
                    <td>
                      <div className="fw-semibold text-dark">{row.procedure_done}</div>
                      <div className="small text-muted">
                        {row.delivery_mode_label}
                        {row.surgeon ? ` • ${row.surgeon}` : ''}
                      </div>
                    </td>
                    <td className="small">
                      {row.babies_count > 0 ? (
                        <div>
                          <div className="fw-bold text-dark">{row.babies_count} Baby</div>
                          <div className="text-muted">
                            {row.male_babies}M / {row.female_babies}F
                          </div>
                        </div>
                      ) : row.is_mtp ? (
                        <span className="text-danger fw-semibold">MTP</span>
                      ) : (
                        <span className="text-muted">—</span>
                      )}
                    </td>
                    <td className="text-end pe-4 no-print">
                      <button
                        type="button"
                        onClick={() => openDocumentPreview(row.id)}
                        className="btn btn-sm btn-outline-secondary"
                        style={{ borderRadius: '8px', fontSize: '12px' }}
                      >
                        <i className="bi bi-eye me-1"></i> Review
                      </button>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>
    </AppLayout>
  );
}
