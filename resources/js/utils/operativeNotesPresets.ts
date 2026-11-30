export type OperativeSpecialtyId = 'obstetrics' | 'gynaecology' | 'urology' | 'general';

export type ProcedureSide = 'Left' | 'Right' | 'Bilateral';

export interface QuickProcedurePreset {
  id: string;
  specialty: OperativeSpecialtyId;
  label: string;
  procedureName: string;
  procedureDone: string;
  icdCode?: string;
  templateId?: string;
  supportsSide?: boolean;
  hasStent?: boolean;
}

export const QUICK_PROCEDURE_PRESETS: QuickProcedurePreset[] = [
  // Obstetrics & Delivery
  {
    id: 'qp-emerg-lscs',
    specialty: 'obstetrics',
    label: 'Emergency LSCS',
    procedureName: 'Lower Segment Caesarean Section (LSCS)',
    procedureDone: 'Emergency LSCS with Pfannenstiel Incision',
    icdCode: 'O82',
    templateId: 'og-lscs',
  },
  {
    id: 'qp-elec-lscs',
    specialty: 'obstetrics',
    label: 'Elective Repeat LSCS',
    procedureName: 'Lower Segment Caesarean Section (LSCS)',
    procedureDone: 'Elective Repeat LSCS with Pfannenstiel Incision',
    icdCode: 'O82',
    templateId: 'og-lscs-elective',
  },
  {
    id: 'qp-lscs-btl',
    specialty: 'obstetrics',
    label: 'Emergency LSCS + BTL',
    procedureName: 'Emergency LSCS with Bilateral Tubal Ligation',
    procedureDone: 'Emergency LSCS with Pfannenstiel Incision & Bilateral Tubal Ligation',
    icdCode: 'O82 / Z30.2',
    templateId: 'og-lscs',
  },
  {
    id: 'qp-twins-lscs',
    specialty: 'obstetrics',
    label: 'Twins LSCS',
    procedureName: 'Emergency LSCS (Twin Delivery)',
    procedureDone: 'Emergency LSCS for Twin Delivery',
    icdCode: 'O84.2',
    templateId: 'og-lscs-twins-cerclage',
  },
  {
    id: 'qp-ftnd-episiotomy',
    specialty: 'obstetrics',
    label: 'Labour Natural + Episiotomy',
    procedureName: 'Labour Natural with Episiotomy',
    procedureDone: 'Labour Natural with Episiotomy (FTND)',
    icdCode: 'O80',
    templateId: 'og-ftnd',
  },
  {
    id: 'qp-mva',
    specialty: 'obstetrics',
    label: 'MVA (Missed Abortion)',
    procedureName: 'Manual Vacuum Aspiration (MVA)',
    procedureDone: 'Manual Vacuum Aspiration (MVA)',
    icdCode: 'O02.1',
    templateId: 'og-mva',
  },

  // Gynaecology
  {
    id: 'qp-tlh-cyst',
    specialty: 'gynaecology',
    label: 'TLH + Ovarian Cystectomy',
    procedureName: 'Total Laparoscopic Hysterectomy (TLH) with Ovarian Cystectomy',
    procedureDone: 'Laparoscopic Hysterectomy (TLH) with Ovarian Cystectomy',
    icdCode: 'N83.20 / D25.9',
    templateId: 'og-tlh-cystectomy',
    supportsSide: true,
  },
  {
    id: 'qp-tlh-pfr',
    specialty: 'gynaecology',
    label: 'TLH + Cystocele & Rectocele (PFR)',
    procedureName: 'TLH with Cystocele & Rectocele Repair (PFR)',
    procedureDone: 'TLH with Pelvic Floor Repair (PFR)',
    icdCode: 'N81.1 / D25.9',
    templateId: 'og-tlh-pfr',
  },
  {
    id: 'qp-vh-pfr',
    specialty: 'gynaecology',
    label: 'VH with PFR',
    procedureName: 'Vaginal Hysterectomy with Anterior & Posterior Colporrhaphy',
    procedureDone: 'Vaginal Hysterectomy with PFR (VH + PFR)',
    icdCode: 'N81.2 / N81.10',
    templateId: 'og-vh-pfr',
  },
  {
    id: 'qp-myomectomy',
    specialty: 'gynaecology',
    label: 'Open Myomectomy',
    procedureName: 'Open Abdominal Myomectomy',
    procedureDone: 'Abdominal Myomectomy',
    icdCode: 'D25.9',
    templateId: 'og-myomectomy',
  },

  // Urology & Endourology
  {
    id: 'qp-ursl-left',
    specialty: 'urology',
    label: 'Left URSL + DJ Stent',
    procedureName: 'Left URSL with DJ Stenting',
    procedureDone: 'Left URSL with ICL & DJ Stent Placement',
    icdCode: 'N20.1',
    templateId: 'uro-ursl-left',
    supportsSide: true,
    hasStent: true,
  },
  {
    id: 'qp-ursl-right',
    specialty: 'urology',
    label: 'Right URSL + DJ Stent',
    procedureName: 'Right URSL with DJ Stenting',
    procedureDone: 'Right URSL with ICL & DJ Stent Placement',
    icdCode: 'N20.1',
    templateId: 'uro-ursl-right',
    supportsSide: true,
    hasStent: true,
  },
  {
    id: 'qp-rirs-left',
    specialty: 'urology',
    label: 'Left RIRS + DJ Stent',
    procedureName: 'Left RIRS with DJ Stenting',
    procedureDone: 'Left RIRS with Holmium Laser & DJ Stenting',
    icdCode: 'N20.0',
    templateId: 'uro-rirs-left',
    supportsSide: true,
    hasStent: true,
  },
  {
    id: 'qp-rirs-right',
    specialty: 'urology',
    label: 'Right RIRS + DJ Stent',
    procedureName: 'Right RIRS with DJ Stenting',
    procedureDone: 'Right RIRS with Holmium Laser & DJ Stenting',
    icdCode: 'N20.0',
    templateId: 'uro-rirs-right',
    supportsSide: true,
    hasStent: true,
  },
  {
    id: 'qp-oiu',
    specialty: 'urology',
    label: 'OIU (Urethral Stricture)',
    procedureName: 'Optical Internal Urethrotomy (OIU)',
    procedureDone: 'Optical Internal Urethrotomy (OIU)',
    icdCode: 'N35.9',
    templateId: 'uro-oiu',
  },
  {
    id: 'qp-turbt',
    specialty: 'urology',
    label: 'TURBT (Bladder Tumor)',
    procedureName: 'Transurethral Resection of Bladder Tumor (TURBT)',
    procedureDone: 'TURBT with Deep Muscle Biopsy',
    icdCode: 'C67.9',
    templateId: 'uro-turbt',
  },
  {
    id: 'qp-turp',
    specialty: 'urology',
    label: 'Bipolar TURP',
    procedureName: 'Transurethral Resection of the Prostate (TURP)',
    procedureDone: 'Bipolar TURP',
    icdCode: 'N40.1',
    templateId: 'uro-turp',
  },
  {
    id: 'qp-stent-removal',
    specialty: 'urology',
    label: 'DJ Stent Removal',
    procedureName: 'Cystoscopic DJ Stent Removal',
    procedureDone: 'Cystoscopic DJ Stent Removal',
    icdCode: 'Z46.6',
    templateId: 'uro-stent-removal',
    supportsSide: true,
  },

  // General & Laparoscopic Surgery
  {
    id: 'qp-lap-appx',
    specialty: 'general',
    label: 'Laparoscopic Appendectomy',
    procedureName: 'Laparoscopic Appendectomy',
    procedureDone: 'Laparoscopic Appendectomy',
    icdCode: 'K35.80',
    templateId: 'gs-lap-appx',
  },
  {
    id: 'qp-lap-chole',
    specialty: 'general',
    label: 'Laparoscopic Cholecystectomy',
    procedureName: 'Laparoscopic Cholecystectomy',
    procedureDone: 'Laparoscopic Cholecystectomy',
    icdCode: 'K80.00',
    templateId: 'gs-lap-chole',
  },
  {
    id: 'qp-graham-patch',
    specialty: 'general',
    label: 'Laparotomy + Graham Patch',
    procedureName: 'Exploratory Laparotomy with Graham Omental Patch Repair',
    procedureDone: 'Exploratory Laparotomy, Peritoneal Lavage & Graham Patch Repair',
    icdCode: 'K26.1',
    templateId: 'gs-graham-patch',
  },
  {
    id: 'qp-hernioplasty',
    specialty: 'general',
    label: 'Lichtenstein Mesh Hernioplasty',
    procedureName: 'Lichtenstein Tension-Free Mesh Hernioplasty',
    procedureDone: 'Lichtenstein Inguinal Mesh Hernioplasty',
    icdCode: 'K40.90',
    templateId: 'gs-hernia',
    supportsSide: true,
  },
];

