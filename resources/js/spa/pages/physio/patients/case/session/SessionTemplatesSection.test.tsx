// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, invalid, type Handler } from '@/test/api';
import { allByRole, byRole, hasText, press, textOf, waitFor, waitForGone } from '@/test/dom';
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
  await waitFor(() => hasText(page.root, 'Re-assessment for this session'), 'the templates');
  return page;
}

describe('Session assigned templates', () => {
  it('lists each template with its status and dates', async () => {
    const page = await open();
    const table = byRole(page.root, 'table', 'Assigned Templates')!;

    expect(Array.from(table.querySelectorAll('th')).map(textOf)).toEqual(['Template', 'Status', 'Assigned', 'Last filled', 'Actions']);
    expect(hasText(table, 'Knee re-assessment')).toBe(true);
    expect(hasText(table, 'Not yet filled')).toBe(true);
    expect(hasText(table, 'Filled')).toBe(true);
    expect(hasText(table, 'Nov 3, 2026')).toBe(true);
    expect(hasText(table, 'Nov 4, 2026')).toBe(true);
    expect(allByRole(table, 'button', 'Fill')).toHaveLength(1);
    expect(allByRole(table, 'button', 'View')).toHaveLength(1);
    expect(allByRole(table, 'button', 'Delete')).toHaveLength(2);
  });

  it('shows the empty state', async () => {
    const page = await open({}, false, session({ templates: [] }));

    expect(hasText(page.root, 'No templates assigned yet')).toBe(true);
    expect(hasText(page.root, 'Assign a form template when this patient needs one.')).toBe(true);
  });

  it('hides assign, fill and delete when the case is closed, keeping View', async () => {
    const page = await open({ [`GET ${BASE}/templates/t1`]: detail('t1', 'Knee re-assessment', { read_only: true }) }, true);

    expect(byRole(page.root, 'button', 'Assign Template')).toBeNull();
    expect(byRole(page.root, 'button', 'Delete')).toBeNull();
    expect(byRole(page.root, 'button', 'Fill')).toBeNull();
    expect(allByRole(page.root, 'button', 'View')).toHaveLength(2);
  });

  it('assigns one of the active templates, searching by name', async () => {
    const page = await open({ [`POST ${BASE}/templates`]: { data: { updated: true } } });

    await press(byRole(page.root, 'button', 'Assign Template'));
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
    const page = await open();

    await press(byRole(page.root, 'button', 'Assign Template'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Assign template'), 'the modal');
    await press(byRole(dialog, 'button', 'Assign'));

    expect(hasText(dialog, 'Select a template.')).toBe(true);
    expect(page.api.calls(`POST ${BASE}/templates`)).toHaveLength(0);
  });

  it('fills an unfilled template and saves its answers', async () => {
    const page = await open({
      [`GET ${BASE}/templates/t1`]: detail('t1', 'Knee re-assessment'),
      [`PUT ${BASE}/templates/t1`]: { data: { updated: true } },
    });

    await press(byRole(page.root, 'button', 'Fill'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Knee re-assessment'), 'the modal');
    expect(hasText(dialog, 'Fill any questions that are still open. Saved answers stay read-only.')).toBe(true);
    await waitFor(() => dialog.querySelector('input[type="text"], textarea'), 'the survey');

    await press(byRole(dialog, 'button', 'Save answers'));

    await waitFor(() => page.api.last(`PUT ${BASE}/templates/t1`), 'the save');
    expect(bodyOf<{ answers: unknown }>(page.api.last(`PUT ${BASE}/templates/t1`)).answers).toEqual({});
  });

  it('shows the 422 answer errors on the question', async () => {
    const page = await open({
      [`GET ${BASE}/templates/t1`]: detail('t1', 'Knee re-assessment'),
      [`PUT ${BASE}/templates/t1`]: invalid({ 'answers.field_1': ['This question is required.'] }),
    });

    await press(byRole(page.root, 'button', 'Fill'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Knee re-assessment'), 'the modal');
    await waitFor(() => dialog.querySelector('input[type="text"], textarea'), 'the survey');
    await press(byRole(dialog, 'button', 'Save answers'));

    await waitFor(() => hasText(dialog, 'This question is required.'), 'the error');
  });

  it('views a filled template read-only', async () => {
    const page = await open({ [`GET ${BASE}/templates/t2`]: detail('t2', 'Pain scale', { filled: true, answers: { field_1: '7' } }) });

    await press(byRole(page.root, 'button', 'View'));

    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Pain scale'), 'the modal');
    expect(hasText(dialog, 'Review the saved answers.')).toBe(true);
    expect(byRole(dialog, 'button', 'Save answers')).toBeNull();
    expect(byRole(dialog, 'button', 'Close')).not.toBeNull();
  });

  it('removes an assigned template after a confirm', async () => {
    const page = await open({ [`DELETE ${BASE}/templates/t1`]: { data: { deleted: true } } });

    await press(allByRole(page.root, 'button', 'Delete')[0]);
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog', 'Remove assigned template'), 'the confirm');
    expect(hasText(dialog, 'This removes the template from this session.')).toBe(true);
    expect(hasText(dialog, 'Knee re-assessment will no longer appear in the assigned templates list.')).toBe(true);

    await press(byRole(dialog, 'button', 'Remove template'));

    await waitFor(() => page.api.last(`DELETE ${BASE}/templates/t1`), 'the delete');
    await waitForGone(() => byRole(page.root, 'alertdialog', 'Remove assigned template'));
  });
});
