import React, { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';
import { Link } from '@inertiajs/react';

export type ActionDropdownItem =
  | { type: 'header'; label: string }
  | { type: 'divider' }
  | {
      type: 'inertia';
      label: string;
      href: string;
      iconClass?: string;
      className?: string;
      prefetch?: boolean;
    }
  | {
      type: 'external';
      label: string;
      href: string;
      iconClass?: string;
      className?: string;
      target?: string;
    }
  | {
      type: 'button';
      label: string;
      onClick: () => void;
      iconClass?: string;
      className?: string;
      disabled?: boolean;
    };

export interface ActionDropdownProps {
  primaryAction?: React.ReactNode;
  triggerLabel?: React.ReactNode;
  items: ActionDropdownItem[];
  toggleClassName?: string;
  toggleStyle?: React.CSSProperties;
  groupClassName?: string;
  toggleTitle?: string;
  align?: 'start' | 'end';
  minMenuWidth?: number;
  fontSize?: string;
  disabled?: boolean;
}

/**
 * Self-contained React split or single-button dropdown rendered with viewport coordinates
 * so it never clips inside overflow-hidden cards or tables and needs no Bootstrap JS.
 */
export default function ActionDropdown({
  primaryAction,
  triggerLabel,
  items,
  toggleClassName = 'btn btn-outline-secondary dropdown-toggle dropdown-toggle-split',
  toggleStyle,
  groupClassName = 'btn-group btn-group-sm',
  toggleTitle = 'More options',
  align = 'end',
  minMenuWidth = 220,
  fontSize = '12.5px',
  disabled = false,
}: ActionDropdownProps) {
  const [open, setOpen] = useState(false);
  const [coords, setCoords] = useState<{ top: number; left?: number; right?: number; openUp: boolean }>({
    top: 0,
    right: 0,
    openUp: false,
  });
  const wrapRef = useRef<HTMLDivElement>(null);
  const menuRef = useRef<HTMLUListElement>(null);

  const updatePosition = useCallback(() => {
    const el = wrapRef.current;
    if (!el) return;
    const rect = el.getBoundingClientRect();
    const spaceBelow = window.innerHeight - rect.bottom;
    const openUp = spaceBelow < 240 && rect.top > 240;

    setCoords({
      top: openUp ? rect.top - 4 : rect.bottom + 4,
      left: align === 'start' ? Math.max(8, rect.left) : undefined,
      right: align === 'end' ? Math.max(8, window.innerWidth - rect.right) : undefined,
      openUp,
    });
  }, [align]);

  useLayoutEffect(() => {
    if (!open) return;
    updatePosition();
  }, [open, updatePosition]);

  useEffect(() => {
    if (!open) return;

    const handlePointerDown = (e: MouseEvent) => {
      const target = e.target as Node;
      if (wrapRef.current?.contains(target) || menuRef.current?.contains(target)) {
        return;
      }
      setOpen(false);
    };

    const handleKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape') {
        setOpen(false);
      }
    };

    const handleCloseOnViewportChange = () => setOpen(false);

    document.addEventListener('mousedown', handlePointerDown);
    document.addEventListener('keydown', handleKeyDown);
    window.addEventListener('scroll', handleCloseOnViewportChange, true);
    window.addEventListener('resize', handleCloseOnViewportChange);

    return () => {
      document.removeEventListener('mousedown', handlePointerDown);
      document.removeEventListener('keydown', handleKeyDown);
      window.removeEventListener('scroll', handleCloseOnViewportChange, true);
      window.removeEventListener('resize', handleCloseOnViewportChange);
    };
  }, [open]);

  return (
    <div ref={wrapRef} className={groupClassName}>
      {primaryAction}
      <button
        type="button"
        className={toggleClassName}
        style={toggleStyle}
        aria-expanded={open}
        aria-haspopup="menu"
        title={toggleTitle}
        disabled={disabled}
        onClick={() => setOpen((prev) => !prev)}
      >
        {primaryAction ? (
          <span className="visually-hidden">{toggleTitle}</span>
        ) : (
          triggerLabel ?? toggleTitle
        )}
      </button>

      {open && (
        <ul
          ref={menuRef}
          role="menu"
          className="dropdown-menu show shadow border-0"
          style={{
            position: 'fixed',
            top: coords.openUp ? 'auto' : `${coords.top}px`,
            bottom: coords.openUp ? `${window.innerHeight - coords.top}px` : 'auto',
            left: coords.left !== undefined ? `${coords.left}px` : 'auto',
            right: coords.right !== undefined ? `${coords.right}px` : 'auto',
            minWidth: `${minMenuWidth}px`,
            maxWidth: 'calc(100vw - 24px)',
            zIndex: 1085,
            fontSize,
            borderRadius: '12px',
          }}
        >
          {items.map((item, idx) => {
            if (item.type === 'divider') {
              return (
                <li key={idx}>
                  <hr className="dropdown-divider my-1" />
                </li>
              );
            }
            if (item.type === 'header') {
              return (
                <li key={idx}>
                  <h6 className="dropdown-header text-uppercase fw-bold" style={{ fontSize: '10px' }}>
                    {item.label}
                  </h6>
                </li>
              );
            }
            if (item.type === 'inertia') {
              return (
                <li key={idx}>
                  <Link
                    href={item.href}
                    prefetch={item.prefetch ?? true}
                    className={`dropdown-item py-1.5 ${item.className || ''}`}
                    onClick={() => setOpen(false)}
                  >
                    {item.iconClass && <i className={`${item.iconClass} me-2`}></i>}
                    {item.label}
                  </Link>
                </li>
              );
            }
            if (item.type === 'external') {
              return (
                <li key={idx}>
                  <a
                    href={item.href}
                    target={item.target || '_blank'}
                    rel="noreferrer"
                    className={`dropdown-item py-1.5 ${item.className || ''}`}
                    onClick={() => setOpen(false)}
                  >
                    {item.iconClass && <i className={`${item.iconClass} me-2`}></i>}
                    {item.label}
                  </a>
                </li>
              );
            }
            return (
              <li key={idx}>
                <button
                  type="button"
                  disabled={item.disabled}
                  className={`dropdown-item py-1.5 ${item.className || ''}`}
                  onClick={() => {
                    setOpen(false);
                    item.onClick();
                  }}
                >
                  {item.iconClass && <i className={`${item.iconClass} me-2`}></i>}
                  {item.label}
                </button>
              </li>
            );
          })}
        </ul>
      )}
    </div>
  );
}