/**
 * Cleanly apply or switch Left/Right/Bilateral laterality inside a procedure title or summary
 * without leaving slash placeholders ("Right / Left / Bilateral") or double spaces.
 */
export function applyProcedureLaterality(rawText: string, side: ProcedureSide): string {
  const clean = rawText.replace(/\s{2,}/g, ' ').trim();
  if (!clean) {
    return side;
  }

  const placeholderRegex = /\b(?:Right\s*\/\s*Left(?:\s*\/\s*Bilateral)?|Left\s*\/\s*Right(?:\s*\/\s*Bilateral)?)\b/gi;
  if (placeholderRegex.test(clean)) {
    return clean.replace(placeholderRegex, side).replace(/\s{2,}/g, ' ').trim();
  }

  const sideWordRegex = /\b(?:Left|Right|Bilateral|B\/L)\b/gi;
  if (sideWordRegex.test(clean)) {
    return clean.replace(sideWordRegex, side).replace(/\s{2,}/g, ' ').trim();
  }

  return `${side} ${clean}`.replace(/\s{2,}/g, ' ').trim();
}

export interface OperativeFindingItem {
  id: string;
  group: 'obstetric' | 'urology' | 'gynaec_general';
  label: string;
  text: string;
  aliases?: string[];
  exclusiveWith?: string[];
}

