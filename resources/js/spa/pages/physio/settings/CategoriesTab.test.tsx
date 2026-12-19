// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, type RecordedRequest } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, press, typeInto, waitFor, waitForGone } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { SettingsCategory } from '../../../lib/api/physio/settings';
import { CategoriesPanel } from './CategoriesTab';

const category = (id: string, name: string, isSystem = false, transactionCount = 0): SettingsCategory => ({ id, name, isSystem, transactionCount });

const income = [
  category('c1', 'Home visits'),
  category('c2', 'Workshops', false, 4),
  ...['Sessions', 'Packages', 'Assessments', 'Products', 'Insurance', 'Other income'].map((name, index) => category(`s${index}`, name, true, 3)),
];
const expense = [category('e1', 'Rent'), category('e2', 'Utilities', true)];

const list = (request: RecordedRequest) => ({ data: { type: request.params?.type, rows: request.params?.type === 'expense' ? expense : income } });

const open = (rows: (request: RecordedRequest) => unknown = list) =>
  renderPage(<CategoriesPanel />, {
    routes: {
      'GET /physio/settings/categories': rows,
      'POST /physio/settings/categories': { data: { rows: income } },
      'PUT /physio/settings/categories/:id': { data: { rows: income } },
      'DELETE /physio/settings/categories/:id': { data: { rows: income } },
    },
  });

describe('CategoriesPanel', () => {
  it('lists custom categories first, four system ones, and the rest on request', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Home visits'));

    expect(page.api.last('GET /physio/settings/categories')?.params).toEqual({ type: 'income' });
    expect(hasText(page.root, 'Assessments')).toBe(true);
    expect(hasText(page.root, 'Insurance')).toBe(false);
    expect(allByRole(page.root, 'row').map((row) => row.textContent).filter((text) => text?.includes('Home visits'))).toHaveLength(1);

    await press(byRole(page.root, 'button', 'Show all (2 more)'));
    expect(hasText(page.root, 'Insurance')).toBe(true);
    await press(byRole(page.root, 'button', 'Show less'));
    expect(hasText(page.root, 'Insurance')).toBe(false);
  });

  it('shows the type, source, transaction count and locked state of each row', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Home visits'));

    expect(Array.from(page.root.querySelectorAll('th')).map((cell) => cell.textContent)).toEqual(['Name', 'Type', 'Source', 'Transactions', 'Actions']);
    expect(hasText(page.root, 'Custom')).toBe(true);
    expect(hasText(page.root, 'System')).toBe(true);
    expect(hasText(page.root, 'Locked')).toBe(true);
    expect(byRole(page.root, 'button', 'More actions for Sessions')).toBeNull();
  });

  it('filters by type from the funnel popover', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Home visits'));
    const funnel = byRole(page.root, 'button', 'Category type');
    expect(funnel?.textContent).toBe('Income');

    await press(funnel);
    await choose(await waitFor(() => byLabel(page.root, 'Filter categories by type')), 'expense');

    await waitFor(() => hasText(page.root, 'Rent'));
    expect(page.api.last('GET /physio/settings/categories')?.params).toEqual({ type: 'expense' });
    expect(byRole(page.root, 'button', 'Category type')?.textContent).toBe('Expense');
    expect(byRole(page.root, 'button', /^Show all/)).toBeNull();
  });

  it('says when a type has no categories', async () => {
    const page = await open(() => ({ data: { type: 'income', rows: [] } }));

    await waitFor(() => hasText(page.root, 'No categories found'));
    expect(hasText(page.root, 'No categories for this type yet.')).toBe(true);
  });

  it('adds a category of the chosen type', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Home visits'));

    await press(byRole(page.root, 'button', 'Add category'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog'));
    expect(hasText(dialog, 'Add or update a custom category for your transactions.')).toBe(true);
    expect((byLabel(dialog, /^Type/) as HTMLSelectElement).value).toBe('income');
    await choose(byLabel(dialog, /^Type/), 'expense');
    await typeInto(byLabel(dialog, /^Name/), 'Workshops');
    await press(byRole(dialog, 'button', 'Add category'));

    await waitFor(() => page.api.calls('POST /physio/settings/categories').length === 1);
    expect(bodyOf(page.api.last('POST /physio/settings/categories'))).toEqual({ name: 'Workshops', type: 'expense' });
    await waitFor(() => byRole(page.root, 'button', 'Category type')?.textContent === 'Expense');
    expect(page.api.last('GET /physio/settings/categories')?.params).toEqual({ type: 'expense' });
  });

  it('renames a custom category with a read-only type', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Home visits'));

    await press(byRole(page.root, 'button', 'Edit category Home visits'));
    const form = await waitFor(() => byRole(page.root, 'dialog'));
    expect(byLabel(form, /^Type/)).toBeNull();
    expect((byLabel(form, /^Name/) as HTMLInputElement).value).toBe('Home visits');
    await typeInto(byLabel(form, /^Name/), 'House calls');
    await press(byRole(form, 'button', 'Save changes'));

    await waitFor(() => page.api.calls('PUT /physio/settings/categories/:id').length === 1);
    expect(page.api.last('PUT /physio/settings/categories/:id')?.url).toBe('/physio/settings/categories/c1');
    expect(bodyOf(page.api.last('PUT /physio/settings/categories/:id'))).toEqual({ name: 'House calls' });
  });

  it('disables delete for a category with transactions and deletes one without after confirming', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Home visits'));
    const [free, used] = allByRole(page.root, 'button', /^Delete category /);
    expect((used as HTMLButtonElement).disabled).toBe(true);
    expect(used.getAttribute('title')).toBe('Cannot delete — this category has transactions.');
    expect((free as HTMLButtonElement).disabled).toBe(false);

    await press(free);
    const confirm = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(confirm, 'Delete Category')).toBe(true);
    expect(confirm.textContent).toContain('Are you sure you want to delete Home visits? This action cannot be undone.');
    await press(byRole(confirm, 'button', 'Delete'));

    await waitFor(() => page.api.calls('DELETE /physio/settings/categories/:id').length === 1);
    expect(page.api.last('DELETE /physio/settings/categories/:id')?.url).toBe('/physio/settings/categories/c1');
    await waitForGone(() => byRole(page.root, 'alertdialog'));
  });
});
