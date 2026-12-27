import { addDaysToIsoDate, formatDate } from './dateFormatter';

export interface ProcedureScheduleTemplate {
  id: number | string;
  slug?: string | null;
  key?: string;
  name: string;
  procedureName: string;
  procedureDone?: string;
  hasStent?: boolean;
  followUpDays?: number | null;
  reviewDays?: number | null;
  sutureRemovalDays?: number | null;
  stentRemovalDays?: number | null;
}

export interface ComputedProcedureSchedule {
  followUpDays: number | null;
  reviewDays: number | null;
  sutureRemovalDays: number | null;
  stentRemovalDays: number | null;
  hasStent: boolean;
  hasAnySchedule: boolean;
  followUpDate: string;
  reviewDate: string;
  sutureDate: string;
  stentDate: string;
  primaryReviewDate: string;
  followUpText: string;
}

function toDayCount(value?: number | null): number | null {
  if (value === null || value === undefined) return null;
  const n = Number(value);
  if (!Number.isFinite(n) || n < 0) return null;
  return Math.trunc(n);
}

function dayLabel(days: number): string {
  return days === 1 ? '1 day' : `${days} days`;
}

export function matchProcedureTemplate<T extends ProcedureScheduleTemplate>(
  templates: T[],
  procedureDone?: string | null,
  procedureName?: string | null
): T | undefined {
  const doneNeedle = (procedureDone || '').trim().toLowerCase();
  const nameNeedle = (procedureName || '').trim().toLowerCase();
  if (!doneNeedle && !nameNeedle) return undefined;

  if (doneNeedle) {
    const byDone = templates.find(
      (t) => (t.procedureDone || '').trim().toLowerCase() === doneNeedle
    );
    if (byDone) return byDone;
  }

  if (nameNeedle) {
    const byName = templates.find(
      (t) => (t.procedureName || '').trim().toLowerCase() === nameNeedle
    );
    if (byName) return byName;
  }

  if (doneNeedle) {
    const byProcNameFromDone = templates.find(
      (t) => (t.procedureName || '').trim().toLowerCase() === doneNeedle
    );
    if (byProcNameFromDone) return byProcNameFromDone;
  }

  const fallbackNeedle = doneNeedle || nameNeedle;
  return templates.find((t) => (t.name || '').trim().toLowerCase() === fallbackNeedle);
}

export function computeProcedureScheduleDates(
  procedureAt?: string | null,
  template?: ProcedureScheduleTemplate | null
): ComputedProcedureSchedule {
  const followUpDays = toDayCount(template?.followUpDays);
  const reviewDays = toDayCount(template?.reviewDays);
  const sutureRemovalDays = toDayCount(template?.sutureRemovalDays);
  const rawStentDays = toDayCount(template?.stentRemovalDays);
  const stentRemovalDays = rawStentDays !== null && rawStentDays > 0 ? rawStentDays : null;
  const hasStent = Boolean(template?.hasStent) || stentRemovalDays !== null;

  const followUpDate = followUpDays !== null ? addDaysToIsoDate(procedureAt, followUpDays) : '';
  const reviewDate = reviewDays !== null ? addDaysToIsoDate(procedureAt, reviewDays) : '';
  const sutureDate = sutureRemovalDays !== null ? addDaysToIsoDate(procedureAt, sutureRemovalDays) : '';
  const stentDate = hasStent && stentRemovalDays !== null ? addDaysToIsoDate(procedureAt, stentRemovalDays) : '';

  const clauses: string[] = [];

  if (sutureRemovalDays !== null && sutureDate) {
    clauses.push(`Review on ${formatDate(sutureDate)} (after ${dayLabel(sutureRemovalDays)}) for Suture Removal`);
  }

  if (reviewDays !== null && reviewDate && reviewDays !== sutureRemovalDays) {
    clauses.push(`Review on ${formatDate(reviewDate)} (after ${dayLabel(reviewDays)})`);
  }

  if (
    followUpDays !== null &&
    followUpDate &&
    followUpDays !== reviewDays &&
    (reviewDays !== null || followUpDays !== sutureRemovalDays)
  ) {
    clauses.push(`Follow-up on ${formatDate(followUpDate)} (after ${dayLabel(followUpDays)})`);
  }

  return {
    followUpDays,
    reviewDays,
    sutureRemovalDays,
    stentRemovalDays,
    hasStent,
    hasAnySchedule:
      followUpDays !== null ||
      reviewDays !== null ||
      sutureRemovalDays !== null ||
      stentRemovalDays !== null,
    followUpDate,
    reviewDate,
    sutureDate,
    stentDate,
    primaryReviewDate: sutureDate || reviewDate || followUpDate,
    followUpText: clauses.join(' | '),
  };
}
