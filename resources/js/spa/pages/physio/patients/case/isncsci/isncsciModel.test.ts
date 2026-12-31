import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import {
  ISNCSCI_VERSION,
  MOTOR_LEVELS,
  REQUIRED_COUNT,
  SENSORY_LEVELS,
  calculate,
  canMark,
  fillDown,
  formFromExam,
  formSignature,
  isAllowed,
  mapColor,
  newForm,
  possibleValues,
  remaining,
  setScore,
  toExam,
  totalChange,
  withCalculatedResults,
  withMarker,
  type Binary,
  type ExamForm,
} from './isncsciModel';

const ARMS = ['C5', 'C6', 'C7', 'C8', 'T1'];

/** Both sides the same: sensory `normal` (2) to T10 and `below` under it, arms 5, legs `legs`. */
function exam({ touchBelow, pinBelow, legs, vac, dap }: { touchBelow: string; pinBelow: string; legs: string; vac: Binary; dap: Binary }): ExamForm {
  const form = newForm();
  const t10 = SENSORY_LEVELS.indexOf('T10');
  for (const side of ['right', 'left'] as const) {
    SENSORY_LEVELS.forEach((level, index) => {
      form.scores[side].light_touch[level] = index <= t10 ? '2' : touchBelow;
      form.scores[side].pin_prick[level] = index <= t10 ? '2' : pinBelow;
    });
    for (const level of MOTOR_LEVELS) form.scores[side].motor[level] = ARMS.includes(level) ? '5' : legs;
  }
  form.voluntaryAnalContraction = vac;
  form.deepAnalPressure = dap;
  return form;
}

function done(form: ExamForm) {
  const result = calculate(form);
  if (result.state !== 'done') throw new Error(`expected a result, got ${result.state}`);
  return result.results;
}