export function buildDocumentPreviewMenuItems(admissionId: number): ActionDropdownItem[] {
  return [
    { type: 'header', label: 'Separate Document Previews' },
    {
      type: 'inertia',
      label: '1. Discharge Summary',
      href: `/admissions/${admissionId}/documents/preview?doc=discharge_summary`,
      iconClass: 'bi bi-file-earmark-text text-primary',
    },
    {
      type: 'inertia',
      label: '2. Operation Theatre Notes',
      href: `/admissions/${admissionId}/documents/preview?doc=operation_notes`,
      iconClass: 'bi bi-journal-medical text-success',
    },
    {
      type: 'inertia',
      label: '3. MRD Inpatient Form',
      href: `/admissions/${admissionId}/documents/preview?doc=mrd_form`,
      iconClass: 'bi bi-file-earmark-check text-warning',
    },
    { type: 'divider' },
    {
      type: 'inertia',
      label: 'All Documents (Pack)',
      href: `/admissions/${admissionId}/documents/preview?doc=all`,
      iconClass: 'bi bi-collection text-dark',
      className: 'fw-semibold',
    },
    {
      type: 'inertia',
      label: 'Playwright PDF Preview',
      href: `/admissions/${admissionId}/documents/preview?mode=pdf`,
      iconClass: 'bi bi-file-earmark-pdf-fill text-danger',
      className: 'text-danger fw-semibold',
    },
  ];
}

