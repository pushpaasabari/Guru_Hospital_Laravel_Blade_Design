export type PreviewDocTab = 'all' | 'discharge_summary' | 'operation_notes' | 'mrd_form';
export type PreviewEngineMode = 'sheet' | 'pdf';

export interface OpenDocumentPreviewOptions {
  doc?: PreviewDocTab;
  mode?: PreviewEngineMode;
}

export interface OpenDocumentPreviewDetail {
  admissionId: number;
  doc: PreviewDocTab;
  mode: PreviewEngineMode;
}

export const DOCUMENT_PREVIEW_EVENT = 'guru:open-document-preview';

/**
 * Open the global Document Pack preview modal from anywhere inside AppLayout.
 */
export function openDocumentPreview(
  admissionId: number,
  options: OpenDocumentPreviewOptions = {}
): void {
  if (typeof window === 'undefined') return;
  window.dispatchEvent(
    new CustomEvent<OpenDocumentPreviewDetail>(DOCUMENT_PREVIEW_EVENT, {
      detail: {
        admissionId,
        doc: options.doc ?? 'all',
        mode: options.mode ?? 'sheet',
      },
    })
  );
}
