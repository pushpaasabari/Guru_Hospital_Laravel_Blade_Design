import React, { useMemo } from 'react';

export interface DataTablePaginationFooterProps {
  currentPage: number;
  totalPages: number;
  pageSize: number;
  totalEntries: number;
  totalUnfiltered: number;
  isFiltered: boolean;
  itemLabel?: string;
  ariaLabel?: string;
  onPageChange: (page: number) => void;
}

export function DataTableSortIcon({
  active,
  direction,
}: {
  active: boolean;
  direction: 'asc' | 'desc';
}) {
  if (!active) {
    return (
      <i
        className="bi bi-arrow-down-up text-muted ms-1 opacity-50 flex-shrink-0"
        style={{ fontSize: '11px' }}
      ></i>
    );
  }
  return direction === 'asc' ? (
    <i
      className="bi bi-sort-alpha-down text-primary ms-1 fw-bold flex-shrink-0"
      style={{ fontSize: '13px' }}
    ></i>
  ) : (
    <i
      className="bi bi-sort-alpha-down-alt text-primary ms-1 fw-bold flex-shrink-0"
      style={{ fontSize: '13px' }}
    ></i>
  );
}

export default function DataTablePaginationFooter({
  currentPage,
  totalPages,
  pageSize,
  totalEntries,
  totalUnfiltered,
  isFiltered,
  itemLabel = 'entries',
  ariaLabel = 'DataTable pagination',
  onPageChange,
}: DataTablePaginationFooterProps) {
  const pageNumbers = useMemo(() => {
    if (totalPages <= 7) {
      return Array.from({ length: totalPages }, (_, i) => i + 1);
    }
    if (currentPage <= 4) {
      return [1, 2, 3, 4, 5, '...', totalPages] as const;
    }
    if (currentPage >= totalPages - 3) {
      return [
        1,
        '...',
        totalPages - 4,
        totalPages - 3,
        totalPages - 2,
        totalPages - 1,
        totalPages,
      ] as const;
    }
    return [1, '...', currentPage - 1, currentPage, currentPage + 1, '...', totalPages] as const;
  }, [currentPage, totalPages]);

  return (
    <div className="card-footer bg-white p-3 border-0 d-flex flex-wrap align-items-center justify-content-center justify-content-md-between gap-3">
      <div className="text-muted small" style={{ fontSize: '12.5px' }}>
        {totalEntries === 0 ? (
          `Showing 0 ${itemLabel}`
        ) : (
          <>
            Showing{' '}
            <span className="fw-semibold text-dark">
              {pageSize === -1 ? 1 : (currentPage - 1) * pageSize + 1}
            </span>{' '}
            to{' '}
            <span className="fw-semibold text-dark">
              {pageSize === -1 ? totalEntries : Math.min(currentPage * pageSize, totalEntries)}
            </span>{' '}
            of <span className="fw-semibold text-dark">{totalEntries}</span> {itemLabel}
            {isFiltered && (
              <span className="ms-1 text-muted">(filtered from {totalUnfiltered} records)</span>
            )}
          </>
        )}
      </div>

      {totalPages > 1 && pageSize !== -1 && (
        <nav aria-label={ariaLabel}>
          <ul className="pagination pagination-sm mb-0 gap-1">
            <li className={`page-item ${currentPage === 1 ? 'disabled' : ''}`}>
              <button
                type="button"
                className="page-link shadow-none border-0"
                onClick={() => onPageChange(1)}
                disabled={currentPage === 1}
                style={{ borderRadius: '6px' }}
                title="First Page"
                aria-label="First page"
              >
                <i className="bi bi-chevron-double-left"></i>
              </button>
            </li>

            <li className={`page-item ${currentPage === 1 ? 'disabled' : ''}`}>
              <button
                type="button"
                className="page-link shadow-none border-0"
                onClick={() => onPageChange(Math.max(1, currentPage - 1))}
                disabled={currentPage === 1}
                style={{ borderRadius: '6px' }}
                title="Previous Page"
                aria-label="Previous page"
              >
                <i className="bi bi-chevron-left"></i>
              </button>
            </li>

            {pageNumbers.map((page, idx) => {
              if (page === '...') {
                return (
                  <li key={`ellipsis-${idx}`} className="page-item disabled">
                    <span className="page-link border-0 text-muted">...</span>
                  </li>
                );
              }
              const isCurrent = currentPage === page;
              return (
                <li key={`page-${page}`} className={`page-item ${isCurrent ? 'active' : ''}`}>
                  <button
                    type="button"
                    className={`page-link shadow-none border-0 ${
                      isCurrent ? 'bg-primary text-white fw-bold' : 'text-dark'
                    }`}
                    onClick={() => onPageChange(Number(page))}
                    aria-current={isCurrent ? 'page' : undefined}
                    style={{ borderRadius: '6px', minWidth: '30px', textAlign: 'center' }}
                  >
                    {page}
                  </button>
                </li>
              );
            })}

            <li className={`page-item ${currentPage === totalPages ? 'disabled' : ''}`}>
              <button
                type="button"
                className="page-link shadow-none border-0"
                onClick={() => onPageChange(Math.min(totalPages, currentPage + 1))}
                disabled={currentPage === totalPages}
                style={{ borderRadius: '6px' }}
                title="Next Page"
                aria-label="Next page"
              >
                <i className="bi bi-chevron-right"></i>
              </button>
            </li>

            <li className={`page-item ${currentPage === totalPages ? 'disabled' : ''}`}>
              <button
                type="button"
                className="page-link shadow-none border-0"
                onClick={() => onPageChange(totalPages)}
                disabled={currentPage === totalPages}
                style={{ borderRadius: '6px' }}
                title="Last Page"
                aria-label="Last page"
              >
                <i className="bi bi-chevron-double-right"></i>
              </button>
            </li>
          </ul>
        </nav>
      )}
    </div>
  );
}