export interface OperativeFindingGroup {
  id: 'obstetric' | 'urology' | 'gynaec_general';
  title: string;
  icon: string;
  items: OperativeFindingItem[];
}

export const OPERATIVE_FINDING_GROUPS: OperativeFindingGroup[] = [
  {
    id: 'obstetric',
    title: 'Obstetric & Delivery Findings',
    icon: 'bi-hospital',
    items: [
      { id: 'obs_alive_baby', group: 'obstetric', label: 'Alive baby, cried at birth', text: 'Alive baby delivered, cried soon after birth' },
      { id: 'obs_twins_alive', group: 'obstetric', label: 'Twin A & B alive', text: 'Twin A & Twin B delivered alive' },
      { id: 'obs_clear_liquor', group: 'obstetric', label: 'Clear liquor', text: 'Clear liquor', exclusiveWith: ['obs_mec_liquor'] },
      { id: 'obs_mec_liquor', group: 'obstetric', label: 'Meconium-stained liquor', text: 'Meconium-stained liquor', exclusiveWith: ['obs_clear_liquor'] },
      { id: 'obs_placenta_complete', group: 'obstetric', label: 'Placenta & membranes complete', text: 'Placenta & membranes complete' },
      { id: 'obs_uterus_contracted', group: 'obstetric', label: 'Uterus firm & contracted', text: 'Uterus firm & well contracted' },
      { id: 'obs_cord_neck', group: 'obstetric', label: 'Cord once around neck', text: 'Cord once around neck', aliases: ['Finding – Cord once around neck.'] },
      { id: 'obs_scar_healthy', group: 'obstetric', label: 'Previous scar healthy', text: 'Previous LSCS scar healthy', exclusiveWith: ['obs_thin_lus'] },
      { id: 'obs_thin_lus', group: 'obstetric', label: 'Thin lower uterine segment', text: 'Thin lower uterine segment', exclusiveWith: ['obs_scar_healthy'] },
      { id: 'obs_cerclage_removed', group: 'obstetric', label: 'Cervical suture removed', text: 'Cervical encerclage suture removed' },
    ],
  },
  {
    id: 'urology',
    title: 'Urology & Endourology Findings',
    icon: 'bi-droplet-half',
    items: [
      { id: 'uro_dj_stent', group: 'urology', label: 'DJ stent in situ', text: 'DJ stent in situ', aliases: ['DJ stent in situ.'] },
      { id: 'uro_5f_26_carm', group: 'urology', label: '5F/26cm DJ stent under C-arm', text: '5F/26cm DJ stent placed under C-arm' },
      { id: 'uro_stone_frag', group: 'urology', label: 'Calculus fragmented completely', text: 'Calculus fragmented completely' },
      { id: 'uro_bits_evac', group: 'urology', label: 'All stone bits evacuated', text: 'All stone bits evacuated' },
      { id: 'uro_normal_bladder', group: 'urology', label: 'Normal bladder mucosa', text: 'Normal bladder mucosa' },
      { id: 'uro_foley_clear', group: 'urology', label: '16F Foley clear urine', text: '16F Foley catheter draining clear urine' },
      { id: 'uro_bulbar_stricture', group: 'urology', label: 'Bulbar stricture incised cleanly', text: 'Short segment bulbar stricture incised cleanly' },
      { id: 'uro_trabeculations', group: 'urology', label: 'Bladder trabeculations / BNE (+)', text: 'Bladder trabeculations / BNE (+)' },
      { id: 'uro_turbt_resected', group: 'urology', label: 'Bladder growth resected', text: 'Bladder growth resected down to deep muscle' },
    ],
  },
  {
    id: 'gynaec_general',
    title: 'Gynaecology & Surgical Findings',
    icon: 'bi-scissors',
    items: [
      { id: 'gs_uterus_normal', group: 'gynaec_general', label: 'Uterus normal size', text: 'Uterus normal size', exclusiveWith: ['gs_uterus_bulky'] },
      { id: 'gs_uterus_bulky', group: 'gynaec_general', label: 'Bulky uterus with fibroid', text: 'Bulky uterus with intramural fibroid', exclusiveWith: ['gs_uterus_normal'] },
      { id: 'gs_adhesiolysis', group: 'gynaec_general', label: 'Adhesions released', text: 'Omental & bladder adhesions released' },
      { id: 'gs_ovarian_cyst', group: 'gynaec_general', label: 'Ovarian cyst excised', text: 'Ovarian cyst excised cleanly' },
      { id: 'gs_ovaries_normal', group: 'gynaec_general', label: 'Ovaries normal & preserved', text: 'Bilateral ovaries normal & preserved' },
      { id: 'gs_cystocele_rectocele', group: 'gynaec_general', label: 'Cystocele & Rectocele repaired', text: 'Minimal cystocele (+) & moderate rectocele (+) repaired' },
      { id: 'gs_appx_fecolith', group: 'gynaec_general', label: 'Appendix inflamed / fecolith', text: 'Appendix inflamed / perforated with fecolith' },
      { id: 'gs_gb_calculi', group: 'gynaec_general', label: 'GB distended with calculi', text: 'Gallbladder distended with multiple calculi' },
      { id: 'gs_d1_perforation', group: 'gynaec_general', label: 'D1 perforation Graham patch', text: 'Anterior wall D1 perforation repaired with pedicled omental (Graham) patch' },
      { id: 'gs_hemostasis', group: 'gynaec_general', label: 'Perfect hemostasis secured', text: 'Perfect hemostasis secured; no undue bleeding' },
    ],
  },
];

