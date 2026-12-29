import { useState, useEffect } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import ActionDropdown, {
  buildEditStageMenuItems,
  buildPdfDownloadMenuItems,
} from './ActionDropdown';
import DischargeIntimationModal from './DischargeIntimationModal';
import DigitalDischargeSummaryPreview, {
  DigitalSummaryPayload,
} from './DigitalDischargeSummaryPreview';
import { resolveMrdNo } from '../utils/inputNormalizers';
import {
  ClinicalWorkflowType,
  DischargeSummaryFormat,
  formatPaymentSummary,
  formatSummaryFormatShortLabel,
  getClinicalWorkflowOption,
  splitPostoperativeOrderLines,
} from '../utils/dischargeFormatter';
import { isNaturalDeliveryCase } from '../utils/deliveryMode';
import {
  formatBabyBirthTime,
  formatDate,
  formatDateTime,
  formatMrdDateTime,
  formatOtSurgeryDateTime,
} from '../utils/dateFormatter';
import { PreviewDocTab, PreviewEngineMode } from '../utils/documentPreviewModal';

export interface PreviewNewborn {
  id?: number;
  baby_identifier?: string;
  sex?: string;
  birth_weight_kg?: number;
  discharge_weight_kg?: number;
  birth_at?: string;
  apgar_1_min?: string;
  apgar_5_min?: string;
  gestational_age_weeks?: number;
  neonatal_care?: string;
  notes?: string;
  birth_vaccines?: string[];
  vaccine_date?: string;
  vaccine_dates?: Record<string, string>;
}

export interface PreviewUser {
  id: number;
  name: string;
  role: string;
  doctor_reg_no?: string;
}

export interface PreviewApproval {
  id: number;
  action: string;
  notes_or_correction_reason?: string;
  created_at?: string;
  performer?: PreviewUser;
  user_role?: string;
}

export interface PreviewRevision {
  id: number;
  revision_number: number;
  approved_at?: string;
  created_at?: string;
  approver?: PreviewUser;
}

export interface PreviewAdmission {
  id: number;
  patient_name: string;
  attender_name?: string;
  attender_relation?: string;
  uhid: string;
  ip_no: string;
  picme_no?: string;
  age?: string;
  sex?: string;
  address?: string;
  address_line1?: string;
  address_line2?: string;
  address_line3?: string;
  contact?: string;
  admission_at?: string;
  discharge_at?: string;
  procedure_at?: string;
  consultant?: string;
  department?: string;
  ward_room_no?: string;
  mrd_no?: string;
  icd_code?: string;
  payment_mode?: string;
  insurance_type?: string;
  insurance_company?: string;
  policy_number?: string;
  pre_auth_no?: string;
  pre_auth_status?: string;
  approved_amount?: string | number;
  policy_holder_name?: string;
  policy_holder_relation?: string;
  policy_validity?: string;
  status: string;
  format: DischargeSummaryFormat;
  surgery_type: ClinicalWorkflowType;
  procedure_name?: string;
  procedure_done?: string;
  surgeon?: string;
  assisted_surgeon?: string;
  anaesthetist?: string;
  assisted_anaesthetist?: string;
  assisted_by?: string;
  assistant?: string;
  staff_nurse?: string;
  ot_technician?: string;
  anaesthesia_type?: string;
  pediatrician_name?: string;
  diagnosis: string;
  clinical_history?: string;
  examination?: string;
  procedure_note?: string;
  incision?: string;
  findings?: string;
  complications?: string;
  blood_loss_ml?: number;
  specimen?: string;
  drain?: string;
  postoperative_orders?: string;
  post_operative_diagnosis?: string;
  treatment_course?: string;
  treatment_given?: string;
  investigations?: string;
  vital_bp?: string;
  vital_pulse?: string;
  vital_spo2?: string;
  discharge_condition?: string;
  condition_at_discharge?: string;
  discharge_bp?: string;
  discharge_pulse?: string;
  discharge_spo2?: string;
  medication_orders?: string;
  discharge_advice?: string;
  post_surgery_diet?: string;
  post_surgery_activity?: string;
  follow_up?: string;
  suture_removal_date?: string;
  stent_removal_date?: string;
  handover_name?: string;
  emergency_instructions?: string;
  rejection_reason?: string;
  created_at?: string;
  approved_at?: string;
  approver?: PreviewUser;
  creator?: PreviewUser;
  newborns: PreviewNewborn[];
  approvals: PreviewApproval[];
  revisions: PreviewRevision[];
}

export interface DocumentPackPayload {
  admission: PreviewAdmission;
  digitalSummary?: DigitalSummaryPayload;
  initialDoc?: PreviewDocTab | string;
  initialMode?: PreviewEngineMode;
}

interface DocumentPackContentProps extends DocumentPackPayload {
  isModal?: boolean;
  onClose?: () => void;
  onStatusChanged?: () => void;
}