export function buildEditStageMenuItems(admissionId: number): ActionDropdownItem[] {
  return [
    {
      type: 'inertia',
      label: '1. Admission Details',
      href: `/admissions/${admissionId}/edit`,
      iconClass: 'bi bi-person text-primary',
    },
    {
      type: 'inertia',
      label: '2. Clinical Assessment',
      href: `/admissions/${admissionId}/clinical`,
      iconClass: 'bi bi-clipboard2-pulse text-info',
    },
    {
      type: 'inertia',
      label: '3. Test Reports',
      href: `/admissions/${admissionId}/test-reports`,
      iconClass: 'bi bi-file-earmark-medical text-secondary',
    },
    {
      type: 'inertia',
      label: '4. Labour / Surgery',
      href: `/admissions/${admissionId}/surgery`,
      iconClass: 'bi bi-heart-pulse text-danger',
    },
    {
      type: 'inertia',
      label: '5. Discharge Summary',
      href: `/admissions/${admissionId}/discharge`,
      iconClass: 'bi bi-clipboard2-check text-success',
    },
  ];
}

export function buildPdfDownloadMenuItems(
  admissionId: number,
  headerLabel?: string,
  onCopyIntimation?: () => void
): ActionDropdownItem[] {
  const items: ActionDropdownItem[] = [];
  if (headerLabel) {
    items.push({ type: 'header', label: headerLabel });
  }
  items.push(
    {
      type: 'external',
      label: '1. Discharge Summary',
      href: `/admissions/${admissionId}/documents/pdf/discharge-summary`,
      iconClass: 'bi bi-file-earmark-text text-primary',
    },
    {
      type: 'external',
      label: '2. Operation Theatre Notes',
      href: `/admissions/${admissionId}/documents/pdf/operation-notes`,
      iconClass: 'bi bi-journal-medical text-success',
    },
    {
      type: 'external',
      label: '3. MRD Inpatient Form',
      href: `/admissions/${admissionId}/documents/pdf/mrd-form`,
      iconClass: 'bi bi-file-earmark-check text-warning',
    },
    { type: 'divider' },
    {
      type: 'external',
      label: 'Complete 3-in-1 Pack',
      href: `/admissions/${admissionId}/documents/pdf/pack`,
      iconClass: 'bi bi-collection text-dark',
      className: 'fw-semibold',
    }
  );

  if (onCopyIntimation) {
    items.push(
      { type: 'divider' },
      {
        type: 'button',
        label: 'Copy Discharge Message',
        onClick: onCopyIntimation,
        iconClass: 'bi bi-clipboard-check text-dark',
        className: 'fw-semibold',
      }
    );
  }

  return items;
}

export interface AdmissionRowActionOptions {
  isArchive: boolean;
  canEdit: boolean;
  canDownloadPdf: boolean;
  isEditableStatus: boolean;
  onCopyIntimation?: () => void;
}

/**
 * Build a unified per-row action menu combining Preview/Review, PDF downloads,
 * stage editing shortcuts, and document history into one dropdown.
 */
export function buildAdmissionRowActionMenuItems(
  admissionId: number,
  options: AdmissionRowActionOptions
): ActionDropdownItem[] {
  const previewItems = buildDocumentPreviewMenuItems(admissionId);
  const items: ActionDropdownItem[] = [
    { type: 'header', label: 'Review & Separate Previews' },
    {
      type: 'inertia',
      label: options.isArchive ? 'Preview Document Pack' : 'Review Document Pack',
      href: `/admissions/${admissionId}/documents/preview`,
      iconClass: 'bi bi-eye text-primary',
      className: 'fw-semibold',
    },
    ...previewItems.slice(1, 4),
    previewItems[previewItems.length - 1],
  ];

  if (options.canDownloadPdf) {
    items.push(
      { type: 'divider' },
      ...buildPdfDownloadMenuItems(admissionId, 'Download PDFs & Message', options.onCopyIntimation)
    );
  }

  if (options.canEdit && (options.isArchive || options.isEditableStatus)) {
    items.push(
      { type: 'divider' },
      { type: 'header', label: 'Edit Clinical Workflow' },
      ...buildEditStageMenuItems(admissionId)
    );
  }

  if (options.isArchive) {
    items.push(
      { type: 'divider' },
      {
        type: 'inertia',
        label: 'Audit Trail & History',
        href: `/documents/${admissionId}/history`,
        iconClass: 'bi bi-clock-history text-dark',
      }
    );
  }

  return items;
}

