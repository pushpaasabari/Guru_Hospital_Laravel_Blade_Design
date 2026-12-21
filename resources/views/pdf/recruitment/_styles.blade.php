<style>
    * { box-sizing: border-box; }
    body {
        font-family: Arial, 'Helvetica Neue', Helvetica, sans-serif;
        font-size: 9.5pt;
        line-height: 1.38;
        color: #1B2A2F;
        margin: 0;
        padding: 0;
    }
    .doc-page { page-break-after: always; }
    .doc-page:last-child { page-break-after: auto; }
    .hdr-wrap {
        display: table;
        width: 100%;
        border-bottom: 2px solid #0F5C63;
        padding-bottom: 8px;
        margin-bottom: 12px;
    }
    .hdr-logo {
        display: table-cell;
        width: 78px;
        vertical-align: middle;
    }
    .hdr-logo img { width: 68px; height: auto; display: block; }
    .hdr-center {
        display: table-cell;
        vertical-align: middle;
        padding-left: 8px;
    }
    .hdr-name {
        font-size: 16pt;
        font-weight: 800;
        color: #0F5C63;
        letter-spacing: 0.6px;
        text-transform: uppercase;
        margin: 0;
    }
    .hdr-addr {
        font-size: 8pt;
        color: #475569;
        margin-top: 2px;
        line-height: 1.3;
    }
    .hdr-meta {
        display: table-cell;
        width: 175px;
        vertical-align: middle;
        text-align: right;
        font-size: 8pt;
        color: #334155;
    }
    .hdr-badge {
        display: inline-block;
        background: #0F5C63;
        color: #fff;
        font-weight: 700;
        font-size: 7.5pt;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        padding: 3px 8px;
        border-radius: 3px;
        margin-bottom: 4px;
    }
    .doc-title {
        text-align: center;
        font-size: 12pt;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.6px;
        color: #0f172a;
        background: #f1f5f9;
        border: 1px solid #cbd5e1;
        padding: 5px 10px;
        margin-bottom: 10px;
        border-radius: 3px;
    }
    .section-hdr {
        font-size: 8.5pt;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        color: #0F5C63;
        border-bottom: 1px solid #99c7cb;
        padding-bottom: 2px;
        margin: 10px 0 6px 0;
    }
    table.kv-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 8px;
    }
    table.kv-table td, table.kv-table th {
        border: 0.75pt solid #cbd5e1;
        padding: 4px 7px;
        vertical-align: top;
        font-size: 8.8pt;
    }
    table.kv-table th {
        background: #f8fafc;
        color: #334155;
        font-weight: 700;
        text-align: left;
        font-size: 8pt;
        text-transform: uppercase;
    }
    .lbl {
        display: block;
        font-size: 7pt;
        font-weight: 700;
        text-transform: uppercase;
        color: #64748b;
        margin-bottom: 1px;
        letter-spacing: 0.3px;
    }
    .val { font-size: 9pt; color: #0f172a; font-weight: 600; }
    .val-plain { font-size: 8.8pt; color: #1e293b; font-weight: 400; white-space: pre-line; }
    .note-box {
        border: 0.75pt solid #cbd5e1;
        border-radius: 3px;
        padding: 6px 8px;
        background: #ffffff;
        margin-bottom: 8px;
        font-size: 8.8pt;
        white-space: pre-line;
    }
    .verdict-box {
        border: 1.5pt solid #0F5C63;
        background: #f0fdfa;
        padding: 7px 10px;
        border-radius: 4px;
        margin: 8px 0;
    }
    .verdict-box.fit { border-color: #15803d; background: #f0fdf4; color: #14532d; }
    .verdict-box.fit_with_restrictions { border-color: #b45309; background: #fffbeb; color: #78350f; }
    .verdict-box.temporarily_unfit, .verdict-box.unfit { border-color: #b91c1c; background: #fef2f2; color: #7f1d1d; }
    .pill {
        display: inline-block;
        padding: 2px 7px;
        border-radius: 3px;
        font-size: 7.5pt;
        font-weight: 700;
        text-transform: uppercase;
        border: 0.75pt solid #cbd5e1;
        background: #f8fafc;
        color: #334155;
    }
    .pill-ok { background: #dcfce7; border-color: #86efac; color: #166534; }
    .pill-warn { background: #fef3c7; border-color: #fcd34d; color: #92400e; }
    .pill-bad { background: #fee2e2; border-color: #fca5a5; color: #991b1b; }
    .sig-row {
        display: table;
        width: 100%;
        margin-top: 22px;
        page-break-inside: avoid;
    }
    .sig-col {
        display: table-cell;
        width: 50%;
        vertical-align: bottom;
        padding-right: 16px;
    }
    .sig-col-right {
        display: table-cell;
        width: 50%;
        vertical-align: bottom;
        text-align: right;
        padding-left: 16px;
    }
    .sig-line {
        display: inline-block;
        min-width: 190px;
        border-top: 1px solid #334155;
        padding-top: 4px;
        font-size: 8.2pt;
        color: #334155;
        text-align: center;
    }
    .disclaimer {
        margin-top: 10px;
        font-size: 7.4pt;
        color: #64748b;
        border-top: 0.75pt dashed #cbd5e1;
        padding-top: 4px;
    }
    .letter-body p {
        text-align: justify;
        margin: 6px 0;
        font-size: 9.2pt;
        line-height: 1.48;
    }
</style>
