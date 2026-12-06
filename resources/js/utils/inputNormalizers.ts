import React from 'react';

/**
 * Convert text input value to uppercase for stored CAPS fields.
 */
export function toUpperCaseValue(value: string): string {
  return value.toUpperCase();
}

/**
 * Strip all non-numeric characters for digits-only phone / contact fields.
 */
export function digitsOnlyValue(value: string): string {
  return value.replace(/\D+/g, '');
}

/**
 * Restore cursor selection after a controlled input transformation.
 */
function restoreSelectionRange(
  input: HTMLInputElement | HTMLTextAreaElement,
  nextStart: number,
  nextEnd: number
): void {
  if (typeof window === 'undefined') {
    return;
  }

  window.requestAnimationFrame(() => {
    if (document.activeElement === input) {
      try {
        input.setSelectionRange(nextStart, nextEnd);
      } catch {
        // Ignore selection errors on unsupported input types
      }
    }
  });
}

/**
 * Convert text to uppercase and optionally replace consecutive horizontal spaces after non-pipe text with `" | "`.
 */
export function toUpperWithDoubleSpacePipe(value: string, expandDoubleSpace = true): string {
  const upper = value.toUpperCase();
  if (!expandDoubleSpace) {
    return upper;
  }

  return upper
    .replace(/([^\s|]) {2,}/g, '$1 | ')
    .replace(/\| {2,}/g, '| ');
}

/**
 * Detect OS/iOS double-space period substitution (single trailing space replaced in-place by `". "`).
 */
function normalizeSmartPeriodShortcutAtCaret(
  raw: string,
  previousValue: string | undefined,
  caret: number | null
): string {
  if (
    previousValue === undefined ||
    caret === null ||
    caret < 3 ||
    raw.length !== previousValue.length + 1
  ) {
    return raw;
  }

  const prefixLen = caret - 2;
  if (
    raw.slice(0, prefixLen).toUpperCase() === previousValue.slice(0, prefixLen).toUpperCase() &&
    previousValue.charAt(prefixLen) === ' ' &&
    raw.slice(prefixLen, caret) === '. ' &&
    !/[\s|]/.test(raw.charAt(prefixLen - 1))
  ) {
    return `${raw.slice(0, prefixLen)}  ${raw.slice(caret)}`;
  }

  return raw;
}

/**
 * Normalize a controlled React input value while preserving cursor position when characters are transformed or stripped.
 */
export function handleNormalizedInputChange(
  e: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>,
  transform: (value: string) => string,
  apply: (nextValue: string) => void
): void {
  const input = e.target;
  const start = input.selectionStart;
  const end = input.selectionEnd;
  const raw = input.value;
  const next = transform(raw);

  apply(next);

  if (start !== null && end !== null) {
    const diff = raw.length - next.length;
    const nextStart = Math.max(0, start - diff);
    const nextEnd = Math.max(0, end - diff);
    restoreSelectionRange(input, nextStart, nextEnd);
  }
}

/**
 * Normalize clinical uppercase fields where entering a double space automatically inserts `" | "`.
 * Skips delimiter expansion during deletions so users can freely edit or backspace `" | "`.
 */
export function handleClinicalDelimitedInputChange(
  e: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>,
  apply: (nextValue: string) => void,
  previousValue?: string
): void {
  const input = e.target;
  const start = input.selectionStart;
  const end = input.selectionEnd;
  const raw = input.value;

  const nativeEvent = e.nativeEvent as { inputType?: string } | undefined;
  const inputType = typeof nativeEvent?.inputType === 'string' ? nativeEvent.inputType : '';
  const isDeletion = inputType.startsWith('delete');

  const prepared = isDeletion
    ? raw
    : normalizeSmartPeriodShortcutAtCaret(raw, previousValue, start);

  const next = toUpperWithDoubleSpacePipe(prepared, !isDeletion);
  apply(next);

  if (start !== null && end !== null) {
    const nextStart = toUpperWithDoubleSpacePipe(prepared.slice(0, start), !isDeletion).length;
    const nextEnd =
      end === start
        ? nextStart
        : toUpperWithDoubleSpacePipe(prepared.slice(0, end), !isDeletion).length;
    restoreSelectionRange(input, nextStart, nextEnd);
  }
}

/**
 * Format default MRD file number from an IP No (`MRD-{IP No}`).
 */
export function defaultMrdFromIp(ipNo?: string | null): string {
  const trimmed = (ipNo || '').trim();
  if (!trimmed) {
    return '';
  }

  return trimmed.startsWith('MRD-') ? trimmed : `MRD-${trimmed}`;
}

/**
 * Resolve an explicit MRD number or fall back to `MRD-{IP No}`.
 */
export function resolveMrdNo(mrdNo?: string | null, ipNo?: string | null): string {
  const explicit = (mrdNo || '').trim();
  return explicit || defaultMrdFromIp(ipNo);
}

