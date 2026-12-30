import React from 'react';
import { Link } from '@inertiajs/react';
import {
  formatSummaryFormatShortLabel,
  getClinicalWorkflowOption,
  isCancelledFormat,
  isNonSurgicalWorkflow,
} from '../utils/dischargeFormatter';
import { getPatientNameInitial } from '../utils/inputNormalizers';
import { openDocumentPreview } from '../utils/documentPreviewModal';

export interface AdmissionStageNavProps {
  currentStage: 'admission' | 'clinical' | 'surgery' | 'test-reports' | 'discharge';
  admission?: {
    id: number;
    patient_name: string;
    attender_name?: string | null;
    attender_relation?: string | null;
    uhid: string;
    ip_no: string;
    picme_no?: string | null;
    age?: string | null;
    sex?: string | null;
    format?: string;
    surgery_type?: string;
    status?: string;
    clinical_history?: string | null;
    examination?: string | null;
    procedure_name?: string | null;
    investigations?: string | null;
    discharge_at?: string | null;
  } | null;
}

export default function AdmissionStageNav({ currentStage, admission }: AdmissionStageNavProps) {
  const isNonSurgical = isNonSurgicalWorkflow(admission?.surgery_type);
  const isObservation = admission?.surgery_type === 'observation';
  const isCancelled = isCancelledFormat(admission?.format);
  const workflowMeta = getClinicalWorkflowOption(admission?.surgery_type);

  const stages = [
    {
      id: 'admission',
      step: 1,
      name: 'Admission',
      subtitle: 'Demographics & Case',
      href: admission ? `/admissions/${admission.id}/edit` : undefined,
      isCompleted: Boolean(admission?.uhid && admission?.ip_no),
    },
    {
      id: 'clinical',
      step: 2,
      name: 'Clinical Assessment',
      subtitle: isCancelled ? 'Not required (Cancelled)' : 'History & Examination',
      href: admission ? `/admissions/${admission.id}/clinical` : undefined,
      isCompleted: Boolean(admission?.clinical_history || admission?.examination),
    },
    {
      id: 'test-reports',
      step: 3,
      name: 'Test Reports',
      subtitle: isCancelled ? 'Not required (Cancelled)' : 'Vitals & Lab Tests',
      href: admission ? `/admissions/${admission.id}/test-reports` : undefined,
      isCompleted: Boolean(admission?.investigations && admission.investigations.trim().length > 0),
    },
    {
      id: 'surgery',
      step: 4,
      name: isNonSurgical ? 'Clinical Notes' : 'Labour / Surgery',
      subtitle: isCancelled
        ? 'Not required (Cancelled)'
        : isObservation
          ? 'Observation & Monitoring'
          : isNonSurgical
            ? 'Bedside & Treatment'
            : 'OT Team & Notes',
      href: admission ? `/admissions/${admission.id}/surgery` : undefined,
      isCompleted: Boolean(
        admission?.procedure_name ||
        admission?.surgery_type === 'delivery' ||
        isNonSurgical
      ),
    },
    {
      id: 'discharge',
      step: 5,
      name: 'Discharge',
      subtitle: isCancelled ? 'Not required (Cancelled)' : 'Summary, Advice & MRD',
      href: admission ? `/admissions/${admission.id}/discharge` : undefined,
      isCompleted: Boolean(admission?.discharge_at),
    },
  ];

  return (
    <div className="mb-3">
      {/* Patient Clinical Banner (When editing existing admission) */}
      {admission && (
        <div className="card border-0 shadow-sm mb-2">
          <div className="card-body p-2 p-md-3 d-flex flex-column flex-md-row align-items-stretch align-items-md-center justify-content-between gap-2">
            <div className="d-flex align-items-center gap-3 flex-grow-1 min-w-0">
              <div
                className="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold flex-shrink-0"
                style={{ width: '42px', height: '42px', fontSize: '1.1rem' }}
              >
                {getPatientNameInitial(admission.patient_name)}
              </div>
              <div className="min-w-0">
                <div className="d-flex align-items-center gap-2 flex-wrap">
                  <h5 className="fw-bold mb-0 text-dark">{admission.patient_name || 'Patient Record'}</h5>
                  {admission.sex && (
                    <span className="badge bg-light text-secondary border">
                      {admission.age ? `${admission.age} Yrs / ` : ''}{admission.sex}
                    </span>
                  )}
                  <span className="badge bg-success-subtle text-success border border-success-subtle text-uppercase">
                    {admission.status || 'Draft'}
                  </span>
                </div>
                <div className="d-flex align-items-center gap-3 text-muted small mt-1 flex-wrap">
                  <span>
                    <strong className="text-secondary">UHID:</strong> <span className="font-monospace text-dark">{admission.uhid}</span>
                  </span>
                  <span>&bull;</span>
                  <span>
                    <strong className="text-secondary">IP No:</strong> <span className="font-monospace text-dark">{admission.ip_no}</span>
                  </span>
                  {admission.picme_no && (
                    <>
                      <span>&bull;</span>
                      <span>
                        <strong className="text-secondary">RCH ID:</strong>{' '}
                        <span className="font-monospace text-dark fw-bold">{admission.picme_no}</span>
                      </span>
                    </>
                  )}
                  {admission.attender_name && (
                    <>
                      <span>&bull;</span>
                      <span>
                        <strong className="text-secondary">Attender:</strong>{' '}
                        <span className="text-dark fw-medium">
                          {admission.attender_name}
                          {admission.attender_relation ? ` (${admission.attender_relation})` : ''}
                        </span>
                      </span>
                    </>
                  )}
                  <span>&bull;</span>
                  <span
                    className={`badge text-uppercase ${
                      isCancelled
                        ? 'bg-danger-subtle text-danger border border-danger-subtle'
                        : 'bg-secondary-subtle text-secondary'
                    }`}
                  >
                    {formatSummaryFormatShortLabel(admission.format)}
                  </span>
                  <span className="badge bg-info-subtle text-info text-uppercase">
                    {workflowMeta?.label ?? 'Other Surgery'}
                  </span>
                </div>
              </div>
            </div>

            <div className="d-flex gap-2 flex-shrink-0 align-self-md-center">
              <button
                type="button"
                onClick={() => openDocumentPreview(admission.id)}
                className="btn btn-sm btn-outline-secondary d-inline-flex align-items-center justify-content-center gap-1 flex-grow-1 flex-md-grow-0 text-nowrap"
              >
                <i className="bi bi-file-earmark-text"></i>
                <span>Preview Document Pack</span>
              </button>
            </div>
          </div>
        </div>
      )}

      {/* 5-Stage Horizontal Stepper (All 5 Cards in a Single Row) */}
      <div className="fg-stage-stepper">
        <div className="fg-stage-row-5">
          {stages.map((stage) => {
            const isActive = currentStage === stage.id;
            const isClickable = Boolean(stage.href);

            const cardClasses = [
              'fg-stage-card',
              isActive ? 'active' : '',
              stage.isCompleted && !isActive ? 'completed' : '',
              !isClickable ? 'disabled' : '',
            ]
              .filter(Boolean)
              .join(' ');

            const content = (
              <div className={cardClasses} style={{ padding: '8px 10px', gap: '8px' }}>
                <div
                  className="fg-stage-number"
                  style={{
                    width: '30px',
                    height: '30px',
                    fontSize: '0.82rem',
                    flexShrink: 0,
                  }}
                >
                  {stage.isCompleted && !isActive ? (
                    <i className="bi bi-check-lg" style={{ fontSize: '1rem' }}></i>
                  ) : (
                    stage.step
                  )}
                </div>

                <div className="min-w-0 flex-grow-1" style={{ overflow: 'hidden' }}>
                  <div className="d-flex align-items-center justify-content-between gap-1">
                    <span
                      className={`fw-bold text-truncate ${
                        isActive ? 'text-primary' : isClickable ? 'text-dark' : 'text-secondary'
                      }`}
                      style={{ fontSize: '0.82rem', lineHeight: 1.2 }}
                      title={stage.name}
                    >
                      {stage.name}
                    </span>
                    {isActive && (
                      <span
                        className="rounded-circle bg-primary flex-shrink-0"
                        style={{ width: '7px', height: '7px' }}
                        title="Active stage"
                        aria-label="Active"
                      />
                    )}
                  </div>
                  <div
                    className="text-muted text-truncate"
                    style={{ fontSize: '0.70rem', marginTop: '1px' }}
                    title={stage.subtitle}
                  >
                    {stage.subtitle}
                  </div>
                </div>
              </div>
            );

            return (
              <div key={stage.id} style={{ minWidth: 0, height: '100%' }}>
                {isClickable ? (
                  <Link href={stage.href!} prefetch className="text-decoration-none d-block h-100">
                    {content}
                  </Link>
                ) : (
                  content
                )}
              </div>
            );
          })}
        </div>
      </div>
    </div>
  );
}
