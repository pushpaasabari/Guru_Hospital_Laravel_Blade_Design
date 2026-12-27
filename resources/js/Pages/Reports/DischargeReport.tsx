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
} from '../../utils/dischargeFormatter';
import { useClinicalWorkflowOptions } from '../../hooks/useClinicalWorkflowOptions';

interface DischargeRecord {
  id: number;
  uhid: string;
  ip_no: string;
  resolved_mrd_no?: string;
  patient_name: string;
  age?: string;
  sex?: string;
  department?: string;
  consultant?: string;
  surgeon?: string;
  diagnosis?: string;
  procedure_done?: string;
  procedure_name?: string;
  surgery_type: string;
  format: string;
  payment_summary?: string;
  admission_at?: string;
  discharge_at?: string;
  stay_days?: number | null;
  discharge_condition?: string;
  discharge_bp?: string;
  discharge_pulse?: string;
  discharge_spo2?: string;
  follow_up?: string;
  resolved_review_date?: string | null;
  mrd_incharge_name?: string;
  status: string;
}

interface Props {
  records: {
    data: DischargeRecord[];
    links: Array<{ url: string | null; label: string; active: boolean }>;
    total: number;
    current_page: number;
    last_page: number;
  };
  metrics: {
    total_discharges: number;
    avg_stay_days: number;
    approved_generated_count: number;
    at_request_count: number;
    insurance_count: number;
    cash_count: number;
    delivery_count: number;
    surgical_count: number;
    medical_count: number;
    observation_count: number;
  };
  filters: {
    date_from?: string;
    date_to?: string;
    all_dates?: boolean;
    search?: string;
    surgery_type?: string;
    format?: string;
    consultant?: string;
    payment_mode?: string;
    status?: string;
    per_page?: number;
  };
  clinicalStaff: Array<{ id: number; name: string; category?: string }>;
}

