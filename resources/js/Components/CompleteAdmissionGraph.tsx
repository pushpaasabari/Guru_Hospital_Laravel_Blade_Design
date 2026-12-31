import React, { useMemo, useState } from 'react';

export interface AdmissionGraphPoint {
  key: string;
  label: string;
  short_label?: string;
  admissions: number;
  discharged: number;
  active: number;
  cancelled: number;
  deliveries: number;
  surgeries: number;
  medical?: number;
  observation?: number;
}

export interface AdmissionGraphData {
  granularity: 'day' | 'month';
  label: string;
  rows: AdmissionGraphPoint[];
  chart_rows?: AdmissionGraphPoint[];
  peak?: {
    label: string;
    short_label: string;
    admissions: number;
  } | null;
  average?: number;
}

interface Props {
  trends: AdmissionGraphData;
  totalCases: number;
}

export default function CompleteAdmissionGraph({ trends, totalCases }: Props) {
  const points = useMemo(() => {
    if (trends.chart_rows && trends.chart_rows.length > 0) {
      return trends.chart_rows;
    }
    return (trends.rows || []).map((r) => ({ ...r, short_label: r.short_label || r.label }));
  }, [trends]);

  const [hoveredKey, setHoveredKey] = useState<string | null>(null);

  const maxCount = useMemo(
    () => Math.max(0, ...points.map((p) => Number(p.admissions || 0))),
    [points]
  );

  const axisTop = useMemo(() => {
    if (maxCount <= 4) return Math.max(4, maxCount);
    if (maxCount <= 10) return Math.ceil(maxCount / 2) * 2;
    if (maxCount <= 25) return Math.ceil(maxCount / 5) * 5;
    return Math.ceil(maxCount / 10) * 10;
  }, [maxCount]);

  const midTick = Math.round(axisTop / 2);

  const hoveredPoint = useMemo(() => {
    if (hoveredKey) {
      return points.find((p) => p.key === hoveredKey) || null;
    }
    return null;
  }, [hoveredKey, points]);

  const unitLabel = trends.granularity === 'day' ? 'day' : 'month';
  const showEveryLabel = points.length <= 31;
  const labelStride = showEveryLabel ? 1 : Math.ceil(points.length / 24);
  const peakValue = trends.peak?.admissions ?? 0;

  return (
    <div className="card border-0 shadow-sm mb-3">
      <div className="card-header bg-white py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div className="d-flex flex-wrap align-items-center gap-2">
          <span className="fw-bold small text-dark">
            <i className="bi bi-bar-chart-line-fill text-primary me-2"></i>
            Admission Graph ({trends.granularity === 'day' ? 'Daily' : 'Monthly'})
          </span>
          <span className="badge bg-primary-subtle text-primary border border-primary-subtle fw-semibold">
            Total: {totalCases}
          </span>
          {trends.peak && (
            <span className="badge bg-success-subtle text-success border border-success-subtle fw-semibold">
              Peak: {trends.peak.admissions} ({trends.peak.label})
            </span>
          )}
          <span className="badge bg-light text-secondary border fw-semibold">
            Avg: {Number(trends.average ?? 0).toFixed(1)} / {unitLabel}
          </span>
        </div>

        <div className="d-flex flex-wrap align-items-center gap-3 small">
          {hoveredPoint ? (
            <span className="badge bg-dark text-white px-2 py-1 fw-normal" style={{ fontSize: '0.73rem' }}>
              <strong>{hoveredPoint.label}:</strong> {hoveredPoint.admissions} adm &bull;{' '}
              {hoveredPoint.discharged} disch &bull; {hoveredPoint.active} active &bull;{' '}
              {hoveredPoint.cancelled} cancel
            </span>
          ) : (
            <div className="d-flex align-items-center gap-2 text-muted" style={{ fontSize: '0.72rem' }}>
              <span className="d-inline-flex align-items-center gap-1">
                <span
                  className="rounded-1 d-inline-block"
                  style={{ width: 10, height: 10, background: 'linear-gradient(180deg,#2563eb,#60a5fa)' }}
                />
                Admissions
              </span>
              <span className="d-inline-flex align-items-center gap-1">
                <span
                  className="rounded-1 d-inline-block"
                  style={{ width: 10, height: 10, background: 'linear-gradient(180deg,#059669,#34d399)' }}
                />
                Peak {unitLabel}
              </span>
            </div>
          )}
        </div>
      </div>

      <div className="card-body py-3 px-3">
        {points.length === 0 ? (
          <div className="text-center text-muted small py-4">
            No admission data available to graph for the selected period.
          </div>
        ) : (
          <div style={{ overflowX: 'auto' }}>
            <div
              style={{
                display: 'flex',
                alignItems: 'stretch',
                minWidth: points.length > 20 ? `${points.length * 26 + 38}px` : '100%',
                gap: '6px',
              }}
            >
              {/* Left Y-axis column */}
              <div
                className="d-flex flex-column justify-content-between text-end text-muted font-monospace flex-shrink-0"
                style={{
                  width: 30,
                  height: 158,
                  marginTop: 18,
                  fontSize: '0.68rem',
                  lineHeight: 1,
                }}
                aria-hidden="true"
              >
                <span>{axisTop}</span>
                <span>{midTick}</span>
                <span>0</span>
              </div>

              {/* Unified CSS Grid columns so count, bar, baseline, and label stay strictly aligned */}
              <div className="flex-grow-1 position-relative">
                {/* Horizontal gridlines */}
                <div
                  className="position-absolute start-0 end-0"
                  style={{
                    top: 18,
                    height: 158,
                    pointerEvents: 'none',
                    zIndex: 0,
                  }}
                >
                  <div className="border-top border-light-subtle position-absolute start-0 end-0" style={{ top: 0 }} />
                  <div
                    className="position-absolute start-0 end-0"
                    style={{ top: '50%', borderTop: '1px dashed #e2e8f0' }}
                  />
                  <div className="border-top position-absolute start-0 end-0" style={{ bottom: 0, borderColor: '#94a3b8' }} />
                </div>

                <div
                  style={{
                    display: 'grid',
                    gridTemplateColumns: `repeat(${points.length}, minmax(0, 1fr))`,
                    gap: points.length > 24 ? '3px' : '6px',
                    position: 'relative',
                    zIndex: 1,
                  }}
                >
                  {points.map((pt, idx) => {
                    const count = Number(pt.admissions || 0);
                    const pct = axisTop > 0 ? (count / axisTop) * 100 : 0;
                    const barHeight = count > 0 ? Math.max(4, Math.round((pct / 100) * 156)) : 0;
                    const isPeak = peakValue > 0 && count === peakValue;
                    const isHovered = hoveredKey === pt.key;
                    const showLabel = idx % labelStride === 0 || idx === points.length - 1;

                    return (
                      <div
                        key={pt.key}
                        onMouseEnter={() => setHoveredKey(pt.key)}
                        onMouseLeave={() => setHoveredKey((prev) => (prev === pt.key ? null : prev))}
                        title={`${pt.label}: ${count} admission(s) (${pt.discharged} discharged, ${pt.active} active, ${pt.cancelled} cancelled)`}
                        style={{
                          display: 'grid',
                          gridTemplateRows: '18px 158px 22px',
                          alignItems: 'end',
                          justifyItems: 'center',
                          cursor: 'default',
                          borderRadius: 6,
                          backgroundColor: isHovered ? 'rgba(37, 99, 235, 0.06)' : 'transparent',
                          transition: 'background-color 0.15s ease',
                        }}
                      >
                        <span
                          className={`fw-semibold ${isPeak ? 'text-success' : count > 0 ? 'text-dark' : 'text-transparent'}`}
                          style={{
                            fontSize: '0.67rem',
                            lineHeight: '18px',
                            opacity: count > 0 ? 1 : 0,
                          }}
                        >
                          {count}
                        </span>

                        <div
                          className="w-100 d-flex align-items-end justify-content-center"
                          style={{ height: 158 }}
                        >
                          {count > 0 ? (
                            <div
                              style={{
                                width: points.length > 24 ? '72%' : '56%',
                                maxWidth: 34,
                                minWidth: 6,
                                height: `${barHeight}px`,
                                borderRadius: '4px 4px 0 0',
                                background: isPeak
                                  ? 'linear-gradient(180deg, #059669 0%, #34d399 100%)'
                                  : isHovered
                                  ? 'linear-gradient(180deg, #1d4ed8 0%, #3b82f6 100%)'
                                  : 'linear-gradient(180deg, #2563eb 0%, #60a5fa 100%)',
                                transition: 'height 0.25s ease, filter 0.15s ease',
                              }}
                            />
                          ) : (
                            <div
                              style={{
                                width: '40%',
                                maxWidth: 16,
                                height: '2px',
                                backgroundColor: '#e2e8f0',
                                borderRadius: 1,
                              }}
                            />
                          )}
                        </div>

                        <span
                          className={`text-nowrap ${isPeak || isHovered ? 'fw-bold text-dark' : 'text-muted'}`}
                          style={{
                            fontSize: points.length > 24 ? '0.64rem' : '0.7rem',
                            lineHeight: '22px',
                          }}
                        >
                          {showLabel ? pt.short_label || pt.label : ''}
                        </span>
                      </div>
                    );
                  })}
                </div>
              </div>
            </div>
          </div>
        )}
      </div>
    </div>
  );
}
