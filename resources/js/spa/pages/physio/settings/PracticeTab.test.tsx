// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, invalid, type Handler } from '@/test/api';
import { byLabel, byRole, choose, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { PracticeForm } from './PracticeTab';
import { settingsPayload } from './testing';

const open = (extra: Parameters<typeof settingsPayload>[0] = {}, routes: Record<string, Handler> = {}) =>
  renderPage(<PracticeForm payload={settingsPayload(extra)} />, {
    routes: { 'PUT /physio/settings/currency': { data: { lbp_rate: '90,000' } }, 'PUT /physio/settings/timezone': { data: { timezone: 'Asia/Dubai', reminders_rearmed: 0 } }, ...routes },
  });

describe('PracticeForm', () => {
  it('previews and saves the LBP rate', async () => {
    const page = await open();

    await typeInto(byLabel(page.root, /^LBP rate/), '90,000');
    expect(hasText(page.root, '1 USD = 90,000 L.L')).toBe(true);
    await press(byRole(page.root, 'button', 'Save rate'));

    await waitFor(() => page.api.calls('PUT /physio/settings/currency').length === 1);
    expect(bodyOf(page.api.last('PUT /physio/settings/currency'))).toEqual({ lbp_rate: '90,000' });
  });

  it('shows the rate 422 under the field', async () => {
    const page = await open({}, { 'PUT /physio/settings/currency': invalid({ lbp_rate: ['The rate must be a whole number.'] }) });

    await press(byRole(page.root, 'button', 'Save rate'));
    await waitFor(() => hasText(page.root, 'The rate must be a whole number.'));
  });

  it('saves the practice time zone', async () => {
    const page = await open();

    await choose(byLabel(page.root, /^Practice time zone/), 'Asia/Dubai');
    await press(byRole(page.root, 'button', 'Save time zone'));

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
