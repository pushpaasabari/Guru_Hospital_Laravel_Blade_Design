export type ExamPresetGroupId = 'general' | 'systemic' | 'abdomen' | 'obstetric' | 'pelvic';

export type ExamBundleType =
  | 'urology_surgical'
  | 'obstetric_normal'
  | 'obstetric_with_pv'
  | 'gynaec_baseline'
  | 'medical_baseline';

export interface ExamPresetItem {
  id: string;
  group: ExamPresetGroupId;
  label: string;
  text: string;
  aliases?: string[];
  exclusiveWith?: string[];
}

export interface ExamPresetGroup {
  id: ExamPresetGroupId;
  title: string;
  icon: string;
  items: ExamPresetItem[];
}

export const CLINICAL_EXAM_PRESET_GROUPS: ExamPresetGroup[] = [
  {
    id: 'general',
    title: 'General Physical (O/E)',
    icon: 'bi-person-check',
    items: [
      {
        id: 'no_pallor',
        group: 'general',
        label: 'No pallor',
        text: 'No pallor',
        exclusiveWith: ['mild_pallor'],
      },
      {
        id: 'mild_pallor',
        group: 'general',
        label: 'Mild pallor (+)',
        text: 'Mild pallor (+)',
        aliases: ['Mild pallor(+)'],
        exclusiveWith: ['no_pallor'],
      },
      {
        id: 'no_pedal_edema',
        group: 'general',
        label: 'No pedal edema',
        text: 'No pedal edema',
        aliases: ['No PE'],
        exclusiveWith: ['mild_bl_pe'],
      },
      {
        id: 'mild_bl_pe',
        group: 'general',
        label: 'Mild B/L PE (+)',
        text: 'Mild B/L PE (+)',
        aliases: ['Mild B/L PE +', 'Mild B/L pedal edema (+)'],
        exclusiveWith: ['no_pedal_edema'],
      },
      { id: 'conscious', group: 'general', label: 'Conscious & oriented', text: 'Conscious & oriented' },
      { id: 'afebrile', group: 'general', label: 'Afebrile', text: 'Afebrile' },
      { id: 'vitals_stable', group: 'general', label: 'Vitals stable', text: 'Vitals stable' },
      { id: 'no_icterus', group: 'general', label: 'No icterus', text: 'No icterus' },
      { id: 'no_lymphadenopathy', group: 'general', label: 'No lymphadenopathy', text: 'No lymphadenopathy' },
    ],
  },
  {
    id: 'systemic',
    title: 'Systemic (CVS / RS / CNS)',
    icon: 'bi-heart-pulse',
    items: [
      { id: 'cvs_rs_nad', group: 'systemic', label: 'CVS & RS: NAD', text: 'CVS & RS: NAD', aliases: ['CVS & RS – NAD', 'CVS & RS –NAD'] },
      { id: 'cvs_nad', group: 'systemic', label: 'CVS: NAD', text: 'CVS: NAD' },
      { id: 'cvs_s1s2', group: 'systemic', label: 'CVS: S1 S2', text: 'CVS: S1 S2', aliases: ['CVS:S1S2', 'CVS: S1 S2 heard (no murmur)'] },
      { id: 'rs_clear', group: 'systemic', label: 'RS: Clear', text: 'RS: Clear', aliases: ['RS: Clear (bilateral air entry equal)'] },
      { id: 'rs_nvbs', group: 'systemic', label: 'RS: NVBS', text: 'RS: NVBS', aliases: ['RS: NUBS'] },
      { id: 'cns_intact', group: 'systemic', label: 'CNS: No focal deficit', text: 'CNS: No focal neurological deficit' },
    ],
  },
  {
    id: 'abdomen',
    title: 'Abdomen & Surgical (Abdomen / P/A)',
    icon: 'bi-clipboard2-pulse',
    items: [
      { id: 'abdomen_soft', group: 'abdomen', label: 'Soft', text: 'soft', aliases: ['Abdomen: Soft', 'P/A: Soft', 'P/A Soft'] },
      { id: 'pa_soft_nontender', group: 'abdomen', label: 'Soft & non-tender', text: 'soft & non-tender' },
      { id: 'no_mass', group: 'abdomen', label: 'No mass', text: 'no mass' },
      { id: 'no_free_fluid', group: 'abdomen', label: 'No free fluid', text: 'no free fluid' },
      { id: 'no_organomegaly', group: 'abdomen', label: 'No organomegaly', text: 'no organomegaly' },
      { id: 'bowel_sounds', group: 'abdomen', label: 'Bowel sounds present', text: 'bowel sounds present' },
      { id: 'abdomen_obese', group: 'abdomen', label: 'Obese abdomen', text: 'obese' },
      { id: 'spt_scar_healthy', group: 'abdomen', label: 'SPT scar healthy', text: 'SPT scar healthy' },
      { id: 'spt_scar_abdomen', group: 'abdomen', label: 'SPT scar (+)', text: 'SPT scar (+)', aliases: ['SPT scar(+)'] },
      { id: 'uterus_bulky', group: 'abdomen', label: 'Uterus bulky', text: 'uterus bulky' },
      { id: 'renal_angle', group: 'abdomen', label: 'Renal angle tenderness (+)', text: 'renal angle tenderness (+)' },
    ],
  },
  {
    id: 'obstetric',
    title: 'Obstetric Per Abdomen (P/A)',
    icon: 'bi-hospital',
    items: [
      {
        id: 'uterus_term',
        group: 'obstetric',
        label: 'Uterus term',
        text: 'Uterus term',
        aliases: ['Uterus term size', 'Uterus term size & relaxed'],
        exclusiveWith: ['uterus_36_wks', 'uterus_over_distended'],
      },
      {
        id: 'uterus_36_wks',
        group: 'obstetric',
        label: 'Uterus 36 wks',
        text: 'Uterus 36 wks',
        exclusiveWith: ['uterus_term', 'uterus_over_distended'],
      },
      {
        id: 'uterus_over_distended',
        group: 'obstetric',
        label: 'Uterus over distended',
        text: 'Uterus over distended',
        exclusiveWith: ['uterus_term', 'uterus_36_wks'],
      },
      {
        id: 'not_acting',
        group: 'obstetric',
        label: 'Not acting',
        text: 'not acting',
        exclusiveWith: ['uterus_acting'],
      },
      {
        id: 'uterus_acting',
        group: 'obstetric',
        label: 'Acting',
        text: 'acting',
        aliases: ['Uterus acting'],
        exclusiveWith: ['not_acting'],
      },
      {
        id: 'head_mobile',
        group: 'obstetric',
        label: 'Head mobile',
        text: 'head mobile',
        aliases: ['Mobile head'],
        exclusiveWith: ['head_at_brim', 'head_above_brim'],
      },
      {
        id: 'head_at_brim',
        group: 'obstetric',
        label: 'Head at brim',
        text: 'head at brim',
        exclusiveWith: ['head_mobile', 'head_above_brim'],
      },
      {
        id: 'head_above_brim',
        group: 'obstetric',
        label: 'Head above brim',
        text: 'head above brim',
        exclusiveWith: ['head_mobile', 'head_at_brim'],
      },
      { id: 'cephalic', group: 'obstetric', label: 'Cephalic', text: 'cephalic presentation', aliases: ['cephalic'] },
      {
        id: 'fh_good',
        group: 'obstetric',
        label: 'FH good',
        text: 'FH good',
        aliases: ['FHR good', 'FHR-Good', 'FH -Good', 'FHR good & regular'],
        exclusiveWith: ['both_fh_good'],
      },
      {
        id: 'both_fh_good',
        group: 'obstetric',
        label: 'Both FH good (Twins)',
        text: 'both FH good',
        exclusiveWith: ['fh_good'],
      },
    ],
  },
  {
    id: 'pelvic',
    title: 'Per Vaginal / Pelvic Exam (P/V)',
    icon: 'bi-bandaid',
    items: [
      { id: 'cervix_uneffaced', group: 'pelvic', label: 'Cervix uneffaced', text: 'Cervix uneffaced' },
      {
        id: 'os_closed',
        group: 'pelvic',
        label: 'OS closed',
        text: 'OS closed',
        exclusiveWith: ['os_1_finger', 'os_2_fingers'],
      },
      {
        id: 'os_1_finger',
        group: 'pelvic',
        label: 'OS admit 1 finger',
        text: 'OS admit 1 finger',
        aliases: ['OS admitted 1 finger'],
        exclusiveWith: ['os_closed', 'os_2_fingers'],
      },
      {
        id: 'os_2_fingers',
        group: 'pelvic',
        label: 'OS admit 2 fingers',
        text: 'OS admit 2 fingers',
        exclusiveWith: ['os_closed', 'os_1_finger'],
      },
      {
        id: 'no_draining_pv',
        group: 'pelvic',
        label: 'No show / draining P/V',
        text: 'no show / draining P/V',
        aliases: ['no show/draining P/V', 'no draining P/V', 'no bleeding / leaking P/V'],
        exclusiveWith: ['show_present', 'clear_liquor_draining'],
      },
      {
        id: 'show_present',
        group: 'pelvic',
        label: 'Show (+)',
        text: 'show (+)',
        exclusiveWith: ['no_draining_pv'],
      },
      {
        id: 'clear_liquor_draining',
        group: 'pelvic',
        label: 'Clear liquor draining (+)',
        text: 'clear liquor draining (+)',
        exclusiveWith: ['no_draining_pv'],
      },
      { id: 'cervical_suture_seen', group: 'pelvic', label: 'Cervical suture seen', text: 'cervical suture seen' },
      { id: 'cervix_healthy', group: 'pelvic', label: 'Cervix healthy', text: 'Cervix healthy' },
      { id: 'cervix_high_up', group: 'pelvic', label: 'Cervix high up', text: 'cervix high up' },
      { id: 'minimal_cystocele', group: 'pelvic', label: 'Minimal cystocele (+)', text: 'minimal cystocele (+)', aliases: ['minimal cystosele (+)'] },
      { id: 'moderate_rectocele', group: 'pelvic', label: 'Moderate rectocele (+)', text: 'moderate rectocele (+)', aliases: ['modulate rectocele (+)'] },
    ],
  },
];