export interface ClinicalExamExportFilters {
  search?: string;
  status?: string;
  format?: string;
  surgery_type?: string;
  consultant?: string;
  date_from?: string;
  date_to?: string;
}

function buildAdmissionDatasetExportUrl(
  basePath: string,
  exportType: 'csv' | 'json',
  options?: { onlyFilled?: boolean; filters?: ClinicalExamExportFilters }
): string {
  const params = new URLSearchParams();
  params.set('export', exportType);

  if (options?.onlyFilled) {
    params.set('only_filled', '1');
  }

  const filters = options?.filters;
  if (filters) {
    (['search', 'status', 'format', 'surgery_type', 'consultant', 'date_from', 'date_to'] as const).forEach(
      (key) => {
        const val = filters[key]?.trim();
        if (val && val !== 'all') {
          params.set(key, val);
        }
      }
    );
  }

  return `${basePath}?${params.toString()}`;
}

export function buildClinicalExamExportUrl(
  exportType: 'csv' | 'json',
  options?: { onlyFilled?: boolean; filters?: ClinicalExamExportFilters }
): string {
  return buildAdmissionDatasetExportUrl('/admissions/export/clinical-exam', exportType, options);
}

export function buildOperativeNotesExportUrl(
  exportType: 'csv' | 'json',
  options?: { onlyFilled?: boolean; filters?: ClinicalExamExportFilters }
): string {
  return buildAdmissionDatasetExportUrl('/admissions/export/operative-notes', exportType, options);
}

export function buildClinicalExamExportMenuItems(
  filters?: ClinicalExamExportFilters
): ActionDropdownItem[] {
  const hasFilters = Boolean(
    filters &&
      (['search', 'status', 'format', 'surgery_type', 'consultant', 'date_from', 'date_to'] as const).some(
        (key) => {
          const val = filters[key]?.trim();
          return Boolean(val && val !== 'all');
        }
      )
  );

  const items: ActionDropdownItem[] = [];

  if (hasFilters) {
    items.push(
      { type: 'header', label: 'Filtered Admissions (2.2 Exam)' },
      {
        type: 'external',
        label: 'Filtered Records — CSV (Excel)',
        href: buildClinicalExamExportUrl('csv', { filters }),
        iconClass: 'bi bi-file-earmark-spreadsheet text-success',
        target: '_self',
      },
      {
        type: 'external',
        label: 'Filtered Records — JSON + Analytics',
        href: buildClinicalExamExportUrl('json', { filters }),
        iconClass: 'bi bi-filetype-json text-primary',
        target: '_self',
      },
      { type: 'divider' }
    );
  }

  items.push(
    { type: 'header', label: 'All Live DB Records (2.2 Exam)' },
    {
      type: 'external',
      label: 'All Records — CSV (Excel)',
      href: buildClinicalExamExportUrl('csv'),
      iconClass: 'bi bi-file-earmark-spreadsheet text-success',
      target: '_self',
    },
    {
      type: 'external',
      label: 'All Records — JSON + Analytics',
      href: buildClinicalExamExportUrl('json'),
      iconClass: 'bi bi-filetype-json text-primary',
      target: '_self',
      className: 'fw-semibold',
    },
    { type: 'divider' },
    {
      type: 'external',
      label: 'Only Filled 2.2 Exams — CSV',
      href: buildClinicalExamExportUrl('csv', { onlyFilled: true }),
      iconClass: 'bi bi-check2-square text-dark',
      target: '_self',
    },
    {
      type: 'external',
      label: 'Only Filled 2.2 Exams — JSON + Analytics',
      href: buildClinicalExamExportUrl('json', { onlyFilled: true }),
      iconClass: 'bi bi-braces text-dark',
      target: '_self',
    }
  );

  return items;
}

