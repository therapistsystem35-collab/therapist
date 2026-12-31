import { ISNCSCI } from 'isncsci';
import type { Exam } from 'isncsci';

/**
 * The ISNCSCI exam as the tab edits it, and the bridge to the isncsci package, which does every total and the
 * classification: nothing here re-implements its rules. Scores are strings exactly as the package takes them; an
 * empty string is "not entered" and is never turned into 0 or NT.
 */

/** The isncsci package version the results come from (a test checks it against node_modules). */
export const ISNCSCI_VERSION = '2.0.6';

export const SIDES = ['right', 'left'] as const;
export type Side = (typeof SIDES)[number];

export const SENSORY_LEVELS = [
  'C2', 'C3', 'C4', 'C5', 'C6', 'C7', 'C8',
  'T1', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'T8', 'T9', 'T10', 'T11', 'T12',
  'L1', 'L2', 'L3', 'L4', 'L5', 'S1', 'S2', 'S3', 'S4_5',
] as const;
export type SensoryLevel = (typeof SENSORY_LEVELS)[number];

export const MOTOR_LEVELS = ['C5', 'C6', 'C7', 'C8', 'T1', 'L2', 'L3', 'L4', 'L5', 'S1'] as const;
export type MotorLevel = (typeof MOTOR_LEVELS)[number];

/** The key muscle of each motor level: a translation key under physio.case_isncsci. */
export const MOTOR_MUSCLES: Record<MotorLevel, string> = {
  C5: 'muscle_c5',
  C6: 'muscle_c6',
  C7: 'muscle_c7',
  C8: 'muscle_c8',
  T1: 'muscle_t1',
  L2: 'muscle_l2',
  L3: 'muscle_l3',
  L4: 'muscle_l4',
  L5: 'muscle_l5',
  S1: 'muscle_s1',
};

export type Kind = 'motor' | 'light_touch' | 'pin_prick';
export const KINDS: readonly Kind[] = ['motor', 'light_touch', 'pin_prick'];

export const SENSORY_GRADES = ['0', '1', '2'] as const;
export const MOTOR_GRADES = ['0', '1', '2', '3', '4', '5'] as const;
export const BINARY = ['Yes', 'No', 'NT'] as const;
export type Binary = (typeof BINARY)[number];

/** `*` consider not normal for classification; `**` consider normal. */
export type Marker = '' | '*' | '**';

export type SideScores = Record<Kind, Record<string, string>>;
export type Scores = Record<Side, SideScores>;

/** What the user edits; the exam date and examiner are set by the server when the exam is created. */
export interface ExamForm {
  comments: string;
  scores: Scores;
  voluntaryAnalContraction: '' | Binary;
  deepAnalPressure: '' | Binary;
  rightLowestNonKeyMuscle: '' | MotorLevel;
  leftLowestNonKeyMuscle: '' | MotorLevel;
}

export const emptyScores = (): Scores => ({
  right: { motor: {}, light_touch: {}, pin_prick: {} },
  left: { motor: {}, light_touch: {}, pin_prick: {} },
});

export const levelsOf = (kind: Kind): readonly string[] => (kind === 'motor' ? MOTOR_LEVELS : SENSORY_LEVELS);
export const gradesOf = (kind: Kind): readonly string[] => (kind === 'motor' ? MOTOR_GRADES : SENSORY_GRADES);
const normalOf = (kind: Kind): string => (kind === 'motor' ? '5' : '2');

/** "S4_5" reads "S4-5" on screen; the data keeps S4_5. */
export const levelLabel = (level: string): string => (level === 'S4_5' ? 'S4-5' : level);

export function splitMarker(value: string): { base: string; marker: Marker } {
  if (value.endsWith('**')) return { base: value.slice(0, -2), marker: '**' };
  if (value.endsWith('*')) return { base: value.slice(0, -1), marker: '*' };
  return { base: value, marker: '' };
}

/** Whether a value may be stored for this kind of score ('' = not entered is allowed). */
export function isAllowed(kind: Kind, value: string): boolean {
  if (value === '') return true;
  const { base, marker } = splitMarker(value);
  const known = base === 'NT' || gradesOf(kind).includes(base);
  if (!known) return false;
  return marker === '' || base !== normalOf(kind);
}

/** A marker fits any entered score that is abnormal or NT; never a normal one (sensory 2, motor 5). */
export const canMark = (kind: Kind, value: string): boolean => {
  const { base } = splitMarker(value);
  return base !== '' && base !== normalOf(kind);
};

