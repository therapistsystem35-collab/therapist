// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, reply, type Handler } from '@/test/api';
import { byRole, hasText, press, waitFor, waitForGone } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { SeedsPage } from './Seeds';

const seeders = [
  { key: 'exercises', label: 'Exercise library', description: 'Default exercises for every therapist.', confirm_title: 'Seed the exercise library?', confirm_body: 'Existing exercises are kept.', button_label: 'Seed exercises' },
  { key: 'templates', label: 'Form templates', description: 'System intake templates.', confirm_title: 'Seed the templates?', confirm_body: 'Nothing is overwritten.', button_label: 'Seed templates' },
];

const open = (routes: Record<string, Handler> = {}) =>
  renderPage(<SeedsPage />, { path: '/admin-dashboard/seeds', panel: 'admin', routes: { 'GET /admin/seeds': { data: seeders }, ...routes } });

describe('SeedsPage', () => {
  it('lists the catalog seeders', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Exercise library'));

    expect(hasText(page.root, 'Default exercises for every therapist.')).toBe(false);
    expect(byRole(page.root, 'button', 'Seed templates')).not.toBeNull();
  });

  it('runs a seeder after confirming what it does', async () => {
    const page = await open({ 'POST /admin/seeds': { data: { seeded: 'exercises' } } });
    await waitFor(() => hasText(page.root, 'Exercise library'));

    await press(byRole(page.root, 'button', 'Seed exercises'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(dialog, 'Seed the exercise library?')).toBe(true);
    expect(hasText(dialog, 'Existing exercises are kept.')).toBe(true);
    expect(hasText(dialog, 'What it creates: Default exercises for every therapist.')).toBe(true);
    await press(byRole(dialog, 'button', 'Run seeder'));

    await waitFor(() => page.api.calls('POST /admin/seeds').length === 1);
    expect(bodyOf(page.api.last('POST /admin/seeds'))).toEqual({ key: 'exercises' });
    await waitForGone(() => byRole(page.root, 'alertdialog'), 'the confirmation');
  });

  it('closes the confirmation even when the run fails', async () => {
    const page = await open({ 'POST /admin/seeds': reply(500, {}) });
    await waitFor(() => hasText(page.root, 'Form templates'));

    await press(byRole(page.root, 'button', 'Seed templates'));
    await press(byRole(await waitFor(() => byRole(page.root, 'alertdialog')), 'button', 'Run seeder'));

    await waitForGone(() => byRole(page.root, 'alertdialog'), 'the confirmation');
  });

  it('shows a busy skeleton, not an empty list, while the seeders load', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await open({ 'GET /admin/seeds': () => new Promise((resolve) => { release = resolve; }) });

    expect(page.root.querySelector('[aria-busy="true"]')).not.toBeNull();
    expect(byRole(page.root, 'list', 'Catalog seeders')).toBeNull();
    release({ data: seeders });
    await waitFor(() => byRole(page.root, 'list', 'Catalog seeders'));
    expect(page.root.querySelector('[aria-busy="true"]')).toBeNull();
  });

  it('gives each seeder its own row with one run action', async () => {
    const page = await open();
    const list = await waitFor(() => byRole(page.root, 'list', 'Catalog seeders'));

    expect(list.querySelectorAll('[role="listitem"]').length).toBe(2);
    expect(byRole(list, 'button', 'Seed exercises')).not.toBeNull();
  });

  it('retries a failed load', async () => {
    const page = await open({ 'GET /admin/seeds': reply(500, {}) });
    await waitFor(() => byRole(page.root, 'alert'));

    page.api.on('GET /admin/seeds', { data: seeders });
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => hasText(page.root, 'Exercise library'));
  });
});