export default function DischargeReport({ records, metrics, filters, clinicalStaff }: Props) {
  const workflowOptions = useClinicalWorkflowOptions();
  const [search, setSearch] = useState(filters.search || '');
  const [dateFrom, setDateFrom] = useState(filters.date_from || '');
  const [dateTo, setDateTo] = useState(filters.date_to || '');
  const [allDates, setAllDates] = useState(Boolean(filters.all_dates));
  const [surgeryType, setSurgeryType] = useState(filters.surgery_type || '');
  const [format, setFormat] = useState(filters.format || '');
  const [consultant, setConsultant] = useState(filters.consultant || '');
  const [paymentMode, setPaymentMode] = useState(filters.payment_mode || '');
  const [status, setStatus] = useState(filters.status || '');
  const [downloading, setDownloading] = useState<'pdf' | 'image' | null>(null);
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
    setStatus(filters.status || '');
  }, [filters]);

  const buildFilterQuery = (overrides: Record<string, string> = {}) => ({
    search,
    date_from: dateFrom,
    date_to: dateTo,
    all_dates: allDates ? '1' : '',
    surgery_type: surgeryType,
    format,
    consultant,
    payment_mode: paymentMode,
    status,
    ...overrides,
  });

  const handleFilter = (e: React.FormEvent) => {
    e.preventDefault();
    router.get('/reports/discharge', buildFilterQuery(), { preserveState: true });
  };

  const handleShowAllDates = () => {
    setAllDates(true);
    setDateFrom('');
    setDateTo('');
    router.get(
      '/reports/discharge',
      buildFilterQuery({ date_from: '', date_to: '', all_dates: '1' }),
      { preserveState: true }
    );
  };

  const handleReset = () => {
    setSearch('');
    setAllDates(false);
    setSurgeryType('');
    setFormat('');
    setConsultant('');
    setPaymentMode('');
    setStatus('');
    router.get('/reports/discharge');
  };

  const buildExportUrl = (exportType: 'pdf' | 'image' | 'csv') => {
    const params = new URLSearchParams(buildFilterQuery({ export: exportType }));
    return `/reports/discharge?${params.toString()}`;
  };

  const handleDownloadBinary = async (type: 'pdf' | 'image') => {
    setDownloading(type);
    setDownloadError(null);
    const ext = type === 'pdf' ? 'pdf' : 'png';
    try {
      await downloadReportFile(buildExportUrl(type), `discharge_report.${ext}`);
    } catch {
      setDownloadError(`Unable to generate Discharge Report ${type.toUpperCase()}. Please try again.`);
    } finally {
      setDownloading(null);
    }
  };

  return (
    <AppLayout>
      <Head title="Discharge Report — Guru Hospital" />

      {/* Header */}
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
        <div>
          <div className="d-flex align-items-center gap-2 mb-1">
            <span className="p-2 rounded-circle" style={{ background: '#ecfdf5', color: '#047857' }}>
              <i className="bi bi-file-earmark-check fs-5"></i>
            </span>
            <h1 className="h3 fw-bold mb-0 text-dark" style={{ letterSpacing: '-0.02em' }}>
              Discharge Report
            </h1>
          </div>
          <p className="text-muted mb-0" style={{ fontSize: '13.5px' }}>
            Completed discharges register, length of stay, discharge condition &amp; follow-up advice
          </p>
        </div>

        <div className="d-flex flex-wrap align-items-center gap-2">
          <button
            type="button"
            onClick={() => handleDownloadBinary('pdf')}
            disabled={downloading !== null}
            className="btn btn-sm btn-danger d-flex align-items-center gap-1 shadow-sm"
            style={{ borderRadius: '9px', fontSize: '12.5px' }}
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
            className="btn btn-sm btn-primary d-flex align-items-center gap-1 shadow-sm"
            style={{ borderRadius: '9px', fontSize: '12.5px' }}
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
            onClick={() => {
              window.location.href = buildExportUrl('csv');
            }}
            className="btn btn-sm btn-outline-secondary d-flex align-items-center gap-1 shadow-sm"
            style={{ borderRadius: '9px', fontSize: '12.5px' }}
          >
            <i className="bi bi-download"></i> Export CSV
          </button>
          <button
            type="button"
            onClick={() => window.print()}
            className="btn btn-sm btn-light border d-flex align-items-center gap-1 shadow-sm"
            style={{ borderRadius: '9px', fontSize: '12.5px' }}
          >
            <i className="bi bi-printer"></i> Print
          </button>
        </div>
      </div>

      {downloadError && (
        <div className="alert alert-warning alert-dismissible d-flex justify-content-between align-items-center shadow-sm no-print mb-4">
          <span>
            <i className="bi bi-exclamation-triangle-fill me-2"></i>
            {downloadError}
          </span>
          <button type="button" className="btn-close" onClick={() => setDownloadError(null)} aria-label="Close" />
        </div>
      )}

      {/* 5 Metric Cards */}
      <div className="row g-3 mb-4">
        <div className="col-6 col-md-4 col-xl">
          <div className="card h-100 border-0 shadow-sm p-3" style={{ borderRadius: '16px' }}>
            <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
              Total Discharges
            </div>
            <div className="h3 fw-bold text-success mt-2 mb-0">{metrics.total_discharges}</div>
            <div className="text-muted small mt-1" style={{ fontSize: '11.5px' }}>
              {metrics.delivery_count} Del &bull; {metrics.surgical_count} Surg &bull; {metrics.medical_count} Med
            </div>
          </div>
        </div>

        <div className="col-6 col-md-4 col-xl">
          <div className="card h-100 border-0 shadow-sm p-3" style={{ borderRadius: '16px' }}>
            <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
              Avg. Length of Stay
            </div>
            <div className="h3 fw-bold text-dark mt-2 mb-0">
              {metrics.avg_stay_days > 0 ? `${metrics.avg_stay_days} d` : '—'}
            </div>
            <div className="text-muted small mt-1" style={{ fontSize: '11.5px' }}>
              Mean admission to discharge
            </div>
          </div>
        </div>

        <div className="col-6 col-md-4 col-xl">
          <div className="card h-100 border-0 shadow-sm p-3" style={{ borderRadius: '16px' }}>
            <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
              Approved / Ready PDFs
            </div>
            <div className="h3 fw-bold text-primary mt-2 mb-0">{metrics.approved_generated_count}</div>
            <div className="text-muted small mt-1" style={{ fontSize: '11.5px' }}>
              Signed or generated summaries
            </div>
          </div>
        </div>

        <div className="col-6 col-md-6 col-xl">
          <div className="card h-100 border-0 shadow-sm p-3" style={{ borderRadius: '16px' }}>
            <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
              At Request Cases
            </div>
            <div className="h3 fw-bold text-warning-emphasis mt-2 mb-0">{metrics.at_request_count}</div>
            <div className="text-muted small mt-1" style={{ fontSize: '11.5px' }}>
              Patient-requested discharges
            </div>
          </div>
        </div>

        <div className="col-12 col-md-6 col-xl">
          <div className="card h-100 border-0 shadow-sm p-3" style={{ borderRadius: '16px' }}>
            <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
              Billing Mix
            </div>
            <div className="d-flex align-items-baseline gap-2 mt-2 mb-0">
              <span className="fw-bold text-primary" style={{ fontSize: '1.25rem' }}>
                {metrics.insurance_count} <span className="small text-muted" style={{ fontSize: '12px' }}>Ins</span>
              </span>
              <span className="text-muted">/</span>
              <span className="fw-bold text-dark" style={{ fontSize: '1.25rem' }}>
                {metrics.cash_count} <span className="small text-muted" style={{ fontSize: '12px' }}>Cash</span>
              </span>
            </div>
            <div className="text-muted small mt-1" style={{ fontSize: '11.5px' }}>
              Insurance vs Cash discharges
            </div>
          </div>
        </div>
      </div>

      {/* Filter Bar */}
      <div className="card border-0 shadow-sm mb-4 no-print" style={{ borderRadius: '16px' }}>
        <div className="card-body p-3">
          <form onSubmit={handleFilter} className="row g-2 align-items-end">
            <div className="col-12 col-sm-6 col-md-4 col-xl-3">
              <label className="form-label small text-muted mb-1">Search Patient / UHID / IP / Diagnosis</label>
              <input
                type="text"
                className="form-control form-control-sm"
                placeholder="Name, UHID, IP, MRD..."
                value={search}
                onChange={(e) => setSearch(e.target.value)}
              />
            </div>

            <div className="col-6 col-sm-3 col-md-4 col-xl-2">
              <label className="form-label small text-muted mb-1">Discharged From</label>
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

            <div className="col-6 col-sm-3 col-md-4 col-xl-2">
              <label className="form-label small text-muted mb-1">Discharged To</label>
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

            <div className="col-6 col-sm-4 col-md-3 col-xl-2">
              <label className="form-label small text-muted mb-1">Approval Status</label>
              <select
                className="form-select form-select-sm"
                value={status}
                onChange={(e) => setStatus(e.target.value)}
              >
                <option value="">All Statuses</option>
                <option value="approved">Approved</option>
                <option value="generated">Generated</option>
                <option value="pending_review">Pending Review</option>
                <option value="draft">Draft</option>
                <option value="returned">Returned</option>
              </select>
            </div>

            <div className="col-6 col-sm-4 col-md-3 col-xl-3">
              <label className="form-label small text-muted mb-1">Consultant / Surgeon</label>
              <select
                className="form-select form-select-sm"
                value={consultant}
                onChange={(e) => setConsultant(e.target.value)}
              >
                <option value="">All Doctors</option>
                {clinicalStaff.map((doc) => (
                  <option key={doc.id} value={doc.name}>
                    {doc.name}
                  </option>
                ))}
              </select>
            </div>

            <div className="col-6 col-sm-4 col-md-3 col-xl-2">
              <label className="form-label small text-muted mb-1">Workflow</label>
              <select
                className="form-select form-select-sm"
                value={surgeryType}
                onChange={(e) => setSurgeryType(e.target.value)}
              >
                <option value="">All Workflows</option>
                {workflowOptions.map((wf) => (
                  <option key={wf.value} value={wf.value}>
                    {wf.label}
                  </option>
                ))}
              </select>
            </div>

            <div className="col-6 col-sm-4 col-md-3 col-xl-2">
              <label className="form-label small text-muted mb-1">Format</label>
              <select
                className="form-select form-select-sm"
                value={format}
                onChange={(e) => setFormat(e.target.value)}
              >
                <option value="">All Formats</option>
                {DISCHARGE_SUMMARY_FORMAT_OPTIONS.map((fmt) => (
                  <option key={fmt.value} value={fmt.value}>
                    {fmt.shortLabel}
                  </option>
                ))}
              </select>
            </div>

            <div className="col-12 col-sm-4 col-md-3 col-xl-2">
              <label className="form-label small text-muted mb-1">Payment Mode</label>
              <select
                className="form-select form-select-sm"
                value={paymentMode}
                onChange={(e) => setPaymentMode(e.target.value)}
              >
                <option value="">All Modes</option>
                <option value="insurance">Insurance / CMCHISTN</option>
                <option value="cash">Cash / Self</option>
              </select>
            </div>

            <div className="col-12 d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2 border-top border-light-subtle mt-2">
              <div className="small text-muted">
                <i className="bi bi-calendar3 me-1 text-success"></i>
                {allDates
                  ? 'Scope: All Historical Discharges'
                  : dateFrom || dateTo
                  ? `Range: ${dateFrom ? formatDate(dateFrom) : 'Start'} – ${dateTo ? formatDate(dateTo) : 'End'}`
                  : 'Scope: Current Month Discharges'}
              </div>
              <div className="d-flex flex-wrap gap-2">
                <button
                  type="button"
                  onClick={handleShowAllDates}
                  className={`btn btn-sm px-3 ${allDates ? 'btn-primary' : 'btn-outline-secondary'}`}
                  style={{ borderRadius: '8px' }}
                >
                  All Dates
                </button>
                <button type="submit" className="btn btn-sm btn-primary px-3" style={{ borderRadius: '8px' }}>
                  <i className="bi bi-funnel me-1"></i> Apply Filter
                </button>
                <button
                  type="button"
                  onClick={handleReset}
                  className="btn btn-sm btn-light border px-3"
                  style={{ borderRadius: '8px' }}
                >
                  Current Month / Reset
                </button>
              </div>
            </div>
          </form>
        </div>
      </div>

      {/* Discharge Table */}
      <div className="card border-0 shadow-sm" style={{ borderRadius: '18px' }}>
        <div className="card-header bg-white py-3 px-4 border-0 d-flex align-items-center justify-content-between">
          <div>
            <h5 className="card-title mb-0 fw-bold text-dark" style={{ fontSize: '15.5px' }}>
              Discharged Patients Clinical Register
            </h5>
            <div className="text-muted small" style={{ fontSize: '12px' }}>
              Showing {records.data.length} of {records.total} discharged record(s)
            </div>
          </div>
        </div>

        <div className="table-responsive">
          <table className="table table-hover align-middle mb-0 fg-fit-table fg-table-compact fg-mobile-stack-table" style={{ fontSize: '12.5px' }}>
            <thead className="table-light text-muted small text-uppercase" style={{ fontSize: '11px', letterSpacing: '0.04em' }}>
              <tr>
                <th className="ps-4" style={{ width: '21%' }}>Patient Details</th>
                <th style={{ width: '16%' }}>Stay Timeline (DOA &rarr; DOD)</th>
                <th style={{ width: '21%' }}>Diagnosis, Procedure &amp; Doctor</th>
                <th style={{ width: '20%' }}>Condition &amp; Follow-Up</th>
                <th style={{ width: '12%' }}>Status / Format</th>
                <th className="text-end pe-4 no-print" style={{ width: '11%', minWidth: '96px' }}>Actions</th>
              </tr>
            </thead>
            <tbody>
              {records.data.length === 0 ? (
                <tr className="fg-empty-row">
                  <td colSpan={6} className="text-center py-5 text-muted">
                    <i className="bi bi-file-earmark-check fs-2 d-block mb-2 text-muted opacity-50"></i>
                    No discharge records matched the selected filter criteria.
                  </td>
                </tr>
              ) : (
                records.data.map((item) => {
                  const wfOption = getClinicalWorkflowOption(item.surgery_type);
                  const dischVitals = [
                    item.discharge_bp ? `BP: ${item.discharge_bp}` : null,
                    item.discharge_pulse ? `PR: ${item.discharge_pulse}` : null,
                    item.discharge_spo2 ? `SpO2: ${item.discharge_spo2}` : null,
                  ].filter(Boolean);

                  return (
                    <tr key={item.id}>
                      <td className="ps-4" data-label="Patient Details">
                        <div className="fw-bold text-dark">{item.patient_name}</div>
                        <div className="text-muted small">
                          UHID: <span className="font-monospace text-dark">{item.uhid}</span> &bull; IP:{' '}
                          <span className="font-monospace text-dark">{item.ip_no}</span>
                        </div>
                        <div className="text-muted" style={{ fontSize: '11px' }}>
                          {item.resolved_mrd_no && <>MRD: <span className="font-monospace">{item.resolved_mrd_no}</span></>}
                          {(item.age || item.sex) && (
                            <> &bull; {[item.age ? `${item.age} Yrs` : null, item.sex].filter(Boolean).join(' / ')}</>
                          )}
                        </div>
                      </td>

                      <td data-label="Stay Timeline">
                        <div className="fw-medium text-success">
                          {item.discharge_at ? formatDateTime(item.discharge_at) : '—'}
                        </div>
                        <div className="text-muted small" style={{ fontSize: '11.5px' }}>
                          Admit: {item.admission_at ? formatDate(item.admission_at) : '—'}
                          {item.stay_days ? ` • ${item.stay_days} d` : ''}
                        </div>
                      </td>

                      <td data-label="Diagnosis, Procedure & Doctor">
                        <div className="text-dark fw-semibold">{item.diagnosis || '—'}</div>
                        {(item.procedure_done || item.procedure_name) && (
                          <div className="text-muted small" style={{ fontSize: '11.5px' }}>
                            {item.procedure_done || item.procedure_name}
                          </div>
                        )}
                        <div className="text-muted" style={{ fontSize: '11px' }}>
                          {item.consultant || item.surgeon || '—'}
                        </div>
                      </td>

                      <td data-label="Condition & Follow-Up">
                        <div className="text-dark small fw-medium">{item.discharge_condition || '—'}</div>
                        {dischVitals.length > 0 && (
                          <div className="text-muted" style={{ fontSize: '11px' }}>
                            {dischVitals.join(' | ')}
                          </div>
                        )}
                        {(item.follow_up || item.resolved_review_date) && (
                          <div className="text-primary small" style={{ fontSize: '11px' }}>
                            <i className="bi bi-calendar-event me-1"></i>
                            {item.resolved_review_date || item.follow_up}
                          </div>
                        )}
                      </td>

                      <td data-label="Status / Format">
                        <div className="d-flex flex-wrap gap-1 mb-1">
                          <span className={`badge ${wfOption?.badgeClass || 'bg-light text-dark border'}`} style={{ fontSize: '10px' }}>
                            {wfOption?.shortLabel || item.surgery_type}
                          </span>
                          <span className="badge bg-light text-dark border text-uppercase" style={{ fontSize: '10px' }}>
                            {formatSummaryFormatShortLabel(item.format)}
                          </span>
                        </div>
                        <span className="badge bg-light text-secondary border text-uppercase" style={{ fontSize: '10px' }}>
                          {item.status.replace(/_/g, ' ')}
                        </span>
                      </td>

                      <td className="text-end pe-4 no-print text-nowrap" data-label="Actions">
                        <button
                          type="button"
                          onClick={() => openDocumentPreview(item.id)}
                          className="btn btn-sm btn-outline-secondary text-nowrap"
                          style={{ borderRadius: '8px', fontSize: '12px', padding: '4px 10px' }}
                        >
                          <i className="bi bi-eye me-1"></i> Review
                        </button>
                      </td>
                    </tr>
                  );
                })
              )}
            </tbody>
          </table>
        </div>

        <div className="p-3 border-top no-print">
          <Pagination links={records.links} />
        </div>
      </div>
    </AppLayout>
  );
}