describe('ISNCSCI calculation (the isncsci package)', () => {
  it('1: complete injury at T10 is A', () => {
    const { classification, totals } = done(exam({ touchBelow: '0', pinBelow: '0', legs: '0', vac: 'No', dap: 'No' }));
    expect(classification.ASIAImpairmentScale).toBe('A');
    expect(classification.neurologicalLevelOfInjury).toBe('T10');
    expect(classification.injuryComplete).toBe('C');
    expect(totals.upperExtremity).toBe('50');
    expect(totals.lowerExtremity).toBe('0');
    expect(totals.lightTouch).toBe('68');
    expect(totals.pinPrick).toBe('68');
  });

  it('2: sensory sparing with deep anal pressure is B', () => {
    const { classification, totals } = done(exam({ touchBelow: '1', pinBelow: '0', legs: '0', vac: 'No', dap: 'Yes' }));
    expect(classification.ASIAImpairmentScale).toBe('B');
    expect(classification.neurologicalLevelOfInjury).toBe('T10');
    expect(classification.injuryComplete).toBe('I');
    expect(totals.lowerExtremity).toBe('0');
    expect(totals.lightTouch).toBe('90');
    expect(totals.pinPrick).toBe('68');
  });

  it('3: legs at 2 with anal contraction is C', () => {
    const { classification, totals } = done(exam({ touchBelow: '1', pinBelow: '1', legs: '2', vac: 'Yes', dap: 'Yes' }));
    expect(classification.ASIAImpairmentScale).toBe('C');
    expect(classification.neurologicalLevelOfInjury).toBe('T10');
    expect(classification.injuryComplete).toBe('I');
    expect(totals.lowerExtremity).toBe('20');
    expect(totals.lightTouch).toBe('90');
    expect(totals.pinPrick).toBe('90');
  });

  it('4: legs at 3 is D', () => {
    const { classification, totals } = done(exam({ touchBelow: '1', pinBelow: '1', legs: '3', vac: 'Yes', dap: 'Yes' }));
    expect(classification.ASIAImpairmentScale).toBe('D');
    expect(classification.neurologicalLevelOfInjury).toBe('T10');
    expect(classification.injuryComplete).toBe('I');
    expect(totals.lowerExtremity).toBe('30');
  });

  it('5: everything normal is E, INT, with every total at its maximum', () => {
    const { classification, totals } = done(exam({ touchBelow: '2', pinBelow: '2', legs: '5', vac: 'Yes', dap: 'Yes' }));
    expect(classification.ASIAImpairmentScale).toBe('E');
    expect(classification.neurologicalLevelOfInjury).toBe('INT');
    expect(classification.injuryComplete).toBe('I');
    expect(totals.upperExtremity).toBe('50');
    expect(totals.lowerExtremity).toBe('50');
    expect(totals.lightTouch).toBe('112');
    expect(totals.pinPrick).toBe('112');
  });

  it('6: NT anal tests leave several possible grades', () => {
    const { classification } = done(exam({ touchBelow: '0', pinBelow: '0', legs: '0', vac: 'NT', dap: 'NT' }));
    expect(classification.ASIAImpairmentScale).toBe('A,B,C');
    expect(classification.injuryComplete).toBe('C,I');
    expect(possibleValues(classification.ASIAImpairmentScale)).toEqual(['A', 'B', 'C']);
  });

  it('7: one empty score: no calculation, no crash, 1 remaining', () => {
    const form = exam({ touchBelow: '0', pinBelow: '0', legs: '0', vac: 'No', dap: 'No' });
    form.scores.left.pin_prick.S3 = '';
    delete form.scores.left.pin_prick.S3;
    expect(remaining(form)).toBe(1);
    expect(toExam(form)).toBeNull();
    expect(calculate(form)).toEqual({ state: 'incomplete', remaining: 1 });
  });

  it('keeps right and left apart', () => {
    const form = exam({ touchBelow: '0', pinBelow: '0', legs: '0', vac: 'No', dap: 'No' });
    form.scores.right.motor.L2 = '4';
    const { totals } = done(form);
    expect(totals.right.lowerExtremity).toBe('4');
    expect(totals.left.lowerExtremity).toBe('0');
    expect(toExam(form)?.right.motor.L2).toBe('4');
    expect(toExam(form)?.left.motor.L2).toBe('0');
  });

  it('sends the lowest non-key muscle only when one is chosen', () => {
    const form = exam({ touchBelow: '0', pinBelow: '0', legs: '0', vac: 'No', dap: 'No' });
    expect(toExam(form)?.right).not.toHaveProperty('lowestNonKeyMuscleWithMotorFunction');
    form.rightLowestNonKeyMuscle = 'L3';
    expect(toExam(form)?.right.lowestNonKeyMuscleWithMotorFunction).toBe('L3');
  });

  it('runs on the version the results record', () => {
    const pkg = JSON.parse(readFileSync(resolve(process.cwd(), 'node_modules/isncsci/package.json'), 'utf8')) as { version: string };
    expect(ISNCSCI_VERSION).toBe(pkg.version);
  });
});