const ALL_FINDING_ITEMS: OperativeFindingItem[] = OPERATIVE_FINDING_GROUPS.flatMap((g) => g.items);

function normalizeFindingToken(val: string): string {
  return val
    .trim()
    .toLowerCase()
    .replace(/[.;]+$/g, '')
    .replace(/\s+/g, ' ');
}

function getCandidateForms(item: OperativeFindingItem): string[] {
  return [item.text, ...(item.aliases || [])].map(normalizeFindingToken);
}

export function isFindingPresetSelected(findingsText: string, item: OperativeFindingItem): boolean {
  const normalizedWhole = normalizeFindingToken(findingsText);
  if (!normalizedWhole) return false;

  const segments = findingsText
    .split(/[;\n]+/)
    .map(normalizeFindingToken)
    .filter(Boolean);

  return getCandidateForms(item).some(
    (form) => segments.includes(form) || normalizedWhole.includes(form)
  );
}

/**
 * Toggle an operative finding clause cleanly in semicolon-separated findings text while
 * preserving manually typed clauses and honoring mutually exclusive findings.
 */
export function toggleFindingPreset(findingsText: string, item: OperativeFindingItem): string {
  const existingClauses = findingsText
    .split(/[;\n]+/)
    .map((c) => c.trim())
    .filter(Boolean);

  const selected = isFindingPresetSelected(findingsText, item);
  const formsToStrip = new Set(getCandidateForms(item));

  if (!selected && item.exclusiveWith) {
    for (const exId of item.exclusiveWith) {
      const exItem = ALL_FINDING_ITEMS.find((i) => i.id === exId);
      if (exItem) {
        getCandidateForms(exItem).forEach((f) => formsToStrip.add(f));
      }
    }
  }

  const remaining = existingClauses.filter((clause) => !formsToStrip.has(normalizeFindingToken(clause)));

  if (!selected) {
    remaining.push(item.text);
  }

  return remaining.join('; ');
}

export const INCISION_PRESETS = [
  'Suprapubic Transverse (Pfannenstiel / SPT) incision',
  'Transurethral (No incision)',
  'Transvaginal (No skin incision)',
  'Right mediolateral episiotomy',
  '10mm umbilical & 5mm laparoscopic working ports',
  'Upper midline laparotomy incision',
  'Inguinal oblique incision',
] as const;

export const COMPLICATION_PRESETS = [
  'Nil',
  'No intraoperative complications',
  'Mild atonic PPH (controlled medically)',
  'Minimal oozing controlled with cautery',
] as const;

export const SPECIMEN_PRESETS = [
  'Nil',
  'Placenta sent for HPE',
  'Uterus with cervix sent for HPE',
  'Ovarian cyst sent for HPE',
  'Appendix sent for HPE',
  'Gallbladder with calculi sent for HPE',
  'TURBT bladder tumor chips & deep biopsy for HPE',
  'Prostatic chips sent for HPE',
  'Products of conception sent for HPE',
  'Peritoneal fluid for culture & sensitivity',
] as const;

export const DRAIN_PRESETS = [
  'Nil',
  '16F Foley catheter (clear urine drained)',
  '16F silicone Foley catheter',
  '22F 3-way Foley catheter on continuous irrigation',
  'Abdominal drain tube (DT) placed',
  'Two wide-bore 28 Fr abdominal drains (subhepatic & pelvis)',
  'Romovac suction drain',
] as const;
