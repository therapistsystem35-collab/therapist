import { t, tChoice } from '@/lib/i18n/t';
import { PROGRESSION_VALUES, type ExerciseSide, type SessionExerciseRow } from '@/lib/api/physio/caseSession';

/** A line of the session panel's copy. */
export const panelText = (key: string, replace?: Record<string, string | number>): string => t(`physio.case_session_panel.${key}`, replace);

export const panelChoice = (key: string, count: number, replace?: Record<string, string | number>): string =>
  tChoice(`physio.case_session_panel.${key}`, count, { count, ...replace });

export const SIDE_KEYS: Record<ExerciseSide, string> = {
  left: 'side_left',
  right: 'side_right',
  both: 'side_both',
  each_side: 'side_each_side',
};

export const PROGRESSION_KEYS: Record<(typeof PROGRESSION_VALUES)[number], string> = {
  Improving: 'progression_improving',
  Stable: 'progression_stable',
  Worsening: 'progression_worsening',
  Fluctuating: 'progression_fluctuating',
  Plateaued: 'progression_plateaued',
  'Excellent progress': 'progression_excellent_progress',
  'Slow progress': 'progression_slow_progress',
  'No change': 'progression_no_change',
  'Not assessed': 'progression_not_assessed',
};

/** The progression options of the edit form: the stored values, with a legacy free-text value kept selectable first. */
export function progressionOptions(current: string): { value: string; label: string }[] {
  const known = PROGRESSION_VALUES.map((value) => ({ value: value as string, label: panelText(PROGRESSION_KEYS[value]) }));
  const trimmed = current.trim();

  return trimmed === '' || PROGRESSION_VALUES.some((value) => value === trimmed) ? known : [{ value: trimmed, label: trimmed }, ...known];
}

/** "2 times a day, 5 days a week" then the side (SessionExercise::frequencyParts). */
export function frequencyParts(row: SessionExerciseRow): string[] {
  const often = [
    row.times_per_day !== null ? panelChoice('times_a_day', row.times_per_day) : null,
    row.days_per_week !== null ? panelChoice('days_a_week', row.days_per_week) : null,
  ].filter((part): part is string => part !== null);

  return [
    often.length > 0 ? often.join(', ') : null,
    row.side !== null ? panelText(SIDE_KEYS[row.side]) : null,
  ].filter((part): part is string => part !== null);
}

const WIDE_TEXT = 70;

/** Notes and feedback share a row only while both are short: a text past 70 characters or with a line break takes the full width. */
export const needsFullWidth = (...texts: (string | null)[]): boolean =>
  texts.some((text) => text !== null && (text.length > WIDE_TEXT || text.includes('\n')));

export const DELETE_WORD = 'DELETE';
