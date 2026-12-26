// @vitest-environment jsdom
import { CALENDAR_EVENT_SELECTOR } from '@/components/common/canvas/calendar/calendarDefaults';
import { describe, expect, it } from 'vitest';
import { invalid } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, press, textOf, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { AppointmentsPage } from './AppointmentsPage';

/*
 * The booking requests drawer and the accept dialog (HUS-169, blocking items 4 and 5). The page and its
 * helpers are the same as AppointmentsPage.test.tsx; this file only holds the request rows and the dialog.
 */

const URL = '/physio-dashboard/appointments?date=2026-06-10';
const FEED = 'GET /physio/calendar';
const ACCEPT = 'POST /physio/booking-requests/:id/accept';

const feed = () => ({ data: {
  events: [],
  now: '2026-06-10T08:00:00',
  stats: { today: 0, remaining_week: 0, missed_week: 0 },
  booking_enabled: true,
  locations: [{ id: 'L1', name: 'Hamra clinic' }],
  default_location_id: 'L1',
  requires_clinic_location: true,
  durations: { '45': '45 min' },
  types: { followup: 'Follow-up' },
} });

const RELATIONSHIPS = [
  { value: 'parent', label: 'Parent' },
  { value: 'son', label: 'Son' },
  { value: 'daughter', label: 'Daughter' },
];

const choice = (value: string, label: string, hint: string, needs: { needsName?: boolean; needsRelationship?: boolean; needsGuardianName?: boolean } = {}) => ({
  value, label, hint, needsName: false, needsRelationship: false, needsGuardianName: false, ...needs,
});

const DEPENDENT = choice('create_dependent', 'Create as dependent', 'A new patient linked to Rima Khoury as guardian.', { needsName: true, needsRelationship: true });

const row = (extra: Record<string, unknown> = {}) => ({
  id: 'r1',
  name: 'Rima Khoury',
  typeLabel: 'New patient',
  dateLabel: 'Fri, 12 Jun',
  timeLabel: '10:00 AM',
  durationLabel: '45 min',
  locationName: 'Hamra clinic',
  phone: '+961 70 000 000',
  whatsAppUrl: null,
  callUrl: null,
  ownerPatientName: null,
  conflictText: null,
  blocked: false,
  blockedText: null,
  strikes: 0,
  strikesLabel: 'None',
  canAccept: true,
  needsChoice: true,
  canChoose: false,
  forText: null,
  limitWarning: null,
  timeLeft: '23h left',
  messagesPatient: false,
  accept: { lead: 'This number has an account.', choices: [], name: 'Rima Khoury', guardianName: '', relationships: RELATIONSHIPS },
  ...extra,
});

const withChoices = (choices: unknown[], extra: Record<string, unknown> = {}) =>
  row({ ...extra, accept: { ...row().accept, ...(extra.accept as object | undefined), choices } });

async function drawer(rows: unknown[], recent: unknown[] = []) {
  const page = await renderPage(<AppointmentsPage />, {
    path: `${URL}&booking_requests=1`,
    routes: {
      [FEED]: feed(),
      'GET /physio/booking-requests': { data: { rows, recent, reasons: [{ value: 'other', label: 'Other' }] } },
    },
  });
  const panel = await waitFor(() => byRole(page.root, 'dialog', 'Booking requests'), 'the requests drawer');
  await waitFor(() => hasText(panel, 'Rima Khoury') || hasText(panel, 'Sami Khoury'), 'the first row');
  return { page, panel };
}

/** Opens the accept dialog from the row's Accept button (a row that needs a choice). */
async function openDialog(page: { root: HTMLElement }, panel: HTMLElement) {
  await press(allByRole(panel, 'button', 'Accept')[0]);
  return waitFor(() => byRole(page.root, 'dialog', 'Accept request'), 'the accept dialog');
}

/** The message a Field shows under its control (aria-describedby), or '' when the control is valid. */
function fieldError(control: HTMLElement | null): string {
  if (control === null || control.getAttribute('aria-invalid') !== 'true') return '';
  const id = control.getAttribute('aria-describedby');
  return id ? textOf(document.getElementById(id)) : '';
}

