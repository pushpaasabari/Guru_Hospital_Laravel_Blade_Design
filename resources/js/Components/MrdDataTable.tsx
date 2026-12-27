import React, { useEffect, useMemo, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import ActionDropdown, { ActionDropdownItem, buildEditStageMenuItems } from './ActionDropdown';
import DataTablePaginationFooter, { DataTableSortIcon } from './DataTablePaginationFooter';
import { formatDate, parseWallClockParts } from '../utils/dateFormatter';
import {
  DISCHARGE_SUMMARY_FORMAT_OPTIONS,
  formatPaymentSummary,
  formatSummaryFormatShortLabel,
} from '../utils/dischargeFormatter';
import { useClinicalWorkflowOptions } from '../hooks/useClinicalWorkflowOptions';
import { resolveMrdNo } from '../utils/inputNormalizers';
import { openDocumentPreview } from '../utils/documentPreviewModal';

export interface MrdRecord {
  id: number;
  patient_name: string;
  uhid: string;
  ip_no: string;
  mrd_no?: string | null;
  resolved_mrd_no?: string | null;
  age?: string | null;
  sex?: string | null;
  admission_at?: string | null;
  discharge_at?: string | null;
  format?: string | null;
  surgery_type: string;
  diagnosis?: string | null;
  icd_code?: string | null;
  procedure_done?: string | null;
  procedure_name?: string | null;
  consultant?: string | null;
  department?: string | null;
  payment_mode?: string | null;
  payment_summary?: string | null;
  insurance_type?: string | null;
  insurance_company?: string | null;
  policy_number?: string | null;
  pre_auth_no?: string | null;
  pre_auth_status?: string | null;
  handover_name?: string | null;
  floor_incharge_name?: string | null;
  mrd_incharge_name?: string | null;
  status: string;
}

export interface MrdFilterQuery {
  date_from: string;
  date_to: string;
  date_basis: string;
  all_dates?: string;
  search: string;
  payment_mode: string;
  surgery_type: string;
  format: string;
  status: string;
  handover_status: string;
  icd_status: string;
}

interface Props {
  records: MrdRecord[];
  serverTotal: number;
  initialFilters: {
    date_from?: string;
    date_to?: string;
    date_basis?: string;
    all_dates?: boolean;
    search?: string;
    payment_mode?: string;
    surgery_type?: string;
    format?: string;
    status?: string;
    handover_status?: string;
    icd_status?: string;
  };
  onFiltersChange?: (query: MrdFilterQuery) => void;
  onExportCsv: () => void;
}

type CategoryTabKey =
  | 'all'
  | 'signed'
  | 'pending'
  | 'coded'
  | 'uncoded'
  | 'insurance'
  | 'cash';

type SortField =
  | 'default'
  | 'mrd_no'
  | 'patient_name'
  | 'admission_at'
  | 'icd_code'
  | 'consultant'
  | 'payment'
  | 'mrd_sign'
  | 'status';

type SortDirection = 'asc' | 'desc';

function resolveInitialCategoryTab(filters: Props['initialFilters']): CategoryTabKey {
  if (filters.handover_status === 'signed') return 'signed';
  if (filters.handover_status === 'pending') return 'pending';
  if (filters.icd_status === 'coded') return 'coded';
  if (filters.icd_status === 'uncoded') return 'uncoded';
  if (filters.payment_mode === 'insurance') return 'insurance';
  if (filters.payment_mode === 'cash') return 'cash';
  return 'all';
}

function getWallClockTimestamp(dateStr?: string | null): number {
  const parts = parseWallClockParts(dateStr);
  if (!parts) return 0;
  return new Date(parts.year, parts.month - 1, parts.day, parts.hour, parts.minute).getTime();
}

function getDateOnlyKey(dateStr?: string | null): string {
  const parts = parseWallClockParts(dateStr);
  if (!parts) return '';
  return `${parts.year}-${String(parts.month).padStart(2, '0')}-${String(parts.day).padStart(2, '0')}`;
}

function computeLosDays(admitStr?: string | null, dischStr?: string | null): number | null {
  const a = parseWallClockParts(admitStr);
  const d = parseWallClockParts(dischStr);
  if (!a || !d) return null;
  const admitDay = new Date(a.year, a.month - 1, a.day).getTime();
  const dischDay = new Date(d.year, d.month - 1, d.day).getTime();
  return Math.max(1, Math.round((dischDay - admitDay) / 86400000));
}

function isInsuranceRecord(item: MrdRecord): boolean {
  const pm = (item.payment_mode || '').trim().toLowerCase();
  const fmt = (item.format || '').trim().toLowerCase();
  return pm === 'insurance' || fmt === 'cmchistn' || fmt === 'private';
}

function isSignedRecord(item: MrdRecord): boolean {
  return Boolean(item.mrd_incharge_name && item.mrd_incharge_name.trim() !== '');
}

function isCodedRecord(item: MrdRecord): boolean {
  return Boolean(item.icd_code && item.icd_code.trim() !== '');
}

function getStatusBadgeClass(status: string): string {
  switch (status) {
    case 'generated':
      return 'bg-success-subtle text-success border border-success-subtle';
    case 'approved':
      return 'bg-primary-subtle text-primary border border-primary-subtle';
    case 'ready_for_review':
      return 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
    case 'returned_for_correction':
      return 'bg-danger-subtle text-danger border border-danger-subtle';
    default:
      return 'bg-light text-secondary border';
  }
}

export default function MrdDataTable({
  records,
  serverTotal,
  initialFilters,
  onFiltersChange,
  onExportCsv,
}: Props) {
  const { auth } = usePage<{ auth?: { user?: { can_edit?: boolean } } }>().props;
  const workflowOptions = useClinicalWorkflowOptions();
  const canEdit = Boolean(auth?.user?.can_edit ?? true);
  const [categoryTab, setCategoryTab] = useState<CategoryTabKey>(() =>
    resolveInitialCategoryTab(initialFilters)
  );
  const [searchQuery, setSearchQuery] = useState<string>(initialFilters.search || '');
  const [workflowFilter, setWorkflowFilter] = useState<string>(initialFilters.surgery_type || 'all');
  const [formatFilter, setFormatFilter] = useState<string>(initialFilters.format || 'all');
  const [statusFilter, setStatusFilter] = useState<string>(() => {
    if (!initialFilters.status) return 'all';
    return initialFilters.status === 'returned' ? 'returned_for_correction' : initialFilters.status;
  });
  const [dateFrom, setDateFrom] = useState<string>(initialFilters.date_from || '');
  const [dateTo, setDateTo] = useState<string>(initialFilters.date_to || '');
  const [dateBasis, setDateBasis] = useState<string>(initialFilters.date_basis || 'admission');
  const [allDates, setAllDates] = useState<boolean>(Boolean(initialFilters.all_dates));
  const [showDateFilters, setShowDateFilters] = useState<boolean>(
    Boolean(initialFilters.date_from || initialFilters.date_to || initialFilters.all_dates)
  );
  const [pageSize, setPageSize] = useState<number>(25);
  const [currentPage, setCurrentPage] = useState<number>(1);
  const [sortField, setSortField] = useState<SortField>('default');
  const [sortDirection, setSortDirection] = useState<SortDirection>('desc');

  const hasServerScopedDataset = Boolean(
    initialFilters.search ||
      initialFilters.date_from ||
      initialFilters.date_to ||
      initialFilters.all_dates ||
      initialFilters.payment_mode ||
      initialFilters.surgery_type ||
      initialFilters.format ||
      initialFilters.status ||
      initialFilters.handover_status ||
      initialFilters.icd_status
  );

  // Sync query filters back up for PDF / Image / CSV export buttons
  useEffect(() => {
    if (!onFiltersChange) return;
    onFiltersChange({
      date_from: dateFrom,
      date_to: dateTo,
      date_basis: dateBasis,
      all_dates: allDates || (!dateFrom && !dateTo) ? '1' : '',
      search: searchQuery.trim(),
      payment_mode: categoryTab === 'insurance' ? 'insurance' : categoryTab === 'cash' ? 'cash' : '',
      surgery_type: workflowFilter !== 'all' ? workflowFilter : '',
      format: formatFilter !== 'all' ? formatFilter : '',
      status: statusFilter !== 'all' ? statusFilter : '',
      handover_status: categoryTab === 'signed' ? 'signed' : categoryTab === 'pending' ? 'pending' : '',
      icd_status: categoryTab === 'coded' ? 'coded' : categoryTab === 'uncoded' ? 'uncoded' : '',
    });
  }, [
    categoryTab,
    searchQuery,
    workflowFilter,
    formatFilter,
    statusFilter,
    dateFrom,
    dateTo,
    dateBasis,
    allDates,
    onFiltersChange,
  ]);

  const tabCounts = useMemo(() => {
    let signed = 0;
    let pending = 0;
    let coded = 0;
    let uncoded = 0;
    let insurance = 0;
    let cash = 0;

    for (const item of records) {
      if (isSignedRecord(item)) signed++;
      else pending++;
      if (isCodedRecord(item)) coded++;
      else uncoded++;
      if (isInsuranceRecord(item)) insurance++;
      else cash++;
    }

    return {
      all: records.length,
      signed,
      pending,
      coded,
      uncoded,
      insurance,
      cash,
    };
  }, [records]);

  const categoryTabs: Array<{
    key: CategoryTabKey;
    label: string;
    icon: string;
    count: number;
    badgeBg?: string;
    badgeColor?: string;
  }> = [
    { key: 'all', label: 'All Files', icon: 'bi-archive', count: tabCounts.all },
    {
      key: 'signed',
      label: 'MRD Signed',
      icon: 'bi-patch-check',
      count: tabCounts.signed,
      badgeBg: '#dcfce7',
      badgeColor: '#15803d',
    },
    {
      key: 'pending',
      label: 'Pending Sign-Off',
      icon: 'bi-hourglass-split',
      count: tabCounts.pending,
      badgeBg: '#fef3c7',
      badgeColor: '#b45309',
    },
    {
      key: 'coded',
      label: 'ICD-10 Coded',
      icon: 'bi-upc-scan',
      count: tabCounts.coded,
      badgeBg: '#e0f2fe',
      badgeColor: '#0369a1',
    },
    {
      key: 'uncoded',
      label: 'Missing ICD-10',
      icon: 'bi-exclamation-circle',
      count: tabCounts.uncoded,
      badgeBg: '#fee2e2',
      badgeColor: '#b91c1c',
    },
    {
      key: 'insurance',
      label: 'Insurance',
      icon: 'bi-shield-check',
      count: tabCounts.insurance,
      badgeBg: '#ede9fe',
      badgeColor: '#6d28d9',
    },
    {
      key: 'cash',
      label: 'Cash / Self',
      icon: 'bi-cash-coin',
      count: tabCounts.cash,
      badgeBg: '#f1f5f9',
      badgeColor: '#475569',
    },
  ];

  const isFiltered =
    categoryTab !== 'all' ||
    searchQuery.trim() !== '' ||
    workflowFilter !== 'all' ||
    formatFilter !== 'all' ||
    statusFilter !== 'all' ||
    dateFrom !== '' ||
    dateTo !== '' ||
    hasServerScopedDataset;

  const filteredRecords = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();

    return records.filter((item) => {
      if (categoryTab === 'signed' && !isSignedRecord(item)) return false;
      if (categoryTab === 'pending' && isSignedRecord(item)) return false;
      if (categoryTab === 'coded' && !isCodedRecord(item)) return false;
      if (categoryTab === 'uncoded' && isCodedRecord(item)) return false;
      if (categoryTab === 'insurance' && !isInsuranceRecord(item)) return false;
      if (categoryTab === 'cash' && isInsuranceRecord(item)) return false;

      if (workflowFilter !== 'all' && item.surgery_type !== workflowFilter) return false;
      if (formatFilter !== 'all' && (item.format || '').toLowerCase() !== formatFilter) return false;
      if (statusFilter !== 'all' && item.status !== statusFilter) return false;

      if (dateFrom || dateTo) {
        const targetDate =
          dateBasis === 'discharge'
            ? getDateOnlyKey(item.discharge_at)
            : getDateOnlyKey(item.admission_at);
        if (!targetDate) return false;
        if (dateFrom && targetDate < dateFrom) return false;
        if (dateTo && targetDate > dateTo) return false;
      }

      if (q) {
        const mrdNo = item.resolved_mrd_no || resolveMrdNo(item.mrd_no, item.ip_no);
        const paymentText = item.payment_summary || formatPaymentSummary(item);
        const haystack = [
          mrdNo,
          item.patient_name,
          item.uhid,
          item.ip_no,
          item.diagnosis,
          item.icd_code,
          item.procedure_done,
          item.procedure_name,
          item.consultant,
          item.department,
          item.format,
          formatSummaryFormatShortLabel(item.format),
          paymentText,
          item.handover_name,
          item.floor_incharge_name,
          item.mrd_incharge_name,
          item.status,
        ]
          .filter(Boolean)
          .join(' ')
          .toLowerCase();
        if (!haystack.includes(q)) return false;
      }

      return true;
    });
  }, [
    records,
    categoryTab,
    workflowFilter,
    formatFilter,
    statusFilter,
    dateFrom,
    dateTo,
    dateBasis,
    searchQuery,
  ]);

  const sortedRecords = useMemo(() => {
    if (sortField === 'default') return filteredRecords;

    return [...filteredRecords].sort((a, b) => {
      const mul = sortDirection === 'asc' ? 1 : -1;

      if (sortField === 'admission_at') {
        return (getWallClockTimestamp(a.admission_at) - getWallClockTimestamp(b.admission_at)) * mul;
      }

      const getVal = (item: MrdRecord): string => {
        switch (sortField) {
          case 'mrd_no':
            return (item.resolved_mrd_no || resolveMrdNo(item.mrd_no, item.ip_no) || '').toLowerCase();
          case 'patient_name':
            return (item.patient_name || '').toLowerCase();
          case 'icd_code':
            return `${item.icd_code || ''} ${item.diagnosis || ''}`.trim().toLowerCase();
          case 'consultant':
            return `${item.procedure_done || item.procedure_name || ''} ${item.consultant || ''}`.trim().toLowerCase();
          case 'payment':
            return (item.payment_summary || formatPaymentSummary(item) || '').toLowerCase();
          case 'mrd_sign':
            return `${item.mrd_incharge_name ? '1' : '0'} ${item.mrd_incharge_name || ''}`.toLowerCase();
          case 'status':
            return (item.status || '').toLowerCase();
          default:
            return '';
        }
      };

      return getVal(a).localeCompare(getVal(b), undefined, { numeric: true }) * mul;
    });
  }, [filteredRecords, sortField, sortDirection]);

  const totalEntries = sortedRecords.length;
  const totalPages = pageSize === -1 ? 1 : Math.max(1, Math.ceil(totalEntries / pageSize));
  const safeCurrentPage = Math.min(currentPage, totalPages);

  const paginatedRecords = useMemo(() => {
    if (pageSize === -1) return sortedRecords;
    const start = (safeCurrentPage - 1) * pageSize;
    return sortedRecords.slice(start, start + pageSize);
  }, [sortedRecords, pageSize, safeCurrentPage]);

  const handleSort = (field: Exclude<SortField, 'default'>) => {
    if (sortField === field) {
      setSortDirection((prev) => (prev === 'asc' ? 'desc' : 'asc'));
    } else {
      setSortField(field);
      setSortDirection('asc');
    }
    setCurrentPage(1);
  };

  const handleResetFilters = () => {
    if (hasServerScopedDataset) {
      router.get('/reports/mrd');
      return;
    }
    setCategoryTab('all');
    setSearchQuery('');
    setWorkflowFilter('all');
    setFormatFilter('all');
    setStatusFilter('all');
    setDateFrom('');
    setDateTo('');
    setAllDates(false);
    setDateBasis('admission');
    setSortField('default');
    setCurrentPage(1);
  };

  const handleApplyServerDates = () => {
    const useAllDates = allDates || (!dateFrom && !dateTo);
    router.get(
      '/reports/mrd',
      {
        date_from: useAllDates ? '' : dateFrom,
        date_to: useAllDates ? '' : dateTo,
        date_basis: dateBasis,
        all_dates: useAllDates ? '1' : '',
        search: searchQuery,
        surgery_type: workflowFilter !== 'all' ? workflowFilter : '',
        format: formatFilter !== 'all' ? formatFilter : '',
        status: statusFilter !== 'all' ? statusFilter : '',
        handover_status:
          categoryTab === 'signed' ? 'signed' : categoryTab === 'pending' ? 'pending' : '',
        icd_status: categoryTab === 'coded' ? 'coded' : categoryTab === 'uncoded' ? 'uncoded' : '',
        payment_mode: categoryTab === 'insurance' ? 'insurance' : categoryTab === 'cash' ? 'cash' : '',
      },
      { preserveState: false }
    );
  };

  const buildRowActionMenuItems = (item: MrdRecord): ActionDropdownItem[] => [
    { type: 'header', label: 'MRD & Dossier Actions' },
    {
      type: 'external',
      label: 'Download MRD Form PDF',
      href: `/admissions/${item.id}/documents/pdf/mrd-form`,
      iconClass: 'bi bi-file-earmark-pdf text-success',
      className: 'fw-semibold',
    },
    {
      type: 'button',
      label: 'Review Document Pack',
      onClick: () => openDocumentPreview(item.id),
      iconClass: 'bi bi-eye text-primary',
      className: 'fw-semibold',
    },
    {
      type: 'external',
      label: 'Discharge Summary PDF',
      href: `/admissions/${item.id}/documents/pdf/discharge-summary`,
      iconClass: 'bi bi-file-earmark-text text-secondary',
    },
    {
      type: 'external',
      label: 'Complete 3-in-1 Pack PDF',
      href: `/admissions/${item.id}/documents/pdf/pack`,
      iconClass: 'bi bi-collection text-dark',
    },
    { type: 'divider' },
    {
      type: 'inertia',
      label: 'Audit Trail & Revisions',
      href: `/documents/${item.id}/history`,
      iconClass: 'bi bi-clock-history text-dark',
    },
  ];

  const buildRowEditMenuItems = (item: MrdRecord): ActionDropdownItem[] => [
    { type: 'header', label: 'Quick MRD Edit' },
    {
      type: 'inertia',
      label: 'Edit MRD & Sign-Off (Stage 5)',
      href: `/admissions/${item.id}/discharge`,
      iconClass: 'bi bi-clipboard2-check text-success',
      className: 'fw-semibold',
    },
    {
      type: 'inertia',
      label: 'Edit Admission / ICD-10 (Stage 1)',
      href: `/admissions/${item.id}/edit`,
      iconClass: 'bi bi-pencil text-primary',
      className: 'fw-semibold',
    },
    { type: 'divider' },
    ...buildEditStageMenuItems(item.id, 'All Clinical Stages'),
  ];

  const rowOffset = pageSize === -1 ? 0 : (safeCurrentPage - 1) * pageSize;

  return (
    <div className="card border-0 shadow-sm" style={{ borderRadius: '20px' }}>
      {/* 1. DataTable Header & Category Switcher Pills */}
      <div className="card-header bg-white pt-3 pb-2 px-3 px-md-4 border-0">
        <div className="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-2">
          <div className="d-flex align-items-center gap-2">
            <span className="p-2 rounded-circle" style={{ color: '#15803d', backgroundColor: '#dcfce7' }}>
              <i className="bi bi-archive fs-6"></i>
            </span>
            <div>
              <h5 className="card-title mb-0 fw-bold text-dark" style={{ fontSize: '16px', letterSpacing: '-0.01em' }}>
                Medical Records Department (MRD) Register
              </h5>
              <div className="text-muted small" style={{ fontSize: '12px' }}>
                Interactive MRD file index, ICD-10 audit &amp; handover tracker &bull; {totalEntries}{' '}
                {totalEntries === 1 ? 'record' : 'records'} matching
                {serverTotal > records.length && ` (showing latest ${records.length} of ${serverTotal})`}
              </div>
            </div>
          </div>

          <div className="d-flex flex-wrap align-items-center gap-2 no-print">
            <button
              type="button"
              onClick={onExportCsv}
              className="btn btn-sm btn-outline-secondary d-flex align-items-center gap-1 shadow-none"
              style={{ borderRadius: '8px', fontSize: '12.5px' }}
              title="Export matching MRD records to CSV"
            >
              <i className="bi bi-download"></i>
              <span>Export CSV</span>
            </button>
            {isFiltered && (
              <button
                type="button"
                onClick={handleResetFilters}
                className="btn btn-sm btn-light border text-secondary d-flex align-items-center gap-1 shadow-none"
                style={{ borderRadius: '8px', fontSize: '12.5px' }}
                title="Reset all filters and search"
              >
                <i className="bi bi-x-circle"></i>
                <span>Reset Filters</span>
              </button>
            )}
          </div>
        </div>

        {/* MRD Status & Coding Filter Pills */}
        <div className="d-flex flex-wrap fg-mobile-scroll-tabs gap-2 pt-2 border-top border-light-subtle no-print">
          {categoryTabs.map((tab) => {
            const isActive = categoryTab === tab.key;
            return (
              <button
                key={tab.key}
                type="button"
                onClick={() => {
                  setCategoryTab(tab.key);
                  setCurrentPage(1);
                }}
                className={`btn btn-sm d-flex align-items-center gap-2 transition-all ${
                  isActive
                    ? 'btn-primary text-white shadow-sm'
                    : 'btn-light border-0 text-secondary bg-light'
                }`}
                style={{
                  borderRadius: '20px',
                  padding: '5px 12px',
                  fontSize: '12.5px',
                  fontWeight: isActive ? 600 : 500,
                }}
              >
                <i className={`bi ${tab.icon}`}></i>
                <span>{tab.label}</span>
                <span
                  className="badge rounded-pill"
                  style={{
                    backgroundColor: isActive ? 'rgba(255, 255, 255, 0.28)' : tab.badgeBg || '#e2e8f0',
                    color: isActive ? '#fff' : tab.badgeColor || '#475569',
                    fontSize: '11px',
                    fontWeight: 600,
                  }}
                >
                  {tab.count}
                </span>
              </button>
            );
          })}
        </div>
      </div>

      {/* 2. Dynamic DataTable Toolbar (Show entries, Dropdowns, Date toggle, Live Search) */}
      <div className="card-body bg-light-subtle p-3 border-top border-bottom border-light-subtle no-print">
        <div className="row g-2 align-items-center justify-content-between">
          <div className="col-12 col-xl-8 d-flex flex-wrap align-items-center gap-2">
            <div className="d-flex align-items-center gap-1">
              <span className="text-muted small" style={{ fontSize: '12.5px' }}>
                Show
              </span>
              <select
                className="form-select form-select-sm shadow-none"
                value={pageSize}
                onChange={(e) => {
                  setPageSize(Number(e.target.value));
                  setCurrentPage(1);
                }}
                style={{ width: '80px', borderRadius: '8px', fontSize: '12.5px' }}
                aria-label="Entries per page"
              >
                <option value={10}>10</option>
                <option value={25}>25</option>
                <option value={50}>50</option>
                <option value={100}>100</option>
                <option value={-1}>All</option>
              </select>
              <span className="text-muted small" style={{ fontSize: '12.5px' }}>
                entries
              </span>
            </div>

            <div className="vr d-none d-sm-block my-1 text-muted opacity-25"></div>

            <select
              className="form-select form-select-sm shadow-none fg-filter-select"
              value={workflowFilter}
              onChange={(e) => {
                setWorkflowFilter(e.target.value);
                setCurrentPage(1);
              }}
              style={{ width: '135px', borderRadius: '8px', fontSize: '12.5px' }}
              aria-label="Filter by Workflow"
            >
              <option value="all">All Workflows</option>
              {workflowOptions.map((opt) => (
                <option key={opt.value} value={opt.value}>
                  {opt.label}
                </option>
              ))}
            </select>

            <select
              className="form-select form-select-sm shadow-none fg-filter-select"
              value={formatFilter}
              onChange={(e) => {
                setFormatFilter(e.target.value);
                setCurrentPage(1);
              }}
              style={{ width: '130px', borderRadius: '8px', fontSize: '12.5px' }}
              aria-label="Filter by Format"
            >
              <option value="all">All Formats</option>
              {DISCHARGE_SUMMARY_FORMAT_OPTIONS.map((opt) => (
                <option key={opt.value} value={opt.value}>
                  {opt.shortLabel}
                </option>
              ))}
            </select>

            <select
              className="form-select form-select-sm shadow-none fg-filter-select"
              value={statusFilter}
              onChange={(e) => {
                setStatusFilter(e.target.value);
                setCurrentPage(1);
              }}
              style={{ width: '140px', borderRadius: '8px', fontSize: '12.5px' }}
              aria-label="Filter by Dossier Status"
            >
              <option value="all">All Statuses</option>
              <option value="generated">Generated</option>
              <option value="approved">Approved</option>
              <option value="draft">Draft</option>
              <option value="returned_for_correction">Returned</option>
            </select>

            <button
              type="button"
              onClick={() => setShowDateFilters((prev) => !prev)}
              className={`btn btn-sm d-inline-flex align-items-center gap-1 shadow-none ${
                showDateFilters || dateFrom || dateTo ? 'btn-outline-primary' : 'btn-outline-secondary'
              }`}
              style={{ borderRadius: '8px', fontSize: '12.5px', padding: '5px 11px' }}
              title="Toggle DOA / DOD Date Range Filter"
            >
              <i className="bi bi-calendar-range"></i>
              <span>Dates</span>
              {(dateFrom || dateTo) && (
                <span className="badge bg-primary rounded-pill" style={{ fontSize: '9.5px' }}>
                  1
                </span>
              )}
            </button>
          </div>

          {/* Live Search Input */}
          <div className="col-12 col-xl-4">
            <div className="fg-search-input-wrap">
              <i className="bi bi-search fg-search-icon"></i>
              <input
                type="text"
                className="form-control form-control-sm shadow-none"
                placeholder="Live search MRD, name, UHID, IP, ICD-10..."
                value={searchQuery}
                onChange={(e) => {
                  setSearchQuery(e.target.value);
                  setCurrentPage(1);
                }}
                style={{ borderRadius: '8px', fontSize: '12.5px' }}
                aria-label="Live search MRD records"
              />
              {searchQuery && (
                <button
                  type="button"
                  onClick={() => {
                    setSearchQuery('');
                    setCurrentPage(1);
                  }}
                  className="btn btn-sm btn-link position-absolute top-50 end-0 translate-middle-y me-1 p-0 text-muted"
                  style={{ textDecoration: 'none', lineHeight: 1 }}
                  title="Clear search"
                >
                  <i className="bi bi-x-circle-fill"></i>
                </button>
              )}
            </div>
          </div>
        </div>

        {/* Collapsible Date Range Row */}
        {showDateFilters && (
          <div className="row g-2 align-items-end pt-2 mt-2 border-top border-light-subtle">
            <div className="col-6 col-md-3">
              <label className="form-label mb-1 small text-muted" style={{ fontSize: '11px' }}>
                From Date
              </label>
              <input
                type="date"
                className="form-control form-control-sm shadow-none"
                value={dateFrom}
                onChange={(e) => {
                  setAllDates(false);
                  setDateFrom(e.target.value);
                  setCurrentPage(1);
                }}
                style={{ borderRadius: '8px' }}
              />
            </div>
            <div className="col-6 col-md-3">
              <label className="form-label mb-1 small text-muted" style={{ fontSize: '11px' }}>
                To Date
              </label>
              <input
                type="date"
                className="form-control form-control-sm shadow-none"
                value={dateTo}
                onChange={(e) => {
                  setAllDates(false);
                  setDateTo(e.target.value);
                  setCurrentPage(1);
                }}
                style={{ borderRadius: '8px' }}
              />
            </div>
            <div className="col-6 col-md-3">
              <label className="form-label mb-1 small text-muted" style={{ fontSize: '11px' }}>
                Date Basis
              </label>
              <select
                className="form-select form-select-sm shadow-none"
                value={dateBasis}
                onChange={(e) => {
                  setDateBasis(e.target.value);
                  setCurrentPage(1);
                }}
                style={{ borderRadius: '8px' }}
              >
                <option value="admission">Admission Date (DOA)</option>
                <option value="discharge">Discharge Date (DOD)</option>
              </select>
            </div>
            <div className="col-6 col-md-3 d-flex align-items-center gap-2">
              <button
                type="button"
                onClick={handleApplyServerDates}
                className="btn btn-sm btn-outline-primary flex-grow-1"
                style={{ borderRadius: '8px', fontSize: '12px' }}
                title="Query server for the selected date range"
              >
                <i className="bi bi-cloud-arrow-down me-1"></i> Query Server
              </button>
              {allDates ? (
                <button
                  type="button"
                  onClick={() =>
                    router.get('/reports/mrd', { date_basis: dateBasis }, { preserveState: false })
                  }
                  className="btn btn-sm btn-light border text-secondary"
                  style={{ borderRadius: '8px', fontSize: '12px' }}
                >
                  This Month
                </button>
              ) : (
                <button
                  type="button"
                  onClick={() =>
                    router.get(
                      '/reports/mrd',
                      { all_dates: '1', date_basis: dateBasis },
                      { preserveState: false }
                    )
                  }
                  className="btn btn-sm btn-light border text-secondary"
                  style={{ borderRadius: '8px', fontSize: '12px' }}
                  title="Load all historical MRD records across all dates"
                >
                  All Dates
                </button>
              )}
            </div>
          </div>
        )}
      </div>

      {/* 3. Responsive MRD DataTable */}
      <div className="table-responsive">
        <table className="table table-hover align-top mb-0 fg-fit-table fg-table-compact fg-table-stack-lg" style={{ fontSize: '12px' }}>
          <thead className="table-light text-muted small text-uppercase" style={{ fontSize: '11px', letterSpacing: '0.04em' }}>
            <tr>
              <th className="text-center" style={{ width: '5%', userSelect: 'none', whiteSpace: 'nowrap' }}>
                S.No
              </th>
              <th
                onClick={() => handleSort('mrd_no')}
                style={{ cursor: 'pointer', userSelect: 'none', width: '9%' }}
                className={sortField === 'mrd_no' ? 'bg-primary-subtle text-primary' : ''}
              >
                <div className="d-flex align-items-center justify-content-between gap-1">
                  <span className="min-w-0">MRD File No.</span>
                  <DataTableSortIcon active={sortField === 'mrd_no'} direction={sortDirection} />
                </div>
              </th>
              <th
                onClick={() => handleSort('patient_name')}
                style={{ cursor: 'pointer', userSelect: 'none', width: '11.5%' }}
                className={sortField === 'patient_name' ? 'bg-primary-subtle text-primary' : ''}
              >
                <div className="d-flex align-items-center justify-content-between gap-1">
                  <span className="min-w-0">Patient / UHID / IP No.</span>
                  <DataTableSortIcon active={sortField === 'patient_name'} direction={sortDirection} />
                </div>
              </th>
              <th
                onClick={() => handleSort('admission_at')}
                style={{ cursor: 'pointer', userSelect: 'none', width: '10.5%' }}
                className={sortField === 'admission_at' ? 'bg-primary-subtle text-primary' : ''}
              >
                <div className="d-flex align-items-center justify-content-between gap-1">
                  <span className="min-w-0">DOA &amp; DOD (LOS)</span>
                  <DataTableSortIcon active={sortField === 'admission_at'} direction={sortDirection} />
                </div>
              </th>
              <th
                onClick={() => handleSort('icd_code')}
                style={{ cursor: 'pointer', userSelect: 'none', width: '12%' }}
                className={sortField === 'icd_code' ? 'bg-primary-subtle text-primary' : ''}
              >
                <div className="d-flex align-items-center justify-content-between gap-1">
                  <span className="min-w-0">Diagnosis &amp; ICD Code</span>
                  <DataTableSortIcon active={sortField === 'icd_code'} direction={sortDirection} />
                </div>
              </th>
              <th
                onClick={() => handleSort('consultant')}
                style={{ cursor: 'pointer', userSelect: 'none', width: '12%' }}
                className={sortField === 'consultant' ? 'bg-primary-subtle text-primary' : ''}
              >
                <div className="d-flex align-items-center justify-content-between gap-1">
                  <span className="min-w-0">Procedure / Consultant</span>
                  <DataTableSortIcon active={sortField === 'consultant'} direction={sortDirection} />
                </div>
              </th>
              <th
                onClick={() => handleSort('payment')}
                style={{ cursor: 'pointer', userSelect: 'none', width: '10%' }}
                className={sortField === 'payment' ? 'bg-primary-subtle text-primary' : ''}
              >
                <div className="d-flex align-items-center justify-content-between gap-1">
                  <span className="min-w-0">Payment / Insurance</span>
                  <DataTableSortIcon active={sortField === 'payment'} direction={sortDirection} />
                </div>
              </th>
              <th
                onClick={() => handleSort('mrd_sign')}
                style={{ cursor: 'pointer', userSelect: 'none', width: '9%' }}
                className={sortField === 'mrd_sign' ? 'bg-primary-subtle text-primary' : ''}
              >
                <div className="d-flex align-items-center justify-content-between gap-1">
                  <span className="min-w-0">MRD File Handover &amp; Sign</span>
                  <DataTableSortIcon active={sortField === 'mrd_sign'} direction={sortDirection} />
                </div>
              </th>
              <th
                onClick={() => handleSort('status')}
                style={{ cursor: 'pointer', userSelect: 'none', width: '9%' }}
                className={sortField === 'status' ? 'bg-primary-subtle text-primary' : ''}
              >
                <div className="d-flex align-items-center justify-content-between gap-1">
                  <span className="min-w-0">Status</span>
                  <DataTableSortIcon active={sortField === 'status'} direction={sortDirection} />
                </div>
              </th>
              <th className="text-end no-print" style={{ width: '12%', userSelect: 'none', whiteSpace: 'nowrap' }}>
                Actions
              </th>
            </tr>
          </thead>

          <tbody>
            {paginatedRecords.length === 0 ? (
              <tr className="fg-empty-row">
                <td colSpan={10} className="text-center py-5 text-muted">
                  <i className="bi bi-folder-x fs-2 d-block mb-2 text-muted"></i>
                  <h6 className="fw-semibold text-dark mb-1">No matching MRD records found</h6>
                  <p className="text-muted small mb-3">
                    {isFiltered
                      ? 'Try adjusting your search query, status pill, or date filters.'
                      : 'No MRD inpatient records have been recorded yet.'}
                  </p>
                  {isFiltered && (
                    <button
                      type="button"
                      onClick={handleResetFilters}
                      className="btn btn-sm btn-outline-primary"
                      style={{ borderRadius: '8px' }}
                    >
                      <i className="bi bi-arrow-counterclockwise me-1"></i> Reset All Filters
                    </button>
                  )}
                </td>
              </tr>
            ) : (
              paginatedRecords.map((item, idx) => {
                const mrdNo = item.resolved_mrd_no || resolveMrdNo(item.mrd_no, item.ip_no);
                const paymentText = item.payment_summary || formatPaymentSummary(item);
                const procLabel =
                  item.procedure_done || item.procedure_name || item.surgery_type.toUpperCase();
                const losDays = computeLosDays(item.admission_at, item.discharge_at);

                return (
                  <tr key={item.id}>
                    <td className="text-center px-1 fw-semibold text-muted" data-label="S.No">
                      {rowOffset + idx + 1}
                    </td>

                    <td data-label="MRD File No.">
                      <div className="font-monospace fw-bold text-dark">{mrdNo || '—'}</div>
                      {item.format && (
                        <span
                          className="badge bg-light text-secondary border text-uppercase mt-1"
                          style={{ fontSize: '9.5px', padding: '2px 5px' }}
                        >
                          {formatSummaryFormatShortLabel(item.format)}
                        </span>
                      )}
                    </td>

                    <td data-label="Patient / UHID / IP No.">
                      <div className="fw-bold text-dark">{item.patient_name}</div>
                      <div className="text-muted small">
                        UHID: <span className="font-monospace text-dark">{item.uhid}</span>
                      </div>
                      <div className="text-muted small">
                        IP No: <span className="font-monospace text-dark">{item.ip_no}</span>
                      </div>
                      {(item.age || item.sex) && (
                        <div className="text-muted" style={{ fontSize: '11px' }}>
                          {[item.age ? `${item.age} Yrs` : null, item.sex].filter(Boolean).join(' • ')}
                        </div>
                      )}
                    </td>

                    <td className="small" data-label="DOA & DOD (LOS)">
                      <div>
                        <span className="text-muted fw-semibold">DOA:</span>{' '}
                        {item.admission_at ? formatDate(item.admission_at) : '—'}
                      </div>
                      <div className="mt-1">
                        <span className="text-muted fw-semibold">DOD:</span>{' '}
                        {item.discharge_at ? (
                          <span className="text-dark fw-medium">{formatDate(item.discharge_at)}</span>
                        ) : (
                          <span
                            className="badge bg-info-subtle text-info-emphasis border border-info-subtle"
                            style={{ fontSize: '9.5px', padding: '2px 5px' }}
                          >
                            In Admission
                          </span>
                        )}
                      </div>
                      {losDays !== null && (
                        <div className="text-muted mt-1" style={{ fontSize: '11px' }}>
                          Stay: <strong>{losDays} Day(s)</strong>
                        </div>
                      )}
                    </td>

                    <td data-label="Diagnosis & ICD Code">
                      <div className="fw-medium text-dark">{item.diagnosis || '—'}</div>
                      {item.icd_code ? (
                        <span
                          className="badge bg-primary-subtle text-primary border border-primary-subtle mt-1"
                          style={{ fontSize: '10px', padding: '2px 6px' }}
                        >
                          ICD: {item.icd_code}
                        </span>
                      ) : (
                        <span
                          className="badge bg-danger-subtle text-danger border border-danger-subtle mt-1"
                          style={{ fontSize: '9.5px', padding: '2px 5px' }}
                        >
                          No ICD
                        </span>
                      )}
                    </td>

                    <td data-label="Procedure / Consultant">
                      <div className="fw-semibold text-dark">{procLabel}</div>
                      {item.consultant && (
                        <div className="text-muted small mt-1">{item.consultant}</div>
                      )}
                      {item.department && (
                        <div className="text-muted" style={{ fontSize: '11px' }}>
                          {item.department}
                        </div>
                      )}
                    </td>

                    <td className="small" data-label="Payment / Insurance">
                      <div className="fw-medium text-dark">{paymentText}</div>
                    </td>

                    <td className="small" data-label="MRD File Handover & Sign">
                      <div>
                        <span className="text-muted fw-semibold">Handover:</span>{' '}
                        {item.handover_name || '—'}
                      </div>
                      <div>
                        <span className="text-muted fw-semibold">Floor Incharge:</span>{' '}
                        {item.floor_incharge_name || '—'}
                      </div>
                      <div>
                        <span className="text-muted fw-semibold">MRD Incharge:</span>{' '}
                        <span className={item.mrd_incharge_name ? 'text-success fw-semibold' : ''}>
                          {item.mrd_incharge_name || '—'}
                        </span>
                      </div>
                    </td>

                    <td data-label="Status">
                      <span
                        className={`badge text-uppercase ${getStatusBadgeClass(item.status)}`}
                        style={{ fontSize: '9px', padding: '3px 5px' }}
                      >
                        {item.status.replace(/_/g, ' ')}
                      </span>
                    </td>

                    <td className="text-end no-print" data-label="Actions" style={{ whiteSpace: 'nowrap' }}>
                      <div className="d-inline-flex align-items-center justify-content-end gap-1 flex-nowrap">
                        {canEdit && (
                          <ActionDropdown
                            toggleTitle="Edit MRD & clinical stages"
                            toggleClassName="btn btn-sm btn-outline-primary dropdown-toggle d-inline-flex align-items-center gap-1"
                            toggleStyle={{
                              borderRadius: '8px',
                              fontSize: '11px',
                              padding: '3px 7px',
                              whiteSpace: 'nowrap',
                            }}
                            groupClassName="d-inline-block"
                            triggerLabel={
                              <>
                                <i className="bi bi-pencil"></i>
                                <span>Edit</span>
                              </>
                            }
                            fontSize="12px"
                            minMenuWidth={240}
                            items={buildRowEditMenuItems(item)}
                          />
                        )}
                        <ActionDropdown
                          toggleTitle="MRD & dossier actions"
                          toggleClassName="btn btn-sm btn-outline-secondary dropdown-toggle d-inline-flex align-items-center gap-1"
                          toggleStyle={{
                            borderRadius: '8px',
                            fontSize: '11px',
                            padding: '3px 7px',
                            whiteSpace: 'nowrap',
                          }}
                          groupClassName="d-inline-block"
                          triggerLabel={<span>Actions</span>}
                          fontSize="12px"
                          items={buildRowActionMenuItems(item)}
                        />
                      </div>
                    </td>
                  </tr>
                );
              })
            )}
          </tbody>
        </table>
      </div>

      {/* 4. DataTable Pagination Footer */}
      <DataTablePaginationFooter
        currentPage={safeCurrentPage}
        totalPages={totalPages}
        pageSize={pageSize}
        totalEntries={totalEntries}
        totalUnfiltered={records.length}
        isFiltered={isFiltered}
        itemLabel="MRD records"
        ariaLabel="MRD register pagination"
        onPageChange={setCurrentPage}
      />
    </div>
  );
}
