import React, { useEffect, useMemo, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import { downloadReportFile } from '../../utils/reportDownload';

interface ColumnDef {
  key: string;
  label: string;
  group?: string;
  computed?: string[];
}

interface RowDef {
  key: string;
  sl?: string;
  label: string;
  bold?: boolean;
  indent?: boolean;
  is_header?: boolean;
  is_total?: boolean;
  sum?: string[];
}

interface TotalDef {
  key: string;
  sl?: string;
  label: string;
  sum: string[];
}

interface SectionDef {
  id: string;
  sl?: string;
  title: string | null;
  repeat_header?: boolean;
  single_column?: boolean;
  columns: ColumnDef[];
  rows: RowDef[];
  totals: TotalDef[];
  page?: number;
}

interface CoverageDef {
  id: string;
  title: string;
  columns: ColumnDef[];
  rows: RowDef[];
  page?: number;
}

interface ReportPayload {
  month: string;
  month_label: string;
  period_from: string;
  period_to: string;
  institution_name: string;
  remarks: string;
  updated_at: string | null;
  updated_by_name: string | null;
  overrides_count: number;
  auto_summary: {
    deliveries: number;
    live_births: number;
    still_births: number;
    twins: number;
    lbw: number;
    lscs_night: number;
    sterilisation: number;
    iucd: number;
    mtp: number;
    other_abortions: number;
  };
  schema: {
    fw_sections: SectionDef[];
    delivery_sections: SectionDef[];
    demographic_sections: SectionDef[];
    mtp_sections: SectionDef[];
    coverage_delivered: CoverageDef;
    coverage_abortions: CoverageDef;
  };
  auto_values: Record<string, number>;
  overrides: Record<string, number>;
  values: Record<string, number>;
}

interface Props {
  report: ReportPayload;
}

type TabKey = 'all' | 'fw' | 'delivery' | 'demographic' | 'mtp' | 'coverage';

function shiftMonth(ym: string, delta: number): string {
  const [yStr, mStr] = ym.split('-');
  const y = Number(yStr) || new Date().getFullYear();
  const m = (Number(mStr) || 1) - 1 + delta;
  const d = new Date(y, m, 1);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
}

export default function FamilyWelfareReport({ report }: Props) {
  const [selectedMonth, setSelectedMonth] = useState<string>(report.month);
  const [activeTab, setActiveTab] = useState<TabKey>('all');
  const [institutionName, setInstitutionName] = useState<string>(report.institution_name);
  const [remarks, setRemarks] = useState<string>(report.remarks || '');
  const [overrides, setOverrides] = useState<Record<string, number>>(() => ({
    ...(report.overrides || {}),
  }));
  const [saving, setSaving] = useState(false);
  const [exporting, setExporting] = useState<'pdf' | 'image' | 'csv' | null>(null);
  const [exportError, setExportError] = useState<string | null>(null);

  useEffect(() => {
    setSelectedMonth(report.month);
    setInstitutionName(report.institution_name);
    setRemarks(report.remarks || '');
    setOverrides({ ...(report.overrides || {}) });
  }, [report]);

  const isDirty = useMemo(() => {
    if (institutionName.trim() !== (report.institution_name || '').trim()) return true;
    if ((remarks || '').trim() !== (report.remarks || '').trim()) return true;
    const saved = report.overrides || {};
    const keys = new Set([...Object.keys(saved), ...Object.keys(overrides)]);
    for (const k of keys) {
      const a = saved[k];
      const b = overrides[k];
      if (a !== b) return true;
    }
    return false;
  }, [institutionName, remarks, overrides, report]);

  const getValue = (sid: string, rk: string, col: string): number => {
    const key = `${sid}.${rk}.${col}`;
    if (Object.prototype.hasOwnProperty.call(overrides, key)) {
      return Number(overrides[key]) || 0;
    }
    return Number(report.auto_values?.[key] ?? 0);
  };

  const isOverridden = (sid: string, rk: string, col: string): boolean => {
    return Object.prototype.hasOwnProperty.call(overrides, `${sid}.${rk}.${col}`);
  };

  const setCell = (sid: string, rk: string, col: string, raw: string) => {
    const key = `${sid}.${rk}.${col}`;
    if (raw.trim() === '') {
      setOverrides((prev) => {
        const next = { ...prev };
        delete next[key];
        return next;
      });
      return;
    }
    const parsed = Math.max(0, Math.min(999999, Math.floor(Number(raw) || 0)));
    const autoVal = Number(report.auto_values?.[key] ?? 0);
    setOverrides((prev) => {
      const next = { ...prev };
      if (parsed === autoVal) {
        delete next[key];
      } else {
        next[key] = parsed;
      }
      return next;
    });
  };

  const revertCell = (sid: string, rk: string, col: string) => {
    const key = `${sid}.${rk}.${col}`;
    setOverrides((prev) => {
      const next = { ...prev };
      delete next[key];
      return next;
    });
  };

  const handleMonthChange = (nextMonth: string) => {
    if (!/^\d{4}-(0[1-9]|1[0-2])$/.test(nextMonth)) return;
    setSelectedMonth(nextMonth);
    router.get('/reports/family-welfare', { month: nextMonth }, { preserveScroll: true });
  };

  const handleSave = () => {
    setSaving(true);
    setExportError(null);
    router.put(
      '/reports/family-welfare',
      {
        month: report.month,
        institution_name: institutionName,
        remarks,
        overrides,
      },
      {
        preserveScroll: true,
        onFinish: () => setSaving(false),
      }
    );
  };

  const handleResetToAuto = () => {
    if (!window.confirm(`Reset all saved manual adjustments for ${report.month_label} back to live hospital database counts?`)) {
      return;
    }
    setSaving(true);
    setExportError(null);
    router.put(
      '/reports/family-welfare',
      {
        month: report.month,
        institution_name: institutionName,
        remarks,
        overrides: {},
        reset_to_auto: true,
      },
      {
        preserveScroll: true,
        onFinish: () => setSaving(false),
      }
    );
  };

  const handleExport = async (format: 'pdf' | 'image' | 'csv') => {
    setExportError(null);
    setExporting(format);
    try {
      const ext = format === 'image' ? 'png' : format;
      const url = `/reports/family-welfare?month=${encodeURIComponent(report.month)}&export=${format}`;
      await downloadReportFile(url, `family_welfare_monthly_report_${report.month}.${ext}`);
    } catch (err) {
      setExportError(`Export failed (${err instanceof Error ? err.message : 'network error'}).`);
    } finally {
      setExporting(null);
    }
  };

  const renderStandardSection = (section: SectionDef, showColHead = false) => {
    const sid = section.id;
    const cols = section.columns;
    const isSingle = Boolean(section.single_column);

    return (
      <React.Fragment key={sid}>
        {(showColHead || section.repeat_header) && (
          <tr className="table-secondary fw-bold">
            <td className="text-center" style={{ width: '56px' }}>{section.sl || ''}</td>
            <td>{section.title || 'Particulars'}</td>
            {cols.map((c) => (
              <td key={c.key} className="text-center" style={{ width: isSingle ? '150px' : '118px' }}>
                {c.label}
              </td>
            ))}
            {!isSingle && <td className="text-center" style={{ width: '100px' }}>Total</td>}
          </tr>
        )}
        {!showColHead && !section.repeat_header && section.title && (
          <tr className="table-light fw-bold">
            <td className="text-center" style={{ width: '56px' }}>{section.sl || ''}</td>
            <td colSpan={isSingle ? cols.length + 1 : cols.length + 2}>{section.title}</td>
          </tr>
        )}
        {section.rows.map((row) => {
          const rk = row.key;
          if (row.is_header) {
            return (
              <tr key={`${sid}.${rk}`} className="table-light fw-semibold">
                <td className="text-center">{row.sl}</td>
                <td colSpan={isSingle ? cols.length + 1 : cols.length + 2}>{row.label}</td>
              </tr>
            );
          }
          if (row.is_total && row.sum) {
            const sums = cols.map((c) => row.sum!.reduce((acc, src) => acc + getValue(sid, src, c.key), 0));
            const rowGrand = sums.reduce((a, b) => a + b, 0);
            return (
              <tr key={`${sid}.${rk}`} className="table-secondary fw-bold">
                <td className="text-center">{row.sl}</td>
                <td>{row.label}</td>
                {sums.map((s, idx) => (
                  <td key={cols[idx].key} className="text-center font-monospace">{s}</td>
                ))}
                {!isSingle && <td className="text-center font-monospace">{rowGrand}</td>}
              </tr>
            );
          }

          const rowVals = cols.map((c) => getValue(sid, rk, c.key));
          const rowSum = rowVals.reduce((a, b) => a + b, 0);

          return (
            <tr key={`${sid}.${rk}`} className={row.bold ? 'fw-bold' : ''}>
              <td className="text-center text-muted">{row.sl}</td>
              <td className={row.indent ? 'ps-4' : ''}>{row.label}</td>
              {cols.map((c, idx) => {
                const overridden = isOverridden(sid, rk, c.key);
                const autoVal = Number(report.auto_values?.[`${sid}.${rk}.${c.key}`] ?? 0);
                return (
                  <td
                    key={c.key}
                    className={`p-1 text-center ${overridden ? 'bg-primary-subtle' : ''}`}
                    title={overridden ? `Manual override (auto-detected: ${autoVal})` : `Auto-detected from database: ${autoVal}`}
                  >
                    <div className="d-flex align-items-center justify-content-center gap-1">
                      <input
                        type="number"
                        min={0}
                        max={999999}
                        className={`form-control form-control-sm text-center font-monospace px-1 ${overridden ? 'border-primary fw-bold text-primary' : ''}`}
                        style={{ maxWidth: '82px', height: '28px' }}
                        value={rowVals[idx]}
                        onChange={(e) => setCell(sid, rk, c.key, e.target.value)}
                      />
                      {overridden && (
                        <button
                          type="button"
                          className="btn btn-link btn-sm p-0 text-danger lh-1"
                          title={`Revert to auto (${autoVal})`}
                          onClick={() => revertCell(sid, rk, c.key)}
                        >
                          <i className="bi bi-x-circle"></i>
                        </button>
                      )}
                    </div>
                  </td>
                );
              })}
              {!isSingle && <td className="text-center fw-bold font-monospace bg-light">{rowSum}</td>}
            </tr>
          );
        })}
        {section.totals.map((tot) => {
          const sums = cols.map((c) => tot.sum.reduce((acc, src) => acc + getValue(sid, src, c.key), 0));
          const grand = sums.reduce((a, b) => a + b, 0);
          return (
            <tr key={`${sid}.${tot.key}`} className="table-secondary fw-bold">
              <td className="text-center">{tot.sl || ''}</td>
              <td>{tot.label}</td>
              {sums.map((s, idx) => (
                <td key={cols[idx].key} className="text-center font-monospace">{s}</td>
              ))}
              {!isSingle && <td className="text-center font-monospace">{grand}</td>}
            </tr>
          );
        })}
      </React.Fragment>
    );
  };

  const renderDemographicSection = (section: SectionDef) => {
    const sid = section.id;
    const cols = section.columns;
    const editableCols = cols.filter((c) => !c.computed);

    const calcRow = (row: RowDef): Record<string, number> => {
      const out: Record<string, number> = {};
      if (row.is_total && row.sum) {
        for (const c of editableCols) {
          out[c.key] = row.sum.reduce((acc, src) => acc + getValue(sid, src, c.key), 0);
        }
      } else {
        for (const c of editableCols) {
          out[c.key] = getValue(sid, row.key, c.key);
        }
      }
      for (const c of cols) {
        if (c.computed) {
          out[c.key] = c.computed.reduce((acc, k) => acc + (out[k] ?? 0), 0);
        }
      }
      return out;
    };

    const rowMap: Record<string, Record<string, number>> = {};
    for (const r of section.rows) {
      rowMap[r.key] = calcRow(r);
    }

    return (
      <div className="card border-0 shadow-sm mb-3" key={sid}>
        <div className="card-header bg-white py-2 px-3 d-flex justify-content-between align-items-center">
          <span className="fw-bold text-dark">
            <span className="badge bg-primary-subtle text-primary me-2">{section.sl}</span>
            {section.title}
          </span>
          <span className="badge bg-light text-secondary border">During the Month Only</span>
        </div>
        <div className="table-responsive">
          <table className="table table-bordered table-sm align-middle mb-0" style={{ fontSize: '12.5px' }}>
            <thead className="table-light text-center">
              <tr>
                <th rowSpan={2} className="align-middle" style={{ minWidth: '150px' }}>Category</th>
                <th colSpan={5} className="bg-info-subtle text-dark">Sterilisation</th>
                <th colSpan={4} className="bg-success-subtle text-dark">IUCD</th>
              </tr>
              <tr>
                {cols.map((c) => (
                  <th key={c.key} style={{ minWidth: c.computed ? '86px' : '74px' }}>{c.label}</th>
                ))}
              </tr>
            </thead>
            <tbody>
              {section.rows.map((row) => {
                const rv = rowMap[row.key] || {};
                return (
                  <tr key={row.key} className={row.is_total ? 'table-secondary fw-bold' : ''}>
                    <td className="fw-medium">{row.label}</td>
                    {cols.map((c) => {
                      if (c.computed || row.is_total) {
                        return (
                          <td key={c.key} className={`text-center font-monospace ${c.computed ? 'fw-bold bg-light' : ''}`}>
                            {rv[c.key] ?? 0}
                          </td>
                        );
                      }
                      const overridden = isOverridden(sid, row.key, c.key);
                      const autoVal = Number(report.auto_values?.[`${sid}.${row.key}.${c.key}`] ?? 0);
                      return (
                        <td
                          key={c.key}
                          className={`p-1 text-center ${overridden ? 'bg-primary-subtle' : ''}`}
                          title={overridden ? `Manual override (auto: ${autoVal})` : `Auto: ${autoVal}`}
                        >
                          <input
                            type="number"
                            min={0}
                            max={999999}
                            className={`form-control form-control-sm text-center font-monospace px-1 mx-auto ${overridden ? 'border-primary fw-bold text-primary' : ''}`}
                            style={{ width: '58px', height: '26px' }}
                            value={rv[c.key] ?? 0}
                            onChange={(e) => setCell(sid, row.key, c.key, e.target.value)}
                          />
                        </td>
                      );
                    })}
                  </tr>
                );
              })}
              {section.totals.map((tot) => (
                <tr key={tot.key} className="table-secondary fw-bold">
                  <td>{tot.label}</td>
                  {cols.map((c) => {
                    const sum = tot.sum.reduce((acc, src) => acc + (rowMap[src]?.[c.key] ?? 0), 0);
                    return (
                      <td key={c.key} className="text-center font-monospace">{sum}</td>
                    );
                  })}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    );
  };

  const renderCoverageTable = (cov: CoverageDef, isAbortion = false) => {
    const sid = cov.id;
    const cols = cov.columns;
    const rowData = cov.rows.map((row) => {
      const vals: Record<string, number> = {};
      for (const c of cols) {
        if (!c.computed) vals[c.key] = getValue(sid, row.key, c.key);
      }
      for (const c of cols) {
        if (c.computed) vals[c.key] = c.computed.reduce((acc, k) => acc + (vals[k] ?? 0), 0);
      }
      return { row, vals };
    });

    const colTotals: Record<string, number> = {};
    for (const c of cols) {
      colTotals[c.key] = rowData.reduce((acc, r) => acc + (r.vals[c.key] ?? 0), 0);
    }

    return (
      <div className="card border-0 shadow-sm mb-3" key={sid}>
        <div className="card-header bg-white py-2 px-3 fw-bold text-dark">{cov.title}</div>
        <div className="table-responsive">
          <table className="table table-bordered table-sm align-middle mb-0" style={{ fontSize: '12px' }}>
            <thead className="table-light text-center">
              {isAbortion ? (
                <>
                  <tr>
                    <th rowSpan={2} className="align-middle" style={{ minWidth: '120px' }}>Category</th>
                    <th colSpan={7} className="bg-primary-subtle">FW coverage in MTP (Induced Abortions)</th>
                    <th colSpan={7} className="bg-warning-subtle">FW coverage in Abortions (Other than MTP)</th>
                  </tr>
                  <tr>
                    {cols.map((c) => (
                      <th key={c.key} style={{ minWidth: '64px' }}>{c.label}</th>
                    ))}
                  </tr>
                </>
              ) : (
                <tr>
                  <th style={{ minWidth: '140px' }}>Category</th>
                  {cols.map((c) => (
                    <th key={c.key} style={{ minWidth: '90px' }}>{c.label}</th>
                  ))}
                </tr>
              )}
            </thead>
            <tbody>
              {rowData.map(({ row, vals }) => (
                <tr key={row.key}>
                  <td className="fw-medium">{row.label}</td>
                  {cols.map((c) => {
                    if (c.computed) {
                      return (
                        <td key={c.key} className="text-center fw-bold font-monospace bg-light">
                          {vals[c.key]}
                        </td>
                      );
                    }
                    const overridden = isOverridden(sid, row.key, c.key);
                    return (
                      <td key={c.key} className={`p-1 text-center ${overridden ? 'bg-primary-subtle' : ''}`}>
                        <input
                          type="number"
                          min={0}
                          max={999999}
                          className={`form-control form-control-sm text-center font-monospace px-1 mx-auto ${overridden ? 'border-primary fw-bold text-primary' : ''}`}
                          style={{ width: isAbortion ? '52px' : '72px', height: '26px' }}
                          value={vals[c.key]}
                          onChange={(e) => setCell(sid, row.key, c.key, e.target.value)}
                        />
                      </td>
                    );
                  })}
                </tr>
              ))}
              <tr className="table-secondary fw-bold">
                <td>Total</td>
                {cols.map((c) => (
                  <td key={c.key} className="text-center font-monospace">{colTotals[c.key]}</td>
                ))}
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    );
  };

  const sumChips = [
    { label: 'Deliveries', value: report.auto_summary.deliveries, cls: 'bg-primary-subtle text-primary' },
    { label: 'Live Births', value: report.auto_summary.live_births, cls: 'bg-success-subtle text-success' },
    { label: 'Still Births', value: report.auto_summary.still_births, cls: 'bg-danger-subtle text-danger' },
    { label: 'Twins', value: report.auto_summary.twins, cls: 'bg-info-subtle text-info-emphasis' },
    { label: 'LBW (<2.5kg)', value: report.auto_summary.lbw, cls: 'bg-warning-subtle text-warning-emphasis' },
    { label: 'Night CS', value: report.auto_summary.lscs_night, cls: 'bg-secondary-subtle text-secondary-emphasis' },
    { label: 'Sterilisation', value: report.auto_summary.sterilisation, cls: 'bg-primary-subtle text-primary' },
    { label: 'IUCD', value: report.auto_summary.iucd, cls: 'bg-success-subtle text-success' },
    { label: 'MTP', value: report.auto_summary.mtp, cls: 'bg-danger-subtle text-danger' },
    { label: 'Other Abortions', value: report.auto_summary.other_abortions, cls: 'bg-warning-subtle text-warning-emphasis' },
  ];

  const showFw = activeTab === 'all' || activeTab === 'fw';
  const showDel = activeTab === 'all' || activeTab === 'delivery';
  const showDemo = activeTab === 'all' || activeTab === 'demographic';
  const showMtp = activeTab === 'all' || activeTab === 'mtp';
  const showCov = activeTab === 'all' || activeTab === 'coverage';

  return (
    <AppLayout>
      <Head title={`Family Welfare Report — ${report.month_label}`} />

      <div className="container-fluid py-3 px-3 px-md-4">
        {/* Header & Action Bar */}
        <div className="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
          <div>
            <h4 className="fw-bold mb-1 text-dark">
              <i className="bi bi-file-earmark-medical text-danger me-2"></i>
              Institutional Monthly Progress Report — Family Welfare Programme
            </h4>
            <div className="text-muted small">
              Private Facilities Format (Tamil Nadu / NHM) &bull; <strong>During the Month Only ({report.month_label})</strong>
              {report.updated_at && (
                <span className="ms-2 badge bg-light text-secondary border">
                  Last saved {report.updated_by_name ? `by ${report.updated_by_name}` : ''}
                </span>
              )}
            </div>
          </div>

          <div className="d-flex flex-wrap align-items-center gap-2">
            <div className="input-group input-group-sm" style={{ width: 'auto' }}>
              <button
                type="button"
                className="btn btn-outline-secondary"
                title="Previous Month"
                onClick={() => handleMonthChange(shiftMonth(selectedMonth, -1))}
              >
                <i className="bi bi-chevron-left"></i>
              </button>
              <input
                type="month"
                className="form-control form-control-sm fw-semibold"
                style={{ width: '155px' }}
                value={selectedMonth}
                onChange={(e) => handleMonthChange(e.target.value)}
                aria-label="Select Month"
              />
              <button
                type="button"
                className="btn btn-outline-secondary"
                title="Next Month"
                onClick={() => handleMonthChange(shiftMonth(selectedMonth, 1))}
              >
                <i className="bi bi-chevron-right"></i>
              </button>
            </div>

            <button
              type="button"
              className={`btn btn-sm fw-semibold ${isDirty ? 'btn-primary' : 'btn-outline-primary'}`}
              disabled={saving}
              onClick={handleSave}
            >
              <i className="bi bi-floppy me-1"></i>
              {saving ? 'Saving...' : 'Save Changes'}
            </button>

            <button
              type="button"
              className="btn btn-sm btn-outline-secondary"
              disabled={saving || (report.overrides_count === 0 && Object.keys(overrides).length === 0)}
              onClick={handleResetToAuto}
              title="Clear saved manual overrides for this month"
            >
              <i className="bi bi-arrow-counterclockwise me-1"></i>
              Reset to Auto
            </button>

            <div className="btn-group btn-group-sm">
              <button
                type="button"
                className="btn btn-danger fw-semibold"
                disabled={exporting !== null}
                onClick={() => handleExport('pdf')}
              >
                <i className="bi bi-file-earmark-pdf me-1"></i>
                {exporting === 'pdf' ? 'Generating...' : 'PDF'}
              </button>
              <button
                type="button"
                className="btn btn-outline-dark"
                disabled={exporting !== null}
                onClick={() => handleExport('image')}
              >
                <i className="bi bi-image me-1"></i>
                {exporting === 'image' ? 'Rendering...' : 'PNG'}
              </button>
              <button
                type="button"
                className="btn btn-outline-success"
                disabled={exporting !== null}
                onClick={() => handleExport('csv')}
              >
                <i className="bi bi-filetype-csv me-1"></i>
                CSV
              </button>
            </div>
          </div>
        </div>

        {/* Dirty / Error alerts */}
        {isDirty && (
          <div className="alert alert-warning py-2 px-3 d-flex justify-content-between align-items-center mb-3 small">
            <span>
              <i className="bi bi-exclamation-triangle me-2"></i>
              You have unsaved edits for <strong>{report.month_label}</strong>. Click <strong>Save Changes</strong> so PDF, PNG, and CSV exports include them.
            </span>
            <button type="button" className="btn btn-sm btn-warning fw-semibold" onClick={handleSave} disabled={saving}>
              Save Now
            </button>
          </div>
        )}
        {exportError && (
          <div className="alert alert-danger py-2 px-3 small mb-3">
            <i className="bi bi-x-octagon me-2"></i>
            {exportError}
          </div>
        )}

        {/* Institution metadata + Auto-detected DB summary */}
        <div className="card border-0 shadow-sm mb-3">
          <div className="card-body py-2 px-3">
            <div className="row g-2 align-items-center">
              <div className="col-md-5">
                <label className="form-label small fw-semibold mb-1 text-muted">Name of the Institution</label>
                <input
                  type="text"
                  className="form-control form-control-sm fw-semibold"
                  value={institutionName}
                  maxLength={180}
                  onChange={(e) => setInstitutionName(e.target.value)}
                />
              </div>
              <div className="col-md-7">
                <div className="small fw-semibold text-muted mb-1">
                  Auto-detected from DB ({report.month_label}) &bull; <span className="text-primary">Blue cells = manual override</span>
                </div>
                <div className="d-flex flex-wrap gap-1">
                  {sumChips.map((chip) => (
                    <span key={chip.label} className={`badge ${chip.cls} fw-semibold`}>
                      {chip.label}: {chip.value}
                    </span>
                  ))}
                </div>
              </div>
            </div>
            <div className="text-muted mt-2" style={{ fontSize: '11.5px' }}>
              <i className="bi bi-info-circle me-1"></i>
              Deliveries &amp; births are filtered by newborn <strong>birth date &amp; time</strong>; procedures (sterilisation, IUCD, MTP) use <strong>procedure date</strong> (or admission date). Untracked items (Nirodh, Antara, Chhaya, PTK, Disabled, Religion, SC/ST/BPL/APL, breastfeeding within 1 hr, birth spacing) can be typed directly into any cell and saved per month.
            </div>
          </div>
        </div>

        {/* Section Tabs */}
        <ul className="nav nav-pills nav-fill gap-1 bg-white p-1 rounded shadow-sm mb-3 small fw-semibold">
          {(
            [
              ['all', 'All Sections (6 Pages)'],
              ['fw', '1–16: FW Services'],
              ['delivery', 'Delivery & Births'],
              ['demographic', 'I–IV: Demographics'],
              ['mtp', '1–11: MTP Report'],
              ['coverage', 'Coverage Matrices'],
            ] as Array<[TabKey, string]>
          ).map(([key, label]) => (
            <li className="nav-item" key={key}>
              <button
                type="button"
                className={`nav-link py-1 px-2 ${activeTab === key ? 'active' : 'text-secondary'}`}
                onClick={() => setActiveTab(key)}
              >
                {label}
              </button>
            </li>
          ))}
        </ul>

        {/* PART 1: FAMILY WELFARE SERVICES (1–16) */}
        {showFw && (
          <div className="card border-0 shadow-sm mb-3">
            <div className="card-header bg-white py-2 px-3 fw-bold text-dark d-flex justify-content-between align-items-center">
              <span>Family Welfare Programme Services (Sl. No. 1 – 16)</span>
              <span className="badge bg-light text-secondary border">During the Month: {report.month_label}</span>
            </div>
            <div className="table-responsive">
              <table className="table table-bordered table-sm align-middle mb-0" style={{ fontSize: '12.5px' }}>
                <thead className="table-dark">
                  <tr>
                    <th className="text-center" style={{ width: '56px' }}>Sl. No.</th>
                    <th>Particulars</th>
                    <th className="text-center" style={{ width: '118px' }}>Rural / 380-A</th>
                    <th className="text-center" style={{ width: '118px' }}>Urban / 375</th>
                    <th className="text-center" style={{ width: '100px' }}>Total</th>
                  </tr>
                </thead>
                <tbody>
                  {report.schema.fw_sections.map((section) => renderStandardSection(section, false))}
                </tbody>
              </table>
            </div>
          </div>
        )}

        {/* PART 2: INSTITUTIONAL DELIVERY REPORT */}
        {showDel && (
          <div className="card border-0 shadow-sm mb-3">
            <div className="card-header bg-white py-2 px-3 fw-bold text-dark d-flex justify-content-between align-items-center">
              <span>Institutional Delivery Report (By Birth Date &amp; Time)</span>
              <span className="badge bg-light text-secondary border">During the Month: {report.month_label}</span>
            </div>
            <div className="table-responsive">
              <table className="table table-bordered table-sm align-middle mb-0" style={{ fontSize: '12.5px' }}>
                <thead className="table-dark">
                  <tr>
                    <th className="text-center" style={{ width: '56px' }}>Sl. No.</th>
                    <th>Particulars</th>
                    <th className="text-center" style={{ width: '118px' }}>Male</th>
                    <th className="text-center" style={{ width: '118px' }}>Female</th>
                    <th className="text-center" style={{ width: '100px' }}>Total</th>
                  </tr>
                </thead>
                <tbody>
                  {report.schema.delivery_sections.map((section) =>
                    renderStandardSection(section, Boolean(section.single_column))
                  )}
                </tbody>
              </table>
            </div>
          </div>
        )}

        {/* PART 3: DEMOGRAPHIC CLASSIFICATION (I–IV) */}
        {showDemo && (
          <div className="mb-3">
            <h6 className="fw-bold text-dark mb-2">
              Institutional Family Welfare Acceptors — Demographic Classification (During the Month)
            </h6>
            {report.schema.demographic_sections.map((section) => renderDemographicSection(section))}
          </div>
        )}

        {/* PART 4: MTP REPORT */}
        {showMtp && (
          <div className="card border-0 shadow-sm mb-3">
            <div className="card-header bg-white py-2 px-3 fw-bold text-dark d-flex justify-content-between align-items-center">
              <span>Medical Termination of Pregnancy [MTP] (Sl. No. 1 – 11)</span>
              <span className="badge bg-light text-secondary border">During the Month: {report.month_label}</span>
            </div>
            <div className="table-responsive">
              <table className="table table-bordered table-sm align-middle mb-0" style={{ fontSize: '12.5px' }}>
                <thead className="table-dark">
                  <tr>
                    <th className="text-center" style={{ width: '56px' }}>Sl. No.</th>
                    <th>Details</th>
                    <th className="text-center" style={{ width: '118px' }}>Rural</th>
                    <th className="text-center" style={{ width: '118px' }}>Urban</th>
                    <th className="text-center" style={{ width: '100px' }}>Total</th>
                  </tr>
                </thead>
                <tbody>
                  {report.schema.mtp_sections.map((section) => renderStandardSection(section, false))}
                </tbody>
              </table>
            </div>
          </div>
        )}

        {/* PART 5: COVERAGE MATRICES (ONLY DURING THE MONTH) */}
        {showCov && (
          <div className="mb-3">
            {renderCoverageTable(report.schema.coverage_delivered, false)}
            {renderCoverageTable(report.schema.coverage_abortions, true)}
          </div>
        )}

        {/* Remarks & Footer Save */}
        <div className="card border-0 shadow-sm mb-4">
          <div className="card-body py-3 px-3">
            <label className="form-label small fw-semibold text-muted mb-1">Optional Monthly Remarks (printed on Page 6 PDF)</label>
            <div className="d-flex flex-column flex-md-row gap-2 align-items-md-end">
              <textarea
                className="form-control form-control-sm"
                rows={2}
                maxLength={2000}
                placeholder="Any remarks, clarifications, or monthly notes for the Family Welfare Office..."
                value={remarks}
                onChange={(e) => setRemarks(e.target.value)}
              />
              <button
                type="button"
                className="btn btn-primary btn-sm px-4 fw-semibold flex-shrink-0"
                disabled={saving}
                onClick={handleSave}
              >
                <i className="bi bi-floppy me-1"></i>
                {saving ? 'Saving...' : 'Save Report'}
              </button>
            </div>
          </div>
        </div>
      </div>
    </AppLayout>
  );
}
