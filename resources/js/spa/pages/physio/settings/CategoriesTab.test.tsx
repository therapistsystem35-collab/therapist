// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, type RecordedRequest } from '@/test/api';
import { byLabel, byRole, choose, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { SettingsCategory } from '../../../lib/api/physio/settings';
import { CategoriesPanel } from './CategoriesTab';

const category = (id: string, name: string, isSystem = false, transactionCount = 0): SettingsCategory => ({ id, name, isSystem, transactionCount });

const income = [category('c1', 'Home visits'), ...['Sessions', 'Packages', 'Assessments', 'Products', 'Insurance', 'Other income'].map((name, index) => category(`s${index}`, name, true, 3))];
const expense = [category('e1', 'Rent'), category('e2', 'Utilities', true)];

const list = (request: RecordedRequest) => ({ data: { type: request.params?.type, rows: request.params?.type === 'expense' ? expense : income } });

const open = () =>
  renderPage(<CategoriesPanel />, {
    routes: {
      'GET /physio/settings/categories': list,
      'POST /physio/settings/categories': { data: { rows: income } },
      'PUT /physio/settings/categories/:id': { data: { rows: income } },
      'DELETE /physio/settings/categories/:id': { data: { rows: income } },
    },
  });

describe('CategoriesPanel', () => {
  it('lists custom categories first, a few system ones, and the rest on request', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Home visits'));

    expect(page.api.last('GET /physio/settings/categories')?.params).toEqual({ type: 'income' });
    expect(hasText(page.root, 'Assessments')).toBe(true);
    expect(hasText(page.root, 'Insurance')).toBe(false);

    await press(byRole(page.root, 'button', 'Show 2 more'));
    expect(hasText(page.root, 'Insurance')).toBe(true);
    expect(byRole(page.root, 'button', 'Show fewer')).not.toBeNull();
  });

  it('switches to the expense categories', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Home visits'));

    await choose(byLabel(page.root, 'Filter categories by type'), 'expense');
    await waitFor(() => hasText(page.root, 'Rent'));
    expect(page.api.last('GET /physio/settings/categories')?.params).toEqual({ type: 'expense' });
    expect(byRole(page.root, 'button', /^Show \d+ more$/)).toBeNull();
  });

  it('adds a category of the shown type', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Home visits'));

    await press(byRole(page.root, 'button', 'Add category'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog'));
    await typeInto(byLabel(dialog, /^Name/), 'Workshops');
    await press(byRole(dialog, 'button', 'Save category'));

    await waitFor(() => page.api.calls('POST /physio/settings/categories').length === 1);
    expect(bodyOf(page.api.last('POST /physio/settings/categories'))).toEqual({ name: 'Workshops', type: 'income' });
  });

  it('renames and deletes a custom category, never a system one', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Home visits'));
    expect(hasText(page.root, 'Locked')).toBe(true);

    await press(byRole(page.root, 'button', 'Edit'));
    const form = await waitFor(() => byRole(page.root, 'dialog'));
    expect((byLabel(form, /^Name/) as HTMLInputElement).value).toBe('Home visits');
    await typeInto(byLabel(form, /^Name/), 'House calls');
    await press(byRole(form, 'button', 'Save category'));
    await waitFor(() => page.api.calls('PUT /physio/settings/categories/:id').length === 1);
    expect(page.api.last('PUT /physio/settings/categories/:id')?.url).toBe('/physio/settings/categories/c1');
    expect(bodyOf(page.api.last('PUT /physio/settings/categories/:id'))).toEqual({ name: 'House calls' });

    await waitFor(() => !byRole(page.root, 'dialog'), 'the form to close');
    expect(byRole(page.root, 'button', 'More actions for Sessions')).toBeNull();
    await key(byRole(page.root, 'button', 'More actions for Home visits'), 'Enter');
    await press(await waitFor(() => byRole(page.root, 'menuitem', 'Delete'), 'the row menu'));
    const confirm = await waitFor(() => byRole(page.root, 'alertdialog'));
    await press(byRole(confirm, 'button', 'Delete'));
    await waitFor(() => page.api.calls('DELETE /physio/settings/categories/:id').length === 1);
    expect(page.api.last('DELETE /physio/settings/categories/:id')?.url).toBe('/physio/settings/categories/c1');
  });
});
