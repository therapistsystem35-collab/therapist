// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { bodyOf } from '@/test/api';
import { allByRole, byRole, hasText, press, typeInto, waitFor, waitForGone } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { CaseIcfTab } from './CaseIcfTab';

/*
 * The case ICF tab on its own: an empty case, a new chart built on the canvas (a box opens in its sheet, prefilled
 * from the case, rated, then saved), the history with its comparison, and a closed case read-only.
 */

const LIST = 'GET /physio/patients/:id/cases/:case/icf';
const STORE = 'POST /physio/patients/:id/cases/:case/icf';
const DELETE = 'DELETE /physio/patients/:id/cases/:case/icf/:chart';

const SOURCES = [
  { key: 'diagnose', box: 'health_condition', value: 'Right TKR', count: null },
  { key: 'activities_personal', box: 'activities', value: "Can't do stairs", count: null },
  { key: 'activities_devices', box: 'environmental', value: 'Walker', count: null },
  { key: 'smoking', box: 'personal', value: 'No', count: null },
];

const chart = (id: string, date: string, title: string | null, stairs: number) => ({
  id,
  chart_date: date,
  title,
  notes: null,
  author_name: 'Dr Sam',
  updated_at: null,
  items: [
    { id: `${id}-c`, box: 'health_condition', text: 'Right TKR', qualifier: null, polarity: null, code: null, source: 'diagnose' },
    { id: `${id}-a`, box: 'activities', text: 'Climbing stairs', qualifier: stairs, polarity: null, code: 'd4551', source: null },
    { id: `${id}-e`, box: 'environmental', text: 'Walker', qualifier: 3, polarity: 'facilitator', code: null, source: 'activities_devices' },
  ],
});

const payload = (charts: unknown[] = [], closed = false, savedId: string | null = null) => ({
  data: { closed, charts, sources: SOURCES, saved_id: savedId },
});

async function open(routes: Record<string, unknown>) {
  return renderPage(<CaseIcfTab patientId="p1" caseId="c1" guard={(action) => action()} />, {
    path: '/physio-dashboard/patients/case',
    routes: routes as never,
  });
}

