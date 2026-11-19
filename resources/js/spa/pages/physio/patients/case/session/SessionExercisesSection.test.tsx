// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, invalid, type Handler } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, press, textOf, typeInto, waitFor, waitForGone } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { CaseSessionPanel } from './CaseSessionPanel';
import { BASE, caseDetail, exercise, library, session } from './testing';

async function open(routes: Record<string, Handler> = {}, caseClosed = false) {
  const page = await renderPage(
    <CaseSessionPanel patientId="p1" caseId="c1" sessionId="s1" caseClosed={caseClosed} onDeleted={() => undefined} onChanged={() => undefined} />,
    {
      path: '/physio-dashboard/patients/case',
      routes: {
        [`GET ${BASE}`]: session(),
        'GET /physio/patients/p1/cases/c1': caseDetail,
        'GET /physio/exercises': library(['Squat', 'Step up']),
        ...routes,
      },
    },
  );
  await waitFor(() => hasText(page.root, 'Exercise assignments for this patient'), 'the exercises');
  return page;
}

const many = (count: number) => session({ exercises: Array.from({ length: count }, (_, index) => exercise(`x${index + 1}`, `Move ${index + 1}`)), exercises_without_dose: 0 });

describe('Session exercises', () => {
  it('lists each exercise with its dose, frequency and body area', async () => {
    const page = await open();
    const table = byRole(page.root, 'table', 'Exercises')!;

    expect(Array.from(table.querySelectorAll('th')).map(textOf)).toEqual(['#', 'Exercise', 'Sets', 'Reps', 'Weight', 'Duration', 'Notes', 'Actions']);
    expect(hasText(table, 'Squat')).toBe(true);
    expect(hasText(table, 'Knee')).toBe(true);
    expect(hasText(table, '5 kg')).toBe(true);
    expect(hasText(table, '60 sec')).toBe(true);
    expect(hasText(table, '2 times a day, 5 days a week · Left side')).toBe(true);
    expect(hasText(page.root, '2 exercises')).toBe(true);
  });

  it('shows the empty state when there are no exercises', async () => {
    const page = await open({ [`GET ${BASE}`]: session({ exercises: [], exercises_without_dose: 0 }) });

    expect(hasText(page.root, 'No exercises yet')).toBe(true);
    expect(hasText(page.root, 'Add an exercise to this session to track sets, reps, and notes.')).toBe(true);
    expect(byRole(page.root, 'button', 'Download PDF')).toBeNull();
    expect(byRole(page.root, 'button', 'Add Exercise')).not.toBeNull();
    expect(byRole(page.root, 'button', 'Create exercise')).not.toBeNull();
  });

  it('pages the rows 10, 25 or 50 at a time', async () => {
    const page = await open({ [`GET ${BASE}`]: many(12) });

    expect(hasText(page.root, 'Move 10')).toBe(true);
    expect(hasText(page.root, 'Move 11')).toBe(false);
    expect(hasText(page.root, 'Showing 1–10 of 12 exercises')).toBe(true);

    await press(byRole(page.root, 'button', '2'));
    expect(hasText(page.root, 'Move 11')).toBe(true);
    expect(hasText(page.root, 'Move 1 ')).toBe(false);
    expect(hasText(page.root, 'Showing 11–12 of 12 exercises')).toBe(true);

    await choose(byLabel(page.root, 'Rows'), '25');
    expect(hasText(page.root, 'Move 1')).toBe(true);
    expect(hasText(page.root, 'Move 12')).toBe(true);
    expect(allByRole(byLabel(page.root, 'Rows')!, 'option').map(textOf)).toEqual(['10', '25', '50']);
  });

  it('edits the dose of a row inline and saves it', async () => {
    const page = await open({ [`PUT ${BASE}/exercises/x1`]: { data: { updated: true } } });

    await press(byRole(page.root, 'button', 'Edit: Squat'));
    const sets = await waitFor(() => byLabel(page.root, 'Sets'), 'the sets field');
    expect((sets as HTMLInputElement).value).toBe('3');
    await typeInto(sets, '4');
    await typeInto(byLabel(page.root, 'Times per day'), '3');
    await choose(byLabel(page.root, 'Side'), 'both');
    await press(byRole(page.root, 'button', 'Save'));

    await waitFor(() => page.api.last(`PUT ${BASE}/exercises/x1`), 'the save');
    const body = bodyOf<Record<string, unknown>>(page.api.last(`PUT ${BASE}/exercises/x1`));
    expect(body).toMatchObject({ exerciseForm_sets: 4, exerciseForm_reps: 12, exerciseForm_weight: 5, exerciseForm_duration_seconds: 60, exerciseForm_times_per_day: 3, exerciseForm_days_per_week: 5, exerciseForm_side: 'both', exerciseForm_equipment: 'Band', exerciseForm_notes: 'Slow tempo' });
    expect(body).not.toHaveProperty('exerciseForm_exercise_id');
    await waitForGone(() => byRole(page.root, 'button', 'Save'));
  });

  it('shows a row error and cancels an edit', async () => {
    const page = await open({ [`PUT ${BASE}/exercises/x1`]: invalid({ exerciseForm_sets: ['The sets must not be greater than 20.'] }) });

    await press(byRole(page.root, 'button', 'Edit: Squat'));
    await typeInto(await waitFor(() => byLabel(page.root, 'Sets')), '99');
    await press(byRole(page.root, 'button', 'Save'));
    await waitFor(() => hasText(page.root, 'The sets must not be greater than 20.'), 'the error');

    await press(byRole(page.root, 'button', 'Cancel'));
    expect(byRole(page.root, 'button', 'Save')).toBeNull();
  });

  it('asks before removing an exercise, then removes it', async () => {
    const page = await open({ [`DELETE ${BASE}/exercises/x1`]: { data: { deleted: true } } });

    await press(byRole(page.root, 'button', 'Remove: Squat'));
    expect(hasText(page.root, 'Remove Squat from this session?')).toBe(true);
    await press(byRole(page.root, 'button', 'Cancel'));
    expect(page.api.calls(`DELETE ${BASE}/exercises/x1`)).toHaveLength(0);

    await press(byRole(page.root, 'button', 'Remove: Squat'));
    await press(byRole(page.root, 'button', 'Remove'));
    await waitFor(() => page.api.last(`DELETE ${BASE}/exercises/x1`), 'the delete');
  });

  it('hides the row actions when the case is closed', async () => {
    const page = await open({}, true);

    expect(byRole(page.root, 'button', 'Edit: Squat')).toBeNull();
    expect(byRole(page.root, 'button', 'Remove: Squat')).toBeNull();
  });

  it('asks before downloading a program with exercises that have no dose', async () => {
    const page = await open({ 'POST /physio-dashboard/exports/exercise-program': { status: 'queued' } });

    await press(byRole(page.root, 'button', 'Download PDF'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog', 'Download exercise program'), 'the confirm');
    expect(dialog.textContent).toContain('1 exercise has no dose.');
    expect(page.api.calls('POST /physio-dashboard/exports/exercise-program')).toHaveLength(0);

    await press(byRole(dialog, 'button', 'Download anyway'));
    await waitFor(() => page.api.last('POST /physio-dashboard/exports/exercise-program'), 'the export');
    expect(bodyOf(page.api.last('POST /physio-dashboard/exports/exercise-program'))).toEqual({ patient_id: 'p1', case_id: 'c1', session_id: 's1' });
  });

  it('downloads at once when every exercise has a dose', async () => {
    const page = await open({ [`GET ${BASE}`]: session({ exercises_without_dose: 0 }), 'POST /physio-dashboard/exports/exercise-program': { status: 'queued' } });

    await press(byRole(page.root, 'button', 'Download PDF'));

    await waitFor(() => page.api.last('POST /physio-dashboard/exports/exercise-program'), 'the export');
    expect(byRole(page.root, 'alertdialog')).toBeNull();
  });

  it('adds an exercise from the library with its dose', async () => {
    const page = await open({ [`POST ${BASE}/exercises`]: { data: { id: 'x9' } } });

    await press(byRole(page.root, 'button', 'Add Exercise'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Add exercise'), 'the modal');
    expect(hasText(dialog, 'Assign an exercise to this session.')).toBe(true);
    expect(hasText(dialog, 'Exercise details')).toBe(true);

    await press(byRole(dialog, 'combobox', '— Select exercise —'));
    await press(await waitFor(() => byRole(page.root, 'option', /Step up/), 'the option'));
    await typeInto(byLabel(dialog, 'Sets'), '3');
    await typeInto(byLabel(dialog, 'Weight (kg)'), '7.5');
    await choose(byLabel(dialog, 'Side'), 'right');
    await press(byRole(dialog, 'button', 'Add exercise'));

    await waitFor(() => page.api.last(`POST ${BASE}/exercises`), 'the save');
    expect(bodyOf(page.api.last(`POST ${BASE}/exercises`))).toMatchObject({ exerciseForm_exercise_id: 'lib2', exerciseForm_sets: 3, exerciseForm_weight: 7.5, exerciseForm_side: 'right', exerciseForm_reps: null });
  });

  it('opens the exercise library form from "Create exercise"', async () => {
    const page = await open();
    await waitFor(() => !(byRole(page.root, 'button', 'Create exercise') as HTMLButtonElement).disabled, 'the library');

    await press(byRole(page.root, 'button', 'Create exercise'));

    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Create exercise'), 'the modal');
    expect(hasText(dialog, 'Create and organize exercises for your therapist library.')).toBe(true);
  });
});
