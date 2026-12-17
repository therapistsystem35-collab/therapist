// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, invalid, type Handler } from '@/test/api';
import { allByRole, byRole, hasText, nameOf, press, textOf, typeInto, waitFor, waitForGone } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { CaseSessionPanel } from './CaseSessionPanel';
import { BASE, caseDetail, library, session } from './testing';

const detail = (id: string, name: string, over: Record<string, unknown> = {}) => ({
  data: {
    id,
    name,
    filled: false,
    filled_at: null,
    filled_at_label: null,
    assigned_at: '2026-11-03T08:00:00Z',
    assigned_at_label: 'Nov 3, 2026',
    read_only: false,
    schema: { pages: [{ elements: [{ type: 'text', name: 'field_1', title: 'Pain today' }] }] },
    answers: {},
    ...over,
  },
});

async function open(routes: Record<string, Handler> = {}, caseClosed = false, data = session()) {
  const page = await renderPage(
    <CaseSessionPanel patientId="p1" caseId="c1" sessionId="s1" caseClosed={caseClosed} onDeleted={() => undefined} onChanged={() => undefined} />,
    {
      path: '/physio-dashboard/patients/case',
      routes: { [`GET ${BASE}`]: data, 'GET /physio/patients/p1/cases/c1': caseDetail, 'GET /physio/exercises': library(), ...routes },
    },
  );
  const card = await waitFor(() => byRole(page.root, 'region', 'Session assessments'), 'the session assessments');
  return { page, card };
}

/** The button names of each body row: [unfilled "Knee re-assessment", filled "Pain scale"]. */
const rowButtons = (card: HTMLElement) => allByRole(byRole(card, 'table', 'Session assessments')!, 'row').slice(1).map((row) => allByRole(row, 'button').map(nameOf));