describe('physio booking requests: accept dialog (HUS-169)', () => {
  it('opens the dialog instead of accepting when the row needs a choice, with the lead line and no choice picked', async () => {
    const { page, panel } = await drawer([withChoices([choice('link_existing', 'Link to existing', 'Use the account as the patient.'), DEPENDENT])]);

    const dialog = await openDialog(page, panel);

    expect(hasText(dialog, 'This number has an account.')).toBe(true);
    expect(byRole(dialog, 'button', 'Link to existing')?.getAttribute('aria-pressed')).toBe('false');
    expect(byRole(dialog, 'button', 'Create as dependent')?.getAttribute('aria-pressed')).toBe('false');
    expect(page.api.calls(ACCEPT)).toHaveLength(0);
  });

  it.each([
    ['auto', 'Add as a new patient', 'A new account and file with this phone number.', { needsName: true }],
    ['link_existing', 'Link to existing', 'Use the account as the patient. Nothing on the account changes.', { needsName: false }],
    ['restore_file', 'Restore old file', 'Bring back the file of Rima Khoury with its history.', { needsName: false }],
    ['create_new', 'Create new file', 'Add this patient without a phone number.', { needsName: true }],
  ])('sends the %s choice with its hint, asking for a name only when the choice needs one', async (value, label, hint, needs) => {
    const { page, panel } = await drawer([withChoices([choice(value, label, hint, needs)])]);
    page.api.on(ACCEPT, { data: { result: 'accepted' } });
    const dialog = await openDialog(page, panel);

    await press(byRole(dialog, 'button', label));

    expect(byRole(dialog, 'button', label)?.getAttribute('aria-pressed')).toBe('true');
    expect(hasText(dialog, hint)).toBe(true);
    expect(byLabel(dialog, /^Patient name/) !== null).toBe((needs as { needsName?: boolean }).needsName === true);
    expect(byLabel(dialog, /^The guardian is the patient's/)).toBeNull();

    await press(byRole(dialog, 'button', 'Accept'));
    await waitFor(() => page.api.last(ACCEPT));
    expect(page.api.last(ACCEPT)?.url).toBe('/physio/booking-requests/r1/accept');
    expect(page.api.last(ACCEPT)?.data).toEqual({ choice: value, full_name: 'Rima Khoury', relationship: '', relationship_note: '', guardian_name: '' });
    await waitFor(() => byRole(page.root, 'dialog', 'Accept request') === null, 'the dialog to close');
  });

  it('creates a dependent with the name, relationship and note the therapist typed', async () => {
    const { page, panel } = await drawer([withChoices([choice('link_existing', 'Link to existing', 'Use the account.'), DEPENDENT])]);
    page.api.on(ACCEPT, { data: { result: 'accepted' } });
    const dialog = await openDialog(page, panel);

    await press(byRole(dialog, 'button', 'Create as dependent'));
    expect(hasText(dialog, 'A new patient linked to Rima Khoury as guardian.')).toBe(true);
    // The account already has an owner, so no guardian name is asked.
    expect(byLabel(dialog, /^Guardian name/)).toBeNull();
    const name = byLabel(dialog, /^Patient name/) as HTMLInputElement;
    expect(name.value).toBe('Rima Khoury');
    await typeInto(name, 'Lea Khoury');
    const relationship = byLabel(dialog, /^The guardian is the patient's/) as HTMLSelectElement;
    expect(Array.from(relationship.options).map((option) => option.textContent)).toEqual(['Select', 'Parent', 'Son', 'Daughter']);
    await choose(relationship, 'parent');
    await typeInto(byLabel(dialog, /^Note/), 'Mother');

    await press(byRole(dialog, 'button', 'Accept'));
    await waitFor(() => page.api.last(ACCEPT));
    expect(page.api.last(ACCEPT)?.data).toEqual({
      choice: 'create_dependent', full_name: 'Lea Khoury', relationship: 'parent', relationship_note: 'Mother', guardian_name: '',
    });
  });

  it.each(['son', 'daughter'])('sends the %s relationship as picked', async (value) => {
    const { page, panel } = await drawer([withChoices([DEPENDENT])]);
    page.api.on(ACCEPT, { data: { result: 'accepted' } });
    const dialog = await openDialog(page, panel);

    await press(byRole(dialog, 'button', 'Create as dependent'));
    await choose(byLabel(dialog, /^The guardian is the patient's/), value);
    await press(byRole(dialog, 'button', 'Accept'));

    await waitFor(() => page.api.last(ACCEPT));
    expect(page.api.last(ACCEPT)?.data).toMatchObject({ choice: 'create_dependent', relationship: value });
  });

  it('asks for the guardian name, prefilled with the booker, when the phone has no account', async () => {
    const guardianChoice = choice('create_dependent', 'Create as dependent', 'A new patient linked to Sami Khoury as guardian.', { needsName: true, needsRelationship: true, needsGuardianName: true });
    const { page, panel } = await drawer([withChoices([choice('auto', 'Add as a new patient', 'A new account.', { needsName: true }), guardianChoice], { accept: { guardianName: 'Sami Khoury' } })]);
    page.api.on(ACCEPT, { data: { result: 'accepted' } });
    const dialog = await openDialog(page, panel);

    await press(byRole(dialog, 'button', 'Create as dependent'));
    const guardian = byLabel(dialog, /^Guardian name/) as HTMLInputElement;
    expect(guardian.value).toBe('Sami Khoury');
    await choose(byLabel(dialog, /^The guardian is the patient's/), 'parent');
    await press(byRole(dialog, 'button', 'Accept'));

    await waitFor(() => page.api.last(ACCEPT));
    expect(page.api.last(ACCEPT)?.data).toMatchObject({ choice: 'create_dependent', guardian_name: 'Sami Khoury', relationship: 'parent' });
  });

  it('offers one Book for button per file when one phone has two files, and books into the one picked', async () => {
    const { page, panel } = await drawer([withChoices([
      choice('book_file:f1', 'Book for Rima Khoury (P-12)', 'The appointment goes into this file.'),
      choice('book_file:f2', 'Book for Lea Khoury (P-13)', 'The appointment goes into this file.'),
      DEPENDENT,
    ], { ownerPatientName: 'Rima Khoury, Lea Khoury', accept: { lead: 'This number has files here: Rima Khoury, Lea Khoury.' } })]);
    page.api.on(ACCEPT, { data: { result: 'accepted' } });

    expect(hasText(panel, 'Rima Khoury, Lea Khoury')).toBe(true);
    const dialog = await openDialog(page, panel);
    expect(hasText(dialog, 'This number has files here: Rima Khoury, Lea Khoury.')).toBe(true);
    expect(byRole(dialog, 'button', 'Book for Rima Khoury (P-12)')).not.toBeNull();

    await press(byRole(dialog, 'button', 'Book for Lea Khoury (P-13)'));
    expect(byLabel(dialog, /^Patient name/)).toBeNull();
    await press(byRole(dialog, 'button', 'Accept'));

    await waitFor(() => page.api.last(ACCEPT));
    expect(page.api.last(ACCEPT)?.data).toMatchObject({ choice: 'book_file:f2' });
  });

  it('opens the same dialog from Other options on a one-click row, which still accepts in one click', async () => {
    const { page, panel } = await drawer([withChoices([choice('auto', 'Add as a new patient', 'A new account.', { needsName: true }), DEPENDENT], { needsChoice: false, canChoose: true })]);
    page.api.on(ACCEPT, { data: { result: 'accepted' } });

    await press(byRole(panel, 'button', 'Other options'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Accept request'), 'the accept dialog');
    await press(byRole(dialog, 'button', 'Create as dependent'));
    expect(byLabel(dialog, /^The guardian is the patient's/)).not.toBeNull();
  });

  it('shows a relationship error from the server under the relationship field and keeps the dialog open', async () => {
    const { page, panel } = await drawer([withChoices([DEPENDENT])]);
    page.api.on(ACCEPT, invalid({ relationship: ['The relationship field must not be greater than 100 characters.'] }));
    const dialog = await openDialog(page, panel);

    await press(byRole(dialog, 'button', 'Create as dependent'));
    await choose(byLabel(dialog, /^The guardian is the patient's/), 'parent');
    await press(byRole(dialog, 'button', 'Accept'));

    await waitFor(() => page.api.last(ACCEPT));
    await waitFor(() => fieldError(byLabel(dialog, /^The guardian is the patient's/)) !== '', 'the relationship error');
    expect(fieldError(byLabel(dialog, /^The guardian is the patient's/))).toBe('The relationship field must not be greater than 100 characters.');
    expect(byRole(page.root, 'dialog', 'Accept request')).not.toBeNull();
  });

  it('shows a name error from the server under the patient name field', async () => {
    const { page, panel } = await drawer([withChoices([DEPENDENT])]);
    page.api.on(ACCEPT, invalid({ full_name: ['The full name field must not be greater than 150 characters.'] }));
    const dialog = await openDialog(page, panel);

    await press(byRole(dialog, 'button', 'Create as dependent'));
    await press(byRole(dialog, 'button', 'Accept'));

    await waitFor(() => fieldError(byLabel(dialog, /^Patient name/)) !== '', 'the name error');
    expect(fieldError(byLabel(dialog, /^Patient name/))).toBe('The full name field must not be greater than 150 characters.');
  });

  it('shows guardian name and note errors under their fields', async () => {
    const guardianChoice = choice('create_dependent', 'Create as dependent', 'Linked.', { needsName: true, needsRelationship: true, needsGuardianName: true });
    const { page, panel } = await drawer([withChoices([guardianChoice])]);
    page.api.on(ACCEPT, invalid({ guardian_name: ['Guardian name too long.'], relationship_note: ['Note too long.'] }));
    const dialog = await openDialog(page, panel);

    await press(byRole(dialog, 'button', 'Create as dependent'));
    await press(byRole(dialog, 'button', 'Accept'));

    await waitFor(() => fieldError(byLabel(dialog, /^Guardian name/)) !== '', 'the guardian error');
    expect(fieldError(byLabel(dialog, /^Guardian name/))).toBe('Guardian name too long.');
    expect(fieldError(byLabel(dialog, /^Note/))).toBe('Note too long.');
  });

  it('shows the reason the server refused the accept (on request) as an alert in the dialog', async () => {
    const { page, panel } = await drawer([withChoices([DEPENDENT])]);
    page.api.on(ACCEPT, invalid({ request: ['Pick how the account holder is related to the patient.'] }));
    const dialog = await openDialog(page, panel);

    await press(byRole(dialog, 'button', 'Create as dependent'));
    await press(byRole(dialog, 'button', 'Accept'));

    const alert = await waitFor(() => byRole(dialog, 'alert'), 'the dialog alert');
    expect(textOf(alert)).toBe('Pick how the account holder is related to the patient.');
  });
});

describe('physio booking requests: drawer sections', () => {
  it('waits for the requests before showing an empty queue and keeps the Arabic booking history visible', async () => {
    let release!: (value: unknown) => void;
    const page = await renderPage(<AppointmentsPage />, {
      path: `${URL}&booking_requests=1`,
      locale: 'ar',
      routes: {
        [FEED]: feed(),
        'GET /physio/booking-requests': () => new Promise((resolve) => { release = resolve; }),
      },
    });
    const panel = await waitFor(() => byRole(page.root, 'dialog', 'طلبات الحجز'));
    await waitFor(() => page.api.last('GET /physio/booking-requests'));
    expect(hasText(panel, 'لا توجد طلبات قيد الانتظار')).toBe(false);

    release({ data: { rows: [], recent: [row({ name: 'ليلى', typeLabel: 'مريض جديد' })], reasons: [] } });
    await waitFor(() => hasText(panel, 'لا توجد طلبات قيد الانتظار'));
    expect(textOf(byRole(panel, 'region', 'حجوزات حديثة'))).toContain('ليلى');
    expect(byRole(panel, 'region', 'طلبات قيد الانتظار')).toBeNull();
  });

  it('keeps contact and decision controls with the pending request and shows recent bookings separately', async () => {
    const { panel } = await drawer([row({
      forText: 'When booking, Sami Khoury selected “My child”.',
      whatsAppUrl: 'https://wa.me/96170000000',
      callUrl: 'tel:+96170000000',
      timeLeft: 'Expires in 12 min',
      expiresSoon: true,
    })], [{
      name: 'Lea Khoury', returning: true, typeLabel: 'Returning patient',
      dateLabel: 'Sat, 13 Jun', timeLabel: '11:00 AM', locationName: 'Downtown',
    }]);

    const pending = byRole(panel, 'region', 'Pending requests')!;
    expect(textOf(pending)).toContain('Rima Khoury');
    expect(textOf(pending)).toContain('Expires in 12 min');
    expect(textOf(pending)).toContain('Sami Khoury selected “My child”');
    expect(byRole(pending, 'link', 'WhatsApp')?.getAttribute('href')).toBe('https://wa.me/96170000000');
    expect(byRole(pending, 'link', 'Call')?.getAttribute('href')).toBe('tel:+96170000000');
    expect(byRole(pending, 'button', 'Accept')).not.toBeNull();
    expect(byRole(pending, 'button', 'Reject')).not.toBeNull();

    const recent = byRole(panel, 'region', 'Recently booked')!;
    expect(textOf(recent)).toContain('Lea Khoury');
    expect(textOf(recent)).toContain('Returning patient');
    expect(textOf(recent)).toContain('Sat, 13 Jun · 11:00 AM · Downtown');
    expect(allByRole(recent, 'button')).toHaveLength(0);
    expect(textOf(recent)).not.toContain('Rima Khoury');
  });

  it('selects requests by patient name or all together without showing an empty history section', async () => {
    const { panel } = await drawer([row(), row({ id: 'r2', name: 'Lea Khoury' })]);

    expect(byRole(panel, 'region', 'Recently booked')).toBeNull();
    await press(byRole(panel, 'checkbox', 'Rima Khoury'));
    expect(byRole(panel, 'button', 'Reject selected (1)')).not.toBeNull();
    await press(byRole(panel, 'checkbox', 'Select all'));
    expect(byRole(panel, 'button', 'Reject selected (2)')).not.toBeNull();
    expect(byRole(panel, 'checkbox', 'Lea Khoury')?.getAttribute('aria-checked')).toBe('true');
  });

  it('shows the proposed time before the original request and uses its WhatsApp link', async () => {
    const { panel } = await drawer([row({
      canAccept: false,
      whatsAppUrl: 'https://wa.me/96170000000',
      proposal: proposal({ sent: true, dispatchAt: null, canSendNow: false }),
    })]);

    expect(textOf(panel)).toMatch(/2:00 PM.*10:00 AM/);
    expect(byRole(panel, 'link', 'WhatsApp')?.getAttribute('href')).toBe('https://wa.me/96170000000?text=proposal');
    expect(byRole(panel, 'button', 'Cancel proposal')).not.toBeNull();
    expect(byRole(panel, 'button', 'Accept')).toBeNull();
    expect(textOf(panel)).not.toContain('Send them the link');
  });
});

const proposal = (extra: Record<string, unknown> = {}) => ({
  timeLabel: 'Fri, 12 Jun · 2:00 PM', expiresLabel: 'Tomorrow', sent: false, whatsAppUrl: 'https://wa.me/96170000000?text=proposal',
  dispatchAt: new Date(Date.now() + 161_000).toISOString(), sentAt: null, expiresAt: null, sentTimeLabel: null, canSendNow: true, canCancel: true,
  ...extra,
});

const WITHDRAW = 'POST /physio/booking-requests/:id/withdraw-proposal';
const SEND_NOW = 'POST /physio/booking-requests/:id/send-proposal-now';
const TIMES = 'GET /physio/booking-requests/:id/times';
const PROPOSE = 'POST /physio/booking-requests/:id/propose';
const days = [{ value: '2026-06-12', label: 'Fri, 12 Jun' }, { value: '2026-06-13', label: 'Sat, 13 Jun' }];

describe('physio booking requests: Edit time and proposal states', () => {
  it('shows the original appointment and requires a fresh selection when the day changes', async () => {
    const { page, panel } = await drawer([row({ canPropose: true, needsChoice: false })]);
    const slots = [{ value: '14:00', label: '2:00 PM' }];
    page.api.on(TIMES, { data: { date: days[0].value, days, slots } });
    page.api.on(PROPOSE, { data: { result: 'proposed', message: 'Time proposed.' } });
    await press(byRole(panel, 'button', 'Edit time'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Edit time'));
    const time = await waitFor(() => byRole(dialog, 'radio', '2:00 PM'));
    expect(textOf(dialog)).toMatch(/Rima Khoury.*10:00 AM.*45 min.*Hamra clinic/);
    const submit = byRole(dialog, 'button', 'Propose this time');
    expect(submit?.hasAttribute('disabled')).toBe(true);
    await press(time);
    expect(time.getAttribute('aria-checked')).toBe('true');
    expect(submit?.hasAttribute('disabled')).toBe(false);

    page.api.on(TIMES, { data: { date: days[1].value, days, slots } });
    await choose(byLabel(dialog, /^Proposed day/), days[1].value);
    const next = await waitFor(() => byRole(dialog, 'radio', '2:00 PM'));
    expect(next.getAttribute('aria-checked')).toBe('false');
    expect(submit?.hasAttribute('disabled')).toBe(true);
    await press(next);
    await press(submit);
    const request = await waitFor(() => page.api.last(PROPOSE));
    expect(request.data).toEqual({ date: days[1].value, time: '14:00' });
    await waitFor(() => !byRole(page.root, 'dialog', 'Edit time'));
  });

  it('explains empty days and keeps the picker open when a proposal fails', async () => {
    const { page, panel } = await drawer([row({ canPropose: true, needsChoice: false })]);
    page.api.on(TIMES, { data: { date: days[0].value, days, slots: [] } });
    await press(byRole(panel, 'button', 'Edit time'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Edit time'));
    await waitFor(() => textOf(dialog).includes('Choose another day.'));
    expect(byRole(dialog, 'button', 'Propose this time')?.hasAttribute('disabled')).toBe(true);

    page.api.on(TIMES, { data: { date: days[1].value, days, slots: [{ value: '15:00', label: '3:00 PM' }] } });
    page.api.on(PROPOSE, invalid({ request: ['That time was taken.'] }));
    await choose(byLabel(dialog, /^Proposed day/), days[1].value);
    await press(await waitFor(() => byRole(dialog, 'radio', '3:00 PM')));
    await press(byRole(dialog, 'button', 'Propose this time'));
    await waitFor(() => hasText(dialog, 'That time was taken.'));
    expect(byRole(page.root, 'dialog', 'Edit time')).toBe(dialog);
  });

  it('allows retrying availability and identifies the existing proposal being replaced', async () => {
    const { page, panel } = await drawer([row({ canPropose: true, canAccept: false, proposal: proposal() })]);
    page.api.on(TIMES, invalid({ request: ['Availability could not be checked.'] }));
    await press(byRole(panel, 'button', 'Edit time'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Edit time'));
    const retry = await waitFor(() => byRole(dialog, 'button', 'Try again'));
    expect(textOf(dialog)).toContain('Availability could not be checked.');
    expect(textOf(dialog)).toContain('Proposed: Fri, 12 Jun · 2:00 PM');
    page.api.on(TIMES, { data: { date: days[0].value, days, slots: [{ value: '16:00', label: '4:00 PM' }] } });
    await press(retry);
    await waitFor(() => byRole(dialog, 'radio', '4:00 PM'));
    expect(textOf(dialog)).toContain('This replaces the previous proposal.');
  });

  it('shows Accept, Edit time and Reject on a pending card, with Edit time outside Other options', async () => {
    const { panel } = await drawer([row({ canPropose: true, canChoose: true, needsChoice: false })]);

    expect(byRole(panel, 'button', 'Accept')).not.toBeNull();
    expect(byRole(panel, 'button', 'Edit time')).not.toBeNull();
    expect(byRole(panel, 'button', 'Reject')).not.toBeNull();
    expect(byRole(panel, 'button', 'Other options')).not.toBeNull();
    expect(byRole(panel, 'button', 'Propose another time')).toBeNull();
  });

  it('disables Accept and shows why when the original time was lost', async () => {
    const { panel } = await drawer([row({ canAccept: false, acceptBlockedReason: 'original_slot_lost', acceptBlockedText: 'The time they asked for is no longer free.' })]);

    expect(byRole(panel, 'button', 'Accept')?.hasAttribute('disabled')).toBe(true);
    expect(textOf(panel.querySelector('[data-accept-blocked]'))).toContain('The time they asked for is no longer free.');
  });

  it('counts down to the message, then Cancel and Send now call the API', async () => {
    const { page, panel } = await drawer([row({ canAccept: false, canPropose: true, proposal: proposal() })]);
    page.api.on(WITHDRAW, { data: { result: 'withdrawn', message: 'Cancelled.' } });
    page.api.on(SEND_NOW, { data: { result: 'sent', message: 'Sent.' } });

    expect(textOf(panel.querySelector('[data-proposal-countdown]'))).toMatch(/^Message to patient in 2:(40|41)$/);
    expect(textOf(panel)).toContain('Waiting for the patient');
    expect(textOf(panel)).toMatch(/2:00 PM.*10:00 AM/);

    await press(byRole(panel, 'button', 'Send now'));
    await waitFor(() => page.api.last(SEND_NOW));
    await press(allByRole(panel, 'button', 'Cancel proposal')[0]);
    await waitFor(() => page.api.last(WITHDRAW));
  });

  it('shows "Sent, expires in X h" and no countdown once the message went out', async () => {
    const { panel } = await drawer([row({
      canAccept: false, canPropose: true,
      proposal: proposal({ sent: true, dispatchAt: null, canSendNow: false, sentAt: new Date().toISOString(), expiresAt: new Date(Date.now() + 5 * 3_600_000 - 60_000).toISOString() }),
    })]);

    expect(textOf(panel.querySelector('[data-proposal-sent]'))).toBe('Sent, expires in 5 h');
    expect(panel.querySelector('[data-proposal-countdown]')).toBeNull();
    expect(byRole(panel, 'button', 'Send now')).toBeNull();
    expect(byRole(panel, 'button', 'Cancel proposal')).not.toBeNull();
    expect(byRole(panel, 'button', 'Reject')).not.toBeNull();
  });

  it('says the limit is reached and hides Edit time', async () => {
    const { panel } = await drawer([row({
      canAccept: false, canPropose: false, proposalLimitReached: true, proposalLimitText: 'Limit reached, call the patient',
      proposal: proposal({ sent: true, dispatchAt: null, canSendNow: false, expiresAt: new Date(Date.now() + 3_600_000).toISOString() }),
    })]);

    expect(textOf(panel.querySelector('[data-proposal-limit]'))).toBe('Limit reached, call the patient');
    expect(byRole(panel, 'button', 'Edit time')).toBeNull();
  });
});

describe('physio booking requests: drawer rows (blocking 4 and 5)', () => {
  it('warns on the row when the phone is over its booking limit, and still offers Accept', async () => {
    const { page, panel } = await drawer([row({ needsChoice: false, limitWarning: 'This number already has 3 upcoming bookings (limit 2).' })]);
    page.api.on(ACCEPT, { data: { result: 'accepted' } });

    const warning = panel.querySelector('[data-limit-warning]');
    expect(textOf(warning)).toBe('This number already has 3 upcoming bookings (limit 2).');

    await press(byRole(panel, 'button', 'Accept'));
    await waitFor(() => page.api.last(ACCEPT));
    expect(page.api.last(ACCEPT)?.data).toEqual({ choice: '', full_name: 'Rima Khoury' });
  });

  it('shows no limit warning on a row under the limit', async () => {
    const { panel } = await drawer([row({ needsChoice: false })]);

    expect(panel.querySelector('[data-limit-warning]')).toBeNull();
  });

  it('gives a blocked number\'s waiting request no Accept and no Other options, only Reject, with the blocked note', async () => {
    const { panel } = await drawer([
      row({ blocked: true, blockedText: 'This number is blocked. You can only reject.', canAccept: false, canChoose: true, needsChoice: false }),
    ]);

    expect(textOf(byRole(panel, 'alert'))).toBe('This number is blocked. You can only reject.');
    expect(byRole(panel, 'button', 'Accept')).toBeNull();
    expect(byRole(panel, 'button', 'Other options')).toBeNull();
    expect(byRole(panel, 'button', 'Reject')).not.toBeNull();
  });
});

describe('physio booking requests: reject dialog says whether the patient is told (HUS-171)', () => {
  it.each([
    [true, 'The patient gets a WhatsApp message with the listed reason. Your own words under "Other" are not sent.'],
    [false, 'The patient is not notified from this step.'],
  ])('with patient messages %s it says so before the reject', async (messagesPatient, line) => {
    const { page, panel } = await drawer([row({ needsChoice: false, messagesPatient })]);

    await press(byRole(panel, 'button', 'Reject'));
    const ask = await waitFor(() => allByRole(page.root, 'alertdialog')[0] ?? null, 'the reject confirmation');

    expect(hasText(ask, line)).toBe(true);
  });
});

const DETAILS = 'POST /physio/booking-requests/:id/details';

const editDetails = (extra: Record<string, unknown> = {}) => ({
  fullName: 'Rima Khoury',
  bookingFor: 'child',
  options: [{ value: 'child', label: 'Child' }, { value: 'parent', label: 'Parent' }, { value: 'other', label: 'Someone else' }],
  guardianName: 'Nada Khoury',
  guardianNote: null,
  date: null,
  time: null,
  ...extra,
});

describe('physio booking requests: edit guardian details', () => {
  async function openEdit(details: Record<string, unknown>) {
    const { page, panel } = await drawer([row({ forText: 'When booking, Nada selected “My child”.', editDetails: details })]);
    await press(byRole(panel, 'button', 'Edit'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Edit details'), 'the edit panel');
    return { page, dialog };
  }

  it('shows Edit on every kind of card', async () => {
    const returning = { fullName: null, bookingFor: null, options: [], guardianName: null };
    const { panel } = await drawer([
      row({ editDetails: editDetails() }),
      row({ id: 'r2', editDetails: editDetails(returning) }),
      row({ id: 'r3', canAccept: false, proposal: proposal(), editDetails: editDetails() }),
      row({ id: 'r4', canAccept: false, proposal: proposal(), editDetails: editDetails(returning) }),
    ]);

    expect(allByRole(panel, 'button', 'Edit')).toHaveLength(4);
  });

  const TIMES = 'GET /physio/booking-requests/:id/times';
  const times = { data: {
    days: [{ value: '2026-06-12', label: 'Fri, Jun 12' }, { value: '2026-06-13', label: 'Sat, Jun 13' }],
    date: '2026-06-12',
    slots: [{ value: '11:00', label: '11:00 AM' }],
  } };

  it.each([
    ['new', {}, { full_name: 'Rima Khoury', booking_for: 'child', guardian_name: 'Nada Khoury' }],
    ['returning', { fullName: null, bookingFor: null, options: [], guardianName: null }, {}],
  ])('moves a %s patient request to another time, and sends the time only when changed', async (kind, details, names) => {
    const { page, panel } = await drawer([row({ editDetails: editDetails({ date: '2026-06-12', time: '10:00', ...details }) })]);
    page.api.on(TIMES, times);
    page.api.on(DETAILS, { data: { saved: true } });
    await press(byRole(panel, 'button', 'Edit'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Edit details'), 'the edit panel');
    await waitFor(() => byRole(dialog, 'radio', '11:00 AM'));

    expect(byRole(dialog, 'radio', '10:00 AM')?.getAttribute('aria-checked')).toBe('true');
    expect(hasText(dialog, 'The patient is not messaged about this change. Agree on the new day and time with them first.')).toBe(true);
    expect(hasText(dialog, 'The name comes from the patient record.')).toBe(kind === 'returning');

    await press(byRole(dialog, 'radio', '11:00 AM'));
    await press(byRole(dialog, 'button', 'Save'));

    await waitFor(() => page.api.last(DETAILS));
    expect(page.api.last(DETAILS)?.data).toEqual({ ...names, date: '2026-06-12', time: '11:00' });
  });

  it('sends no time when the current one is left alone', async () => {
    const { page, panel } = await drawer([row({ editDetails: editDetails({ date: '2026-06-12', time: '10:00' }) })]);
    page.api.on(TIMES, times);
    page.api.on(DETAILS, { data: { saved: true } });
    await press(byRole(panel, 'button', 'Edit'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Edit details'), 'the edit panel');

    await press(byRole(dialog, 'button', 'Save'));

    await waitFor(() => page.api.last(DETAILS));
    expect(page.api.last(DETAILS)?.data).toEqual({ full_name: 'Rima Khoury', booking_for: 'child', guardian_name: 'Nada Khoury' });
  });

  it('sends a waiting request to Edit time for its time', async () => {
    const { page, panel } = await drawer([row({ canAccept: false, canPropose: true, proposal: proposal(), editDetails: editDetails() })]);
    page.api.on(TIMES, times);
    await press(byRole(panel, 'button', 'Edit'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Edit details'), 'the edit panel');

    expect((byLabel(dialog, /^Relationship/) as HTMLSelectElement).disabled).toBe(true);
    await press(byRole(dialog, 'button', 'Edit time'));

    await waitFor(() => byRole(page.root, 'dialog', 'Edit time'));
    await waitFor(() => !byRole(page.root, 'dialog', 'Edit details'));
  });

  it('opens a panel with the names, the relationship and a read only phone, then saves', async () => {
    const { page, dialog } = await openEdit(editDetails());
    page.api.on(DETAILS, { data: { saved: true } });

    const phone = byLabel(dialog, /^Guardian phone/) as HTMLInputElement;
    expect(phone.value).toBe('+961 70 000 000');
    expect(phone.readOnly).toBe(true);
    await typeInto(byLabel(dialog, /^Patient name/), 'Lea Khoury');
    await typeInto(byLabel(dialog, /^Guardian name/), 'Maya Khoury');
    await choose(byLabel(dialog, /^Relationship/), 'parent');
    await press(byRole(dialog, 'button', 'Save'));

    await waitFor(() => page.api.last(DETAILS));
    expect(page.api.last(DETAILS)?.url).toBe('/physio/booking-requests/r1/details');
    expect(page.api.last(DETAILS)?.data).toEqual({ full_name: 'Lea Khoury', booking_for: 'parent', guardian_name: 'Maya Khoury' });
    await waitFor(() => !byRole(page.root, 'dialog', 'Edit details'));
  });

  it('hides the guardian name and says why when the number has an account', async () => {
    const { dialog } = await openEdit(editDetails({ guardianName: null, guardianNote: 'This number already has an account.' }));

    expect(byLabel(dialog, /^Guardian name/)).toBeNull();
    expect(hasText(dialog, 'This number already has an account.')).toBe(true);
  });

  it('asks a "for me" row for no guardian until it is moved to someone else', async () => {
    const { dialog } = await openEdit(editDetails({
      bookingFor: 'me',
      guardianName: '',
      options: [{ value: 'me', label: 'The person booking' }, { value: 'child', label: 'Child' }],
    }));

    expect(byLabel(dialog, /^Guardian name/)).toBeNull();
    expect(byLabel(dialog, /^Phone/)).not.toBeNull();
    await choose(byLabel(dialog, /^Relationship/), 'child');
    expect(byLabel(dialog, /^Guardian name/)).not.toBeNull();
    expect(byLabel(dialog, /^Guardian phone/)).not.toBeNull();
  });

  it('keeps the panel open and shows the error under its field', async () => {
    const { page, dialog } = await openEdit(editDetails());
    page.api.on(DETAILS, invalid({ full_name: ['Enter the patient\'s full name.'] }));

    await press(byRole(dialog, 'button', 'Save'));

    await waitFor(() => fieldError(byLabel(dialog, /^Patient name/)) === 'Enter the patient\'s full name.');
  });
});

describe('physio booking requests: opened from the calendar', () => {
  it('shows only the pressed request, and the whole list from All requests', async () => {
    const page = await renderPage(<AppointmentsPage />, {
      path: URL,
      routes: {
        [FEED]: { data: { ...feed().data, events: [{
          title: 'Request · Sami Khoury',
          start: '2026-06-10T10:00:00',
          end: '2026-06-10T10:45:00',
          // The encrypted id never equals the row's: only the key does.
          extendedProps: { status: 'pending', pending_request: true, request_id: 'other', request_key: 'k2' },
        }] } },
        'GET /physio/booking-requests': { data: { rows: [row({ key: 'k1' }), row({ id: 'r2', key: 'k2', name: 'Sami Khoury' })], recent: [], reasons: [] } },
      },
    });
    const entry = await waitFor(() => page.root.querySelector<HTMLElement>(CALENDAR_EVENT_SELECTOR), 'the calendar entry');
    await press(entry);
    const panel = await waitFor(() => byRole(page.root, 'dialog', 'Booking requests'), 'the requests drawer');
    await waitFor(() => hasText(panel, 'Sami Khoury'), 'the pressed request');

    expect(panel.querySelectorAll('[data-request-row]')).toHaveLength(1);
    expect(hasText(panel, 'Rima Khoury')).toBe(false);

    await press(byRole(panel, 'button', 'All requests'));
    expect(panel.querySelectorAll('[data-request-row]')).toHaveLength(2);
  });
});
