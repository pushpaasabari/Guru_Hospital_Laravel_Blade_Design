import React, { useCallback, useState } from 'react';

const STORAGE_PREFIX = 'gh_quick_panel:';

export function useQuickPanelVisibility(key: string, defaultVisible = false) {
  const [visible, setVisibleState] = useState<boolean>(() => {
    if (typeof window === 'undefined') return defaultVisible;
    try {
      const saved = window.localStorage.getItem(`${STORAGE_PREFIX}${key}`);
      if (saved === '0') return false;
      if (saved === '1') return true;
    } catch {
      // Ignore storage access errors (private browsing, quota, etc.)
    }
    return defaultVisible;
  });

  const setVisible = useCallback(
    (next: boolean | ((prev: boolean) => boolean)) => {
      setVisibleState((prev) => {
        const value = typeof next === 'function' ? next(prev) : next;
        try {
          window.localStorage.setItem(`${STORAGE_PREFIX}${key}`, value ? '1' : '0');
        } catch {
          // Ignore storage access errors
        }
        return value;
      });
    },
    [key]
  );

  const toggle = useCallback(() => {
    setVisible((prev) => !prev);
  }, [setVisible]);

  return [visible, toggle, setVisible] as const;
}

interface QuickPanelToggleProps {
  visible: boolean;
  onToggle: () => void;
  label?: string;
  compact?: boolean;
  className?: string;
}

export default function QuickPanelToggle({
  visible,
  onToggle,
  label,
  compact = false,
  className = '',
}: QuickPanelToggleProps) {
  const actionLabel = visible ? 'Hide' : 'View';
  const ariaLabel = label ? `${actionLabel} ${label}` : actionLabel;

  if (compact) {
    return (
      <button
        type="button"
        onClick={onToggle}
        aria-expanded={visible}
        aria-label={ariaLabel}
        title={ariaLabel}
        className={`btn btn-link p-0 text-decoration-none text-secondary d-inline-flex align-items-center gap-1 fw-normal ${className}`}
        style={{ fontSize: '10.5px', lineHeight: 1.2 }}
      >
        <i className={`bi ${visible ? 'bi-eye-slash' : 'bi-eye'}`}></i>
        <span>{actionLabel}</span>
      </button>
    );
  }

  return (
    <button
      type="button"
      onClick={onToggle}
      aria-expanded={visible}
      aria-label={ariaLabel}
      title={ariaLabel}
      className={`btn btn-sm btn-outline-secondary bg-white py-0 px-2 d-inline-flex align-items-center gap-1 flex-shrink-0 ${className}`}
      style={{ fontSize: '11px', borderRadius: '999px' }}
    >
      <i className={`bi ${visible ? 'bi-eye-slash' : 'bi-eye'}`}></i>
      <span>{actionLabel}</span>
    </button>
  );
}
