import type { BadgeTone } from '@/components/common/Badge';
import { formatServerDay } from '@/lib/dates/format';
import type { Locale } from '@/lib/i18n/translator';
import { t } from '@/lib/i18n/t';
import type { CaseDetail, CaseSessionCard, PainProgressionPoint } from '@/lib/api/physio/cases';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

/** CaseStatus / CaseSeverity values → their labels; the server's label is the fallback. */
export const STATUS_KEYS: Record<string, string> = { active: 'active', on_hold: 'status_on_hold', closed: 'closed' };
export const SEVERITY_KEYS: Record<string, string> = { mild: 'mild', moderate: 'moderate', severe: 'severe' };

export const STATUS_TONE: Record<string, BadgeTone> = { active: 'success', on_hold: 'warning', closed: 'neutral' };

export const caseStatusLabel = (data: CaseDetail): string => (STATUS_KEYS[data.status] ? text(STATUS_KEYS[data.status]) : data.status_label);
export const caseSeverityLabel = (data: CaseDetail): string | null =>
  (data.severity && SEVERITY_KEYS[data.severity] ? text(SEVERITY_KEYS[data.severity]) : data.severity_label) || null;

/** The API's "May 1, 2026" as Filament's `M d, Y` ("May 01, 2026"): the day is zero-padded (Arabic dates pass through). */
export const timelineDate = (value: string): string => value.replace(/^([A-Za-z]{3}) (\d),/, '$1 0$2,');

/** The case timeline: "Since May 01, 2026", or "May 01, 2026 to Jun 02, 2026" with an end date; '' with no dates. */
export const caseTimeline = (data: CaseDetail, locale: Locale): string => {
  const start = data.injury_date_label ? timelineDate(formatServerDay(data.injury_date_label, locale, data.injury_date)) : null;
  const end = data.end_date_label ? timelineDate(formatServerDay(data.end_date_label, locale, data.end_date)) : null;
  if (end !== null) {
    return text('meta_range', { start: start ?? '—', end });
  }
  const since = start === null ? '' : text('meta_since', { date: start });

  return since.charAt(0).toUpperCase() + since.slice(1);
};

/** CaseDetailResource prints its referral and activity labels in English; each maps to a key (unknown ones stay). */
export const FIELD_KEYS: Record<string, string> = {
  'Referred by Dr.': 'referral_referred_by_dr',
  'Date of referral': 'date_of_referral',
  'Chief Complaint': 'referral_chief_complaint',
  'Past Medical History': 'referral_pmh',
  'Family History': 'referral_family_history',
  'General Health Status': 'referral_general_health',
  Medication: 'referral_medication',
  'Referral Diagnosis': 'referral_diagnosis',
  'Personal Activities': 'activities_personal',
  'Occupational / Work Activities': 'activities_work',
  'Leisure Activities': 'activities_leisure',
  'Assistive / Adaptive Devices': 'activities_devices',
};
export const fieldLabel = (label: string): string => (FIELD_KEYS[label] ? text(FIELD_KEYS[label]) : label);

/** Sessions by date descending, then case ordinal descending (a missing ordinal last); the input is not changed. */
export const sessionsNewestFirst = (sessions: CaseSessionCard[]): CaseSessionCard[] =>
  [...sessions].sort((a, b) => {
    const byDate = (b.date ?? '').localeCompare(a.date ?? '');

    return byDate !== 0 ? byDate : (b.case_ordinal ?? -1) - (a.case_ordinal ?? -1);
  });

/** The list index of the open session: by id, or (ids are re-encrypted on every response) by its case ordinal; -1 for none. */
export const openSessionIndex = (sessions: CaseSessionCard[], selectedId: string, selectedOrdinal: number | null): number =>
  selectedId === '' ? -1 : sessions.findIndex((session) => session.id === selectedId || (selectedOrdinal !== null && session.case_ordinal === selectedOrdinal));

/** A session's day in the reading language ("May 9, 2026"), or '' when it has none. */
export const sessionDay = (session: CaseSessionCard, locale: Locale): string => (session.date_label ? formatServerDay(session.date_label, locale, session.date) : '');

/** First point's before (else after) to last point's after (else before); null with no points. */
export const painTrendSummary = (points: PainProgressionPoint[]): { from: number | null; to: number | null; count: number } | null => {
  const first = points[0];
  const last = points[points.length - 1];
  if (first === undefined || last === undefined) {
    return null;
  }

  return { from: first.before ?? first.after, to: last.after ?? last.before, count: points.length };
};

const isEmpty = (value: string | null | undefined): boolean => value === null || value === undefined || value.trim() === '';

/** How many fields of the referral or activities form are null or blank. */
export const emptyCount = (form: CaseDetail['referral_form'] | CaseDetail['activities_form']): number => Object.values(form).filter(isEmpty).length;
