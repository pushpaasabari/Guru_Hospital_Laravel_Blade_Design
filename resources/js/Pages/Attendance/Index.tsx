import React, { useEffect, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import { formatDate } from '../../utils/dateFormatter';

interface DailyRow {
  member_id: number;
  user_id?: number | null;
  clinical_staff_id?: number | null;
  name: string;
  role_label: string;
  department: string;
  phone?: string | null;
  default_shift: string;
  is_active: boolean;
  attendance_id?: number | null;
  status: string;
  shift: string;
  check_in_time: string;
  check_out_time: string;
  notes: string;
  marked_by_name?: string | null;
}

interface MonthlyRow {
  member_id: number;
  name: string;
  role_label: string;
  department: string;
  month: string;
  days: Record<string, string | null>;
  totals: {
    present: number;
    night_duty: number;
    half_day: number;
    leave: number;
    absent: number;
  };
}

interface Props {
  canManageAttendance: boolean;
  selectedDate: string;
  selectedMonth: string;
  daysInMonth: number;
  viewMode: 'daily' | 'monthly';
  filters: {
    search: string;
    department: string;
  };
  departments: string[];
  summary: {
    total_staff: number;
    present: number;
    night_duty: number;
    half_day: number;
    leave: number;
    absent: number;
    unmarked: number;
  };
  dailyRows: DailyRow[];
  monthlyRows: MonthlyRow[];
}

const STATUS_OPTIONS = [
  { value: 'present', label: 'Present', short: 'P', badgeClass: 'bg-success-subtle text-success border-success-subtle' },
  { value: 'on_duty', label: 'On Duty', short: 'OD', badgeClass: 'bg-info-subtle text-info-emphasis border-info-subtle' },
  { value: 'night_duty', label: 'Night Duty', short: 'ND', badgeClass: 'bg-primary-subtle text-primary border-primary-subtle' },
  { value: 'half_day', label: 'Half Day', short: 'HD', badgeClass: 'bg-warning-subtle text-warning-emphasis border-warning-subtle' },
  { value: 'leave', label: 'On Leave', short: 'L', badgeClass: 'bg-secondary-subtle text-secondary border-secondary-subtle' },
  { value: 'absent', label: 'Absent', short: 'A', badgeClass: 'bg-danger-subtle text-danger border-danger-subtle' },
] as const;

const SHIFT_OPTIONS = ['General', 'Morning', 'Evening', 'Night'];

const statusMeta = (status: string) =>
  STATUS_OPTIONS.find((s) => s.value === status) ?? {
    value: 'unmarked',
    label: 'Unmarked',
    short: '—',
    badgeClass: 'bg-light text-muted border',
  };

export default function Index({
  canManageAttendance,
  selectedDate,
  selectedMonth,
  daysInMonth,
  viewMode,
  filters,
  departments,
  summary,
  dailyRows,
  monthlyRows,
}: Props) {
  const [dateInput, setDateInput] = useState(selectedDate);
  const [monthInput, setMonthInput] = useState(selectedMonth);
  const [searchInput, setSearchInput] = useState(filters.search || '');
  const [departmentInput, setDepartmentInput] = useState(filters.department || '');

  const [draftEntries, setDraftEntries] = useState<
    Record<
      number,
      {
        status: string;
        shift: string;
        check_in_time: string;
        check_out_time: string;
        notes: string;
      }
    >
  >({});

  const [savingBulk, setSavingBulk] = useState(false);
  const [showAddModal, setShowAddModal] = useState(false);
  const [editingMember, setEditingMember] = useState<DailyRow | null>(null);

  useEffect(() => {
    setDateInput(selectedDate);
    setMonthInput(selectedMonth);
    setSearchInput(filters.search || '');
    setDepartmentInput(filters.department || '');

    const map: Record<number, any> = {};
    for (const row of dailyRows) {
      map[row.member_id] = {
        status: row.status === 'unmarked' ? 'present' : row.status,
        shift: row.shift || row.default_shift || 'General',
        check_in_time: row.check_in_time || '',
        check_out_time: row.check_out_time || '',
        notes: row.notes || '',
      };
    }
    setDraftEntries(map);
  }, [selectedDate, selectedMonth, filters.search, filters.department, dailyRows]);

  const memberForm = useForm({
    name: '',
    role_label: '',
    department: '',
    phone: '',
    default_shift: 'General',
  });

  const navigateWithParams = (overrides: Record<string, string>) => {
    router.get(
      '/attendance',
      {
        date: overrides.date ?? dateInput,
        month: overrides.month ?? monthInput,
        view: overrides.view ?? viewMode,
        search: overrides.search ?? searchInput,
        department: overrides.department ?? departmentInput,
      },
      { preserveState: false, preserveScroll: true }
    );
  };

  const handleFieldChange = (
    memberId: number,
    field: 'status' | 'shift' | 'check_in_time' | 'check_out_time' | 'notes',
    value: string
  ) => {
    setDraftEntries((prev) => ({
      ...prev,
      [memberId]: {
        ...(prev[memberId] ?? {
          status: 'present',
          shift: 'General',
          check_in_time: '',
          check_out_time: '',
          notes: '',
        }),
        [field]: value,
      },
    }));
  };

  const handleSaveSingle = (row: DailyRow) => {
    const entry = draftEntries[row.member_id];
    if (!entry) return;
    router.post(
      '/attendance/mark',
      {
        staff_member_id: row.member_id,
        attendance_date: selectedDate,
        ...entry,
      },
      { preserveScroll: true }
    );
  };

  const handleMarkAllPresentAndSave = (onlyApplyToDraft = false) => {
    const activeIds = dailyRows.filter((r) => r.is_active).map((r) => r.member_id);
    if (onlyApplyToDraft) {
      setDraftEntries((prev) => {
        const next = { ...prev };
        for (const id of activeIds) {
          next[id] = { ...(next[id] ?? { shift: 'General', check_in_time: '', check_out_time: '', notes: '' }), status: 'present' };
        }
        return next;
      });
      return;
    }

    const entries = activeIds.map((id) => ({
      staff_member_id: id,
      ...(draftEntries[id] ?? {
        status: 'present',
        shift: 'General',
        check_in_time: '',
        check_out_time: '',
        notes: '',
      }),
    }));

    setSavingBulk(true);
    router.post(
      '/attendance/bulk',
      {
        attendance_date: selectedDate,
        entries,
      },
      {
        preserveScroll: true,
        onFinish: () => setSavingBulk(false),
      }
    );
  };

  const openAddMemberModal = () => {
    memberForm.clearErrors();
    memberForm.setData({
      name: '',
      role_label: '',
      department: '',
      phone: '',
      default_shift: 'General',
    });
    setEditingMember(null);
    setShowAddModal(true);
  };

  const openEditMemberModal = (row: DailyRow) => {
    memberForm.clearErrors();
    memberForm.setData({
      name: row.name,
      role_label: row.role_label || '',
      department: row.department || '',
      phone: row.phone || '',
      default_shift: row.default_shift || 'General',
    });
    setEditingMember(row);
    setShowAddModal(true);
  };

  const submitMemberModal = (e: React.FormEvent) => {
    e.preventDefault();
    if (editingMember) {
      memberForm.put(`/attendance/members/${editingMember.member_id}`, {
        preserveScroll: true,
        onSuccess: () => setShowAddModal(false),
      });
    } else {
      memberForm.post('/attendance/members', {
        preserveScroll: true,
        onSuccess: () => setShowAddModal(false),
      });
    }
  };

  const handleToggleMember = (row: DailyRow) => {
    const actionLabel = row.is_active ? 'deactivate' : 'activate';
    if (confirm(`Are you sure you want to ${actionLabel} ${row.name} in the attendance roster?`)) {
      router.patch(`/attendance/members/${row.member_id}/toggle`, {}, { preserveScroll: true });
    }
  };

  const dayColumns = Array.from({ length: daysInMonth }, (_, i) => i + 1);

  const exportUrl =
    viewMode === 'monthly'
      ? `/attendance/export?scope=monthly&month=${encodeURIComponent(selectedMonth)}`
      : `/attendance/export?scope=daily&date=${encodeURIComponent(selectedDate)}`;

  return (
    <AppLayout>
      <Head title="Daily Staff Attendance — Guru Hospital" />

      {/* Page Header */}
      <div className="d-flex flex-column flex-xl-row justify-content-between align-items-xl-center gap-3 mb-3">
        <div>
          <h1 className="h3 fw-bold mb-1 text-dark" style={{ letterSpacing: '-0.02em' }}>
            <i className="bi bi-calendar2-check text-primary me-2"></i>
            Daily Staff Attendance
          </h1>
          <p className="text-muted mb-0" style={{ fontSize: '13.5px' }}>
            {canManageAttendance
              ? 'Record daily attendance, shifts, check-in/out timings, and monthly summaries across clinical & hospital staff.'
              : 'Read-only view of your personal daily & monthly hospital attendance records.'}
          </p>
        </div>

        <div className="d-flex flex-wrap gap-2 flex-shrink-0">
          <a href={exportUrl} className="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1">
            <i className="bi bi-download"></i>
            <span>Export CSV</span>
          </a>
          {canManageAttendance && (
            <>
              <button
                type="button"
                onClick={openAddMemberModal}
                className="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1"
              >
                <i className="bi bi-person-plus"></i>
                <span>Add Staff Member</span>
              </button>
              {viewMode === 'daily' && dailyRows.some((r) => r.is_active) && (
                <button
                  type="button"
                  onClick={() => handleMarkAllPresentAndSave(false)}
                  disabled={savingBulk}
                  className="btn btn-sm btn-primary d-inline-flex align-items-center gap-1"
                >
                  <i className="bi bi-check2-all"></i>
                  <span>{savingBulk ? 'Saving Register...' : 'Save Day Attendance'}</span>
                </button>
              )}
            </>
          )}
        </div>
      </div>

      {/* KPI Summary Cards */}
      <div className="row g-2 g-md-3 mb-3">
        <div className="col-6 col-md-4 col-xl-2">
          <div className="fg-kpi-card h-100">
            <div className="text-muted small fw-semibold text-uppercase" style={{ fontSize: '10.5px' }}>
              Active Staff
            </div>
            <div className="h4 fw-bold text-dark mb-0 mt-1">{summary.total_staff}</div>
          </div>
        </div>
        <div className="col-6 col-md-4 col-xl-2">
          <div className="fg-kpi-card h-100">
            <div className="text-muted small fw-semibold text-uppercase" style={{ fontSize: '10.5px' }}>
              Present / Duty
            </div>
            <div className="h4 fw-bold text-success mb-0 mt-1">{summary.present}</div>
          </div>
        </div>
        <div className="col-6 col-md-4 col-xl-2">
          <div className="fg-kpi-card h-100">
            <div className="text-muted small fw-semibold text-uppercase" style={{ fontSize: '10.5px' }}>
              Night Duty
            </div>
            <div className="h4 fw-bold text-primary mb-0 mt-1">{summary.night_duty}</div>
          </div>
        </div>
        <div className="col-6 col-md-4 col-xl-2">
          <div className="fg-kpi-card h-100">
            <div className="text-muted small fw-semibold text-uppercase" style={{ fontSize: '10.5px' }}>
              Half Day
            </div>
            <div className="h4 fw-bold text-warning-emphasis mb-0 mt-1">{summary.half_day}</div>
          </div>
        </div>
        <div className="col-6 col-md-4 col-xl-2">
          <div className="fg-kpi-card h-100">
            <div className="text-muted small fw-semibold text-uppercase" style={{ fontSize: '10.5px' }}>
              Leave / Absent
            </div>
            <div className="h4 fw-bold text-danger mb-0 mt-1">{summary.leave + summary.absent}</div>
          </div>
        </div>
        <div className="col-6 col-md-4 col-xl-2">
          <div className="fg-kpi-card h-100">
            <div className="text-muted small fw-semibold text-uppercase" style={{ fontSize: '10.5px' }}>
              Unmarked
            </div>
            <div className="h4 fw-bold text-secondary mb-0 mt-1">{summary.unmarked}</div>
          </div>
        </div>
      </div>

      {/* Controls & View Toggle Bar */}
      <div className="card border-0 shadow-sm mb-3">
        <div className="card-body">
          <div className="row g-2 align-items-end">
            <div className="col-12 col-md-auto">
              <label className="form-label small fw-semibold mb-1">View Mode</label>
              <div className="btn-group btn-group-sm d-flex" role="group">
                <button
                  type="button"
                  onClick={() => navigateWithParams({ view: 'daily' })}
                  className={`btn ${viewMode === 'daily' ? 'btn-primary' : 'btn-outline-secondary'}`}
                >
                  <i className="bi bi-calendar-day me-1"></i> Daily Register
                </button>
                <button
                  type="button"
                  onClick={() => navigateWithParams({ view: 'monthly' })}
                  className={`btn ${viewMode === 'monthly' ? 'btn-primary' : 'btn-outline-secondary'}`}
                >
                  <i className="bi bi-calendar3 me-1"></i> Monthly Sheet
                </button>
              </div>
            </div>

            {viewMode === 'daily' ? (
              <div className="col-6 col-md-2">
                <label className="form-label small fw-semibold mb-1">Attendance Date</label>
                <input
                  type="date"
                  className="form-control form-control-sm"
                  value={dateInput}
                  onChange={(e) => {
                    const nextDate = e.target.value;
                    setDateInput(nextDate);
                    if (nextDate) {
                      navigateWithParams({ date: nextDate, month: nextDate.slice(0, 7), view: 'daily' });
                    }
                  }}
                />
              </div>
            ) : (
              <div className="col-6 col-md-2">
                <label className="form-label small fw-semibold mb-1">Month</label>
                <input
                  type="month"
                  className="form-control form-control-sm"
                  value={monthInput}
                  onChange={(e) => {
                    const nextMonth = e.target.value;
                    setMonthInput(nextMonth);
                    if (nextMonth) {
                      navigateWithParams({ month: nextMonth, view: 'monthly' });
                    }
                  }}
                />
              </div>
            )}

            <div className="col-6 col-md-3">
              <label className="form-label small fw-semibold mb-1">Department</label>
              <select
                className="form-select form-select-sm"
                value={departmentInput}
                onChange={(e) => {
                  const dept = e.target.value;
                  setDepartmentInput(dept);
                  navigateWithParams({ department: dept });
                }}
              >
                <option value="">All Departments</option>
                {departments.map((d) => (
                  <option key={d} value={d}>
                    {d}
                  </option>
                ))}
              </select>
            </div>

            <div className="col-12 col-md">
              <label className="form-label small fw-semibold mb-1">Search Staff</label>
              <form
                className="d-flex gap-2"
                onSubmit={(e) => {
                  e.preventDefault();
                  navigateWithParams({ search: searchInput });
                }}
              >
                <input
                  type="text"
                  className="form-control form-control-sm"
                  placeholder="Search name, role, or department..."
                  value={searchInput}
                  onChange={(e) => setSearchInput(e.target.value)}
                />
                <button type="submit" className="btn btn-sm btn-outline-primary">
                  Filter
                </button>
              </form>
            </div>

            {canManageAttendance && viewMode === 'daily' && dailyRows.some((r) => r.is_active) && (
              <div className="col-12 col-xl-auto d-flex flex-wrap gap-2">
                <button
                  type="button"
                  onClick={() => handleMarkAllPresentAndSave(true)}
                  className="btn btn-sm btn-outline-success"
                  title="Pre-fill all active staff rows as Present before clicking Save"
                >
                  <i className="bi bi-check-square me-1"></i> Set All Present
                </button>
              </div>
            )}
          </div>
        </div>
      </div>

      {/* Main Content */}
      {viewMode === 'daily' ? (
        <div className="card border-0 shadow-sm">
          <div className="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div className="fw-bold text-dark">
              Attendance Sheet &mdash; {formatDate(selectedDate)}
            </div>
            <span className="badge bg-light text-secondary border">
              {dailyRows.length} {dailyRows.length === 1 ? 'member' : 'members'}
            </span>
          </div>

          {dailyRows.length === 0 ? (
            <div className="card-body text-center py-5 text-muted">
              <i className="bi bi-people fs-1 d-block mb-2"></i>
              No staff members matched your filter criteria.
            </div>
          ) : (
            <>
              {/* Desktop Daily Table (>= lg) */}
              <div className="table-responsive d-none d-lg-block">
                <table className="table table-hover align-middle mb-0" style={{ fontSize: '13px' }}>
                  <thead className="table-light text-muted small text-uppercase">
                    <tr>
                      <th style={{ minWidth: '170px' }}>Staff Name &amp; Role</th>
                      <th style={{ minWidth: '110px' }}>Department</th>
                      <th style={{ minWidth: '122px' }}>Status</th>
                      <th style={{ minWidth: '108px' }}>Shift</th>
                      <th style={{ minWidth: '106px' }}>Check In</th>
                      <th style={{ minWidth: '106px' }}>Check Out</th>
                      <th style={{ minWidth: '115px' }}>Notes</th>
                      {canManageAttendance && <th style={{ minWidth: '108px' }} className="text-end">Actions</th>}
                    </tr>
                  </thead>
                  <tbody>
                    {dailyRows.map((row) => {
                      const draft = draftEntries[row.member_id] ?? {
                        status: 'present',
                        shift: row.default_shift || 'General',
                        check_in_time: '',
                        check_out_time: '',
                        notes: '',
                      };
                      const meta = statusMeta(row.status);

                      return (
                        <tr key={row.member_id} className={!row.is_active ? 'opacity-50' : ''}>
                          <td>
                            <div className="fw-bold text-dark">{row.name}</div>
                            <div className="small text-muted">
                              {row.role_label}
                              {row.marked_by_name && row.status !== 'unmarked' && (
                                <span className="ms-2 text-secondary">&bull; Marked by {row.marked_by_name}</span>
                              )}
                            </div>
                          </td>
                          <td>
                            <span className="small">{row.department}</span>
                          </td>
                          <td>
                            {canManageAttendance && row.is_active ? (
                              <select
                                className="form-select form-select-sm"
                                value={draft.status}
                                onChange={(e) => handleFieldChange(row.member_id, 'status', e.target.value)}
                              >
                                {STATUS_OPTIONS.map((opt) => (
                                  <option key={opt.value} value={opt.value}>
                                    {opt.label}
                                  </option>
                                ))}
                              </select>
                            ) : (
                              <span className={`badge border ${meta.badgeClass}`}>{meta.label}</span>
                            )}
                          </td>
                          <td>
                            {canManageAttendance && row.is_active ? (
                              <select
                                className="form-select form-select-sm"
                                style={{ minWidth: '108px' }}
                                value={draft.shift}
                                onChange={(e) => handleFieldChange(row.member_id, 'shift', e.target.value)}
                              >
                                {SHIFT_OPTIONS.map((sh) => (
                                  <option key={sh} value={sh}>
                                    {sh}
                                  </option>
                                ))}
                              </select>
                            ) : (
                              <span className="small">{row.shift}</span>
                            )}
                          </td>
                          <td>
                            {canManageAttendance && row.is_active ? (
                              <input
                                type="time"
                                className="form-control form-control-sm"
                                value={draft.check_in_time}
                                onChange={(e) => handleFieldChange(row.member_id, 'check_in_time', e.target.value)}
                              />
                            ) : (
                              <span className="small font-monospace">{row.check_in_time || '—'}</span>
                            )}
                          </td>
                          <td>
                            {canManageAttendance && row.is_active ? (
                              <input
                                type="time"
                                className="form-control form-control-sm"
                                value={draft.check_out_time}
                                onChange={(e) => handleFieldChange(row.member_id, 'check_out_time', e.target.value)}
                              />
                            ) : (
                              <span className="small font-monospace">{row.check_out_time || '—'}</span>
                            )}
                          </td>
                          <td>
                            {canManageAttendance && row.is_active ? (
                              <input
                                type="text"
                                className="form-control form-control-sm"
                                placeholder="Remarks..."
                                value={draft.notes}
                                onChange={(e) => handleFieldChange(row.member_id, 'notes', e.target.value)}
                              />
                            ) : (
                              <span className="small text-muted">{row.notes || '—'}</span>
                            )}
                          </td>
                          {canManageAttendance && (
                            <td className="text-end" style={{ whiteSpace: 'nowrap' }}>
                              <div className="d-inline-flex gap-1">
                                {row.is_active && (
                                  <button
                                    type="button"
                                    onClick={() => handleSaveSingle(row)}
                                    className="btn btn-sm btn-outline-success"
                                    title="Save this staff row"
                                  >
                                    <i className="bi bi-check-lg"></i>
                                  </button>
                                )}
                                <button
                                  type="button"
                                  onClick={() => openEditMemberModal(row)}
                                  className="btn btn-sm btn-outline-secondary"
                                  title="Edit staff profile"
                                >
                                  <i className="bi bi-pencil"></i>
                                </button>
                                <button
                                  type="button"
                                  onClick={() => handleToggleMember(row)}
                                  className={`btn btn-sm ${row.is_active ? 'btn-outline-danger' : 'btn-outline-success'}`}
                                  title={row.is_active ? 'Deactivate from roster' : 'Reactivate'}
                                >
                                  <i className={`bi ${row.is_active ? 'bi-person-x' : 'bi-person-check'}`}></i>
                                </button>
                              </div>
                            </td>
                          )}
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>

              {/* Mobile / Tablet Responsive Cards (< lg) */}
              <div className="d-lg-none p-2 p-md-3">
                <div className="row row-cols-1 row-cols-md-2 g-2">
                  {dailyRows.map((row) => {
                    const draft = draftEntries[row.member_id] ?? {
                      status: 'present',
                      shift: row.default_shift || 'General',
                      check_in_time: '',
                      check_out_time: '',
                      notes: '',
                    };
                    const meta = statusMeta(row.status);

                    return (
                      <div key={row.member_id} className="col">
                        <div className={`border rounded-3 p-3 bg-white h-100 ${!row.is_active ? 'opacity-50' : ''}`}>
                          <div className="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <div className="min-w-0">
                              <div className="fw-bold text-dark text-truncate">{row.name}</div>
                              <div className="small text-muted">
                                {row.role_label} &bull; {row.department}
                              </div>
                            </div>
                            <span className={`badge border ${meta.badgeClass}`}>{meta.label}</span>
                          </div>

                          {canManageAttendance && row.is_active ? (
                            <div className="row g-2">
                              <div className="col-6">
                                <label className="form-label small mb-0 text-muted">Status</label>
                                <select
                                  className="form-select form-select-sm"
                                  value={draft.status}
                                  onChange={(e) => handleFieldChange(row.member_id, 'status', e.target.value)}
                                >
                                  {STATUS_OPTIONS.map((opt) => (
                                    <option key={opt.value} value={opt.value}>
                                      {opt.label}
                                    </option>
                                  ))}
                                </select>
                              </div>
                              <div className="col-6">
                                <label className="form-label small mb-0 text-muted">Shift</label>
                                <select
                                  className="form-select form-select-sm"
                                  value={draft.shift}
                                  onChange={(e) => handleFieldChange(row.member_id, 'shift', e.target.value)}
                                >
                                  {SHIFT_OPTIONS.map((sh) => (
                                    <option key={sh} value={sh}>
                                      {sh}
                                    </option>
                                  ))}
                                </select>
                              </div>
                              <div className="col-6">
                                <label className="form-label small mb-0 text-muted">Check In</label>
                                <input
                                  type="time"
                                  className="form-control form-control-sm"
                                  value={draft.check_in_time}
                                  onChange={(e) => handleFieldChange(row.member_id, 'check_in_time', e.target.value)}
                                />
                              </div>
                              <div className="col-6">
                                <label className="form-label small mb-0 text-muted">Check Out</label>
                                <input
                                  type="time"
                                  className="form-control form-control-sm"
                                  value={draft.check_out_time}
                                  onChange={(e) => handleFieldChange(row.member_id, 'check_out_time', e.target.value)}
                                />
                              </div>
                              <div className="col-12">
                                <input
                                  type="text"
                                  className="form-control form-control-sm"
                                  placeholder="Remarks / Notes..."
                                  value={draft.notes}
                                  onChange={(e) => handleFieldChange(row.member_id, 'notes', e.target.value)}
                                />
                              </div>
                              <div className="col-12 d-flex gap-2 pt-1">
                                <button
                                  type="button"
                                  onClick={() => handleSaveSingle(row)}
                                  className="btn btn-sm btn-primary flex-grow-1"
                                >
                                  Save Row
                                </button>
                                <button
                                  type="button"
                                  onClick={() => openEditMemberModal(row)}
                                  className="btn btn-sm btn-outline-secondary"
                                >
                                  Edit
                                </button>
                              </div>
                            </div>
                          ) : (
                            <div className="small text-muted">
                              <div>Shift: <strong className="text-dark">{row.shift}</strong></div>
                              <div>In: {row.check_in_time || '—'} &bull; Out: {row.check_out_time || '—'}</div>
                              {row.notes && <div className="mt-1">Note: {row.notes}</div>}
                            </div>
                          )}
                        </div>
                      </div>
                    );
                  })}
                </div>
              </div>
            </>
          )}
        </div>
      ) : (
        /* Monthly Attendance Sheet Grid */
        <div className="card border-0 shadow-sm">
          <div className="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div className="fw-bold text-dark">Monthly Attendance Sheet &mdash; {selectedMonth}</div>
            <div className="d-flex flex-wrap gap-1 small">
              {STATUS_OPTIONS.map((opt) => (
                <span key={opt.value} className={`badge border ${opt.badgeClass}`}>
                  {opt.short} = {opt.label}
                </span>
              ))}
            </div>
          </div>

          <div className="table-responsive">
            <table className="table table-bordered table-sm align-middle mb-0" style={{ fontSize: '12px' }}>
              <thead className="table-light text-center">
                <tr>
                  <th className="text-start" style={{ minWidth: '170px', position: 'sticky', left: 0, background: '#f8fafc', zIndex: 2 }}>
                    Staff Member
                  </th>
                  {dayColumns.map((day) => (
                    <th key={day} style={{ minWidth: '30px' }}>
                      {day}
                    </th>
                  ))}
                  <th className="text-success">P</th>
                  <th className="text-primary">ND</th>
                  <th className="text-warning-emphasis">HD</th>
                  <th className="text-secondary">L</th>
                  <th className="text-danger">A</th>
                </tr>
              </thead>
              <tbody>
                {monthlyRows.map((mRow) => (
                  <tr key={mRow.member_id}>
                    <td style={{ position: 'sticky', left: 0, background: '#ffffff', zIndex: 1 }}>
                      <div className="fw-semibold text-dark">{mRow.name}</div>
                      <div className="text-muted" style={{ fontSize: '10.5px' }}>
                        {mRow.department}
                      </div>
                    </td>
                    {dayColumns.map((day) => {
                      const st = mRow.days[String(day)];
                      const meta = st ? statusMeta(st) : null;
                      return (
                        <td key={day} className="text-center p-1">
                          {meta ? (
                            <span
                              className={`badge border px-1 py-1 ${meta.badgeClass}`}
                              style={{ fontSize: '10px' }}
                              title={`${mRow.name}: ${meta.label}`}
                            >
                              {meta.short}
                            </span>
                          ) : (
                            <span className="text-muted">—</span>
                          )}
                        </td>
                      );
                    })}
                    <td className="text-center fw-bold text-success">{mRow.totals.present}</td>
                    <td className="text-center fw-bold text-primary">{mRow.totals.night_duty}</td>
                    <td className="text-center fw-bold text-warning-emphasis">{mRow.totals.half_day}</td>
                    <td className="text-center fw-bold text-secondary">{mRow.totals.leave}</td>
                    <td className="text-center fw-bold text-danger">{mRow.totals.absent}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* Add / Edit Staff Roster Member Modal */}
      {showAddModal && (
        <div
          className="modal fade show d-block"
          tabIndex={-1}
          style={{ backgroundColor: 'rgba(15, 23, 42, 0.55)', zIndex: 1060 }}
          onMouseDown={(e) => {
            if (e.target === e.currentTarget) setShowAddModal(false);
          }}
        >
          <div className="modal-dialog modal-dialog-centered">
            <form onSubmit={submitMemberModal} className="modal-content border-0 shadow-lg">
              <div className="modal-header">
                <h5 className="modal-title fw-bold">
                  {editingMember ? 'Edit Attendance Staff Member' : 'Add Staff Member to Attendance'}
                </h5>
                <button type="button" aria-label="Close" className="btn-close" onClick={() => setShowAddModal(false)}></button>
              </div>
              <div className="modal-body p-4">
                <div className="mb-3">
                  <label className="form-label required fw-semibold">Full Name</label>
                  <input
                    type="text"
                    className={`form-control ${memberForm.errors.name ? 'is-invalid' : ''}`}
                    value={memberForm.data.name}
                    onChange={(e) => memberForm.setData('name', e.target.value)}
                    placeholder="e.g. Mrs. Kavitha S (Reception)"
                    required
                  />
                  {memberForm.errors.name && <div className="invalid-feedback">{memberForm.errors.name}</div>}
                </div>

                <div className="row g-3">
                  <div className="col-md-6">
                    <label className="form-label fw-semibold">Role / Designation</label>
                    <input
                      type="text"
                      className="form-control"
                      value={memberForm.data.role_label}
                      onChange={(e) => memberForm.setData('role_label', e.target.value)}
                      placeholder="e.g. Lab Technician, Ward Boy"
                    />
                  </div>
                  <div className="col-md-6">
                    <label className="form-label fw-semibold">Department</label>
                    <input
                      type="text"
                      className="form-control"
                      value={memberForm.data.department}
                      onChange={(e) => memberForm.setData('department', e.target.value)}
                      placeholder="e.g. Laboratory, OT, Pharmacy"
                    />
                  </div>
                  <div className="col-md-6">
                    <label className="form-label fw-semibold">Phone</label>
                    <input
                      type="text"
                      className="form-control"
                      value={memberForm.data.phone}
                      onChange={(e) => memberForm.setData('phone', e.target.value)}
                      placeholder="e.g. 9876543210"
                    />
                  </div>
                  <div className="col-md-6">
                    <label className="form-label required fw-semibold">Default Shift</label>
                    <select
                      className="form-select"
                      value={memberForm.data.default_shift}
                      onChange={(e) => memberForm.setData('default_shift', e.target.value)}
                    >
                      {SHIFT_OPTIONS.map((sh) => (
                        <option key={sh} value={sh}>
                          {sh}
                        </option>
                      ))}
                    </select>
                  </div>
                </div>
              </div>
              <div className="modal-footer">
                <button type="button" className="btn btn-outline-secondary" onClick={() => setShowAddModal(false)}>
                  Cancel
                </button>
                <button type="submit" className="btn btn-primary" disabled={memberForm.processing}>
                  {memberForm.processing ? 'Saving...' : editingMember ? 'Update Staff' : 'Add Staff'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </AppLayout>
  );
}
