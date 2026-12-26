// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { bodyOf, invalid, reply } from '@/test/api';
import { byLabel, byRole, flush, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { SystemSettingsPage } from './SystemSettings';

/*
 * Characterisation test (UI standardization, Phase 6) for the Settings pilot, admin system settings: what loads,
 * the confirmation before every save, the payload of each save, and the password and backup flows. `section()`
 * finds a section by its title; where the password form lives is the only thing the redesign changes.
 */

const URL = '/admin-dashboard/settings';
const SETTINGS = 'GET /admin/settings';

const settings = () => ({
  data: {
    general: { maintenance_mode: false, plans_purchase_enabled: true, whatsapp_reminders_enabled: false },
    notifications: { payment_reminder: false, expiry_reminders: true },
    activation_limits: { activation_sends_per_therapist_per_hour: 30, activation_sends_per_patient_per_15min: 3 },
    profile: { email: 'admin@example.test', phone: '+96170111222' },
    phone_countries: [{ iso: 'LB', name: 'Lebanon', dial: '961', flag: '', example: '70 123 456', pinned: true }],
  },
});

/** The sidebar entries in order: their `?section=` id and their title. Only the chosen section is on the page. */
const SECTIONS = [
  ['general', 'General settings'],
  ['booking', 'Online booking'],
  ['appearance', 'Appearance'],
  ['notifications', 'Notifications'],
  ['activation', 'Activation limits'],
  ['profile', 'Profile'],
  ['password', 'Password'],
  ['data', 'Data export'],
] as const;
const TITLE = Object.fromEntries(SECTIONS) as Record<string, string>;

async function open(routes: Record<string, unknown> = {}, start = 'general') {
  const page = await renderPage(<SystemSettingsPage />, { path: `${URL}?section=${start}`, panel: 'admin', routes: { [SETTINGS]: settings(), ...routes } as never });
  await waitFor(() => byRole(page.root, 'heading', TITLE[start]), 'the settings section');
  await flush();
  return page;
}

const section = (page: { root: HTMLElement }, title: string) => byRole(page.root, 'heading', title)?.closest('section') as HTMLElement;
/** Opens another section from the sidebar. */
async function goTo(page: { root: HTMLElement }, title: string) {
  await press(byRole(page.root, 'button', title));
  await waitFor(() => byRole(page.root, 'heading', title), `the ${title} section`);
}
/** Where the password form is: its own section. */
const passwordSection = (page: { root: HTMLElement }) => section(page, 'Password');
/** The two password boxes, new then confirm (today they have no accessible label, so they are found by type). */
const passwordBoxes = (form: HTMLElement) => Array.from(form.querySelectorAll('input[type="password"]')) as HTMLInputElement[];

/** Presses Save in a section, and returns the confirmation dialog it opens (null when the form refused to submit). */
async function save(page: { root: HTMLElement }, title: string) {
  await press(byRole(section(page, title), 'button', 'Save'));
  await flush();
  return byRole(page.root, 'alertdialog', 'Save changes?');
}

describe('admin system settings: loading', () => {
  it('loads the settings into every form and titles the page', async () => {
    const page = await open();

    expect(page.meta().title).toBe('Settings');
    expect(byRole(section(page, 'General settings'), 'switch', 'Plans purchasing')?.getAttribute('aria-checked')).toBe('true');
    expect(byRole(section(page, 'Maintenance mode'), 'switch', 'Maintenance mode')?.getAttribute('aria-checked')).toBe('false');
    await goTo(page, 'Profile');
    expect((byLabel(section(page, 'Profile'), /^Email/) as HTMLInputElement).value).toBe('admin@example.test');
    await goTo(page, 'Activation limits');
    expect((byLabel(section(page, 'Activation limits'), /^Per therapist per hour/) as HTMLInputElement).value).toBe('30');
  });

  it('shows a retryable error when the settings fail to load', async () => {
    const page = await renderPage(<SystemSettingsPage />, { path: URL, panel: 'admin', routes: { [SETTINGS]: reply(500, {}) } });

    await waitFor(() => byRole(page.root, 'alert'));
    page.api.on(SETTINGS, settings());
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => byRole(page.root, 'heading', 'General settings'));
  });
});