/** Puts `base` in a cell, keeping the cell's marker when it still fits. */
export function withBase(kind: Kind, current: string, base: string): string {
  const { marker } = splitMarker(current);
  const next = base + marker;
  return marker !== '' && isAllowed(kind, next) ? next : base;
}

export function withMarker(kind: Kind, value: string, marker: Marker): string {
  const { base } = splitMarker(value);
  return marker !== '' && canMark(kind, base) ? base + marker : base;
}

export function setScore(scores: Scores, side: Side, kind: Kind, level: string, value: string): Scores {
  const column = { ...scores[side][kind] };
  if (value === '') delete column[level];
  else column[level] = value;
  return { ...scores, [side]: { ...scores[side], [kind]: column } };
}

/** Copies the cell's score to the EMPTY cells below it in the same column; entered cells are kept. */
export function fillDown(scores: Scores, side: Side, kind: Kind, level: string): Scores {
  const value = scores[side][kind][level] ?? '';
  if (value === '') return scores;
  const levels = levelsOf(kind);
  const column = { ...scores[side][kind] };
  for (const below of levels.slice(levels.indexOf(level) + 1)) {
    if ((column[below] ?? '') === '') column[below] = value;
  }
  return { ...scores, [side]: { ...scores[side], [kind]: column } };
}

/** Every required entry: per side 28 light touch, 28 pin prick and 10 motor, plus the two anal observations. */
export const REQUIRED_COUNT = 2 * (2 * SENSORY_LEVELS.length + MOTOR_LEVELS.length) + 2;

export function remaining(form: ExamForm): number {
  let entered = 0;
  for (const side of SIDES) {
    for (const kind of KINDS) {
      entered += levelsOf(kind).filter((level) => (form.scores[side][kind][level] ?? '') !== '').length;
    }
  }
  if (form.voluntaryAnalContraction !== '') entered += 1;
  if (form.deepAnalPressure !== '') entered += 1;
  return REQUIRED_COUNT - entered;
}

/** The package's exam input, or null while anything required is empty. */
export function toExam(form: ExamForm): Exam | null {
  if (remaining(form) > 0 || form.voluntaryAnalContraction === '' || form.deepAnalPressure === '') return null;
  const side = (name: Side, lowest: '' | MotorLevel) => {
    const scores = form.scores[name];
    const pick = (kind: Kind) => Object.fromEntries(levelsOf(kind).map((level) => [level, scores[kind][level]]));
    return {
      motor: pick('motor'),
      lightTouch: pick('light_touch'),
      pinPrick: pick('pin_prick'),
      ...(lowest === '' ? {} : { lowestNonKeyMuscleWithMotorFunction: lowest }),
    } as unknown as Exam['right']; // every level is filled: remaining() is 0 here
  };
  return {
    voluntaryAnalContraction: form.voluntaryAnalContraction,
    deepAnalPressure: form.deepAnalPressure,
    right: side('right', form.rightLowestNonKeyMuscle),
    left: side('left', form.leftLowestNonKeyMuscle),
  };
}

export interface IsncsciResults {
  classification: {
    ASIAImpairmentScale: string;
    neurologicalLevelOfInjury: string;
    injuryComplete: string;
    neurologicalLevels: { sensoryRight: string; sensoryLeft: string; motorRight: string; motorLeft: string };
    zoneOfPartialPreservations: { sensoryRight: string; sensoryLeft: string; motorRight: string; motorLeft: string };
  };
  totals: {
    upperExtremity: string;
    lowerExtremity: string;
    lightTouch: string;
    pinPrick: string;
    right: { upperExtremity: string; lowerExtremity: string; lightTouch: string; pinPrick: string; motor: string };
    left: { upperExtremity: string; lowerExtremity: string; lightTouch: string; pinPrick: string; motor: string };
  };
}

export type Calculation =
  | { state: 'incomplete'; remaining: number }
  | { state: 'error' }
  | { state: 'done'; results: IsncsciResults };

