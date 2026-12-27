import React, { useMemo, useState } from 'react';
import { Head, Link } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import {
  buildClinicalExamExportUrl,
  buildOperativeNotesExportUrl,
  ClinicalExamExportFilters,
} from '../../Components/ActionDropdown';
import {
  DISCHARGE_SUMMARY_FORMAT_OPTIONS,
} from '../../utils/dischargeFormatter';
import { useClinicalWorkflowOptions } from '../../hooks/useClinicalWorkflowOptions';

interface Props {
  stats: {
    total_admissions: number;
    filled_2_2_exams: number;
    filled_2_1_history: number;
    filled_4_3_operative: number;
    filled_procedures: number;
    generated_count: number;
  };
  consultants: string[];
}

interface ExportTileConfig {
  href: string;
  iconClass: string;
  iconWrapClass: string;
  badgeText: string;
  badgeClass: string;
  title: string;
  description: string;
}

function DatasetExportTiles({ tiles }: { tiles: ExportTileConfig[] }) {
  return (
    <div className="row g-3">
      {tiles.map((tile) => (
        <div key={tile.href} className="col-12 col-md-6 col-xl-3">
          <a
            href={tile.href}
            className="card h-100 border text-decoration-none p-3 shadow-none fg-download-tile"
            style={{ borderRadius: '14px' }}
          >
            <div className="d-flex align-items-center justify-content-between mb-2">
              <span className={`p-2 rounded-3 ${tile.iconWrapClass}`}>
                <i className={`bi ${tile.iconClass} fs-5`}></i>
              </span>
              <span className={`badge ${tile.badgeClass}`} style={{ fontSize: '10px' }}>
                {tile.badgeText}
              </span>
            </div>
            <div className="fw-bold text-dark mb-1" style={{ fontSize: '13.5px' }}>
              {tile.title}
            </div>
            <div className="text-muted small" style={{ fontSize: '12px' }}>
              {tile.description}
            </div>
          </a>
        </div>
      ))}
    </div>
  );
}