function escapeRegExp(str: string): string {
  return str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function getAllPhrasesForPreset(preset: ExamPresetItem): string[] {
  return [preset.text, ...(preset.aliases || [])].filter((v, idx, arr) => arr.indexOf(v) === idx);
}

function capitalizeLeading(value: string): string {
  if (!value) return value;
  return value.charAt(0).toUpperCase() + value.slice(1);
}

function normalizeSegmentText(raw: string): string {
  return raw
    .trim()
    .replace(/^(?:O\/E|Abdomen|P\/A|P\/[VE])\s*(?:[:–—-])?\s*/i, '')
    .replace(/\s*[–—-]\s*/g, ': ')
    .replace(/\.+$/, '')
    .replace(/\s+/g, ' ')
    .trim()
    .toLowerCase();
}

function extractNormalizedSegments(currentText: string): string[] {
  if (!currentText) return [];
  const segments: string[] = [];

  for (const line of currentText.split(/\r?\n/)) {
    for (const part of line.split(/[,|;]/)) {
      const normalized = normalizeSegmentText(part);
      if (normalized) {
        segments.push(normalized);
      }
    }
  }

  return segments;
}

export function isExamPresetSelected(currentText: string, preset: ExamPresetItem): boolean {
  if (!currentText) return false;
  const segments = extractNormalizedSegments(currentText);
  const candidates = getAllPhrasesForPreset(preset).map((phrase) => normalizeSegmentText(phrase));

  return candidates.some((cand) => segments.includes(cand));
}

function lineMatcher(group: ExamPresetGroupId): (line: string) => boolean {
  switch (group) {
    case 'general':
      return (line) => /^O\/E\b/i.test(line.trim());
    case 'systemic':
      return (line) => /^(?:CVS|RS|CNS)\b/i.test(line.trim());
    case 'abdomen':
      return (line) =>
        /^(?:Abdomen|Local\s+examination)\b/i.test(line.trim()) ||
        (/^(?:P\/A)\b/i.test(line.trim()) &&
          !/(?:uterus\s+(?:term|36|over)|not\s+acting|acting|head\s+(?:mobile|at\s+brim|above)|cephalic|fhs|fhr|\bfh\b)/i.test(
            line
          ));
    case 'obstetric':
      return (line) =>
        /(?:uterus\s+(?:term|36|over)|not\s+acting|\bacting\b|head\s+(?:mobile|at\s+brim|above)|cephalic|fhs|fhr|\bfh\b)/i.test(
          line
        );
    case 'pelvic':
      return (line) =>
        /^P\/[VE]\b/i.test(line.trim()) ||
        /(?:cervix|os\s+(?:closed|admit)|draining\s*p\/v|liquor|cystocele|cystosele|rectocele|cervical\s+suture)/i.test(
          line
        );
  }
}

function removePresetTextFromLines(lines: string[], preset: ExamPresetItem): string[] {
  const phrases = getAllPhrasesForPreset(preset)
    .slice()
    .sort((a, b) => b.length - a.length);

  return lines
    .map((rawLine) => {
      let line = rawLine;
      const prefixMatch = line.match(/^((?:O\/E|Abdomen|P\/A|P\/[VE])\s*(?:[:–-])?\s*)/i);
      const prefix = prefixMatch ? prefixMatch[1] : '';
      let body = prefix ? line.slice(prefix.length) : line;

      for (const phrase of phrases) {
        const escaped = escapeRegExp(phrase);
        body = body.replace(new RegExp(`(?:^|(?<=,|\\||;))\\s*${escaped}\\s*(?=,|\\||;|\\.|$)`, 'gi'), '');
      }

      const dominantSep = body.includes('|') ? ' | ' : ', ';
      body = body
        .replace(/\s*([,|;])\s*/g, '$1 ')
        .replace(/(?:[,|;]\s*){2,}/g, dominantSep)
        .replace(/^\s*(?:\||,|;|-)+\s*/, '')
        .replace(/\s*(?:\||,|;)+\s*$/, '')
        .trim();

      if (!body) {
        return '';
      }

      if (prefix) {
        const cleanPrefix = prefix.trim().replace(/\s*[-–]\s*$/, ':');
        const normalizedPrefix = cleanPrefix.endsWith(':') ? cleanPrefix : `${cleanPrefix}:`;
        return `${normalizedPrefix} ${capitalizeLeading(body)}`;
      }

      return body;
    })
    .filter((line) => line.length > 0);
}

function appendToLineGroup(
  lines: string[],
  matcher: (line: string) => boolean,
  addition: string,
  separator: string,
  newLineValue: string
): string[] {
  const idx = lines.findIndex((line) => matcher(line));
  if (idx >= 0) {
    const updated = [...lines];
    const existing = updated[idx].trim();
    const needsSep = !/[,\|;:]$/.test(existing) && !/(?:O\/E|Abdomen|P\/A|P\/V)\s*[:–-]?\s*$/i.test(existing);
    updated[idx] = needsSep ? `${existing}${separator}${addition}` : `${existing} ${addition}`;
    return updated;
  }
  return [...lines, newLineValue];
}

export function toggleExamPreset(currentText: string, preset: ExamPresetItem): string {
  const normalizedInput = currentText || '';
  const selected = isExamPresetSelected(normalizedInput, preset);
  const allItems = CLINICAL_EXAM_PRESET_GROUPS.flatMap((g) => g.items);

  let lines = normalizedInput
    .split(/\r?\n/)
    .map((l) => l.trimEnd())
    .filter((l) => l.trim().length > 0);

  if (selected) {
    return removePresetTextFromLines(lines, preset).join('\n').toUpperCase();
  }

  // Remove mutually exclusive findings first so doctors never end up with contradictory notes
  if (preset.exclusiveWith?.length) {
    for (const conflictId of preset.exclusiveWith) {
      const conflictPreset = allItems.find((item) => item.id === conflictId);
      if (conflictPreset && isExamPresetSelected(lines.join('\n'), conflictPreset)) {
        lines = removePresetTextFromLines(lines, conflictPreset);
      }
    }
  }

  const matcher = lineMatcher(preset.group);

  if (preset.group === 'general') {
    const hasLine = lines.some((l) => matcher(l));
    const formattedAddition = hasLine ? preset.text : `O/E: ${capitalizeLeading(preset.text)}`;
    lines = hasLine
      ? appendToLineGroup(lines, matcher, preset.text, ', ', formattedAddition)
      : [`O/E: ${capitalizeLeading(preset.text)}`, ...lines];
  } else if (preset.group === 'systemic') {
    lines = appendToLineGroup(lines, matcher, preset.text, ' | ', preset.text);
  } else if (preset.group === 'abdomen') {
    lines = appendToLineGroup(
      lines,
      matcher,
      preset.text,
      ', ',
      `Abdomen: ${capitalizeLeading(preset.text)}`
    );
  } else if (preset.group === 'obstetric') {
    lines = appendToLineGroup(
      lines,
      matcher,
      preset.text,
      ' | ',
      `P/A: ${capitalizeLeading(preset.text)}`
    );
  } else {
    lines = appendToLineGroup(
      lines,
      matcher,
      preset.text,
      ' | ',
      `P/V: ${capitalizeLeading(preset.text)}`
    );
  }

  return lines.join('\n').toUpperCase();
}

export function setExamFhrBpm(currentText: string, rawBpm: string): string {
  const cleaned = rawBpm.replace(/[^\d]/g, '').trim();
  if (!cleaned) return (currentText || '').toUpperCase();

  const fhrText = `FHR: ${cleaned} bpm`;
  let lines = (currentText || '')
    .split(/\r?\n/)
    .map((l) => l.trimEnd())
    .filter((l) => l.trim().length > 0);

  // Strip existing FH / FHR tokens cleanly before adding the exact bpm value
  lines = lines
    .map((line) => {
      if (!lineMatcher('obstetric')(line)) return line;
      const prefixMatch = line.match(/^((?:P\/A)\s*(?:[:–-])?\s*)/i);
      const prefix = prefixMatch ? prefixMatch[1] : '';
      let body = prefix ? line.slice(prefix.length) : line;
      body = body
        .replace(/(?:both\s+)?FHR?\s*(?::|–|-)?\s*(?:\d+\s*bpm|good(?:\s*&\s*regular)?)/gi, '')
        .replace(/(?:[,|;]\s*){2,}/g, ' | ')
        .replace(/^\s*(?:\||,|;|-)+\s*/, '')
        .replace(/\s*(?:\||,|;)+\s*$/, '')
        .trim();
      if (!body) return '';
      return prefix ? `P/A: ${capitalizeLeading(body)}` : body;
    })
    .filter(Boolean);

  return appendToLineGroup(lines, lineMatcher('obstetric'), fhrText, ' | ', `P/A: ${fhrText}`)
    .join('\n')
    .toUpperCase();
}

const BUNDLE_ITEM_IDS: Record<ExamBundleType, string[]> = {
  urology_surgical: ['cvs_nad', 'rs_clear', 'abdomen_soft', 'no_mass', 'no_free_fluid', 'no_organomegaly'],
  obstetric_normal: ['no_pallor', 'no_pedal_edema', 'cvs_rs_nad', 'uterus_term', 'not_acting', 'head_mobile', 'fh_good'],
  obstetric_with_pv: [
    'no_pallor',
    'no_pedal_edema',
    'cvs_rs_nad',
    'uterus_term',
    'not_acting',
    'head_mobile',
    'fh_good',
    'cervix_uneffaced',
    'os_closed',
    'no_draining_pv',
  ],
  gynaec_baseline: ['no_pallor', 'no_pedal_edema', 'cvs_rs_nad', 'abdomen_soft', 'no_mass', 'cervix_healthy'],
  medical_baseline: [
    'conscious',
    'afebrile',
    'vitals_stable',
    'no_pallor',
    'no_pedal_edema',
    'cvs_rs_nad',
    'cns_intact',
    'pa_soft_nontender',
    'no_organomegaly',
    'no_free_fluid',
  ],
};

export function applyExamBundle(currentText: string, bundle: ExamBundleType): string {
  const allItems = CLINICAL_EXAM_PRESET_GROUPS.flatMap((g) => g.items);
  let result = currentText || '';

  for (const id of BUNDLE_ITEM_IDS[bundle]) {
    const preset = allItems.find((item) => item.id === id);
    if (preset && !isExamPresetSelected(result, preset)) {
      result = toggleExamPreset(result, preset);
    }
  }

  return result;
}

export function applyNormalExamBundle(currentText: string, isDelivery: boolean): string {
  return applyExamBundle(currentText, isDelivery ? 'obstetric_normal' : 'urology_surgical');
}
