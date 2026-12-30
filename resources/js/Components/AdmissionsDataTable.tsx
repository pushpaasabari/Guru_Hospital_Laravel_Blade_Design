import React, { useEffect, useState, useMemo, useRef, useCallback } from 'react';
import { Link } from '@inertiajs/react';
import ActionDropdown, {
  buildAdmissionRowActionMenuItems,
  buildClinicalExamExportMenuItems,
  buildClinicalExamExportUrl,
  buildEditStageMenuItems,
} from './ActionDropdown';
import DischargeIntimationModal from './DischargeIntimationModal';
import { formatDate, parseWallClockParts } from '../utils/dateFormatter';
import { openDocumentPreview } from '../utils/documentPreviewModal';
import {
  DISCHARGE_SUMMARY_FORMAT_OPTIONS,
  formatSummaryFormatShortLabel,
  getClinicalWorkflowOption,
  isCancelledFormat,
} from '../utils/dischargeFormatter';
import { useClinicalWorkflowOptions } from '../hooks/useClinicalWorkflowOptions';
import {
  getPatientNameInitial,
  resolveMrdNo,
  stripPatientNamePrefix,
} from '../utils/inputNormalizers';

export interface AdmissionItem {
  id: number;
  patient_name: string;
  uhid: string;
  ip_no: string;
  mrd_no?: string;
  age?: string;
  sex?: string;
  format: string;
  surgery_type: string;
  diagnosis?: string;
  procedure_name?: string;
  procedure_done?: string;
  status: string;
  admission_at: string;
  procedure_at?: string;
  discharge_at: string;
  rejection_reason?: string;
  consultant?: string;
  department?: string;
  ward_room_no?: string;
  newborns?: Array<{ id: number }>;
}

export interface AdmissionsDataTableProps {
  admissions: {
    data: AdmissionItem[];
    current_page: number;
    last_page: number;
    total: number;
    per_page?: number;
    from?: number | null;
    to?: number | null;
    links: Array<{ url: string | null; label: string; active: boolean }>;
  };
  consultantOptions?: string[];
  counts: {
    total: number;
    draft: number;
    ready_for_review: number;
    returned_for_correction: number;
    approved: number;
    generated: number;
    superseded?: number;
    in_admission?: number;
  };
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
  mode?: 'directory' | 'archive';
  title?: string;
  subtitle?: string;
}

type SortField = 'patient_name' | 'uhid' | 'admission_at' | 'discharge_at' | 'consultant' | 'format' | 'status' | 'id';
type SortDirection = 'asc' | 'desc';

function extractIsoCalendarDate(raw?: string | null): string {
  const parts = parseWallClockParts(raw);
  if (!parts) return '';
  return `${parts.year}-${String(parts.month).padStart(2, '0')}-${String(parts.day).padStart(2, '0')}`;
}

