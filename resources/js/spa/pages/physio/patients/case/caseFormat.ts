import type { BadgeTone } from '@/components/common/Badge';
import { formatServerDay } from '@/lib/dates/format';
import type { Locale } from '@/lib/i18n/translator';
import { t } from '@/lib/i18n/t';
import type { CaseDetail, CaseSessionCard, PainProgressionPoint } from '@/lib/api/physio/cases';
import { splitAliasList } from '@/components/common/casepage/caseText';
import type { NoteBlockTitles, NoteLabelSets } from '@/components/common/casepage/caseText';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

/** CaseStatus / CaseSeverity values → their labels; the server's label is the fallback. */
export const STATUS_KEYS: Record<string, string> = { active: 'active', on_hold: 'status_on_hold', closed: 'closed' };
export const SEVERITY_KEYS: Record<string, string> = { mild: 'mild', moderate: 'moderate', severe: 'severe' };

export function painSeverityCounts(points: CaseDetail['pain_points']) {
  return Object.keys(SEVERITY_KEYS)
    .map((severity) => ({ severity, label: text(SEVERITY_KEYS[severity]), count: points.filter((point) => point.severity === severity).length }))
    .filter((entry) => entry.count > 0);
}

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
export const fieldKey = (label: string): string | null => FIELD_KEYS[label] ?? null;

/** The two referral fields drawn as the facts line, not as rows. */
export const REFERRAL_FACT_KEYS = ['referral_referred_by_dr', 'date_of_referral'] as const;
/** The referring doctor's diagnosis: the lead of the Reason for referral card, above the two groups. */
export const REFERRAL_LEAD_KEY = 'referral_diagnosis';
/** The "Referral" group's rows, in order. */
export const REFERRAL_GROUP_ORDER: readonly string[] = ['referral_chief_complaint'];
/** The "Medical history" group's rows, in order; fields the server adds later follow in server order. */
export const MEDICAL_HISTORY_ORDER: readonly string[] = ['referral_pmh', 'referral_family_history', 'referral_general_health', 'referral_medication'];
export const ACTIVITY_ROW_ORDER: readonly string[] = ['activities_work', 'activities_personal', 'activities_leisure', 'activities_devices'];

/** Fields in the order of `order` (by lang key); unknown labels follow in server order. Stable; the input is not changed. */
export function orderByKey<T extends { label: string }>(fields: readonly T[], order: readonly string[]): T[] {
  const rank = (field: T): number => {
    const key = fieldKey(field.label);
    const index = key === null ? -1 : order.indexOf(key);

    return index === -1 ? order.length : index;
  };

  return fields
    .map((field, index) => ({ field, index }))
    .sort((a, b) => rank(a.field) - rank(b.field) || a.index - b.index)
    .map(({ field }) => field);
}

/** The Reason for referral fields split into the facts line (doctor, date), the lead diagnosis and the two groups; the input is not changed. */
export function referralSections<T extends { label: string }>(fields: readonly T[]): { referredBy?: T; date?: T; lead?: T; referral: T[]; history: T[] } {
  const keyOf = (field: T): string | null => fieldKey(field.label);
  const referredBy = fields.find((field) => keyOf(field) === REFERRAL_FACT_KEYS[0]);
  const date = fields.find((field) => keyOf(field) === REFERRAL_FACT_KEYS[1]);
  const lead = fields.find((field) => keyOf(field) === REFERRAL_LEAD_KEY);
  const rest = fields.filter((field) => field !== referredBy && field !== date && field !== lead);
  const referral = rest.filter((field) => REFERRAL_GROUP_ORDER.includes(keyOf(field) ?? ''));
  const history = rest.filter((field) => !referral.includes(field));

  return {
    ...(referredBy ? { referredBy } : {}),
    ...(date ? { date } : {}),
    ...(lead ? { lead } : {}),
    referral: orderByKey(referral, REFERRAL_GROUP_ORDER),
    history: orderByKey(history, MEDICAL_HISTORY_ORDER),
  };
}

/** One notes-label list from the lang files; a missing key (t() echoes the key) gives []. */
const aliasList = (key: string): string[] => {
  const value = text(key);

  return value === `physio.patients_case_detail_page.${key}` ? [] : splitAliasList(value);
};

/** The words that open a labelled notes block, per kind (every language lives in every lang file). */
export const noteLabelSets = (): NoteLabelSets => ({
  precautions: aliasList('notes_labels_precautions'),
  red_flags: aliasList('notes_labels_red_flags'),
  goals: aliasList('notes_labels_goals'),
  plan: aliasList('notes_labels_plan'),
});

export const noteBlockTitles = (): NoteBlockTitles => ({
  precautions: text('notes_block_precautions'),
  red_flags: text('notes_block_red_flags'),
  goals: text('notes_block_goals'),
});

/** Sessions by date descending, then case ordinal descending (a missing ordinal last); the input is not changed. */
export const sessionsNewestFirst = (sessions: CaseSessionCard[]): CaseSessionCard[] =>
  [...sessions].sort((a, b) => {
    const byDate = (b.date ?? '').localeCompare(a.date ?? '');

    return byDate !== 0 ? byDate : (b.case_ordinal ?? -1) - (a.case_ordinal ?? -1);
  });

/**
 * The list index of the open session. Prefer the URL id; only fall back to case ordinal when the id is stale
 * (re-encrypted). Never match ordinal while the id still resolves — a previous panel's ordinal (keepPreviousData)
 * would otherwise light the wrong row and flash the sidebar.
 */
export const openSessionIndex = (sessions: CaseSessionCard[], selectedId: string, selectedOrdinal: number | null): number => {
  if (selectedId === '') {
    return -1;
  }
  const byId = sessions.findIndex((session) => session.id === selectedId);
  if (byId >= 0) {
    return byId;
  }
  if (selectedOrdinal === null) {
    return -1;
  }

  return sessions.findIndex((session) => session.case_ordinal === selectedOrdinal);
};

/** A session's day in the reading language ("May 9, 2026"), or '' when it has none. */
export const sessionDay = (session: CaseSessionCard, locale: Locale): string => (session.date_label ? formatServerDay(session.date_label, locale, session.date) : '');

export function painSummary(before: number | null, latest: number | null, after: number | null, count: number) {
  const isolated = (value: number | null) => '\u2066' + (value ?? '—') + '\u2069';
  return [
    text('before_trend', { from: isolated(before), to: isolated(latest), count }),
    text('last_visit', { from: isolated(latest), to: isolated(after) }),
  ].join('\n');
}

export function painTrendSummary(points: PainProgressionPoint[]) {
  const first = points[0];
  const last = points.at(-1);
  return first && last ? painSummary(first.before, last.before, last.after, points.length) : null;
}

export function assessmentCount(rows: CaseDetail['assessments']) {
  const filled = rows.filter((entry) => entry.filled).length;
  return { filled: text('assess_count', { filled, total: rows.length }), pending: rows.length - filled };
}

const isEmpty = (value: string | null | undefined): boolean => value === null || value === undefined || value.trim() === '';

/** How many fields of the referral or activities form are null or blank. */
export const emptyCount = (form: CaseDetail['referral_form'] | CaseDetail['activities_form']): number => Object.values(form).filter(isEmpty).length;
