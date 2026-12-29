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

/**
 * Strip invisible ASCII control and zero-width characters while keeping clinical symbols (<, >, =).
 * Preserves newlines when `multiline` is true.
 */
export function sanitizeTextInput(
  value: string,
  options?: { multiline?: boolean; trim?: boolean }
): string {
  const multiline = Boolean(options?.multiline);
  const shouldTrim = options?.trim !== false;

  let cleaned = value.replace(/[\u200B-\u200D\uFEFF]+/g, '');
  if (multiline) {
    cleaned = cleaned.replace(/\r\n?/g, '\n').replace(/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/g, '');
  } else {
    cleaned = cleaned.replace(/[\x00-\x1F\x7F]+/g, ' ');
  }

  return shouldTrim ? cleaned.trim() : cleaned;
}

export const ADMISSION_MULTILINE_KEYS: ReadonlySet<string> = new Set([
  'address',
  'diagnosis',
  'clinical_history',
  'examination',
  'investigations',
  'treatment_course',
  'discharge_condition',
  'medication_orders',
  'discharge_advice',
  'follow_up',
  'procedure_note',
  'incision',
  'findings',
  'complications',
  'specimen',
  'drain',
  'postoperative_orders',
  'post_operative_diagnosis',
  'neonatal_care',
  'notes',
]);

export const PROCEDURE_TEMPLATE_MULTILINE_KEYS: ReadonlySet<string> = new Set([
  'incision',
  'findings',
  'complications',
  'specimen',
  'drain',
  'procedure_note',
]);

/**
 * Recursively sanitize and trim string values inside a form payload before Inertia submission.
 * Leaves passwords, Dates, Files, numbers, booleans, and nulls untouched.
 */
export function sanitizePayloadDeep<T>(
  value: T,
  multilineKeys: ReadonlySet<string> = new Set(),
  currentKey = ''
): T {
  if (typeof value === 'string') {
    if (currentKey.toLowerCase().includes('password')) {
      return value;
    }
    return sanitizeTextInput(value, { multiline: multilineKeys.has(currentKey), trim: true }) as T;
  }

  if (Array.isArray(value)) {
    return value.map((item) => sanitizePayloadDeep(item, multilineKeys, currentKey)) as T;
  }

  if (
    value !== null &&
    typeof value === 'object' &&
    !(value instanceof Date) &&
    !(typeof File !== 'undefined' && value instanceof File) &&
    !(typeof Blob !== 'undefined' && value instanceof Blob)
  ) {
    const out: Record<string, unknown> = {};
    for (const [k, v] of Object.entries(value as Record<string, unknown>)) {
      out[k] = sanitizePayloadDeep(v, multilineKeys, k);
    }
    return out as T;
  }

  return value;
}

/**
 * Check whether a URL is safe to use inside href/src attributes.
 * Permits relative single-slash paths, http(s) URLs, and optionally base64 PNG/JPEG/WEBP images.
 */
export function isSafeUrl(url?: string | null, options?: { allowDataImage?: boolean }): boolean {
  if (!url) return false;
  const trimmed = url.trim();
  if (!trimmed) return false;

  if (options?.allowDataImage && /^data:image\/(?:png|jpeg|webp);base64,[A-Za-z0-9+/=\s]+$/i.test(trimmed)) {
    return true;
  }

  if (trimmed.startsWith('/') && !trimmed.startsWith('//')) {
    return true;
  }

  return /^https?:\/\//i.test(trimmed);
}

/**
 * Build a safe `tel:` link containing only digits and a leading/inline `+`.
 */
export function sanitizeTelHref(contact?: string | null): string {
  if (!contact) return '';
  const cleaned = String(contact).replace(/[^\d+]/g, '');
  return /\d/.test(cleaned) ? `tel:${cleaned}` : '';
}

/**
 * Sanitize a server-provided download filename to a safe basename without path separators or control chars.
 */
export function sanitizeDownloadFilename(raw?: string | null, fallback = 'download'): string {
  const cleaned = sanitizeTextInput(String(raw ?? ''), { multiline: false, trim: true })
    .split(/[\\/]/)
    .pop() || '';
  const safe = cleaned.replace(/[<>:"|?*\x00-\x1F\x7F]/g, '_').replace(/^\.+/, '').trim();
  return safe || fallback;
}

/**
 * Validate a comma/semicolon/newline-separated list of email addresses.
 */
export function validateEmailList(raw: string): { valid: boolean; invalid: string[] } {
  const items = raw
    .split(/[\s,;]+/)
    .map((s) => s.trim())
    .filter(Boolean);
  const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
  const invalid = items.filter((addr) => !emailRegex.test(addr));
  return { valid: invalid.length === 0, invalid };
}

/**
 * Parse an integer string cleanly with explicit radix 10 and optional min/max clamping.
 */
export function parseBoundedInt(raw: string, min: number, max: number): number | null {
  const trimmed = raw.trim();
  if (!trimmed) return null;
  const parsed = Number.parseInt(trimmed, 10);
  if (!Number.isFinite(parsed)) return null;
  return Math.min(max, Math.max(min, parsed));
}



