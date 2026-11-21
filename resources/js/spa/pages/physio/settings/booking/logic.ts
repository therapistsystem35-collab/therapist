import type { BookingBlock, BookingHourRange, BookingHours, BookingLocation, BookingSettingsForm, BookingSettingsPayload } from '../../../../lib/api/physio/settings';

/** What the tab edits: the form, the offered places and the weekly hours. */
export type BookingDraft = Pick<BookingSettingsPayload, 'form' | 'locations' | 'hours'>;

/** Monday first, as the week grid shows it ('0' is Sunday). */
export const WEEKDAY_ORDER = ['1', '2', '3', '4', '5', '6', '0'] as const;
const WORKDAYS = new Set(['1', '2', '3', '4', '5']);

export const DURATION_PRESETS = [15, 30, 45, 60, 75, 90];
export const NOTICE_HOURS = [0, 1, 2, 3, 6, 12, 24, 48, 72];
export const HORIZON_DAYS = [7, 14, 30, 60, 90];
export const CANCEL_HOURS = [0, 2, 6, 12, 24, 48, 72];
export const BUFFER_MINUTES = [0, 5, 10, 15, 30, 45, 60];
export const CAPACITIES = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10];

export const MAX_RANGES_PER_DAY = 6;
const STEP = 15;
const LAST_MINUTE = 23 * 60 + 45;
const DEFAULT_RANGE: BookingHourRange = { start: '09:00', end: '17:00' };

export const pickDraft = (payload: BookingSettingsPayload): BookingDraft => ({ form: payload.form, locations: payload.locations, hours: payload.hours });

/** The minutes of an "HH:MM" on a 15-minute step, or null. */
export function minutesOf(time: string): number | null {
  const match = /^([01]\d|2[0-3]):([0-5]\d)(?::00)?$/.exec(time.trim());
  if (match === null) return null;
  const total = Number(match[1]) * 60 + Number(match[2]);

  return total % STEP === 0 ? total : null;
}

