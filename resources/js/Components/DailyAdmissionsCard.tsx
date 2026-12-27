import React, { useState } from 'react';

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
  const [hoveredPoint, setHoveredPoint] = useState<DailyAdmissionPoint | null>(null);

  const maxCount = Math.max(1, ...dailyAdmissions.map((d) => d.count));
  const axisTop = maxCount <= 2 ? 2 : Math.ceil(maxCount / 2) * 2;
  const axisMid = axisTop / 2;
  const lastUpdated = formatLiveTime(updatedAt, timezone);
  const lastDayNum = dailyAdmissions.length || 30;
  const activeMonthShort = shortMonth.split(' ')[0] || shortMonth;

  return (
    <div
      className="card h-100 border-0 shadow-sm p-3 d-flex flex-column justify-content-between"
      style={{
        borderRadius: '16px',
        background: 'linear-gradient(180deg, #ffffff 0%, #f8fafc 100%)',
      }}
      data-testid="daily-admissions-card"
    >
      {/* Top Header Band: Title + KPI + Inline Stats + Refresh */}
      <div className="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-2">
        <div className="d-flex align-items-center gap-2 min-w-0">
          <div
            className="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0"
            style={{ width: '36px', height: '36px', background: '#eff6ff', color: '#2563eb' }}
          >
            <i className="bi bi-bar-chart-fill" style={{ fontSize: '16px' }}></i>
          </div>
          <div className="min-w-0">
            <div className="d-flex align-items-center gap-2">
              <span
                className="text-muted text-uppercase fw-semibold"
                style={{ fontSize: '11px', letterSpacing: '0.05em' }}
              >
                Daily Admissions
              </span>
              <span
                className="badge d-inline-flex align-items-center gap-1 rounded-pill px-2 py-0"
                style={{
                  backgroundColor: '#ecfdf5',
                  color: '#047857',
                  border: '1px solid #a7f3d0',
                  fontSize: '9.5px',
                  fontWeight: 600,
                  height: '17px',
                }}
                title={`Auto-refreshes every 30s${lastUpdated ? ` · Last updated ${lastUpdated}` : ''}`}
              >
                <span
                  className="rounded-circle d-inline-block"
                  style={{
                    width: '5px',
                    height: '5px',
                    backgroundColor: '#10b981',
                    boxShadow: '0 0 0 2px rgba(16,185,129,0.25)',
                  }}
                  aria-hidden="true"
                />
                Live
              </span>
            </div>
            {isLoading ? (
              <div className="placeholder-glow mt-1" style={{ height: '24px', width: '96px' }}>
                <span className="placeholder col-12 rounded"></span>
              </div>
            ) : (
              <div className="d-flex align-items-baseline gap-2 flex-wrap">
                <span
                  className={`fw-bold lh-1 ${totalPatients === 0 ? 'text-muted' : 'text-dark'}`}
                  style={{ fontSize: '1.45rem', fontVariantNumeric: 'tabular-nums' }}
                  data-testid="summary-card-totalPatients"
                >
                  {totalPatients}
                </span>
                <span className="text-muted" style={{ fontSize: '11px' }}>
                  IPs in {shortMonth}
                </span>
              </div>
            )}
          </div>
        </div>

        <div className="d-flex flex-wrap align-items-center justify-content-end gap-1">
          {hoveredPoint ? (
            <span
              className="badge bg-dark text-white rounded-pill px-2 py-1"
              style={{ fontSize: '10.5px', fontWeight: 500, fontVariantNumeric: 'tabular-nums' }}
            >
              {hoveredPoint.weekday}, {hoveredPoint.day} {activeMonthShort}:{' '}
              <strong>
                {hoveredPoint.count} IP{hoveredPoint.count === 1 ? '' : 's'}
              </strong>
            </span>
          ) : (
            <>
              {isCurrentMonth && (
                <span
                  className="badge rounded-pill px-2 py-1"
                  style={{
                    backgroundColor: '#ecfdf5',
                    color: '#065f46',
                    border: '1px solid #a7f3d0',
                    fontSize: '10.5px',
                    fontWeight: 600,
                    fontVariantNumeric: 'tabular-nums',
                  }}
                >
                  Today: {todayAdmissions}
                </span>
              )}
              <span
                className="badge bg-white text-secondary border rounded-pill px-2 py-1"
                style={{ fontSize: '10.5px', fontWeight: 500, fontVariantNumeric: 'tabular-nums' }}
              >
                Avg {dailyAverage}/d
              </span>
              {peakDay && peakDay.count > 0 && (
                <span
                  className="badge rounded-pill px-2 py-1 d-none d-sm-inline-flex"
                  style={{
                    backgroundColor: '#eff6ff',
                    color: '#1d4ed8',
                    border: '1px solid #bfdbfe',
                    fontSize: '10.5px',
                    fontWeight: 600,
                    fontVariantNumeric: 'tabular-nums',
                  }}
                >
                  Peak D{peakDay.day}: {peakDay.count}
                </span>
              )}
            </>
          )}
          <button
            type="button"
            className="btn btn-sm btn-light border rounded-circle p-0 d-inline-flex align-items-center justify-content-center text-secondary"
            style={{ width: '26px', height: '26px' }}
            onClick={onRefresh}
            disabled={isLoading}
            title={`Refresh daily admissions${lastUpdated ? ` (updated ${lastUpdated})` : ''}`}
            aria-label="Refresh daily admissions"
          >
            {isLoading ? (
              <span
                className="spinner-border spinner-border-sm"
                style={{ width: '11px', height: '11px' }}
                role="status"
                aria-hidden="true"
              ></span>
            ) : (
              <i className="bi bi-arrow-clockwise" style={{ fontSize: '12px' }}></i>
            )}
          </button>
        </div>
      </div>

      {/* Bar Chart Area: Left IP Count Y-Axis + Unified Bar/Day Grid Columns */}
      <div className="d-flex align-items-stretch gap-1 mt-1">
        {/* Left Y-Axis: Number of IPs (aligned strictly to the 68px bar plot height) */}
        <div className="d-flex flex-column flex-shrink-0" style={{ minWidth: '18px' }} aria-hidden="true">
          <div
            className="d-flex flex-column justify-content-between align-items-end text-muted pe-1 border-end border-secondary-subtle"
            style={{
              height: '68px',
              fontSize: '9.5px',
              fontWeight: 500,
              lineHeight: 1,
              fontVariantNumeric: 'tabular-nums',
            }}
          >
            <span>{axisTop}</span>
            <span>{axisMid}</span>
            <span>0</span>
          </div>
          <div style={{ height: '20px' }} />
        </div>

        {/* Scrollable Unified Columns: Bar + Count + Day Share Exact Same Track */}
        <div className="flex-grow-1 min-w-0 overflow-x-auto" style={{ WebkitOverflowScrolling: 'touch' }}>
          <div
            style={{
              display: 'grid',
              gridTemplateColumns: `repeat(${Math.max(1, dailyAdmissions.length)}, minmax(15px, 1fr))`,
              minWidth: `${Math.max(lastDayNum * 15, 390)}px`,
            }}
            role="list"
            aria-label={`Daily admissions for ${monthLabel}`}
            onMouseLeave={() => setHoveredPoint(null)}
          >
            {dailyAdmissions.map((point) => {
              const isSelected = selectedDate === point.date;
              const isHovered = hoveredPoint?.date === point.date;
              const isWeekend = point.weekday === 'Sat' || point.weekday === 'Sun';
              const barHeightPx =
                point.count > 0 ? Math.max(8, Math.round((point.count / axisTop) * 50)) : 3;

              const barBackground = point.isToday
                ? 'linear-gradient(180deg, #15803d 0%, #22c55e 100%)'
                : isSelected
                ? 'linear-gradient(180deg, #1e40af 0%, #2563eb 100%)'
                : point.count > 0
                ? isHovered
                  ? 'linear-gradient(180deg, #1d4ed8 0%, #3b82f6 100%)'
                  : 'linear-gradient(180deg, #2563eb 0%, #60a5fa 100%)'
                : point.isFuture
                ? '#e2e8f0'
                : '#cbd5e1';

              return (
                <button
                  key={point.date}
                  type="button"
                  role="listitem"
                  onClick={() => onSelectDate?.(isSelected ? null : point.date)}
                  onMouseEnter={() => setHoveredPoint(point)}
                  onFocus={() => setHoveredPoint(point)}
                  onBlur={() => setHoveredPoint(null)}
                  title={`${point.weekday}, ${point.date}: ${point.count} IP${point.count === 1 ? '' : 's'}${
                    point.isToday ? ' (Today)' : ''
                  }`}
                  aria-label={`${point.weekday} ${point.day} ${shortMonth}: ${point.count} IP admissions`}
                  aria-pressed={isSelected}
                  className="d-flex flex-column align-items-stretch border-0 p-0 m-0 rounded-2"
                  style={{
                    minWidth: 0,
                    cursor: onSelectDate ? 'pointer' : 'default',
                    backgroundColor: isSelected
                      ? 'rgba(59,130,246,0.14)'
                      : isHovered
                      ? 'rgba(148,163,184,0.14)'
                      : 'transparent',
                    transition: 'background-color 0.15s ease',
                  }}
                >
                  {/* Plot cell (68px): count + bar + continuous X-axis baseline */}
                  <span
                    className="d-flex flex-column align-items-center justify-content-end w-100 border-bottom border-secondary-subtle"
                    style={{
                      height: '68px',
                      padding: '0 2px',
                      backgroundImage:
                        'linear-gradient(to bottom, rgba(148,163,184,0.22) 1px, transparent 1px), linear-gradient(to bottom, rgba(148,163,184,0.18) 1px, transparent 1px)',
                      backgroundSize: '100% 1px, 100% 1px',
                      backgroundRepeat: 'no-repeat',
                      backgroundPosition: '0 0, 0 50%',
                    }}
                  >
                    {point.count > 0 && (
                      <span
                        className={`lh-1 ${
                          point.isToday
                            ? 'text-success fw-bold'
                            : isSelected || isHovered
                            ? 'text-primary fw-bold'
                            : 'text-secondary fw-semibold'
                        }`}
                        style={{
                          fontSize: '9px',
                          marginBottom: '2px',
                          fontVariantNumeric: 'tabular-nums',
                        }}
                      >
                        {point.count}
                      </span>
                    )}
                    <span
                      className="d-block w-100"
                      style={{
                        maxWidth: '12px',
                        height: `${barHeightPx}px`,
                        background: barBackground,
                        borderRadius: '3px 3px 0 0',
                        transition: 'height 0.25s ease',
                        opacity: point.isFuture && point.count === 0 ? 0.55 : 1,
                      }}
                    />
                  </span>

                  {/* Day label cell (20px): guaranteed exact center match with bar above */}
                  <span
                    className="d-flex align-items-center justify-content-center w-100"
                    style={{ height: '20px', fontSize: '9px', fontVariantNumeric: 'tabular-nums' }}
                  >
                    <span
                      className={`d-inline-flex align-items-center justify-content-center ${
                        point.isToday
                          ? 'bg-success text-white rounded-circle fw-bold'
                          : isSelected
                          ? 'bg-primary text-white rounded-circle fw-bold'
                          : isWeekend
                          ? 'text-muted opacity-75'
                          : 'text-secondary'
                      }`}
                      style={{
                        width: point.isToday || isSelected ? '16px' : 'auto',
                        height: '16px',
                        lineHeight: 1,
                      }}
                    >
                      {point.day}
                    </span>
                  </span>
                </button>
              );
            })}
          </div>
        </div>
      </div>

      {/* Subtle Footer Legend & Timestamp */}
      <div
        className="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 mt-1 border-top"
        style={{ fontSize: '10.5px', borderColor: 'rgba(226,232,240,0.8)' }}
      >
        <div className="d-flex align-items-center gap-3 text-muted">
          <span className="d-inline-flex align-items-center gap-1">
            <span
              className="rounded-1 d-inline-block"
              style={{ width: '8px', height: '8px', background: '#3b82f6' }}
            />
            IPs / Day
          </span>
          {isCurrentMonth && (
            <span className="d-inline-flex align-items-center gap-1">
              <span
                className="rounded-1 d-inline-block"
                style={{ width: '8px', height: '8px', background: '#16a34a' }}
              />
              Today
            </span>
          )}
        </div>

        <div className="d-flex align-items-center gap-2 text-muted">
          {selectedDate && onSelectDate ? (
            <button
              type="button"
              className="btn btn-link p-0 text-decoration-none text-primary fw-semibold"
              style={{ fontSize: '10.5px' }}
              onClick={() => onSelectDate(null)}
            >
              <i className="bi bi-x-circle me-1"></i>
              Clear {selectedDate}
            </button>
          ) : (
            <span className="d-none d-sm-inline">Click a day to filter</span>
          )}
          {lastUpdated && <span style={{ fontVariantNumeric: 'tabular-nums' }}>· {lastUpdated}</span>}
        </div>
      </div>
    </div>
  );
}
