import { ReactNode, useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';
import Sidebar from '../Components/Sidebar';
import DocumentPreviewModal from '../Components/DocumentPreviewModal';

interface Props {
  children: ReactNode;
}

export default function AppLayout({ children }: Props) {
  const { flash, errors } = usePage<{
    flash: { status?: string; error?: string };
    errors: Record<string, string>;
  }>().props;

  const [dismissedStatus, setDismissedStatus] = useState<string | null>(null);
  const [dismissedError, setDismissedError] = useState<string | null>(null);

  useEffect(() => {
    setDismissedStatus(null);
  }, [flash?.status]);

  useEffect(() => {
    setDismissedError(null);
  }, [flash?.error]);

  const [collapsed, setCollapsed] = useState(() => {
    if (typeof window !== 'undefined') {
      try {
        return localStorage.getItem('guru_sidebar_collapsed') === 'true';
      } catch {
        return false;
      }
    }
    return false;
  });

  const toggleSidebar = () => {
    setCollapsed((prev) => {
      const next = !prev;
      try {
        localStorage.setItem('guru_sidebar_collapsed', String(next));
      } catch {}
      return next;
    });
  };

  const hasErrors = Object.keys(errors || {}).length > 0;
  const showStatus = Boolean(flash?.status && dismissedStatus !== flash.status);
  const showError = Boolean(flash?.error && dismissedError !== flash.error);

  return (
    <div className={`fg-app-shell ${collapsed ? 'sidebar-collapsed' : ''}`}>
      <Sidebar collapsed={collapsed} onToggleCollapse={toggleSidebar} />

      <div className="fg-main-wrapper">
        <main className="fg-main-content">
          {showStatus && (
            <div
              className="alert alert-success alert-dismissible fade show no-print shadow-sm"
              role="alert"
            >
              <i className="bi bi-check-circle-fill me-2"></i> {flash.status}
              <button
                type="button"
                className="btn-close"
                aria-label="Close"
                onClick={() => setDismissedStatus(flash.status || null)}
              ></button>
            </div>
          )}

          {showError && (
            <div
              className="alert alert-danger alert-dismissible fade show no-print shadow-sm"
              role="alert"
            >
              <i className="bi bi-exclamation-triangle-fill me-2"></i> {flash.error}
              <button
                type="button"
                className="btn-close"
                aria-label="Close"
                onClick={() => setDismissedError(flash.error || null)}
              ></button>
            </div>
          )}

          {hasErrors && (
            <div className="alert alert-danger no-print shadow-sm" role="alert">
              <strong className="d-flex align-items-center mb-1">
                <i className="bi bi-x-octagon-fill me-2"></i> Please fix the following:
              </strong>
              <ul className="mb-0 ps-3">
                {Object.values(errors).map((err, i) => (
                  <li key={i}>{err}</li>
                ))}
              </ul>
            </div>
          )}

          {children}
        </main>
      </div>

      <DocumentPreviewModal />
    </div>
  );
}