describe('Session assessments', () => {
  it('lists each template with its dates and one status, in the case Assessments table', async () => {
    const { card } = await open();
    const table = byRole(card, 'table', 'Session assessments')!;

    expect(Array.from(table.querySelectorAll('th')).map(textOf)).toEqual(['Template', 'Assigned', 'Status', 'Last filled', '']);
    const [unfilled, filled] = allByRole(table, 'row').slice(1).map((row) => Array.from(row.querySelectorAll('td')).map(textOf).slice(0, 4));
    // The name cell also carries the dates, shown there only while a narrow table (the session pane) hides their columns.
    expect(unfilled).toEqual(['Knee re-assessmentAssigned Nov 3, 2026Last filled Not filled yet', 'Nov 3, 2026', 'Pending', 'Not filled yet']);
    expect(filled).toEqual(['Pain scaleAssigned Nov 3, 2026Last filled Nov 4, 2026', 'Nov 3, 2026', 'Filled', 'Nov 4, 2026']);
  });

  it('keeps the session rules while open: Fill and Delete on an unfilled row, View, Edit and Delete on a filled one', async () => {
    const { card } = await open();

    expect(rowButtons(card)).toEqual([
      ['Fill Knee re-assessment, assigned Nov 3, 2026', 'Delete Knee re-assessment, assigned Nov 3, 2026'],
      ['View Pain scale, assigned Nov 3, 2026', 'Edit Pain scale, assigned Nov 3, 2026', 'Delete Pain scale, assigned Nov 3, 2026'],
    ]);
    expect(byRole(card, 'button', 'Assign template')).not.toBeNull();
  });

  it('when the case is closed, offers View on every row and no assign, fill or delete', async () => {
    const { page, card } = await open({ [`GET ${BASE}/templates/t1`]: detail('t1', 'Knee re-assessment', { read_only: true }) }, true);

    expect(rowButtons(card)).toEqual([['View Knee re-assessment, assigned Nov 3, 2026'], ['View Pain scale, assigned Nov 3, 2026']]);
    expect(byRole(page.root, 'button', 'Assign template')).toBeNull();

    await press(byRole(card, 'button', /^View Knee re-assessment/));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Knee re-assessment'), 'the modal');
    expect(byRole(dialog, 'button', 'Save answers')).toBeNull();
  });

  it('shows one line when nothing is assigned', async () => {
    const { card } = await open({}, false, session({ templates: [] }));

    expect(hasText(card, 'No assessments assigned yet')).toBe(true);
    expect(byRole(card, 'table')).toBeNull();
    expect(byRole(card, 'button', 'Assign template')).not.toBeNull();
  });

  it('assigns one of the active templates, searching by name', async () => {
    const { page } = await open({ [`POST ${BASE}/templates`]: { data: { updated: true } } });

    await press(byRole(page.root, 'button', 'Assign template'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Assign template'), 'the modal');
    expect(hasText(dialog, 'Choose an active template for this session.')).toBe(true);
    expect(hasText(dialog, '2 active templates are available for this session.')).toBe(true);

    await press(byRole(dialog, 'combobox', '— Select template —'));
    expect(allByRole(page.root, 'option')).toHaveLength(2);
    await press(await waitFor(() => byRole(page.root, 'option', 'Strength test'), 'the option'));
    await press(byRole(dialog, 'button', 'Assign'));

    await waitFor(() => page.api.last(`POST ${BASE}/templates`), 'the save');
    expect(bodyOf(page.api.last(`POST ${BASE}/templates`))).toEqual({ template_id: 'a2' });
  });

  it('asks for a template before assigning', async () => {
    const { page } = await open();

    await press(byRole(page.root, 'button', 'Assign template'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Assign template'), 'the modal');
    await press(byRole(dialog, 'button', 'Assign'));

    expect(hasText(dialog, 'Select a template.')).toBe(true);
    expect(page.api.calls(`POST ${BASE}/templates`)).toHaveLength(0);
  });

  it('fills an unfilled template and saves its answers', async () => {
    const { page, card } = await open({
      [`GET ${BASE}/templates/t1`]: detail('t1', 'Knee re-assessment'),
      [`PUT ${BASE}/templates/t1`]: { data: { updated: true } },
    });

    await press(byRole(card, 'button', /^Fill Knee re-assessment/));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Knee re-assessment'), 'the modal');
    expect(hasText(dialog, 'Fill any questions that are still open. Saved answers stay read-only.')).toBe(true);
    await waitFor(() => dialog.querySelector('input[type="text"], textarea'), 'the survey');

    await press(byRole(dialog, 'button', 'Save answers'));

    await waitFor(() => page.api.last(`PUT ${BASE}/templates/t1`), 'the save');
    expect(bodyOf<{ answers: unknown }>(page.api.last(`PUT ${BASE}/templates/t1`)).answers).toEqual({});
  });

  it('shows the 422 answer errors on the question', async () => {
    const { page, card } = await open({
      [`GET ${BASE}/templates/t1`]: detail('t1', 'Knee re-assessment'),
      [`PUT ${BASE}/templates/t1`]: invalid({ 'answers.field_1': ['This question is required.'] }),
    });

    await press(byRole(card, 'button', /^Fill Knee re-assessment/));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Knee re-assessment'), 'the modal');
    await waitFor(() => dialog.querySelector('input[type="text"], textarea'), 'the survey');
    await press(byRole(dialog, 'button', 'Save answers'));

    await waitFor(() => hasText(dialog, 'This question is required.'), 'the error');
  });

  it('edits the saved answers of the selected assessment', async () => {
    const { page, card } = await open({
      [`GET ${BASE}/templates/t2`]: detail('t2', 'Pain scale', { filled: true, answers: { field_1: '7' } }),
      [`PUT ${BASE}/templates/t2`]: { data: { updated: true } },
    });

    await press(byRole(card, 'button', /^Edit Pain scale/));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Edit · Pain scale'), 'the modal');
    const input = await waitFor(() => dialog.querySelector<HTMLInputElement>('input[type="text"]'), 'the saved answer');
    expect(input.value).toBe('7');
    expect(input.readOnly).toBe(false);
    await typeInto(input, '4');
    await press(byRole(dialog, 'button', 'Save answers'));

    const request = await waitFor(() => page.api.last(`PUT ${BASE}/templates/t2`), 'the update');
    expect(bodyOf(request)).toEqual({ answers: { field_1: '4' } });
    await waitForGone(() => byRole(page.root, 'dialog', 'Edit · Pain scale'));
  });

  it('views a filled template read-only', async () => {
    const { page, card } = await open({ [`GET ${BASE}/templates/t2`]: detail('t2', 'Pain scale', { filled: true, answers: { field_1: '7' } }) });

    await press(byRole(card, 'button', /^View Pain scale/));

    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Pain scale'), 'the modal');
    expect(hasText(dialog, 'Review the saved answers.')).toBe(true);
    expect(byRole(dialog, 'button', 'Save answers')).toBeNull();
    expect(byRole(dialog, 'button', 'Close')).not.toBeNull();
  });

  it('removes an assigned template after a confirm', async () => {
    const { page, card } = await open({ [`DELETE ${BASE}/templates/t1`]: { data: { deleted: true } } });

    await press(byRole(card, 'button', /^Delete Knee re-assessment/));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog', 'Remove assigned template'), 'the confirm');
    expect(hasText(dialog, 'This removes the template from this session.')).toBe(true);
    expect(hasText(dialog, "Knee re-assessment will no longer appear in this session's assessments.")).toBe(true);

    await press(byRole(dialog, 'button', 'Remove template'));

    await waitFor(() => page.api.last(`DELETE ${BASE}/templates/t1`), 'the delete');
    await waitForGone(() => byRole(page.root, 'alertdialog', 'Remove assigned template'));
  });
});
