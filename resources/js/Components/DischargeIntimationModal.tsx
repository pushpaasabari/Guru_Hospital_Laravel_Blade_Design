import React, { useState, useEffect } from 'react';
import { buildDischargeIntimationMessage, IntimationData } from '../utils/dischargeIntimation';
import { formatWhatsAppPhoneDisplay, normalizeWhatsAppPhone, sendWhatsAppInApp } from '../utils/whatsappFormatter';

interface DischargeIntimationModalProps {
  show: boolean;
  onClose: () => void;
  admission: {
    id: number;
    patient_name: string;
    uhid: string;
    ip_no: string;
    age?: string | number | null;
    sex?: string | null;
    attender_name?: string | null;
    attender_relation?: string | null;
    address_line1?: string | null;
    address_line2?: string | null;
    address_line3?: string | null;
    address?: string | null;
    contact?: string | null;
    picme_no?: string | null;
    vhn_name?: string | null;
    phc?: string | null;
    diagnosis?: string | null;
    findings?: string | null;
    procedure_done?: string | null;
    procedure_name?: string | null;
    discharge_condition?: string | null;
  };
}

export default function DischargeIntimationModal({
  show,
  onClose,
  admission,
}: DischargeIntimationModalProps) {
  const [vhnName, setVhnName] = useState<string>(admission.vhn_name || '');
  const [phcName, setPhcName] = useState<string>(admission.phc || admission.address_line2 || '');
  const [recipientPhone, setRecipientPhone] = useState<string>(admission.contact || '');
  const [copied, setCopied] = useState<boolean>(false);
  const [linkCopied, setLinkCopied] = useState<boolean>(false);
  const [whatsappError, setWhatsappError] = useState<string | null>(null);
  const [whatsappSentMsg, setWhatsappSentMsg] = useState<string | null>(null);
  const [attachPdf, setAttachPdf] = useState<'' | 'discharge-summary' | 'pack'>('');
  const [sendingWa, setSendingWa] = useState<boolean>(false);
  const [bridgeRequired, setBridgeRequired] = useState<boolean>(false);

  useEffect(() => {
    setVhnName(admission.vhn_name || '');
    setPhcName(admission.phc || admission.address_line2 || '');
    setRecipientPhone(admission.contact || '');
    setCopied(false);
    setLinkCopied(false);
    setWhatsappError(null);
    setWhatsappSentMsg(null);
    setAttachPdf('');
    setSendingWa(false);
    setBridgeRequired(false);
  }, [admission]);

  if (!show) return null;

  const docUrl = typeof window !== 'undefined'
    ? `${window.location.origin}/admissions/${admission.id}/documents/pdf/discharge-summary`
    : `/admissions/${admission.id}/documents/pdf/discharge-summary`;

  const intimationData: IntimationData = {
    patient_name: admission.patient_name,
    age: admission.age,
    sex: admission.sex,
    attender_name: admission.attender_name,
    attender_relation: admission.attender_relation,
    address_line1: admission.address_line1,
    address_line2: admission.address_line2,
    address_line3: admission.address_line3,
    address: admission.address,
    contact: admission.contact,
    picme_no: admission.picme_no,
    vhn_name: vhnName,
    phc: phcName,
    diagnosis: admission.diagnosis,
    findings: admission.findings,
    procedure_done: admission.procedure_done,
    procedure_name: admission.procedure_name,
    discharge_condition: admission.discharge_condition,
  };

  const messageText = buildDischargeIntimationMessage(intimationData);

  const handleCopyMessage = async () => {
    try {
      await navigator.clipboard.writeText(messageText);
      setCopied(true);
      setTimeout(() => setCopied(false), 3000);
    } catch {
      const textArea = document.createElement('textarea');
      textArea.value = messageText;
      document.body.appendChild(textArea);
      textArea.select();
      document.execCommand('copy');
      document.body.removeChild(textArea);
      setCopied(true);
      setTimeout(() => setCopied(false), 3000);
    }
  };

  const handleCopyLinkOnly = async () => {
    try {
      await navigator.clipboard.writeText(docUrl);
      setLinkCopied(true);
      setTimeout(() => setLinkCopied(false), 3000);
    } catch {
      setLinkCopied(true);
      setTimeout(() => setLinkCopied(false), 3000);
    }
  };

  return (
    <div
      className="modal fade show d-block"
      tabIndex={-1}
      style={{ backgroundColor: 'rgba(15, 23, 42, 0.65)', backdropFilter: 'blur(4px)', zIndex: 1070 }}
      role="dialog"
    >
      <div className="modal-dialog modal-dialog-centered modal-lg">
        <div className="modal-content border-0 shadow-lg" style={{ borderRadius: '20px' }}>
          {/* Modal Header */}
          <div className="modal-header border-0 pb-0 pt-4 px-4 align-items-center justify-content-between">
            <div className="d-flex align-items-center gap-2">
              <span className="p-2 rounded-circle bg-primary-subtle text-primary">
                <i className="bi bi-clipboard-check fs-5"></i>
              </span>
              <div>
                <h5 className="modal-title fw-bold text-dark mb-0" style={{ letterSpacing: '-0.01em' }}>
                  Discharge Intimation Message
                </h5>
                <div className="text-muted small" style={{ fontSize: '12px' }}>
                  Official formatted patient discharge notification
                </div>
              </div>
            </div>
            <button
              type="button"
              className="btn-close"
              onClick={onClose}
              aria-label="Close"
            ></button>
          </div>

          <div className="modal-body p-4">
            {/* Quick Editable Fields for VHN & PHC */}
            <div className="p-3 mb-3 bg-light rounded-3 border">
              <div className="row g-2 align-items-center">
                <div className="col-12 col-sm-4">
                  <label className="form-label small text-muted mb-1 fw-semibold">
                    VHN Name (Village Health Nurse)
                  </label>
                  <input
                    type="text"
                    className="form-control form-control-sm"
                    placeholder="e.g. S. LAKSHMI"
                    value={vhnName}
                    onChange={(e) => setVhnName(e.target.value)}
                  />
                </div>
                <div className="col-12 col-sm-4">
                  <label className="form-label small text-muted mb-1 fw-semibold">
                    PHC / Primary Health Centre
                  </label>
                  <input
                    type="text"
                    className="form-control form-control-sm"
                    placeholder="e.g. PENNAGARAM PHC"
                    value={phcName}
                    onChange={(e) => setPhcName(e.target.value)}
                  />
                </div>
                <div className="col-12 col-sm-4">
                  <label className="form-label small text-muted mb-1 fw-semibold">
                    WhatsApp Number{' '}
                    {normalizeWhatsAppPhone(recipientPhone) && (
                      <span className="text-success fw-normal">({formatWhatsAppPhoneDisplay(recipientPhone)})</span>
                    )}
                  </label>
                  <input
                    type="text"
                    className="form-control form-control-sm"
                    placeholder="Patient / VHN 10-digit mobile"
                    value={recipientPhone}
                    onChange={(e) => {
                      setRecipientPhone(e.target.value);
                      setWhatsappError(null);
                      setBridgeRequired(false);
                    }}
                  />
                </div>
                <div className="col-12">
                  <label className="form-label small text-muted mb-1 fw-semibold">
                    Attach Official Hospital PDF (Sent In-App)
                  </label>
                  <select
                    className="form-select form-select-sm"
                    value={attachPdf}
                    onChange={(e) => setAttachPdf(e.target.value as '' | 'discharge-summary' | 'pack')}
                  >
                    <option value="">Text Message Only</option>
                    <option value="discharge-summary">Attach Discharge Summary PDF</option>
                    <option value="pack">Attach Complete 3-in-1 Pack PDF</option>
                  </select>
                </div>
              </div>
            </div>

            {/* Message Preview Box */}
            <div
              className="position-relative p-3 p-md-4 rounded-3 border"
              style={{
                backgroundColor: '#f8fafc',
                border: '1px solid #e2e8f0',
              }}
            >
              <div
                className="bg-white p-3 shadow-sm rounded-3 mx-auto border"
                style={{
                  maxWidth: '560px',
                  borderRadius: '10px',
                  whiteSpace: 'pre-wrap',
                  fontFamily: 'monospace',
                  fontSize: '13px',
                  lineHeight: '1.55',
                  color: '#1e293b',
                }}
              >
                {messageText}
              </div>
            </div>

            {/* Feedback alert */}
            {copied && (
              <div className="alert alert-success mt-3 mb-0 py-2 d-flex align-items-center gap-2">
                <i className="bi bi-check-circle-fill text-success fs-5"></i>
                <div>
                  <strong>Copied to clipboard!</strong> Message ready to paste.
                </div>
              </div>
            )}

            {linkCopied && (
              <div className="alert alert-info mt-3 mb-0 py-2 d-flex align-items-center gap-2">
                <i className="bi bi-link-45deg fs-5"></i>
                <div>
                  <strong>Document Link copied to clipboard!</strong>
                </div>
              </div>
            )}

            {whatsappError && (
              <div className="alert alert-danger mt-3 mb-0 py-2 small d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>
                  <i className="bi bi-exclamation-circle me-1"></i> {whatsappError}
                </div>
                {bridgeRequired && (
                  <a href="/whatsapp" className="btn btn-xs btn-outline-danger py-0 px-2 fw-semibold">
                    Open WhatsApp QR Setup
                  </a>
                )}
              </div>
            )}

            {whatsappSentMsg && (
              <div className="alert alert-success mt-3 mb-0 py-2 small">
                <i className="bi bi-whatsapp me-1"></i> {whatsappSentMsg}
              </div>
            )}
          </div>

          {/* Modal Actions */}
          <div className="modal-footer border-0 pt-0 pb-4 px-4 d-flex flex-wrap justify-content-between gap-2">
            <button
              type="button"
              onClick={handleCopyLinkOnly}
              className="btn btn-sm btn-outline-secondary d-flex align-items-center gap-1"
              style={{ borderRadius: '8px' }}
              title="Copy public link to patient's discharge summary"
            >
              <i className="bi bi-link-45deg"></i> Copy Link Only
            </button>

            <div className="d-flex flex-wrap align-items-center gap-2">
              <button
                type="button"
                onClick={onClose}
                className="btn btn-sm btn-light border"
                style={{ borderRadius: '8px' }}
              >
                Close
              </button>

              <button
                type="button"
                onClick={handleCopyMessage}
                className="btn btn-sm btn-primary d-flex align-items-center gap-1 shadow-sm px-3"
                style={{ borderRadius: '8px', fontWeight: 600 }}
                title="Copy formatted discharge message"
              >
                <i className={`bi ${copied ? 'bi-check2' : 'bi-clipboard-check'}`}></i>
                <span>{copied ? 'Copied Message!' : 'Copy Message'}</span>
              </button>

              <button
                type="button"
                disabled={sendingWa}
                onClick={async () => {
                  setWhatsappError(null);
                  setWhatsappSentMsg(null);
                  setBridgeRequired(false);
                  setSendingWa(true);
                  const res = await sendWhatsAppInApp({
                    phone: recipientPhone,
                    message: messageText,
                    category: 'discharge_intimation',
                    admissionId: admission.id,
                    patientName: admission.patient_name,
                    source: 'discharge_modal',
                    attachPdf,
                  });
                  setSendingWa(false);
                  if (!res.ok) {
                    setWhatsappError(res.message || 'Unable to send WhatsApp message in-app.');
                    setBridgeRequired(Boolean(res.bridgeRequired));
                  } else {
                    setWhatsappSentMsg(
                      res.message ||
                        `Sent directly in-app to ${formatWhatsAppPhoneDisplay(recipientPhone)}.`
                    );
                  }
                }}
                className="btn btn-sm btn-success d-flex align-items-center gap-1 shadow-sm px-3"
                style={{ borderRadius: '8px', fontWeight: 600 }}
                title="Send discharge intimation directly inside the app via linked WhatsApp"
              >
                {sendingWa ? (
                  <span className="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                ) : (
                  <i className="bi bi-whatsapp"></i>
                )}
                <span>{sendingWa ? 'Sending...' : 'Send In-App'}</span>
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
