import React, { useMemo, useRef, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import {
  renderWhatsappTemplateBody,
  WhatsappCategory,
  WhatsappTemplateItem,
} from '../../utils/whatsappFormatter';

interface PlaceholderMeta {
  token: string;
  label: string;
}

interface Props {
  whatsappTemplates: WhatsappTemplateItem[];
  categories: Record<string, string>;
  placeholders: PlaceholderMeta[];
}

const SAMPLE_PATIENT = {
  patient_name: 'MRS. LAKSHMI DEVI',
  uhid: 'UHID-2026-101',
  ip_no: '2026/9901',
  consultant: 'DR. K. AMBIKA JAYAPRAKASH M.S (O&G)',
  diagnosis: 'G2P1L1 FULL TERM NORMAL DELIVERY',
  procedure_done: 'FTND WITH EPISIOTOMY',
  follow_up: 'Visit OPD after 5 days for review.',
};

const CATEGORY_BADGES: Record<string, string> = {
  greeting: 'bg-info-subtle text-info-emphasis border-info-subtle',
  discharge_intimation: 'bg-primary-subtle text-primary border-primary-subtle',
  follow_up_reminder: 'bg-success-subtle text-success border-success-subtle',
  custom: 'bg-secondary-subtle text-secondary border-secondary-subtle',
};

export default function Index({ whatsappTemplates, categories, placeholders }: Props) {
  const [searchQuery, setSearchQuery] = useState('');
  const [categoryFilter, setCategoryFilter] = useState<string>('all');
  const [statusFilter, setStatusFilter] = useState<'all' | 'active' | 'inactive'>('all');

  const [modalOpen, setModalOpen] = useState(false);
  const [editingTemplate, setEditingTemplate] = useState<WhatsappTemplateItem | null>(null);
  const [deletingTemplate, setDeletingTemplate] = useState<WhatsappTemplateItem | null>(null);

  const bodyRef = useRef<HTMLTextAreaElement | null>(null);

  const { data, setData, post, put, processing, reset, errors, clearErrors } = useForm({
    name: '',
    category: 'greeting' as WhatsappCategory,
    description: '',
    body: '',
    sort_order: 0,
    is_active: true,
  });

  const stats = useMemo(() => {
    const active = whatsappTemplates.filter((t) => t.is_active).length;
    const greetings = whatsappTemplates.filter((t) => t.category === 'greeting').length;
    const reminders = whatsappTemplates.filter(
      (t) => t.category === 'follow_up_reminder' || t.category === 'discharge_intimation'
    ).length;
    return {
      total: whatsappTemplates.length,
      active,
      greetings,
      reminders,
    };
  }, [whatsappTemplates]);

  const filteredTemplates = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    return whatsappTemplates.filter((tpl) => {
      if (categoryFilter !== 'all' && tpl.category !== categoryFilter) return false;
      if (statusFilter === 'active' && !tpl.is_active) return false;
      if (statusFilter === 'inactive' && tpl.is_active) return false;
      if (!q) return true;
      return (
        tpl.name.toLowerCase().includes(q) ||
        tpl.slug.toLowerCase().includes(q) ||
        (tpl.description || '').toLowerCase().includes(q) ||
        tpl.body.toLowerCase().includes(q)
      );
    });
  }, [whatsappTemplates, searchQuery, categoryFilter, statusFilter]);

  const openCreateModal = () => {
    clearErrors();
    setEditingTemplate(null);
    reset();
    const maxOrder = whatsappTemplates.reduce((max, t) => Math.max(max, t.sort_order || 0), 0);
    setData({
      name: '',
      category: categoryFilter !== 'all' ? (categoryFilter as WhatsappCategory) : 'greeting',
      description: '',
      body: '',
      sort_order: maxOrder + 1,
      is_active: true,
    });
    setModalOpen(true);
  };

  const openEditModal = (tpl: WhatsappTemplateItem) => {
    clearErrors();
    setEditingTemplate(tpl);
    setData({
      name: tpl.name,
      category: tpl.category,
      description: tpl.description || '',
      body: tpl.body,
      sort_order: tpl.sort_order || 0,
      is_active: tpl.is_active,
    });
    setModalOpen(true);
  };

  const openDuplicateModal = (tpl: WhatsappTemplateItem) => {
    clearErrors();
    setEditingTemplate(null);
    const maxOrder = whatsappTemplates.reduce((max, t) => Math.max(max, t.sort_order || 0), 0);
    setData({
      name: `${tpl.name} (Copy)`,
      category: tpl.category,
      description: tpl.description || '',
      body: tpl.body,
      sort_order: maxOrder + 1,
      is_active: true,
    });
    setModalOpen(true);
  };

  const insertToken = (token: string) => {
    const el = bodyRef.current;
    if (!el) {
      setData('body', data.body ? `${data.body} ${token}` : token);
      return;
    }
    const start = el.selectionStart ?? data.body.length;
    const end = el.selectionEnd ?? data.body.length;
    const next = data.body.slice(0, start) + token + data.body.slice(end);
    setData('body', next);
    window.requestAnimationFrame(() => {
      el.focus();
      el.setSelectionRange(start + token.length, start + token.length);
    });
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (editingTemplate) {
      put(`/whatsapp-templates/${editingTemplate.id}`, {
        preserveScroll: true,
        onSuccess: () => setModalOpen(false),
      });
    } else {
      post('/whatsapp-templates', {
        preserveScroll: true,
        onSuccess: () => setModalOpen(false),
      });
    }
  };

  const handleToggle = (tpl: WhatsappTemplateItem) => {
    router.patch(`/whatsapp-templates/${tpl.id}/toggle`, {}, { preserveScroll: true });
  };

  const confirmDelete = () => {
    if (!deletingTemplate) return;
    router.delete(`/whatsapp-templates/${deletingTemplate.id}`, {
      preserveScroll: true,
      onFinish: () => setDeletingTemplate(null),
    });
  };

  const livePreviewText = useMemo(
    () => renderWhatsappTemplateBody(data.body, SAMPLE_PATIENT),
    [data.body]
  );

  return (
    <AppLayout>
      <Head title="WhatsApp Templates — Guru Hospital" />

      <div className="d-flex flex-column gap-3">
        {/* Header */}
        <div className="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
          <div>
            <h1 className="h4 fw-bold text-dark mb-1">
              <i className="bi bi-chat-square-text text-success me-2"></i>
              WhatsApp Message Templates
            </h1>
            <p className="text-muted small mb-0">
              Create, edit, activate, or remove reusable patient WhatsApp templates with auto-filled fields for direct messages and bulk greetings.
            </p>
          </div>

          <div className="d-flex flex-wrap gap-2 flex-shrink-0">
            <Link href="/whatsapp" className="btn btn-outline-secondary btn-sm">
              <i className="bi bi-whatsapp text-success me-1"></i> Back to WhatsApp Hub
            </Link>
            <button type="button" onClick={openCreateModal} className="btn btn-success btn-sm fw-semibold px-3">
              <i className="bi bi-plus-lg me-1"></i> New WhatsApp Template
            </button>
          </div>
        </div>

        {/* KPI Cards */}
        <div className="row g-2 g-md-3">
          <div className="col-6 col-md-3">
            <div className="bg-white rounded-3 border shadow-sm p-3 h-100">
              <div className="text-muted small fw-semibold text-uppercase">Total Templates</div>
              <div className="fs-4 fw-bold text-dark mt-1">{stats.total}</div>
            </div>
          </div>
          <div className="col-6 col-md-3">
            <div className="bg-white rounded-3 border shadow-sm p-3 h-100">
              <div className="text-muted small fw-semibold text-uppercase">Active</div>
              <div className="fs-4 fw-bold text-success mt-1">{stats.active}</div>
            </div>
          </div>
          <div className="col-6 col-md-3">
            <div className="bg-white rounded-3 border shadow-sm p-3 h-100">
              <div className="text-muted small fw-semibold text-uppercase">Greetings</div>
              <div className="fs-4 fw-bold text-info mt-1">{stats.greetings}</div>
            </div>
          </div>
          <div className="col-6 col-md-3">
            <div className="bg-white rounded-3 border shadow-sm p-3 h-100">
              <div className="text-muted small fw-semibold text-uppercase">Clinical &amp; Reminders</div>
              <div className="fs-4 fw-bold text-primary mt-1">{stats.reminders}</div>
            </div>
          </div>
        </div>

        {/* Filters */}
        <div className="bg-white rounded-3 border shadow-sm p-3">
          <div className="row g-2 align-items-center">
            <div className="col-12 col-md-5">
              <div className="input-group input-group-sm">
                <span className="input-group-text bg-light border-end-0 text-muted">
                  <i className="bi bi-search"></i>
                </span>
                <input
                  type="search"
                  className="form-control border-start-0"
                  placeholder="Search template name, slug, or message..."
                  value={searchQuery}
                  onChange={(e) => setSearchQuery(e.target.value)}
                />
              </div>
            </div>

            <div className="col-6 col-md-4">
              <select
                className="form-select form-select-sm"
                value={categoryFilter}
                onChange={(e) => setCategoryFilter(e.target.value)}
              >
                <option value="all">All Categories</option>
                {Object.entries(categories).map(([key, label]) => (
                  <option key={key} value={key}>
                    {label}
                  </option>
                ))}
              </select>
            </div>

            <div className="col-6 col-md-3">
              <select
                className="form-select form-select-sm"
                value={statusFilter}
                onChange={(e) => setStatusFilter(e.target.value as 'all' | 'active' | 'inactive')}
              >
                <option value="all">All Statuses</option>
                <option value="active">Active Only</option>
                <option value="inactive">Inactive Only</option>
              </select>
            </div>
          </div>
        </div>

        {/* Templates List (Desktop Table + Mobile Cards) */}
        <div className="bg-white rounded-3 border shadow-sm overflow-hidden">
          {filteredTemplates.length === 0 ? (
            <div className="p-5 text-center text-muted">
              <i className="bi bi-chat-square-dots fs-2 d-block mb-2 opacity-50"></i>
              <div className="fw-semibold text-dark">No WhatsApp templates match your filters.</div>
              <button type="button" onClick={openCreateModal} className="btn btn-sm btn-outline-success mt-2">
                Create New Template
              </button>
            </div>
          ) : (
            <>
              {/* Desktop / Tablet Table */}
              <div className="table-responsive d-none d-md-block">
                <table className="table table-hover align-middle mb-0" style={{ fontSize: '0.86rem' }}>
                  <thead className="table-light text-muted small text-uppercase">
                    <tr>
                      <th style={{ width: 64 }}>Order</th>
                      <th>Template Name</th>
                      <th>Category</th>
                      <th>Message Content</th>
                      <th>Status</th>
                      <th className="text-end">Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    {filteredTemplates.map((tpl) => {
                      const badgeCls = CATEGORY_BADGES[tpl.category] || CATEGORY_BADGES.custom;
                      return (
                        <tr key={tpl.id}>
                          <td className="font-monospace text-muted">#{tpl.sort_order}</td>
                          <td>
                            <div className="fw-bold text-dark">{tpl.name}</div>
                            {tpl.description && (
                              <div className="small text-muted">{tpl.description}</div>
                            )}
                            <div className="font-monospace text-secondary" style={{ fontSize: '0.72rem' }}>
                              {tpl.slug}
                            </div>
                          </td>
                          <td>
                            <span className={`badge border ${badgeCls}`}>
                              {tpl.category_label || categories[tpl.category] || tpl.category}
                            </span>
                          </td>
                          <td style={{ maxWidth: 380 }}>
                            <div
                              className="small text-dark"
                              style={{
                                whiteSpace: 'pre-wrap',
                                display: '-webkit-box',
                                WebkitLineClamp: 3,
                                WebkitBoxOrient: 'vertical',
                                overflow: 'hidden',
                                overflowWrap: 'anywhere',
                              }}
                            >
                              {tpl.body}
                            </div>
                          </td>
                          <td>
                            <button
                              type="button"
                              onClick={() => handleToggle(tpl)}
                              className={`btn btn-xs badge border ${
                                tpl.is_active
                                  ? 'bg-success-subtle text-success border-success-subtle'
                                  : 'bg-light text-secondary border-secondary-subtle'
                              }`}
                              title="Click to toggle Active / Inactive"
                            >
                              {tpl.is_active ? 'Active' : 'Inactive'}
                            </button>
                          </td>
                          <td className="text-end">
                            <div className="d-inline-flex gap-1">
                              <button
                                type="button"
                                onClick={() => openEditModal(tpl)}
                                className="btn btn-sm btn-outline-primary"
                                title="Edit template"
                              >
                                <i className="bi bi-pencil-square"></i>
                              </button>
                              <button
                                type="button"
                                onClick={() => openDuplicateModal(tpl)}
                                className="btn btn-sm btn-outline-secondary"
                                title="Duplicate template"
                              >
                                <i className="bi bi-copy"></i>
                              </button>
                              <button
                                type="button"
                                onClick={() => setDeletingTemplate(tpl)}
                                className="btn btn-sm btn-outline-danger"
                                title="Delete template"
                              >
                                <i className="bi bi-trash"></i>
                              </button>
                            </div>
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>

              {/* Mobile Cards */}
              <div className="d-md-none d-flex flex-column divide-y">
                {filteredTemplates.map((tpl) => {
                  const badgeCls = CATEGORY_BADGES[tpl.category] || CATEGORY_BADGES.custom;
                  return (
                    <div key={tpl.id} className="p-3 border-bottom d-flex flex-column gap-2">
                      <div className="d-flex justify-content-between align-items-start gap-2">
                        <div>
                          <div className="fw-bold text-dark">{tpl.name}</div>
                          {tpl.description && <div className="small text-muted">{tpl.description}</div>}
                        </div>
                        <button
                          type="button"
                          onClick={() => handleToggle(tpl)}
                          className={`badge border flex-shrink-0 ${
                            tpl.is_active
                              ? 'bg-success-subtle text-success border-success-subtle'
                              : 'bg-light text-secondary'
                          }`}
                        >
                          {tpl.is_active ? 'Active' : 'Inactive'}
                        </button>
                      </div>

                      <div>
                        <span className={`badge border ${badgeCls}`}>
                          {tpl.category_label || categories[tpl.category] || tpl.category}
                        </span>
                      </div>

                      <div
                        className="p-2 bg-light rounded border small text-dark"
                        style={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}
                      >
                        {tpl.body}
                      </div>

                      <div className="d-flex gap-2 justify-content-end pt-1">
                        <button
                          type="button"
                          onClick={() => openEditModal(tpl)}
                          className="btn btn-sm btn-outline-primary py-1 px-2"
                        >
                          <i className="bi bi-pencil-square me-1"></i> Edit
                        </button>
                        <button
                          type="button"
                          onClick={() => openDuplicateModal(tpl)}
                          className="btn btn-sm btn-outline-secondary py-1 px-2"
                        >
                          <i className="bi bi-copy me-1"></i> Copy
                        </button>
                        <button
                          type="button"
                          onClick={() => setDeletingTemplate(tpl)}
                          className="btn btn-sm btn-outline-danger py-1 px-2"
                        >
                          <i className="bi bi-trash me-1"></i> Delete
                        </button>
                      </div>
                    </div>
                  );
                })}
              </div>
            </>
          )}
        </div>
      </div>

      {/* Create / Edit Modal */}
      {modalOpen && (
        <div
          className="modal d-block"
          tabIndex={-1}
          role="dialog"
          style={{ backgroundColor: 'rgba(15, 23, 42, 0.55)', zIndex: 1060 }}
        >
          <div className="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <form onSubmit={handleSubmit} className="modal-content border-0 shadow-lg" style={{ borderRadius: '14px' }}>
              <div className="modal-header border-0 pb-2">
                <h5 className="modal-title fw-bold text-dark">
                  <i className="bi bi-chat-square-text text-success me-2"></i>
                  {editingTemplate ? `Edit Template — ${editingTemplate.name}` : 'Create WhatsApp Template'}
                </h5>
                <button
                  type="button"
                  className="btn-close"
                  onClick={() => !processing && setModalOpen(false)}
                  aria-label="Close"
                />
              </div>

              <div className="modal-body pt-2 d-flex flex-column gap-3">
                <div className="row g-2">
                  <div className="col-12 col-md-6">
                    <label className="form-label small fw-semibold mb-1">Template Name *</label>
                    <input
                      type="text"
                      className={`form-control form-control-sm ${errors.name ? 'is-invalid' : ''}`}
                      value={data.name}
                      onChange={(e) => setData('name', e.target.value)}
                      placeholder="e.g. Diwali Greeting 2026"
                      maxLength={120}
                      required
                    />
                    {errors.name && <div className="invalid-feedback">{errors.name}</div>}
                  </div>

                  <div className="col-6 col-md-4">
                    <label className="form-label small fw-semibold mb-1">Category *</label>
                    <select
                      className={`form-select form-select-sm ${errors.category ? 'is-invalid' : ''}`}
                      value={data.category}
                      onChange={(e) => setData('category', e.target.value as WhatsappCategory)}
                    >
                      {Object.entries(categories).map(([key, label]) => (
                        <option key={key} value={key}>
                          {label}
                        </option>
                      ))}
                    </select>
                    {errors.category && <div className="invalid-feedback">{errors.category}</div>}
                  </div>

                  <div className="col-6 col-md-2">
                    <label className="form-label small fw-semibold mb-1">Sort Order</label>
                    <input
                      type="number"
                      min={0}
                      max={9999}
                      className="form-control form-control-sm"
                      value={data.sort_order}
                      onChange={(e) => setData('sort_order', Number(e.target.value) || 0)}
                    />
                  </div>
                </div>

                <div className="row g-2 align-items-center">
                  <div className="col-12 col-md-9">
                    <label className="form-label small fw-semibold mb-1">Short Description (Optional)</label>
                    <input
                      type="text"
                      className="form-control form-control-sm"
                      value={data.description}
                      onChange={(e) => setData('description', e.target.value)}
                      placeholder="When staff should pick this template..."
                      maxLength={255}
                    />
                  </div>

                  <div className="col-12 col-md-3 pt-md-4">
                    <div className="form-check form-switch">
                      <input
                        id="wa-tpl-active"
                        type="checkbox"
                        className="form-check-input"
                        checked={data.is_active}
                        onChange={(e) => setData('is_active', e.target.checked)}
                      />
                      <label htmlFor="wa-tpl-active" className="form-check-label small fw-semibold">
                        Active
                      </label>
                    </div>
                  </div>
                </div>

                <div>
                  <div className="d-flex flex-wrap justify-content-between align-items-center gap-1 mb-1">
                    <label className="form-label small fw-semibold mb-0">
                      Message Body *{' '}
                      <span className="text-muted fw-normal">({data.body.length}/4000 chars)</span>
                    </label>
                    <div className="d-flex flex-wrap gap-1">
                      {placeholders.map((ph) => (
                        <button
                          key={ph.token}
                          type="button"
                          onClick={() => insertToken(ph.token)}
                          className="btn btn-xs btn-light border py-0 px-2"
                          style={{ fontSize: '0.72rem' }}
                          title={`Insert ${ph.label}`}
                        >
                          +{ph.token}
                        </button>
                      ))}
                    </div>
                  </div>
                  <textarea
                    ref={bodyRef}
                    rows={5}
                    maxLength={4000}
                    required
                    className={`form-control form-control-sm ${errors.body ? 'is-invalid' : ''}`}
                    value={data.body}
                    onChange={(e) => setData('body', e.target.value)}
                    placeholder="Type WhatsApp template message using *bold* and placeholders like {patient_name}..."
                  />
                  {errors.body && <div className="invalid-feedback">{errors.body}</div>}
                </div>

                <div className="p-3 bg-light rounded-3 border">
                  <div className="small fw-bold text-dark mb-2">
                    <i className="bi bi-whatsapp text-success me-1"></i> Live Patient Preview
                  </div>
                  <div
                    className="rounded-3 p-3 small shadow-sm"
                    style={{
                      backgroundColor: '#dcfce7',
                      border: '1px solid #bbf7d0',
                      whiteSpace: 'pre-wrap',
                      overflowWrap: 'anywhere',
                      color: '#0f172a',
                    }}
                  >
                    {livePreviewText || 'Your formatted patient WhatsApp message preview will appear here.'}
                  </div>
                </div>
              </div>

              <div className="modal-footer border-0 pt-2">
                <button
                  type="button"
                  className="btn btn-sm btn-light border"
                  disabled={processing}
                  onClick={() => setModalOpen(false)}
                >
                  Cancel
                </button>
                <button type="submit" className="btn btn-sm btn-success fw-semibold px-3" disabled={processing}>
                  {processing ? (
                    <>
                      <span className="spinner-border spinner-border-sm me-2" role="status" />
                      Saving...
                    </>
                  ) : editingTemplate ? (
                    'Update Template'
                  ) : (
                    'Create Template'
                  )}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Delete Confirmation Modal */}
      {deletingTemplate && (
        <div
          className="modal d-block"
          tabIndex={-1}
          role="dialog"
          style={{ backgroundColor: 'rgba(15, 23, 42, 0.55)', zIndex: 1065 }}
        >
          <div className="modal-dialog modal-dialog-centered">
            <div className="modal-content border-0 shadow-lg" style={{ borderRadius: '14px' }}>
              <div className="modal-header border-0 pb-0">
                <h5 className="modal-title fw-bold text-danger">
                  <i className="bi bi-trash me-2"></i> Delete WhatsApp Template
                </h5>
                <button
                  type="button"
                  className="btn-close"
                  onClick={() => setDeletingTemplate(null)}
                  aria-label="Close"
                />
              </div>
              <div className="modal-body small text-muted">
                Are you sure you want to permanently remove template{' '}
                <strong className="text-dark">{deletingTemplate.name}</strong>? Existing sent logs remain unchanged.
              </div>
              <div className="modal-footer border-0 pt-0">
                <button
                  type="button"
                  className="btn btn-sm btn-light border"
                  onClick={() => setDeletingTemplate(null)}
                >
                  Cancel
                </button>
                <button type="button" className="btn btn-sm btn-danger fw-semibold px-3" onClick={confirmDelete}>
                  Confirm Delete
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </AppLayout>
  );
}
