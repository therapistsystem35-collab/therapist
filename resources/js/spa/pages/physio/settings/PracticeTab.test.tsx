// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, invalid, type Handler } from '@/test/api';
import { allByRole, byLabel, byRole, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { PracticeForm } from './PracticeTab';
import { settingsPayload } from './testing';

const open = (extra: Parameters<typeof settingsPayload>[0] = {}, routes: Record<string, Handler> = {}) =>
  renderPage(<PracticeForm payload={settingsPayload(extra)} />, {
    routes: { 'PUT /physio/settings/currency': { data: { lbp_rate: '90,000' } }, 'PUT /physio/settings/timezone': { data: { timezone: 'Asia/Dubai', reminders_rearmed: 0 } }, ...routes },
  });

async function confirm(root: HTMLElement, section: string) {
  const dialog = await waitFor(() => byRole(root, 'alertdialog'), 'the save confirm');
  expect(hasText(dialog, 'Save changes?')).toBe(true);
  expect(hasText(dialog, `Apply changes to ${section}?`)).toBe(true);
  expect(hasText(dialog, 'These values will be persisted. You can change them again at any time.')).toBe(true);
  await press(byRole(dialog, 'button', 'Confirm save'));
}

describe('PracticeForm', () => {
  it('lists Currency, Time zone and Storage as cards', async () => {
    const page = await open({ storage: { used_label: '1 GB of 10 GB', used_percent: 10, status: 'normal', used_compact: '1 GB', file_count: 3, remaining_label: '9 GB' } });

    expect(allByRole(page.root, 'heading').map((heading) => heading.textContent)).toEqual(['Currency', 'Time zone', 'Storage']);
  });

  it('types the LBP rate with thousands separators and saves it after confirming', async () => {
    const page = await open();

    const input = byLabel(page.root, /^LBP rate/) as HTMLInputElement;
    expect(input.value).toBe('89,500');
    expect(hasText(page.root, '1 USD =')).toBe(true);
    expect(hasText(page.root, 'L.L')).toBe(true);
    await typeInto(input, '90000');
    expect(input.value).toBe('90,000');
    await press(byRole(page.root, 'button', 'Save rate'));
    expect(page.api.calls('PUT /physio/settings/currency')).toHaveLength(0);
    await confirm(page.root, 'Currency');

    await waitFor(() => page.api.calls('PUT /physio/settings/currency').length === 1);
    expect(bodyOf(page.api.last('PUT /physio/settings/currency'))).toEqual({ lbp_rate: '90,000' });
  });

  it('formats Arabic digits and keeps a separate time zone change unsaved after saving the rate', async () => {
    const page = await open();
    const input = byLabel(page.root, /^LBP rate/) as HTMLInputElement;
    await typeInto(input, '٩٠٠٠٠');
    expect(input.value).toBe('90,000');
    await press(byRole(page.root, 'combobox', /Beirut/));
    await press(await waitFor(() => byRole(page.root, 'option', /Dubai/)));
    await press(byRole(page.root, 'button', 'Save rate'));
    await confirm(page.root, 'Currency');
    await waitFor(() => !byRole(page.root, 'alertdialog'));
    await page.visit('/another-page');
    expect(hasText(await waitFor(() => byRole(page.root, 'alertdialog')), 'Leave without saving?')).toBe(true);
  });

  it('shows the rate 422 under the field', async () => {
    const page = await open({}, { 'PUT /physio/settings/currency': invalid({ lbp_rate: ['The rate must be a whole number.'] }) });

    await press(byRole(page.root, 'button', 'Save rate'));
    await confirm(page.root, 'Currency');
    await waitFor(() => hasText(page.root, 'The rate must be a whole number.'));
  });

  it('picks the practice time zone from a searchable list and saves it after confirming', async () => {
    const page = await open();

    const trigger = byRole(page.root, 'combobox', /Beirut/);
    expect(trigger?.id).toBe('settings-timezone');
    expect(hasText(page.root, 'Sets reminder times without moving existing appointments.')).toBe(true);
    await press(trigger);
    const search = await waitFor(() => byRole(page.root, 'combobox', 'Search country or city'), 'the search box');
    await typeInto(search, 'dubai');
    expect(allByRole(page.root, 'option')).toHaveLength(1);
    await press(byRole(page.root, 'option', /Dubai/));
    await press(byRole(page.root, 'button', 'Save time zone'));
    expect(page.api.calls('PUT /physio/settings/timezone')).toHaveLength(0);
    await confirm(page.root, 'Practice time zone');

    await waitFor(() => page.api.calls('PUT /physio/settings/timezone').length === 1);
    expect(bodyOf(page.api.last('PUT /physio/settings/timezone'))).toEqual({ timezone: 'Asia/Dubai' });
  });

  it('shows storage use, and warns near and at the limit', async () => {
    const storage = { used_label: '9.1 GB of 10 GB', used_percent: 91, status: 'warning', used_compact: '9.1 GB', file_count: 1250, remaining_label: '0.9 GB' };
    const warning = await open({ storage });
    expect(hasText(warning.root, '9.1 GB of 10 GB')).toBe(true);
    expect(hasText(warning.root, 'You are approaching your storage limit.')).toBe(true);
    warning.unmount();

    const full = await open({ storage: { ...storage, used_percent: 100, status: 'full' } });
    expect(hasText(full.root, 'Your storage is full.')).toBe(true);
    full.unmount();

    const none = await open({ storage: null });
    expect(hasText(none.root, 'Storage')).toBe(false);
  });
});