describe('admin system settings: general and notifications', () => {
  it('asks before saving, names the section, and sends nothing until it is confirmed', async () => {
    const page = await open({ 'PUT /admin/settings/general': { data: { maintenance_mode: true, plans_purchase_enabled: true, whatsapp_reminders_enabled: false } } });

    await press(byRole(section(page, 'Maintenance mode'), 'switch', 'Maintenance mode'));
    const ask = await save(page, 'Maintenance mode');
    expect(hasText(ask as HTMLElement, 'Maintenance mode')).toBe(true);
    expect(page.api.calls('PUT /admin/settings/general')).toHaveLength(0);

    await press(byRole(ask as HTMLElement, 'button', 'Confirm save'));
    await waitFor(() => page.api.last('PUT /admin/settings/general'));
    expect(page.api.last('PUT /admin/settings/general')?.data).toEqual({ maintenance_mode: true, plans_purchase_enabled: true, whatsapp_reminders_enabled: false });
  });

  it('sends nothing when the confirmation is cancelled', async () => {
    const page = await open({ 'PUT /admin/settings/general': {} });

    await press(byRole(section(page, 'General settings'), 'switch', 'Plans purchasing'));
    const ask = await save(page, 'General settings');
    await key(ask, 'Escape');
    await waitFor(() => byRole(page.root, 'alertdialog') === null, 'the confirmation to close');

    expect(page.api.calls('PUT /admin/settings/general')).toHaveLength(0);
  });

  it('lets only expiry reminders be changed, and marks the other two as coming soon', async () => {
    const page = await open({ 'PUT /admin/settings/notifications': { data: { payment_reminder: false, expiry_reminders: false } } }, 'notifications');
    const notifications = section(page, 'Notifications');

    const switches = Array.from(notifications.querySelectorAll('[role="switch"]'));
    expect(switches.filter((item) => item.hasAttribute('disabled') || item.getAttribute('aria-disabled') === 'true')).toHaveLength(2);
    expect(hasText(notifications, 'Coming soon')).toBe(true);

    await press(switches.find((item) => !item.hasAttribute('disabled')));
    const ask = await save(page, 'Notifications');
    await press(byRole(ask as HTMLElement, 'button', 'Confirm save'));
    await waitFor(() => page.api.last('PUT /admin/settings/notifications'));
    expect(page.api.last('PUT /admin/settings/notifications')?.data).toEqual({ payment_reminder: false, expiry_reminders: false });
  });
});

describe('admin system settings: online booking', () => {
  const withBooking = (onlineBooking: boolean) => {
    const loaded = settings();
    return { data: { ...loaded.data, general: { ...loaded.data.general, maintenance_mode: true, online_booking_enabled: onlineBooking } } };
  };

  it('pauses online booking from its own card, sending the other General values as last saved', async () => {
    const page = await open({
      [SETTINGS]: withBooking(true),
      'PUT /admin/settings/general': { data: { maintenance_mode: true, plans_purchase_enabled: true, whatsapp_reminders_enabled: false, online_booking_enabled: false } },
    }, 'booking');
    const card = section(page, 'Online booking');
    const toggle = byRole(card, 'switch', 'Accept new online bookings');

    expect(toggle?.getAttribute('aria-checked')).toBe('true');
    expect(byRole(card, 'button', 'Save')?.hasAttribute('disabled')).toBe(true);

    await press(toggle);
    const ask = await save(page, 'Online booking');
    expect(hasText(ask as HTMLElement, 'Online booking')).toBe(true);
    await press(byRole(ask as HTMLElement, 'button', 'Confirm save'));
    await waitFor(() => page.api.last('PUT /admin/settings/general'));

    expect(page.api.last('PUT /admin/settings/general')?.data).toEqual({ maintenance_mode: true, plans_purchase_enabled: true, whatsapp_reminders_enabled: false, online_booking_enabled: false });
  });

  it('never sends an unsaved booking change with the General card', async () => {
    const page = await open({
      [SETTINGS]: withBooking(true),
      'PUT /admin/settings/general': { data: { maintenance_mode: true, plans_purchase_enabled: false, whatsapp_reminders_enabled: false, online_booking_enabled: true } },
    }, 'booking');

    await press(byRole(section(page, 'Online booking'), 'switch', 'Accept new online bookings'));
    await goTo(page, 'General settings');
    await press(byRole(section(page, 'General settings'), 'switch', 'Plans purchasing'));
    const ask = await save(page, 'General settings');
    await press(byRole(ask as HTMLElement, 'button', 'Confirm save'));
    await waitFor(() => page.api.last('PUT /admin/settings/general'));

    expect(page.api.last('PUT /admin/settings/general')?.data).toEqual({ maintenance_mode: true, plans_purchase_enabled: false, whatsapp_reminders_enabled: false, online_booking_enabled: true });
    await goTo(page, 'Online booking');
    expect(byRole(section(page, 'Online booking'), 'switch', 'Accept new online bookings')?.getAttribute('aria-checked')).toBe('false');
  });
});