/** Runs the isncsci package once every required score is entered; it throws on anything missing, so it is caught. */
export function calculate(form: ExamForm): Calculation {
  const left = remaining(form);
  const exam = toExam(form);
  if (exam === null) return { state: 'incomplete', remaining: Math.max(left, 1) };
  try {
    const { classification, totals } = new ISNCSCI(exam);
    return {
      state: 'done',
      results: {
        classification: {
          ASIAImpairmentScale: String(classification.ASIAImpairmentScale),
          neurologicalLevelOfInjury: String(classification.neurologicalLevelOfInjury),
          injuryComplete: String(classification.injuryComplete),
          neurologicalLevels: { ...classification.neurologicalLevels },
          zoneOfPartialPreservations: { ...classification.zoneOfPartialPreservations },
        },
        totals: {
          upperExtremity: String(totals.upperExtremity),
          lowerExtremity: String(totals.lowerExtremity),
          lightTouch: String(totals.lightTouch),
          pinPrick: String(totals.pinPrick),
          right: { ...totals.right },
          left: { ...totals.left },
        },
      },
    };
  } catch {
    return { state: 'error' };
  }
}

/** The values of a result that can hold several ("A,B,C" with NT scores). */
export const possibleValues = (value: string): string[] => value.split(',').map((part) => part.trim()).filter((part) => part !== '');

/** The difference `to - from` of two totals; null when either is not a plain number (ND, or several values). */
export function totalChange(from: string | undefined, to: string | undefined): number | null {
  const number = (value: string | undefined) => (value !== undefined && /^\d+$/.test(value.trim()) ? Number(value) : null);
  const a = number(from);
  const b = number(to);
  return a === null || b === null ? null : b - a;
}

/** One body-map value: the light touch and pin prick scores of a level, sorted and joined (the component's format). */
export function mapScore(value: string | undefined): string {
  if (!value) return '';
  if (value.endsWith('**')) return '2';
  return value.replace(/(NT)?\**$/, '');
}

export const mapColor = (lightTouch: string | undefined, pinPrick: string | undefined): string =>
  [mapScore(lightTouch), mapScore(pinPrick)].sort().join('-');

/** The colour pairs the body map paints, in the legend's order (the same keys as the component's `--surface-*`). */
export const MAP_COLORS = ['-', '-0', '-1', '-2', '0-0', '0-1', '0-2', '1-1', '1-2', '2-2'] as const;

export function formFromExam(exam: {
  comments: string | null;
  scores: { right: SideScores; left: SideScores };
  voluntary_anal_contraction: string | null;
  deep_anal_pressure: string | null;
  right_lowest_non_key_muscle: string | null;
  left_lowest_non_key_muscle: string | null;
}): ExamForm {
  const binary = (value: string | null): '' | Binary => ((BINARY as readonly string[]).includes(value ?? '') ? (value as Binary) : '');
  const muscle = (value: string | null): '' | MotorLevel => ((MOTOR_LEVELS as readonly string[]).includes(value ?? '') ? (value as MotorLevel) : '');
  const scores = emptyScores();
  for (const side of SIDES) {
    for (const kind of KINDS) {
      scores[side][kind] = { ...(exam.scores[side]?.[kind] ?? {}) };
    }
  }
  return {
    comments: exam.comments ?? '',
    scores,
    voluntaryAnalContraction: binary(exam.voluntary_anal_contraction),
    deepAnalPressure: binary(exam.deep_anal_pressure),
    rightLowestNonKeyMuscle: muscle(exam.right_lowest_non_key_muscle),
    leftLowestNonKeyMuscle: muscle(exam.left_lowest_non_key_muscle),
  };
}

type StoredExam = Parameters<typeof formFromExam>[0] & { status: string; results: IsncsciResults | null };

/**
 * The exam with the results its stored scores calculate to, which is what every screen shows: the copy the server
 * keeps is only what the editor sent when it saved, and nothing checks it against the scores. A draft has none, and
 * scores that do not calculate show none rather than a copy that may not match them.
 */
export function withCalculatedResults<T extends StoredExam>(exam: T): T {
  if (exam.status !== 'completed') return { ...exam, results: null };
  const calculation = calculate(formFromExam(exam));
  return { ...exam, results: calculation.state === 'done' ? calculation.results : null };
}

export function newForm(): ExamForm {
  return {
    comments: '',
    scores: emptyScores(),
    voluntaryAnalContraction: '',
    deepAnalPressure: '',
    rightLowestNonKeyMuscle: '',
    leftLowestNonKeyMuscle: '',
  };
}

/** A stable text of the form (keys sorted at every depth), to tell unsaved edits apart. */
export function formSignature(form: ExamForm): string {
  const canonical = (value: unknown): unknown => {
    if (value === null || typeof value !== 'object') return value;
    const record = value as Record<string, unknown>;
    return Object.fromEntries(Object.keys(record).sort().map((key) => [key, canonical(record[key])]));
  };
  return JSON.stringify(canonical(form));
}
