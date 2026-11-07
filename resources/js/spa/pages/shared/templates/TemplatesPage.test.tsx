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
  publication_label: 'Published',
  icon: 'document-text',
  action: 'Deactivate',
  can_edit: true,
  ...extra,
});

const physioCards = [
  physioCard('t1', 'Knee intake'),
  physioCard('t2', 'Back assessment', { is_system: true, publication_label: null, description: '' }),
  physioCard('t3', 'Old draft', { action: 'Delete', publication_label: 'Draft' }),
];

const openPhysio = (routes: Record<string, Handler> = {}) =>
  renderPage(<TemplatesPage panel="physio" />, { path: '/physio-dashboard/templates', routes: { 'GET /physio/templates': { data: physioCards }, ...routes } });

async function physio(routes: Record<string, Handler> = {}) {
  const page = await openPhysio(routes);
  await waitFor(() => hasText(page.root, 'Knee intake'), 'the templates');
  return page;
}

async function runAction(root: HTMLElement, index: number) {
  const menus = root.querySelectorAll<HTMLElement>('button[aria-label="More actions"]');
  await key(menus[index], 'Enter');
  await press(await waitFor(() => byRole(root, 'menuitem'), 'the card menu'));
  return waitFor(() => byRole(root, 'alertdialog'), 'the confirmation');
}

describe('TemplatesPage (physio)', () => {
  it('shows each template with its source, status and publication', async () => {
    const page = await physio();

    expect(page.meta().title).toBe('Templates');
    expect(hasText(page.root, 'CustomActivePublished')).toBe(true);
    expect(hasText(page.root, 'No description provided.')).toBe(true);
    expect(byRole(page.root, 'link', 'Create template')?.getAttribute('href')).toBe('/physio-dashboard/templates/create');
    expect(page.root.querySelector('a[href="/physio-dashboard/templates/create?template_id=t1"]')).not.toBeNull();
  });

  it('searches the names and descriptions, and says when nothing matches', async () => {
    const page = await physio();

    await typeInto(byRole(page.root, 'textbox', 'Search templates…'), 'back');
    expect(hasText(page.root, 'Back assessment')).toBe(true);
    expect(hasText(page.root, 'Knee intake')).toBe(false);

    await typeInto(byRole(page.root, 'textbox', 'Search templates…'), 'zzz');
    expect(hasText(page.root, 'No templates match your search')).toBe(true);
  });

  it('confirms a card action with copy that fits it, then runs it', async () => {
    const page = await physio({ 'POST /physio/templates/:id/action': { data: { updated: true } } });

    const system = await runAction(page.root, 1);
    expect(hasText(system, 'This shared template will stay in your library as inactive')).toBe(true);
    await press(byRole(system, 'button', 'Cancel'));

    const draft = await runAction(page.root, 2);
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
  type_label: 'Intake',
  applies_to: 'Case',
  fields_count: 12,
  owner_label: 'Administrator',
  edit: { owner_type: 'admin', therapist_id: '', name: 'Standard intake', desc: 'Used for every new patient.', type: 'intake', applies_to_case: true, applies_to_session: false },
};

const options = { data: { types: [{ value: 'intake', label: 'Intake' }, { value: 'assessment', label: 'Assessment' }], therapists: [{ id: 'th1', label: 'Dr. Maya Saab' }] } };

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
    expect(hasText(dialog, 'Platform default: No (owned by clinician)')).toBe(true);
    await choose(byLabel(dialog, /^Therapist/), 'th1');
    await typeInto(byLabel(dialog, /^Name/), 'Shoulder check');
    await typeInto(byLabel(dialog, /^Description/), 'Quick shoulder screen');
    await choose(byLabel(dialog, /^Type/), 'assessment');
    await press(byRole(dialog, 'checkbox', 'Session'));
    await press(byRole(dialog, 'button', 'Create template'));

    await waitFor(() => page.api.calls('POST /admin/templates').length === 1);
    expect(bodyOf(page.api.last('POST /admin/templates'))).toEqual({ owner_type: 'therapist', therapist_id: 'th1', name: 'Shoulder check', desc: 'Quick shoulder screen', type: 'assessment', applies_to_case: true, applies_to_session: true });
  });

  it('edits a template from its saved values, and keeps the form open on a 422', async () => {
    const page = await open({ 'PUT /admin/templates/a1': invalid({ applies_to_case: ['Pick a case, a session, or both.'] }) });
    await waitFor(() => hasText(page.root, 'Standard intake'));

    await press(byRole(page.root, 'button', 'Edit template'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', /Edit template/));
    expect((byLabel(dialog, /^Name/) as HTMLInputElement).value).toBe('Standard intake');
    await press(byRole(dialog, 'checkbox', 'Case'));
    await press(byRole(dialog, 'button', 'Save changes'));

    await waitFor(() => hasText(dialog, 'Pick a case, a session, or both.'));
    expect(bodyOf(page.api.last('PUT /admin/templates/a1'))).toMatchObject({ applies_to_case: false, applies_to_session: false });
  });
});
