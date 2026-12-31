// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { bodyOf } from '@/test/api';
import { byRole, hasText, key, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { CaseIsncsciTab } from './CaseIsncsciTab';
import { MOTOR_LEVELS, SENSORY_LEVELS, withCalculatedResults, type IsncsciResults } from './isncsciModel';

/*
 * The case ISNCSCI tab on its own: the not-a-spinal-cord-injury warning and Skip, keyboard entry, fill downward,
 * a draft save, the map picking a level, and the history with its compare.
 */

const LIST = 'GET /physio/patients/:id/cases/:case/isncsci';
const STORE = 'POST /physio/patients/:id/cases/:case/isncsci';

/** Both sides the same: sensory normal (2) to T10 and `touch` / `pin` under it, arms 5 and legs `legs`. */
function scoresOf(touch: string, pin: string, legs: string) {
  const t10 = SENSORY_LEVELS.indexOf('T10');
  const below = (index: number, value: string) => (index <= t10 ? '2' : value);
  const side = () => ({
    motor: Object.fromEntries(MOTOR_LEVELS.map((level) => [level, ['C5', 'C6', 'C7', 'C8', 'T1'].includes(level) ? '5' : legs])),
    light_touch: Object.fromEntries(SENSORY_LEVELS.map((level, index) => [level, below(index, touch)])),
    pin_prick: Object.fromEntries(SENSORY_LEVELS.map((level, index) => [level, below(index, pin)])),
  });
  return { right: side(), left: side() };
}

/** Grade C at T10 (LEMS 20, LT 90, PP 90) and grade A at T10 (LEMS 0, LT 68, PP 68). */
const GRADE_C = { scores: scoresOf('1', '1', '2'), anal: 'Yes' };
const GRADE_A = { scores: scoresOf('0', '0', '0'), anal: 'No' };

const exam = (id: string, date: string, entered: { scores: ReturnType<typeof scoresOf>; anal: string }, stored?: IsncsciResults) => {
  const record = {
    id,
    exam_date: date,
    examiner_name: 'Dr Sam',
    status: 'completed',
    scores: entered.scores,
    voluntary_anal_contraction: entered.anal,
    deep_anal_pressure: entered.anal,
    right_lowest_non_key_muscle: null,
    left_lowest_non_key_muscle: null,
    comments: null,
    results: stored ?? null,
    calculator_version: '2.0.6',
    updated_at: null,
  };
  // What the editor sends on save: the results of these scores, unless a test stores another copy.
  return stored === undefined ? withCalculatedResults(record) : record;
};

const payload = (fits: boolean, exams: unknown[] = [], closed = false) => ({
  data: { fits, closed, examiner_name: 'Dr Sam', exams, saved_id: null },
});

async function open(routes: Record<string, unknown>) {
  window.sessionStorage.clear();
  return renderPage(<CaseIsncsciTab patientId="p1" caseId="c1" caseTitle="Knee sprain" guard={(action) => action()} />, {
    path: '/physio-dashboard/patients/case',
    routes: routes as never,
  });
}

const cell = (root: ParentNode, side: string, kind: string, level: string) =>
  root.querySelector<HTMLButtonElement>(`[data-cell="${side}|${kind}|${level}"]`);

describe('CaseIsncsciTab', () => {
  it('warns on a case that is not a spinal cord injury until Skip', async () => {
    const page = await open({ [LIST]: payload(false) });
    const warning = await waitFor(() => byRole(page.root, 'alertdialog'), 'the warning');

    expect(hasText(warning, 'Knee sprain')).toBe(true);
    expect(hasText(warning, 'For spinal cord injury only')).toBe(true);

    await press(byRole(warning, 'button', 'Skip'));
    expect(byRole(page.root, 'alertdialog')).toBeNull();
    expect(window.sessionStorage.getItem('isncsci-skip:c1')).toBe('1');
    expect(byRole(page.root, 'button', 'New exam')).not.toBeNull();
    expect(hasText(page.root, 'ISNCSCI Algorithm by Praxis Spinal Cord Institute (Apache License 2.0)')).toBe(true);
  });

  it('shows no warning on a spinal cord injury case', async () => {
    const page = await open({ [LIST]: payload(true) });
    await waitFor(() => byRole(page.root, 'button', 'New exam'), 'New exam');
    expect(byRole(page.root, 'alertdialog')).toBeNull();
  });

  it('enters scores by keyboard, fills downward and saves a draft without results', async () => {
    const page = await open({ [LIST]: payload(true), [STORE]: payload(true) });
    await press(await waitFor(() => byRole(page.root, 'button', 'New exam'), 'New exam'));

    const t12 = await waitFor(() => cell(page.root, 'right', 'light_touch', 'T12'), 'the T12 cell');
    expect(t12.textContent).not.toContain('0');
    await act(async () => t12.focus());
    await key(t12, '0');
    expect(t12.textContent).toBe('0');
    // A typed score steps down the column.
    expect(document.activeElement).toBe(cell(page.root, 'right', 'light_touch', 'L1'));
    // Never on the other side.
    expect(cell(page.root, 'left', 'light_touch', 'T12')?.textContent).not.toContain('0');

    await key(cell(page.root, 'right', 'light_touch', 'L1'), 'n');
    expect(cell(page.root, 'right', 'light_touch', 'L1')?.textContent).toBe('NT');

    // A marker on an abnormal score; none on a normal one.
    await key(t12, '*');
    expect(t12.textContent).toBe('0*');
    const c2 = cell(page.root, 'right', 'light_touch', 'C2');
    await key(c2, '2');
    await key(c2, '*');
    expect(c2?.textContent).toBe('2');

    await press(t12);
    await press(byRole(page.root, 'button', 'Fill downward'));
    expect(cell(page.root, 'right', 'light_touch', 'L2')?.textContent).toBe('0*');
    expect(cell(page.root, 'right', 'light_touch', 'S4_5')?.textContent).toBe('0*');
    // An entered cell below is kept.
    expect(cell(page.root, 'right', 'light_touch', 'L1')?.textContent).toBe('NT');

    expect(hasText(page.root, 'scores remaining')).toBe(true);
    expect((byRole(page.root, 'button', 'Save as completed') as HTMLButtonElement).disabled).toBe(true);

    await press(byRole(page.root, 'button', 'Save draft'));
    await waitFor(() => page.api.calls(STORE).length > 0 || null, 'the save');
    const sent = bodyOf<{ status: string; results: unknown; scores: { right: { light_touch: Record<string, string> }; left: { light_touch: Record<string, string> } } }>(page.api.last(STORE));
    expect(sent.status).toBe('draft');
    expect(sent.results).toBeNull();
    expect(sent.scores.right.light_touch.T12).toBe('0*');
    expect(sent.scores.right.light_touch.L1).toBe('NT');
    expect(sent.scores.right.light_touch).not.toHaveProperty('T11');
    expect(sent.scores.left.light_touch).toEqual({});
  });

  it('opens a level from the body map', async () => {
    const page = await open({ [LIST]: payload(true) });
    await press(await waitFor(() => byRole(page.root, 'button', 'New exam'), 'New exam'));

    const map = await waitFor(() => page.root.querySelector('praxis-isncsci-key-points-diagram')?.shadowRoot?.querySelector('[data-level="left-t6"]') ?? null, 'the body map');
    await act(async () => {
      map.dispatchEvent(new MouseEvent('click', { bubbles: true }));
    });
    expect(document.activeElement).toBe(cell(page.root, 'left', 'light_touch', 'T6'));

    await press(byRole(page.root, 'button', "Patient's right S4-5"));
    expect(document.activeElement).toBe(cell(page.root, 'right', 'light_touch', 'S4_5'));
  });

  it('opens an exam from anywhere on its row, but Delete only asks to delete', async () => {
    const page = await open({ [LIST]: payload(true, [exam('e2', '2026-12-20', GRADE_C)]) });
    const table = await waitFor(() => byRole(page.root, 'table', 'Exams'), 'the history');
    // A grade of C stays the letter: "Complete" is only for the completeness result.
    expect(hasText(table, /Complete(?!d)/)).toBe(false);

    await press(byRole(table, 'button', /^Delete the exam of/));
    const confirm = await waitFor(() => byRole(page.root, 'alertdialog', 'Delete this exam?') ?? byRole(page.root, 'dialog', 'Delete this exam?'), 'the confirm');
    expect(byRole(page.root, 'button', 'Back to exams')).toBeNull();
    await press(byRole(confirm, 'button', 'Cancel'));

    const row = table.querySelector('tr[data-opens]');
    await press(row?.querySelector('td'));
    await waitFor(() => byRole(page.root, 'button', 'Back to exams'), 'the exam');
  });

  it('lists exams newest first and compares two of them', async () => {
    const page = await open({ [LIST]: payload(false, [exam('e2', '2026-12-20', GRADE_C), exam('e1', '2026-11-01', GRADE_A)]) });
    await waitFor(() => byRole(page.root, 'table', 'Exams'), 'the history');
    // An exam already recorded: no warning.
    expect(byRole(page.root, 'alertdialog')).toBeNull();

    const compare = await waitFor(() => byRole(page.root, 'table') && page.root.querySelectorAll('table')[1] ? page.root.querySelectorAll('table')[1] : null, 'the comparison');
    // A to C: LEMS 0 → 20, light touch and pin prick 68 → 90.
    expect(hasText(compare, '+20')).toBe(true);
    expect(hasText(compare, '+22')).toBe(true);
    expect(page.api.unmatched).toEqual([]);
  });

  it('shows what the stored scores calculate to, not a stored result that does not match them', async () => {
    const stored = withCalculatedResults(exam('x', '2026-01-01', { scores: scoresOf('2', '2', '5'), anal: 'Yes' })).results ?? undefined;
    expect(stored?.classification.ASIAImpairmentScale).toBe('E');

    const page = await open({ [LIST]: payload(true, [exam('e2', '2026-12-20', GRADE_C, stored)]) });
    const table = await waitFor(() => byRole(page.root, 'table', 'Exams'), 'the history');

    expect(hasText(table, 'UEMS 50 / 50 · LEMS 20 / 50 · LT 90 / 112 · PP 90 / 112')).toBe(true);
    expect(hasText(table, 'LEMS 50 / 50')).toBe(false);
  });
});

vi.setConfig({ testTimeout: 30_000 });
