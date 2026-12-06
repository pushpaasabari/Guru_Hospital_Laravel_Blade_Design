import React, { useCallback, useState } from 'react';
import { Head } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import MrdDataTable, { MrdFilterQuery, MrdRecord } from '../../Components/MrdDataTable';
import { downloadReportFile } from '../../utils/reportDownload';

interface Props {
  records: {
    data: MrdRecord[];
    links: Array<{ url: string | null; label: string; active: boolean }>;
    total: number;
    current_page: number;
    per_page: number;
    last_page: number;
  };
  metrics: {
    total_files: number;
    discharged_count: number;
    icd_coded_count: number;
    mrd_signed_count: number;
    generated_count: number;
    insurance_count: number;
    cash_count: number;
  };
  filters: {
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
    per_page?: number;
  };
}

function buildMrdExportUrl(query: MrdFilterQuery, formatType: 'csv' | 'image' | 'pdf'): string {
  const params = new URLSearchParams();
  Object.entries(query).forEach(([k, v]) => {
    if (v !== '' && v !== undefined && v !== null) {
      params.set(k, String(v));
    }
  });
  params.set('export', formatType);
  return `/reports/mrd?${params.toString()}`;
}

export default function MrdReport({ records, metrics, filters }: Props) {
  const [activeFilters, setActiveFilters] = useState<MrdFilterQuery>({
    date_from: filters.date_from || '',
    date_to: filters.date_to || '',
    date_basis: filters.date_basis || 'admission',
    all_dates: filters.all_dates ? '1' : '',
    search: filters.search || '',
    payment_mode: filters.payment_mode || '',
    surgery_type: filters.surgery_type || '',
    format: filters.format || '',
    status: filters.status || '',
    handover_status: filters.handover_status || '',
    icd_status: filters.icd_status || '',
  });
  const [downloadingFormat, setDownloadingFormat] = useState<'image' | 'pdf' | null>(null);

  const handleFiltersChange = useCallback((nextFilters: MrdFilterQuery) => {
    setActiveFilters(nextFilters);
  }, []);

  const handleExportCsv = useCallback(() => {
    window.location.href = buildMrdExportUrl(activeFilters, 'csv');
  }, [activeFilters]);

  const handleDownloadBinary = async (formatType: 'image' | 'pdf') => {
    setDownloadingFormat(formatType);
    try {
      const ext = formatType === 'pdf' ? 'pdf' : 'png';
      await downloadReportFile(buildMrdExportUrl(activeFilters, formatType), `mrd_report.${ext}`);
    } catch {
      alert(`Failed to generate MRD Report ${formatType.toUpperCase()}. Please try again.`);
    } finally {
      setDownloadingFormat(null);
    }
  };

  return (
    <AppLayout>
      <Head title="MRD Report — Guru Hospital" />

      {/* Header */}
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
          <div className="d-flex align-items-center gap-2 mb-1">
            <span className="p-2 rounded-circle" style={{ background: '#dcfce7', color: '#15803d' }}>
              <i className="bi bi-folder-check fs-5"></i>
            </span>
            <h1 className="h3 fw-bold mb-0 text-dark" style={{ letterSpacing: '-0.02em' }}>
              MRD Report
            </h1>
          </div>
          <p className="text-muted mb-0" style={{ fontSize: '13.5px' }}>
            Medical Records Department inpatient file index, ICD-10 coding status, payment mode &amp; handover tracking
          </p>
        </div>

        <div className="d-flex flex-wrap align-items-center gap-2 no-print">
          <button
            type="button"
            onClick={() => handleDownloadBinary('pdf')}
            disabled={downloadingFormat !== null}
            className="btn btn-danger d-flex align-items-center gap-1 shadow-sm"
            style={{ borderRadius: '10px', fontSize: '13px' }}
          >
            {downloadingFormat === 'pdf' ? (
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
            disabled={downloadingFormat !== null}
            className="btn btn-primary d-flex align-items-center gap-1 shadow-sm"
            style={{ borderRadius: '10px', fontSize: '13px' }}
          >
            {downloadingFormat === 'image' ? (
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
            className="btn btn-outline-secondary d-flex align-items-center gap-1 shadow-sm"
            style={{ borderRadius: '10px', fontSize: '13px' }}
          >
            <i className="bi bi-download"></i> Export CSV
          </button>
          <button
            type="button"
            onClick={() => window.print()}
            className="btn btn-light border d-flex align-items-center gap-1 shadow-sm"
            style={{ borderRadius: '10px', fontSize: '13px' }}
          >
            <i className="bi bi-printer"></i> Print
          </button>
        </div>
      </div>

      {/* 4 Summary Metric Cards */}
      <div className="row g-3 mb-4">
        <div className="col-6 col-md-3">
          <div className="card h-100 border-0 shadow-sm p-3" style={{ borderRadius: '16px' }}>
            <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
              Total MRD Files
            </div>
            <div className="h3 fw-bold text-dark mt-2 mb-0">{metrics.total_files}</div>
            <div className="text-muted small mt-1" style={{ fontSize: '11.5px' }}>
              Matching inpatient records
            </div>
          </div>
        </div>

        <div className="col-6 col-md-3">
          <div className="card h-100 border-0 shadow-sm p-3" style={{ borderRadius: '16px' }}>
            <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
              Discharged / ICD Coded
            </div>
            <div className="h3 fw-bold mt-2 mb-0" style={{ color: '#0f5c63' }}>
              {metrics.discharged_count}{' '}
              <span className="fs-6 fw-normal text-muted">/ {metrics.icd_coded_count} ICD</span>
            </div>
            <div className="text-muted small mt-1" style={{ fontSize: '11.5px' }}>
              Completed discharge &amp; ICD coding
            </div>
          </div>
        </div>

        <div className="col-6 col-md-3">
          <div className="card h-100 border-0 shadow-sm p-3" style={{ borderRadius: '16px' }}>
            <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
              MRD Signed / Archived
            </div>
            <div className="h3 fw-bold mt-2 mb-0" style={{ color: '#16a34a' }}>
              {metrics.mrd_signed_count}{' '}
              <span className="fs-6 fw-normal text-muted">/ {metrics.generated_count} PDF</span>
            </div>
            <div className="text-muted small mt-1" style={{ fontSize: '11.5px' }}>
              MRD incharge verified &amp; generated
            </div>
          </div>
        </div>

        <div className="col-6 col-md-3">
          <div className="card h-100 border-0 shadow-sm p-3" style={{ borderRadius: '16px' }}>
            <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
              Insurance / Cash
            </div>
            <div className="h3 fw-bold text-primary mt-2 mb-0">
              {metrics.insurance_count}{' '}
              <span className="fs-6 fw-normal text-muted">Ins / {metrics.cash_count} Cash</span>
            </div>
            <div className="text-muted small mt-1" style={{ fontSize: '11.5px' }}>
              Billing &amp; scheme breakdown
            </div>
          </div>
        </div>
      </div>

      {/* Advanced Interactive MRD DataTable */}
      <MrdDataTable
        records={records.data}
        serverTotal={records.total}
        initialFilters={filters}
        onFiltersChange={handleFiltersChange}
        onExportCsv={handleExportCsv}
      />
    </AppLayout>
  );
}