describe('CaseIcfTab', () => {
  it('shows an empty case with a New ICF chart button', async () => {
    const page = await open({ [LIST]: payload() });
    await waitFor(() => (hasText(page.root, 'No ICF charts yet') ? true : null), 'the empty state');
    expect(byRole(page.root, 'button', 'New ICF chart')).not.toBeNull();
  });

  it('builds a chart on the canvas: a box opens in its sheet, prefills from the case, takes a qualifier, and saves', async () => {
    const saved = chart('n1', '2026-12-31', null, 3);
    const page = await open({ [LIST]: payload(), [STORE]: payload([saved], false, 'n1') });
    await press(await waitFor(() => byRole(page.root, 'button', 'New ICF chart'), 'New ICF chart'));

    // Six boxes on the canvas, laid out as the WHO diagram, with the contextual factors label.
    const activities = await waitFor(() => byRole(page.root, 'button', /^Activities, items: 0/), 'the Activities box');
    for (const box of ['Health condition', 'Body functions & structures', 'Participation', 'Environmental factors', 'Personal factors']) {
      expect(byRole(page.root, 'button', new RegExp(`^${box.replace('&', '\\&')}, items: 0`))).not.toBeNull();
    }
    expect(hasText(page.root, 'Contextual factors')).toBe(true);

    // Clicking a box zooms onto it, then opens its sheet.
    await press(activities);
    const sheet = await waitFor(() => byRole(document.body, 'dialog', 'Activities'), 'the Activities sheet');
    expect(hasText(sheet, 'Limitations in carrying out tasks')).toBe(true);

    // Prefill: the fields that fit this box only, ticked when not added yet.
    await press(byRole(sheet, 'button', 'Prefill from case'));
    const box = byRole(sheet, 'checkbox', 'Personal activities');
    expect(box?.getAttribute('aria-checked')).toBe('true');
    expect(byRole(sheet, 'checkbox', 'Diagnosis')).toBeNull();
    await press(byRole(sheet, 'button', 'Add selected (1)'));

    const field = await waitFor(() => sheet.querySelector<HTMLTextAreaElement>('textarea'), 'the prefilled item');
    expect(field.value).toBe("Can't do stairs");
    expect(hasText(sheet, 'Copied from: Personal activities')).toBe(true);

    // Prefill again: the field is marked as already added, and starts unticked.
    await press(byRole(sheet, 'button', 'Prefill from case'));
    expect(hasText(sheet, 'Already added')).toBe(true);
    expect(byRole(sheet, 'checkbox', 'Personal activities')?.getAttribute('aria-checked')).toBe('false');
    await press(byRole(sheet, 'button', 'Cancel'));

    await typeInto(field, 'Climbing stairs');
    await press(byRole(sheet, 'radio', '3'));
    await press(byRole(sheet, 'button', 'Add item'));
    expect(sheet.querySelectorAll('textarea')).toHaveLength(2);
    await press(allByRole(sheet, 'button', 'Remove item')[1]);
    expect(sheet.querySelectorAll('textarea')).toHaveLength(1);

    await press(byRole(sheet, 'button', 'Done'));
    await waitForGone(() => byRole(document.body, 'dialog', 'Activities'), 'the sheet to close');
    // The card shows the item with its qualifier.
    const card = await waitFor(() => byRole(page.root, 'button', /^Activities, items: 1/), 'the filled Activities box');
    expect(hasText(card, 'Climbing stairs')).toBe(true);
    expect(hasText(card, 'Severe problem')).toBe(true);

    await typeInto(byRole(page.root, 'textbox', /Title/), 'Initial');
    await press(byRole(page.root, 'button', 'Create chart'));
    await waitFor(() => page.api.calls(STORE).length > 0 || null, 'the save');
    const sent = bodyOf<{ title: string; items: { box: string; text: string; qualifier: number | null; source: string | null }[] }>(page.api.last(STORE));
    expect(sent.title).toBe('Initial');
    expect(sent.items).toHaveLength(1);
    expect(sent.items[0]).toMatchObject({ box: 'activities', text: 'Climbing stairs', qualifier: 3, source: 'activities_personal' });

    // After the save the editor shows the saved chart, ready for its PDF.
    await waitFor(() => byRole(page.root, 'button', 'Download PDF'), 'the PDF button');
  });

  it('lists charts newest first and compares the first with the latest', async () => {
    const page = await open({ [LIST]: payload([chart('c2', '2026-12-20', 'Week 6', 1), chart('c1', '2026-11-01', 'Initial', 4)]), [DELETE]: payload([chart('c1', '2026-11-01', 'Initial', 4)]) });
    const table = await waitFor(() => byRole(page.root, 'table', 'ICF charts'), 'the history');
    expect(hasText(table, 'Week 6')).toBe(true);
    expect(hasText(table, 'Latest')).toBe(true);
    expect(hasText(table, 'Items: 3 · rated: 2 · boxes used: 3 of 6')).toBe(true);

    const compare = await waitFor(() => byRole(page.root, 'table', 'Compare charts'), 'the comparison');
    expect(hasText(compare, 'Climbing stairs')).toBe(true);
    expect(hasText(compare, 'Better')).toBe(true);
    // The facilitator stayed the same.
    expect(hasText(compare, 'Same')).toBe(true);

    // A chart opens from anywhere on its row, not only from its Open button.
    const row = [...table.querySelectorAll('tr')].find((tr) => hasText(tr, 'Initial'));
    await act(async () => row?.querySelector('td')?.click());
    await waitFor(() => byRole(page.root, 'button', 'Back to ICF charts'), 'the chart editor');
    expect(hasText(page.root, 'ICF chart of')).toBe(true);
    await press(byRole(page.root, 'button', 'Back to ICF charts'));
    await waitFor(() => byRole(page.root, 'table', 'ICF charts'), 'the history again');

    await press(byRole(page.root, 'button', /Delete the chart of/));
    const confirm = await waitFor(() => byRole(document.body, 'alertdialog') ?? byRole(document.body, 'dialog'), 'the delete confirmation');
    await press(byRole(confirm, 'button', 'Delete'));
    await waitFor(() => page.api.calls(DELETE).length > 0 || null, 'the delete');
    expect(page.api.unmatched).toEqual([]);
  });

  it('opens a box when the click lands on its canvas node, as a real mouse click does', async () => {
    // Regression: the card's own button opened the box, but React Flow gives a node with no click handler
    // pointer-events: none, so a real click reached the node layer and nothing opened.
    const page = await open({ [LIST]: payload([chart('c1', '2026-11-01', 'Initial', 4)]) });
    await press(await waitFor(() => byRole(page.root, 'button', /Open the chart of/), 'Open'));
    const node = await waitFor(() => page.root.querySelector<HTMLElement>('.react-flow__node[data-id="participation"]'), 'the Participation node');
    // An environmental card names each factor's side: here "Walker" is a facilitator rated 3.
    expect(hasText(byRole(page.root, 'button', /^Environmental factors, items: 1/)!, 'Facilitator +3')).toBe(true);

    // The click alone: jsdom's synthetic mousedown has no `view`, which d3-zoom's pan handler cannot read.
    await act(async () => node.click());
    await waitFor(() => byRole(document.body, 'dialog', 'Participation'), 'the Participation sheet');
  });

  it('keeps a closed case read-only', async () => {
    const page = await open({ [LIST]: payload([chart('c1', '2026-11-01', 'Initial', 4)], true) });
    await waitFor(() => byRole(page.root, 'table', 'ICF charts'), 'the history');
    expect(byRole(page.root, 'button', 'New ICF chart')).toBeNull();
    expect(byRole(page.root, 'button', /Delete the chart of/)).toBeNull();

    await press(byRole(page.root, 'button', /Open the chart of/));
    await waitFor(() => (hasText(page.root, 'the chart is read-only') ? true : null), 'the read-only note');
    expect(byRole(page.root, 'button', 'Save chart')).toBeNull();

    await act(async () => {
      byRole(page.root, 'button', /^Activities, items: 1/)?.click();
    });
    const sheet = await waitFor(() => byRole(document.body, 'dialog', 'Activities'), 'the Activities sheet');
    expect(byRole(sheet, 'button', 'Prefill from case')).toBeNull();
    expect(byRole(sheet, 'button', 'Add item')).toBeNull();
    expect(hasText(sheet, '4 · Complete problem (96-100%)')).toBe(true);
  });
});

vi.setConfig({ testTimeout: 30_000 });