describe('admin system settings: cards', () => {
  it('keeps each Save off until its own section changes', async () => {
    const page = await open();
    const saveOf = (title: string) => byRole(section(page, title), 'button', 'Save');

    expect(saveOf('General settings')?.hasAttribute('disabled')).toBe(true);
    expect(saveOf('Maintenance mode')?.hasAttribute('disabled')).toBe(true);
    await press(byRole(section(page, 'General settings'), 'switch', 'Plans purchasing'));
    expect(saveOf('General settings')?.hasAttribute('disabled')).toBe(false);
    expect(saveOf('Maintenance mode')?.hasAttribute('disabled')).toBe(true);
  });

  it('names every toggle and says what it does in one line', async () => {
    const page = await open();

    expect(hasText(section(page, 'Maintenance mode'), 'While on, only admins can use TheraLink.')).toBe(true);
    expect(hasText(section(page, 'General settings'), 'Show waiting list on homepage')).toBe(false);
  });

  it('labels the phone number box in the profile', async () => {
    const page = await open({}, 'profile');

    expect(byLabel(section(page, 'Profile'), /^Phone number/)?.getAttribute('type')).toBe('tel');
  });
});

describe('admin system settings: profile and limits', () => {
  it('saves the profile after a confirmation, and shows a server message on its field', async () => {
    const page = await open({ 'PUT /admin/settings/profile': invalid({ email: ['That email is already used.'] }) }, 'profile');

    await typeInto(byLabel(section(page, 'Profile'), /^Email/), 'new@example.test');
    const ask = await save(page, 'Profile');
    await press(byRole(ask as HTMLElement, 'button', 'Confirm save'));

    await waitFor(() => page.api.last('PUT /admin/settings/profile'));
    expect(page.api.last('PUT /admin/settings/profile')?.data).toEqual({ email: 'new@example.test', phone: '+96170111222' });
    await waitFor(() => hasText(page.root, 'That email is already used.'));
  });

  it('does not open the confirmation for an invalid form', async () => {
    const page = await open({ 'PUT /admin/settings/profile': {} }, 'profile');

    await typeInto(byLabel(section(page, 'Profile'), /^Email/), 'not-an-email');
    const ask = await save(page, 'Profile');

    expect(ask).toBeNull();
    expect(page.api.calls('PUT /admin/settings/profile')).toHaveLength(0);
  });

  it('saves the activation limits as numbers', async () => {
    const page = await open({ 'PUT /admin/settings/activation-limits': { data: { activation_sends_per_therapist_per_hour: 10, activation_sends_per_patient_per_15min: 3 } } }, 'activation');

    await typeInto(byLabel(section(page, 'Activation limits'), /^Per therapist per hour/), '10');
    const ask = await save(page, 'Activation limits');
    await press(byRole(ask as HTMLElement, 'button', 'Confirm save'));

    await waitFor(() => page.api.last('PUT /admin/settings/activation-limits'));
    expect(page.api.last('PUT /admin/settings/activation-limits')?.data).toEqual({ activation_sends_per_therapist_per_hour: 10, activation_sends_per_patient_per_15min: 3 });
  });
});

describe('admin system settings: password and backup', () => {
  it('changes the password only after a confirmation, then clears the fields', async () => {
    const page = await open({ 'PUT /admin/settings/password': {} }, 'password');
    const form = passwordSection(page);

    await typeInto(passwordBoxes(form)[0], 'new-secret-1');
    await typeInto(passwordBoxes(form)[1], 'new-secret-1');
    await press(byRole(form, 'button', 'Change password'));
    const ask = await waitFor(() => byRole(page.root, 'alertdialog', 'Change password?'), 'the password confirmation');
    expect(page.api.calls('PUT /admin/settings/password')).toHaveLength(0);

    await press(byRole(ask, 'button', 'Confirm change'));
    await waitFor(() => page.api.last('PUT /admin/settings/password'));
    expect(page.api.last('PUT /admin/settings/password')?.data).toEqual({ password: 'new-secret-1', confirm_password: 'new-secret-1' });
    await waitFor(() => passwordBoxes(passwordSection(page))[0].value === '', 'the fields to clear');
  });

  it('requires both password fields and at least eight characters (the browser enforces it before the confirmation opens)', async () => {
    const page = await open({}, 'password');

    for (const box of passwordBoxes(passwordSection(page))) {
      expect(box.required).toBe(true);
      expect(box.minLength).toBe(8);
      expect(box.autocomplete).toBe('new-password');
    }
  });

  it('offers a show button on each password field', async () => {
    const page = await open({}, 'password');

    expect(byRole(passwordSection(page), 'button', 'Show password')).not.toBeNull();
  });

  it('downloads a backup only after a confirmation with the admin password', async () => {
    const page = await open({ 'POST /admin/settings/database-backup': new Blob(['x']) }, 'data');

    await press(byRole(page.root, 'button', 'Download database backup'));
    const ask = await waitFor(() => byRole(page.root, 'alertdialog', 'Download database backup?'), 'the backup confirmation');
    expect(page.api.calls('POST /admin/settings/database-backup')).toHaveLength(0);

    await key(ask, 'Escape');
    await waitFor(() => byRole(page.root, 'alertdialog') === null, 'the confirmation to close');
    expect(page.api.calls('POST /admin/settings/database-backup')).toHaveLength(0);

    await press(byRole(page.root, 'button', 'Download database backup'));
    const again = await waitFor(() => byRole(page.root, 'alertdialog', 'Download database backup?'));
    expect(byRole(again, 'button', 'Download backup')?.hasAttribute('disabled')).toBe(true);
    await typeInto(byLabel(again, /^Password/), 'backup-pass');
    await press(byRole(again, 'button', 'Download backup'));
    await waitFor(() => page.api.last('POST /admin/settings/database-backup'));
    expect(bodyOf(page.api.last('POST /admin/settings/database-backup'))).toEqual({ password: 'backup-pass' });
  });
});

