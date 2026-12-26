// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, invalid, reply, type Handler } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, key, press, textOf, typeInto, waitFor, waitForGone } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { CaseUnsavedProvider, useCaseHasUnsaved } from '../caseUnsaved';
import { CaseSessionPanel } from './CaseSessionPanel';
import { BASE, caseDetail, exercise, library, session } from './testing';

function Dirty() {
  return <output aria-label="dirty">{useCaseHasUnsaved() ? 'dirty' : 'clean'}</output>;
}

async function open(routes: Record<string, Handler> = {}, caseClosed = false) {
  const page = await renderPage(
    <CaseUnsavedProvider>
      <CaseSessionPanel patientId="p1" caseId="c1" sessionId="s1" caseClosed={caseClosed} onDeleted={() => undefined} onChanged={() => undefined} />
      <Dirty />
    </CaseUnsavedProvider>,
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
  const card = await waitFor(() => byRole(page.root, 'region', 'Exercises'), 'the exercises');
  return { page, card };
}

const many = (count: number) => session({ exercises: Array.from({ length: count }, (_, index) => exercise(`x${index + 1}`, `Move ${index + 1}`)), exercises_without_dose: 0 });
const cells = (row: Element) => Array.from(row.querySelectorAll('td')).map(textOf);
const dirty = (root: HTMLElement) => root.querySelector('output')?.textContent;

describe('Session exercises', () => {
  it('lists each exercise with its dose, and the frequency and body area under the name', async () => {
    const { card } = await open();
    const table = byRole(card, 'table', 'Exercises')!;

    expect(Array.from(table.querySelectorAll('th')).map(textOf)).toEqual(['#', 'Exercise', 'Sets', 'Reps', 'Weight', 'Duration', 'Notes', 'Actions']);
    const squat = allByRole(table, 'row')[1];
    // The name cell also carries Duration, Weight and Notes, shown there only while a narrow table hides their columns.
    expect(cells(squat).slice(0, 7)).toEqual(['1', 'SquatKneeHomework2 times a day, 5 days a week · Left sideDuration 60 secWeight 5 kgNotes Slow tempo', '3', '12', '5 kg', '60 sec', 'Slow tempo']);
  });

  it('leaves the cells of a dose that was not set blank, not dashed', async () => {
    const { card } = await open();
    const table = byRole(card, 'table', 'Exercises')!;
    const lunge = allByRole(table, 'row')[2];

    expect(cells(lunge).slice(0, 7)).toEqual(['2', 'LungeKneeHomework', '', '', '', '', '']);
    expect(hasText(table, '—')).toBe(false);
  });

  it('puts Add exercise and Download PDF on the title row, with Create exercise inside the add flow', async () => {
    const { card } = await open();

    expect(byRole(card, 'button', 'Add exercise')).not.toBeNull();
    expect(byRole(card, 'button', 'Create exercise')).toBeNull();
    expect(byRole(card, 'button', 'Download PDF')).not.toBeNull();
  });

  it('shows one line when there are no exercises, without Download PDF', async () => {
    const { page, card } = await open({ [`GET ${BASE}`]: session({ exercises: [], exercises_without_dose: 0 }) });

    expect(hasText(card, 'No exercises yet')).toBe(true);
    expect(byRole(card, 'table')).toBeNull();
    expect(byRole(page.root, 'button', 'Download PDF')).toBeNull();
    expect(byRole(page.root, 'button', 'Add exercise')).not.toBeNull();
    expect(byRole(page.root, 'button', 'Create exercise')).toBeNull();
  });

  it('hides the pager and the rows select with 10 rows or fewer', async () => {
    for (const data of [session(), many(10)]) {
      const { page, card } = await open({ [`GET ${BASE}`]: data });

      expect(hasText(card, 'Showing')).toBe(false);
      expect(byLabel(card, 'Rows')).toBeNull();
      expect(byRole(card, 'navigation')).toBeNull();
      page.unmount();
    }
  });

  it('pages more than 10 rows, 10, 25 or 50 at a time', async () => {
    const { page } = await open({ [`GET ${BASE}`]: many(12) });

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

  it('edits the dose of a row inline, reports it unsaved, and saves it', async () => {
    const { page } = await open({ [`PUT ${BASE}/exercises/x1`]: { data: { updated: true } } });

    await press(byRole(page.root, 'button', 'Edit Squat'));
    const sets = await waitFor(() => byLabel(page.root, 'Sets'), 'the sets field');
    expect((sets as HTMLInputElement).value).toBe('3');
    expect(dirty(page.root)).toBe('clean');
    await typeInto(sets, '4');
    expect(dirty(page.root)).toBe('dirty');
    await typeInto(byLabel(page.root, 'Times per day'), '3');
    await choose(byLabel(page.root, 'Side'), 'both');
    await press(byRole(page.root, 'button', 'Save'));

    await waitFor(() => page.api.last(`PUT ${BASE}/exercises/x1`), 'the save');
    const body = bodyOf<Record<string, unknown>>(page.api.last(`PUT ${BASE}/exercises/x1`));
    expect(body).toMatchObject({ sets: 4, reps: 12, weight: 5, duration_seconds: 60, times_per_day: 3, days_per_week: 5, side: 'both', equipment: 'Band', notes: 'Slow tempo' });
    expect(body).not.toHaveProperty('exercise_id');
    await waitForGone(() => byRole(page.root, 'button', 'Save'));
    expect(dirty(page.root)).toBe('clean');
  });

  it('shows a row error and cancels an edit', async () => {
    const { page } = await open({ [`PUT ${BASE}/exercises/x1`]: invalid({ sets: ['The sets must not be greater than 20.'] }) });

    await press(byRole(page.root, 'button', 'Edit Squat'));
    await typeInto(await waitFor(() => byLabel(page.root, 'Sets')), '99');
    await press(byRole(page.root, 'button', 'Save'));
    await waitFor(() => hasText(page.root, 'The sets must not be greater than 20.'), 'the error');

    await press(byRole(page.root, 'button', 'Cancel'));
    expect(byRole(page.root, 'button', 'Save')).toBeNull();
    expect(dirty(page.root)).toBe('clean');
  });

  it('asks before removing an exercise, then removes it', async () => {
    const { page } = await open({ [`DELETE ${BASE}/exercises/x1`]: { data: { deleted: true } } });

    await press(byRole(page.root, 'button', 'Remove Squat'));
    expect(hasText(page.root, 'Remove Squat from this session?')).toBe(true);
    await press(byRole(page.root, 'button', 'Cancel'));
    expect(page.api.calls(`DELETE ${BASE}/exercises/x1`)).toHaveLength(0);

    await press(byRole(page.root, 'button', 'Remove Squat'));
    await press(byRole(page.root, 'button', 'Remove'));
    await waitFor(() => page.api.last(`DELETE ${BASE}/exercises/x1`), 'the delete');
  });

  it('hides Edit and Remove but keeps View when the case is closed', async () => {
    const { page } = await open({}, true);

    expect(byRole(page.root, 'button', 'View Squat')).not.toBeNull();
    expect(byRole(page.root, 'button', 'Edit Squat')).toBeNull();
    expect(byRole(page.root, 'button', 'Remove Squat')).toBeNull();
  });

  it('labels Times per day, Days per week and Side above their controls in the inline edit row', async () => {
    const { page, card } = await open();

    await press(byRole(page.root, 'button', 'Edit Squat'));
    await waitFor(() => byLabel(page.root, 'Times per day'), 'the how often fields');

    const labels = Array.from(card.querySelectorAll('span[aria-hidden="true"]')).map((node) => node.textContent);
    expect(labels).toEqual(expect.arrayContaining(['Times per day', 'Days per week', 'Side']));
    expect(byLabel(page.root, 'Days per week')).not.toBeNull();
    expect(byLabel(page.root, 'Side')).not.toBeNull();
  });

  describe('View details', () => {
    const notes = 'Keep the knee over the toes.\nBreathe out on the way up and hold the bottom position for two full seconds.';
    const library = { data: { id: 'lib-x1', name: 'Squat', desc: 'Builds quad strength.', instruction_steps: ['Lean on the wall.', 'Slide down.'], target_muscle_label: 'Quadriceps', difficulty_label: 'Easy', equipment_needed: 'Wall', video_url: 'https://videos.test/squat' } };

    it('opens a read-only dialog with the whole notes text, the dose and the library details', async () => {
      const { page } = await open({ [`GET ${BASE}`]: session({ exercises: [exercise('x1', 'Squat', { notes })], exercises_without_dose: 0 }), 'GET /physio/exercises/lib-x1': library });

      await press(byRole(page.root, 'button', 'View Squat'));
      const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Squat'), 'the details dialog');

      expect(hasText(dialog, 'Prescription')).toBe(true);
      expect(dialog.textContent).toContain(notes);
      expect(hasText(dialog, '2 times a day, 5 days a week')).toBe(true);
      await waitFor(() => hasText(dialog, 'Builds quad strength.'), 'the library details');
      const tiles = Array.from(dialog.querySelectorAll('[data-slot="case-fact-tile"]')).map((tile) => textOf(tile));
      expect(tiles).toEqual(expect.arrayContaining(['Sets3', 'Reps12', 'Weight5 kg', 'Duration60 sec', 'How often2 times a day, 5 days a week', 'SideLeft side', 'EquipmentBand']));
      expect(dialog.querySelector('[data-slot="case-highlight"]')?.textContent).toContain(notes);
      expect(allByRole(dialog, 'listitem').map((item) => item.textContent)).toEqual(['1Lean on the wall.', '2Slide down.']);
      expect(byRole(dialog, 'link', 'Watch exercise video')).not.toBeNull();
      expect(byRole(dialog, 'link', 'Open in library')?.getAttribute('href')).toContain('/physio-dashboard/exercises/details?exercise=lib-x1');

      await press(byRole(dialog, 'button', 'Close'));
      await waitForGone(() => byRole(page.root, 'dialog', 'Squat'));
    });

    it('falls back to a muted line when the library exercise cannot be loaded, keeping the dose', async () => {
      const { page } = await open({ 'GET /physio/exercises/lib-x1': reply(404, { message: 'Not found.' }) });

      await press(byRole(page.root, 'button', 'View Squat'));
      const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Squat'), 'the details dialog');

      await waitFor(() => hasText(dialog, 'Library details are not available for this exercise.'), 'the fallback');
      expect(hasText(dialog, 'Prescription')).toBe(true);
      expect(hasText(dialog, 'Slow tempo')).toBe(true);
    });

    it('says no dose was set and has no library link for a row without a library exercise', async () => {
      const bare = exercise('x2', 'Lunge', { exercise_id: null, sets: null, reps: null, weight: null, duration_seconds: null, times_per_day: null, days_per_week: null, side: null, equipment: null, notes: null });
      const { page } = await open({ [`GET ${BASE}`]: session({ exercises: [bare], exercises_without_dose: 1 }) });

      await press(byRole(page.root, 'button', 'View Lunge'));
      const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Lunge'), 'the details dialog');

      expect(hasText(dialog, 'No dose set')).toBe(true);
      expect(hasText(dialog, 'Library details are not available for this exercise.')).toBe(true);
      expect(byRole(dialog, 'link', 'Open in library')).toBeNull();
      expect(page.api.calls('GET /physio/exercises/lib-x2')).toHaveLength(0);
    });
  });

  /** Opens the Download PDF menu and picks one of its choices. */
  async function downloadFrom(root: HTMLElement, choice: string | RegExp) {
    await key(byRole(root, 'button', 'Download PDF'), 'Enter');
    await press(await waitFor(() => byRole(root, 'menuitem', choice), 'the download menu'));
  }

  it('asks before downloading a program with exercises that have no dose', async () => {
    const { page } = await open({ 'POST /physio-dashboard/exports/exercise-program': { status: 'queued' } });

    await downloadFrom(page.root, 'All exercises (2)');
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog', 'Download exercise program'), 'the confirm');
    expect(dialog.textContent).toContain('1 exercise has no dose.');
    expect(page.api.calls('POST /physio-dashboard/exports/exercise-program')).toHaveLength(0);

    await press(byRole(dialog, 'button', 'Download anyway'));
    await waitFor(() => page.api.last('POST /physio-dashboard/exports/exercise-program'), 'the export');
    expect(bodyOf(page.api.last('POST /physio-dashboard/exports/exercise-program'))).toEqual({ patient_id: 'p1', case_id: 'c1', session_id: 's1', scope: 'all' });
  });

  it('downloads at once when every exercise in the chosen set has a dose', async () => {
    const exercises = [exercise('x1', 'Squat'), exercise('x2', 'Lunge', { is_homework: false, has_dose: false })];
    const { page } = await open({ [`GET ${BASE}`]: session({ exercises }), 'POST /physio-dashboard/exports/exercise-program': { status: 'queued' } });

    // Only the in-clinic Lunge has no dose, so homework only goes straight to the export.
    await downloadFrom(page.root, 'Homework only (1)');

    await waitFor(() => page.api.last('POST /physio-dashboard/exports/exercise-program'), 'the export');
    expect(bodyOf(page.api.last('POST /physio-dashboard/exports/exercise-program'))).toEqual({ patient_id: 'p1', case_id: 'c1', session_id: 's1', scope: 'homework' });
    expect(byRole(page.root, 'alertdialog')).toBeNull();
  });

  it('offers homework only, in clinic only and all exercises, with counts, and disables an empty choice', async () => {
    const { page } = await open({ 'POST /physio-dashboard/exports/exercise-program': { status: 'queued' } });

    await key(byRole(page.root, 'button', 'Download PDF'), 'Enter');
    await waitFor(() => byRole(page.root, 'menuitem', 'Homework only (2)'), 'the download menu');

    expect(allByRole(page.root, 'menuitem').map(textOf)).toEqual(['Homework only (2)', 'In clinic only (0)', 'All exercises (2)']);
    expect(byRole(page.root, 'menuitem', 'In clinic only (0)')?.getAttribute('aria-disabled')).toBe('true');
    await press(byRole(page.root, 'menuitem', 'In clinic only (0)'));
    expect(page.api.calls('POST /physio-dashboard/exports/exercise-program')).toHaveLength(0);
  });

  it('counts only the chosen set in the no-dose question', async () => {
    const exercises = [exercise('x1', 'Squat', { is_homework: false, has_dose: false }), exercise('x2', 'Lunge', { is_homework: false, has_dose: false }), exercise('x3', 'Bridge', { has_dose: false })];
    const { page } = await open({ [`GET ${BASE}`]: session({ exercises }), 'POST /physio-dashboard/exports/exercise-program': { status: 'queued' } });

    await downloadFrom(page.root, 'In clinic only (2)');
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog', 'Download exercise program'), 'the confirm');
    expect(dialog.textContent).toContain('2 exercises have no dose.');

    await press(byRole(dialog, 'button', 'Download anyway'));
    await waitFor(() => page.api.last('POST /physio-dashboard/exports/exercise-program'), 'the export');
    expect(bodyOf(page.api.last('POST /physio-dashboard/exports/exercise-program'))).toMatchObject({ scope: 'clinic' });
  });

  it('marks each row Homework or In clinic, and says so in the details', async () => {
    const exercises = [exercise('x1', 'Squat'), exercise('x2', 'Lunge', { is_homework: false })];
    const { card, page } = await open({ [`GET ${BASE}`]: session({ exercises }) });
    const rows = allByRole(byRole(card, 'table', 'Exercises')!, 'row');

    expect(hasText(rows[1], 'Homework')).toBe(true);
    expect(hasText(rows[2], 'In clinic')).toBe(true);
    expect(hasText(rows[2], 'Homework')).toBe(false);

    await press(byRole(page.root, 'button', 'View Lunge'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Lunge'), 'the details dialog');
    expect(hasText(dialog, 'In clinic')).toBe(true);
  });

  it('turns homework off for a row inline, reports it unsaved, and saves it', async () => {
    const { page } = await open({ [`PUT ${BASE}/exercises/x1`]: { data: { updated: true } } });

    await press(byRole(page.root, 'button', 'Edit Squat'));
    const toggle = await waitFor(() => byRole(page.root, 'switch', 'Homework'), 'the homework switch');
    expect(toggle.getAttribute('aria-checked')).toBe('true');
    await press(toggle);
    expect(dirty(page.root)).toBe('dirty');
    await press(byRole(page.root, 'button', 'Save'));

    await waitFor(() => page.api.last(`PUT ${BASE}/exercises/x1`), 'the save');
    expect(bodyOf(page.api.last(`PUT ${BASE}/exercises/x1`))).toMatchObject({ is_homework: false, sets: 3 });
  });

  it('adds an exercise from the library with its dose', async () => {
    const { page } = await open({ [`POST ${BASE}/exercises`]: { data: { id: 'x9' } } });

    await press(byRole(page.root, 'button', 'Add exercise'));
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
    expect(bodyOf(page.api.last(`POST ${BASE}/exercises`))).toMatchObject({ exercise_id: 'lib2', sets: 3, weight: 7.5, side: 'right', reps: 10, is_homework: true });
  });

  it('adds an in-clinic exercise when homework is switched off', async () => {
    const { page } = await open({ [`POST ${BASE}/exercises`]: { data: { id: 'x9' } } });

    await press(byRole(page.root, 'button', 'Add exercise'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Add exercise'), 'the modal');
    const toggle = byRole(dialog, 'switch', 'Homework')!;
    expect(toggle.getAttribute('aria-checked')).toBe('true');
    expect(hasText(dialog, 'Your patient sees homework in their portal.')).toBe(true);

    await press(byRole(dialog, 'combobox', '— Select exercise —'));
    await press(await waitFor(() => byRole(page.root, 'option', /Step up/), 'the option'));
    await press(toggle);
    await press(byRole(dialog, 'button', 'Add exercise'));

    await waitFor(() => page.api.last(`POST ${BASE}/exercises`), 'the save');
    expect(bodyOf(page.api.last(`POST ${BASE}/exercises`))).toMatchObject({ exercise_id: 'lib2', is_homework: false });
  });

  it('opens the exercise library form from "Create exercise" in the add picker, closing the picker', async () => {
    const { page } = await open();

    await press(byRole(page.root, 'button', 'Add exercise'));
    const picker = await waitFor(() => byRole(page.root, 'dialog', 'Add exercise'), 'the picker');
    await waitFor(() => !(byRole(picker, 'button', 'Create exercise') as HTMLButtonElement).disabled, 'the library');

    await press(byRole(picker, 'button', 'Create exercise'));
    await waitFor(() => byRole(page.root, 'dialog', 'Add exercise') === null, 'the picker to close');

    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Create exercise'), 'the modal');
    expect(hasText(dialog, 'Create and organize exercises for your therapist library.')).toBe(true);
  });
});
