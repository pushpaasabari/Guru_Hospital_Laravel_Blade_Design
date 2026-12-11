import { lazy, Suspense, useCallback, useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { router } from '@inertiajs/react';
import type { DocumentPackPayload } from './DocumentPackContent';

const LazyDocumentPackContent = lazy(() => import('./DocumentPackContent'));
import {
  DOCUMENT_PREVIEW_EVENT,
  OpenDocumentPreviewDetail,
  PreviewDocTab,
  PreviewEngineMode,
} from '../utils/documentPreviewModal';

export default function DocumentPreviewModal() {
  const [open, setOpen] = useState(false);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [target, setTarget] = useState<OpenDocumentPreviewDetail | null>(null);
  const [payload, setPayload] = useState<DocumentPackPayload | null>(null);
  const abortRef = useRef<AbortController | null>(null);

  const loadPreviewData = useCallback(
    async (admissionId: number, doc: PreviewDocTab, mode: PreviewEngineMode) => {
      abortRef.current?.abort();
      const controller = new AbortController();
      abortRef.current = controller;

      setLoading(true);
      setError(null);

      try {
        const res = await fetch(
          `/admissions/${admissionId}/documents/preview-data?doc=${encodeURIComponent(doc)}&mode=${encodeURIComponent(mode)}`,
          {
            method: 'GET',
            headers: {
              Accept: 'application/json',
              'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            signal: controller.signal,
          }
        );

        if (!res.ok) {
          throw new Error(
            res.status === 403
              ? 'You do not have permission to preview this clinical record.'
              : `Unable to load document preview (HTTP ${res.status}).`
          );
        }

        const data = (await res.json()) as DocumentPackPayload;
        if (!controller.signal.aborted) {
          setPayload({
            ...data,
            initialDoc: doc,
            initialMode: mode,
          });
          setLoading(false);
        }
      } catch (err: any) {
        if (err?.name === 'AbortError') return;
        setError(err?.message || 'Unable to load clinical document preview.');
        setLoading(false);
      }
    },
    []
  );

  const handleClose = useCallback(() => {
    abortRef.current?.abort();
    setOpen(false);
    setLoading(false);
    setError(null);
  }, []);

  useEffect(() => {
    const onOpen = (e: Event) => {
      const detail = (e as CustomEvent<OpenDocumentPreviewDetail>).detail;
      if (!detail?.admissionId) return;

      const doc: PreviewDocTab = detail.doc ?? 'all';
      const mode: PreviewEngineMode = detail.mode ?? 'sheet';

      // Preload DocumentPackContent JS chunk in parallel with JSON fetch.
      import('./DocumentPackContent').catch(() => {});

      setTarget({ admissionId: detail.admissionId, doc, mode });
      setPayload((prev) => (prev?.admission?.id === detail.admissionId ? prev : null));
      setOpen(true);
      loadPreviewData(detail.admissionId, doc, mode);
    };

    window.addEventListener(DOCUMENT_PREVIEW_EVENT, onOpen as EventListener);
    return () => {
      window.removeEventListener(DOCUMENT_PREVIEW_EVENT, onOpen as EventListener);
      abortRef.current?.abort();
    };
  }, [loadPreviewData]);

  useEffect(() => {
    if (!open) {
      document.body.classList.remove('fg-preview-modal-open');
      return;
    }

    document.body.classList.add('fg-preview-modal-open');
    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';

    const onKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape') {
        handleClose();
      }
    };

    document.addEventListener('keydown', onKeyDown);
    return () => {
      document.body.classList.remove('fg-preview-modal-open');
      document.body.style.overflow = previousOverflow;
      document.removeEventListener('keydown', onKeyDown);
    };
  }, [open, handleClose]);

  if (!open || typeof document === 'undefined') {
    return null;
  }

  return createPortal(
    <div
      className="modal fade show d-block fg-preview-modal"
      tabIndex={-1}
      role="dialog"
      aria-modal="true"
      aria-label="Clinical Document Pack Preview"
      onMouseDown={(e) => {
        if (e.target === e.currentTarget) {
          handleClose();
        }
      }}
    >
      <div className="modal-dialog modal-dialog-centered fg-preview-modal-dialog">
        <div className="modal-content fg-preview-modal-content border-0 shadow-lg">
          {error ? (
            <>
              <div className="modal-header border-bottom">
                <h5 className="modal-title fw-bold mb-0">Document Pack Preview</h5>
                <button
                  type="button"
                  className="btn-close"
                  onClick={handleClose}
                  aria-label="Close"
                ></button>
              </div>
              <div className="modal-body p-4 p-md-5 text-center">
                <div className="text-danger fs-3 mb-2">
                  <i className="bi bi-exclamation-circle"></i>
                </div>
                <h6 className="fw-bold text-dark mb-1">Preview Could Not Be Loaded</h6>
                <p className="text-muted small mb-3">{error}</p>
                <div className="d-flex justify-content-center gap-2">
                  {target && (
                    <button
                      type="button"
                      className="btn btn-sm btn-primary"
                      onClick={() =>
                        loadPreviewData(target.admissionId, target.doc, target.mode)
                      }
                    >
                      <i className="bi bi-arrow-clockwise me-1"></i> Retry
                    </button>
                  )}
                  <button type="button" className="btn btn-sm btn-outline-secondary" onClick={handleClose}>
                    Close
                  </button>
                </div>
              </div>
            </>
          ) : loading && !payload ? (
            <>
              <div className="modal-header border-bottom">
                <div className="d-flex align-items-center gap-2">
                  <span className="spinner-border spinner-border-sm text-primary" role="status"></span>
                  <h5 className="modal-title fw-bold mb-0">Loading Clinical Document Pack...</h5>
                </div>
                <button
                  type="button"
                  className="btn-close"
                  onClick={handleClose}
                  aria-label="Close"
                ></button>
              </div>
              <div className="modal-body p-5 text-center text-muted" style={{ background: '#f1f5f9', minHeight: '55vh' }}>
                <div className="spinner-border text-primary mb-3" role="status"></div>
                <div className="fw-semibold text-dark">Preparing Discharge Summary, OT Notes &amp; MRD Form</div>
                <div className="small mt-1">Loading patient clinical pack in modal view...</div>
              </div>
            </>
          ) : payload ? (
            <Suspense
              fallback={
                <>
                  <div className="modal-header border-bottom">
                    <div className="d-flex align-items-center gap-2">
                      <span className="spinner-border spinner-border-sm text-primary" role="status"></span>
                      <h5 className="modal-title fw-bold mb-0">Preparing Document Viewer...</h5>
                    </div>
                    <button
                      type="button"
                      className="btn-close"
                      onClick={handleClose}
                      aria-label="Close Preview Modal"
                    ></button>
                  </div>
                  <div className="modal-body p-5 text-center text-muted" style={{ background: '#f1f5f9', minHeight: '55vh' }}>
                    <div className="spinner-border text-primary mb-3" role="status"></div>
                    <div className="fw-semibold text-dark">Rendering Clinical Document Pack...</div>
                  </div>
                </>
              }
            >
              <LazyDocumentPackContent
                admission={payload.admission}
                digitalSummary={payload.digitalSummary}
                initialDoc={target?.doc ?? payload.initialDoc}
                initialMode={target?.mode ?? payload.initialMode}
                isModal
                onClose={handleClose}
                onStatusChanged={() => {
                  if (target) {
                    loadPreviewData(target.admissionId, target.doc, target.mode);
                  }
                  router.reload({ preserveScroll: true });
                }}
              />
            </Suspense>
          ) : null}
        </div>
      </div>
    </div>,
    document.body
  );
}