describe('admin system settings: frame', () => {
  it('lists every section in a sidebar and shows one at a time, with its title and a short description', async () => {
    const page = await open();

    const entries = Array.from(page.root.querySelectorAll('nav[aria-label="Settings sections"] button')).map((button) => button.textContent);
    expect(entries).toEqual(['General settings', 'Online booking', 'Appearance', 'Notifications', 'Activation limits', 'Profile', 'Password', 'Data export']);
    expect(byRole(page.root, 'button', 'General settings')?.getAttribute('aria-current')).toBe('page');
    expect(Array.from(page.root.querySelectorAll('section h2')).map((heading) => heading.textContent)).toEqual(['General settings', 'Maintenance mode']);

    await goTo(page, 'Notifications');
    expect(Array.from(page.root.querySelectorAll('section h2')).map((heading) => heading.textContent)).toEqual(['Notifications']);
    expect(hasText(section(page, 'Notifications'), 'Only expiry reminders can be changed for now.')).toBe(true);
    expect(page.location().search).toBe('?section=notifications');
  });

  it('keeps what was typed in one section while another is open, and opens the section named in the address', async () => {
    const page = await open({}, 'profile');

    await typeInto(byLabel(section(page, 'Profile'), /^Email/), 'kept@example.test');
    await goTo(page, 'Password');
    await goTo(page, 'Profile');
    expect((byLabel(section(page, 'Profile'), /^Email/) as HTMLInputElement).value).toBe('kept@example.test');
  });

  it('gives the password fields real labels, and one show button each', async () => {
    const page = await open({}, 'password');
    const form = passwordSection(page);

    expect(byLabel(form, /^New password/)).not.toBeNull();
    expect(byLabel(form, /^Confirm password/)).not.toBeNull();
    expect(form.querySelectorAll('button[aria-pressed]')).toHaveLength(2);
  });

  it('shows a busy form skeleton, not an empty page, while the settings load', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await renderPage(<SystemSettingsPage />, { path: URL, panel: 'admin', routes: { [SETTINGS]: () => new Promise((resolve) => { release = resolve; }) } });

    expect(page.root.querySelector('[aria-busy="true"]')).not.toBeNull();
    expect(byRole(page.root, 'heading', 'General settings')).toBeNull();
    release(settings());
    await waitFor(() => byRole(page.root, 'heading', 'General settings'));
  });
});

describe('admin system settings: theme', () => {
  afterEach(() => {
    delete window.theralinkAdminTheme;
  });

  it('applies the picked theme at once and saves it to the account', async () => {
    const setTheme = vi.fn((theme: string) => theme);
    window.theralinkAdminTheme = { getTheme: () => 'colored', setTheme };
    const page = await open({ 'PUT /admin/settings/theme': { data: { theme: 'dark' } } }, 'appearance');

    await press(byRole(section(page, 'Appearance'), 'radio', 'Dark'));
    await waitFor(() => page.api.last('PUT /admin/settings/theme'));

    expect(setTheme).toHaveBeenCalledWith('dark');
    expect(bodyOf(page.api.last('PUT /admin/settings/theme'))).toEqual({ theme: 'dark' });
    expect(byRole(page.root, 'alertdialog')).toBeNull();
  });

  it('puts the theme back when the save fails', async () => {
    const setTheme = vi.fn((theme: string) => theme);
    window.theralinkAdminTheme = { getTheme: () => 'white', setTheme };
    const page = await open({ 'PUT /admin/settings/theme': reply(500, {}) }, 'appearance');

    await press(byRole(section(page, 'Appearance'), 'radio', 'Dark'));
    await waitFor(() => setTheme.mock.calls.length === 2 || null, 'the theme to revert');

    expect(setTheme.mock.calls.map(([theme]) => theme)).toEqual(['dark', 'white']);
  });
});