export default function DocumentPackContent({
  admission,
  digitalSummary,
  initialDoc = 'all',
  initialMode = 'sheet',
  isModal = false,
  onClose,
  onStatusChanged,
}: DocumentPackContentProps) {
  const { auth } = usePage<{ auth: { user: any } }>().props;
  const user = auth?.user;

  const [activeDoc, setActiveDoc] = useState<string>(initialDoc || 'all');
  const [viewMode, setViewMode] = useState<PreviewEngineMode>(initialMode || 'sheet');
  const [mobileActionsOpen, setMobileActionsOpen] = useState(false);
  const [returnModalOpen, setReturnModalOpen] = useState(false);
  const [revisionModalOpen, setRevisionModalOpen] = useState(false);
  const [intimationModalOpen, setIntimationModalOpen] = useState(false);

  const otRawNote = (admission.procedure_note || '').trim();
  const otMatRegex =
    /\r?\n[ \t]*((?:MATERIALS?\s+FORWARDED(?:\s+TO\s+[^\r\n:]*)?|SPECIMEN(?:S)?\s+(?:SENT|FORWARDED)[^\r\n:]*)\s*:?)[ \t]*\r?\n+([\s\S]+)$/i;
  const otMatMatch = otRawNote ? otRawNote.match(otMatRegex) : null;
  const otProcedureNote = otMatMatch
    ? otRawNote.slice(0, otMatMatch.index).trimEnd()
    : otRawNote;
  const otExtractedMaterials = otMatMatch ? otMatMatch[2].trim() : '';
  const otMaterialsText = Array.from(
    new Set(
      [(admission.specimen || '').trim(), otExtractedMaterials].filter(Boolean)
    )
  ).join('\n');
  const otPostopOrderItems = splitPostoperativeOrderLines(admission.postoperative_orders)
    .map((line) =>
      line
        .trim()
        .replace(/^(?:[*•\-–—]+|\(\d+\)|#?\d+[\.\)\-:])\s*/u, '')
        .trim()
    )
    .map((line) =>
      line.includes('|')
        ? line
            .split('|')
            .map((p) => p.trim())
            .filter(Boolean)
            .join(' — ')
        : line
    )
    .filter(Boolean);
  const otStamp =
    digitalSummary?.operation_doctor_stamp_details !== undefined
      ? digitalSummary.operation_doctor_stamp_details
      : digitalSummary?.doctor_stamp_details ?? null;

  useEffect(() => {
    setActiveDoc(initialDoc || 'all');
  }, [admission.id, initialDoc]);

  useEffect(() => {
    setViewMode(initialMode || 'sheet');
  }, [admission.id, initialMode]);

  useEffect(() => {
    if (isModal) return;
    const allowedAutoDownloads = new Set([
      'pack',
      'discharge-summary',
      'discharge_summary',
      'discharge-summary-a4',
      'discharge_summary_a4',
      'operation-notes',
      'operation_notes',
      'mrd-form',
      'mrd_form',
    ]);
    const params = new URLSearchParams(window.location.search);
    const autoDownload = (params.get('auto_download') || '').trim().toLowerCase();
    if (autoDownload && allowedAutoDownloads.has(autoDownload)) {
      const downloadUrl = `/admissions/${admission.id}/documents/pdf/${encodeURIComponent(autoDownload)}`;
      const link = document.createElement('a');
      link.href = downloadUrl;
      link.setAttribute('download', '');
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
    }
  }, [admission.id, isModal]);

  const getDocTitle = (doc: string) => {
    switch (doc) {
      case 'discharge_summary':
        return '1. Discharge Summary';
      case 'operation_notes':
        return isMedical ? '2. Medical / Clinical Procedure Notes' : '2. Operation Theatre Notes';
      case 'mrd_form':
        return '3. MRD Inpatient Form';
      default:
        return 'Complete 3-in-1 Dossier Pack';
    }
  };

  const getPdfRouteType = (doc: string) => {
    switch (doc) {
      case 'discharge_summary':
        return 'discharge-summary';
      case 'operation_notes':
        return 'operation-notes';
      case 'mrd_form':
        return 'mrd-form';
      default:
        return 'pack';
    }
  };

  const isDraft = admission.status === 'draft';
  const isReturned = admission.status === 'returned_for_correction';
  const isReady = admission.status === 'ready_for_review';
  const canBeEdited = isDraft || isReturned;

  const handleSubmitReview = (e: React.FormEvent) => {
    e.preventDefault();
    if (confirm('Submit this document pack for clinical review by a doctor?')) {
      router.post(
        `/admissions/${admission.id}/documents/submit-review`,
        isModal ? { stay: 1 } : {},
        {
          preserveScroll: true,
          onSuccess: () => onStatusChanged?.(),
        }
      );
    }
  };

  const handleApprove = (e: React.FormEvent) => {
    e.preventDefault();
    if (confirm('Are you sure you want to clinically approve this complete document pack?')) {
      router.post(
        `/admissions/${admission.id}/documents/approve`,
        isModal ? { stay: 1 } : {},
        {
          preserveScroll: true,
          onSuccess: () => onStatusChanged?.(),
        }
      );
    }
  };

  const isNatDel = isNaturalDeliveryCase(admission);
  const isMedical = admission.surgery_type === 'medical';

  const getStatusBadgeClass = (status: string) => {
    switch (status) {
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

  const editStageItems = buildEditStageMenuItems(admission.id).map((item) =>
    item.type === 'inertia' && isModal
      ? {
          type: 'button' as const,
          label: item.label,
          iconClass: item.iconClass,
          className: item.className,
          onClick: () => {
            onClose?.();
            router.visit(item.href);
          },
        }
      : item
  );

  const controlsHeader = (
    <>
      <div className="d-flex flex-wrap justify-content-between align-items-start gap-2 gap-md-3">
        <div className="d-flex justify-content-between align-items-start gap-2 w-100 w-md-auto min-w-0 flex-grow-1">
          <div className="min-w-0 flex-grow-1">
            <div className="d-flex flex-wrap align-items-center gap-1 gap-md-2 mb-1">
              <h3
                className={`${isModal ? 'h5' : 'h4'} fw-bold mb-0 text-dark`}
                style={{ letterSpacing: '-0.02em' }}
              >
                {admission.patient_name}
              </h3>
              <span className="badge bg-light text-dark border">IP: {admission.ip_no}</span>
              <span className="badge bg-light text-muted border d-none d-sm-inline-block">UHID: {admission.uhid}</span>
              <span className={`badge ${getStatusBadgeClass(admission.status)} text-uppercase`}>
                {admission.status.replace(/_/g, ' ')}
              </span>
            </div>
            <div className={`text-muted small ${isModal ? 'd-none d-md-block' : ''}`}>
              Format:{' '}
              <strong className="text-uppercase text-dark">
                {formatSummaryFormatShortLabel(admission.format)}
              </strong>{' '}
              &bull; Workflow:{' '}
              <strong className="text-dark">
                {admission.surgery_type === 'delivery'
                  ? `Delivery / Obstetric (${admission.newborns?.length || 0} baby)`
                  : getClinicalWorkflowOption(admission.surgery_type)?.formLabel ?? 'Other Surgery'}
              </strong>{' '}
              &bull; Consultant:{' '}
              <strong className="text-dark">{admission.consultant || 'Not recorded'}</strong>
            </div>
          </div>

          {isModal && (
            <div className="d-flex d-md-none align-items-center gap-1 flex-shrink-0">
              <button
                type="button"
                className={`btn btn-sm ${mobileActionsOpen ? 'btn-primary' : 'btn-outline-secondary'}`}
                onClick={() => setMobileActionsOpen((prev) => !prev)}
                aria-expanded={mobileActionsOpen}
                title="Toggle Patient Actions & Downloads"
              >
                <i className="bi bi-sliders me-1"></i>Actions
              </button>
              {onClose && (
                <button
                  type="button"
                  className="btn btn-sm btn-dark"
                  onClick={onClose}
                  aria-label="Close Preview Modal"
                  title="Close Preview"
                >
                  <i className="bi bi-x-lg"></i>
                </button>
              )}
            </div>
          )}
        </div>

        <div className={`d-flex flex-wrap align-items-center gap-2 ${isModal && !mobileActionsOpen ? 'd-none d-md-flex' : ''}`}>
          {!isModal && (
            <Link href="/admissions" prefetch className="btn btn-sm btn-outline-secondary">
              <i className="bi bi-arrow-left me-1"></i> Back
            </Link>
          )}

          {isModal ? (
            <button
              type="button"
              className="btn btn-sm btn-outline-secondary"
              onClick={() => {
                onClose?.();
                router.visit(`/documents/${admission.id}/history`);
              }}
            >
              <i className="bi bi-clock-history me-1"></i> Audit Trail
            </button>
          ) : (
            <Link href={`/documents/${admission.id}/history`} prefetch className="btn btn-sm btn-outline-secondary">
              <i className="bi bi-clock-history me-1"></i> Audit Trail
            </Link>
          )}

          {canBeEdited && user?.can_edit && (
            <ActionDropdown
              groupClassName="btn-group btn-group-sm"
              toggleTitle="Toggle Sub-Forms"
              fontSize="12.5px"
              items={editStageItems}
              primaryAction={
                isModal ? (
                  <button
                    type="button"
                    className="btn btn-sm btn-outline-secondary"
                    onClick={() => {
                      onClose?.();
                      router.visit(`/admissions/${admission.id}/edit`);
                    }}
                  >
                    <i className="bi bi-pencil me-1"></i> Edit Data
                  </button>
                ) : (
                  <Link href={`/admissions/${admission.id}/edit`} prefetch className="btn btn-sm btn-outline-secondary">
                    <i className="bi bi-pencil me-1"></i> Edit Data
                  </Link>
                )
              }
            />
          )}

          {(isDraft || isReturned) && (
            <form onSubmit={handleSubmitReview} className="d-inline">
              <button type="submit" className="btn btn-sm btn-info text-white fw-semibold">
                <i className="bi bi-send-check me-1"></i> Submit for Review
              </button>
            </form>
          )}

          {isReady && user?.can_approve && (
            <>
              <button
                type="button"
                className="btn btn-sm btn-danger"
                onClick={() => setReturnModalOpen(true)}
              >
                <i className="bi bi-arrow-return-left me-1"></i> Return for Correction
              </button>
              <form onSubmit={handleApprove} className="d-inline">
                <button type="submit" className="btn btn-sm btn-success fw-semibold">
                  <i className="bi bi-check2-circle me-1"></i> Clinically Approve Pack
                </button>
              </form>
            </>
          )}

          <ActionDropdown
            groupClassName="btn-group btn-group-sm shadow-sm"
            toggleClassName="btn btn-sm btn-primary dropdown-toggle dropdown-toggle-split"
            toggleTitle="Toggle PDF Options"
            fontSize="12.5px"
            items={buildPdfDownloadMenuItems(
              admission.id,
              'Separate PDF Documents',
              () => setIntimationModalOpen(true)
            )}
            primaryAction={
              <a
                href={`/admissions/${admission.id}/documents/pdf/discharge-summary`}
                target="_blank"
                rel="noreferrer"
                className="btn btn-sm btn-primary fw-semibold d-inline-flex align-items-center gap-1"
                title="Generate and download Digital Discharge Summary PDF"
              >
                <i className="bi bi-file-earmark-medical me-1"></i> 1. Discharge Summary PDF
              </a>
            }
          />

          <button
            type="button"
            className="btn btn-sm btn-outline-success d-inline-flex align-items-center gap-1 shadow-sm"
            onClick={() => setIntimationModalOpen(true)}
            title="Send on WhatsApp Web or copy formatted discharge message"
          >
            <i className="bi bi-whatsapp"></i> WhatsApp / Message
          </button>

          {(user?.is_admin || user?.role === 'doctor') && (
            <button
              type="button"
              className="btn btn-sm btn-outline-secondary"
              onClick={() => setRevisionModalOpen(true)}
            >
              <i className="bi bi-pencil-square me-1"></i> Create Revision
            </button>
          )}

          <button
            type="button"
            className="btn btn-sm btn-outline-secondary"
            onClick={() => window.print()}
          >
            <i className="bi bi-printer me-1"></i> Print
          </button>

          {isModal && onClose && (
            <button
              type="button"
              className="btn btn-sm btn-dark d-none d-md-inline-flex align-items-center gap-1 ms-md-1"
              onClick={onClose}
              aria-label="Close Preview Modal"
              title="Close Preview (Esc)"
            >
              <i className="bi bi-x-lg"></i>
              <span>Close</span>
            </button>
          )}
        </div>
      </div>

      {isReturned && admission.rejection_reason && (
        <div className="alert alert-danger mt-2 mb-0 py-2">
          <strong>
            <i className="bi bi-exclamation-triangle-fill me-1"></i> Correction Reason:
          </strong>{' '}
          {admission.rejection_reason}
        </div>
      )}

      {isReady && (
        <div className="alert alert-info mt-2 mb-0 py-2">
          <i className="bi bi-info-circle-fill me-1"></i> This document pack has been submitted for
          clinical review. Authorized clinicians can approve or return it for correction.
        </div>
      )}

      <div className={`alert alert-success mt-2 mb-0 py-2 flex-wrap align-items-center justify-content-between gap-2 ${isModal && !mobileActionsOpen ? 'd-none d-md-flex' : 'd-flex'}`}>
        <div className="small">
          <i className="bi bi-check-circle-fill me-1 text-success"></i>{' '}
          <strong>Documents Ready for Download:</strong> Complete discharge documentation is ready for direct PDF download without needing approval.
        </div>
        <div className="d-flex flex-wrap gap-2">
          <button
            type="button"
            onClick={() => setIntimationModalOpen(true)}
            className="btn btn-sm btn-success fw-semibold d-inline-flex align-items-center gap-1 shadow-sm"
            title="Send via WhatsApp Web or copy formatted discharge message"
          >
            <i className="bi bi-whatsapp me-1"></i> WhatsApp / Copy Message
          </button>
          <a
            href={`/admissions/${admission.id}/documents/pdf/discharge-summary`}
            className="btn btn-sm btn-outline-success fw-semibold"
            target="_blank"
            rel="noreferrer"
          >
            <i className="bi bi-download me-1"></i> Discharge Summary PDF
          </a>
          <a
            href={`/admissions/${admission.id}/documents/pdf/pack`}
            className="btn btn-sm btn-outline-dark fw-semibold"
            target="_blank"
            rel="noreferrer"
          >
            <i className="bi bi-collection me-1"></i> Complete Pack PDF
          </a>
        </div>
      </div>
    </>
  );

  const selectorBar = (
    <div className="d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div className="d-flex flex-wrap align-items-center gap-2">
        <span
          className="text-muted small fw-bold text-uppercase me-1"
          style={{ fontSize: '10.5px', letterSpacing: '0.04em' }}
        >
          Preview Document:
        </span>
        <div className="btn-group btn-group-sm fg-mobile-wrap-group" role="group">
          <button
            type="button"
            className={`btn py-1 px-3 fw-semibold ${activeDoc === 'all' ? 'btn-primary' : 'btn-outline-secondary'}`}
            onClick={() => setActiveDoc('all')}
          >
            <i className="bi bi-collection me-1"></i> All Documents
          </button>
          <button
            type="button"
            className={`btn py-1 px-3 fw-semibold ${activeDoc === 'discharge_summary' ? 'btn-primary' : 'btn-outline-secondary'}`}
            onClick={() => setActiveDoc('discharge_summary')}
          >
            <i className="bi bi-file-earmark-medical me-1"></i> 1. Discharge Summary
          </button>
          <button
            type="button"
            className={`btn py-1 px-3 fw-semibold ${activeDoc === 'operation_notes' ? 'btn-primary' : 'btn-outline-secondary'}`}
            onClick={() => setActiveDoc('operation_notes')}
          >
            <i className="bi bi-journal-medical me-1"></i> {isMedical ? '2. Clinical Notes' : '2. OT Notes'}
          </button>
          <button
            type="button"
            className={`btn py-1 px-3 fw-semibold ${activeDoc === 'mrd_form' ? 'btn-primary' : 'btn-outline-secondary'}`}
            onClick={() => setActiveDoc('mrd_form')}
          >
            <i className="bi bi-file-earmark-check me-1"></i> 3. MRD Form
          </button>
        </div>
      </div>

      <div className="d-flex flex-wrap align-items-center gap-2">
        <span
          className="text-muted small fw-bold text-uppercase me-1"
          style={{ fontSize: '10.5px', letterSpacing: '0.04em' }}
        >
          Engine:
        </span>
        <div className="btn-group btn-group-sm fg-mobile-wrap-group" role="group">
          <button
            type="button"
            className={`btn py-1 px-3 fw-semibold ${viewMode === 'sheet' ? 'btn-dark' : 'btn-outline-secondary'}`}
            onClick={() => setViewMode('sheet')}
          >
            <i className="bi bi-file-text me-1"></i> Formatted Sheet
          </button>
          <button
            type="button"
            className={`btn py-1 px-3 fw-semibold ${viewMode === 'pdf' ? 'btn-danger text-white' : 'btn-outline-danger'}`}
            onClick={() => setViewMode('pdf')}
          >
            <i className="bi bi-file-earmark-pdf-fill me-1"></i> Playwright PDF
          </button>
        </div>
      </div>
    </div>
  );

  const previewBody = viewMode === 'pdf' ? (
    <div
      className={isModal ? 'bg-white rounded-3 shadow-sm overflow-hidden border' : 'card shadow-sm border-0 mb-3'}
      style={isModal ? undefined : { borderRadius: '18px', overflow: 'hidden' }}
    >
      <div className="card-header bg-white p-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2 no-print">
        <div className="d-flex flex-wrap align-items-center gap-2">
          <span className="badge bg-primary text-white text-uppercase" style={{ fontSize: '11px' }}>
            Playwright Chromium Preview
          </span>
          <strong className="text-dark small">{getDocTitle(activeDoc)}</strong>
          <span className="badge bg-light text-muted border" style={{ fontSize: '10.5px' }}>
            IP: {admission.ip_no}
          </span>
        </div>

        <div className="d-flex flex-wrap gap-2">
          <a
            href={`/admissions/${admission.id}/documents/pdf/${getPdfRouteType(activeDoc)}?inline=1`}
            target="_blank"
            rel="noreferrer"
            className="btn btn-sm btn-outline-secondary"
            title="Open PDF in new tab"
          >
            <i className="bi bi-box-arrow-up-right me-1"></i> New Tab Fullscreen
          </a>
          <a
            href={`/admissions/${admission.id}/documents/pdf/${getPdfRouteType(activeDoc)}`}
            download
            className="btn btn-sm btn-primary"
            title="Download standard A4 PDF"
          >
            <i className="bi bi-download me-1"></i> Download A4 PDF
          </a>
        </div>
      </div>

      <div className="p-0" style={{ background: '#525659' }}>
        <div className="d-md-none bg-light p-4 text-center border-top">
          <div className="mb-2 text-danger fs-2">
            <i className="bi bi-file-earmark-pdf-fill"></i>
          </div>
          <h6 className="fw-bold text-dark mb-1">{getDocTitle(activeDoc)} (A4 PDF)</h6>
          <p className="text-muted small mb-3">
            Mobile browsers open generated PDFs directly in fullscreen viewer or downloads.
          </p>
          <div className="d-flex flex-column gap-2">
            <a
              href={`/admissions/${admission.id}/documents/pdf/${getPdfRouteType(activeDoc)}?inline=1`}
              target="_blank"
              rel="noreferrer"
              className="btn btn-danger fw-semibold"
            >
              <i className="bi bi-box-arrow-up-right me-1"></i> Open A4 PDF Fullscreen
            </a>
            <a
              href={`/admissions/${admission.id}/documents/pdf/${getPdfRouteType(activeDoc)}`}
              download
              className="btn btn-outline-dark fw-semibold"
            >
              <i className="bi bi-download me-1"></i> Download A4 PDF
            </a>
          </div>
        </div>
        <div className="fg-pdf-iframe-wrap d-none d-md-block">
          <iframe
            src={`/admissions/${admission.id}/documents/pdf/${getPdfRouteType(activeDoc)}?inline=1`}
            style={{ width: '100%', height: '100%', border: 'none' }}
            title={`Playwright PDF Preview — ${getDocTitle(activeDoc)}`}
          />
        </div>
      </div>
    </div>
  ) : (
    <>
      {/* DOCUMENT 1: DIGITAL DISCHARGE SUMMARY */}
      {(activeDoc === 'all' || activeDoc === 'discharge_summary') && (
        <DigitalDischargeSummaryPreview
          admission={admission}
          digitalSummary={digitalSummary}
          formatDateTime={formatDateTime}
        />
      )}

      {/* DOCUMENT 2: OPERATION THEATRE NOTES */}
      {(activeDoc === 'all' || activeDoc === 'operation_notes') && (
        <div className="document-sheet mb-3 page-break">
          <div
            className="text-end text-muted small mb-2 no-print"
            style={{ fontSize: '10.5px', letterSpacing: '0.05em', fontWeight: 600 }}
          >
            DOCUMENT 2 OF 3: {isMedical ? 'MEDICAL / CLINICAL PROCEDURE NOTES' : 'OPERATION THEATRE NOTES'}
          </div>

          <div
            className="operation-theatre-document"
            style={{
              fontFamily: "Arial, 'Helvetica Neue', Helvetica, sans-serif",
              fontSize: '10pt',
              lineHeight: 1.4,
              color: '#111',
            }}
          >
            {/* Header */}
            <div
              className="d-flex flex-wrap align-items-center justify-content-between gap-3"
              style={{ marginTop: 0, marginBottom: '10px' }}
            >
              <div className="d-flex align-items-center gap-2 gap-sm-3">
                <img
                  src="/images/guru-logo-emblem.png"
                  alt="Guru Hospital Emblem"
                  style={{ width: '58px', height: '58px', display: 'block', flexShrink: 0 }}
                />
                <div className="text-center">
                  <div
                    style={{
                      fontFamily: "Arial, 'Helvetica Neue', Helvetica, sans-serif",
                      fontSize: 'clamp(14pt, 2.2vw, 20pt)',
                      fontWeight: 800,
                      color: '#000a80',
                      letterSpacing: '0.4px',
                      lineHeight: 1.05,
                    }}
                  >
                    GURU HOSPITAL
                  </div>
                  <div
                    style={{
                      fontFamily: "Arial, 'Helvetica Neue', Helvetica, sans-serif",
                      fontSize: 'clamp(8.5pt, 1.3vw, 11.5pt)',
                      fontWeight: 700,
                      color: '#000a80',
                      letterSpacing: '0.6px',
                      marginTop: '2px',
                    }}
                  >
                    DHARMAPURI - 636 701
                  </div>
                </div>
              </div>

              <span
                style={{
                  display: 'inline-block',
                  backgroundColor: '#ddedfc',
                  border: '2px solid #000a80',
                  borderRadius: '999px',
                  padding: '8px 22px',
                  fontFamily: "Arial, 'Helvetica Neue', Helvetica, sans-serif",
                  fontSize: 'clamp(11pt, 1.6vw, 15pt)',
                  fontWeight: 800,
                  color: '#000a80',
                  letterSpacing: '0.4px',
                  textTransform: 'uppercase',
                  whiteSpace: 'nowrap',
                }}
              >
                {isNatDel
                  ? 'DELIVERY RECORD'
                  : isMedical
                  ? 'PROCEDURE RECORD'
                  : 'OPERATION RECORD'}
              </span>
            </div>

            {(isNatDel || isMedical) && (
              <div
                className="text-center text-uppercase fw-bold"
                style={{
                  margin: '0 0 8px 0',
                  fontSize: '9.5pt',
                  color: '#000a80',
                  letterSpacing: '0.6px',
                }}
              >
                {isNatDel ? 'LABOUR / DELIVERY NOTES' : 'MEDICAL / CLINICAL PROCEDURE NOTES'}
              </div>
            )}

            {/* BOX 1: PATIENT INFORMATION */}
            <div
              style={{
                border: '1.4px solid #000a80',
                borderRadius: '11px',
                padding: '9px 14px',
                marginBottom: '10px',
              }}
            >
              <div className="row g-2 mb-2" style={{ fontSize: '9.5pt' }}>
                <div className="col-12 col-sm-5">
                  <span style={{ fontWeight: 700, color: '#000a80' }}>Name :</span>{' '}
                  <span style={{ fontWeight: 700, color: '#111' }}>{admission.patient_name}</span>
                </div>
                <div className="col-6 col-sm-3">
                  <span style={{ fontWeight: 700, color: '#000a80' }}>UHID No. :</span>{' '}
                  <span style={{ color: '#111' }}>{admission.uhid}</span>
                </div>
                <div className="col-3 col-sm-2">
                  <span style={{ fontWeight: 700, color: '#000a80' }}>Age :</span>{' '}
                  <span style={{ color: '#111' }}>{admission.age}</span>
                </div>
                <div className="col-3 col-sm-2">
                  <span style={{ fontWeight: 700, color: '#000a80' }}>Sex :</span>{' '}
                  <span style={{ color: '#111' }}>{admission.sex || ''}</span>
                </div>
              </div>
              <div className="row g-2 pt-1" style={{ fontSize: '9.5pt' }}>
                <div className="col-12 col-sm-5">
                  <span style={{ fontWeight: 700, color: '#000a80' }}>Admitting Unit :</span>{' '}
                  <span style={{ color: '#111' }}>
                    {admission.department || admission.consultant || ''}
                  </span>
                </div>
                <div className="col-6 col-sm-3">
                  <span style={{ fontWeight: 700, color: '#000a80' }}>IP No. :</span>{' '}
                  <span style={{ color: '#111' }}>{admission.ip_no}</span>
                </div>
                <div className="col-3 col-sm-1">
                  <span style={{ fontWeight: 700, color: '#000a80' }}>Ward :</span>
                </div>
                <div className="col-9 col-sm-3">
                  <span className="text-nowrap" style={{ fontWeight: 700, color: '#000a80' }}>
                    Room / Bed No. :
                  </span>{' '}
                  <span style={{ color: '#111' }}>{admission.ward_room_no || ''}</span>
                </div>
              </div>
            </div>

            {/* BOX 2: DIAGNOSIS */}
            <div
              style={{
                border: '1.4px solid #000a80',
                borderRadius: '11px',
                padding: '8px 14px',
                minHeight: '76px',
                marginBottom: '10px',
              }}
            >
              <div className="d-flex flex-wrap justify-content-between align-items-baseline gap-2">
                <div style={{ fontWeight: 700, fontSize: '9.8pt', color: '#000a80' }}>
                  Diagnosis
                </div>
                {admission.icd_code && (
                  <div style={{ fontSize: '8.8pt', color: '#000a80' }}>
                    <strong>ICD Code :</strong>{' '}
                    <span style={{ color: '#111' }}>{admission.icd_code}</span>
                  </div>
                )}
              </div>
              {admission.diagnosis && (
                <div
                  style={{
                    marginTop: '6px',
                    fontSize: '10pt',
                    fontWeight: 600,
                    color: '#111',
                    lineHeight: 1.4,
                    whiteSpace: 'pre-line',
                  }}
                >
                  {admission.diagnosis}
                </div>
              )}
              {admission.post_operative_diagnosis && (
                <div
                  style={{
                    marginTop: '6px',
                    paddingTop: '4px',
                    borderTop: '0.8px dashed #cbd5e1',
                    fontSize: '9.2pt',
                    color: '#111',
                    lineHeight: 1.4,
                    whiteSpace: 'pre-line',
                  }}
                >
                  <strong style={{ color: '#000a80' }}>Post Operative Diagnosis :</strong>{' '}
                  {admission.post_operative_diagnosis}
                </div>
              )}
            </div>

            {/* BOX 3: OPERATIVE PROCEDURE */}
            {(() => {
              const procedureSummary = (admission.procedure_done || '').trim();
              return (
                <div
                  style={{
                    border: '1.4px solid #000a80',
                    borderRadius: '11px',
                    padding: '8px 14px',
                    minHeight: '86px',
                    marginBottom: '10px',
                  }}
                >
                  <div className="d-flex flex-wrap justify-content-between align-items-baseline gap-2">
                    <div style={{ fontWeight: 700, fontSize: '9.8pt', color: '#000a80' }}>
                      {isNatDel
                        ? 'Mode of Delivery / Procedure'
                        : isMedical
                        ? 'Clinical / Medical Procedure'
                        : 'Operative Procedure'}
                    </div>
                    <div style={{ fontSize: '9.3pt', color: '#000a80', whiteSpace: 'nowrap' }}>
                      <strong>Date :</strong>{' '}
                      <span style={{ color: '#111', fontWeight: 600 }}>
                        {admission.procedure_at
                          ? formatOtSurgeryDateTime(admission.procedure_at)
                          : formatDate(admission.admission_at)}
                      </span>
                    </div>
                  </div>
                  {procedureSummary && (
                    <div
                      style={{
                        marginTop: '6px',
                        fontSize: '10pt',
                        fontWeight: 700,
                        color: '#111',
                        lineHeight: 1.4,
                      }}
                    >
                      {procedureSummary}
                    </div>
                  )}
                </div>
              );
            })()}

            {/* TEAM & ANAESTHESIA GRID + BOX 4 */}
            {(() => {
              const hasExtraTeam = !!(admission.ot_technician || admission.assisted_anaesthetist);
              const procCombined = `${admission.procedure_done || ''} ${admission.procedure_name || ''}`.trim();
              const isLscs = /\b(lscs|caesarean|cesarean|c-section)\b/i.test(procCombined);
              const showPediatricianRow =
                admission.surgery_type === 'delivery' || isLscs || !!admission.pediatrician_name;
              const pairExtraWithPediatrics =
                showPediatricianRow &&
                Boolean(admission.ot_technician) !== Boolean(admission.assisted_anaesthetist);
              const showSeparateExtraRow = hasExtraTeam && !pairExtraWithPediatrics;
              const teamExtraRowsCount =
                (showPediatricianRow ? 1 : 0) + (showSeparateExtraRow ? 1 : 0);
              const procedureDetailMinHeight =
                teamExtraRowsCount >= 2 ? '300px' : teamExtraRowsCount === 1 ? '330px' : '360px';
              const cellBorder = '1.2px solid #000a80';
              return (
                <>
                  <div className="table-responsive" style={{ marginBottom: '10px' }}>
                  <table
                    style={{
                      width: '100%',
                      borderCollapse: 'collapse',
                      fontSize: '9.4pt',
                      tableLayout: 'fixed',
                      minWidth: '480px',
                    }}
                  >
                    <tbody>
                      <tr>
                        <td
                          style={{
                            width: '16%',
                            fontWeight: 700,
                            color: '#000a80',
                            padding: '6px 8px',
                            borderRight: cellBorder,
                            borderBottom: cellBorder,
                          }}
                        >
                          {isNatDel
                            ? 'DELIVERED BY'
                            : isMedical
                            ? 'ATTENDING PHYSICIAN'
                            : 'Surgeon'}
                        </td>
                        <td
                          style={{
                            width: '34%',
                            color: '#111',
                            padding: '6px 10px',
                            borderRight: cellBorder,
                            borderBottom: cellBorder,
                          }}
                        >
                          {isMedical
                            ? admission.consultant || ''
                            : admission.surgeon || admission.consultant || ''}
                        </td>
                        <td
                          style={{
                            width: '16%',
                            fontWeight: 700,
                            color: '#000a80',
                            padding: '6px 8px',
                            borderBottom: cellBorder,
                          }}
                        >
                          Anaesthetist
                        </td>
                        <td
                          style={{
                            width: '34%',
                            color: '#111',
                            padding: '6px 10px',
                            borderBottom: cellBorder,
                          }}
                        >
                          {admission.anaesthetist || ''}
                        </td>
                      </tr>
                      <tr>
                        <td
                          style={{
                            fontWeight: 700,
                            color: '#000a80',
                            padding: '6px 8px',
                            borderRight: cellBorder,
                            borderBottom: cellBorder,
                          }}
                        >
                          {isNatDel
                            ? 'Assisted By'
                            : isMedical
                            ? 'Clinical Staff'
                            : 'Assistant'}
                        </td>
                        <td
                          style={{
                            color: '#111',
                            padding: '6px 10px',
                            borderRight: cellBorder,
                            borderBottom: cellBorder,
                          }}
                        >
                          {isMedical
                            ? admission.assisted_by || admission.assistant || ''
                            : admission.assisted_surgeon ||
                              admission.assisted_by ||
                              admission.assistant ||
                              ''}
                        </td>
                        <td
                          style={{
                            fontWeight: 700,
                            color: '#000a80',
                            padding: '6px 8px',
                            borderBottom: cellBorder,
                          }}
                        >
                          Anaesthesia
                        </td>
                        <td
                          style={{
                            color: '#111',
                            padding: '6px 10px',
                            borderBottom: cellBorder,
                          }}
                        >
                          {admission.anaesthesia_type ||
                            (isNatDel ? 'Local Infiltration / None' : isMedical ? 'Nil' : 'Spinal')}
                        </td>
                      </tr>
                      <tr>
                        <td
                          style={{
                            fontWeight: 700,
                            color: '#000a80',
                            padding: '6px 8px',
                            borderRight: cellBorder,
                            borderBottom:
                              showPediatricianRow || showSeparateExtraRow ? cellBorder : undefined,
                          }}
                        >
                          TQ Time
                        </td>
                        <td
                          style={{
                            color: '#111',
                            padding: '6px 10px',
                            borderRight: cellBorder,
                            borderBottom:
                              showPediatricianRow || showSeparateExtraRow ? cellBorder : undefined,
                          }}
                        >
                          &nbsp;
                        </td>
                        <td
                          style={{
                            fontWeight: 700,
                            color: '#000a80',
                            padding: '6px 8px',
                            borderBottom:
                              showPediatricianRow || showSeparateExtraRow ? cellBorder : undefined,
                          }}
                        >
                          Nurse
                        </td>
                        <td
                          style={{
                            color: '#111',
                            padding: '6px 10px',
                            borderBottom:
                              showPediatricianRow || showSeparateExtraRow ? cellBorder : undefined,
                          }}
                        >
                          {admission.staff_nurse || ''}
                        </td>
                      </tr>
                      {showPediatricianRow && (
                        <tr>
                          <td
                            style={{
                              fontWeight: 700,
                              color: '#000a80',
                              padding: '6px 8px',
                              borderRight: cellBorder,
                              borderBottom: showSeparateExtraRow ? cellBorder : undefined,
                            }}
                          >
                            Pediatrician
                          </td>
                          <td
                            colSpan={pairExtraWithPediatrics ? undefined : 3}
                            style={{
                              color: '#111',
                              padding: '6px 10px',
                              borderRight: pairExtraWithPediatrics ? cellBorder : undefined,
                              borderBottom: showSeparateExtraRow ? cellBorder : undefined,
                            }}
                          >
                            {admission.pediatrician_name || ''}
                          </td>
                          {pairExtraWithPediatrics && (
                            <>
                              <td
                                style={{
                                  fontWeight: 700,
                                  color: '#000a80',
                                  padding: '6px 8px',
                                  borderBottom: showSeparateExtraRow ? cellBorder : undefined,
                                }}
                              >
                                {admission.ot_technician ? 'OT Technician' : 'Asst. Anaesthetist'}
                              </td>
                              <td
                                style={{
                                  color: '#111',
                                  padding: '6px 10px',
                                  borderBottom: showSeparateExtraRow ? cellBorder : undefined,
                                }}
                              >
                                {admission.ot_technician || admission.assisted_anaesthetist}
                              </td>
                            </>
                          )}
                        </tr>
                      )}
                      {showSeparateExtraRow && (
                        <tr>
                          <td
                            style={{
                              fontWeight: 700,
                              color: '#000a80',
                              padding: '6px 8px',
                              borderRight: cellBorder,
                            }}
                          >
                            OT Technician
                          </td>
                          <td
                            style={{
                              color: '#111',
                              padding: '6px 10px',
                              borderRight: cellBorder,
                            }}
                          >
                            {admission.ot_technician || ''}
                          </td>
                          <td
                            style={{
                              fontWeight: 700,
                              color: '#000a80',
                              padding: '5px 7px',
                              whiteSpace: 'nowrap',
                            }}
                          >
                            Asst. Anaesthetist
                          </td>
                          <td style={{ color: '#111', padding: '6px 10px' }}>
                            {admission.assisted_anaesthetist || ''}
                          </td>
                        </tr>
                      )}
                    </tbody>
                  </table>
                </div>

                  {/* BOX 4: PROCEDURE IN DETAIL */}
                  <div
                    style={{
                      border: '1.4px solid #000a80',
                      borderRadius: '11px',
                      padding: '10px 14px',
                      minHeight: procedureDetailMinHeight,
                      marginBottom: '14px',
                      fontSize: '9.8pt',
                      lineHeight: 1.45,
                      color: '#111',
                    }}
                  >
              <div
                style={{
                  fontWeight: 700,
                  fontSize: '9.8pt',
                  color: '#000a80',
                  marginBottom: '8px',
                }}
              >
                Procedure in Detail
              </div>

              {otProcedureNote && (
                <div
                  style={{
                    textAlign: 'justify',
                    marginBottom: '8px',
                    lineHeight: 1.4,
                    whiteSpace: 'pre-line',
                  }}
                >
                  {otProcedureNote}
                </div>
              )}

              {admission.incision && (
                <div style={{ marginTop: '6px', marginBottom: '6px' }}>
                  <strong style={{ fontSize: '9.2pt' }}>
                    {isNatDel
                      ? 'EPISIOTOMY / TEAR :'
                      : isMedical
                      ? 'APPROACH / ACCESS :'
                      : 'INCISION :'}
                  </strong>{' '}
                  <span>{admission.incision}</span>
                </div>
              )}

              {admission.findings && (
                <>
                  <div
                    style={{
                      fontWeight: 700,
                      fontSize: '9.2pt',
                      marginTop: '6px',
                      marginBottom: '2px',
                    }}
                  >
                    FINDINGS :
                  </div>
                  <div
                    style={{
                      textAlign: 'justify',
                      marginBottom: '6px',
                      lineHeight: 1.45,
                      whiteSpace: 'pre-line',
                    }}
                  >
                    {admission.findings}
                  </div>
                </>
              )}

              {admission.complications && (
                <>
                  <div
                    style={{
                      fontWeight: 700,
                      fontSize: '9.2pt',
                      marginTop: '6px',
                      marginBottom: '2px',
                    }}
                  >
                    COMPLICATIONS :
                  </div>
                  <div
                    style={{
                      textAlign: 'justify',
                      marginBottom: '6px',
                      lineHeight: 1.45,
                      whiteSpace: 'pre-line',
                    }}
                  >
                    {admission.complications}
                  </div>
                </>
              )}

              {(admission.blood_loss_ml || admission.specimen || admission.drain) && (
                <div className="row g-2 mt-2 mb-1" style={{ fontSize: '9.4pt' }}>
                  <div className="col-12 col-sm-4">
                    <strong>BLOOD LOSS (ML) :</strong>{' '}
                    <span>{admission.blood_loss_ml ? `${admission.blood_loss_ml} ml` : ''}</span>
                  </div>
                  <div className="col-12 col-sm-4">
                    <strong>SPECIMEN :</strong> <span>{admission.specimen || ''}</span>
                  </div>
                  <div className="col-12 col-sm-4">
                    <strong>DRAIN :</strong> <span>{admission.drain || ''}</span>
                  </div>
                </div>
              )}

              {admission.surgery_type === 'delivery' && (
                <div className="row g-2 mt-2 mb-1" style={{ fontSize: '9.5pt' }}>
                  <div className="col-auto fw-bold">BABY :</div>
                  <div className="col">
                    {admission.newborns && admission.newborns.length > 0 ? (
                      admission.newborns.map((baby, i) => (
                        <div key={i} className="mb-1">
                          <strong>Sex:</strong> {baby.sex || '—'} &nbsp;|&nbsp;{' '}
                          <strong>Birth Date &amp; Time:</strong>{' '}
                          {formatBabyBirthTime(baby.birth_at || admission.procedure_at) || '—'} &nbsp;|&nbsp;{' '}
                          <strong>Birth Weight (kg):</strong>{' '}
                          {baby.birth_weight_kg
                            ? `${Number(baby.birth_weight_kg).toFixed(3)} kg`
                            : '—'}
                        </div>
                      ))
                    ) : (
                      <div className="text-muted">Newborn details not recorded.</div>
                    )}
                  </div>
                </div>
              )}
            </div>
            </>
              );
            })()}

            {/* FOOTER NOTE & SIGNATURE */}
            <div
              className="d-flex flex-wrap justify-content-between align-items-start gap-2"
              style={{ marginTop: '4px', pageBreakInside: 'avoid' }}
            >
              <div style={{ fontSize: '8.5pt', color: '#000a80' }}>
                Note: Pt. details, Date, Time &amp; Signature must be affixed in each and every
                order.
              </div>
              <div className="text-end ms-auto" style={{ paddingTop: '38px' }}>
                <div style={{ fontWeight: 700, fontSize: '9.5pt', color: '#000a80' }}>
                  {isNatDel ? 'OBSTETRICIAN / DOCTOR SEAL & SIGNATURE' : 'Signature of Doctor'}
                </div>
                {otStamp ? (
                  <div
                    style={{
                      display: 'inline-block',
                      marginTop: '6px',
                      padding: '3px 9px',
                      border: '1.2pt solid #1e3a8a',
                      borderRadius: '2px',
                      textAlign: 'center',
                      background: 'transparent',
                      color: '#1e3a8a',
                      lineHeight: 1.2,
                      fontFamily: "Arial, 'Helvetica Neue', Helvetica, sans-serif",
                    }}
                  >
                    <div style={{ fontSize: '7.2pt', fontWeight: 700, letterSpacing: '0.2px', textTransform: 'uppercase' }}>
                      {otStamp.name}
                    </div>
                    <div style={{ fontSize: '6.7pt', fontWeight: 600, letterSpacing: '0.2px' }}>
                      {otStamp.reg_no}
                    </div>
                    <div style={{ fontSize: '6.7pt', fontWeight: 600, letterSpacing: '0.1px' }}>
                      {otStamp.line1}
                    </div>
                    {otStamp.line2 && (
                      <div style={{ fontSize: '6.7pt', fontWeight: 600, letterSpacing: '0.1px' }}>
                        {otStamp.line2}
                      </div>
                    )}
                    <div style={{ fontSize: '6.7pt', fontWeight: 600, letterSpacing: '0.2px' }}>
                      {otStamp.location}
                    </div>
                  </div>
                ) : (
                  (isMedical ? admission.consultant : admission.surgeon || admission.consultant) && (
                    <div style={{ fontSize: '8.3pt', color: '#333', marginTop: '3px' }}>
                      {isMedical ? admission.consultant : admission.surgeon || admission.consultant}
                    </div>
                  )
                )}
              </div>
            </div>
          </div>
        </div>
      )}

      {/* DOCUMENT 2 (PAGE 2): OPERATION RECORD CONTINUATION SHEET */}
      {(activeDoc === 'all' || activeDoc === 'operation_notes') && (
        <div className="document-sheet mb-3 page-break">
          <div
            className="text-end text-muted small mb-2 no-print"
            style={{ fontSize: '10.5px', letterSpacing: '0.05em', fontWeight: 600 }}
          >
            DOCUMENT 2 OF 3: CONTINUATION SHEET
          </div>

          <div
            className="operation-theatre-document"
            style={{
              fontFamily: "Arial, 'Helvetica Neue', Helvetica, sans-serif",
              fontSize: '10pt',
              lineHeight: 1.4,
              color: '#111',
            }}
          >
            {/* TOP PATIENT STRIP */}
            <div className="row g-2 mb-2" style={{ fontSize: '9.5pt', marginTop: '2px' }}>
              <div className="col-12 col-sm-4">
                <span style={{ fontWeight: 700, color: '#000a80' }}>Name :</span>{' '}
                <span style={{ fontWeight: 700, color: '#111' }}>{admission.patient_name}</span>
              </div>
              <div className="col-12 col-sm-5 text-nowrap">
                <span style={{ fontWeight: 700, color: '#000a80' }}>UHID:</span>{' '}
                <span style={{ color: '#111' }}>{admission.uhid || ''}</span>
                <span style={{ fontWeight: 700, color: '#000a80', margin: '0 6px' }}>|</span>
                <span style={{ fontWeight: 700, color: '#000a80' }}>IP No:</span>{' '}
                <span style={{ color: '#111' }}>{admission.ip_no || ''}</span>
              </div>
              <div className="col-6 col-sm-1 text-nowrap">
                <span style={{ fontWeight: 700, color: '#000a80' }}>Age :</span>{' '}
                <span style={{ color: '#111' }}>{admission.age}</span>
              </div>
              <div className="col-6 col-sm-2 text-nowrap">
                <span style={{ fontWeight: 700, color: '#000a80' }}>Sex :</span>{' '}
                <span style={{ color: '#111' }}>{admission.sex || ''}</span>
              </div>
            </div>

            {/* POSTOPERATIVE ORDERS BOX */}
            <div
              style={{
                border: '1.4px solid #000a80',
                borderRadius: '11px',
                padding: '9px 14px',
                minHeight: '185px',
                marginBottom: '12px',
              }}
            >
              <div
                style={{
                  fontWeight: 700,
                  fontSize: '9.6pt',
                  color: '#000a80',
                  marginBottom: '6px',
                }}
              >
                Postoperative Orders
              </div>
              {otPostopOrderItems.length > 0 && (
                <ul
                  style={{
                    margin: 0,
                    paddingLeft: '18px',
                    listStyleType: 'disc',
                    fontSize: '9.3pt',
                    color: '#111',
                  }}
                >
                  {otPostopOrderItems.map((orderItem, idx) => (
                    <li key={idx} style={{ marginBottom: '3px', lineHeight: 1.4 }}>
                      {orderItem}
                    </li>
                  ))}
                </ul>
              )}
            </div>

            {/* MATERIALS FORWARDED BOX */}
            <div
              style={{
                border: '1.4px solid #000a80',
                borderRadius: '11px',
                padding: '9px 14px',
                minHeight: '165px',
                marginBottom: '12px',
              }}
            >
              <div
                style={{
                  fontWeight: 700,
                  fontSize: '9.6pt',
                  color: '#000a80',
                  marginBottom: '8px',
                }}
              >
                Materials Forwarded to HPE / C&amp;S / OTHERS
              </div>
              {otMaterialsText && (
                <div
                  style={{
                    fontSize: '9.5pt',
                    color: '#111',
                    lineHeight: 1.42,
                    whiteSpace: 'pre-line',
                  }}
                >
                  {otMaterialsText}
                </div>
              )}
            </div>

            {/* NAME OF DOCTOR & SIGNATURE */}
            <div
              className="d-flex flex-wrap justify-content-between align-items-start gap-2"
              style={{ margin: '4px 0 10px 0', pageBreakInside: 'avoid', fontSize: '9.5pt' }}
            >
              <div>
                <strong style={{ color: '#000a80' }}>NAME OF DOCTOR :</strong>{' '}
                {(isMedical ? admission.consultant : admission.surgeon || admission.consultant) && (
                  <span style={{ color: '#111', fontWeight: 600 }}>
                    {isMedical ? admission.consultant : admission.surgeon || admission.consultant}
                  </span>
                )}
              </div>
              <div className="text-end ms-auto" style={{ paddingTop: '38px' }}>
                <strong style={{ color: '#000a80' }}>SIGNATURE OF DOCTOR</strong>
                {otStamp && (
                  <div className="mt-1">
                    <div
                      style={{
                        display: 'inline-block',
                        padding: '3px 9px',
                        border: '1.2pt solid #1e3a8a',
                        borderRadius: '2px',
                        textAlign: 'center',
                        background: 'transparent',
                        color: '#1e3a8a',
                        lineHeight: 1.2,
                        fontFamily: "Arial, 'Helvetica Neue', Helvetica, sans-serif",
                      }}
                    >
                      <div style={{ fontSize: '7.2pt', fontWeight: 700, letterSpacing: '0.2px', textTransform: 'uppercase' }}>
                        {otStamp.name}
                      </div>
                      <div style={{ fontSize: '6.7pt', fontWeight: 600, letterSpacing: '0.2px' }}>
                        {otStamp.reg_no}
                      </div>
                      <div style={{ fontSize: '6.7pt', fontWeight: 600, letterSpacing: '0.1px' }}>
                        {otStamp.line1}
                      </div>
                      {otStamp.line2 && (
                        <div style={{ fontSize: '6.7pt', fontWeight: 600, letterSpacing: '0.1px' }}>
                          {otStamp.line2}
                        </div>
                      )}
                      <div style={{ fontSize: '6.7pt', fontWeight: 600, letterSpacing: '0.2px' }}>
                        {otStamp.location}
                      </div>
                    </div>
                  </div>
                )}
              </div>
            </div>

            {/* FOOTER NOTE */}
            <div style={{ fontSize: '8.5pt', color: '#000a80', marginTop: '6px', pageBreakInside: 'avoid' }}>
              Note: Pt. details, Date, Time &amp; Signature must be affixed in each and every
              order.
            </div>
          </div>
        </div>
      )}

      {/* DOCUMENT 3: MRD FORM */}
      {(activeDoc === 'all' || activeDoc === 'mrd_form') && (
        <div className="document-sheet mb-3 page-break">
          <div
            className="text-end text-muted small mb-2 no-print"
            style={{ fontSize: '10.5px', letterSpacing: '0.05em', fontWeight: 600 }}
          >
            DOCUMENT 3 OF 3: MEDICAL RECORDS DEPARTMENT (MRD) FORM
          </div>

          <div className="p-4 bg-white" style={{ fontFamily: "Arial, 'Helvetica Neue', Helvetica, sans-serif" }}>
            <div className="text-center mb-4">
              <div className="mb-2">
                <img
                  src="/images/guru-hospital-logo.png"
                  alt="Guru Hospital Logo"
                  style={{ width: '76px', height: 'auto', display: 'inline-block' }}
                />
              </div>

              <h2
                className="fw-bold mb-1 text-dark text-uppercase"
                style={{ fontSize: '21pt', letterSpacing: '1px', fontWeight: 800 }}
              >
                GURU HOSPITAL
              </h2>
              <div style={{ fontSize: '10pt', color: '#222', lineHeight: '1.4' }}>
                32, A/2, Antony Street, Nethaji Bypass Road,
              </div>
              <div style={{ fontSize: '10pt', color: '#222', lineHeight: '1.4' }}>
                Govt. Medical College Hospital Opp. Dharmapuri - 636 701.
              </div>
              <div style={{ fontSize: '10pt', fontWeight: 600, color: '#111', marginTop: '2px' }}>
                Ph : 04342-262266, Cell : 7418084266
              </div>
            </div>

            <div className="text-center my-4">
              <span
                style={{
                  fontFamily: "'Times New Roman', Times, Georgia, serif",
                  fontSize: '16.5pt',
                  fontWeight: 'bold',
                  textTransform: 'uppercase',
                  letterSpacing: '0.5px',
                  color: '#111',
                  display: 'inline-block',
                  borderBottom: '3px double #111',
                  paddingBottom: '3px',
                }}
              >
                MEDICAL RECORDS DEPARTMENT
              </span>
            </div>

            <table className="table table-borderless my-4 fg-mrd-table" style={{ fontSize: '14pt' }}>
              <tbody>
                <tr>
                  <td className="fg-mrd-label-col">Patient Name</td>
                  <td style={{ width: '35px', fontWeight: 'bold', textAlign: 'center', padding: '20px 4px' }}>:</td>
                  <td style={{ padding: '20px 4px' }}><strong>{admission.patient_name}</strong></td>
                </tr>
                <tr>
                  <td style={{ fontWeight: 'bold', padding: '20px 4px' }}>Discharge Date &amp; Time</td>
                  <td style={{ fontWeight: 'bold', textAlign: 'center', padding: '20px 4px' }}>:</td>
                  <td style={{ padding: '20px 4px' }}>
                    {formatMrdDateTime(admission.discharge_at)}
                  </td>
                </tr>
                <tr>
                  <td style={{ fontWeight: 'bold', padding: '20px 4px' }}>MRD No.</td>
                  <td style={{ fontWeight: 'bold', textAlign: 'center', padding: '20px 4px' }}>:</td>
                  <td style={{ padding: '20px 4px' }}>
                    {resolveMrdNo(admission.mrd_no, admission.ip_no)}
                  </td>
                </tr>
                <tr>
                  <td style={{ fontWeight: 'bold', padding: '20px 4px' }}>IP No.</td>
                  <td style={{ fontWeight: 'bold', textAlign: 'center', padding: '20px 4px' }}>:</td>
                  <td style={{ padding: '20px 4px' }}>
                    <strong>{admission.ip_no}</strong>
                  </td>
                </tr>
                <tr>
                  <td style={{ fontWeight: 'bold', padding: '20px 4px' }}>No of pages</td>
                  <td style={{ fontWeight: 'bold', textAlign: 'center', padding: '20px 4px' }}>:</td>
                  <td style={{ padding: '20px 4px' }}></td>
                </tr>
                <tr>
                  <td style={{ fontWeight: 'bold', padding: '20px 4px' }}>Payment Mode</td>
                  <td style={{ fontWeight: 'bold', textAlign: 'center', padding: '20px 4px' }}>:</td>
                  <td style={{ padding: '20px 4px' }}>{formatPaymentSummary(admission)}</td>
                </tr>
                <tr>
                  <td style={{ fontWeight: 'bold', padding: '20px 4px' }}>Hand Over Sign</td>
                  <td style={{ fontWeight: 'bold', textAlign: 'center', padding: '20px 4px' }}>:</td>
                  <td style={{ padding: '20px 4px' }}></td>
                </tr>
                <tr>
                  <td style={{ fontWeight: 'bold', padding: '20px 4px' }}>Floor Incharge Sign</td>
                  <td style={{ fontWeight: 'bold', textAlign: 'center', padding: '20px 4px' }}>:</td>
                  <td style={{ padding: '20px 4px' }}></td>
                </tr>
                <tr>
                  <td style={{ fontWeight: 'bold', padding: '20px 4px' }}>MRD Incharge Sign</td>
                  <td style={{ fontWeight: 'bold', textAlign: 'center', padding: '20px 4px' }}>:</td>
                  <td style={{ padding: '20px 4px' }}></td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      )}
    </>
  );

  return (
    <>
      {isModal ? (
        <>
          <div className="fg-preview-modal-sticky-header no-print">
            <div className="fg-preview-modal-header-main">{controlsHeader}</div>
            <div className="fg-preview-modal-selector-bar">{selectorBar}</div>
          </div>
          <div className="fg-preview-modal-body-canvas">{previewBody}</div>
        </>
      ) : (
        <>
          <div className="card mb-3 no-print shadow-sm border-0">
            <div className="card-body">{controlsHeader}</div>
          </div>
          <div className="card mb-3 no-print shadow-sm border-0">
            <div className="card-body py-2 px-3">{selectorBar}</div>
          </div>
          {previewBody}
        </>
      )}

      {returnModalOpen && (
        <ReasonModal
          title="Return Pack for Clinical Correction"
          description="Please explain the required corrections or missing details. The record will return to draft status for editing."
          label="Correction Reason / Discrepancy Note"
          placeholder="e.g. Newborn weight mismatch; clarify anesthesia type; update medication orders."
          rows={4}
          submitLabel="Confirm & Return"
          submittingLabel="Returning..."
          submitButtonClass="btn btn-danger"
          onClose={() => setReturnModalOpen(false)}
          onSubmit={(reason, done) => {
            router.post(
              `/admissions/${admission.id}/documents/return`,
              isModal ? { correction_reason: reason, stay: 1 } : { correction_reason: reason },
              {
                preserveScroll: true,
                onSuccess: () => onStatusChanged?.(),
                onFinish: () => {
                  done();
                  setReturnModalOpen(false);
                },
              }
            );
          }}
        />
      )}

      {revisionModalOpen && (
        <ReasonModal
          title="Create New Clinical Revision"
          description="This admission is currently approved/generated. Creating a new revision will preserve an immutable historical snapshot and reset the admission to draft for correction."
          label="Reason for Revision"
          placeholder="e.g. Retrospective pathology findings added; dosage adjustment."
          rows={3}
          submitLabel="Create Revision & Unlock"
          submittingLabel="Creating..."
          submitButtonClass="btn btn-primary"
          onClose={() => setRevisionModalOpen(false)}
          onSubmit={(reason, done) => {
            router.post(
              `/admissions/${admission.id}/revision`,
              { revision_reason: reason },
              {
                onSuccess: () => {
                  if (isModal) onClose?.();
                },
                onFinish: () => {
                  done();
                  setRevisionModalOpen(false);
                },
              }
            );
          }}
        />
      )}

      <DischargeIntimationModal
        show={intimationModalOpen}
        onClose={() => setIntimationModalOpen(false)}
        admission={admission}
      />
    </>
  );
}

interface ReasonModalProps {
  title: string;
  description: string;
  label: string;
  placeholder: string;
  rows: number;
  submitLabel: string;
  submittingLabel: string;
  submitButtonClass: string;
  onClose: () => void;
  onSubmit: (reason: string, done: () => void) => void;
}

function ReasonModal({
  title,
  description,
  label,
  placeholder,
  rows,
  submitLabel,
  submittingLabel,
  submitButtonClass,
  onClose,
  onSubmit,
}: ReasonModalProps) {
  const [reason, setReason] = useState('');
  const [submitting, setSubmitting] = useState(false);

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!reason.trim()) return;
    setSubmitting(true);
    onSubmit(reason, () => setSubmitting(false));
  };

  return (
    <div
      className="modal fade show d-block no-print"
      tabIndex={-1}
      style={{ backgroundColor: 'rgba(15, 23, 42, 0.55)', zIndex: 1075 }}
      role="dialog"
      aria-modal="true"
    >
      <div className="modal-dialog modal-dialog-centered">
        <form onSubmit={handleSubmit} className="modal-content border-0 shadow-lg">
          <div className="modal-header">
            <h5 className="modal-title fw-bold" style={{ letterSpacing: '-0.01em' }}>
              {title}
            </h5>
            <button type="button" aria-label="Close" className="btn-close" onClick={onClose}></button>
          </div>
          <div className="modal-body p-4">
            <p className="small text-muted mb-3">{description}</p>
            <div className="mb-3">
              <label className="form-label required fw-semibold">{label}</label>
              <textarea
                className="form-control"
                rows={rows}
                value={reason}
                onChange={(e) => setReason(e.target.value)}
                placeholder={placeholder}
                required
                autoFocus
              ></textarea>
            </div>
          </div>
          <div className="modal-footer">
            <button type="button" className="btn btn-outline-secondary" onClick={onClose}>
              Cancel
            </button>
            <button
              type="submit"
              className={submitButtonClass}
              disabled={submitting || !reason.trim()}
            >
              {submitting ? submittingLabel : submitLabel}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}
