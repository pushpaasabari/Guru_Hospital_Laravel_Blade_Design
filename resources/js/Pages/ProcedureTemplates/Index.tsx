import React, { useMemo, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import { COMMON_ICD10_QUICK_LIST } from '../../constants/commonIcd10Codes';
import { INCISION_PRESETS } from '../../utils/operativeNotesPresets';
import { PROCEDURE_TEMPLATE_MULTILINE_KEYS, sanitizePayloadDeep } from '../../utils/inputNormalizers';

export interface ProcedureTemplateRecord {
  id: number;
  slug?: string | null;
  key: string;
  category: string;
  name: string;
  procedureName: string;
  procedureDone?: string;
  incision?: string;
  findings?: string;
  complications?: string;
  specimen?: string;
  drain?: string;
  anesthesiaType?: string;
  hasStent?: boolean;
  followUpDays?: number | null;
  reviewDays?: number | null;
  sutureRemovalDays?: number | null;
  stentRemovalDays?: number | null;
  bloodLossMl?: number | null;
  icdCode?: string;
  procedureNote: string;
  isActive: boolean;
  sortOrder: number;
  updatedAt?: string;
}

interface AnesthesiaOption {
  id: number;
  name: string;
  code?: string;
}

interface Props {
  procedureTemplates: ProcedureTemplateRecord[];
  categories: string[];
  anesthesiaTypes: AnesthesiaOption[];
}

export default function Index({ procedureTemplates, categories, anesthesiaTypes }: Props) {
  const [modalOpen, setModalOpen] = useState(false);
  const [editingTemplate, setEditingTemplate] = useState<ProcedureTemplateRecord | null>(null);
  const [searchQuery, setSearchQuery] = useState('');
  const [categoryFilter, setCategoryFilter] = useState<string>('all');
  const [statusFilter, setStatusFilter] = useState<'all' | 'active' | 'inactive'>('all');

  const { data, setData, post, put, transform, processing, reset, errors, clearErrors } = useForm({
    category: categories[0] || 'Obstetrics & Gynaecology',
    name: '',
    procedure_name: '',
    procedure_done: '',
    incision: '',
    findings: '',
    complications: '',
    specimen: '',
    drain: '',
    anesthesia_type: '',
    has_stent: false,
    follow_up_days: '',
    review_days: '',
    suture_removal_days: '',
    stent_removal_days: '',
    blood_loss_ml: '',
    icd_code: '',
    procedure_note: '',
    sort_order: 0,
    is_active: true,
  });

  const openCreateModal = () => {
    clearErrors();
    setEditingTemplate(null);
    reset();
    const maxOrder = procedureTemplates.reduce((max, t) => Math.max(max, t.sortOrder || 0), 0);
    setData({
      category: categoryFilter !== 'all' ? categoryFilter : categories[0] || 'Obstetrics & Gynaecology',
      name: '',
      procedure_name: '',
      procedure_done: '',
      incision: '',
      findings: '',
      complications: '',
      specimen: '',
      drain: '',
      anesthesia_type: '',
      has_stent: false,
      follow_up_days: '',
      review_days: '',
      suture_removal_days: '',
      stent_removal_days: '',
      blood_loss_ml: '',
      icd_code: '',
      procedure_note: '',
      sort_order: maxOrder + 1,
      is_active: true,
    });
    setModalOpen(true);
  };

  const openEditModal = (tpl: ProcedureTemplateRecord) => {
    clearErrors();
    setEditingTemplate(tpl);
    setData({
      category: tpl.category || categories[0] || 'Obstetrics & Gynaecology',
      name: tpl.name || '',
      procedure_name: tpl.procedureName || '',
      procedure_done: tpl.procedureDone || '',
      incision: tpl.incision || '',
      findings: tpl.findings || '',
      complications: tpl.complications || '',
      specimen: tpl.specimen || '',
      drain: tpl.drain || '',
      anesthesia_type: tpl.anesthesiaType || '',
      has_stent: Boolean(tpl.hasStent),
      follow_up_days:
        tpl.followUpDays !== null && tpl.followUpDays !== undefined ? String(tpl.followUpDays) : '',
      review_days:
        tpl.reviewDays !== null && tpl.reviewDays !== undefined ? String(tpl.reviewDays) : '',
      suture_removal_days:
        tpl.sutureRemovalDays !== null && tpl.sutureRemovalDays !== undefined
          ? String(tpl.sutureRemovalDays)
          : '',
      stent_removal_days:
        tpl.stentRemovalDays !== null && tpl.stentRemovalDays !== undefined
          ? String(tpl.stentRemovalDays)
          : '',
      blood_loss_ml:
        tpl.bloodLossMl !== null && tpl.bloodLossMl !== undefined ? String(tpl.bloodLossMl) : '',
      icd_code: tpl.icdCode || '',
      procedure_note: tpl.procedureNote || '',
      sort_order: tpl.sortOrder || 0,
      is_active: tpl.isActive,
    });
    setModalOpen(true);
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    transform((current) =>
      sanitizePayloadDeep(
        current,
        PROCEDURE_TEMPLATE_MULTILINE_KEYS
      )
    );
    if (editingTemplate) {
      put(`/procedure-templates/${editingTemplate.id}`, {
        onSuccess: () => {
          setModalOpen(false);
          setEditingTemplate(null);
          reset();
        },
      });
    } else {
      post('/procedure-templates', {
        onSuccess: () => {
          setModalOpen(false);
          reset();
        },
      });
    }
  };

  const handleToggleActive = (tpl: ProcedureTemplateRecord) => {
    if (
      confirm(
        `Are you sure you want to ${tpl.isActive ? 'deactivate' : 'activate'} "${tpl.name}"?`
      )
    ) {
      router.patch(`/procedure-templates/${tpl.id}/toggle`);
    }
  };

  const handleDelete = (tpl: ProcedureTemplateRecord) => {
    if (
      confirm(
        `Are you sure you want to permanently delete "${tpl.name}" (Procedure / Surgery Name: "${tpl.procedureName}")?`
      )
    ) {
      router.delete(`/procedure-templates/${tpl.id}`);
    }
  };

  const filteredTemplates = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    return procedureTemplates.filter((tpl) => {
      if (categoryFilter !== 'all' && tpl.category !== categoryFilter) {
        return false;
      }
      if (statusFilter === 'active' && !tpl.isActive) return false;
      if (statusFilter === 'inactive' && tpl.isActive) return false;

      if (!q) return true;
      const haystack = [
        tpl.name,
        tpl.category,
        tpl.procedureName,
        tpl.procedureDone,
        tpl.icdCode,
        tpl.incision,
        tpl.anesthesiaType,
        tpl.findings,
        tpl.procedureNote,
      ]
        .filter(Boolean)
        .join(' ')
        .toLowerCase();

      return haystack.includes(q);
    });
  }, [procedureTemplates, searchQuery, categoryFilter, statusFilter]);

  const metrics = useMemo(() => {
    const activeCount = procedureTemplates.filter((t) => t.isActive).length;
    const distinctSurgeryNames = new Set(
      procedureTemplates.map((t) => t.procedureName.trim().toLowerCase()).filter(Boolean)
    ).size;

    return {
      total: procedureTemplates.length,
      active: activeCount,
      categories: categories.length,
      distinctProcedures: distinctSurgeryNames,
    };
  }, [procedureTemplates, categories]);

  return (
    <AppLayout>
      <Head title="Procedure Templates & Surgery Names — Guru Hospital" />

      {/* Header */}
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
          <div className="d-flex align-items-center gap-2 mb-1">
            <span className="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1">
              Admin Configuration
            </span>
          </div>
          <h1 className="h3 fw-bold mb-1 text-dark" style={{ letterSpacing: '-0.02em' }}>
            Procedure Templates &amp; Surgery Names
          </h1>
          <p className="text-muted mb-0">
            Add, edit, activate, and delete standard Procedure / Surgery Names, ICD-10 defaults, and operative note templates used in Stage 3 Surgery &amp; Labour.
          </p>
        </div>
        <div className="d-flex flex-wrap gap-2">
          <Link href="/anesthesia-types" className="btn btn-outline-secondary">
            <i className="bi bi-capsule me-1"></i> Anesthesia Types
          </Link>
          <button
            type="button"
            className="btn btn-primary shadow-sm"
            onClick={openCreateModal}
          >
            <i className="bi bi-plus-circle-fill me-1"></i> Add Procedure Template
          </button>
        </div>
      </div>

      {/* Navigation Sub-Tabs */}
      <div className="card shadow-sm border-0 mb-3" style={{ borderRadius: '14px' }}>
        <div className="card-body p-2 d-flex flex-wrap gap-2 align-items-center">
          <Link
            href="/clinical-staff"
            className="btn btn-sm btn-light border-0 text-muted"
            style={{ borderRadius: '8px', fontWeight: 500 }}
          >
            <i className="bi bi-heart-pulse me-1"></i> Clinical Staff &amp; Doctors
          </Link>
          <Link
            href="/anesthesia-types"
            className="btn btn-sm btn-light border-0 text-muted"
            style={{ borderRadius: '8px', fontWeight: 500 }}
          >
            <i className="bi bi-capsule me-1"></i> Anesthesia Types
          </Link>
          <button
            type="button"
            className="btn btn-sm btn-primary"
            style={{ borderRadius: '8px', fontWeight: 500 }}
          >
            <i className="bi bi-file-earmark-medical me-1"></i> Procedure Templates ({procedureTemplates.length})
          </button>
          <Link
            href="/templates"
            className="btn btn-sm btn-light border-0 text-muted"
            style={{ borderRadius: '8px', fontWeight: 500 }}
          >
            <i className="bi bi-file-earmark-code me-1"></i> Document Templates
          </Link>
        </div>
      </div>

      {/* Summary KPI Cards */}
      <div className="row g-3 mb-3">
        <div className="col-6 col-md-3">
          <div className="card border-0 shadow-sm p-3 h-100" style={{ borderRadius: '14px' }}>
            <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
              Total Templates
            </div>
            <div className="h3 fw-bold text-dark mt-1 mb-0">{metrics.total}</div>
          </div>
        </div>
        <div className="col-6 col-md-3">
          <div className="card border-0 shadow-sm p-3 h-100" style={{ borderRadius: '14px' }}>
            <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
              Active in Dropdowns
            </div>
            <div className="h3 fw-bold text-success mt-1 mb-0">{metrics.active}</div>
          </div>
        </div>
        <div className="col-6 col-md-3">
          <div className="card border-0 shadow-sm p-3 h-100" style={{ borderRadius: '14px' }}>
            <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
              Distinct Surgery Names
            </div>
            <div className="h3 fw-bold text-primary mt-1 mb-0">{metrics.distinctProcedures}</div>
          </div>
        </div>
        <div className="col-6 col-md-3">
          <div className="card border-0 shadow-sm p-3 h-100" style={{ borderRadius: '14px' }}>
            <div className="text-muted small text-uppercase fw-semibold" style={{ fontSize: '11px' }}>
              Specialties
            </div>
            <div className="h3 fw-bold text-dark mt-1 mb-0">{metrics.categories}</div>
          </div>
        </div>
      </div>

      {/* Filter & Search Bar */}
      <div className="card shadow-sm border-0 mb-3" style={{ borderRadius: '16px' }}>
        <div className="card-body p-3">
          <div className="row g-2 align-items-center mb-2">
            <div className="col-12 col-md-6">
              <div className="input-group input-group-sm">
                <span className="input-group-text bg-white border-end-0 text-muted">
                  <i className="bi bi-search"></i>
                </span>
                <input
                  type="text"
                  className="form-control border-start-0"
                  placeholder="Search template name, Procedure / Surgery Name, ICD-10, incision, or note..."
                  value={searchQuery}
                  onChange={(e) => setSearchQuery(e.target.value)}
                />
                {searchQuery && (
                  <button
                    type="button"
                    className="btn btn-outline-secondary"
                    onClick={() => setSearchQuery('')}
                  >
                    Clear
                  </button>
                )}
              </div>
            </div>
            <div className="col-12 col-md-6 d-flex flex-wrap justify-content-md-end align-items-center gap-2">
              <select
                className="form-select form-select-sm"
                style={{ width: '150px' }}
                value={statusFilter}
                onChange={(e) => setStatusFilter(e.target.value as 'all' | 'active' | 'inactive')}
                aria-label="Filter by Status"
              >
                <option value="all">All Statuses</option>
                <option value="active">Active Only</option>
                <option value="inactive">Inactive Only</option>
              </select>
              <span className="text-muted small">
                Showing <strong>{filteredTemplates.length}</strong> of {procedureTemplates.length}
              </span>
            </div>
          </div>

          <div className="d-flex flex-wrap gap-1 pt-2 border-top">
            <button
              type="button"
              onClick={() => setCategoryFilter('all')}
              className={`btn btn-sm ${
                categoryFilter === 'all' ? 'btn-dark text-white' : 'btn-outline-secondary'
              }`}
              style={{ borderRadius: '999px', fontSize: '12px' }}
            >
              All Specialties ({procedureTemplates.length})
            </button>
            {categories.map((cat) => {
              const count = procedureTemplates.filter((t) => t.category === cat).length;
              return (
                <button
                  key={cat}
                  type="button"
                  onClick={() => setCategoryFilter(cat)}
                  className={`btn btn-sm ${
                    categoryFilter === cat ? 'btn-primary text-white' : 'btn-outline-secondary'
                  }`}
                  style={{ borderRadius: '999px', fontSize: '12px' }}
                >
                  {cat} ({count})
                </button>
              );
            })}
          </div>
        </div>
      </div>

      {/* Procedure Templates Table */}
      <div className="card shadow-sm border-0" style={{ borderRadius: '20px' }}>
        <div className="table-responsive">
          <table className="table table-hover align-middle mb-0 fg-fit-table fg-mobile-stack-table">
            <thead className="table-light text-muted small text-uppercase">
              <tr>
                <th style={{ width: '7%' }}>Order</th>
                <th style={{ width: '25%' }}>Template Name &amp; Specialty</th>
                <th style={{ width: '25%' }}>Procedure / Surgery Name</th>
                <th style={{ width: '24%' }}>Operative Details &amp; Note Preview</th>
                <th style={{ width: '8%' }}>Status</th>
                <th style={{ width: '11%' }} className="text-end">Actions</th>
              </tr>
            </thead>
            <tbody>
              {filteredTemplates.length === 0 ? (
                <tr className="fg-empty-row">
                  <td colSpan={6} className="text-center py-5 text-muted">
                    <i className="bi bi-file-earmark-medical fs-1 d-block mb-2 text-secondary"></i>
                    No procedure templates match your filters. Click &quot;Add Procedure Template&quot; to create one.
                  </td>
                </tr>
              ) : (
                filteredTemplates.map((tpl) => (
                  <tr key={tpl.id}>
                    <td data-label="Order">
                      <span className="badge bg-light text-dark border">#{tpl.sortOrder}</span>
                    </td>
                    <td data-label="Template Name & Specialty">
                      <div className="fw-bold text-dark">{tpl.name}</div>
                      <div className="d-flex flex-wrap gap-1 mt-1">
                        <span
                          className="badge"
                          style={{
                            backgroundColor: '#eff6ff',
                            color: '#1d4ed8',
                            border: '1px solid #bfdbfe',
                            fontSize: '0.72rem',
                          }}
                        >
                          {tpl.category}
                        </span>
                        {tpl.icdCode && (
                          <span
                            className="badge bg-light text-dark border"
                            style={{ fontSize: '0.72rem' }}
                          >
                            ICD: {tpl.icdCode}
                          </span>
                        )}
                        {tpl.hasStent && (
                          <span
                            className="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle"
                            style={{ fontSize: '0.72rem' }}
                          >
                            DJ Stent{tpl.stentRemovalDays ? ` · ${tpl.stentRemovalDays}d` : ''}
                          </span>
                        )}
                        {tpl.followUpDays !== null && tpl.followUpDays !== undefined && (
                          <span
                            className="badge bg-info-subtle text-info-emphasis border border-info-subtle"
                            style={{ fontSize: '0.72rem' }}
                          >
                            Follow-up: {tpl.followUpDays}d
                          </span>
                        )}
                        {tpl.reviewDays !== null && tpl.reviewDays !== undefined && (
                          <span
                            className="badge bg-primary-subtle text-primary border border-primary-subtle"
                            style={{ fontSize: '0.72rem' }}
                          >
                            Review: {tpl.reviewDays}d
                          </span>
                        )}
                        {tpl.sutureRemovalDays !== null && tpl.sutureRemovalDays !== undefined && (
                          <span
                            className="badge bg-success-subtle text-success-emphasis border border-success-subtle"
                            style={{ fontSize: '0.72rem' }}
                          >
                            Suture: {tpl.sutureRemovalDays}d
                          </span>
                        )}
                      </div>
                    </td>
                    <td data-label="Procedure / Surgery Name">
                      <div className="fw-semibold text-primary">{tpl.procedureName}</div>
                      {tpl.procedureDone && (
                        <div className="text-muted small mt-1">
                          Done: {tpl.procedureDone}
                        </div>
                      )}
                    </td>
                    <td data-label="Operative Details">
                      <div className="small text-dark">
                        {tpl.anesthesiaType && (
                          <span className="me-2">
                            <i className="bi bi-capsule text-muted me-1"></i>
                            {tpl.anesthesiaType}
                          </span>
                        )}
                        {tpl.bloodLossMl !== null && tpl.bloodLossMl !== undefined && (
                          <span className="text-muted">• {tpl.bloodLossMl} ml</span>
                        )}
                      </div>
                      {tpl.incision && (
                        <div className="text-muted small text-truncate" style={{ maxWidth: '300px' }}>
                          Incision: {tpl.incision}
                        </div>
                      )}
                      <div
                        className="text-muted small mt-1"
                        style={{
                          fontSize: '11.5px',
                          textAlign: 'justify',
                          display: '-webkit-box',
                          WebkitLineClamp: 2,
                          WebkitBoxOrient: 'vertical',
                          overflow: 'hidden',
                        }}
                      >
                        {tpl.procedureNote}
                      </div>
                    </td>
                    <td data-label="Status">
                      <span
                        className={`badge ${tpl.isActive ? 'bg-success' : 'bg-secondary'}`}
                        style={{ fontSize: '0.7rem', textTransform: 'uppercase' }}
                      >
                        {tpl.isActive ? 'Active' : 'Inactive'}
                      </span>
                    </td>
                    <td className="text-end" data-label="Actions">
                      <div className="d-inline-flex flex-wrap justify-content-end gap-1">
                        <button
                          type="button"
                          className="btn btn-sm btn-outline-secondary"
                          onClick={() => openEditModal(tpl)}
                          title="Edit Procedure Template"
                        >
                          <i className="bi bi-pencil-fill"></i>
                        </button>
                        <button
                          type="button"
                          className={`btn btn-sm ${
                            tpl.isActive ? 'btn-outline-warning' : 'btn-outline-success'
                          }`}
                          onClick={() => handleToggleActive(tpl)}
                          title={tpl.isActive ? 'Deactivate' : 'Activate'}
                        >
                          <i
                            className={`bi ${
                              tpl.isActive ? 'bi-pause-circle' : 'bi-play-circle'
                            }`}
                          ></i>
                        </button>
                        <button
                          type="button"
                          className="btn btn-sm btn-outline-danger"
                          onClick={() => handleDelete(tpl)}
                          title="Delete Procedure Template"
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

      {/* Add / Edit Procedure Template Modal */}
      {modalOpen && (
        <div
          className="modal fade show d-block"
          tabIndex={-1}
          style={{ backgroundColor: 'rgba(0,0,0,0.5)', zIndex: 1060 }}
        >
          <div className="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <form
              onSubmit={handleSubmit}
              className="modal-content border-0 shadow-lg"
              style={{ borderRadius: '16px' }}
            >
              <div className="modal-header border-bottom">
                <div>
                  <h5 className="modal-title fw-bold">
                    {editingTemplate
                      ? `Edit Procedure Template — ${editingTemplate.name}`
                      : 'Add New Procedure Template'}
                  </h5>
                  <p className="text-muted small mb-0">
                    Templates &amp; Procedure / Surgery Names configured here appear immediately in Stage 3 Surgery &amp; Labour forms.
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
                  {/* Identification & Procedure / Surgery Name */}
                  <div className="col-md-5">
                    <label className="form-label fw-bold small text-uppercase required">
                      Template Name
                    </label>
                    <input
                      type="text"
                      className={`form-control ${errors.name ? 'is-invalid' : ''}`}
                      placeholder="e.g. Emergency LSCS (SPT / Pfannenstiel Incision)"
                      value={data.name}
                      onChange={(e) => setData('name', e.target.value)}
                      required
                    />
                    {errors.name && <div className="invalid-feedback">{errors.name}</div>}
                  </div>

                  <div className="col-md-4">
                    <label className="form-label fw-bold small text-uppercase required">
                      Specialty / Category
                    </label>
                    <input
                      type="text"
                      list="procedure-template-categories-list"
                      className={`form-control ${errors.category ? 'is-invalid' : ''}`}
                      placeholder="e.g. Obstetrics & Gynaecology"
                      value={data.category}
                      onChange={(e) => setData('category', e.target.value)}
                      required
                    />
                    <datalist id="procedure-template-categories-list">
                      {categories.map((cat) => (
                        <option key={cat} value={cat} />
                      ))}
                    </datalist>
                    {errors.category && <div className="invalid-feedback">{errors.category}</div>}
                  </div>

                  <div className="col-md-3">
                    <label className="form-label fw-bold small text-uppercase">
                      Sort Order
                    </label>
                    <input
                      type="number"
                      min={0}
                      max={100000}
                      className={`form-control ${errors.sort_order ? 'is-invalid' : ''}`}
                      value={data.sort_order}
                      onChange={(e) => {
                        const parsed = Number.parseInt(e.target.value, 10);
                        setData('sort_order', Number.isFinite(parsed) ? Math.min(100000, Math.max(0, parsed)) : 0);
                      }}
                    />
                    {errors.sort_order && (
                      <div className="invalid-feedback">{errors.sort_order}</div>
                    )}
                  </div>

                  <div className="col-md-6">
                    <label className="form-label fw-bold small text-uppercase required text-primary">
                      Procedure / Surgery Name
                    </label>
                    <input
                      type="text"
                      className={`form-control ${errors.procedure_name ? 'is-invalid' : ''}`}
                      placeholder="e.g. Lower Segment Caesarean Section (LSCS)"
                      value={data.procedure_name}
                      onChange={(e) => {
                        const val = e.target.value;
                        setData((prev) => ({
                          ...prev,
                          procedure_name: val,
                          procedure_done:
                            !prev.procedure_done || prev.procedure_done === prev.procedure_name
                              ? val
                              : prev.procedure_done,
                        }));
                      }}
                      required
                    />
                    {errors.procedure_name && (
                      <div className="invalid-feedback">{errors.procedure_name}</div>
                    )}
                    <div className="form-text">
                      Populates the &quot;Procedure / Surgery Name&quot; field and autocomplete list in Stage 3.
                    </div>
                  </div>

                  <div className="col-md-6">
                    <label className="form-label fw-bold small text-uppercase">
                      Procedure Done / Operation Summary
                    </label>
                    <input
                      type="text"
                      className={`form-control ${errors.procedure_done ? 'is-invalid' : ''}`}
                      placeholder="e.g. Emergency LSCS with Pfannenstiel Incision"
                      value={data.procedure_done}
                      onChange={(e) => setData('procedure_done', e.target.value)}
                    />
                    {errors.procedure_done && (
                      <div className="invalid-feedback">{errors.procedure_done}</div>
                    )}
                  </div>

                  {/* Clinical Metadata */}
                  <div className="col-md-3">
                    <label className="form-label fw-bold small text-uppercase">
                      ICD-10 Code
                    </label>
                    <input
                      type="text"
                      list="tpl-icd10-list"
                      className={`form-control ${errors.icd_code ? 'is-invalid' : ''}`}
                      placeholder="e.g. O82 / N20.1"
                      value={data.icd_code}
                      onChange={(e) => setData('icd_code', e.target.value)}
                    />
                    <datalist id="tpl-icd10-list">
                      {COMMON_ICD10_QUICK_LIST.map((item) => (
                        <option key={item.code} value={item.code}>
                          {item.code} — {item.description}
                        </option>
                      ))}
                    </datalist>
                    {errors.icd_code && <div className="invalid-feedback">{errors.icd_code}</div>}
                  </div>

                  <div className="col-md-5">
                    <label className="form-label fw-bold small text-uppercase">
                      Default Anaesthesia Type
                    </label>
                    <input
                      type="text"
                      list="tpl-anesthesia-list"
                      className={`form-control ${errors.anesthesia_type ? 'is-invalid' : ''}`}
                      placeholder="e.g. Spinal Anaesthesia (SA)"
                      value={data.anesthesia_type}
                      onChange={(e) => setData('anesthesia_type', e.target.value)}
                    />
                    <datalist id="tpl-anesthesia-list">
                      {anesthesiaTypes.map((an) => (
                        <option key={an.id} value={an.name} />
                      ))}
                    </datalist>
                    {errors.anesthesia_type && (
                      <div className="invalid-feedback">{errors.anesthesia_type}</div>
                    )}
                  </div>

                  <div className="col-md-2">
                    <label className="form-label fw-bold small text-uppercase">
                      Est. Blood Loss (ml)
                    </label>
                    <input
                      type="number"
                      min={0}
                      max={20000}
                      className={`form-control ${errors.blood_loss_ml ? 'is-invalid' : ''}`}
                      placeholder="e.g. 150"
                      value={data.blood_loss_ml}
                      onChange={(e) => setData('blood_loss_ml', e.target.value)}
                    />
                    {errors.blood_loss_ml && (
                      <div className="invalid-feedback">{errors.blood_loss_ml}</div>
                    )}
                  </div>

                  <div className="col-md-2 d-flex flex-column justify-content-end gap-1 pb-1">
                    <div className="form-check form-switch">
                      <input
                        id="tplHasStent"
                        type="checkbox"
                        className="form-check-input"
                        checked={data.has_stent}
                        onChange={(e) => {
                          const checked = e.target.checked;
                          setData((prev) => ({
                            ...prev,
                            has_stent: checked,
                            stent_removal_days: checked ? prev.stent_removal_days : '',
                          }));
                        }}
                      />
                      <label htmlFor="tplHasStent" className="form-check-label small fw-semibold">
                        Stent Case
                      </label>
                    </div>
                    <div className="form-check form-switch">
                      <input
                        id="tplIsActive"
                        type="checkbox"
                        className="form-check-input"
                        checked={data.is_active}
                        onChange={(e) => setData('is_active', e.target.checked)}
                      />
                      <label htmlFor="tplIsActive" className="form-check-label small fw-semibold">
                        Active
                      </label>
                    </div>
                  </div>

                  {/* Post-Procedure Follow-up Schedule */}
                  <div className="col-12">
                    <div className="p-3 bg-light rounded-3 border">
                      <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <span className="small fw-bold text-dark text-uppercase">
                          <i className="bi bi-calendar-range text-primary me-1"></i>
                          Post-Procedure Schedule (Days After Date of Procedure)
                        </span>
                        <span className="text-muted small">
                          Auto-loads in Stage 5 (and Stent date in Stage 4) from Date of Procedure
                        </span>
                      </div>
                      <div className="row g-3">
                        <div className="col-6 col-md-3">
                          <label className="form-label fw-semibold small mb-1">
                            Follow-up After (Days)
                          </label>
                          <input
                            type="number"
                            min={0}
                            max={3650}
                            className={`form-control form-control-sm ${errors.follow_up_days ? 'is-invalid' : ''}`}
                            placeholder="e.g. 14"
                            value={data.follow_up_days}
                            onChange={(e) => setData('follow_up_days', e.target.value)}
                          />
                          {errors.follow_up_days && (
                            <div className="invalid-feedback">{errors.follow_up_days}</div>
                          )}
                        </div>

                        <div className="col-6 col-md-3">
                          <label className="form-label fw-semibold small mb-1">
                            Review After (Days)
                          </label>
                          <input
                            type="number"
                            min={0}
                            max={3650}
                            className={`form-control form-control-sm ${errors.review_days ? 'is-invalid' : ''}`}
                            placeholder="e.g. 7"
                            value={data.review_days}
                            onChange={(e) => setData('review_days', e.target.value)}
                          />
                          {errors.review_days && (
                            <div className="invalid-feedback">{errors.review_days}</div>
                          )}
                        </div>

                        <div className="col-6 col-md-3">
                          <label className="form-label fw-semibold small mb-1">
                            Suture Removal (Days)
                          </label>
                          <input
                            type="number"
                            min={0}
                            max={3650}
                            className={`form-control form-control-sm ${errors.suture_removal_days ? 'is-invalid' : ''}`}
                            placeholder="Blank if no suture"
                            value={data.suture_removal_days}
                            onChange={(e) => setData('suture_removal_days', e.target.value)}
                          />
                          {errors.suture_removal_days && (
                            <div className="invalid-feedback">{errors.suture_removal_days}</div>
                          )}
                        </div>

                        <div className="col-6 col-md-3">
                          <label className="form-label fw-semibold small mb-1">
                            Stent Removal (Days)
                          </label>
                          <input
                            type="number"
                            min={0}
                            max={3650}
                            className={`form-control form-control-sm ${errors.stent_removal_days ? 'is-invalid' : ''}`}
                            placeholder="e.g. 30"
                            value={data.stent_removal_days}
                            onChange={(e) => {
                              const val = e.target.value;
                              const num = parseInt(val, 10);
                              setData((prev) => ({
                                ...prev,
                                stent_removal_days: val,
                                has_stent: num > 0 ? true : prev.has_stent,
                              }));
                            }}
                          />
                          {errors.stent_removal_days && (
                            <div className="invalid-feedback">{errors.stent_removal_days}</div>
                          )}
                          <div className="form-text" style={{ fontSize: '10.5px' }}>
                            Auto-checks Stent Case when &gt; 0
                          </div>
                        </div>
                      </div>
                    </div>
                  </div>

                  {/* Operative Section Fields */}
                  <div className="col-md-6">
                    <label className="form-label fw-bold small text-uppercase">
                      Incision / Approach
                    </label>
                    <input
                      type="text"
                      list="tpl-incision-list"
                      className={`form-control ${errors.incision ? 'is-invalid' : ''}`}
                      placeholder="e.g. Suprapubic Transverse (Pfannenstiel / SPT) incision"
                      value={data.incision}
                      onChange={(e) => setData('incision', e.target.value)}
                    />
                    <datalist id="tpl-incision-list">
                      {INCISION_PRESETS.map((inc) => (
                        <option key={inc} value={inc} />
                      ))}
                    </datalist>
                    {errors.incision && <div className="invalid-feedback">{errors.incision}</div>}
                  </div>

                  <div className="col-md-6">
                    <label className="form-label fw-bold small text-uppercase">
                      Operative Findings
                    </label>
                    <input
                      type="text"
                      className={`form-control ${errors.findings ? 'is-invalid' : ''}`}
                      placeholder="Standard intraoperative findings..."
                      value={data.findings}
                      onChange={(e) => setData('findings', e.target.value)}
                    />
                    {errors.findings && <div className="invalid-feedback">{errors.findings}</div>}
                  </div>

                  <div className="col-md-4">
                    <label className="form-label fw-bold small text-uppercase">
                      Complications
                    </label>
                    <input
                      type="text"
                      maxLength={255}
                      className={`form-control ${errors.complications ? 'is-invalid' : ''}`}
                      value={data.complications}
                      onChange={(e) => setData('complications', e.target.value)}
                    />
                    {errors.complications && <div className="invalid-feedback">{errors.complications}</div>}
                  </div>

                  <div className="col-md-4">
                    <label className="form-label fw-bold small text-uppercase">
                      Specimen Sent
                    </label>
                    <input
                      type="text"
                      maxLength={255}
                      className={`form-control ${errors.specimen ? 'is-invalid' : ''}`}
                      value={data.specimen}
                      onChange={(e) => setData('specimen', e.target.value)}
                    />
                    {errors.specimen && <div className="invalid-feedback">{errors.specimen}</div>}
                  </div>

                  <div className="col-md-4">
                    <label className="form-label fw-bold small text-uppercase">
                      Drain Placed
                    </label>
                    <input
                      type="text"
                      maxLength={255}
                      className={`form-control ${errors.drain ? 'is-invalid' : ''}`}
                      value={data.drain}
                      onChange={(e) => setData('drain', e.target.value)}
                    />
                    {errors.drain && <div className="invalid-feedback">{errors.drain}</div>}
                  </div>

                  <div className="col-12">
                    <label className="form-label fw-bold small text-uppercase required">
                      Detailed Operative Procedure Note
                    </label>
                    <textarea
                      rows={6}
                      className={`form-control ${errors.procedure_note ? 'is-invalid' : ''}`}
                      style={{ textAlign: 'justify', lineHeight: 1.55 }}
                      placeholder="Step-by-step standard operative narrative..."
                      value={data.procedure_note}
                      onChange={(e) => setData('procedure_note', e.target.value)}
                      required
                    />
                    {errors.procedure_note && (
                      <div className="invalid-feedback">{errors.procedure_note}</div>
                    )}
                  </div>
                </div>
              </div>

              <div className="modal-footer border-top bg-light">
                <button
                  type="button"
                  className="btn btn-light border"
                  onClick={() => setModalOpen(false)}
                  disabled={processing}
                >
                  Cancel
                </button>
                <button type="submit" className="btn btn-primary px-4" disabled={processing}>
                  <i className="bi bi-check2-circle me-1"></i>
                  {editingTemplate ? 'Update Procedure Template' : 'Save Procedure Template'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </AppLayout>
  );
}