export const PATIENT_NAME_PREFIXES = [
  { value: 'MR.', label: 'Mr.' },
  { value: 'MRS.', label: 'Mrs.' },
  { value: 'MISS', label: 'Miss' },
  { value: 'MS.', label: 'Ms.' },
  { value: 'MASTER', label: 'Master' },
  { value: 'BABY OF', label: 'Baby of' },
  { value: 'BABY', label: 'Baby' },
  { value: 'DR.', label: 'Dr.' },
] as const;

const PREFIX_CANONICAL_MAP: Array<{ pattern: RegExp; canonical: string }> = [
  { pattern: /^BABY\s+OF(?:\.(?=\s*\S)|\.?\s+)(.*)$/i, canonical: 'BABY OF' },
  { pattern: /^MRS(?:\.(?=\s*\S)|\s+)(.*)$/i, canonical: 'MRS.' },
  { pattern: /^MR(?:\.(?=\s*\S)|\s+)(.*)$/i, canonical: 'MR.' },
  { pattern: /^MISS(?:\.(?=\s*\S)|\s+)(.*)$/i, canonical: 'MISS' },
  { pattern: /^MS(?:\.(?=\s*\S)|\s+)(.*)$/i, canonical: 'MS.' },
  { pattern: /^MASTER(?:\.(?=\s*\S)|\s+)(.*)$/i, canonical: 'MASTER' },
  { pattern: /^BABY(?:\.(?=\s*\S)|\s+)(.*)$/i, canonical: 'BABY' },
  { pattern: /^DR(?:\.(?=\s*\S)|\s+)(.*)$/i, canonical: 'DR.' },
];

const EXTRA_PATIENT_TITLE_CAPTURE_PATTERN =
  /^(?:smt|selvi|kumari|b\/o|shri|prof)(?:\.(?=\s*\S)|\s+)(.*)$/i;

/**
 * Split a full patient name into a known salutation prefix and the remaining name body.
 */
export function splitPatientNamePrefix(fullName?: string | null): { prefix: string; name: string } {
  const trimmed = (fullName || '').trimStart();
  if (!trimmed) {
    return { prefix: '', name: '' };
  }

  for (const { pattern, canonical } of PREFIX_CANONICAL_MAP) {
    const match = trimmed.match(pattern);
    if (match) {
      return {
        prefix: canonical,
        name: match[1].trimStart(),
      };
    }
  }

  return { prefix: '', name: trimmed };
}

/**
 * Determine whether a patient name already starts with any known salutation or honorific prefix.
 */
export function hasPatientNamePrefix(fullName?: string | null): boolean {
  const trimmed = (fullName || '').trim();
  if (!trimmed) {
    return false;
  }

  return (
    splitPatientNamePrefix(trimmed).prefix !== '' ||
    EXTRA_PATIENT_TITLE_CAPTURE_PATTERN.test(trimmed)
  );
}

/**
 * Strip one or more leading salutation prefixes (e.g., "MRS.", "MR.", "BABY OF") from a patient name.
 */
export function stripPatientNamePrefix(fullName?: string | null): string {
  let current = (fullName || '').trimStart();
  if (!current) {
    return '';
  }

  // Loop so nested salutations like "BABY OF MRS. THILAGAVATHI" resolve to "THILAGAVATHI".
  while (current) {
    const split = splitPatientNamePrefix(current);
    if (split.prefix) {
      current = split.name.replace(/^[\s.,-]+/, '');
      continue;
    }

    const extraMatch = current.match(EXTRA_PATIENT_TITLE_CAPTURE_PATTERN);
    if (extraMatch) {
      current = extraMatch[1].replace(/^[\s.,-]+/, '');
      continue;
    }

    break;
  }

  return current.trim();
}

/**
 * Return the uppercase avatar initial for a patient name, ignoring leading salutation prefixes.
 */
export function getPatientNameInitial(fullName?: string | null, fallback = 'P'): string {
  const rawTrimmed = (fullName || '').trim();
  if (!rawTrimmed) {
    return fallback;
  }

  const stripped = stripPatientNamePrefix(rawTrimmed);
  const candidate = stripped || rawTrimmed;
  const alnumMatch = candidate.match(/[A-Za-z0-9]/);
  if (alnumMatch) {
    return alnumMatch[0].toUpperCase();
  }

  return candidate.charAt(0).toUpperCase() || fallback;
}

/**
 * Combine a patient salutation prefix and name body into a single uppercase-ready string.
 */
export function combinePatientNameWithPrefix(prefix: string, name: string): string {
  const cleanName = name.trimStart();
  if (!cleanName.trim()) {
    return '';
  }

  const cleanPrefix = prefix.trim();
  return cleanPrefix ? `${cleanPrefix} ${cleanName}` : cleanName;
}