export default function DownloadsIndex({ stats, consultants }: Props) {
  const workflowOptions = useClinicalWorkflowOptions();
  const [search, setSearch] = useState('');
  const [surgeryType, setSurgeryType] = useState('');
  const [format, setFormat] = useState('');
  const [status, setStatus] = useState('');
  const [consultant, setConsultant] = useState('');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');

  const activeFilters = useMemo<ClinicalExamExportFilters>(
    () => ({
      search,
      surgery_type: surgeryType,
      format,
      status,
      consultant,
      date_from: dateFrom,
      date_to: dateTo,
    }),
    [search, surgeryType, format, status, consultant, dateFrom, dateTo]
  );

  const hasFilters = Boolean(
    search.trim() ||
      surgeryType ||
      format ||
      status ||
      consultant ||
      dateFrom ||
      dateTo
  );

  const resetFilters = () => {
    setSearch('');
    setSurgeryType('');
    setFormat('');
    setStatus('');
    setConsultant('');
    setDateFrom('');
    setDateTo('');
  };

  const clinicalExamTiles: ExportTileConfig[] = [
    {
      href: buildClinicalExamExportUrl('csv', { filters: activeFilters }),
      iconClass: 'bi-file-earmark-spreadsheet',
      iconWrapClass: 'bg-success-subtle text-success',
      badgeText: 'CSV (EXCEL)',
      badgeClass: 'bg-light text-secondary border',
      title: 'All Records — CSV (Excel)',
      description: 'Full spreadsheet export including demographics, 2.1 HPI & 2.2 Exam columns.',
    },
    {
      href: buildClinicalExamExportUrl('json', { filters: activeFilters }),
      iconClass: 'bi-filetype-json',
      iconWrapClass: 'bg-primary-subtle text-primary',
      badgeText: 'JSON + ANALYTICS',
      badgeClass: 'bg-primary-subtle text-primary border border-primary-subtle',
      title: 'All Records — JSON + Analytics',
      description: 'Structured JSON payload with top exam lines & clinical phrase frequency stats.',
    },
    {
      href: buildClinicalExamExportUrl('csv', { onlyFilled: true, filters: activeFilters }),
      iconClass: 'bi-check2-square',
      iconWrapClass: 'bg-info-subtle text-info-emphasis',
      badgeText: 'FILLED ONLY CSV',
      badgeClass: 'bg-light text-secondary border',
      title: 'Only Filled 2.2 Exams — CSV',
      description: 'CSV restricted to admissions with non-empty 2.2 examination findings.',
    },
    {
      href: buildClinicalExamExportUrl('json', { onlyFilled: true, filters: activeFilters }),
      iconClass: 'bi-braces',
      iconWrapClass: 'bg-dark-subtle text-dark',
      badgeText: 'FILLED JSON',
      badgeClass: 'bg-light text-secondary border',
      title: 'Only Filled 2.2 Exams — JSON',
      description: 'Clean analytics dataset excluding admissions without recorded 2.2 notes.',
    },
  ];

  const operativeNotesTiles: ExportTileConfig[] = [
    {
      href: buildOperativeNotesExportUrl('csv', { filters: activeFilters }),
      iconClass: 'bi-file-earmark-spreadsheet',
      iconWrapClass: 'bg-success-subtle text-success',
      badgeText: 'CSV (EXCEL)',
      badgeClass: 'bg-light text-secondary border',
      title: 'All Records — CSV (Excel)',
      description: 'Exports Procedure / Surgery Name, Procedure Done Summary & 4.3 Narrative/Findings.',
    },
    {
      href: buildOperativeNotesExportUrl('json', { filters: activeFilters }),
      iconClass: 'bi-filetype-json',
      iconWrapClass: 'bg-primary-subtle text-primary',
      badgeText: 'JSON + ANALYTICS',
      badgeClass: 'bg-primary-subtle text-primary border border-primary-subtle',
      title: 'All Records — JSON + Analytics',
      description: 'JSON dataset with top procedures, incisions, note lines & operative findings phrases.',
    },
    {
      href: buildOperativeNotesExportUrl('csv', { onlyFilled: true, filters: activeFilters }),
      iconClass: 'bi-check2-square',
      iconWrapClass: 'bg-info-subtle text-info-emphasis',
      badgeText: 'FILLED ONLY CSV',
      badgeClass: 'bg-light text-secondary border',
      title: 'Only Filled 4.3 Notes — CSV',
      description: 'CSV restricted to records with 4.3 Operative Note, Incision, or Findings entered.',
    },
    {
      href: buildOperativeNotesExportUrl('json', { onlyFilled: true, filters: activeFilters }),
      iconClass: 'bi-braces',
      iconWrapClass: 'bg-dark-subtle text-dark',
      badgeText: 'FILLED JSON',
      badgeClass: 'bg-light text-secondary border',
      title: 'Only Filled 4.3 Notes — JSON',
      description: 'Clean Stage 4 analytics dataset of documented surgeries and operative findings.',
    },
  ];

  const registerExports = [
    {
      title: 'MRD Inpatient File Index',
      description: 'Complete Medical Records Department index, ICD-10 status, payment mode & sign-offs.',
      icon: 'bi-folder-check text-success',
      csvHref: '/reports/mrd?export=csv',
      viewHref: '/reports/mrd',
    },
    {
      title: 'Day Report Register',
      description: 'Daily admission, surgical procedures, newborn deliveries & inpatient roster.',
      icon: 'bi-calendar-day text-info',
      csvHref: '/reports/day?export=csv',
      viewHref: '/reports/day',
    },
    {
      title: 'Birth & Delivery Register',
      description: 'Obstetric newborn register with delivery mode, gender, birth weight & APGAR.',
      icon: 'bi-gender-ambiguous text-danger',
      csvHref: '/reports/birth?export=csv',
      viewHref: '/reports/birth',
    },
    {
      title: 'Surgery & OT Register',
      description: 'Operative procedure log with surgical team, anaesthesia type & ICD coding.',
      icon: 'bi-bandaid text-primary',
      csvHref: '/reports/surgery?export=csv',
      viewHref: '/reports/surgery',
    },
    {
      title: 'Medical Case Register',
      description: 'Non-surgical conservative medical inpatient admissions and clinical outcomes.',
      icon: 'bi-heart-pulse text-warning',
      csvHref: '/reports/medical?export=csv',
      viewHref: '/reports/medical',
    },
    {
      title: 'Month-Wise Clinical Summary',
      description: 'Monthly hospital volume breakdown across workflows, formats & deliveries.',
      icon: 'bi-calendar3-range text-secondary',
      csvHref: '/reports/month-wise?export=csv',
      viewHref: '/reports/month-wise',
    },
  ];

  return (
    <AppLayout>
      <Head title="Downloads & Data Exports — Guru Hospital" />

      {/* Page Header */}
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
          <div className="d-flex align-items-center gap-2 mb-1">
            <span className="p-2 rounded-circle bg-primary-subtle text-primary">
              <i className="bi bi-cloud-download fs-5"></i>
            </span>
            <h1 className="h3 fw-bold mb-0 text-dark" style={{ letterSpacing: '-0.02em' }}>
              Downloads &amp; Data Exports
            </h1>
          </div>
          <p className="text-muted mb-0" style={{ fontSize: '13.5px' }}>
            Centralized clinical dataset exports for Section 2.2 Examinations, Section 4.3 Operative Narratives &amp; Procedures, and hospital registers.
          </p>
        </div>
        <span className="badge bg-light text-secondary border py-2 px-3">
          <i className="bi bi-shield-check text-success me-1"></i> Audit Logged Exports
        </span>
      </div>

      {/* 4 Summary Metric Cards */}
      <div className="row g-3 mb-4">
        <div className="col-6 col-md-3">
          <div className="card h-100 border-0 shadow-sm p-3" style={{ borderRadius: '16px' }}>
            <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
              Total Admissions
            </div>
            <div className="h3 fw-bold text-dark mt-2 mb-0">{stats.total_admissions}</div>
            <div className="text-muted small mt-1" style={{ fontSize: '11.5px' }}>
              Live patient records available
            </div>
          </div>
        </div>

        <div className="col-6 col-md-3">
          <div className="card h-100 border-0 shadow-sm p-3" style={{ borderRadius: '16px' }}>
            <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
              Filled 2.2 Exams
            </div>
            <div className="h3 fw-bold text-primary mt-2 mb-0">
              {stats.filled_2_2_exams}{' '}
              <span className="fs-6 fw-normal text-muted">/ {stats.filled_2_1_history} 2.1</span>
            </div>
            <div className="text-muted small mt-1" style={{ fontSize: '11.5px' }}>
              2.2 Exam &amp; 2.1 History notes
            </div>
          </div>
        </div>

        <div className="col-6 col-md-3">
          <div className="card h-100 border-0 shadow-sm p-3" style={{ borderRadius: '16px' }}>
            <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
              Filled 4.3 Operative
            </div>
            <div className="h3 fw-bold mt-2 mb-0" style={{ color: '#0f5c63' }}>
              {stats.filled_4_3_operative}{' '}
              <span className="fs-6 fw-normal text-muted">/ {stats.filled_procedures} Proc</span>
            </div>
            <div className="text-muted small mt-1" style={{ fontSize: '11.5px' }}>
              4.3 Notes/Findings &amp; Procedures
            </div>
          </div>
        </div>

        <div className="col-6 col-md-3">
          <div className="card h-100 border-0 shadow-sm p-3" style={{ borderRadius: '16px' }}>
            <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
              Generated Dossiers
            </div>
            <div className="h3 fw-bold text-success mt-2 mb-0">{stats.generated_count}</div>
            <div className="text-muted small mt-1" style={{ fontSize: '11.5px' }}>
              Completed PDF packs archived
            </div>
          </div>
        </div>
      </div>

      {/* Shared Optional Dataset Export Filters */}
      <div className="card border-0 shadow-sm mb-4" style={{ borderRadius: '20px' }}>
        <div className="card-body p-3 p-md-4">
          <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div className="small fw-bold text-dark">
              <i className="bi bi-funnel me-1 text-primary"></i>
              Optional Clinical Dataset Export Filters (Applies to 2.2 &amp; 4.3 Exports Below)
            </div>
            {hasFilters ? (
              <div className="d-flex align-items-center gap-2">
                <span className="badge bg-primary-subtle text-primary border border-primary-subtle">
                  Filtered Scope Active
                </span>
                <button
                  type="button"
                  onClick={resetFilters}
                  className="btn btn-sm btn-outline-secondary"
                  style={{ borderRadius: '8px', fontSize: '12px' }}
                >
                  <i className="bi bi-x-circle me-1"></i> Reset Filters
                </button>
              </div>
            ) : (
              <span className="badge bg-light text-secondary border">All Live DB Records</span>
            )}
          </div>

          <div className="row g-2">
            <div className="col-12 col-md-4">
              <label className="form-label small text-muted mb-1">Search Patient / UHID / IP / Diagnosis</label>
              <input
                type="text"
                className="form-control form-control-sm"
                placeholder="Patient, UHID, IP No, diagnosis, consultant..."
                value={search}
                onChange={(e) => setSearch(e.target.value)}
              />
            </div>

            <div className="col-6 col-md-2">
              <label className="form-label small text-muted mb-1">Workflow</label>
              <select
                className="form-select form-select-sm"
                value={surgeryType}
                onChange={(e) => setSurgeryType(e.target.value)}
              >
                <option value="">All Workflows</option>
                {workflowOptions.map((opt) => (
                  <option key={opt.value} value={opt.value}>
                    {opt.label}
                  </option>
                ))}
              </select>
            </div>

            <div className="col-6 col-md-2">
              <label className="form-label small text-muted mb-1">Format</label>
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
              <label className="form-label small text-muted mb-1">Status</label>
              <select
                className="form-select form-select-sm"
                value={status}
                onChange={(e) => setStatus(e.target.value)}
              >
                <option value="">All Statuses</option>
                <option value="generated">Generated</option>
                <option value="approved">Approved</option>
                <option value="draft">Draft</option>
                <option value="in_admission">In Admission</option>
              </select>
            </div>

            <div className="col-6 col-md-2">
              <label className="form-label small text-muted mb-1">Consultant</label>
              <select
                className="form-select form-select-sm"
                value={consultant}
                onChange={(e) => setConsultant(e.target.value)}
              >
                <option value="">All Consultants</option>
                {consultants.map((c) => (
                  <option key={c} value={c}>
                    {c}
                  </option>
                ))}
              </select>
            </div>

            <div className="col-6 col-md-2">
              <label className="form-label small text-muted mb-1">DOA From</label>
              <input
                type="date"
                className="form-control form-control-sm"
                value={dateFrom}
                onChange={(e) => setDateFrom(e.target.value)}
              />
            </div>

            <div className="col-6 col-md-2">
              <label className="form-label small text-muted mb-1">DOA To</label>
              <input
                type="date"
                className="form-control form-control-sm"
                value={dateTo}
                onChange={(e) => setDateTo(e.target.value)}
              />
            </div>
          </div>
        </div>
      </div>

      {/* Dataset Card 1: 4.3 Operative Narrative, Findings & Procedures Export */}
      <div className="card border-0 shadow-sm mb-4" style={{ borderRadius: '20px' }}>
        <div className="card-header bg-white py-3 px-4 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div className="d-flex align-items-center gap-2">
            <span className="badge bg-success">4.3</span>
            <div>
              <h5 className="mb-0 fw-bold text-dark" style={{ fontSize: '15.5px' }}>
                Operative Narrative &amp; Clinical Findings + Procedures Export
              </h5>
              <div className="text-muted small" style={{ fontSize: '12px' }}>
                Includes Procedure / Surgery Name, Procedure Done / Operation Summary, Detailed Operative Note, Incision, Findings, Blood Loss, Complications, Specimen &amp; Drain
              </div>
            </div>
          </div>
        </div>
        <div className="card-body p-4">
          <DatasetExportTiles tiles={operativeNotesTiles} />
        </div>
      </div>

      {/* Dataset Card 2: 2.2 Clinical & Systemic Examination Dataset Export */}
      <div className="card border-0 shadow-sm mb-4" style={{ borderRadius: '20px' }}>
        <div className="card-header bg-white py-3 px-4 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div className="d-flex align-items-center gap-2">
            <span className="badge bg-primary">2.2</span>
            <div>
              <h5 className="mb-0 fw-bold text-dark" style={{ fontSize: '15.5px' }}>
                Clinical &amp; Systemic Examination Data Export
              </h5>
              <div className="text-muted small" style={{ fontSize: '12px' }}>
                Export Section 2.2 examination findings &amp; 2.1 clinical history as Excel CSV or structured JSON with phrase analytics
              </div>
            </div>
          </div>
        </div>
        <div className="card-body p-4">
          <DatasetExportTiles tiles={clinicalExamTiles} />
        </div>
      </div>

      {/* Secondary Card: Quick Hospital Register Exports */}
      <div className="card border-0 shadow-sm" style={{ borderRadius: '20px' }}>
        <div className="card-header bg-white py-3 px-4 border-bottom d-flex justify-content-between align-items-center">
          <div>
            <h5 className="mb-0 fw-bold text-dark" style={{ fontSize: '15.5px' }}>
              Hospital Clinical Registers &amp; MRD Exports
            </h5>
            <div className="text-muted small" style={{ fontSize: '12px' }}>
              One-click CSV spreadsheets for inpatient operational registers
            </div>
          </div>
        </div>

        <div className="table-responsive">
          <table className="table table-hover align-middle mb-0 fg-fit-table fg-mobile-stack-table" style={{ fontSize: '13px' }}>
            <thead className="table-light text-muted small text-uppercase" style={{ fontSize: '11px' }}>
              <tr>
                <th className="ps-4" style={{ width: '32%' }}>Register / Report</th>
                <th style={{ width: '46%' }}>Included Contents</th>
                <th className="text-end pe-4" style={{ width: '22%' }}>Download</th>
              </tr>
            </thead>
            <tbody>
              {registerExports.map((item) => (
                <tr key={item.viewHref}>
                  <td className="ps-4 fw-semibold text-dark" data-label="Register / Report">
                    <i className={`bi ${item.icon} me-2`}></i>
                    {item.title}
                  </td>
                  <td className="text-muted" data-label="Included Contents">{item.description}</td>
                  <td className="text-end pe-4" data-label="Download">
                    <div className="d-inline-flex align-items-center gap-2">
                      <a
                        href={item.csvHref}
                        className="btn btn-sm btn-outline-success"
                        style={{ borderRadius: '8px' }}
                      >
                        <i className="bi bi-download me-1"></i> CSV
                      </a>
                      <Link
                        href={item.viewHref}
                        prefetch
                        className="btn btn-sm btn-outline-secondary"
                        style={{ borderRadius: '8px' }}
                      >
                        Open
                      </Link>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </AppLayout>
  );
}