const format = (minutes: number) => `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;

/**
 * The range for "Add hours": two hours long, starting an hour after the latest end (or at it when there is no room),
 * never past 23:45. Null when the day is full. An empty day gets 09:00 to 17:00.
 */
export function nextFreeRange(day: BookingHourRange[]): BookingHourRange | null {
  const ends = day.map((range) => minutesOf(range.end)).filter((end): end is number => end !== null);
  if (ends.length === 0) return { ...DEFAULT_RANGE };

  const latestEnd = Math.max(...ends);
  let start = latestEnd + 60;
  if (start + STEP > LAST_MINUTE) start = latestEnd;
  if (start + STEP > LAST_MINUTE) return null;

  return { start: format(start), end: format(Math.min(start + 120, LAST_MINUTE)) };
}

export type RangeProblem = 'both' | 'order' | 'overlap';

/** What is wrong with one range of a day, or null. A range with both boxes empty is ignored, as on save. */
export function rangeProblem(day: BookingHourRange[], index: number): RangeProblem | null {
  const range = day[index];
  if (range.start.trim() === '' && range.end.trim() === '') return null;

  const start = minutesOf(range.start);
  const end = minutesOf(range.end);
  if (start === null || end === null) return 'both';
  if (start >= end) return 'order';

  const overlaps = day.some((other, at) => {
    if (at === index) return false;
    const otherStart = minutesOf(other.start);
    const otherEnd = minutesOf(other.end);

    return otherStart !== null && otherEnd !== null && otherStart < otherEnd && start < otherEnd && otherStart < end;
  });

  return overlaps ? 'overlap' : null;
}

const filled = (day: BookingHourRange[] | undefined) => (day ?? []).filter((range) => range.start.trim() !== '' || range.end.trim() !== '');

/** True when at least one range is filled in and none of them is broken. */
export function hasValidHours(hours: Record<string, BookingHourRange[]> | undefined): boolean {
  const days = Object.values(hours ?? {});

  return days.some((day) => filled(day).length > 0) && days.every((day) => day.every((_, index) => rangeProblem(day, index) === null));
}

export function hasRangeProblems(draft: BookingDraft): boolean {
  return Object.values(draft.hours).some((week) => Object.values(week).some((day) => day.some((_, index) => rangeProblem(day, index) !== null)));
}

export type SetupStatus = {
  canEnable: boolean;
  reason: 'no_location' | 'not_offered' | 'no_hours' | null;
  /** Names of the offered places that have no valid hours yet. */
  withoutHours: string[];
  steps: { places: boolean; hours: boolean; enabled: boolean };
};

/** Whether booking can be switched on, and the three setup steps, from what is in the form now. */
export function setupStatus(draft: BookingDraft): SetupStatus {
  const offered = draft.locations.filter((location) => location.offered);
  const withoutHours = offered.filter((location) => !hasValidHours(draft.hours[location.id])).map((location) => location.name);
  const places = offered.length > 0;
  const hours = places && withoutHours.length === 0;
  const reason = draft.locations.length === 0 ? 'no_location' : !places ? 'not_offered' : !hours ? 'no_hours' : null;

  return { canEnable: hours, reason, withoutHours, steps: { places, hours, enabled: draft.form.enabled } };
}

/** Quick fill: every day gets the hours of Monday, or of the first open day when Monday is closed. */
export function copyToAllDays(week: Record<string, BookingHourRange[]> | undefined): Record<string, BookingHourRange[]> | null {
  const source = WEEKDAY_ORDER.map((day) => week?.[day] ?? []).find((day) => day.length > 0);

  return source === undefined ? null : Object.fromEntries(WEEKDAY_ORDER.map((day) => [day, source.map((range) => ({ ...range }))]));
}

/** Quick fill: Monday to Friday 9:00 to 17:00, the weekend closed. */
export const weekdayPreset = (): Record<string, BookingHourRange[]> =>
  Object.fromEntries(WEEKDAY_ORDER.map((day) => [day, WORKDAYS.has(day) ? [{ ...DEFAULT_RANGE }] : []]));

function normalHours(hours: BookingHours): unknown {
  return Object.keys(hours)
    .sort()
    .map((id) => [
      id,
      WEEKDAY_ORDER.map((day) => filled(hours[id]?.[day]).map((range) => [range.start, range.end]).sort()),
    ]);
}

/** A stable text of the draft, so "dirty" is a comparison of what would be saved. Closed days and an absent day are the same. */
export function snapshot(draft: BookingDraft): string {
  const form = draft.form;

  return JSON.stringify([
    Object.keys(form)
      .sort()
      .map((key) => [key, typeof form[key as keyof BookingSettingsForm] === 'boolean' ? form[key as keyof BookingSettingsForm] : Number(form[key as keyof BookingSettingsForm])]),
    [...draft.locations].map((location) => [location.id, location.offered, Number(location.capacity)]).sort(),
    normalHours(draft.hours),
  ]);
}

/** The choices of a dropdown: `base`, and any other value that is saved or in the form now, so it is never replaced. */
export function withExtras(base: number[], ...current: number[]): number[] {
  return [...new Set([...base, ...current.filter((value) => Number.isFinite(value))])].sort((a, b) => a - b);
}

export const setLocation = (locations: BookingLocation[], id: string, patch: Partial<BookingLocation>): BookingLocation[] =>
  locations.map((location) => (location.id === id ? { ...location, ...patch } : location));

export function setDay(draft: BookingDraft, locationId: string, day: string, ranges: BookingHourRange[]): BookingDraft {
  return { ...draft, hours: { ...draft.hours, [locationId]: { ...draft.hours[locationId], [day]: ranges } } };
}

export const setWeek = (draft: BookingDraft, locationId: string, week: Record<string, BookingHourRange[]>): BookingDraft => ({ ...draft, hours: { ...draft.hours, [locationId]: week } });

/** "2026-08-01" as a local date, whatever the time zone of the browser. */
function localDate(iso: string): Date {
  const [year, month, day] = iso.split('-').map(Number);

  return new Date(year, month - 1, day);
}

const LEVANTINE_MONTHS = ['كانون الثاني', 'شباط', 'آذار', 'نيسان', 'أيار', 'حزيران', 'تموز', 'آب', 'أيلول', 'تشرين الأول', 'تشرين الثاني', 'كانون الأول'];

/** A block's date as the Filament list reads it: "Wed 4 Nov 2026"; Arabic "الأربعاء 4 تشرين الثاني 2026" (Levantine months, Western digits). */
export function blockDate(iso: string, locale: string): string {
  if (iso === '') return '';
  const date = localDate(iso);
  const day = date.getDate();
  const year = date.getFullYear();

  if (locale === 'ar') return `${new Intl.DateTimeFormat('ar', { weekday: 'long' }).format(date)} ${day} ${LEVANTINE_MONTHS[date.getMonth()]} ${year}`;

  const weekday = new Intl.DateTimeFormat('en', { weekday: 'short' }).format(date);
  const month = new Intl.DateTimeFormat('en', { month: 'short' }).format(date);

  return `${weekday} ${day} ${month} ${year}`;
}

export const blockTime = (time: string | null) => (time === null ? null : time.slice(0, 5));

export type BlockWhen = { kind: 'span'; start: Part; end: Part } | { kind: 'timed'; date: string; start: string; end: string } | { kind: 'day'; date: string } | { kind: 'range'; start: string; end: string };
type Part = { date: string; time: string };

/** How a block reads: a timed block across dates is one stretch, each end with its own time. */
export function blockWhen(block: BookingBlock, locale: string): BlockWhen {
  const startDate = blockDate(block.start_date ?? '', locale);
  const endDate = blockDate(block.end_date ?? block.start_date ?? '', locale);
  const sameDay = block.end_date === null || block.end_date === block.start_date;
  const start = blockTime(block.start_time);
  const end = blockTime(block.end_time);

  if (start !== null && end !== null && !sameDay) return { kind: 'span', start: { date: startDate, time: start }, end: { date: endDate, time: end } };
  if (start !== null && end !== null) return { kind: 'timed', date: startDate, start, end };
  if (sameDay) return { kind: 'day', date: startDate };

  return { kind: 'range', start: startDate, end: endDate };
}
