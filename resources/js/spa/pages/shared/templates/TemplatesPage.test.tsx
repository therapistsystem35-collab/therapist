// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, invalid, reply, type Handler } from '@/test/api';
import { byLabel, byRole, choose, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { TemplateCard } from '../../../lib/api/admin/templates';
import type { PhysioTemplateCard } from '../../../lib/api/physio/templates';
import { TemplatesPage } from './TemplatesPage';

const physioCard = (id: string, name: string, extra: Partial<PhysioTemplateCard> = {}): PhysioTemplateCard => ({
  id,
  name,
  description: `${name} form`,
  is_system: false,
  is_active: true,
  publication: 'published',
  publication_label: 'Server published label',
  icon: 'document-text',
  action: 'Deactivate',
  can_edit: true,
  ...extra,
});

const physioCards = [
  physioCard('t1', 'Knee intake'),
  physioCard('t2', 'Back assessment', { is_system: true, publication_label: null, description: '' }),
  physioCard('t3', 'Old draft', { action: 'Delete', publication: 'draft', publication_label: 'Server draft label' }),
];

const openPhysio = (routes: Record<string, Handler> = {}, path = '/physio-dashboard/templates') =>
  renderPage(<TemplatesPage panel="physio" />, { path, route: '/physio-dashboard/templates', routes: { 'GET /physio/templates': { data: physioCards }, ...routes } });

async function physio(routes: Record<string, Handler> = {}) {
  const page = await openPhysio(routes);
  await waitFor(() => hasText(page.root, 'Knee intake'), 'the templates');
  return page;
}

async function runAction(root: HTMLElement, index: number) {
  await press(root.querySelectorAll<HTMLElement>('[data-tpl-corner-action]')[index]);
  return waitFor(() => byRole(root, 'alertdialog'), 'the confirmation');
}

async function runMenuAction(root: HTMLElement, index: number) {
  await key(root.querySelectorAll<HTMLElement>('[data-tpl-more-actions]')[index], 'Enter');
  await press(await waitFor(() => byRole(root, 'menuitem'), 'the card menu'));
  return waitFor(() => byRole(root, 'alertdialog'), 'the confirmation');
}

describe('TemplatesPage (physio)', () => {
  it('shows each template with its source, status and publication', async () => {
    const page = await physio();

    expect(page.meta().title).toBe('Templates');
    expect(hasText(page.root, 'CustomActivePublished')).toBe(true);
    expect(hasText(page.root, 'CustomActiveDraft')).toBe(true);
    expect(hasText(page.root, 'No description provided.')).toBe(true);
    expect(byRole(page.root, 'link', 'Create template')?.getAttribute('href')).toBe('/physio-dashboard/templates/create');
    expect(page.root.querySelector('a[href="/physio-dashboard/templates/create?template_id=t1"]')).not.toBeNull();
  });

  it('searches the names and descriptions through the URL after a short wait, and says when nothing matches', async () => {
    const page = await physio();
    const box = () => page.root.querySelector<HTMLInputElement>('input[aria-label="Search templates"]');

    expect(box()?.getAttribute('placeholder')).toBe('Search templates…');
    await typeInto(box(), 'back');
    expect(box()?.value).toBe('back');
    expect(page.location().search).toBe('');
    await waitFor(() => page.location().search === '?search=back', 'the URL to follow the search');
    expect(hasText(page.root, 'Back assessment')).toBe(true);
    expect(hasText(page.root, 'Knee intake')).toBe(false);

    await typeInto(box(), 'zzz');
    await waitFor(() => hasText(page.root, 'No templates match your search'), 'the no-results copy');
    expect(byRole(page.root, 'button', 'Clear')).toBeNull();
  });

  it('restores the search from the URL and keeps the other parameters', async () => {
    const page = await openPhysio({}, '/physio-dashboard/templates?search=knee&page=2');
    await waitFor(() => hasText(page.root, 'Knee intake'), 'the templates');

    expect(page.root.querySelector<HTMLInputElement>('input[aria-label="Search templates"]')?.value).toBe('knee');
    expect(hasText(page.root, 'Back assessment')).toBe(false);

    await typeInto(page.root.querySelector('input[aria-label="Search templates"]'), 'old');
    await waitFor(() => page.location().search === '?search=old&page=2', 'the URL to follow the search');
  });

  it('names each action in the language of the page', async () => {
    const page = await physio();

    const corner = [...page.root.querySelectorAll<HTMLElement>('[data-tpl-corner-action]')];
    expect(corner.map((button) => button.getAttribute('aria-label'))).toEqual(['Deactivate', 'Deactivate', 'Delete']);
    expect(corner.map((button) => button.getAttribute('title'))).toEqual(['Deactivate', 'Deactivate', 'Delete']);
    expect(hasText(page.root, 'Server')).toBe(false);
  });

  it('confirms a card action with copy that fits it, then runs it', async () => {
    const page = await physio({ 'POST /physio/templates/:id/action': { data: { updated: true } } });

    const system = await runAction(page.root, 1);
    expect(hasText(system, 'This shared template will stay in your library as inactive')).toBe(true);
    await press(byRole(system, 'button', 'Cancel'));

    const draft = await runMenuAction(page.root, 2);
    expect(hasText(draft, 'Delete template?')).toBe(true);
    await press(byRole(draft, 'button', 'Delete'));

    await waitFor(() => page.api.calls('POST /physio/templates/:id/action').length === 1);
    expect(page.api.last('POST /physio/templates/:id/action')?.url).toBe('/physio/templates/t3/action');
  });

  it('explains an empty library and retries a failed one', async () => {
    const empty = await openPhysio({ 'GET /physio/templates': { data: [] } });
    await waitFor(() => hasText(empty.root, 'No templates yet'));
    empty.unmount();

    const failed = await openPhysio({ 'GET /physio/templates': reply(500, {}) });
    await waitFor(() => byRole(failed.root, 'alert'));
    failed.api.on('GET /physio/templates', { data: physioCards });
    await press(byRole(failed.root, 'button', 'Try again'));
    await waitFor(() => hasText(failed.root, 'Knee intake'));
  });
});

const adminCard: TemplateCard = {
  id: 'a1',
  name: 'Standard intake',
  desc: 'Used for every new patient.',
  is_default: true,
  type: 'system',
  type_label: 'Intake',
  applies_to: 'Case',
  fields_count: 12,
  owner_label: 'Administrator',
  edit: { owner_type: 'admin', therapist_id: '', name: 'Standard intake', desc: 'Used for every new patient.', type: 'intake', applies_to_case: true, applies_to_session: false },
};

const emptyField = { id: null, uid: 'u0', label: '', type: 'text', required: false, options: [], scale_min: 0, scale_max: 10, scale_step: 1, grid_rows: [], grid_columns: [], grid_input: { type: 'number', min: 0, max: 100, suffix: null }, archived: false };

const options = { data: { types: [{ value: 'intake', label: 'Intake' }, { value: 'assessment', label: 'Assessment' }], therapists: [{ id: 'th1', label: 'Dr. Maya Saab' }], field_builder: { empty_field: emptyField, type_options: [{ value: 'text', label: 'Short answer' }], option_types: ['select'], scale_type: 'scale', section_type: 'section', scale_min: 0, scale_max: 10 } } };

describe('TemplatesPage (admin)', () => {
  const open = (routes: Record<string, Handler> = {}) =>
    renderPage(<TemplatesPage panel="admin" />, { path: '/admin-dashboard/templates', panel: 'admin', routes: { 'GET /admin/templates': { data: [adminCard] }, 'GET /admin/templates/options': options, ...routes } });

  it('lists the templates with owner, type and field count', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Standard intake'));

    expect(hasText(page.root, 'Default')).toBe(true);
    expect(hasText(page.root, 'OwnerAdministrator')).toBe(true);
    expect(hasText(page.root, 'Fields12')).toBe(true);
  });

  it('creates a template owned by a therapist', async () => {
    const page = await open({ 'POST /admin/templates': { data: { id: 'a2' } } });
    await waitFor(() => hasText(page.root, 'Standard intake'));

    await press(byRole(page.root, 'button', 'Create template'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', /Create template/));
    await press(byRole(dialog, 'radio', 'Therapist'));
    expect((byLabel(dialog, 'Platform default') as HTMLInputElement).value).toMatch(/^No \(therapist.owned\)$/);
    expect(hasText(dialog, 'Optional — leave empty to create a metadata-only template. Drag questions from the toolbox.')).toBe(true);
    await choose(byLabel(dialog, /^Therapist/), 'th1');
    await typeInto(byLabel(dialog, /^Name/), 'Shoulder check');
    await typeInto(byLabel(dialog, /^Description/), 'Quick shoulder screen');
    await choose(byLabel(dialog, /^Type/), 'assessment');
    await press(byRole(dialog, 'checkbox', 'Session'));
    await press(byRole(dialog, 'button', 'Create template'));

    await waitFor(() => page.api.calls('POST /admin/templates').length === 1);
    expect(bodyOf(page.api.last('POST /admin/templates'))).toEqual({ owner_type: 'therapist', therapist_id: 'th1', name: 'Shoulder check', desc: 'Quick shoulder screen', type: 'assessment', applies_to_case: true, applies_to_session: true, fields: [] });
  });

  it('sends the questions added in the fields builder with a new template', async () => {
    const page = await open({ 'POST /admin/templates': { data: { id: 'a3' } } });
    await waitFor(() => hasText(page.root, 'Standard intake'));

    await press(byRole(page.root, 'button', 'Create template'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', /Create template/));
    await typeInto(byLabel(dialog, /^Name/), 'Shoulder check');
    await typeInto(byLabel(dialog, /^Description/), 'Quick shoulder screen');
    await choose(byLabel(dialog, /^Type/), 'assessment');
    await press(byRole(dialog, 'button', 'Add question'));
    await press(byRole(dialog, 'button', 'Create template'));

    await waitFor(() => page.api.calls('POST /admin/templates').length === 1);
    const sent = bodyOf(page.api.last('POST /admin/templates')) as { fields: { type: string }[] };
    expect(sent.fields).toHaveLength(1);
    expect(sent.fields[0].type).toBe('text');
  });

  it('makes the whole card one link, with the Edit button beside it and not inside it', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Standard intake'));

    const links = [...page.root.querySelectorAll('a[href*="template=a1"]')];
    expect(links).toHaveLength(1);
    expect(links[0].textContent).toContain('Standard intake');
    expect(links[0].querySelector('button, a, input')).toBeNull();
    expect(links[0].contains(byRole(page.root, 'button', 'Edit Standard intake'))).toBe(false);
  });

  it('opens the edit dialog from a card link, then clears the parameter', async () => {
    const page = await renderPage(<TemplatesPage panel="admin" />, { path: '/admin-dashboard/templates?template=a1', panel: 'admin', routes: { 'GET /admin/templates': { data: [adminCard] }, 'GET /admin/templates/options': options } });

    const dialog = await waitFor(() => byRole(page.root, 'dialog', /Edit template/), 'the edit dialog');
    expect((byLabel(dialog, /^Name/) as HTMLInputElement).value).toBe('Standard intake');
    await waitFor(() => page.location().search === '', 'the parameter to clear');
  });

  it('edits a template from its saved values, and keeps the form open on a 422', async () => {
    const page = await open({ 'PUT /admin/templates/a1': invalid({ applies_to_case: ['Pick a case, a session, or both.'] }) });
    await waitFor(() => hasText(page.root, 'Standard intake'));

    await press(byRole(page.root, 'button', 'Edit Standard intake'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', /Edit template/));
    expect((byLabel(dialog, /^Name/) as HTMLInputElement).value).toBe('Standard intake');
    await press(byRole(dialog, 'checkbox', 'Case'));
    await press(byRole(dialog, 'button', 'Save changes'));

    await waitFor(() => hasText(dialog, 'Pick a case, a session, or both.'));
    expect(bodyOf(page.api.last('PUT /admin/templates/a1'))).toMatchObject({ applies_to_case: false, applies_to_session: false });
  });
});
