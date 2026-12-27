import React from 'react';

export interface DailyAdmissionPoint {
  date: string;
  day: number;
  weekday: string;
  count: number;
  isToday: boolean;
  isFuture: boolean;
}

export interface DailyAdmissionsCardProps {
  monthLabel: string;
  shortMonth: string;
  isCurrentMonth: boolean;
  totalPatients: number;
  todayAdmissions: number;
  peakDay: { date: string; day: number; count: number } | null;
  dailyAverage: number;
  dailyAdmissions: DailyAdmissionPoint[];
  updatedAt?: string;
  timezone?: string;
  selectedDate?: string | null;
  isLoading?: boolean;
  onRefresh: () => void;
  onSelectDate?: (date: string | null) => void;
}

function formatLiveTime(iso?: string, timezone?: string): string {
  if (!iso) return '';
  try {
    return new Intl.DateTimeFormat('en-IN', {
      timeZone: timezone || 'Asia/Kolkata',
      hour: '2-digit',
      minute: '2-digit',
      second: '2-digit',
      hour12: true,
    }).format(new Date(iso));
  } catch {
    return '';
  }
}

export default function DailyAdmissionsCard({
  monthLabel,
  shortMonth,
  isCurrentMonth,
  totalPatients,
  todayAdmissions,
  peakDay,
  dailyAverage,
  dailyAdmissions,
  updatedAt,
  timezone,
  selectedDate,
  isLoading = false,
  onRefresh,
  onSelectDate,
}: DailyAdmissionsCardProps) {
  const maxCount = Math.max(1, ...dailyAdmissions.map((d) => d.count));
  const midCount = maxCount >= 2 ? Math.round(maxCount / 2) : null;
  const lastUpdated = formatLiveTime(updatedAt, timezone);
  const lastDayNum = dailyAdmissions.length || 30;

  return (
    <div
      className="card h-100 border-0 shadow-sm p-2 p-md-3"
      style={{ borderRadius: '16px' }}
      data-testid="daily-admissions-card"
    >
      {/* Top Header */}
      <div className="d-flex align-items-center justify-content-between mb-1">
        <div className="d-flex align-items-center gap-1 min-w-0">
          <span
            className="text-muted small text-uppercase fw-semibold text-truncate"
            style={{ fontSize: '11px', letterSpacing: '0.05em' }}
          >
            Daily Admissions
          </span>
          <span
            className="rounded-circle bg-success d-inline-block flex-shrink-0"
            style={{ width: '6px', height: '6px' }}
            title={`Live (auto-refreshes every 30s)${lastUpdated ? ` · Updated ${lastUpdated}` : ''}`}
            aria-label="Live"
          />
        </div>
        <div className="d-flex align-items-center gap-1 flex-shrink-0">
          <button
            type="button"
            className="btn btn-sm p-0 border-0 bg-transparent text-muted d-inline-flex align-items-center justify-content-center"
            style={{ width: '24px', height: '24px' }}
            onClick={onRefresh}
            disabled={isLoading}
            title={`Refresh daily admissions${lastUpdated ? ` (updated ${lastUpdated})` : ''}`}
            aria-label="Refresh daily admissions"
          >
            {isLoading ? (
              <span className="spinner-border spinner-border-sm" style={{ width: '12px', height: '12px' }} role="status" aria-hidden="true"></span>
            ) : (
              <i className="bi bi-arrow-clockwise" style={{ fontSize: '13px' }}></i>
            )}
          </button>
          <span
            className="p-2 rounded-circle d-inline-flex align-items-center justify-content-center"
            style={{ background: '#eff6ff', color: '#2563eb' }}
          >
            <i className="bi bi-bar-chart-fill"></i>
          </span>
        </div>
      </div>

      {/* Main Count + Today Badge */}
      {isLoading ? (
        <div className="h3 fw-bold mb-1 placeholder-glow" style={{ minHeight: '34px' }}>
          <span className="placeholder col-4 rounded"></span>
        </div>
      ) : (
        <div className="d-flex align-items-baseline justify-content-between gap-2 mb-1">
          <div
            className={`h3 fw-bold mb-0 ${totalPatients === 0 ? 'text-muted' : 'text-dark'}`}
            data-testid="summary-card-totalPatients"
          >
            {totalPatients}
          </div>
          <div className="d-flex align-items-center gap-1 flex-wrap justify-content-end">
            {isCurrentMonth && (
              <span
                className="badge bg-success-subtle text-success-emphasis border border-success-subtle"
                style={{ fontSize: '10px', fontWeight: 600 }}
              >
                Today: {todayAdmissions}
              </span>
            )}
            {selectedDate && onSelectDate && (
              <button
                type="button"
                className="btn btn-link p-0 text-decoration-none text-primary fw-semibold"
                style={{ fontSize: '10px' }}
                onClick={() => onSelectDate(null)}
                title="Clear day filter"
              >
                Clear
              </button>
            )}
          </div>
        </div>
      )}

      {/* Day-by-Day Bar Chart with Left IP Count Axis & Every Day Label at Bottom */}
      <div className="d-flex align-items-stretch gap-1 mb-1">
        {/* Left Y-Axis: Number of IPs */}
        <div
          className="d-flex flex-column justify-content-between align-items-end text-muted flex-shrink-0"
          style={{ height: '62px', fontSize: '9px', lineHeight: 1, minWidth: '16px', paddingBottom: '14px' }}
          title="Number of IP Admissions"
          aria-hidden="true"
        >
          <span>{maxCount}</span>
          {midCount !== null && midCount !== maxCount && midCount !== 0 && (
            <span>{midCount}</span>
          )}
          <span>0</span>
        </div>

        {/* Scrollable Bars + Aligned Day Numbers on Narrow Screens */}
        <div className="flex-grow-1 min-w-0 overflow-x-auto" style={{ WebkitOverflowScrolling: 'touch' }}>
          <div
            className="d-flex align-items-end w-100 border-start border-bottom border-secondary-subtle ps-1"
            style={{
              minWidth: `${Math.max(lastDayNum * 15, 360)}px`,
              height: '48px',
              gap: '2px',
              backgroundImage:
                'linear-gradient(to bottom, rgba(148,163,184,0.22) 1px, transparent 1px), linear-gradient(to bottom, rgba(148,163,184,0.16) 1px, transparent 1px)',
              backgroundSize: '100% 50%',
              backgroundPosition: '0 0, 0 100%',
            }}
            role="list"
            aria-label={`Daily admissions for ${monthLabel}`}
          >
            {dailyAdmissions.map((point) => {
              const isSelected = selectedDate === point.date;
              const barHeightPx =
                point.count > 0 ? Math.max(6, Math.round((point.count / maxCount) * 34)) : 2;
              const barColor = point.isToday
                ? '#15803d'
                : isSelected
                ? '#1d4ed8'
                : point.count > 0
                ? '#3b82f6'
                : point.isFuture
                ? '#e2e8f0'
                : '#cbd5e1';

              return (
                <button
                  key={point.date}
                  type="button"
                  role="listitem"
                  onClick={() => onSelectDate?.(isSelected ? null : point.date)}
                  title={`${point.weekday}, ${point.date}: ${point.count} IP${point.count === 1 ? '' : 's'}${
                    point.isToday ? ' (Today)' : ''
                  }`}
                  aria-label={`${point.weekday} ${point.day} ${shortMonth}: ${point.count} IP admissions`}
                  aria-pressed={isSelected}
                  className="btn p-0 border-0 bg-transparent d-flex flex-column align-items-center justify-content-end flex-grow-1 h-100"
                  style={{
                    minWidth: '13px',
                    cursor: onSelectDate ? 'pointer' : 'default',
                    borderRadius: '2px',
                    backgroundColor: isSelected ? '#dbeafe' : undefined,
                  }}
                >
                  {point.count > 0 && (
                    <span
                      className={`lh-1 mb-0 ${point.isToday ? 'text-success fw-bold' : 'text-secondary fw-semibold'}`}
                      style={{ fontSize: '8.5px', marginBottom: '1px' }}
                    >
                      {point.count}
                    </span>
                  )}
                  <span
                    className="d-block w-100 rounded-top"
                    style={{
                      maxWidth: '14px',
                      height: `${barHeightPx}px`,
                      backgroundColor: barColor,
                      transition: 'height 0.25s ease, background-color 0.2s ease',
                      opacity: point.isFuture && point.count === 0 ? 0.5 : 1,
                    }}
                  />
                </button>
              );
            })}
          </div>

          {/* Bottom X-Axis: Every Day Number Aligned Under Its Bar */}
          <div
            className="d-flex align-items-center w-100 ps-1 text-muted"
            style={{
              minWidth: `${Math.max(lastDayNum * 15, 360)}px`,
              height: '14px',
              gap: '2px',
              fontSize: '8.5px',
              lineHeight: '14px',
            }}
            aria-hidden="true"
          >
            {dailyAdmissions.map((point) => (
              <span
                key={point.date}
                className={`text-center flex-grow-1 ${
                  point.isToday
                    ? 'text-success fw-bold'
                    : selectedDate === point.date
                    ? 'text-primary fw-bold'
                    : ''
                }`}
                style={{ minWidth: '13px' }}
              >
                {point.day}
              </span>
            ))}
          </div>
        </div>
      </div>

      {/* Footer Line */}
      <div className="d-flex justify-content-between align-items-center text-muted" style={{ fontSize: '11px' }}>
        <span className="text-truncate">
          {peakDay && peakDay.count > 0
            ? `Avg ${dailyAverage}/d · Peak Day ${peakDay.day} (${peakDay.count} IP${peakDay.count === 1 ? '' : 's'})`
            : `IPs by day · ${shortMonth}`}
        </span>
        <span className="flex-shrink-0 ms-2" style={{ fontSize: '9.5px', opacity: 0.85 }}>
          IPs / Day
        </span>
      </div>
    </div>
  );
}
