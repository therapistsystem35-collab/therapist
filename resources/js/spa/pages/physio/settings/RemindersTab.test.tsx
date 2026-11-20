// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, invalid } from '@/test/api';
import { byLabel, byRole, hasText, press, typeInto, waitFor, waitForGone } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { RemindersForm } from './RemindersTab';

const reminders = { mode: 'relative', time: '18:00', display_name: 'Dr. Maya', timezone_label: 'Beirut (UTC+2)' };
const routes = { 'PUT /physio/settings/reminders': { data: { saved: true } } };

async function confirmSave(root: HTMLElement) {
  await press(byRole(root, 'button', 'Save'));
  const dialog = await waitFor(() => byRole(root, 'alertdialog'));
  expect(hasText(dialog, 'Save changes?')).toBe(true);
  expect(hasText(dialog, 'WhatsApp reminders')).toBe(true);
  await press(byRole(dialog, 'button', 'Confirm save'));
}

describe('RemindersForm', () => {
  it('asks before saving 24 hours before, then sends it without a time', async () => {
    const page = await renderPage(<RemindersForm reminders={reminders} therapistName="Rana Haddad" />, { routes });
    expect(byLabel(page.root, /^Daily send time/)).toBeNull();
    expect(byRole(page.root, 'radio', '24 hours before')?.getAttribute('aria-checked')).toBe('true');

    await press(byRole(page.root, 'button', 'Save'));
    expect(page.api.calls('PUT /physio/settings/reminders')).toHaveLength(0);
    await press(byRole(await waitFor(() => byRole(page.root, 'alertdialog')), 'button', 'Confirm save'));

    await waitFor(() => page.api.calls('PUT /physio/settings/reminders').length === 1);
    expect(bodyOf(page.api.last('PUT /physio/settings/reminders'))).toEqual({ formReminderMode: 'relative', formReminderTime: null, formReminderDisplayName: 'Dr. Maya' });
    await waitForGone(() => byRole(page.root, 'alertdialog'), 'the confirm to close');
  });

  it('shows the profile name as the placeholder of the message name', async () => {
    const page = await renderPage(<RemindersForm reminders={reminders} therapistName="Rana Haddad" />, { routes });

    expect(byLabel(page.root, /^Name on the message/)?.getAttribute('placeholder')).toBe('Rana Haddad');
  });

  it('asks before changing the timing, and only updates the form', async () => {
    const page = await renderPage(<RemindersForm reminders={reminders} therapistName="Rana Haddad" />, { routes });

    await press(byRole(page.root, 'radio', 'Fixed daily time'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(dialog, 'Change reminder timing?')).toBe(true);
    expect(hasText(dialog, 'This applies to all patients with upcoming appointments.')).toBe(true);
    expect(hasText(dialog, 'This only updates the form. Click Save to apply it to unsent reminders.')).toBe(true);

    await press(byRole(dialog, 'button', 'Cancel'));
    await waitForGone(() => byRole(page.root, 'alertdialog'));
    expect(byRole(page.root, 'radio', '24 hours before')?.getAttribute('aria-checked')).toBe('true');
    expect(byLabel(page.root, /^Daily send time/)).toBeNull();

    await press(byRole(page.root, 'radio', 'Fixed daily time'));
    await press(byRole(await waitFor(() => byRole(page.root, 'alertdialog')), 'button', 'Change timing'));
    await waitFor(() => byLabel(page.root, /^Daily send time/));
    expect(byRole(page.root, 'radio', 'Fixed daily time')?.getAttribute('aria-checked')).toBe('true');
    expect(hasText(page.root, 'In your practice time zone: Beirut (UTC+2)')).toBe(true);
    expect(page.api.calls('PUT /physio/settings/reminders')).toHaveLength(0);
  });

  it('does nothing when the current option is picked again', async () => {
    const page = await renderPage(<RemindersForm reminders={reminders} therapistName="Rana Haddad" />, { routes });

    await press(byRole(page.root, 'radio', '24 hours before'));

    expect(byRole(page.root, 'alertdialog')).toBeNull();
  });

  it('sends at a fixed daily time with the name on the message', async () => {
    const page = await renderPage(<RemindersForm reminders={reminders} therapistName="Rana Haddad" />, { routes });

    await press(byRole(page.root, 'radio', 'Fixed daily time'));
    await press(byRole(await waitFor(() => byRole(page.root, 'alertdialog')), 'button', 'Change timing'));
    await waitForGone(() => byRole(page.root, 'alertdialog'));
    await typeInto(byLabel(page.root, /^Daily send time/), '08:30');
    await typeInto(byLabel(page.root, /^Name on the message/), 'Maya Physio');
    await confirmSave(page.root);

    await waitFor(() => page.api.calls('PUT /physio/settings/reminders').length === 1);
    expect(bodyOf(page.api.last('PUT /physio/settings/reminders'))).toEqual({ formReminderMode: 'fixed_time', formReminderTime: '08:30', formReminderDisplayName: 'Maya Physio' });
  });

  it('shows a 422 under the time', async () => {
    const page = await renderPage(<RemindersForm reminders={{ ...reminders, mode: 'fixed_time' }} therapistName="Rana Haddad" />, {
      routes: { 'PUT /physio/settings/reminders': invalid({ formReminderTime: ['Pick a time between 07:00 and 21:00.'] }) },
    });

    await confirmSave(page.root);
    await waitFor(() => hasText(page.root, 'Pick a time between 07:00 and 21:00.'));
    await waitForGone(() => byRole(page.root, 'alertdialog'), 'the confirm to close');
  });
});