describe('ISNCSCI entry rules', () => {
  it('starts with nothing entered', () => {
    expect(remaining(newForm())).toBe(REQUIRED_COUNT);
    expect(REQUIRED_COUNT).toBe(134);
  });

  it('allows the documented values only, and no marker on a normal score', () => {
    expect(isAllowed('light_touch', '2')).toBe(true);
    expect(isAllowed('light_touch', '3')).toBe(false);
    expect(isAllowed('light_touch', '1*')).toBe(true);
    expect(isAllowed('light_touch', 'NT**')).toBe(true);
    expect(isAllowed('light_touch', '2*')).toBe(false);
    expect(isAllowed('motor', '5')).toBe(true);
    expect(isAllowed('motor', '5**')).toBe(false);
    expect(isAllowed('motor', '4**')).toBe(true);
    expect(canMark('motor', '5')).toBe(false);
    expect(canMark('light_touch', '')).toBe(false);
    expect(withMarker('light_touch', '1', '*')).toBe('1*');
    expect(withMarker('light_touch', '1*', '**')).toBe('1**');
    expect(withMarker('light_touch', '2', '*')).toBe('2');
  });

  it('fills downward into empty cells only', () => {
    let scores = newForm().scores;
    scores = setScore(scores, 'right', 'light_touch', 'T12', '0');
    scores = setScore(scores, 'right', 'light_touch', 'S1', '1');
    scores = fillDown(scores, 'right', 'light_touch', 'T12');
    expect(scores.right.light_touch.L1).toBe('0');
    expect(scores.right.light_touch.L5).toBe('0');
    expect(scores.right.light_touch.S1).toBe('1');
    expect(scores.right.light_touch.S4_5).toBe('0');
    expect(scores.right.light_touch.T11).toBeUndefined();
    expect(scores.left.light_touch.L1).toBeUndefined();
  });

  it('colours the map the way the component reads it', () => {
    expect(mapColor('1', '2')).toBe('1-2');
    expect(mapColor('2', '1')).toBe('1-2');
    expect(mapColor('', '')).toBe('-');
    expect(mapColor('NT', '0')).toBe('-0');
    expect(mapColor('1**', '0*')).toBe('0-2');
  });

  it('shows no change when a total is not a number', () => {
    expect(totalChange('68', '90')).toBe(22);
    expect(totalChange('ND', '90')).toBeNull();
    expect(totalChange('50', '50,48')).toBeNull();
  });

  it('round-trips a saved exam and tells edits apart', () => {
    const saved = {
      comments: null,
      scores: { right: { motor: { C5: '5' }, light_touch: {}, pin_prick: {} }, left: { motor: {}, light_touch: { C2: '2' }, pin_prick: {} } },
      voluntary_anal_contraction: 'Yes',
      deep_anal_pressure: null,
      right_lowest_non_key_muscle: 'C6',
      left_lowest_non_key_muscle: null,
    };
    const form = formFromExam(saved);
    expect(form.scores.right.motor.C5).toBe('5');
    expect(form.voluntaryAnalContraction).toBe('Yes');
    expect(form.deepAnalPressure).toBe('');
    const same = formFromExam(saved);
    expect(formSignature(form)).toBe(formSignature(same));
    same.scores.left.light_touch.C3 = '1';
    expect(formSignature(form)).not.toBe(formSignature(same));
  });
});

describe('withCalculatedResults', () => {
  const stored = (form: ExamForm, status: string, results: ReturnType<typeof done> | null) => ({
    status,
    comments: null,
    scores: form.scores,
    voluntary_anal_contraction: form.voluntaryAnalContraction,
    deep_anal_pressure: form.deepAnalPressure,
    right_lowest_non_key_muscle: null,
    left_lowest_non_key_muscle: null,
    results,
  });
  const gradeC = () => exam({ touchBelow: '1', pinBelow: '1', legs: '2', vac: 'Yes', dap: 'Yes' });
  const gradeE = done(exam({ touchBelow: '2', pinBelow: '2', legs: '5', vac: 'Yes', dap: 'Yes' }));

  it('replaces a stored copy that does not match the scores with what they calculate to', () => {
    const results = withCalculatedResults(stored(gradeC(), 'completed', gradeE)).results;
    expect(results?.classification.ASIAImpairmentScale).toBe('C');
    expect(results?.totals.lowerExtremity).toBe('20');
    expect(results).toEqual(done(gradeC()));
  });

  it('gives a draft no results, whatever was stored', () => {
    expect(withCalculatedResults(stored(gradeC(), 'draft', gradeE)).results).toBeNull();
  });

  it('gives no results when the stored scores do not calculate, rather than the stored copy', () => {
    const form = gradeC();
    delete form.scores.left.pin_prick.S3;
    expect(withCalculatedResults(stored(form, 'completed', gradeE)).results).toBeNull();
  });

  it('keeps the rest of the exam as it is', () => {
    const record = { ...stored(gradeC(), 'completed', null), id: 'e1' };
    expect(withCalculatedResults(record)).toMatchObject({ id: 'e1', status: 'completed', scores: record.scores });
  });
});