export default function AdmissionsDataTable({
  admissions: initialAdmissions,
  consultantOptions: initialConsultantOptions,
  counts: initialCounts,
  filters: initialFilters = {},
  auth,
  mode = 'directory',
  title = 'Inpatient Admissions Directory',
  subtitle = 'Current inpatient records',
}: AdmissionsDataTableProps) {
  const isArchive = mode === 'archive';
  const workflowOptions = useClinicalWorkflowOptions();
  const directoryEndpoint = isArchive ? '/admissions/directory' : '/dashboard/directory';
  const defaultPerPage = isArchive ? 25 : 10;

  // Local datatable state hydrated by Inertia props and preloaded once for 0ms real-time search/filter/sort/paging
  const [tableAdmissions, setTableAdmissions] = useState(initialAdmissions);
  const [tableCounts, setTableCounts] = useState(initialCounts);
  const [tableConsultantOptions, setTableConsultantOptions] = useState<string[]>(initialConsultantOptions || []);
  const [activeFilters, setActiveFilters] = useState(initialFilters);

  const [cachedRows, setCachedRows] = useState<AdmissionItem[] | null>(() => {
    const initialHasCompleteDataset =
      initialCounts.total === initialAdmissions.data.length &&
      initialAdmissions.total === initialAdmissions.data.length;
    return initialHasCompleteDataset ? initialAdmissions.data : null;
  });
  const [preloadTruncated, setPreloadTruncated] = useState(false);

  const [searchQuery, setSearchQuery] = useState(initialFilters.search || '');
  const [statusFilter, setStatusFilter] = useState(initialFilters.status || 'all');
  const [formatFilter, setFormatFilter] = useState(initialFilters.format || 'all');
  const [workflowFilter, setWorkflowFilter] = useState(initialFilters.surgery_type || 'all');
  const [consultantFilter, setConsultantFilter] = useState(initialFilters.consultant || 'all');
  const [dateFrom, setDateFrom] = useState(initialFilters.date_from || '');
  const [dateTo, setDateTo] = useState(initialFilters.date_to || '');
  const [showDateFilters, setShowDateFilters] = useState<boolean>(
    isArchive ? Boolean(initialFilters.date_from || initialFilters.date_to) : false
  );
  const [sortField, setSortField] = useState<SortField>((initialFilters.sort as SortField) || 'id');
  const [sortDirection, setSortDirection] = useState<SortDirection>(initialFilters.dir === 'asc' ? 'asc' : 'desc');
  const [pageSize, setPageSize] = useState<number>(Number(initialFilters.per_page) || initialAdmissions.per_page || defaultPerPage);
  const [clientPage, setClientPage] = useState<number>(initialAdmissions.current_page || 1);
  const [intimationAdmission, setIntimationAdmission] = useState<any>(null);
  const [isTableLoading, setIsTableLoading] = useState(false);
  const [searchError, setSearchError] = useState<string | null>(null);

  const searchTimerRef = useRef<number | null>(null);
  const abortRef = useRef<AbortController | null>(null);
  const preloadAbortRef = useRef<AbortController | null>(null);
  const pendingSearchRef = useRef<string | null>(null);
  const requestSeqRef = useRef(0);
  const lastPropAdmissionsRef = useRef(initialAdmissions);
  const lastPropCountsRef = useRef(initialCounts);
  const navigateWithParamsRef = useRef<
    (overrides?: Record<string, string | number | boolean | undefined>, replace?: boolean) => void
  >(() => {});

  const clearPendingSearchTimer = useCallback(() => {
    if (searchTimerRef.current !== null) {
      window.clearTimeout(searchTimerRef.current);
      searchTimerRef.current = null;
    }
  }, []);

  useEffect(() => {
    return () => {
      clearPendingSearchTimer();
      abortRef.current?.abort();
      preloadAbortRef.current?.abort();
    };
  }, [clearPendingSearchTimer]);

  const preloadRowsForScope = useCallback(
    async (scope: { all_dates?: boolean; month?: string; date_from?: string; date_to?: string }, showSpinner = false) => {
      preloadAbortRef.current?.abort();
      const controller = new AbortController();
      preloadAbortRef.current = controller;

      const params = new URLSearchParams({ all: '1' });
      if (!isArchive) {
        if (scope.all_dates) {
          params.set('all_dates', '1');
        } else if (scope.date_from || scope.date_to) {
          if (scope.date_from) params.set('date_from', scope.date_from);
          if (scope.date_to) params.set('date_to', scope.date_to);
        } else if (scope.month) {
          params.set('month', scope.month);
        }
      }

      if (showSpinner) {
        setIsTableLoading(true);
      }
      setSearchError(null);

      try {
        const response = await fetch(`${directoryEndpoint}?${params.toString()}`, {
          headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
          },
          credentials: 'same-origin',
          signal: controller.signal,
        });
        const contentType = response.headers.get('content-type') || '';
        if (response.status === 401 || !contentType.includes('application/json')) {
          throw new Error('SESSION_EXPIRED');
        }
        if (!response.ok) {
          throw new Error(`HTTP_${response.status}`);
        }
        const payload = await response.json();
        if (preloadAbortRef.current !== controller) return;

        if (payload.truncated) {
          setCachedRows(null);
          setPreloadTruncated(true);
          return false;
        }

        setPreloadTruncated(false);
        setCachedRows(Array.isArray(payload.rows) ? payload.rows : []);
        setActiveFilters((prev) => ({
          ...prev,
          all_dates: Boolean(payload.all_dates),
          date_from: payload.date_from || '',
          date_to: payload.date_to || '',
          month: scope.month || '',
        }));
        if (!isArchive) {
          setDateFrom(payload.date_from || '');
          setDateTo(payload.date_to || '');
        }
        return true;
      } catch (err: any) {
        if (err?.name === 'AbortError' || preloadAbortRef.current !== controller) return false;
        if (showSpinner) {
          setSearchError(
            err?.message === 'SESSION_EXPIRED'
              ? 'Session expired. Please reload and sign in again.'
              : 'Unable to load admissions for this date range.'
          );
        }
        return false;
      } finally {
        if (showSpinner && preloadAbortRef.current === controller) {
          setIsTableLoading(false);
        }
      }
    },
    [directoryEndpoint, isArchive]
  );

  // One silent background preload per date scope so search/filter/sort/paging are 0ms with zero network requests
  useEffect(() => {
    if (cachedRows !== null || preloadTruncated) {
      return;
    }
    preloadRowsForScope(
      {
        all_dates: Boolean(initialFilters.all_dates),
        month: initialFilters.month,
        date_from: isArchive ? undefined : initialFilters.date_from,
        date_to: isArchive ? undefined : initialFilters.date_to,
      },
      false
    );
  }, [
    cachedRows,
    preloadTruncated,
    preloadRowsForScope,
    isArchive,
    initialFilters.all_dates,
    initialFilters.month,
    initialFilters.date_from,
    initialFilters.date_to,
  ]);

  // Sync only when the parent Inertia page sends genuinely new server props (e.g. Dashboard Month dropdown)
  useEffect(() => {
    if (initialAdmissions === lastPropAdmissionsRef.current && initialCounts === lastPropCountsRef.current) {
      return;
    }
    lastPropAdmissionsRef.current = initialAdmissions;
    lastPropCountsRef.current = initialCounts;

    abortRef.current?.abort();
    preloadAbortRef.current?.abort();
    clearPendingSearchTimer();
    pendingSearchRef.current = null;
    setSearchError(null);
    setPreloadTruncated(false);
    setTableAdmissions(initialAdmissions);
    setTableCounts(initialCounts);
    setTableConsultantOptions(initialConsultantOptions || []);
    setActiveFilters(initialFilters);

    const hasCompleteDataset =
      initialCounts.total === initialAdmissions.data.length &&
      initialAdmissions.total === initialAdmissions.data.length;
    setCachedRows(hasCompleteDataset ? initialAdmissions.data : null);

    setSearchQuery(initialFilters.search || '');
    setStatusFilter(initialFilters.status || 'all');
    setFormatFilter(initialFilters.format || 'all');
    setWorkflowFilter(initialFilters.surgery_type || 'all');
    setConsultantFilter(initialFilters.consultant || 'all');
    setDateFrom(initialFilters.date_from || '');
    setDateTo(initialFilters.date_to || '');
    setSortField((initialFilters.sort as SortField) || 'id');
    setSortDirection(initialFilters.dir === 'asc' ? 'asc' : 'desc');
    setPageSize(Number(initialFilters.per_page) || initialAdmissions.per_page || defaultPerPage);
    setClientPage(initialAdmissions.current_page || 1);
  }, [initialAdmissions, initialCounts, initialConsultantOptions, initialFilters, defaultPerPage, clearPendingSearchTimer]);

  const fetchServerDirectory = useCallback(
    (overrides: Record<string, string | number | boolean | undefined> = {}) => {
      const next: Record<string, string> = {};
      const resolvedSearch = overrides.search !== undefined ? String(overrides.search) : searchQuery;
      const resolvedStatus = overrides.status !== undefined ? String(overrides.status) : statusFilter;
      const resolvedFormat = overrides.format !== undefined ? String(overrides.format) : formatFilter;
      const resolvedWorkflow = overrides.surgery_type !== undefined ? String(overrides.surgery_type) : workflowFilter;
      const resolvedConsultant = overrides.consultant !== undefined ? String(overrides.consultant) : consultantFilter;
      const resolvedDateFrom = overrides.date_from !== undefined ? String(overrides.date_from) : dateFrom;
      const resolvedDateTo = overrides.date_to !== undefined ? String(overrides.date_to) : dateTo;
      const resolvedAllDates =
        overrides.all_dates !== undefined ? Boolean(overrides.all_dates) : Boolean(activeFilters.all_dates);
      const resolvedMonth =
        overrides.month !== undefined ? String(overrides.month) : String(activeFilters.month || '');
      const resolvedSort = overrides.sort !== undefined ? String(overrides.sort) : sortField;
      const resolvedDir = overrides.dir !== undefined ? String(overrides.dir) : sortDirection;
      const resolvedPerPage = overrides.per_page !== undefined ? Number(overrides.per_page) : pageSize;
      const resolvedPage = overrides.page !== undefined ? Number(overrides.page) : 1;

      if (resolvedSearch.trim()) next.search = resolvedSearch.trim();
      if (resolvedStatus && resolvedStatus !== 'all') next.status = resolvedStatus;
      if (resolvedFormat && resolvedFormat !== 'all') next.format = resolvedFormat;
      if (resolvedWorkflow && resolvedWorkflow !== 'all') next.surgery_type = resolvedWorkflow;
      if (resolvedConsultant && resolvedConsultant !== 'all') next.consultant = resolvedConsultant;

      if (!isArchive) {
        if (resolvedAllDates) {
          next.all_dates = '1';
        } else if (overrides.date_from !== undefined || overrides.date_to !== undefined) {
          if (resolvedDateFrom) next.date_from = resolvedDateFrom;
          if (resolvedDateTo) next.date_to = resolvedDateTo;
        } else if (resolvedMonth) {
          next.month = resolvedMonth;
        } else if (resolvedDateFrom || resolvedDateTo) {
          if (resolvedDateFrom) next.date_from = resolvedDateFrom;
          if (resolvedDateTo) next.date_to = resolvedDateTo;
        }
      } else {
        if (resolvedDateFrom) next.date_from = resolvedDateFrom;
        if (resolvedDateTo) next.date_to = resolvedDateTo;
      }

      if (resolvedSort && resolvedSort !== 'id') next.sort = resolvedSort;
      if (resolvedDir && (resolvedSort !== 'id' || resolvedDir !== 'desc')) next.dir = resolvedDir;
      if (resolvedPerPage && resolvedPerPage !== defaultPerPage) next.per_page = String(resolvedPerPage);
      if (resolvedPage > 1) next.page = String(resolvedPage);

      clearPendingSearchTimer();
      abortRef.current?.abort();
      const controller = new AbortController();
      abortRef.current = controller;
      const requestSeq = ++requestSeqRef.current;

      const qs = new URLSearchParams(next).toString();
      const requestUrl = qs ? `${directoryEndpoint}?${qs}` : directoryEndpoint;

      setSearchError(null);

      fetch(requestUrl, {
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
        signal: controller.signal,
      })
        .then(async (response) => {
          const contentType = response.headers.get('content-type') || '';
          if (response.status === 401 || !contentType.includes('application/json')) {
            throw new Error('SESSION_EXPIRED');
          }
          if (!response.ok) {
            throw new Error(`HTTP_${response.status}`);
          }
          return response.json();
        })
        .then((payload) => {
          if (requestSeqRef.current !== requestSeq) return;
          setTableAdmissions(payload.admissions);
          setTableCounts(payload.counts);
          setTableConsultantOptions(payload.consultantOptions || []);
          setActiveFilters(payload.filters || {});
          setDateFrom(payload.filters?.date_from || '');
          setDateTo(payload.filters?.date_to || '');
          setSortField((payload.filters?.sort as SortField) || 'id');
          setSortDirection(payload.filters?.dir === 'asc' ? 'asc' : 'desc');
          setPageSize(Number(payload.filters?.per_page) || payload.admissions?.per_page || defaultPerPage);

          const serverSearch = String(payload.filters?.search || '');
          if (pendingSearchRef.current !== null && pendingSearchRef.current.trim() === serverSearch.trim()) {
            pendingSearchRef.current = null;
          }
        })
        .catch((err: any) => {
          if (err?.name === 'AbortError' || requestSeqRef.current !== requestSeq) return;
          setSearchError(
            err?.message === 'SESSION_EXPIRED'
              ? 'Session expired. Please reload and sign in again.'
              : 'Unable to load matching records. Please try again.'
          );
        });
    },
    [
      clearPendingSearchTimer,
      directoryEndpoint,
      isArchive,
      defaultPerPage,
      searchQuery,
      statusFilter,
      formatFilter,
      workflowFilter,
      consultantFilter,
      dateFrom,
      dateTo,
      activeFilters.all_dates,
      activeFilters.month,
      sortField,
      sortDirection,
      pageSize,
    ]
  );

  const navigateWithParams = useCallback(
    (overrides: Record<string, string | number | boolean | undefined> = {}, _replace = true) => {
      const hasDashboardScopeChange =
        !isArchive &&
        (overrides.all_dates !== undefined ||
          overrides.month !== undefined ||
          overrides.date_from !== undefined ||
          overrides.date_to !== undefined);

      if (hasDashboardScopeChange) {
        const nextScope = {
          all_dates: overrides.all_dates !== undefined ? Boolean(overrides.all_dates) : Boolean(activeFilters.all_dates),
          month: overrides.month !== undefined ? String(overrides.month) : String(activeFilters.month || ''),
          date_from: overrides.date_from !== undefined ? String(overrides.date_from) : dateFrom,
          date_to: overrides.date_to !== undefined ? String(overrides.date_to) : dateTo,
        };
        setClientPage(1);
        if (!preloadTruncated) {
          preloadRowsForScope(nextScope, true).then((loaded) => {
            if (!loaded) {
              fetchServerDirectory({ ...overrides, page: 1 });
            }
          });
          return;
        }
      }

      if (!preloadTruncated) {
        if (overrides.search !== undefined) setSearchQuery(String(overrides.search));
        if (overrides.status !== undefined) setStatusFilter(String(overrides.status));
        if (overrides.format !== undefined) setFormatFilter(String(overrides.format));
        if (overrides.surgery_type !== undefined) setWorkflowFilter(String(overrides.surgery_type));
        if (overrides.consultant !== undefined) setConsultantFilter(String(overrides.consultant));
        if (overrides.date_from !== undefined) setDateFrom(String(overrides.date_from));
        if (overrides.date_to !== undefined) setDateTo(String(overrides.date_to));
        if (overrides.sort !== undefined) setSortField(overrides.sort as SortField);
        if (overrides.dir !== undefined) setSortDirection(overrides.dir === 'asc' ? 'asc' : 'desc');
        if (overrides.per_page !== undefined) setPageSize(Number(overrides.per_page));
        setClientPage(overrides.page !== undefined ? Number(overrides.page) : 1);
        return;
      }

      fetchServerDirectory(overrides);
    },
    [isArchive, activeFilters.all_dates, activeFilters.month, dateFrom, dateTo, preloadTruncated, preloadRowsForScope, fetchServerDirectory]
  );

  navigateWithParamsRef.current = navigateWithParams;

  const handleSearchChange = (nextValue: string) => {
    setSearchQuery(nextValue);
    setClientPage(1);
    if (!preloadTruncated) {
      return;
    }

    pendingSearchRef.current = nextValue;
    clearPendingSearchTimer();

    if (nextValue.trim() === (activeFilters.search || '').trim()) {
      abortRef.current?.abort();
      pendingSearchRef.current = null;
      return;
    }

    searchTimerRef.current = window.setTimeout(() => {
      searchTimerRef.current = null;
      navigateWithParamsRef.current({ search: nextValue, page: 1 });
    }, 200);
  };

  const handleSearchSubmitNow = () => {
    if (!preloadTruncated) {
      setClientPage(1);
      return;
    }
    clearPendingSearchTimer();
    if (searchQuery.trim() === (activeFilters.search || '').trim()) {
      pendingSearchRef.current = null;
      return;
    }
    pendingSearchRef.current = searchQuery;
    fetchServerDirectory({ search: searchQuery, page: 1 });
  };

  // Client-side instant dataset derivation (0ms filtering, counting, sorting, pagination across the whole scope)
  const useClientDataset = !preloadTruncated;
  const sourceRows = useMemo(
    () => (cachedRows !== null ? cachedRows : tableAdmissions.data),
    [cachedRows, tableAdmissions.data]
  );

  const displayCounts = useMemo(() => {
    if (!useClientDataset || cachedRows === null) {
      return tableCounts;
    }
    let draft = 0;
    let ready_for_review = 0;
    let returned_for_correction = 0;
    let approved = 0;
    let generated = 0;
    let superseded = 0;
    let in_admission = 0;

    for (const item of cachedRows) {
      switch (item.status) {
        case 'draft': draft += 1; break;
        case 'ready_for_review': ready_for_review += 1; break;
        case 'returned_for_correction': returned_for_correction += 1; break;
        case 'approved': approved += 1; break;
        case 'generated': generated += 1; break;
        case 'superseded': superseded += 1; break;
      }
      if ((!item.discharge_at || String(item.discharge_at).trim() === '') && !isCancelledFormat(item.format)) {
        in_admission += 1;
      }
    }

    return {
      total: cachedRows.length,
      draft,
      ready_for_review,
      returned_for_correction,
      approved,
      generated,
      superseded,
      in_admission,
    };
  }, [useClientDataset, cachedRows, tableCounts]);

  const filteredClientItems = useMemo(() => {
    if (!useClientDataset) {
      return tableAdmissions.data;
    }
    const q = searchQuery.trim().toLowerCase();

    return sourceRows.filter((item) => {
      if (statusFilter === 'in_admission') {
        if ((item.discharge_at && String(item.discharge_at).trim() !== '') || isCancelledFormat(item.format)) return false;
      } else if (statusFilter !== 'all' && item.status !== statusFilter) {
        return false;
      }

      if (formatFilter !== 'all' && item.format !== formatFilter) return false;
      if (workflowFilter !== 'all' && item.surgery_type !== workflowFilter) return false;
      if (consultantFilter !== 'all' && (item.consultant || '') !== consultantFilter) return false;

      if (isArchive && (dateFrom || dateTo)) {
        const admDate = extractIsoCalendarDate(item.admission_at);
        if (!admDate) return false;
        if (dateFrom && admDate < dateFrom) return false;
        if (dateTo && admDate > dateTo) return false;
      }

      if (q) {
        const haystack = [
          item.patient_name,
          item.uhid,
          item.ip_no,
          resolveMrdNo(item.mrd_no, item.ip_no),
          item.consultant,
          item.department,
          item.ward_room_no,
          item.diagnosis,
          item.procedure_name,
          item.procedure_done,
        ]
          .filter(Boolean)
          .join(' ')
          .toLowerCase();
        if (!haystack.includes(q)) return false;
      }

      return true;
    });
  }, [useClientDataset, tableAdmissions.data, sourceRows, searchQuery, statusFilter, formatFilter, workflowFilter, consultantFilter, isArchive, dateFrom, dateTo]);

  const sortedItems = useMemo(() => {
    if (!useClientDataset) {
      return tableAdmissions.data;
    }
    const factor = sortDirection === 'asc' ? 1 : -1;
    return [...filteredClientItems].sort((a, b) => {
      let cmp = 0;
      if (sortField === 'id') {
        cmp = a.id - b.id;
      } else {
        const av = String((a as any)[sortField] ?? '').toLowerCase();
        const bv = String((b as any)[sortField] ?? '').toLowerCase();
        cmp = av.localeCompare(bv);
      }
      if (cmp !== 0) return cmp * factor;
      return b.id - a.id;
    });
  }, [useClientDataset, tableAdmissions.data, filteredClientItems, sortField, sortDirection]);

  const totalEntries = useClientDataset ? sortedItems.length : (tableAdmissions.total ?? tableAdmissions.data.length);
  const totalPages = useClientDataset
    ? Math.max(1, Math.ceil(totalEntries / pageSize))
    : Math.max(1, tableAdmissions.last_page || 1);
  const currentPage = useClientDataset
    ? Math.min(Math.max(1, clientPage), totalPages)
    : (tableAdmissions.current_page || 1);
  const showingFrom = totalEntries === 0 ? 0 : (useClientDataset ? (currentPage - 1) * pageSize + 1 : (tableAdmissions.from ?? (currentPage - 1) * pageSize + 1));
  const showingTo = totalEntries === 0 ? 0 : (useClientDataset ? Math.min(currentPage * pageSize, totalEntries) : (tableAdmissions.to ?? Math.min(showingFrom + tableAdmissions.data.length - 1, totalEntries)));
  const paginatedItems = useClientDataset
    ? sortedItems.slice((currentPage - 1) * pageSize, currentPage * pageSize)
    : tableAdmissions.data;

  const inAdmissionCount =
    displayCounts.in_admission ??
    sourceRows.filter(
      (item) => (!item.discharge_at || String(item.discharge_at).trim() === '') && !isCancelledFormat(item.format)
    ).length;

  const consultantOptions = useMemo(() => {
    if (!useClientDataset || cachedRows === null) {
      if (tableConsultantOptions && tableConsultantOptions.length > 0) {
        return tableConsultantOptions;
      }
    }
    const names = new Set<string>();
    for (const item of sourceRows) {
      const c = item.consultant?.trim();
      if (c) names.add(c);
    }
    return Array.from(names).sort((a, b) => a.localeCompare(b));
  }, [useClientDataset, cachedRows, tableConsultantOptions, sourceRows]);

  // Status configuration
  const statusTabs = [
    { key: 'all', label: 'All Records', count: displayCounts.total, icon: 'bi-grid' },
    { key: 'ready_for_review', label: 'Review Pending', count: displayCounts.ready_for_review, icon: 'bi-clock-history', badgeBg: '#fffbeb', badgeColor: '#d97706' },
    { key: 'approved', label: 'Approved', count: displayCounts.approved, icon: 'bi-check2-circle', badgeBg: '#f0fdf4', badgeColor: '#16a34a' },
    { key: 'generated', label: 'Generated', count: displayCounts.generated, icon: 'bi-file-earmark-check', badgeBg: '#eff6ff', badgeColor: '#2563eb' },
    { key: 'draft', label: 'Drafts', count: displayCounts.draft, icon: 'bi-pencil-square', badgeBg: '#f8fafc', badgeColor: '#64748b' },
    { key: 'returned_for_correction', label: 'Returned', count: displayCounts.returned_for_correction, icon: 'bi-arrow-return-left', badgeBg: '#fef2f2', badgeColor: '#dc2626' },
    { key: 'in_admission', label: 'In Admission', count: inAdmissionCount, icon: 'bi-person-check', badgeBg: '#ecfdf5', badgeColor: '#059669' },
    ...((displayCounts.superseded ?? 0) > 0 || statusFilter === 'superseded'
      ? [{ key: 'superseded', label: 'Superseded', count: displayCounts.superseded ?? 0, icon: 'bi-archive', badgeBg: '#f1f5f9', badgeColor: '#475569' }]
      : []),
  ];

  const getStatusBadge = (st: string) => {
    switch (st) {
      case 'draft':
        return 'badge-draft';
      case 'ready_for_review':
        return 'badge-ready_for_review';
      case 'returned_for_correction':
        return 'badge-returned_for_correction';
      case 'approved':
        return 'badge-approved';
      case 'generated':
        return 'badge-generated';
      default:
        return 'badge-superseded';
    }
  };

  // Toggle column sort (server-side across all matching records)
  const handleSort = (field: SortField) => {
    const nextDir: SortDirection = sortField === field ? (sortDirection === 'asc' ? 'desc' : 'asc') : 'asc';
    setSortField(field);
    setSortDirection(nextDir);
    navigateWithParams({ sort: field, dir: nextDir, page: 1 });
  };

  // Reset all filters
  const handleResetFilters = () => {
    clearPendingSearchTimer();
    pendingSearchRef.current = null;
    setSearchQuery('');
    setStatusFilter('all');
    setFormatFilter('all');
    setWorkflowFilter('all');
    setConsultantFilter('all');
    if (isArchive) {
      setDateFrom('');
      setDateTo('');
    }
    setSortField('id');
    setSortDirection('desc');
    setClientPage(1);

    if (
      !isArchive &&
      (activeFilters.all_dates ||
        activeFilters.date_from !== (initialFilters.date_from || '') ||
        activeFilters.date_to !== (initialFilters.date_to || ''))
    ) {
      navigateWithParams({
        search: '',
        status: 'all',
        format: 'all',
        surgery_type: 'all',
        consultant: 'all',
        date_from: '',
        date_to: '',
        all_dates: false,
        month: '',
        sort: 'id',
        dir: 'desc',
        per_page: pageSize,
        page: 1,
      });
      return;
    }

    if (preloadTruncated) {
      fetchServerDirectory({
        search: '',
        status: 'all',
        format: 'all',
        surgery_type: 'all',
        consultant: 'all',
        date_from: isArchive ? '' : dateFrom,
        date_to: isArchive ? '' : dateTo,
        sort: 'id',
        dir: 'desc',
        per_page: pageSize,
        page: 1,
      });
    }
  };

  const hasDateFilterOverride = isArchive
    ? dateFrom !== '' || dateTo !== ''
    : Boolean(activeFilters.all_dates);

  const isFiltered =
    searchQuery.trim() !== '' ||
    statusFilter !== 'all' ||
    formatFilter !== 'all' ||
    workflowFilter !== 'all' ||
    consultantFilter !== 'all' ||
    hasDateFilterOverride;

  // Calculate length of stay duration without browser timezone drift
  const getStayDuration = (admAt?: string, disAt?: string) => {
    const p1 = parseWallClockParts(admAt);
    const p2 = parseWallClockParts(disAt);
    if (!p1 || !p2) return null;
    const utc1 = Date.UTC(p1.year, p1.month - 1, p1.day, p1.hours24 ?? 0, p1.minutes ?? 0);
    const utc2 = Date.UTC(p2.year, p2.month - 1, p2.day, p2.hours24 ?? 0, p2.minutes ?? 0);
    const diffDays = Math.ceil(Math.abs(utc2 - utc1) / (1000 * 60 * 60 * 24));
    return diffDays <= 1 ? '1 Day' : `${diffDays} Days`;
  };

  // Export current page rows to CSV using Blob (safe for `#` characters) and neutralize formula triggers
  const exportToCSV = () => {
    if (sortedItems.length === 0) return;
    const csvCell = (val?: string | number | null) => {
      const raw = String(val ?? '');
      const safe = /^[\s]*[=+\-@\t\r]/.test(raw) && !/^-[0-9]+(?:\.[0-9]+)?$/.test(raw) ? `'${raw}` : raw;
      return `"${safe.replace(/"/g, '""')}"`;
    };
    const headers = [
      'ID',
      'Patient Name',
      'Age',
      'Sex',
      'UHID',
      'IP No',
      'MRD No',
      'Admission Date',
      'Discharge Date',
      'Stay',
      'Consultant Doctor',
      'Department',
      'Diagnosis',
      'Procedure',
      'Format',
      'Workflow',
      'Status',
    ];
    const rows = sortedItems.map((item) => [
      item.id,
      csvCell(item.patient_name),
      csvCell(item.age),
      csvCell(item.sex),
      csvCell(item.uhid),
      csvCell(item.ip_no),
      csvCell(resolveMrdNo(item.mrd_no, item.ip_no)),
      csvCell(item.admission_at ? formatDate(item.admission_at) : ''),
      csvCell(item.discharge_at ? formatDate(item.discharge_at) : ''),
      csvCell(getStayDuration(item.admission_at, item.discharge_at) || ''),
      csvCell(item.consultant),
      csvCell(item.department),
      csvCell(item.diagnosis),
      csvCell(item.procedure_done || item.procedure_name),
      csvCell(item.format),
      csvCell(item.surgery_type),
      csvCell(item.status),
    ]);
    const csvContent = '\uFEFF' + [headers.join(','), ...rows.map((e) => e.join(','))].join('\n');
    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const blobUrl = URL.createObjectURL(blob);
    const istToday = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date());
    const link = document.createElement('a');
    link.setAttribute('href', blobUrl);
    link.setAttribute('download', `inpatient_admissions_${mode}_${istToday}.csv`);
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(blobUrl);
  };

  // Helper for sort icon
  const renderSortIcon = (field: SortField) => {
    if (sortField !== field) {
      return <i className="bi bi-arrow-down-up text-muted ms-1 opacity-50" style={{ fontSize: '11px' }}></i>;
    }
    return sortDirection === 'asc' ? (
      <i className="bi bi-sort-alpha-down text-primary ms-1 fw-bold" style={{ fontSize: '13px' }}></i>
    ) : (
      <i className="bi bi-sort-alpha-down-alt text-primary ms-1 fw-bold" style={{ fontSize: '13px' }}></i>
    );
  };

  // Page range numbers
  const pageNumbers = useMemo(() => {
    if (totalPages <= 7) {
      return Array.from({ length: totalPages }, (_, i) => i + 1);
    }
    if (currentPage <= 4) {
      return [1, 2, 3, 4, 5, '...', totalPages];
    }
    if (currentPage >= totalPages - 3) {
      return [1, '...', totalPages - 4, totalPages - 3, totalPages - 2, totalPages - 1, totalPages];
    }
    return [1, '...', currentPage - 1, currentPage, currentPage + 1, '...', totalPages];
  }, [currentPage, totalPages]);

  const renderRowActionDropdowns = (item: AdmissionItem) => {
    const canShowEdit = Boolean(auth.user?.can_edit);

    return (
      <div className="d-inline-flex align-items-center justify-content-end gap-1 flex-nowrap">
        {canShowEdit && (
          <ActionDropdown
            toggleTitle="Edit admission & clinical stages"
            toggleClassName="btn btn-sm btn-outline-primary dropdown-toggle d-inline-flex align-items-center gap-1"
            toggleStyle={{
              borderRadius: '8px',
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
            minMenuWidth={210}
            items={buildEditStageMenuItems(item.id, 'Edit Clinical Stage')}
          />
        )}
        <ActionDropdown
          toggleTitle="Admission & dossier actions"
          toggleClassName="btn btn-sm btn-outline-secondary dropdown-toggle d-inline-flex align-items-center gap-1"
          toggleStyle={{
            borderRadius: '8px',
            whiteSpace: 'nowrap',
          }}
          groupClassName="d-inline-block"
          triggerLabel={<span>Actions</span>}
          fontSize="12px"
          minMenuWidth={240}
          items={buildAdmissionRowActionMenuItems(item.id, {
            isArchive,
            canDownloadPdf: item.status === 'approved' || item.status === 'generated',
            onCopyIntimation: () => setIntimationAdmission(item),
          })}
        />
      </div>
    );
  };

  return (
    <div className="card shadow-sm border-0" style={{ borderRadius: '20px' }}>
      {/* 1. Status Filter Pills Bar (Dynamic Datatable Category Switcher) */}
      <div className="card-header bg-white pt-3 pb-2 px-3 px-md-4 border-0">
        <div className="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-2">
          <div className="d-flex align-items-center gap-2">
            <span className="p-2 rounded-circle bg-primary-subtle text-primary">
              <i className="bi bi-hospital fs-6"></i>
            </span>
            <div>
              <div className="d-flex flex-wrap align-items-center gap-2">
                <h5 className="card-title mb-0 fw-bold text-dark" style={{ fontSize: '16px', letterSpacing: '-0.01em' }}>
                  {title}
                </h5>
                {!isArchive && (
                  <span
                    className={`badge border ${
                      activeFilters.all_dates
                        ? 'bg-secondary-subtle text-dark border-secondary-subtle'
                        : 'bg-primary-subtle text-primary border-primary-subtle'
                    }`}
                    style={{ fontSize: '11px', fontWeight: 600 }}
                  >
                    {activeFilters.all_dates
                      ? 'All Dates'
                      : dateFrom && dateTo
                      ? `${formatDate(dateFrom)} – ${formatDate(dateTo)}`
                      : 'Current Month'}
                  </span>
                )}
              </div>
              <div className="text-muted small" style={{ fontSize: '12px' }}>
                {subtitle} &bull; {totalEntries} {totalEntries === 1 ? 'patient' : 'patients'} matching
              </div>
            </div>
          </div>

          <div className="d-flex flex-wrap align-items-center gap-2">
            {!isArchive && (
              <button
                type="button"
                onClick={() => {
                  clearPendingSearchTimer();
                  pendingSearchRef.current = null;
                  navigateWithParams({
                    all_dates: !activeFilters.all_dates,
                    date_from: '',
                    date_to: '',
                    month: '',
                    page: 1,
                  });
                }}
                className={`btn btn-sm d-flex align-items-center gap-1 shadow-none ${
                  activeFilters.all_dates ? 'btn-primary' : 'btn-outline-secondary'
                }`}
                style={{ borderRadius: '8px', fontSize: '12.5px' }}
                title={
                  activeFilters.all_dates
                    ? 'Switch back to Current Month Admissions Directory'
                    : 'Show all historical admissions across all months'
                }
              >
                <i className="bi bi-calendar3"></i>
                <span>{activeFilters.all_dates ? 'Current Month' : 'All Dates'}</span>
              </button>
            )}
            <button
              type="button"
              onClick={exportToCSV}
              className="btn btn-sm btn-outline-secondary d-flex align-items-center gap-1 shadow-none"
              style={{ borderRadius: '8px', fontSize: '12.5px' }}
              title="Export current table to CSV spreadsheet"
            >
              <i className="bi bi-download"></i>
              <span>Export CSV</span>
            </button>
            <ActionDropdown
              toggleTitle="Export 2.2 Clinical & Systemic Examination options (CSV / JSON)"
              minMenuWidth={250}
              fontSize="12.5px"
              items={buildClinicalExamExportMenuItems({
                search: searchQuery,
                status: statusFilter,
                format: formatFilter,
                surgery_type: workflowFilter,
                consultant: consultantFilter,
                date_from: dateFrom,
                date_to: dateTo,
              })}
              primaryAction={
                <a
                  href={buildClinicalExamExportUrl('json', {
                    filters: {
                      search: searchQuery,
                      status: statusFilter,
                      format: formatFilter,
                      surgery_type: workflowFilter,
                      consultant: consultantFilter,
                      date_from: dateFrom,
                      date_to: dateTo,
                    },
                  })}
                  className="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1 shadow-none"
                  style={{ fontSize: '12.5px', borderRadius: '8px 0 0 8px' }}
                  title="Download filtered 2.2 Clinical & Systemic Examination data + phrase analytics (JSON)"
                >
                  <i className="bi bi-clipboard2-pulse"></i>
                  <span>Export 2.2 Exam</span>
                </a>
              }
              toggleStyle={{ borderRadius: '0 8px 8px 0' }}
            />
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

        {/* Dynamic Status Filter Tabs */}
        <div className="d-flex flex-wrap fg-mobile-scroll-tabs gap-1 gap-md-2 pt-2 border-top border-light-subtle">
          {statusTabs.map((tab) => {
            const isActive = statusFilter === tab.key;
            return (
              <button
                key={tab.key}
                type="button"
                onClick={() => {
                  setStatusFilter(tab.key);
                  navigateWithParams({ status: tab.key, page: 1 });
                }}
                className={`btn btn-sm d-flex align-items-center gap-1 transition-all ${
                  isActive
                    ? 'btn-primary text-white shadow-sm'
                    : 'btn-light border-0 text-secondary bg-light'
                }`}
                style={{
                  borderRadius: '20px',
                  padding: '4px 10px',
                  fontSize: '12px',
                  fontWeight: isActive ? 600 : 500,
                }}
              >
                <i className={`bi ${tab.icon}`}></i>
                <span>{tab.label}</span>
                <span
                  className="badge rounded-pill"
                  style={{
                    backgroundColor: isActive ? 'rgba(255, 255, 255, 0.28)' : (tab.badgeBg || '#e2e8f0'),
                    color: isActive ? '#fff' : (tab.badgeColor || '#475569'),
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

      {/* 2. Dynamic Controls Header (Search, Page Size, Quick Dropdowns) */}
      <div className="card-body bg-light-subtle p-3 border-top border-bottom border-light-subtle">
        <div className="row g-2 align-items-center justify-content-between">
          {/* Entries per page & Workflow / Format / Doctor filters */}
          <div className="col-12 col-xl-8 d-flex flex-wrap align-items-center gap-2">
            <div className="d-flex align-items-center gap-1">
              <span className="text-muted small" style={{ fontSize: '12.5px' }}>Show</span>
              <select
                aria-label="Entries per page"
                className="form-select form-select-sm shadow-none"
                value={pageSize}
                onChange={(e) => {
                  const nextSize = Number(e.target.value);
                  setPageSize(nextSize);
                  navigateWithParams({ per_page: nextSize, page: 1 });
                }}
                style={{ width: '80px', borderRadius: '8px', fontSize: '12.5px' }}
              >
                <option value={10}>10</option>
                <option value={25}>25</option>
                <option value={50}>50</option>
                <option value={100}>100</option>
                <option value={200}>200</option>
              </select>
              <span className="text-muted small" style={{ fontSize: '12.5px' }}>entries</span>
            </div>

            <div className="vr d-none d-sm-block my-1 text-muted opacity-25"></div>

            {/* Workflow Filter */}
            <select
              aria-label="Filter by clinical workflow"
              className="form-select form-select-sm shadow-none fg-filter-select"
              value={workflowFilter}
              onChange={(e) => {
                setWorkflowFilter(e.target.value);
                navigateWithParams({ surgery_type: e.target.value, page: 1 });
              }}
              style={{ width: '135px', borderRadius: '8px', fontSize: '12.5px' }}
            >
              <option value="all">All Workflows</option>
              {workflowOptions.map((opt) => (
                <option key={opt.value} value={opt.value}>
                  {opt.shortLabel}
                </option>
              ))}
            </select>

            {/* Format Filter */}
            <select
              aria-label="Filter by discharge summary format"
              className="form-select form-select-sm shadow-none fg-filter-select"
              value={formatFilter}
              onChange={(e) => {
                setFormatFilter(e.target.value);
                navigateWithParams({ format: e.target.value, page: 1 });
              }}
              style={{ width: '130px', borderRadius: '8px', fontSize: '12.5px' }}
            >
              <option value="all">All Formats</option>
              {DISCHARGE_SUMMARY_FORMAT_OPTIONS.map((opt) => (
                <option key={opt.value} value={opt.value}>
                  {opt.shortLabel}
                </option>
              ))}
            </select>

            {/* Doctor / Consultant Filter */}
            {consultantOptions.length > 0 && (
              <select
                className="form-select form-select-sm shadow-none fg-filter-select"
                value={consultantFilter}
                onChange={(e) => {
                  setConsultantFilter(e.target.value);
                  navigateWithParams({ consultant: e.target.value, page: 1 });
                }}
                style={{ width: '155px', borderRadius: '8px', fontSize: '12.5px' }}
                aria-label="Filter by Consultant Doctor"
              >
                <option value="all">All Doctors</option>
                {consultantOptions.map((doc) => (
                  <option key={doc} value={doc}>
                    {doc}
                  </option>
                ))}
              </select>
            )}

            {/* Toggle Date Range Filter */}
            <button
              type="button"
              onClick={() => setShowDateFilters((prev) => !prev)}
              className={`btn btn-sm d-inline-flex align-items-center gap-1 shadow-none ${
                showDateFilters || dateFrom || dateTo
                  ? 'btn-outline-primary'
                  : 'btn-outline-secondary'
              }`}
              style={{ borderRadius: '8px', fontSize: '12.5px', padding: '5px 11px' }}
              title="Toggle Admission Date Range Filter"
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

          {/* Dynamic Live Search Input */}
          <div className="col-12 col-xl-4">
            <div className="fg-search-input-wrap">
              {isTableLoading ? (
                <span
                  className="fg-search-icon d-inline-flex align-items-center justify-content-center"
                  role="status"
                  aria-label="Searching"
                >
                  <span
                    className="spinner-border spinner-border-sm text-primary"
                    style={{ width: '13px', height: '13px', borderWidth: '2px' }}
                  ></span>
                </span>
              ) : (
                <i className="bi bi-search fg-search-icon"></i>
              )}
              <input
                type="text"
                aria-label="Search patients"
                className="form-control form-control-sm shadow-none"
                placeholder="Search patient, UHID, IP, doctor, diagnosis..."
                value={searchQuery}
                onChange={(e) => handleSearchChange(e.target.value)}
                onKeyDown={(e) => {
                  if (e.key === 'Enter') {
                    e.preventDefault();
                    handleSearchSubmitNow();
                  }
                }}
                style={{ borderRadius: '8px', fontSize: '12.5px' }}
              />
              {searchQuery && (
                <button
                  type="button"
                  onClick={() => {
                    clearPendingSearchTimer();
                    pendingSearchRef.current = null;
                    setSearchQuery('');
                    navigateWithParams({ search: '', page: 1 });
                  }}
                  className="btn btn-sm btn-link position-absolute top-50 end-0 translate-middle-y me-1 p-0 text-muted"
                  style={{ textDecoration: 'none', lineHeight: 1 }}
                  title="Clear search"
                  aria-label="Clear search"
                >
                  <i className="bi bi-x-circle-fill"></i>
                </button>
              )}
            </div>
          </div>
        </div>

        {/* Collapsible Admission Date Range Bar */}
        {showDateFilters && (
          <div className="row g-2 align-items-end pt-2 mt-2 border-top border-light-subtle">
            <div className="col-6 col-md-3">
              <label className="form-label mb-1 small text-muted" style={{ fontSize: '11px' }}>
                Admission From
              </label>
              <input
                type="date"
                className="form-control form-control-sm shadow-none"
                value={dateFrom}
                onChange={(e) => {
                  setDateFrom(e.target.value);
                  if (isArchive) {
                    navigateWithParams({ date_from: e.target.value, page: 1 });
                  }
                }}
                style={{ borderRadius: '8px' }}
              />
            </div>
            <div className="col-6 col-md-3">
              <label className="form-label mb-1 small text-muted" style={{ fontSize: '11px' }}>
                Admission To
              </label>
              <input
                type="date"
                className="form-control form-control-sm shadow-none"
                value={dateTo}
                onChange={(e) => {
                  setDateTo(e.target.value);
                  if (isArchive) {
                    navigateWithParams({ date_to: e.target.value, page: 1 });
                  }
                }}
                style={{ borderRadius: '8px' }}
              />
            </div>
            <div className="col-12 col-md-6 d-flex flex-wrap gap-2">
              <button
                type="button"
                className="btn btn-sm btn-outline-secondary"
                style={{ borderRadius: '8px', fontSize: '12px' }}
                onClick={() => {
                  const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date());
                  setDateFrom(today);
                  setDateTo(today);
                  navigateWithParams({ date_from: today, date_to: today, all_dates: false, page: 1 });
                }}
              >
                Today
              </button>
              <button
                type="button"
                className="btn btn-sm btn-outline-secondary"
                style={{ borderRadius: '8px', fontSize: '12px' }}
                onClick={() => {
                  const fmtIst = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' });
                  const end = new Date();
                  const start = new Date(end.getTime() - 6 * 24 * 60 * 60 * 1000);
                  const fromStr = fmtIst.format(start);
                  const toStr = fmtIst.format(end);
                  setDateFrom(fromStr);
                  setDateTo(toStr);
                  navigateWithParams({ date_from: fromStr, date_to: toStr, all_dates: false, page: 1 });
                }}
              >
                Last 7 Days
              </button>
              {(dateFrom || dateTo) && (
                <button
                  type="button"
                  className="btn btn-sm btn-outline-danger"
                  style={{ borderRadius: '8px', fontSize: '12px' }}
                  onClick={() => {
                    if (!isArchive) {
                      navigateWithParams({ all_dates: true, date_from: '', date_to: '', page: 1 });
                      return;
                    }
                    setDateFrom('');
                    setDateTo('');
                    navigateWithParams({ date_from: '', date_to: '', page: 1 });
                  }}
                >
                  {isArchive ? 'Clear Dates' : 'All Dates'}
                </button>
              )}
              {!isArchive && (
                <>
                  <button
                    type="button"
                    className="btn btn-sm btn-outline-primary"
                    style={{ borderRadius: '8px', fontSize: '12px' }}
                    onClick={() => {
                      clearPendingSearchTimer();
                      pendingSearchRef.current = null;
                      navigateWithParams(
                        dateFrom || dateTo
                          ? { all_dates: false, date_from: dateFrom, date_to: dateTo, month: '', page: 1 }
                          : { all_dates: true, date_from: '', date_to: '', month: '', page: 1 }
                      );
                    }}
                    title="Fetch selected Admission Date range from database"
                  >
                    <i className="bi bi-cloud-arrow-down me-1"></i> Query Range
                  </button>
                  <button
                    type="button"
                    className="btn btn-sm btn-light border text-secondary"
                    style={{ borderRadius: '8px', fontSize: '12px' }}
                    onClick={() => {
                      clearPendingSearchTimer();
                      pendingSearchRef.current = null;
                      navigateWithParams({ all_dates: false, date_from: '', date_to: '', month: '', page: 1 });
                    }}
                  >
                    This Month
                  </button>
                </>
              )}
            </div>
          </div>
        )}
      </div>

      {searchError && (
        <div className="alert alert-warning rounded-0 mb-0 py-2 px-3 small d-flex align-items-center justify-content-between" role="alert">
          <span>{searchError}</span>
          <button
            type="button"
            className="btn-close btn-sm"
            aria-label="Close"
            onClick={() => setSearchError(null)}
          ></button>
        </div>
      )}

      {/* 3A. Mobile & Tablet Card View (< 1200px) */}
      <div
        className="d-xl-none p-2 p-md-3 bg-light-subtle"
        style={{ opacity: isTableLoading ? 0.65 : 1, transition: 'opacity 0.15s ease' }}
      >
        {paginatedItems.length === 0 ? (
          <div className="text-center py-4 text-muted">
            <i className="bi bi-search-heart text-secondary fs-1 d-block mb-2 opacity-50"></i>
            <h6 className="fw-semibold text-dark mb-1">No matching patient records found</h6>
            <p className="text-muted small mb-3">
              {isFiltered
                ? 'Try adjusting or resetting your filter criteria or search terms.'
                : 'No inpatient admissions have been recorded yet.'}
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
          </div>
        ) : (
          <div className="row row-cols-1 row-cols-md-2 g-2">
            {paginatedItems.map((item) => {
              const isFemale = item.sex?.toLowerCase() === 'female';
              const avatarBg = isFemale ? '#fce7f3' : '#e0f2fe';
              const avatarColor = isFemale ? '#db2777' : '#0284c7';
              const initial = getPatientNameInitial(item.patient_name);
              const stayDuration = getStayDuration(item.admission_at, item.discharge_at);

              return (
                <div key={`mob-${item.id}`} className="col">
                  <div className="card border shadow-none h-100" style={{ borderRadius: '14px' }}>
                    <div className="card-body p-3 d-flex flex-column justify-content-between">
                      <div>
                        <div className="d-flex align-items-start justify-content-between gap-2 mb-2">
                          <div className="d-flex align-items-center gap-2 min-w-0">
                            <div
                              className="rounded-circle d-flex align-items-center justify-content-center fw-bold flex-shrink-0"
                              style={{
                                width: '36px',
                                height: '36px',
                                backgroundColor: avatarBg,
                                color: avatarColor,
                                fontSize: '13.5px',
                              }}
                            >
                              {initial}
                            </div>
                            <div className="min-w-0">
                              <div className="fw-bold text-dark text-truncate" style={{ fontSize: '13.5px' }}>
                                {item.patient_name}
                              </div>
                              <div className="text-muted" style={{ fontSize: '11px' }}>
                                {item.age ? `${item.age} Yrs • ` : ''}{item.sex || 'Patient'}
                              </div>
                            </div>
                          </div>
                          <span className={`badge ${getStatusBadge(item.status)} text-uppercase flex-shrink-0`} style={{ fontSize: '9.5px' }}>
                            {item.status.replace(/_/g, ' ')}
                          </span>
                        </div>

                        <div className="d-flex flex-wrap gap-1 mb-2">
                          <span className="badge bg-light text-dark border font-monospace" style={{ fontSize: '10px' }}>
                            UHID: {item.uhid}
                          </span>
                          <span className="badge bg-light text-primary border font-monospace" style={{ fontSize: '10px' }}>
                            IP: {item.ip_no}
                          </span>
                          <span className="badge bg-light text-dark border text-uppercase" style={{ fontSize: '10px' }}>
                            {formatSummaryFormatShortLabel(item.format)}
                          </span>
                          <span
                            className={`badge ${
                              getClinicalWorkflowOption(item.surgery_type)?.badgeClass ??
                              'bg-primary-subtle text-primary border border-primary-subtle'
                            }`}
                            style={{ fontSize: '10px' }}
                          >
                            {item.surgery_type === 'delivery'
                              ? `Delivery (${item.newborns?.length || 0})`
                              : getClinicalWorkflowOption(item.surgery_type)?.caseTypeLabel ?? 'Surgical'}
                          </span>
                        </div>

                        <div className="small text-muted mb-2" style={{ fontSize: '12px', lineHeight: 1.45 }}>
                          <div className="text-truncate text-dark">
                            <i className="bi bi-person-badge text-primary me-1"></i>
                            {item.consultant || '—'}
                            {item.department ? ` • ${item.department}` : ''}
                          </div>
                          <div className="d-flex flex-wrap align-items-center gap-1 mt-1">
                            <span>DOA: {item.admission_at ? formatDate(item.admission_at) : '—'}</span>
                            <span>→</span>
                            <span>DOD: {item.discharge_at ? formatDate(item.discharge_at) : '—'}</span>
                            {stayDuration && (
                              <span className="badge bg-light text-secondary border ms-1" style={{ fontSize: '9.5px' }}>
                                {stayDuration}
                              </span>
                            )}
                          </div>
                        </div>
                      </div>

                      <div className="d-flex flex-wrap align-items-center gap-2 pt-2 border-top border-light-subtle">
                        <button
                          type="button"
                          onClick={() => openDocumentPreview(item.id)}
                          className="btn btn-sm btn-outline-secondary flex-grow-1 fw-semibold"
                        >
                          <i className="bi bi-eye me-1"></i> {isArchive ? 'Preview' : 'Review'}
                        </button>
                        {renderRowActionDropdowns(item)}
                      </div>
                    </div>
                  </div>
                </div>
              );
            })}
          </div>
        )}
      </div>

      {/* 3B. The Dynamic Interactive DataTable (>= 1200px) */}
      <div
        className="table-responsive d-none d-xl-block"
        style={{ opacity: isTableLoading ? 0.65 : 1, transition: 'opacity 0.15s ease' }}
      >
        <table className="table table-hover align-middle mb-0 fg-fit-table" style={{ fontSize: '13px' }}>
          <thead className="table-light text-muted small text-uppercase" style={{ letterSpacing: '0.04em', fontSize: '11px' }}>
            <tr>
              <th
                style={{ width: '23%' }}
                aria-sort={sortField === 'patient_name' ? (sortDirection === 'asc' ? 'ascending' : 'descending') : 'none'}
                className={sortField === 'patient_name' ? 'bg-primary-subtle text-primary' : ''}
              >
                <button
                  type="button"
                  onClick={() => handleSort('patient_name')}
                  className="btn btn-link p-0 border-0 text-decoration-none text-reset text-uppercase fw-semibold d-flex align-items-center justify-content-between gap-1 w-100"
                  style={{ fontSize: 'inherit', letterSpacing: 'inherit' }}
                >
                  <span className="min-w-0">Patient Details</span>
                  {renderSortIcon('patient_name')}
                </button>
              </th>

              <th
                style={{ width: '17%' }}
                aria-sort={sortField === 'admission_at' ? (sortDirection === 'asc' ? 'ascending' : 'descending') : 'none'}
                className={sortField === 'admission_at' ? 'bg-primary-subtle text-primary' : ''}
              >
                <button
                  type="button"
                  onClick={() => handleSort('admission_at')}
                  className="btn btn-link p-0 border-0 text-decoration-none text-reset text-uppercase fw-semibold d-flex align-items-center justify-content-between gap-1 w-100"
                  style={{ fontSize: 'inherit', letterSpacing: 'inherit' }}
                >
                  <span className="min-w-0">Admission / Stay</span>
                  {renderSortIcon('admission_at')}
                </button>
              </th>

              <th
                style={{ width: '19%' }}
                aria-sort={sortField === 'consultant' ? (sortDirection === 'asc' ? 'ascending' : 'descending') : 'none'}
                className={sortField === 'consultant' ? 'bg-primary-subtle text-primary' : ''}
              >
                <button
                  type="button"
                  onClick={() => handleSort('consultant')}
                  className="btn btn-link p-0 border-0 text-decoration-none text-reset text-uppercase fw-semibold d-flex align-items-center justify-content-between gap-1 w-100"
                  style={{ fontSize: 'inherit', letterSpacing: 'inherit' }}
                >
                  <span className="min-w-0">Doctor &amp; Department</span>
                  {renderSortIcon('consultant')}
                </button>
              </th>

              <th
                style={{ width: '15%' }}
                aria-sort={sortField === 'format' ? (sortDirection === 'asc' ? 'ascending' : 'descending') : 'none'}
                className={sortField === 'format' ? 'bg-primary-subtle text-primary' : ''}
              >
                <button
                  type="button"
                  onClick={() => handleSort('format')}
                  className="btn btn-link p-0 border-0 text-decoration-none text-reset text-uppercase fw-semibold d-flex align-items-center justify-content-between gap-1 w-100"
                  style={{ fontSize: 'inherit', letterSpacing: 'inherit' }}
                >
                  <span className="min-w-0">Format &amp; Workflow</span>
                  {renderSortIcon('format')}
                </button>
              </th>

              <th
                style={{ width: '10%' }}
                aria-sort={sortField === 'status' ? (sortDirection === 'asc' ? 'ascending' : 'descending') : 'none'}
                className={sortField === 'status' ? 'bg-primary-subtle text-primary' : ''}
              >
                <button
                  type="button"
                  onClick={() => handleSort('status')}
                  className="btn btn-link p-0 border-0 text-decoration-none text-reset text-uppercase fw-semibold d-flex align-items-center justify-content-between gap-1 w-100"
                  style={{ fontSize: 'inherit', letterSpacing: 'inherit' }}
                >
                  <span className="min-w-0">Status</span>
                  {renderSortIcon('status')}
                </button>
              </th>

              <th className="text-end pe-3" style={{ width: '16%', userSelect: 'none', whiteSpace: 'nowrap' }}>
                Actions
              </th>
            </tr>
          </thead>

          <tbody>
            {paginatedItems.length === 0 ? (
              <tr>
                <td colSpan={6} className="text-center py-5 text-muted">
                  <div className="py-4">
                    <i className="bi bi-search-heart text-secondary fs-1 d-block mb-3 opacity-50"></i>
                    <h6 className="fw-semibold text-dark mb-1">No matching patient records found</h6>
                    <p className="text-muted small mb-3">
                      {isFiltered
                        ? 'Try adjusting or resetting your filter criteria or search terms.'
                        : 'No inpatient admissions have been recorded yet.'}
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
                  </div>
                </td>
              </tr>
            ) : (
              paginatedItems.map((item) => {
                const isFemale = item.sex?.toLowerCase() === 'female';
                const avatarBg = isFemale ? '#fce7f3' : '#e0f2fe';
                const avatarColor = isFemale ? '#db2777' : '#0284c7';
                const initial = getPatientNameInitial(item.patient_name);
                const stayDuration = getStayDuration(item.admission_at, item.discharge_at);

                return (
                  <tr key={item.id} className="transition-all">
                    {/* Patient Details */}
                    <td>
                      <div className="d-flex align-items-center gap-2">
                        <div
                          className="rounded-circle d-flex align-items-center justify-content-center fw-bold flex-shrink-0"
                          style={{
                            width: '38px',
                            height: '38px',
                            backgroundColor: avatarBg,
                            color: avatarColor,
                            fontSize: '14px',
                          }}
                        >
                          {initial}
                        </div>
                        <div className="min-w-0 flex-grow-1">
                          <div className="fw-bold text-dark">
                            {item.patient_name}
                          </div>
                          <div className="d-flex flex-wrap align-items-center gap-1 mt-1">
                            {item.age && (
                              <span className="text-muted small" style={{ fontSize: '11px' }}>
                                {item.age} Yrs &bull; {item.sex || 'Patient'}
                              </span>
                            )}
                            <span className="badge bg-light text-dark border font-monospace" style={{ fontSize: '9.5px', padding: '2px 4px' }}>
                              UHID: {item.uhid}
                            </span>
                            <span className="badge bg-light text-primary border font-monospace" style={{ fontSize: '9.5px', padding: '2px 4px' }}>
                              IP: {item.ip_no}
                            </span>
                          </div>
                          {isArchive && item.diagnosis && (
                            <div className="text-muted mt-1" style={{ fontSize: '11px', lineHeight: 1.3 }} title={item.diagnosis}>
                              {item.diagnosis}
                            </div>
                          )}
                        </div>
                      </div>
                    </td>

                    {/* Admission / Stay */}
                    <td>
                      <div className="d-flex align-items-center gap-1 text-dark fw-medium" style={{ fontSize: '12.5px' }}>
                        <i className="bi bi-box-arrow-in-right text-success" style={{ fontSize: '12px' }}></i>
                        <span>{item.admission_at ? formatDate(item.admission_at) : '—'}</span>
                      </div>
                      <div className="d-flex align-items-center gap-1 text-muted small mt-1 flex-wrap" style={{ fontSize: '11.5px' }}>
                        {isCancelledFormat(item.format) && !item.discharge_at ? (
                          <span className="text-danger fw-medium">Cancelled</span>
                        ) : (
                          <>
                            <i className="bi bi-box-arrow-right text-muted" style={{ fontSize: '12px' }}></i>
                            <span>to {item.discharge_at ? formatDate(item.discharge_at) : '—'}</span>
                            {stayDuration && (
                              <span className="badge bg-light text-secondary border ms-1" style={{ fontSize: '9.5px' }}>
                                {stayDuration}
                              </span>
                            )}
                          </>
                        )}
                      </div>
                    </td>

                    {/* Consultant & Dept */}
                    <td>
                      <div className="text-dark fw-medium" style={{ fontSize: '12.5px' }}>
                        <i className="bi bi-person-badge text-primary me-1" style={{ fontSize: '12px' }}></i>
                        {item.consultant || '—'}
                      </div>
                      <div className="text-muted small mt-1" style={{ fontSize: '11.5px' }}>
                        {item.department ? `${item.department}` : ''}
                        {item.ward_room_no && (
                          <> &bull; {item.ward_room_no}</>
                        )}
                      </div>
                    </td>

                    {/* Format & Workflow */}
                    <td>
                      <div className="d-flex flex-wrap align-items-center gap-1">
                        <span
                          className={`badge border text-uppercase ${
                            isCancelledFormat(item.format)
                              ? 'bg-danger-subtle text-danger border-danger-subtle'
                              : 'bg-light text-dark'
                          }`}
                          style={{ fontSize: '9.5px' }}
                        >
                          {formatSummaryFormatShortLabel(item.format)}
                        </span>
                        <span
                          className={`badge ${
                            getClinicalWorkflowOption(item.surgery_type)?.badgeClass ??
                            'bg-primary-subtle text-primary border border-primary-subtle'
                          }`}
                          style={{ fontSize: '9.5px' }}
                        >
                          {item.surgery_type === 'delivery' ? (
                            <>
                              <i className="bi bi-heart-pulse-fill me-1"></i>
                              Delivery ({item.newborns?.length || 0})
                            </>
                          ) : (
                            <>
                              <i
                                className={`bi ${
                                  getClinicalWorkflowOption(item.surgery_type)?.iconClass ?? 'bi-scissors'
                                } me-1`}
                              ></i>
                              {getClinicalWorkflowOption(item.surgery_type)?.caseTypeLabel ?? 'Surgical'}
                            </>
                          )}
                        </span>
                      </div>
                    </td>

                    {/* Status */}
                    <td>
                      <span className={`badge ${getStatusBadge(item.status)} text-uppercase`} style={{ fontSize: '10px' }}>
                        {item.status.replace(/_/g, ' ')}
                      </span>
                    </td>

                    {/* Actions */}
                    <td className="text-end pe-3" data-label="Actions" style={{ whiteSpace: 'nowrap' }}>
                      {renderRowActionDropdowns(item)}
                    </td>
                  </tr>
                );
              })
            )}
          </tbody>
        </table>
      </div>

      {/* Unified Single Pagination Footer (Server-Side) */}
      <div className="card-footer bg-white p-3 border-top border-light-subtle d-flex flex-wrap align-items-center justify-content-center justify-content-md-between gap-3">
        <div className="text-muted small" style={{ fontSize: '12.5px' }}>
          {totalEntries === 0 ? (
            'Showing 0 entries'
          ) : (
            <>
              Showing <span className="fw-semibold text-dark">{showingFrom}</span> to{' '}
              <span className="fw-semibold text-dark">{showingTo}</span> of{' '}
              <span className="fw-semibold text-dark">{totalEntries}</span> entries
            </>
          )}
        </div>

        {totalPages > 1 && (
          <nav aria-label="Admissions directory pagination">
            <ul className="pagination pagination-sm mb-0 gap-1">
              <li className={`page-item ${currentPage === 1 ? 'disabled' : ''}`}>
                <button
                  type="button"
                  className="page-link shadow-none border-0"
                  onClick={() => navigateWithParams({ page: 1 }, false)}
                  disabled={currentPage === 1}
                  style={{ borderRadius: '6px' }}
                  title="First Page"
                >
                  <i className="bi bi-chevron-double-left"></i>
                </button>
              </li>

              <li className={`page-item ${currentPage === 1 ? 'disabled' : ''}`}>
                <button
                  type="button"
                  className="page-link shadow-none border-0"
                  onClick={() => navigateWithParams({ page: Math.max(1, currentPage - 1) }, false)}
                  disabled={currentPage === 1}
                  style={{ borderRadius: '6px' }}
                  title="Previous Page"
                >
                  <i className="bi bi-chevron-left"></i>
                </button>
              </li>

              {pageNumbers.map((page, idx) => {
                if (page === '...') {
                  return (
                    <li key={`ellipsis-${idx}`} className="page-item disabled">
                      <span className="page-link border-0 text-muted">...</span>
                    </li>
                  );
                }
                const isCurrent = currentPage === page;
                return (
                  <li key={`page-${page}`} className={`page-item ${isCurrent ? 'active' : ''}`}>
                    <button
                      type="button"
                      className={`page-link shadow-none border-0 ${
                        isCurrent ? 'bg-primary text-white fw-bold' : 'text-dark'
                      }`}
                      onClick={() => navigateWithParams({ page: Number(page) }, false)}
                      style={{ borderRadius: '6px', minWidth: '30px', textAlign: 'center' }}
                    >
                      {page}
                    </button>
                  </li>
                );
              })}

              <li className={`page-item ${currentPage === totalPages ? 'disabled' : ''}`}>
                <button
                  type="button"
                  className="page-link shadow-none border-0"
                  onClick={() => navigateWithParams({ page: Math.min(totalPages, currentPage + 1) }, false)}
                  disabled={currentPage === totalPages}
                  style={{ borderRadius: '6px' }}
                  title="Next Page"
                >
                  <i className="bi bi-chevron-right"></i>
                </button>
              </li>

              <li className={`page-item ${currentPage === totalPages ? 'disabled' : ''}`}>
                <button
                  type="button"
                  className="page-link shadow-none border-0"
                  onClick={() => navigateWithParams({ page: totalPages }, false)}
                  disabled={currentPage === totalPages}
                  style={{ borderRadius: '6px' }}
                  title="Last Page"
                >
                  <i className="bi bi-chevron-double-right"></i>
                </button>
              </li>
            </ul>
          </nav>
        )}
      </div>

      {/* Discharge Intimation WhatsApp Copy Modal */}
      {intimationAdmission && (
        <DischargeIntimationModal
          show={true}
          onClose={() => setIntimationAdmission(null)}
          admission={intimationAdmission}
        />
      )}
    </div>
  );
}
