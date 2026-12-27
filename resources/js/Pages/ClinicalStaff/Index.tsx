import { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import { CLINICAL_WORKFLOW_OPTIONS } from '../../utils/dischargeFormatter';

interface StaffMember {
  id: number;
  name: string;
  category: string;
  roles: string[];
  role_labels: string[];
  qualification?: string;
  doctor_reg_no?: string;
  department?: string;
  phone?: string;
  is_active: boolean;
  priority: number;
  created_at: string;
}

interface Props {
  staff: StaffMember[];
  availableRoles: Record<string, string>;
  currentFilter: string;
  workflowPriorities?: Record<string, number>;
}

const roleBadgeColor: Record<string, { bg: string; text: string; border: string }> = {
  consultant_doctor: { bg: '#eff6ff', text: '#1d4ed8', border: '#bfdbfe' },
  surgeon: { bg: '#eef2ff', text: '#4338ca', border: '#c7d2fe' },
  assisted_surgeon: { bg: '#faf5ff', text: '#7e22ce', border: '#e9d5ff' },
  anaesthetist: { bg: '#f0fdf4', text: '#15803d', border: '#bbf7d0' },
  assisted_anaesthetist: { bg: '#ecfeff', text: '#0e7490', border: '#a5f3fc' },
  staff_nurse: { bg: '#fdf2f8', text: '#be185d', border: '#fbcfe8' },
  ot_technician: { bg: '#fffbeb', text: '#b45309', border: '#fde68a' },
  consultant_pediatrician: { bg: '#fef3c7', text: '#92400e', border: '#fde68a' },
};

export default function Index({ staff, availableRoles, currentFilter, workflowPriorities }: Props) {
  const [modalOpen, setModalOpen] = useState(false);
  const [editingStaff, setEditingStaff] = useState<StaffMember | null>(null);

  const defaultPriorities: Record<string, number> = {};
  CLINICAL_WORKFLOW_OPTIONS.forEach((opt, idx) => {
    defaultPriorities[opt.value] = workflowPriorities?.[opt.value] ?? idx + 1;
  });

  const priorityForm = useForm<{ priorities: Record<string, number> }>({
    priorities: defaultPriorities,
  });

  const handleSaveWorkflowPriorities = (e: React.FormEvent) => {
    e.preventDefault();
    priorityForm.put('/clinical-staff/workflow-priorities', {
      preserveScroll: true,
    });
  };

  const { data, setData, post, put, processing, reset, errors } = useForm({
    name: '',
    category: 'consultant_doctor',
    roles: ['consultant_doctor'] as string[],
    qualification: '',
    doctor_reg_no: '',
    department: '',
    phone: '',
    is_active: true,
    priority: 100 as number | string,
  });

  const openCreateModal = () => {
    setEditingStaff(null);
    reset();
    setData({
      name: '',
      category: 'consultant_doctor',
      roles: ['consultant_doctor'],
      qualification: '',
      doctor_reg_no: '',
      department: '',
      phone: '',
      is_active: true,
      priority: 100,
    });
    setModalOpen(true);
  };

  const openEditModal = (member: StaffMember) => {
    setEditingStaff(member);
    setData({
      name: member.name,
      category: member.category,
      roles: member.roles || [member.category],
      qualification: member.qualification || '',
      doctor_reg_no: member.doctor_reg_no || '',
      department: member.department || '',
      phone: member.phone || '',
      is_active: member.is_active,
      priority: member.priority ?? 100,
    });
    setModalOpen(true);
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (editingStaff) {
      put(`/clinical-staff/${editingStaff.id}`, {
        onSuccess: () => {
          setModalOpen(false);
          reset();
        },
      });
    } else {
      post('/clinical-staff', {
        onSuccess: () => {
          setModalOpen(false);
          reset();
        },
      });
    }
  };

  const handleToggleRole = (roleKey: string) => {
    const current = [...data.roles];
    const index = current.indexOf(roleKey);
    if (index >= 0) {
      if (current.length > 1) {
        current.splice(index, 1);
        setData({
          ...data,
          roles: current,
          category: data.category === roleKey ? current[0] : data.category,
        });
      }
    } else {
      current.push(roleKey);
      setData({ ...data, roles: current });
    }
  };

  const handleToggleActive = (member: StaffMember) => {
    if (confirm(`Are you sure you want to ${member.is_active ? 'deactivate' : 'activate'} ${member.name}?`)) {
      router.patch(`/clinical-staff/${member.id}/toggle`);
    }
  };

  const handleDelete = (member: StaffMember) => {
    if (confirm(`Are you sure you want to delete ${member.name} from clinical staff?`)) {
      router.delete(`/clinical-staff/${member.id}`);
    }
  };

  const handleFilterChange = (roleKey: string) => {
    router.get('/clinical-staff', roleKey === 'all' ? {} : { role: roleKey }, { preserveState: true });
  };

  return (
    <AppLayout>
      <Head title="Clinical Staff & Doctors Management — Guru Hospital" />

      {/* Header */}
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
          <div className="d-flex align-items-center gap-2 mb-1">
            <span className="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1">
              Admin Configuration
            </span>
          </div>
          <h1 className="h3 fw-bold mb-1 text-dark" style={{ letterSpacing: '-0.02em' }}>
            Clinical Staff & Doctors Directory
          </h1>
          <p className="text-muted mb-0">
            Manage Consultant Doctors, Surgeons, Assisted Surgeons, Anaesthetists, Assisted Anaesthetists, Staff Nurses, OT Technicians, and Consultant Pediatricians for form dropdowns.
          </p>
        </div>
        <div className="d-flex gap-2">
          <Link href="/anesthesia-types" className="btn btn-outline-secondary">
            <i className="bi bi-capsule me-1"></i> Anesthesia Types Directory
          </Link>
          <button
            type="button"
            className="btn btn-primary shadow-sm"
            onClick={openCreateModal}
          >
            <i className="bi bi-person-plus-fill me-1"></i> Add Clinical Staff
          </button>
        </div>
      </div>

      {/* Navigation Sub-Tabs */}
      <div className="card shadow-sm border-0 mb-3" style={{ borderRadius: '14px' }}>
        <div className="card-body p-2 d-flex flex-wrap gap-2 align-items-center">
          <button
            type="button"
            className="btn btn-sm btn-primary"
            style={{ borderRadius: '8px', fontWeight: 500 }}
          >
            <i className="bi bi-heart-pulse me-1"></i> Clinical Staff & Doctors ({staff.length})
          </button>
          <Link
            href="/anesthesia-types"
            className="btn btn-sm btn-light border-0 text-muted"
            style={{ borderRadius: '8px', fontWeight: 500 }}
          >
            <i className="bi bi-capsule me-1"></i> Anesthesia Types
          </Link>
          <Link
            href="/procedure-templates"
            className="btn btn-sm btn-light border-0 text-muted"
            style={{ borderRadius: '8px', fontWeight: 500 }}
          >
            <i className="bi bi-file-earmark-medical me-1"></i> Procedure Templates
          </Link>
        </div>
      </div>

      {/* Filter Tabs */}
      <div className="card shadow-sm border-0 mb-3" style={{ borderRadius: '14px' }}>
        <div className="card-body p-2 d-flex flex-wrap gap-1 align-items-center">
          <button
            type="button"
            className={`btn btn-sm ${currentFilter === 'all' ? 'btn-primary' : 'btn-light border-0 text-muted'}`}
            style={{ borderRadius: '8px', fontWeight: 500 }}
            onClick={() => handleFilterChange('all')}
          >
            All Roles ({staff.length})
          </button>
          {Object.entries(availableRoles).map(([key, label]) => (
            <button
              key={key}
              type="button"
              className={`btn btn-sm ${currentFilter === key ? 'btn-primary' : 'btn-light border-0 text-muted'}`}
              style={{ borderRadius: '8px', fontWeight: 500 }}
              onClick={() => handleFilterChange(key)}
            >
              {label}
            </button>
          ))}
        </div>
      </div>

      {/* Staff Table */}
      <div className="card shadow-sm border-0" style={{ borderRadius: '20px' }}>
        <div className="table-responsive">
          <table className="table table-hover align-middle mb-0 fg-fit-table fg-mobile-stack-table">
            <thead className="table-light text-muted small text-uppercase">
              <tr>
                <th style={{ width: '24%' }}>Staff / Doctor Name</th>
                <th style={{ width: '22%' }}>Clinical Role(s)</th>
                <th style={{ width: '17%' }}>Department &amp; Qualification</th>
                <th style={{ width: '11%' }}>Doctor / Reg No</th>
                <th style={{ width: '7%' }}>Priority</th>
                <th style={{ width: '8%' }}>Status</th>
                <th style={{ width: '11%' }} className="text-end">Actions</th>
              </tr>
            </thead>
            <tbody>
              {staff.length === 0 ? (
                <tr className="fg-empty-row">
                  <td colSpan={7} className="text-center py-5 text-muted">
                    <i className="bi bi-people fs-1 d-block mb-2 text-secondary"></i>
                    No clinical staff records found matching the filter. Click "Add Clinical Staff" to register one.
                  </td>
                </tr>
              ) : (
                staff.map((member) => (
                  <tr key={member.id}>
                    <td data-label="Staff / Doctor Name">
                      <div className="d-flex align-items-center gap-2">
                        <div
                          className="d-flex align-items-center justify-content-center text-primary fw-bold"
                          style={{
                            width: '38px',
                            height: '38px',
                            borderRadius: '10px',
                            background: '#eff6ff',
                            fontSize: '1rem',
                            flexShrink: 0,
                          }}
                        >
                          {member.name.replace(/^Dr\.\s*/i, '').charAt(0).toUpperCase()}
                        </div>
                        <div className="min-w-0 flex-grow-1">
                          <div className="fw-bold text-dark">{member.name}</div>
                          {member.phone && (
                            <div className="text-muted small">
                              <i className="bi bi-telephone me-1"></i>
                              {member.phone}
                            </div>
                          )}
                        </div>
                      </div>
                    </td>
                    <td data-label="Clinical Role(s)">
                      <div className="d-flex flex-wrap gap-1">
                        {(member.roles || [member.category]).map((r) => {
                          const colors = roleBadgeColor[r] || { bg: '#f1f5f9', text: '#334155', border: '#cbd5e1' };
                          const label = availableRoles[r] || r.replace(/_/g, ' ');
                          return (
                            <span
                              key={r}
                              className="badge"
                              style={{
                                backgroundColor: colors.bg,
                                color: colors.text,
                                border: `1px solid ${colors.border}`,
                                fontSize: '0.72rem',
                                fontWeight: 600,
                                padding: '4px 8px',
                                borderRadius: '6px',
                              }}
                            >
                              {label}
                            </span>
                          );
                        })}
                      </div>
                    </td>
                    <td data-label="Department & Qualification">
                      <div className="fw-semibold text-dark small">{member.department || '—'}</div>
                      {member.qualification && (
                        <div className="text-muted small">{member.qualification}</div>
                      )}
                    </td>
                    <td data-label="Doctor / Reg No">
                      {member.doctor_reg_no ? (
                        <span className="font-monospace small fw-bold text-dark">
                          {member.doctor_reg_no}
                        </span>
                      ) : (
                        <span className="text-muted small">—</span>
                      )}
                    </td>
                    <td data-label="Priority">
                      <span className="badge bg-light text-dark border font-monospace">
                        {member.priority ?? 100}
                      </span>
                    </td>
                    <td data-label="Status">
                      <span
                        className={`badge ${member.is_active ? 'bg-success' : 'bg-secondary'}`}
                        style={{ fontSize: '0.7rem', textTransform: 'uppercase' }}
                      >
                        {member.is_active ? 'Active' : 'Inactive'}
                      </span>
                    </td>
                    <td className="text-end" data-label="Actions">
                      <div className="d-inline-flex flex-wrap justify-content-end gap-1">
                        <button
                          type="button"
                          className="btn btn-sm btn-outline-secondary"
                          onClick={() => openEditModal(member)}
                          title="Edit Staff Member"
                        >
                          <i className="bi bi-pencil-fill"></i>
                        </button>
                        <button
                          type="button"
                          className={`btn btn-sm ${member.is_active ? 'btn-outline-warning' : 'btn-outline-success'}`}
                          onClick={() => handleToggleActive(member)}
                          title={member.is_active ? 'Deactivate' : 'Activate'}
                        >
                          <i className={`bi ${member.is_active ? 'bi-pause-circle' : 'bi-play-circle'}`}></i>
                        </button>
                        <button
                          type="button"
                          className="btn btn-sm btn-outline-danger"
                          onClick={() => handleDelete(member)}
                          title="Delete"
                        >
                          <i className="bi bi-trash-fill"></i>
                        </button>
                      </div>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* Surgery / Clinical Workflow Dropdown Priority Card */}
      <div className="card shadow-sm border-0 mt-4" style={{ borderRadius: '20px' }}>
        <form onSubmit={handleSaveWorkflowPriorities}>
          <div className="card-header bg-white border-0 pt-3 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
              <h5 className="fw-bold mb-1 text-dark" style={{ fontSize: '1rem' }}>
                Surgery / Clinical Workflow Dropdown Priority
              </h5>
              <p className="text-muted small mb-0">
                Lower number appears first in the Surgery / Clinical Workflow dropdown across Admission forms, filters, and reports.
              </p>
            </div>
            <button
              type="submit"
              className="btn btn-sm btn-primary px-3"
              disabled={priorityForm.processing}
            >
              {priorityForm.processing ? 'Saving...' : 'Save Priority'}
            </button>
          </div>
          <div className="card-body px-4 pb-4 pt-2">
            <div className="row g-3">
              {CLINICAL_WORKFLOW_OPTIONS.map((opt) => {
                const errKey = `priorities.${opt.value}` as keyof typeof priorityForm.errors;
                return (
                  <div key={opt.value} className="col-6 col-md-4 col-lg">
                    <label
                      htmlFor={`wf-priority-${opt.value}`}
                      className="form-label fw-semibold small d-flex align-items-center gap-1"
                    >
                      <i className={`bi ${opt.iconClass}`}></i>
                      <span>{opt.formLabel}</span>
                    </label>
                    <input
                      id={`wf-priority-${opt.value}`}
                      type="number"
                      min={0}
                      max={9999}
                      className={`form-control form-control-sm ${priorityForm.errors[errKey] ? 'is-invalid' : ''}`}
                      value={priorityForm.data.priorities[opt.value] ?? 100}
                      onChange={(e) =>
                        priorityForm.setData('priorities', {
                          ...priorityForm.data.priorities,
                          [opt.value]: e.target.value === '' ? 0 : Number(e.target.value),
                        })
                      }
                      required
                    />
                  </div>
                );
              })}
            </div>
          </div>
        </form>
      </div>

      {/* Create / Edit Modal */}
      {modalOpen && (
        <div
          className="modal fade show d-block"
          tabIndex={-1}
          style={{ backgroundColor: 'rgba(0,0,0,0.5)', zIndex: 1060 }}
        >
          <div className="modal-dialog modal-dialog-centered modal-lg">
            <form onSubmit={handleSubmit} className="modal-content border-0 shadow-lg" style={{ borderRadius: '16px' }}>
              <div className="modal-header border-bottom-0 pb-0">
                <div>
                  <h5 className="modal-title fw-bold">
                    {editingStaff ? 'Edit Clinical Staff Member' : 'Add New Clinical Staff / Doctor'}
                  </h5>
                  <p className="text-muted small mb-0">
                    Staff members added here appear in admission and operation notes dropdowns.
                  </p>
                </div>
                <button
                  type="button"
                  aria-label="Close" className="btn-close"
                  onClick={() => setModalOpen(false)}
                ></button>
              </div>

              <div className="modal-body p-4">
                <div className="row g-3">
                  <div className="col-md-7">
                    <label className="form-label fw-bold small text-uppercase required">
                      Staff / Doctor Full Name
                    </label>
                    <input
                      type="text"
                      className={`form-control ${errors.name ? 'is-invalid' : ''}`}
                      placeholder="e.g. Dr. Ambika M.S (O&G)"
                      value={data.name}
                      onChange={(e) => setData('name', e.target.value)}
                      required
                    />
                    {errors.name && <div className="invalid-feedback">{errors.name}</div>}
                  </div>

                  <div className="col-md-5">
                    <label className="form-label fw-bold small text-uppercase required">
                      Primary Category
                    </label>
                    <select
                      className={`form-select ${errors.category ? 'is-invalid' : ''}`}
                      value={data.category}
                      onChange={(e) => {
                        const newCat = e.target.value;
                        const newRoles = data.roles.includes(newCat) ? data.roles : [...data.roles, newCat];
                        setData({ ...data, category: newCat, roles: newRoles });
                      }}
                      required
                    >
                      {Object.entries(availableRoles).map(([k, lbl]) => (
                        <option key={k} value={k}>
                          {lbl}
                        </option>
                      ))}
                    </select>
                  </div>

                  {/* Multi-role selection */}
                  <div className="col-12">
                    <label className="form-label fw-bold small text-uppercase d-block mb-1">
                      Roles & Designations (Appears in selected dropdowns)
                    </label>
                    <div className="d-flex flex-wrap gap-2 p-2 bg-light rounded border">
                      {Object.entries(availableRoles).map(([k, lbl]) => {
                        const isChecked = data.roles.includes(k);
                        return (
                          <div
                            key={k}
                            className={`badge p-2 cursor-pointer border ${isChecked ? 'bg-primary text-white border-primary' : 'bg-white text-dark'}`}
                            style={{ cursor: 'pointer', userSelect: 'none', fontSize: '0.8rem', fontWeight: 500 }}
                            onClick={() => handleToggleRole(k)}
                          >
                            <input
                              type="checkbox"
                              className="form-check-input me-1"
                              checked={isChecked}
                              onChange={() => {}}
                            />
                            {lbl}
                          </div>
                        );
                      })}
                    </div>
                    <small className="text-muted d-block mt-1">
                      Check all roles this person can perform so their name appears in each corresponding dropdown.
                    </small>
                  </div>

                  <div className="col-md-6">
                    <label className="form-label fw-bold small text-uppercase">
                      Qualification / Degrees
                    </label>
                    <input
                      type="text"
                      className="form-control"
                      placeholder="e.g. M.S (O&G), MBBS, DA, B.Sc Nursing"
                      value={data.qualification}
                      onChange={(e) => setData('qualification', e.target.value)}
                    />
                  </div>

                  <div className="col-md-6">
                    <label className="form-label fw-bold small text-uppercase">
                      Doctor / Council Reg. No.
                    </label>
                    <input
                      type="text"
                      className="form-control"
                      placeholder="e.g. TNMC-64821"
                      value={data.doctor_reg_no}
                      onChange={(e) => setData('doctor_reg_no', e.target.value)}
                    />
                  </div>

                  <div className="col-md-6">
                    <label className="form-label fw-bold small text-uppercase">
                      Department / Specialty
                    </label>
                    <input
                      type="text"
                      className="form-control"
                      placeholder="e.g. Obstetrics & Gynaecology, Surgery, OT"
                      value={data.department}
                      onChange={(e) => setData('department', e.target.value)}
                    />
                  </div>

                  <div className="col-md-6">
                    <label className="form-label fw-bold small text-uppercase">
                      Contact / Mobile Number
                    </label>
                    <input
                      type="text"
                      className="form-control"
                      placeholder="e.g. 9443212345"
                      value={data.phone}
                      onChange={(e) => setData('phone', e.target.value)}
                    />
                  </div>

                  <div className="col-md-6">
                    <label className="form-label fw-bold small text-uppercase">
                      Dropdown Priority (Sort Order)
                    </label>
                    <input
                      type="number"
                      min={0}
                      max={9999}
                      className={`form-control ${errors.priority ? 'is-invalid' : ''}`}
                      placeholder="100"
                      value={data.priority}
                      onChange={(e) => setData('priority', e.target.value === '' ? '' : Number(e.target.value))}
                    />
                    {errors.priority && <div className="invalid-feedback">{errors.priority}</div>}
                    <small className="text-muted d-block mt-1">
                      Lower number appears first in dropdowns (e.g. 1, 2, 3).
                    </small>
                  </div>

                  <div className="col-md-6 d-flex align-items-center">
                    <div className="form-check form-switch mt-3">
                      <input
                        className="form-check-input"
                        type="checkbox"
                        role="switch"
                        id="staffActiveSwitch"
                        checked={data.is_active}
                        onChange={(e) => setData('is_active', e.target.checked)}
                      />
                      <label className="form-check-label fw-semibold" htmlFor="staffActiveSwitch">
                        Active for Form Dropdowns
                      </label>
                    </div>
                  </div>
                </div>
              </div>

              <div className="modal-footer border-top-0 pt-0">
                <button
                  type="button"
                  className="btn btn-light"
                  onClick={() => setModalOpen(false)}
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="btn btn-primary px-4"
                  disabled={processing}
                >
                  {processing ? 'Saving...' : editingStaff ? 'Save Changes' : 'Add Clinical Staff'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </AppLayout>
  );
}

