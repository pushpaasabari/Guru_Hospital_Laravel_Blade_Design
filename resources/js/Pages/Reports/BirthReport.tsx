import React, { useEffect, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import Pagination from '../../Components/Pagination';
import { formatDate, formatDateTime } from '../../utils/dateFormatter';
import { downloadReportFile } from '../../utils/reportDownload';
import { openDocumentPreview } from '../../utils/documentPreviewModal';

interface Newborn {
  id: number;
  sex: string;
  birth_at?: string;
  birth_weight_kg?: number | string;
  apgar_1_min?: string;
  apgar_5_min?: string;
  neonatal_care?: string;
}

interface DeliveryItem {
  id: number;
  uhid: string;
  ip_no: string;
  patient_name: string;
  age?: string;
  admission_at?: string;
  procedure_at?: string;
  discharge_at?: string;
  procedure_done?: string;
  procedure_name?: string;
  surgeon?: string;
  consultant?: string;
  pediatrician_name?: string;
  status: string;
  newborns: Newborn[];
}

interface Props {
  deliveries: {
    data: DeliveryItem[];
    links: Array<{ url: string | null; label: string; active: boolean }>;
    total: number;
    current_page: number;
    last_page: number;
  };
  metrics: {
    total_deliveries: number;
    total_babies: number;
    male_babies: number;
    female_babies: number;
    avg_weight_kg: number;
    lscs_count: number;
    normal_count: number;
  };
  filters: {
    date_from?: string;
    date_to?: string;
    all_dates?: boolean;
    search?: string;
    delivery_type?: string;
    doctor?: string;
    baby_sex?: string;
    per_page?: number;
  };
  clinicalStaff: Array<{ id: number; name: string; category?: string }>;
}

export default function BirthReport({ deliveries, metrics, filters, clinicalStaff }: Props) {
  const [search, setSearch] = useState(filters.search || '');
  const [dateFrom, setDateFrom] = useState(filters.date_from || '');
  const [dateTo, setDateTo] = useState(filters.date_to || '');
  const [allDates, setAllDates] = useState(Boolean(filters.all_dates));
  const [deliveryType, setDeliveryType] = useState(filters.delivery_type || '');
  const [doctor, setDoctor] = useState(filters.doctor || '');
  const [babySex, setBabySex] = useState(filters.baby_sex || '');
  const [downloading, setDownloading] = useState<'pdf' | 'image' | null>(null);
  const [downloadError, setDownloadError] = useState<string | null>(null);

  useEffect(() => {
    setSearch(filters.search || '');
    setDateFrom(filters.date_from || '');
    setDateTo(filters.date_to || '');
    setAllDates(Boolean(filters.all_dates));
    setDeliveryType(filters.delivery_type || '');
    setDoctor(filters.doctor || '');
    setBabySex(filters.baby_sex || '');
  }, [filters]);

  const buildFilterQuery = (overrides: Record<string, string> = {}) => ({
    search,
    date_from: dateFrom,
    date_to: dateTo,
    all_dates: allDates ? '1' : '',
    delivery_type: deliveryType,
    doctor,
    baby_sex: babySex,
    ...overrides,
  });

  const handleFilter = (e: React.FormEvent) => {
    e.preventDefault();
    router.get('/reports/birth', buildFilterQuery(), { preserveState: true });
  };

  const handleShowAllDates = () => {
    setAllDates(true);
    setDateFrom('');
    setDateTo('');
    router.get(
      '/reports/birth',
      buildFilterQuery({ date_from: '', date_to: '', all_dates: '1' }),
      { preserveState: true }
    );
  };

  const handleReset = () => {
    setSearch('');
    setAllDates(false);
    setDeliveryType('');
    setDoctor('');
    setBabySex('');
    router.get('/reports/birth');
  };

  const buildExportUrl = (exportType: 'pdf' | 'image' | 'csv') => {
    const params = new URLSearchParams(buildFilterQuery({ export: exportType }));
    return `/reports/birth?${params.toString()}`;
  };

  const handleDownloadBinary = async (type: 'pdf' | 'image') => {
    setDownloading(type);
    setDownloadError(null);
    const ext = type === 'pdf' ? 'pdf' : 'png';
    try {
      await downloadReportFile(buildExportUrl(type), `birth_report.${ext}`);
    } catch {
      setDownloadError(`Unable to generate Birth Report ${type.toUpperCase()}. Please try again.`);
    } finally {
      setDownloading(null);
    }
  };

  const handleExportCsv = () => {
    window.location.href = buildExportUrl('csv');
  };

  return (
    <AppLayout>
      <Head title="Birth Report — Guru Hospital" />

      {/* Header */}
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
        <div>
          <div className="d-flex align-items-center gap-2 mb-1">
            <span className="p-2 rounded-circle" style={{ background: '#fce7f3', color: '#db2777' }}>
              <i className="bi bi-gender-ambiguous fs-5"></i>
            </span>
            <h1 className="h3 fw-bold mb-0 text-dark" style={{ letterSpacing: '-0.02em' }}>
              Birth Report
            </h1>
          </div>
          <p className="text-muted mb-0" style={{ fontSize: '13.5px' }}>
            Maternal delivery outcomes, live births register &amp; neonatal metrics
          </p>
        </div>

        <div className="d-flex flex-wrap align-items-center gap-2">
          <Link
            href="/reports/delivery"
            className="btn btn-sm btn-outline-primary d-flex align-items-center gap-1 shadow-sm"
            style={{ borderRadius: '9px', fontSize: '12.5px' }}
          >
            <i className="bi bi-clipboard2-heart"></i> Primi / G2–G5 / MTP / Twins
          </Link>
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
            onClick={handleExportCsv}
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
          <button
            type="button"
            className="btn-close"
            onClick={() => setDownloadError(null)}
            aria-label="Close"
          />
        </div>
      )}

      {/* 5 Summary Metric Cards */}
      <div className="row g-3 mb-4">
        <div className="col-6 col-md-4 col-lg">
          <div className="card h-100 border-0 shadow-sm p-3" style={{ borderRadius: '16px' }}>
            <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
              Total Deliveries
            </div>
            <div className="h3 fw-bold text-dark mt-2 mb-0">{metrics.total_deliveries}</div>
            <div className="text-muted small mt-1" style={{ fontSize: '11.5px' }}>
              Maternal cases
            </div>
          </div>
        </div>

        <div className="col-6 col-md-4 col-lg">
          <div className="card h-100 border-0 shadow-sm p-3" style={{ borderRadius: '16px' }}>
            <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
              Total Live Births
            </div>
            <div className="h3 fw-bold text-primary mt-2 mb-0">{metrics.total_babies}</div>
            <div className="text-muted small mt-1" style={{ fontSize: '11.5px' }}>
              Newborn infants
            </div>
          </div>
        </div>

        <div className="col-6 col-md-4 col-lg">
          <div className="card h-100 border-0 shadow-sm p-3" style={{ borderRadius: '16px' }}>
            <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
              Gender Ratio
            </div>
            <div className="d-flex align-items-baseline gap-2 mt-2 mb-0">
              <span className="fw-bold text-info" style={{ fontSize: '1.25rem' }}>
                <i className="bi bi-gender-male"></i> {metrics.male_babies}
              </span>
              <span className="text-muted">&bull;</span>
              <span className="fw-bold text-danger" style={{ fontSize: '1.25rem' }}>
                <i className="bi bi-gender-female"></i> {metrics.female_babies}
              </span>
            </div>
            <div className="text-muted small mt-1" style={{ fontSize: '11.5px' }}>
              Male / Female
            </div>
          </div>
        </div>

        <div className="col-6 col-md-6 col-lg">
          <div className="card h-100 border-0 shadow-sm p-3" style={{ borderRadius: '16px' }}>
            <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
              Mode of Delivery
            </div>
            <div className="d-flex align-items-baseline gap-2 mt-2 mb-0">
              <span className="fw-bold text-dark" style={{ fontSize: '1.25rem' }}>
                {metrics.lscs_count} <span className="small text-muted" style={{ fontSize: '12px' }}>LSCS</span>
              </span>
              <span className="text-muted">/</span>
              <span className="fw-bold text-success" style={{ fontSize: '1.25rem' }}>
                {metrics.normal_count} <span className="small text-muted" style={{ fontSize: '12px' }}>Normal</span>
              </span>
            </div>
            <div className="text-muted small mt-1" style={{ fontSize: '11.5px' }}>
              Caesarean vs Vaginal
            </div>
          </div>
        </div>

        <div className="col-12 col-md-6 col-lg">
          <div className="card h-100 border-0 shadow-sm p-2 p-md-3 d-flex flex-row flex-md-column justify-content-between align-items-center align-items-md-start" style={{ borderRadius: '14px' }}>
            <div>
              <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
                Avg. Birth Weight
              </div>
              <div className="text-muted small d-none d-md-block mt-1" style={{ fontSize: '11.5px' }}>
                Newborn mean weight
              </div>
            </div>
            <div className="h4 h3-md fw-bold text-dark mb-0 mt-md-2">
              {metrics.avg_weight_kg > 0 ? `${metrics.avg_weight_kg} kg` : '—'}
            </div>
          </div>
        </div>
      </div>

      {/* Filter Bar */}
      <div className="card border-0 shadow-sm mb-4" style={{ borderRadius: '16px' }}>
        <div className="card-body p-3">
          <form onSubmit={handleFilter} className="row g-2 align-items-end">
            <div className="col-12 col-sm-6 col-md-4 col-xl-3">
              <label className="form-label small text-muted mb-1">Search Mother / UHID / IP</label>
              <input
                type="text"
                className="form-control form-control-sm"
                placeholder="Name, UHID, IP..."
                value={search}
                onChange={(e) => setSearch(e.target.value)}
              />
            </div>

            <div className="col-6 col-sm-3 col-md-4 col-xl-2">
              <label className="form-label small text-muted mb-1">From Date</label>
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
              <label className="form-label small text-muted mb-1">To Date</label>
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

            <div className="col-6 col-sm-4 col-md-6 col-xl-2">
              <label className="form-label small text-muted mb-1">Baby Gender</label>
              <select
                className="form-select form-select-sm"
                value={babySex}
                onChange={(e) => setBabySex(e.target.value)}
              >
                <option value="">All Genders</option>
                <option value="male">Male</option>
                <option value="female">Female</option>
              </select>
            </div>

            <div className="col-6 col-sm-8 col-md-6 col-xl-3">
              <label className="form-label small text-muted mb-1">Doctor / Obstetrician</label>
              <select
                className="form-select form-select-sm"
                value={doctor}
                onChange={(e) => setDoctor(e.target.value)}
              >
                <option value="">All Doctors</option>
                {clinicalStaff.map((doc) => (
                  <option key={doc.id} value={doc.name}>
                    {doc.name}
                  </option>
                ))}
              </select>
            </div>

            <div className="col-12 d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2 border-top border-light-subtle mt-2">
              <div className="small text-muted">
                <i className="bi bi-calendar3 me-1 text-primary"></i>
                {allDates
                  ? 'Scope: All Historical Dates'
                  : dateFrom || dateTo
                  ? `Range: ${dateFrom ? formatDate(dateFrom) : 'Start'} – ${dateTo ? formatDate(dateTo) : 'End'}`
                  : 'Scope: Current Month'}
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

      {/* Deliveries & Newborns Table */}
      <div className="card border-0 shadow-sm" style={{ borderRadius: '18px' }}>
        <div className="card-header bg-white py-3 px-4 border-0 d-flex align-items-center justify-content-between">
          <div className="d-flex align-items-center gap-2">
            <span className="p-2 rounded-circle bg-pink-subtle" style={{ color: '#db2777', backgroundColor: '#fce7f3' }}>
              <i className="bi bi-calendar2-heart"></i>
            </span>
            <div>
              <h5 className="card-title mb-0 fw-bold text-dark" style={{ fontSize: '15.5px' }}>
                Delivery Records &amp; Newborn Register
              </h5>
              <div className="text-muted small" style={{ fontSize: '12px' }}>
                Showing {deliveries.data.length} of {deliveries.total} records
              </div>
            </div>
          </div>
        </div>

        <div className="table-responsive">
          <table className="table table-hover align-middle mb-0 fg-fit-table fg-table-compact fg-mobile-stack-table" style={{ fontSize: '12.5px' }}>
            <thead className="table-light text-muted small text-uppercase" style={{ fontSize: '11px', letterSpacing: '0.04em' }}>
              <tr>
                <th className="ps-4" style={{ width: '21%' }}>Mother Details</th>
                <th style={{ width: '16%' }}>Birth Date &amp; Time</th>
                <th style={{ width: '21%' }}>Procedure / Obstetrician</th>
                <th style={{ width: '22%' }}>Newborn Baby Details</th>
                <th style={{ width: '10%' }}>Status</th>
                <th className="text-end pe-4" style={{ width: '10%' }}>Actions</th>
              </tr>
            </thead>
            <tbody>
              {deliveries.data.length === 0 ? (
                <tr className="fg-empty-row">
                  <td colSpan={6} className="text-center py-5 text-muted">
                    <i className="bi bi-folder-x fs-2 d-block mb-2 text-muted"></i>
                    No delivery records found for the selected criteria.
                  </td>
                </tr>
              ) : (
                deliveries.data.map((item) => {
                  const firstBirthAt = item.newborns?.find((nb) => Boolean(nb.birth_at))?.birth_at;
                  const displayBirthAt = firstBirthAt || item.procedure_at || item.admission_at;
                  return (
                  <tr key={item.id}>
                    <td className="ps-4" data-label="Mother Details">
                      <div className="fw-bold text-dark">{item.patient_name}</div>
                      <div className="text-muted small">
                        UHID: <span className="font-monospace text-dark">{item.uhid}</span> &bull; IP: <span className="font-monospace text-dark">{item.ip_no}</span>
                        {item.age && <> &bull; {item.age} Yrs</>}
                      </div>
                    </td>
                    <td data-label="Birth Date & Time">
                      <div className="fw-semibold text-dark">
                        {displayBirthAt ? formatDateTime(displayBirthAt) : '—'}
                      </div>
                      {item.admission_at && (
                        <div className="text-muted small" style={{ fontSize: '11.2px' }}>
                          Adm: {formatDateTime(item.admission_at)}
                        </div>
                      )}
                      {item.discharge_at && (
                        <div className="text-muted small" style={{ fontSize: '11.2px' }}>
                          Discharged: {formatDate(item.discharge_at)}
                        </div>
                      )}
                    </td>
                    <td data-label="Procedure / Obstetrician">
                      <div className="fw-semibold text-dark">
                        {item.procedure_done || item.procedure_name || 'Delivery'}
                      </div>
                      <div className="text-muted small" style={{ fontSize: '11.5px' }}>
                        Obs: {item.surgeon || item.consultant || '—'}
                        {item.pediatrician_name && ` | Ped: ${item.pediatrician_name}`}
                      </div>
                    </td>
                    <td data-label="Newborn Baby Details">
                      {item.newborns && item.newborns.length > 0 ? (
                        <div className="d-flex flex-column gap-1">
                          {item.newborns.map((b, idx) => {
                            const normalizedSex = (b.sex || '').trim().toLowerCase();
                            const isMale = normalizedSex === 'male' || normalizedSex === 'boy';
                            const isFemale = normalizedSex === 'female' || normalizedSex === 'girl';
                            const badgeClass = isMale
                              ? 'bg-primary-subtle text-primary border border-primary-subtle'
                              : isFemale
                              ? 'bg-danger-subtle text-danger border border-danger-subtle'
                              : 'bg-secondary-subtle text-secondary border border-secondary-subtle';
                            const sexLabel = isMale ? 'Boy' : isFemale ? 'Girl' : b.sex?.trim() || 'Not Recorded';

                            return (
                              <div key={b.id || idx} className="d-flex flex-wrap align-items-center gap-1">
                                <span
                                  className={`badge ${badgeClass}`}
                                  style={{ fontSize: '11px', textTransform: 'capitalize' }}
                                >
                                  {sexLabel}
                                </span>
                                <span className="small text-dark fw-medium">
                                  {b.birth_weight_kg ? `${b.birth_weight_kg} kg` : '—'}
                                </span>
                                {(b.apgar_1_min || b.apgar_5_min) && (
                                  <span className="text-muted small" style={{ fontSize: '10.5px' }}>
                                    (APGAR: {b.apgar_1_min || '—'}/{b.apgar_5_min || '—'})
                                  </span>
                                )}
                              </div>
                            );
                          })}
                        </div>
                      ) : (
                        <span className="text-muted italic small">No newborn record</span>
                      )}
                    </td>
                    <td data-label="Status">
                      <span className="badge bg-light text-secondary border text-uppercase" style={{ fontSize: '10px' }}>
                        {item.status.replace(/_/g, ' ')}
                      </span>
                    </td>
                    <td className="text-end pe-4" data-label="Actions">
                      <button
                        type="button"
                        onClick={() => openDocumentPreview(item.id)}
                        className="btn btn-sm btn-outline-secondary"
                        style={{ borderRadius: '8px', fontSize: '12px', padding: '4px 8px' }}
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

        <div className="p-3 border-top">
          <Pagination links={deliveries.links} />
        </div>
      </div>
    </AppLayout>
  );
}
