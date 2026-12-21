import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import Pagination from '../../Components/Pagination';
import { formatDate } from '../../utils/dateFormatter';
import { ApplicationSummary, RecruitmentOptions, fitnessBadgeClass, statusBadgeClass } from './types';

interface PaginatedApplications {
  data: ApplicationSummary[];
  links: Array<{ url: string | null; label: string; active: boolean }>;
  total: number;
  from: number | null;
  to: number | null;
}

interface Props {
  applications: PaginatedApplications;
  metrics: {
    total: number;
    applied: number;
    shortlisted: number;
    interviewed: number;
    selected: number;
    medical_fitness: number;
    appointed: number;
    joined: number;
    on_hold: number;
    rejected: number;
    withdrawn: number;
    fitness_pending: number;
    medically_fit: number;
  };
  departments: string[];
  filters: {
    search: string;
    status: string;
    department: string;
    fitness_status: string;
    employment_type: string;
    from_date: string;
    to_date: string;
  };
  options: RecruitmentOptions;
  permissions: {
    can_manage: boolean;
    can_assess_fitness: boolean;
  };
}

export default function RecruitmentIndex({
  applications,
  metrics,
  departments,
  filters,
  options,
  permissions,
}: Props) {
  const [search, setSearch] = useState(filters.search || '');
  const [department, setDepartment] = useState(filters.department || '');
  const [fitnessStatus, setFitnessStatus] = useState(filters.fitness_status || '');
  const [employmentType, setEmploymentType] = useState(filters.employment_type || '');
  const [fromDate, setFromDate] = useState(filters.from_date || '');
  const [toDate, setToDate] = useState(filters.to_date || '');

  const applyFilters = (overrides: Partial<typeof filters> = {}) => {
    const query: Record<string, string> = {
      status: overrides.status ?? (filters.status || 'all'),
      search: overrides.search ?? search,
      department: overrides.department ?? department,
      fitness_status: overrides.fitness_status ?? fitnessStatus,
      employment_type: overrides.employment_type ?? employmentType,
      from_date: overrides.from_date ?? fromDate,
      to_date: overrides.to_date ?? toDate,
    };

    Object.keys(query).forEach((k) => {
      if (!query[k] || (k === 'status' && query[k] === 'all')) {
        delete query[k];
      }
    });

    router.get('/recruitment', query, { preserveState: true, preserveScroll: true });
  };

  const resetFilters = () => {
    setSearch('');
    setDepartment('');
    setFitnessStatus('');
    setEmploymentType('');
    setFromDate('');
    setToDate('');
    router.get('/recruitment', {}, { preserveState: false });
  };

  const buildExportUrl = () => {
    const params = new URLSearchParams();
    if (filters.status && filters.status !== 'all') params.set('status', filters.status);
    if (search) params.set('search', search);
    if (department) params.set('department', department);
    if (fitnessStatus) params.set('fitness_status', fitnessStatus);
    if (employmentType) params.set('employment_type', employmentType);
    if (fromDate) params.set('from_date', fromDate);
    if (toDate) params.set('to_date', toDate);
    const qs = params.toString();
    return qs ? `/recruitment/export?${qs}` : '/recruitment/export';
  };

  const tabs = [
    { key: 'all', label: 'All', count: metrics.total },
    { key: 'applied', label: 'Applied', count: metrics.applied },
    { key: 'shortlisted', label: 'Shortlisted', count: metrics.shortlisted },
    { key: 'interviewed', label: 'Interviewed', count: metrics.interviewed },
    { key: 'selected', label: 'Selected', count: metrics.selected },
    { key: 'medical_fitness', label: 'Medical Fitness', count: metrics.medical_fitness },
    { key: 'appointed', label: 'Appointed', count: metrics.appointed },
    { key: 'joined', label: 'Joined', count: metrics.joined },
    { key: 'closed', label: 'Hold / Closed', count: metrics.on_hold + metrics.rejected + metrics.withdrawn },
  ];

  return (
    <AppLayout>
      <Head title="Staff Recruitment — Guru Hospital" />

      <div className="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div className="min-w-0">
          <h1 className="h3 fw-bold mb-1 text-dark" style={{ letterSpacing: '-0.02em' }}>
            <i className="bi bi-person-plus-fill text-primary me-2"></i>
            Staff Recruitment &amp; Medical Fitness
          </h1>
          <p className="text-muted mb-0">
            Track job applications, screening, interview selection, pre-employment medical fitness, appointment orders, and joining onboarding.
          </p>
        </div>

        <div className="d-flex flex-wrap gap-2 flex-shrink-0">
          {permissions.can_manage && (
            <>
              <a href={buildExportUrl()} className="btn btn-outline-secondary text-nowrap">
                <i className="bi bi-download me-1"></i> Export CSV
              </a>
              <Link href="/recruitment/create" className="btn btn-dark fw-semibold text-nowrap">
                <i className="bi bi-plus-lg me-1"></i> New Application
              </Link>
            </>
          )}
        </div>
      </div>

      {/* KPI Pipeline Summary */}
      <div className="row g-3 mb-4">
        {[
          { label: 'Total Applications', value: metrics.total, sub: `${metrics.applied} newly received`, icon: 'bi-people', tone: 'primary' },
          { label: 'Screening / Interview', value: metrics.shortlisted + metrics.interviewed, sub: `${metrics.shortlisted} shortlisted • ${metrics.interviewed} interviewed`, icon: 'bi-clipboard2-check', tone: 'info' },
          { label: 'Medical Fitness Pending', value: metrics.fitness_pending, sub: `${metrics.medically_fit} cleared fit overall`, icon: 'bi-heart-pulse', tone: 'warning' },
          { label: 'Appointed & Joined', value: metrics.appointed + metrics.joined, sub: `${metrics.appointed} appointed • ${metrics.joined} joined`, icon: 'bi-person-check', tone: 'success' },
        ].map((kpi) => (
          <div key={kpi.label} className="col-6 col-xl-3">
            <div className="card border-0 shadow-sm h-100" style={{ borderRadius: '14px' }}>
              <div className="card-body p-3">
                <div className="d-flex justify-content-between align-items-start gap-2 mb-2">
                  <span className="text-uppercase fw-semibold text-muted" style={{ fontSize: '11px', letterSpacing: '0.04em' }}>
                    {kpi.label}
                  </span>
                  <span className={`badge bg-${kpi.tone}-subtle text-${kpi.tone} p-2 rounded-3`}>
                    <i className={`bi ${kpi.icon}`}></i>
                  </span>
                </div>
                <div className="fs-3 fw-bold text-dark lh-1 mb-1">{kpi.value}</div>
                <div className="small text-muted">{kpi.sub}</div>
              </div>
            </div>
          </div>
        ))}
      </div>

      {/* Stage Filter Tabs & Table Card */}
      <div className="card border-0 shadow-sm" style={{ borderRadius: '16px' }}>
        <div className="card-body p-3 p-md-4">
          <div className="d-flex flex-wrap gap-2 mb-3 pb-2 border-bottom">
            {tabs.map((tab) => {
              const active = (filters.status || 'all') === tab.key;
              return (
                <button
                  key={tab.key}
                  type="button"
                  onClick={() => applyFilters({ status: tab.key })}
                  className={`btn btn-sm d-inline-flex align-items-center gap-2 ${
                    active ? 'btn-dark text-white' : 'btn-light text-dark border'
                  }`}
                  style={{ borderRadius: '999px' }}
                >
                  <span>{tab.label}</span>
                  <span className={`badge rounded-pill ${active ? 'bg-white text-dark' : 'bg-secondary-subtle text-secondary'}`}>
                    {tab.count}
                  </span>
                </button>
              );
            })}
          </div>

          <form
            className="row g-2 align-items-end mb-3"
            onSubmit={(e) => {
              e.preventDefault();
              applyFilters();
            }}
          >
            <div className="col-12 col-md-6 col-xl-4">
              <label className="form-label small fw-semibold text-muted mb-1">Search Candidate</label>
              <input
                type="text"
                className="form-control form-control-sm"
                placeholder="Name, App No, phone, position, reg no..."
                value={search}
                onChange={(e) => setSearch(e.target.value)}
              />
            </div>

            <div className="col-6 col-md-3 col-xl-3">
              <label className="form-label small fw-semibold text-muted mb-1">Department</label>
              <select className="form-select form-select-sm" value={department} onChange={(e) => setDepartment(e.target.value)}>
                <option value="">All Departments</option>
                {departments.map((d) => (
                  <option key={d} value={d}>
                    {d}
                  </option>
                ))}
              </select>
            </div>

            <div className="col-6 col-md-3 col-xl-3">
              <label className="form-label small fw-semibold text-muted mb-1">Medical Fitness</label>
              <select className="form-select form-select-sm" value={fitnessStatus} onChange={(e) => setFitnessStatus(e.target.value)}>
                <option value="">All Statuses</option>
                {Object.entries(options.fitness_statuses).map(([key, label]) => (
                  <option key={key} value={key}>
                    {label}
                  </option>
                ))}
              </select>
            </div>

            <div className="col-12 col-md-4 col-xl-2">
              <label className="form-label small fw-semibold text-muted mb-1">Employment Type</label>
              <select className="form-select form-select-sm" value={employmentType} onChange={(e) => setEmploymentType(e.target.value)}>
                <option value="">All Types</option>
                {Object.entries(options.employment_types).map(([key, label]) => (
                  <option key={key} value={key}>
                    {label}
                  </option>
                ))}
              </select>
            </div>

            <div className="col-6 col-md-4 col-xl-3">
              <label className="form-label small fw-semibold text-muted mb-1">From Date</label>
              <input type="date" className="form-control form-control-sm" value={fromDate} onChange={(e) => setFromDate(e.target.value)} />
            </div>

            <div className="col-6 col-md-4 col-xl-3">
              <label className="form-label small fw-semibold text-muted mb-1">To Date</label>
              <input type="date" className="form-control form-control-sm" value={toDate} onChange={(e) => setToDate(e.target.value)} />
            </div>

            <div className="col-12 col-xl-6 d-flex justify-content-xl-end gap-2">
              <button type="submit" className="btn btn-sm btn-primary px-3 flex-grow-1 flex-xl-grow-0">
                <i className="bi bi-funnel me-1"></i> Apply Filters
              </button>
              <button type="button" onClick={resetFilters} className="btn btn-sm btn-outline-secondary px-3">
                <i className="bi bi-arrow-counterclockwise me-1"></i> Reset
              </button>
            </div>
          </form>

          {applications.data.length === 0 ? (
            <div className="text-center py-5 border rounded-3 bg-light-subtle">
              <i className="bi bi-person-vcard fs-1 text-muted d-block mb-2"></i>
              <h5 className="fw-semibold text-dark mb-1">No recruitment applications found</h5>
              <p className="text-muted small mb-3">
                Adjust your filters or add a new candidate application to begin screening, selection, medical fitness, and appointment tracking.
              </p>
              {permissions.can_manage && (
                <Link href="/recruitment/create" className="btn btn-dark btn-sm">
                  <i className="bi bi-plus-lg me-1"></i> Add First Application
                </Link>
              )}
            </div>
          ) : (
            <>
              {/* Desktop / Tablet Table */}
              <div className="d-none d-md-block table-responsive">
                <table className="table table-hover align-middle mb-0">
                  <thead className="table-light">
                    <tr className="small text-uppercase text-muted" style={{ fontSize: '11px', letterSpacing: '0.03em' }}>
                      <th style={{ width: '22%' }}>Candidate &amp; Ref</th>
                      <th style={{ width: '16%' }}>Role &amp; Dept</th>
                      <th style={{ width: '16%' }}>Credentials</th>
                      <th style={{ width: '15%' }}>Stage &amp; Score</th>
                      <th style={{ width: '12%' }}>Fitness</th>
                      <th style={{ width: '10%' }}>Dates</th>
                      <th style={{ width: '9%' }} className="text-end">Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    {applications.data.map((app) => (
                      <tr key={app.id}>
                        <td>
                          <Link href={`/recruitment/${app.id}`} className="fw-bold text-dark text-decoration-none d-block" style={{ fontSize: '13.5px', lineHeight: 1.25 }}>
                            {app.full_name}
                          </Link>
                          <div className="text-muted mt-1" style={{ fontSize: '11.5px', lineHeight: 1.3 }}>
                            <span className="font-monospace text-primary">{app.application_no}</span>
                            <br />
                            {app.phone}
                          </div>
                          {app.employee_code && (
                            <span className="badge bg-success-subtle text-success border border-success-subtle mt-1" style={{ fontSize: '10px' }}>
                              Emp: {app.employee_code}
                            </span>
                          )}
                        </td>

                        <td>
                          <div className="fw-semibold text-dark" style={{ fontSize: '13px', lineHeight: 1.25 }}>{app.position_applied}</div>
                          <div className="text-muted mt-1" style={{ fontSize: '11.5px', lineHeight: 1.3 }}>
                            {app.department} &bull; {app.employment_type_label}
                          </div>
                        </td>

                        <td style={{ fontSize: '12px', lineHeight: 1.35 }}>
                          <div className="text-dark">{app.qualification || '—'}</div>
                          <div className="text-muted">
                            {app.experience_years !== null && app.experience_years !== undefined
                              ? `${app.experience_years} yr(s) exp`
                              : 'Exp: —'}
                          </div>
                          {app.registration_no && (
                            <div className="text-muted font-monospace" style={{ fontSize: '11px' }}>Reg: {app.registration_no}</div>
                          )}
                        </td>

                        <td>
                          <span className={`badge ${statusBadgeClass(app.status)}`} style={{ fontSize: '10.5px', whiteSpace: 'normal', textAlign: 'left' }}>
                            {app.status_label}
                          </span>
                          <div className="mt-1 small">
                            {app.total_score !== null && app.total_score !== undefined ? (
                              <span className="fw-bold text-dark">{app.total_score}/40</span>
                            ) : (
                              <span className="text-muted">—</span>
                            )}
                          </div>
                        </td>

                        <td>
                          <span className={`badge ${fitnessBadgeClass(app.fitness_status)}`} style={{ fontSize: '10.5px', whiteSpace: 'normal', textAlign: 'left' }}>
                            {app.fitness_status_label}
                          </span>
                        </td>

                        <td className="text-muted" style={{ fontSize: '11.5px', lineHeight: 1.4 }}>
                          <div>App: {app.application_date ? formatDate(app.application_date) : '—'}</div>
                          {app.actual_joining_date ? (
                            <div className="text-success fw-semibold">Joined: {formatDate(app.actual_joining_date)}</div>
                          ) : app.expected_joining_date ? (
                            <div>DOJ: {formatDate(app.expected_joining_date)}</div>
                          ) : app.interview_at ? (
                            <div>Int: {formatDate(app.interview_at.slice(0, 10))}</div>
                          ) : null}
                        </td>

                        <td className="text-end">
                          <div className="d-inline-flex flex-column flex-xxl-row gap-1 align-items-end">
                            <Link href={`/recruitment/${app.id}`} className="btn btn-sm btn-outline-primary text-nowrap px-2 py-1" style={{ fontSize: '12px' }}>
                              <i className="bi bi-folder2-open me-1"></i>Open
                            </Link>
                            <a
                              href={`/recruitment/${app.id}/pdf/dossier?inline=1`}
                              target="_blank"
                              rel="noreferrer"
                              className="btn btn-sm btn-outline-secondary px-2 py-1"
                              style={{ fontSize: '12px' }}
                              title="Open Complete Recruitment Dossier PDF"
                            >
                              <i className="bi bi-file-earmark-pdf"></i>
                            </a>
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>

              {/* Mobile Stacked Cards */}
              <div className="d-md-none d-flex flex-column gap-3">
                {applications.data.map((app) => (
                  <div key={app.id} className="border rounded-3 p-3 bg-white shadow-sm">
                    <div className="d-flex justify-content-between align-items-start gap-2 mb-2">
                      <div className="min-w-0">
                        <Link href={`/recruitment/${app.id}`} className="fw-bold text-dark text-decoration-none d-block">
                          {app.full_name}
                        </Link>
                        <div className="small text-muted">
                          <span className="font-monospace text-primary">{app.application_no}</span> &bull; {app.phone}
                        </div>
                      </div>
                      {app.total_score !== null && app.total_score !== undefined && (
                        <span className="badge bg-light text-dark border flex-shrink-0">{app.total_score}/40</span>
                      )}
                    </div>

                    <div className="small mb-2">
                      <span className="fw-semibold text-dark">{app.position_applied}</span>
                      <span className="text-muted"> &bull; {app.department} ({app.employment_type_label})</span>
                    </div>

                    <div className="small text-muted mb-2">
                      {app.qualification || '—'}
                      {app.experience_years !== null && app.experience_years !== undefined ? ` • ${app.experience_years} yr(s) exp` : ''}
                      {app.registration_no ? ` • Reg: ${app.registration_no}` : ''}
                    </div>

                    <div className="d-flex flex-wrap gap-1 mb-2">
                      <span className={`badge ${statusBadgeClass(app.status)}`} style={{ fontSize: '10.5px' }}>
                        {app.status_label}
                      </span>
                      <span className={`badge ${fitnessBadgeClass(app.fitness_status)}`} style={{ fontSize: '10.5px' }}>
                        {app.fitness_status_label}
                      </span>
                      {app.employee_code && (
                        <span className="badge bg-success-subtle text-success border border-success-subtle" style={{ fontSize: '10.5px' }}>
                          Emp: {app.employee_code}
                        </span>
                      )}
                    </div>

                    <div className="small text-muted mb-3">
                      Applied: {app.application_date ? formatDate(app.application_date) : '—'}
                      {app.actual_joining_date ? (
                        <span className="text-success fw-semibold"> &bull; Joined: {formatDate(app.actual_joining_date)}</span>
                      ) : app.expected_joining_date ? (
                        <span> &bull; DOJ: {formatDate(app.expected_joining_date)}</span>
                      ) : app.interview_at ? (
                        <span> &bull; Int: {formatDate(app.interview_at.slice(0, 10))}</span>
                      ) : null}
                    </div>

                    <div className="d-flex gap-2">
                      <Link href={`/recruitment/${app.id}`} className="btn btn-sm btn-outline-primary flex-grow-1">
                        <i className="bi bi-folder2-open me-1"></i> Open Profile
                      </Link>
                      <a
                        href={`/recruitment/${app.id}/pdf/dossier?inline=1`}
                        target="_blank"
                        rel="noreferrer"
                        className="btn btn-sm btn-outline-secondary"
                        title="Open Complete Recruitment Dossier PDF"
                      >
                        <i className="bi bi-file-earmark-pdf me-1"></i> PDF
                      </a>
                    </div>
                  </div>
                ))}
              </div>
            </>
          )}

          {applications.links && applications.links.length > 3 && (
            <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 pt-2 border-top">
              <div className="small text-muted">
                Showing {applications.from ?? 0}–{applications.to ?? 0} of {applications.total} application(s)
              </div>
              <Pagination links={applications.links} />
            </div>
          )}
        </div>
      </div>
    </AppLayout>
  );
}
