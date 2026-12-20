// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, invalid } from '@/test/api';
import { byLabel, byRole, hasText, press, typeInto, waitFor, waitForGone } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { RemindersForm } from './RemindersTab';

const preview = {
  sample_date: 'Nov 22, 2026',
  sample_time: '2:30 PM',
  sample_date_ar: '22 تشرين الثاني 2026',
  sample_time_ar: '2:30 م',
  therapist_name: 'Dr. Maya',
  locations: [
    { id: 'loc-1', name: 'Hamra clinic', location_line: '123 Hamra Street, Beirut', phone_line: '+961 70 111 111' },
    { id: 'loc-2', name: 'Achrafieh', location_line: 'Not set', phone_line: '+961 70 222 333' },
  ],
};
const reminders = { mode: 'relative', time: '18:00', display_name: 'Dr. Maya', timezone_label: 'Beirut (UTC+2)', preview };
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
    expect(bodyOf(page.api.last('PUT /physio/settings/reminders'))).toEqual({ reminder_mode: 'relative', reminder_time: null, reminder_display_name: 'Dr. Maya' });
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
    expect(bodyOf(page.api.last('PUT /physio/settings/reminders'))).toEqual({ reminder_mode: 'fixed_time', reminder_time: '08:30', reminder_display_name: 'Maya Physio' });
  });

  it('shows a timing error even when there is no daily time field', async () => {
    const page = await renderPage(<RemindersForm reminders={reminders} therapistName="Rana Haddad" />, {
      routes: { 'PUT /physio/settings/reminders': invalid({ reminder_mode: ['Select a reminder mode.'] }) },
    });
    await confirmSave(page.root);
    await waitFor(() => hasText(page.root, 'Select a reminder mode.'));
  });

  it('shows a 422 under the time', async () => {
    const page = await renderPage(<RemindersForm reminders={{ ...reminders, mode: 'fixed_time' }} therapistName="Rana Haddad" />, {
      routes: { 'PUT /physio/settings/reminders': invalid({ reminder_time: ['Pick a time between 07:00 and 21:00.'] }) },
    });

    await confirmSave(page.root);
    await waitFor(() => hasText(page.root, 'Pick a time between 07:00 and 21:00.'));
    await waitForGone(() => byRole(page.root, 'alertdialog'), 'the confirm to close');
  });

  it('previews the message beside the settings, with the clinic address and a Clinic / Private switch', async () => {
    const page = await renderPage(<RemindersForm reminders={reminders} therapistName="Rana Haddad" />, { routes });
    const message = page.root.querySelector('[data-preview-message]') as HTMLElement;

    expect(hasText(page.root, 'Preview')).toBe(true);
    expect(hasText(message, '123 Hamra Street, Beirut')).toBe(true);
    expect(hasText(message, '+961 70 111 111')).toBe(true);
    expect(hasText(message, 'Nov 22, 2026')).toBe(true);
    expect(hasText(message, 'Please arrive on time.')).toBe(true);
    expect(page.root.querySelector('[data-preview-button="map"]')).not.toBeNull();

    await press(byRole(page.root, 'radio', 'Private'));
    expect(hasText(message, 'Please be ready on time.')).toBe(true);
    expect(hasText(message, 'Location:')).toBe(false);
    expect(page.root.querySelector('[data-preview-button="map"]')).toBeNull();
    expect(page.root.querySelector('[data-preview-button="contact"]')).not.toBeNull();
  });

  it('follows the location select and the typed name, falling back to the saved name when it is empty', async () => {
    const page = await renderPage(<RemindersForm reminders={reminders} therapistName="Rana Haddad" />, { routes });
    const message = page.root.querySelector('[data-preview-message]') as HTMLElement;

    await typeInto(byLabel(page.root, /^Name on the message/) as HTMLInputElement, 'Dr. Rana');
    expect(hasText(message, 'Dr. Rana')).toBe(true);
    await typeInto(byLabel(page.root, /^Name on the message/) as HTMLInputElement, '');
    expect(hasText(message, 'Dr. Maya')).toBe(true);

    const select = byLabel(page.root, /^Preview location/) as HTMLSelectElement;
    select.value = 'loc-2';
    select.dispatchEvent(new Event('change', { bubbles: true }));
    await waitFor(() => hasText(message, '+961 70 222 333'));
    expect(hasText(message, 'Not set')).toBe(true);
  });

  it('asks for a location when there is none to preview', async () => {
    const page = await renderPage(<RemindersForm reminders={{ ...reminders, preview: { ...preview, locations: [] } }} therapistName="Rana Haddad" />, { routes });

    expect(hasText(page.root, 'Add a clinic location to preview')).toBe(true);
    expect(page.root.querySelector('[data-preview-message]')).toBeNull();
  });
});
