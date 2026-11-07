// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, invalid } from '@/test/api';
import { byLabel, byRole, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { RemindersForm } from './RemindersTab';

const reminders = { mode: 'relative', time: '18:00', display_name: 'Dr. Maya', timezone_label: 'Beirut (UTC+2)' };

describe('RemindersForm', () => {
  it('sends 24 hours before without a time', async () => {
    const page = await renderPage(<RemindersForm reminders={reminders} />, { routes: { 'PUT /physio/settings/reminders': { data: { saved: true } } } });
    expect(hasText(page.root, 'In your practice time zone: Beirut (UTC+2)')).toBe(true);
    expect(byLabel(page.root, /^Daily send time/)).toBeNull();

    await press(byRole(page.root, 'button', 'Save'));

    await waitFor(() => page.api.calls('PUT /physio/settings/reminders').length === 1);
    expect(bodyOf(page.api.last('PUT /physio/settings/reminders'))).toEqual({ formReminderMode: 'relative', formReminderTime: null, formReminderDisplayName: 'Dr. Maya' });
  });

  it('sends at a fixed daily time with the name on the message', async () => {
    const page = await renderPage(<RemindersForm reminders={reminders} />, { routes: { 'PUT /physio/settings/reminders': { data: { saved: true } } } });

    await press(byRole(page.root, 'radio', 'Fixed daily time'));
    await typeInto(byLabel(page.root, /^Daily send time/), '08:30');
    await typeInto(byLabel(page.root, /^Name on the message/), 'Maya Physio');
    await press(byRole(page.root, 'button', 'Save'));

    await waitFor(() => page.api.calls('PUT /physio/settings/reminders').length === 1);
    expect(bodyOf(page.api.last('PUT /physio/settings/reminders'))).toEqual({ formReminderMode: 'fixed_time', formReminderTime: '08:30', formReminderDisplayName: 'Maya Physio' });
  });

  it('shows a 422 under the time', async () => {
    const page = await renderPage(<RemindersForm reminders={{ ...reminders, mode: 'fixed_time' }} />, {
      routes: { 'PUT /physio/settings/reminders': invalid({ formReminderTime: ['Pick a time between 07:00 and 21:00.'] }) },
    });

    await press(byRole(page.root, 'button', 'Save'));
    await waitFor(() => hasText(page.root, 'Pick a time between 07:00 and 21:00.'));
  });
});
