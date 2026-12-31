import React, { useEffect, useState } from 'react';
import {
  BirthAdmissionContext,
  BirthMessageTemplateKey,
  BirthNewbornItem,
  buildBirthWhatsappMessage,
  formatBabySexLabel,
  formatBabyWeight,
  formatBirthTimestamp,
} from '../utils/birthIntimation';
import {
  formatWhatsAppPhoneDisplay,
  normalizeWhatsAppPhone,
  sendWhatsAppInApp,
} from '../utils/whatsappFormatter';

interface BirthWhatsappModalProps {
  show: boolean;
  onClose: () => void;
  admission: BirthAdmissionContext;
  newborns: BirthNewbornItem[];
}

export default function BirthWhatsappModal({
  show,
  onClose,
  admission,
  newborns,
}: BirthWhatsappModalProps) {
  const [templateKey, setTemplateKey] = useState<BirthMessageTemplateKey>('family_en');
  const [recipientPhone, setRecipientPhone] = useState<string>(admission.contact || '');
  const [messageText, setMessageText] = useState<string>(() =>
    buildBirthWhatsappMessage(admission, newborns, 'family_en')
  );
  const [attachPdf, setAttachPdf] = useState<'' | 'discharge-summary' | 'pack'>('');
  const [copied, setCopied] = useState<boolean>(false);
  const [sendingWa, setSendingWa] = useState<boolean>(false);
  const [whatsappError, setWhatsappError] = useState<string | null>(null);
  const [whatsappSentMsg, setWhatsappSentMsg] = useState<string | null>(null);
  const [bridgeRequired, setBridgeRequired] = useState<boolean>(false);

  useEffect(() => {
    if (!show) return;
    setTemplateKey('family_en');
    setRecipientPhone(admission.contact || '');
    setMessageText(buildBirthWhatsappMessage(admission, newborns, 'family_en'));
    setAttachPdf('');
    setCopied(false);
    setSendingWa(false);
    setWhatsappError(null);
    setWhatsappSentMsg(null);
    setBridgeRequired(false);
  }, [show, admission.id, admission.contact]);

  if (!show) return null;

  const handleTemplateSwitch = (nextKey: BirthMessageTemplateKey) => {
    setTemplateKey(nextKey);
    setMessageText(buildBirthWhatsappMessage(admission, newborns, nextKey));
    setWhatsappError(null);
  };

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
      const ok = document.execCommand('copy');
      document.body.removeChild(textArea);
      if (ok) {
        setCopied(true);
        setTimeout(() => setCopied(false), 3000);
      }
    }
  };

  const handleSendInApp = async () => {
    setWhatsappError(null);
    setWhatsappSentMsg(null);
    setBridgeRequired(false);
    setSendingWa(true);

    const res = await sendWhatsAppInApp({
      phone: recipientPhone,
      message: messageText,
      category: 'custom',
      admissionId: admission.id,
      patientName: admission.patient_name,
      source: 'birth_modal',
      attachPdf,
    });

    setSendingWa(false);
    if (!res.ok) {
      setWhatsappError(res.message || 'Unable to send WhatsApp message in-app.');
      setBridgeRequired(Boolean(res.bridgeRequired));
    } else {
      setWhatsappSentMsg(
        res.message || `Birth message sent to ${formatWhatsAppPhoneDisplay(recipientPhone)}.`
      );
    }
  };

  const validBabies = (newborns || []).filter(
    (nb) =>
      String(nb?.sex || '').trim() ||
      String(nb?.birth_at || '').trim() ||
      String(nb?.birth_weight_kg ?? '').trim()
  );

  return (
    <div
      className="modal fade show d-block"
      tabIndex={-1}
      style={{
        backgroundColor: 'rgba(15, 23, 42, 0.65)',
        backdropFilter: 'blur(4px)',
        zIndex: 1070,
      }}
      role="dialog"
      aria-modal="true"
      aria-labelledby="birthWhatsappModalTitle"
    >
      <div className="modal-dialog modal-dialog-centered modal-lg">
        <div className="modal-content border-0 shadow-lg" style={{ borderRadius: '20px' }}>
          <div className="modal-header border-0 pb-0 pt-4 px-4 align-items-center justify-content-between">
            <div className="d-flex align-items-center gap-2">
              <span className="p-2 rounded-circle bg-success-subtle text-success">
                <i className="bi bi-whatsapp fs-5"></i>
              </span>
              <div>
                <h5
                  id="birthWhatsappModalTitle"
                  className="modal-title fw-bold text-dark mb-0"
                  style={{ letterSpacing: '-0.01em' }}
                >
                  Send Birth WhatsApp Message
                </h5>
                <div className="text-muted small" style={{ fontSize: '12px' }}>
                  Birth details saved for {admission.patient_name} — notify family or VHN via linked WhatsApp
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
            {/* Baby Summary Strip */}
            {validBabies.length > 0 && (
              <div className="d-flex flex-wrap gap-2 mb-3">
                {validBabies.map((baby, idx) => (
                  <span
                    key={baby.id ?? idx}
                    className="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-2 fw-semibold"
                    style={{ fontSize: '0.78rem' }}
                  >
                    <i className="bi bi-person-heart me-1"></i>
                    {validBabies.length > 1 ? `Baby #${idx + 1}: ` : ''}
                    {formatBabySexLabel(baby.sex, 'en')}
                    {formatBabyWeight(baby.birth_weight_kg) ? ` • ${formatBabyWeight(baby.birth_weight_kg)}` : ''}
                    {formatBirthTimestamp(baby.birth_at) ? ` • ${formatBirthTimestamp(baby.birth_at)}` : ''}
                  </span>
                ))}
              </div>
            )}

            {/* Template Preset Selector */}
            <div className="mb-3">
              <label className="form-label small text-muted mb-1 fw-semibold">
                Message Format
              </label>
              <div className="d-flex flex-wrap gap-2">
                {[
                  { key: 'family_en', label: 'Family Congratulations (English)' },
                  { key: 'family_ta', label: 'குடும்ப வாழ்த்து (Tamil)' },
                  { key: 'vhn_en', label: 'VHN / PHC Birth Intimation' },
                ].map((opt) => (
                  <button
                    key={opt.key}
                    type="button"
                    className={`btn btn-sm ${
                      templateKey === opt.key ? 'btn-success' : 'btn-outline-secondary'
                    }`}
                    onClick={() => handleTemplateSwitch(opt.key as BirthMessageTemplateKey)}
                  >
                    {opt.label}
                  </button>
                ))}
              </div>
            </div>

            {/* Recipient Phone & Attachment */}
            <div className="p-3 mb-3 bg-light rounded-3 border">
              <div className="row g-2 align-items-end">
                <div className="col-12 col-sm-6">
                  <label className="form-label small text-muted mb-1 fw-semibold">
                    WhatsApp Number{' '}
                    {normalizeWhatsAppPhone(recipientPhone) && (
                      <span className="text-success fw-normal">
                        ({formatWhatsAppPhoneDisplay(recipientPhone)})
                      </span>
                    )}
                  </label>
                  <input
                    type="text"
                    className="form-control form-control-sm"
                    placeholder="10-digit patient / attender / VHN mobile"
                    value={recipientPhone}
                    onChange={(e) => {
                      setRecipientPhone(e.target.value);
                      setWhatsappError(null);
                      setBridgeRequired(false);
                    }}
                  />
                </div>
                <div className="col-12 col-sm-6">
                  <label className="form-label small text-muted mb-1 fw-semibold">
                    Optional Attachment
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

            {/* Editable Message Body */}
            <div className="mb-2">
              <label className="form-label small text-muted mb-1 fw-semibold">
                Message Preview (Editable before sending)
              </label>
              <textarea
                className="form-control font-monospace"
                rows={9}
                maxLength={4000}
                value={messageText}
                onChange={(e) => setMessageText(e.target.value)}
                style={{ fontSize: '12.5px', lineHeight: 1.5 }}
              />
            </div>

            {copied && (
              <div className="alert alert-success mt-3 mb-0 py-2 small">
                <i className="bi bi-check-circle-fill me-1"></i> Message copied to clipboard.
              </div>
            )}

            {whatsappError && (
              <div className="alert alert-danger mt-3 mb-0 py-2 small d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>
                  <i className="bi bi-exclamation-circle me-1"></i> {whatsappError}
                </div>
                {bridgeRequired && (
                  <a href="/whatsapp" className="btn btn-sm btn-outline-danger py-0 px-2 fw-semibold">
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

          <div className="modal-footer border-0 pt-0 pb-4 px-4 d-flex flex-wrap justify-content-between gap-2">
            <button
              type="button"
              onClick={onClose}
              className="btn btn-sm btn-light border"
              style={{ borderRadius: '8px' }}
            >
              Skip / Close
            </button>

            <div className="d-flex flex-wrap align-items-center gap-2">
              <button
                type="button"
                onClick={handleCopyMessage}
                className="btn btn-sm btn-outline-primary d-flex align-items-center gap-1 px-3"
                style={{ borderRadius: '8px', fontWeight: 600 }}
              >
                <i className={`bi ${copied ? 'bi-check2' : 'bi-clipboard-check'}`}></i>
                <span>{copied ? 'Copied!' : 'Copy Message'}</span>
              </button>

              <button
                type="button"
                disabled={sendingWa}
                onClick={handleSendInApp}
                className="btn btn-sm btn-success d-flex align-items-center gap-1 shadow-sm px-3"
                style={{ borderRadius: '8px', fontWeight: 600 }}
              >
                {sendingWa ? (
                  <span className="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                ) : (
                  <i className="bi bi-whatsapp"></i>
                )}
                <span>{sendingWa ? 'Sending...' : 'Send via WhatsApp'}</span>
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
