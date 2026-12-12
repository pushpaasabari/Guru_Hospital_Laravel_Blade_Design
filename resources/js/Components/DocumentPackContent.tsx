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

  useEffect(() => {
    setActiveDoc(initialDoc || 'all');
  }, [admission.id, initialDoc]);

  useEffect(() => {
    setViewMode(initialMode || 'sheet');
  }, [admission.id, initialMode]);

  useEffect(() => {
    if (isModal) return;
    const params = new URLSearchParams(window.location.search);
    const autoDownload = params.get('auto_download');
    if (autoDownload) {
      const downloadUrl = `/admissions/${admission.id}/documents/pdf/${autoDownload}`;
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
            className={`btn py-1.5 px-3 fw-semibold ${activeDoc === 'all' ? 'btn-primary' : 'btn-outline-secondary'}`}
            onClick={() => setActiveDoc('all')}
          >
            <i className="bi bi-collection me-1"></i> All Documents
          </button>
          <button
            type="button"
            className={`btn py-1.5 px-3 fw-semibold ${activeDoc === 'discharge_summary' ? 'btn-primary' : 'btn-outline-secondary'}`}
            onClick={() => setActiveDoc('discharge_summary')}
          >
            <i className="bi bi-file-earmark-medical me-1"></i> 1. Discharge Summary
          </button>
          <button
            type="button"
            className={`btn py-1.5 px-3 fw-semibold ${activeDoc === 'operation_notes' ? 'btn-primary' : 'btn-outline-secondary'}`}
            onClick={() => setActiveDoc('operation_notes')}
          >
            <i className="bi bi-journal-medical me-1"></i> {isMedical ? '2. Clinical Notes' : '2. OT Notes'}
          </button>
          <button
            type="button"
            className={`btn py-1.5 px-3 fw-semibold ${activeDoc === 'mrd_form' ? 'btn-primary' : 'btn-outline-secondary'}`}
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
            className={`btn py-1.5 px-3 fw-semibold ${viewMode === 'sheet' ? 'btn-dark' : 'btn-outline-secondary'}`}
            onClick={() => setViewMode('sheet')}
          >
            <i className="bi bi-file-text me-1"></i> Formatted Sheet
          </button>
          <button
            type="button"
            className={`btn py-1.5 px-3 fw-semibold ${viewMode === 'pdf' ? 'btn-danger text-white' : 'btn-outline-danger'}`}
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
              fontSize: '11pt',
              lineHeight: 1.4,
              color: '#000',
            }}
          >
            <div className="fg-ot-letterhead-spacer"></div>

            <div className="text-center mb-4 pt-2">
              <h3
                className="fw-bold text-decoration-underline text-uppercase mb-0"
                style={{ letterSpacing: '0.5px', fontSize: '14pt' }}
              >
                {isNatDel
                  ? 'LABOUR / DELIVERY NOTES'
                  : isMedical
                  ? 'MEDICAL / CLINICAL PROCEDURE NOTES'
                  : 'OPERATION THEATRE NOTES'}
              </h3>
            </div>

            <table className="ot-table" style={{ width: '100%', borderCollapse: 'collapse', marginBottom: '4px' }}>
              <tbody>
                <tr>
                  <td style={{ width: '15%', fontWeight: 'bold', padding: '2px 0' }}>NAME</td>
                  <td style={{ width: '15px', textAlign: 'center', fontWeight: 'bold', padding: '2px 6px' }}>:</td>
                  <td style={{ width: '35%', padding: '2px 0' }}>{admission.patient_name}</td>
                  <td style={{ width: '15%', fontWeight: 'bold', padding: '2px 0' }}>IP.NO</td>
                  <td style={{ width: '15px', textAlign: 'center', fontWeight: 'bold', padding: '2px 6px' }}>:</td>
                  <td style={{ width: '33%', padding: '2px 0' }}>{admission.ip_no}</td>
                </tr>
                <tr>
                  <td style={{ fontWeight: 'bold', padding: '2px 0' }}>AGE/SEX</td>
                  <td style={{ textAlign: 'center', fontWeight: 'bold', padding: '2px 6px' }}>:</td>
                  <td style={{ padding: '2px 0' }}>
                    {admission.age ? `${admission.age} / ${admission.sex || 'Female'}` : admission.sex || 'Female'}
                  </td>
                  <td style={{ fontWeight: 'bold', padding: '2px 0' }}>UHID NO</td>
                  <td style={{ textAlign: 'center', fontWeight: 'bold', padding: '2px 6px' }}>:</td>
                  <td style={{ padding: '2px 0' }}>{admission.uhid}</td>
                </tr>
                <tr>
                  <td style={{ fontWeight: 'bold', padding: '2px 0' }}>CONSULTANT</td>
                  <td style={{ textAlign: 'center', fontWeight: 'bold', padding: '2px 6px' }}>:</td>
                  <td style={{ padding: '2px 0' }}>{admission.consultant || (!isMedical ? admission.surgeon : '') || ''}</td>
                  <td style={{ fontWeight: 'bold', padding: '2px 0' }}>PHONE</td>
                  <td style={{ textAlign: 'center', fontWeight: 'bold', padding: '2px 6px' }}>:</td>
                  <td style={{ padding: '2px 0' }}>{admission.contact || ''}</td>
                </tr>
                <tr>
                  <td style={{ fontWeight: 'bold', padding: '2px 0' }}>ICD CODE</td>
                  <td style={{ textAlign: 'center', fontWeight: 'bold', padding: '2px 6px' }}>:</td>
                  <td style={{ padding: '2px 0' }}>{admission.icd_code || ''}</td>
                  <td style={{ fontWeight: 'bold', padding: '2px 0' }}>DATE</td>
                  <td style={{ textAlign: 'center', fontWeight: 'bold', padding: '2px 6px' }}>:</td>
                  <td style={{ padding: '2px 0' }}>
                    {formatDate(admission.procedure_at || admission.admission_at)}
                  </td>
                </tr>
              </tbody>
            </table>

            <table className="ot-table mt-1" style={{ width: '100%', borderCollapse: 'collapse', marginBottom: '4px' }}>
              <tbody>
                <tr>
                  <td style={{ width: '15%', fontWeight: 'bold', padding: '2px 0' }}>ADDRESS</td>
                  <td style={{ width: '15px', textAlign: 'center', fontWeight: 'bold', padding: '2px 6px' }}>:</td>
                  <td style={{ width: '83%', padding: '2px 0' }}>{admission.address || ''}</td>
                </tr>
                <tr>
                  <td style={{ fontWeight: 'bold', padding: '2px 0' }}>
                    {isNatDel ? 'DELIVERY DATE' : isMedical ? 'PROCEDURE DATE' : 'DATE OF SURGERY'}
                  </td>
                  <td style={{ textAlign: 'center', fontWeight: 'bold', padding: '2px 6px' }}>:</td>
                  <td style={{ padding: '2px 0' }}>{formatOtSurgeryDateTime(admission.procedure_at)}</td>
                </tr>
              </tbody>
            </table>

            <table className="ot-table mt-2" style={{ width: '100%', borderCollapse: 'collapse', marginBottom: '4px' }}>
              <tbody>
                <tr>
                  <td style={{ width: '15%', fontWeight: 'bold', padding: '2px 0' }}>DIAGNOSIS</td>
                  <td style={{ width: '15px', textAlign: 'center', fontWeight: 'bold', padding: '2px 6px' }}>:</td>
                  <td style={{ width: '83%', padding: '2px 0' }}>{admission.diagnosis}</td>
                </tr>
                <tr>
                  <td style={{ fontWeight: 'bold', padding: '2px 0' }}>
                    {isNatDel ? 'MODE OF DELIVERY' : isMedical ? 'CLINICAL PROCEDURE DONE' : 'PROCEDURE DONE'}
                  </td>
                  <td style={{ textAlign: 'center', fontWeight: 'bold', padding: '2px 6px' }}>:</td>
                  <td style={{ padding: '2px 0' }}>{admission.procedure_done || admission.procedure_name || ''}</td>
                </tr>
              </tbody>
            </table>

            <table className="ot-table mt-2" style={{ width: '100%', borderCollapse: 'collapse', marginBottom: '4px' }}>
              <tbody>
                <tr>
                  <td style={{ width: '15%', fontWeight: 'bold', padding: '2px 0' }}>
                    {isNatDel ? 'DELIVERY' : isMedical ? 'MEDICAL PROCEDURE' : 'SURGERY'}
                  </td>
                  <td style={{ width: '15px', textAlign: 'center', fontWeight: 'bold', padding: '2px 6px' }}>:</td>
                  <td colSpan={4} style={{ padding: '2px 0' }}>
                    <strong>
                      {admission.procedure_name ||
                        (isNatDel
                          ? 'NORMAL VAGINAL DELIVERY'
                          : isMedical
                          ? admission.procedure_done || 'MEDICAL / CONSERVATIVE MANAGEMENT'
                          : 'ELECTIVE LSCS')}
                    </strong>
                  </td>
                </tr>
                <tr>
                  <td style={{ width: '15%', fontWeight: 'bold', padding: '2px 0' }}>
                    {isNatDel ? 'DELIVERED BY' : isMedical ? 'ATTENDING PHYSICIAN' : 'SURGEON'}
                  </td>
                  <td style={{ width: '15px', textAlign: 'center', fontWeight: 'bold', padding: '2px 6px' }}>:</td>
                  <td style={{ width: '35%', padding: '2px 0' }}>
                    {isMedical ? admission.consultant || '' : admission.surgeon || admission.consultant || ''}
                  </td>
                  <td style={{ width: '15%', fontWeight: 'bold', padding: '2px 0' }}>ANESTHETIST</td>
                  <td style={{ width: '15px', textAlign: 'center', fontWeight: 'bold', padding: '2px 6px' }}>:</td>
                  <td style={{ width: '33%', padding: '2px 0' }}>{admission.anaesthetist || ''}</td>
                </tr>
                <tr>
                  <td style={{ fontWeight: 'bold', padding: '2px 0' }}>
                    {isNatDel ? 'ASSISTED BY / S/N' : isMedical ? 'CLINICAL STAFF / S/N' : 'ASSISTANT BY S/N'}
                  </td>
                  <td style={{ textAlign: 'center', fontWeight: 'bold', padding: '2px 6px' }}>:</td>
                  <td style={{ padding: '2px 0' }}>
                    {isMedical
                      ? admission.assisted_by || admission.staff_nurse || admission.assistant || ''
                      : admission.assisted_surgeon || admission.assisted_by || admission.staff_nurse || admission.assistant || ''}
                  </td>
                  <td style={{ fontWeight: 'bold', padding: '2px 0' }}>
                    {isNatDel ? 'ANALGESIA / LA' : isMedical ? 'SEDATION / ANALGESIA' : 'ANESTHESIA TYPE'}
                  </td>
                  <td style={{ textAlign: 'center', fontWeight: 'bold', padding: '2px 6px' }}>:</td>
                  <td style={{ padding: '2px 0' }}>
                    {admission.anaesthesia_type ||
                      (isNatDel ? 'Local Infiltration / None' : isMedical ? 'Nil' : 'Spinal')}
                  </td>
                </tr>
                {(admission.ot_technician ||
                  admission.assisted_anaesthetist ||
                  (!isMedical && admission.assisted_surgeon && admission.staff_nurse)) && (
                  <tr>
                    <td style={{ fontWeight: 'bold', padding: '2px 0' }}>
                      {!isMedical && admission.assisted_surgeon && admission.staff_nurse
                        ? 'STAFF NURSE'
                        : admission.ot_technician
                        ? 'OT TECHNICIAN'
                        : 'ASST. ANAESTHETIST'}
                    </td>
                    <td style={{ textAlign: 'center', fontWeight: 'bold', padding: '2px 6px' }}>:</td>
                    <td style={{ padding: '2px 0' }}>
                      {!isMedical && admission.assisted_surgeon && admission.staff_nurse
                        ? admission.staff_nurse
                        : admission.ot_technician || admission.assisted_anaesthetist}
                    </td>
                    {admission.assisted_anaesthetist &&
                    (admission.ot_technician || (!isMedical && admission.assisted_surgeon && admission.staff_nurse)) ? (
                      <>
                        <td style={{ fontWeight: 'bold', padding: '2px 0' }}>ASST. ANESTHETIST</td>
                        <td style={{ textAlign: 'center', fontWeight: 'bold', padding: '2px 6px' }}>:</td>
                        <td style={{ padding: '2px 0' }}>{admission.assisted_anaesthetist}</td>
                      </>
                    ) : (
                      <><td></td><td></td><td></td></>
                    )}
                  </tr>
                )}
              </tbody>
            </table>

            <div className="mt-3">
              <div style={{ fontWeight: 'bold', fontSize: '10.5pt', marginTop: '6px', marginBottom: '2px' }}>
                {isNatDel ? 'DELIVERY NOTE :' : isMedical ? 'CLINICAL PROCEDURE NOTE :' : 'PROCEDURE NOTE :'}
              </div>
              {admission.procedure_note && (
                <div style={{ fontSize: '10.5pt', textAlign: 'justify', marginBottom: '6px', lineHeight: 1.45, whiteSpace: 'pre-line' }}>
                  {admission.procedure_note}
                </div>
              )}
              {(!isMedical || admission.incision) && (
                <div style={{ fontWeight: 'bold', fontSize: '10.5pt', marginTop: '6px', marginBottom: '2px' }}>
                  {isNatDel ? 'EPISIOTOMY / TEAR :' : isMedical ? 'APPROACH / ACCESS :' : 'INCISION :'}{' '}
                  {admission.incision && <span style={{ fontWeight: 'normal' }}>{admission.incision}</span>}
                </div>
              )}
            </div>

            {admission.findings && (
              <div className="mt-2">
                <div style={{ fontWeight: 'bold', fontSize: '10.5pt', marginTop: '6px', marginBottom: '2px' }}>
                  FINDINGS :
                </div>
                <div style={{ fontSize: '10.5pt', textAlign: 'justify', marginBottom: '6px', lineHeight: 1.45, whiteSpace: 'pre-line' }}>
                  {admission.findings}
                </div>
              </div>
            )}

            {admission.complications && (
              <div className="mt-2">
                <div style={{ fontWeight: 'bold', fontSize: '10.5pt', marginTop: '6px', marginBottom: '2px' }}>
                  COMPLICATIONS :
                </div>
                <div style={{ fontSize: '10.5pt', textAlign: 'justify', marginBottom: '6px', lineHeight: 1.45, whiteSpace: 'pre-line' }}>
                  {admission.complications}
                </div>
              </div>
            )}

            <table className="ot-table ot-metrics-table mt-2 mb-2" style={{ width: '100%', borderCollapse: 'collapse' }}>
              <tbody>
                <tr>
                  <td style={{ width: '35%', padding: '2px 0' }}>
                    <span style={{ fontWeight: 'bold' }}>BLOOD LOSS (ML) :</span>{' '}
                    <span>{admission.blood_loss_ml ? `${admission.blood_loss_ml} ml` : ''}</span>
                  </td>
                  <td style={{ width: '35%', padding: '2px 0' }}>
                    <span style={{ fontWeight: 'bold' }}>SPECIMEN :</span>{' '}
                    <span>{admission.specimen || ''}</span>
                  </td>
                  <td style={{ width: '30%', padding: '2px 0' }}>
                    <span style={{ fontWeight: 'bold' }}>DRAIN :</span>{' '}
                    <span>{admission.drain || ''}</span>
                  </td>
                </tr>
              </tbody>
            </table>

            {admission.surgery_type === 'delivery' && (
              <table className="ot-table mt-2" style={{ width: '100%', borderCollapse: 'collapse' }}>
                <tbody>
                  <tr>
                    <td style={{ width: '15%', fontWeight: 'bold', verticalAlign: 'top', padding: '2px 0' }}>
                      BABY
                    </td>
                    <td style={{ width: '15px', textAlign: 'center', fontWeight: 'bold', verticalAlign: 'top', padding: '2px 6px' }}>
                      :
                    </td>
                    <td style={{ width: '83%', padding: '2px 0' }}>
                      {admission.newborns && admission.newborns.length > 0 ? (
                        admission.newborns.map((baby, i) => (
                          <div key={i} className="mb-1">
                            Alive {baby.sex || 'newborn'} baby on{' '}
                            {formatBabyBirthTime(baby.birth_at || admission.procedure_at)}
                            <br />
                            Baby Weight{' '}
                            {baby.birth_weight_kg
                              ? `${Number(baby.birth_weight_kg).toFixed(3)}Kg`
                              : '—'}
                            {baby.neonatal_care && (
                              <span className="text-muted small"> ({baby.neonatal_care})</span>
                            )}
                            {baby.notes && (
                              <div className="small text-secondary">
                                Presentation / Notes: {baby.notes}
                              </div>
                            )}
                          </div>
                        ))
                      ) : (
                        <div className="text-muted">Newborn details not recorded.</div>
                      )}
                    </td>
                  </tr>
                </tbody>
              </table>
            )}

            {admission.postoperative_orders && (
              <div className="mt-2">
                <div style={{ fontWeight: 'bold', fontSize: '10.5pt', marginTop: '6px', marginBottom: '2px' }}>
                  {isNatDel ? 'POST-DELIVERY ORDERS :' : isMedical ? 'CLINICAL / TREATMENT ORDERS :' : 'POST-OPERATIVE ORDERS :'}
                </div>
                <div style={{ fontSize: '10.5pt', textAlign: 'justify', marginBottom: '6px', lineHeight: 1.45, whiteSpace: 'pre-line' }}>
                  {admission.postoperative_orders}
                </div>
              </div>
            )}

            <div className="text-end mt-5 pt-4" style={{ pageBreakInside: 'avoid' }}>
              <span className="fw-bold" style={{ fontSize: '11pt', letterSpacing: '0.5px' }}>
                {isNatDel
                  ? 'OBSTETRICIAN / DOCTOR SEAL & SIGNATURE'
                  : isMedical
                  ? 'ATTENDING PHYSICIAN SEAL & SIGNATURE'
                  : 'SURGEON SEAL & SIGNATURE'}
              </span>
              {(isMedical ? admission.consultant : admission.surgeon || admission.consultant) && (
                <div style={{ fontSize: '9pt', color: '#444', marginTop: '4px' }}>
                  {isMedical ? admission.consultant : admission.surgeon || admission.consultant}
                </div>
              )}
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
            <button type="button" className="btn-close" onClick={onClose}></button>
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
