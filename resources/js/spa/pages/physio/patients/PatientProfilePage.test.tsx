// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { bodyOf, invalid, reply } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, key, press, textOf, typeInto, waitFor } from '@/test/dom';
import { mockMedia } from '@/test/media';
import { renderPage } from '@/test/renderPage';
import { PatientProfilePage } from './PatientProfilePage';

/*
 * Characterisation test (UI standardization, Phase 0) for the patient profile (overview) page:
 * the cases table, the "more actions" menu with its reminder, activation and removal rules, and the
 * schedule, export and documents modals. Menus open with the keyboard (Radix opens on Enter).
 */

const PID = 'enc/pat 1';
const URL = `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(PID)}`;
const PROFILE = `GET /physio/patients/:id/profile`;

const caseRow = (id: string, title: string, extra: Record<string, unknown> = {}) => ({
  id,
  title,
  cause: null,
  body_area: 'Knee',
  severity: 'mild',
  status: 'active',
  injury_date: '2026-05-01',
  end_date: null,
  diagnose: null,
  injury_type: null,
  notes: null,
  discharge_summary: null,
  assessment: 'pending',
  closed: false,
  href: `/physio-dashboard/patients/case?patient_id=p&case_id=${id}`,
  ...extra,
});

function profile(extra: Record<string, unknown> = {}) {
  return {
    patient_id: PID,
    name: 'Ali Haddad',
    initials: 'AH',
    file_no: 'F-1001',
    reminders_enabled: true,
    reminders_locked_by: null,
    can_remove: true,
    activation: { can_send: false, can_resend: false, phone: '+961 70 111 222' },
    age: '34',
    age_years: 34,
    gender_key: 'male',
    date_of_birth: null,
    health_profile_count: 0,
    gender: 'Male',
    phone: '+961 70 111 222',
    phone_display: '+961 70 111 222',
    email: 'ali@example.test',
    active_cases: 1,
    total_cases: 2,
    next_appointment: null,
    links: { appointments: '/physio-dashboard/patients/appointments?patient_id=p', patients: '/physio-dashboard/patients' },
    cases: [caseRow('c1', 'Knee sprain'), caseRow('c2', 'Old shoulder', { status: 'closed', closed: true })],
    body_areas: ['Knee', 'Shoulder'],
    ...extra,
  };
}

async function open(extra: Record<string, unknown> = {}, routes: Record<string, unknown> = {}, locale: 'en' | 'ar' = 'en') {
  const page = await renderPage(<PatientProfilePage />, {
    path: URL,
    locale,
    routes: {
      [PROFILE]: { data: profile(extra) },
      'GET /physio/patients/:id/booking-strikes': { data: { available: false, strikes: 0 } },
      'GET /physio/cases/suggestions': { titles: [], injury_types: [], causes: [] },
      ...routes,
    } as never,
  });
  await waitFor(() => hasText(page.root, 'Ali Haddad'));
  return page;
}

/** Opens the "More actions" menu with the keyboard and returns it. */
async function menu(page: Awaited<ReturnType<typeof open>>) {
  await key(byRole(page.root, 'button', 'More actions'), 'Enter');
  return waitFor(() => byRole(page.root, 'menu'), 'the actions menu');
}

describe('physio patient profile: loading', () => {
  it('reads the patient from ?patient_id and titles the page with the name', async () => {
    const page = await open();

    expect(page.api.last(PROFILE)?.url).toBe(`/physio/patients/${encodeURIComponent(PID)}/profile`);
    expect(page.meta().title).toBe('Ali Haddad');
    // The trail is in the page body, so the top bar keeps the panel label.
    expect(page.meta().header).toBe('panel');
    expect(page.meta().breadcrumbs).toBeUndefined();
    expect(hasText(page.root, 'F-1001')).toBe(true);
  });

  it('asks for a patient, and sends no request, when the URL has none', async () => {
    const page = await renderPage(<PatientProfilePage />, { path: '/physio-dashboard/patients/profile', routes: {} });

    expect(hasText(page.root, 'Choose a patient.')).toBe(true);
    expect(page.api.requests).toEqual([]);
  });
});

describe('physio patient profile: booking code (HUS-90)', () => {
  it('never shows a booking code, even if one were sent', async () => {
    const page = await open({ booking_code: 'A7K4M9QD' });

    expect(hasText(page.root, 'F-1001')).toBe(true);
    expect(hasText(page.root, 'A7K4M9QD')).toBe(false);
    expect(hasText(page.root, 'Booking code')).toBe(false);
    expect(byRole(page.root, 'button', /booking code/i)).toBeNull();
  });
});

describe('physio patient profile: missed online bookings badge', () => {
  it('shows the labelled count in the identity header and hides the old card', async () => {
    const page = await open({}, {
      'GET /physio/patients/:id/booking-strikes': { data: { available: true, strikes: 2 } },
    });

    await waitFor(() => hasText(page.root, '2 missed online bookings'));
    expect(page.api.last('GET /physio/patients/:id/booking-strikes')?.url).toBe(`/physio/patients/${encodeURIComponent(PID)}/booking-strikes`);
    expect(hasText(page.root, 'Reset')).toBe(false);
    expect(hasText(page.root, 'Online booking')).toBe(false);
  });

  it('hides the badge at zero or when booking strikes are unavailable', async () => {
    const zero = await open({}, {
      'GET /physio/patients/:id/booking-strikes': { data: { available: true, strikes: 0 } },
    });
    await waitFor(() => zero.api.last('GET /physio/patients/:id/booking-strikes') !== undefined);
    expect(hasText(zero.root, 'missed online booking')).toBe(false);
    zero.unmount();

    const unavailable = await open({}, {
      'GET /physio/patients/:id/booking-strikes': { data: { available: false, strikes: 3 } },
    });
    await waitFor(() => unavailable.api.last('GET /physio/patients/:id/booking-strikes') !== undefined);
    expect(hasText(unavailable.root, 'missed online booking')).toBe(false);
  });
});

describe('physio patient profile: cases', () => {
  it('searches cases by title on the client, with different empty copy for no cases and no match', async () => {
    const page = await open();

    await typeInto(byRole(page.root, 'textbox', 'Search by case title…'), 'zzz');
    await waitFor(() => hasText(page.root, 'No cases match your search'));
    expect(page.api.calls(PROFILE)).toHaveLength(1);
    page.unmount();

    const none = await open({ cases: [], active_cases: 0, total_cases: 0 });
    expect(hasText(none.root, 'No cases yet')).toBe(true);
  });

  it('pages the cases ten at a time, and a search goes back to the first page', async () => {
    const many = Array.from({ length: 12 }, (_, index) => caseRow(`c${index + 1}`, `Case ${index + 1}`));
    const page = await open({ cases: many, active_cases: 12, total_cases: 12 });
    const rows = () => allByRole(page.root, 'link', /^View case (?!details)/).map((row) => row.getAttribute('aria-label'));

    expect(rows()).toHaveLength(10);
    await press(byRole(page.root, 'button', '2'));
    expect(rows()).toEqual(['View case Case 11', 'View case Case 12']);

    await typeInto(byRole(page.root, 'textbox', 'Search by case title…'), 'case 1');
    expect(rows()).toEqual(['View case Case 1', 'View case Case 10', 'View case Case 11', 'View case Case 12']);
  });

  it('opens a case on a row click, and offers editing only for an open case', async () => {
    const page = await open();

    expect(allByRole(page.root, 'button', /^Edit case/)).toHaveLength(1);
    expect(byRole(page.root, 'button', 'Edit case: Knee sprain')).not.toBeNull();
    await press(byRole(page.root, 'link', 'View case Knee sprain'));
    expect(page.location().pathname).toBe('/physio-dashboard/patients/case');
    expect(page.location().search).toContain('case_id=c1');
  });

  it('creates a case with flat fields and no status, and shows field errors from a 422', async () => {
    const page = await open();
    page.api.on('POST /physio/patients/:id/cases', invalid({ title: ['The title is required.'] }));

    await press(byRole(page.root, 'button', 'New case'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', /New case/));
    await press(byRole(dialog, 'button', 'Create case'));

    await waitFor(() => hasText(dialog, 'The title is required.'));
    expect(page.api.last('POST /physio/patients/:id/cases')?.url).toBe(`/physio/patients/${encodeURIComponent(PID)}/cases`);
    expect(page.api.last('POST /physio/patients/:id/cases')?.data).toHaveProperty('title');

    page.api.on('POST /physio/patients/:id/cases', {});
    await typeInto(byLabel(dialog, /^Case title/), 'Ankle sprain');
    await press(byRole(dialog, 'radio', 'Moderate'));
    await press(byRole(dialog, 'button', 'Create case'));

    await waitFor(() => page.api.calls('POST /physio/patients/:id/cases').length === 2);
    const form = bodyOf<Record<string, string>>(page.api.last('POST /physio/patients/:id/cases'));
    expect(form).toMatchObject({ title: 'Ankle sprain', severity: 'moderate' });
    expect(form).not.toHaveProperty('status');
    expect(form).not.toHaveProperty('end_date');
    await waitFor(() => byRole(page.root, 'dialog') === null, 'the modal to close');
  });

  it('edits a case with PUT, and only asks for an end date once the status is closed', async () => {
    const page = await open();
    page.api.on('PUT /physio/patients/:id/cases/:case', {});

    await press(byRole(page.root, 'button', 'Edit case: Knee sprain'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Edit case'));
    expect(byLabel(dialog, /^Case title/) instanceof HTMLInputElement && (byLabel(dialog, /^Case title/) as HTMLInputElement).value).toBe('Knee sprain');
    // Required like New case: title, status, body area and start date carry the asterisk.
    for (const label of [/^Case title/, /^Status/, /^Body area/]) {
      expect(byLabel(dialog, label)?.getAttribute('aria-required'), String(label)).toBe('true');
    }
    expect(hasText(dialog, 'End date')).toBe(false);

    await choose(byLabel(dialog, /^Status/), 'closed');
    expect(hasText(dialog, 'End date')).toBe(true);
    await press(byRole(dialog, 'button', 'Save changes'));

    await waitFor(() => page.api.last('PUT /physio/patients/:id/cases/:case'));
    expect(page.api.last('PUT /physio/patients/:id/cases/:case')?.url).toBe(`/physio/patients/${encodeURIComponent(PID)}/cases/c1`);
    expect(bodyOf<Record<string, string>>(page.api.last('PUT /physio/patients/:id/cases/:case')).status).toBe('closed');
  });
});

describe('physio patient profile: more actions', () => {
  it('turns reminders off after a confirmation, sending enabled=false', async () => {
    const page = await open();
    page.api.on('PUT /physio/patients/:id/reminders', { data: { message: 'Reminders off.' } });

    await menu(page);
    await press(byRole(page.root, 'menuitem', 'Turn off appointment reminders'));
    const ask = await waitFor(() => allByRole(page.root, 'alertdialog')[0] ?? null);
    expect(page.api.calls('PUT /physio/patients/:id/reminders')).toHaveLength(0);

    await press(byRole(ask, 'button', 'Confirm'));
    await waitFor(() => page.api.last('PUT /physio/patients/:id/reminders'));
    expect(page.api.last('PUT /physio/patients/:id/reminders')?.data).toEqual({ enabled: false });
  });

  it('shows who turned reminders off, and keeps them locked, when someone else did', async () => {
    const page = await open({ reminders_enabled: false, reminders_locked_by: 'the clinic' });

    await menu(page);
    const locked = byRole(page.root, 'menuitem', /Turned off by the clinic/);
    expect(locked?.getAttribute('aria-disabled') ?? locked?.hasAttribute('data-disabled')).toBeTruthy();
    expect(byRole(page.root, 'menuitem', 'Turn on appointment reminders')).toBeNull();
  });

  it('offers activation only when it can be sent, and resend when it can be resent', async () => {
    const none = await open();
    await menu(none);
    expect(byRole(none.root, 'menuitem', /activation link/)).toBeNull();
    none.unmount();

    const send = await open({ activation: { can_send: true, can_resend: false, phone: '+961 70 111 222' } });
    send.api.on('POST /physio/patients/:id/activation', { data: { message: 'Sent.', detail: '' } });
    await menu(send);
    await press(byRole(send.root, 'menuitem', 'Send activation link'));
    const ask = await waitFor(() => allByRole(send.root, 'alertdialog')[0] ?? null);
    expect(hasText(ask, '+961 70 111 222')).toBe(true);
    await press(byRole(ask, 'button', 'Send'));
    await waitFor(() => send.api.last('POST /physio/patients/:id/activation'));
    send.unmount();

    const resend = await open({ activation: { can_send: false, can_resend: true, phone: '' } });
    await menu(resend);
    expect(byRole(resend.root, 'menuitem', 'Resend activation link')).not.toBeNull();
  });

  it('removes the patient only after DELETE is typed, and lists why when the server refuses', async () => {
    const page = await open();
    page.api.on('POST /physio/patients/:id/unlink', invalid({ reasons: ['Open case: Knee sprain', 'Unpaid balance'] }));

    await menu(page);
    await press(byRole(page.root, 'menuitem', 'Remove from list'));
    const ask = await waitFor(() => allByRole(page.root, 'alertdialog')[0] ?? null);
    const confirm = () => byRole(ask, 'button', 'Remove') as HTMLButtonElement;
    expect(confirm().disabled).toBe(true);

    await typeInto(byLabel(ask, 'Type DELETE'), 'delete');
    expect(confirm().disabled).toBe(false);
    await press(confirm());

    await waitFor(() => hasText(page.root, 'Cannot remove this patient'));
    expect(page.api.last('POST /physio/patients/:id/unlink')?.data).toEqual({ confirm: 'DELETE' });
    expect(hasText(page.root, 'Open case: Knee sprain')).toBe(true);
    expect(hasText(page.root, 'Unpaid balance')).toBe(true);
  });

  it('lists the record actions in order', async () => {
    const page = await open();

    await menu(page);
    expect(allByRole(page.root, 'menuitem').map((item) => item.textContent?.trim())).toEqual([
      'Appointment chain',
      'Global documents',
      'Export record',
      'Turn off appointment reminders',
      'Remove from list',
    ]);
  });

  it('hides removal when the patient cannot be removed', async () => {
    const page = await open({ can_remove: false });

    await menu(page);
    expect(byRole(page.root, 'menuitem', 'Remove from list')).toBeNull();
  });
});

describe('physio patient profile: schedule, export, documents', () => {
  it('books an appointment with the booking fields and the default clinic location', async () => {
    const page = await open({}, {
      'GET /physio/patients/:id/appointments': {
        data: {
          name: 'Ali Haddad', initials: 'AH', file_no: null, reminders_enabled: true,
          locations: [{ id: 'L1', name: 'Hamra clinic' }], default_location_id: 'L1', durations: { '45': '45 min' }, types: { followup: 'Follow-up' },
        },
      },
      'POST /physio/patients/:id/appointments': {},
    });

    await press(byRole(page.root, 'button', 'Schedule'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', /New appointment/));
    await waitFor(() => byRole(dialog, 'radio', 'Follow-up')?.getAttribute('aria-checked') === 'true', 'the pickers');
    await waitFor(() => hasText(dialog, 'Ali Haddad'), 'the patient');
    expect(byLabel(dialog, 'Select clinic location')).toBeNull();
    await typeInto(byLabel(dialog, 'Pre-session notes'), 'Bring MRI');
    await press(byRole(dialog, 'button', 'Save appointment'));

    await waitFor(() => page.api.last('POST /physio/patients/:id/appointments'));
    expect(page.api.last('POST /physio/patients/:id/appointments')?.data).toMatchObject({
      bookingTimeHour: '9',
      bookingTimeMinute: '00',
      bookingTimePeriod: 'AM',
      bookingDuration: '45',
      bookingType: 'followup',
      bookingLocationType: 'clinic',
      bookingTherapistLocationId: 'L1',
      bookingNotes: 'Bring MRI',
    });
  });

  it('asks for the clinic only with more than one location, and sends no clinic for a private visit', async () => {
    const page = await open({}, {
      'GET /physio/patients/:id/appointments': {
        data: {
          name: 'Ali Haddad', initials: 'AH', file_no: null, reminders_enabled: true, requires_clinic_location: false,
          locations: [{ id: 'L1', name: 'Hamra clinic' }, { id: 'L2', name: 'Achrafieh clinic' }], default_location_id: 'L1', durations: { '45': '45 min' }, types: { followup: 'Follow-up' },
        },
      },
      'POST /physio/patients/:id/appointments': {},
    });

    await press(byRole(page.root, 'button', 'Schedule'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', /New appointment/));
    const clinic = await waitFor(() => byLabel(dialog, 'Select clinic location') as HTMLSelectElement | null, 'the clinic picker');
    expect(clinic?.value).toBe('L1');

    await press(byRole(dialog, 'radio', 'Private'));
    await press(byRole(dialog, 'button', 'Save appointment'));

    await waitFor(() => page.api.last('POST /physio/patients/:id/appointments'));
    expect(page.api.last('POST /physio/patients/:id/appointments')?.data).toMatchObject({ bookingLocationType: 'private', bookingTherapistLocationId: '' });
  });

  it('queues the export with the sections for the chosen scope', async () => {
    const page = await open({}, { 'POST /physio-dashboard/exports/patient-record': { status: 'queued', title: 'Export queued.' } });

    await menu(page);
    await press(byRole(page.root, 'menuitem', 'Export record'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Export patient record'));
    expect(byRole(dialog, 'radio', 'Full record')?.getAttribute('aria-checked')).toBe('true');
    await press(byRole(dialog, 'radio', 'Cases only'));
    expect(byRole(dialog, 'radio', 'Cases only')?.getAttribute('aria-checked')).toBe('true');
    await press(byRole(dialog, 'button', 'Export PDF'));

    await waitFor(() => page.api.last('POST /physio-dashboard/exports/patient-record'));
    expect(page.api.last('POST /physio-dashboard/exports/patient-record')?.data).toEqual({ patient_id: PID, sections: ['cases', 'notes'] });
  });

  it('lists global documents and deletes one only after a confirmation', async () => {
    const page = await open({}, {
      'GET /physio/patients/:id/documents': { data: [{ key: 'general', title: 'General', open: true, files: [{ id: 'f1', kind: 'global', name: 'mri.pdf', category: null, size: '1 MB', date: '2026-05-01', can_delete: true }] }] },
      'DELETE /physio/patients/:id/documents/:kind/:file': {},
    });

    await menu(page);
    await press(byRole(page.root, 'menuitem', 'Global documents'));
    const docs = await waitFor(() => byRole(page.root, 'dialog', /All files/));
    await waitFor(() => hasText(docs, 'mri.pdf'));

    await press(byRole(docs, 'button', /^mri\.pdf/));
    await waitFor(() => hasText(docs, '1 MB') || hasText(docs, 'Uploaded'));
    const deletes = allByRole(docs, 'button', 'Delete');
    await press(deletes[deletes.length - 1] ?? deletes[0]);
    const ask = await waitFor(() => allByRole(page.root, 'alertdialog')[0] ?? null);
    expect(page.api.calls('DELETE /physio/patients/:id/documents/:kind/:file')).toHaveLength(0);
    await press(byRole(ask, 'button', 'Delete'));

    await waitFor(() => page.api.last('DELETE /physio/patients/:id/documents/:kind/:file'));
    expect(page.api.last('DELETE /physio/patients/:id/documents/:kind/:file')?.url).toBe(`/physio/patients/${encodeURIComponent(PID)}/documents/global/f1`);
  });
});

describe('physio patient profile: while loading', () => {
  it('keeps the record tabs and shows a busy skeleton, not a blank page', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await renderPage(<PatientProfilePage />, { path: URL, routes: { [PROFILE]: () => new Promise((resolve) => { release = resolve; }) } as never });

    expect(byRole(page.root, 'navigation')).not.toBeNull();
    expect(page.root.querySelector('[aria-busy="true"]')).not.toBeNull();
    release({ data: profile() });
    await waitFor(() => hasText(page.root, 'Ali Haddad'));
    expect(page.root.querySelector('[aria-busy="true"]')).toBeNull();
  });
});

describe('physio patient profile: failure', () => {
  it('shows an error rather than a blank page when the profile fails to load', async () => {
    const page = await renderPage(<PatientProfilePage />, { path: URL, routes: { [PROFILE]: reply(500, {}) } });

    await waitFor(() => page.api.calls(PROFILE).length > 0);
    await waitFor(() => hasText(page.root, 'This patient could not be opened.') || byRole(page.root, 'alert'), 'a visible failure');
  });
});

/** The value cell beside a label in the Identity / Contact boxes. */
function valueOf(root: ParentNode, label: string): HTMLElement | null {
  const term = Array.from(root.querySelectorAll('dt')).find((dt) => textOf(dt) === label);
  return (term?.nextElementSibling as HTMLElement | null) ?? null;
}

describe('physio patient profile: production layout', () => {
  let restore: () => void = () => undefined;

  beforeEach(() => window.localStorage.clear());
  afterEach(() => {
    restore();
    restore = () => undefined;
    vi.restoreAllMocks();
  });

  it('draws "Patients / name" in the body with Patients linking to the list, the name as the h1, and no copy button', async () => {
    const page = await open();

    const trail = byRole(page.root, 'navigation', 'breadcrumb');
    expect(textOf(trail)).toBe('Patients/Ali Haddad');
    expect(byRole(trail!, 'link', 'Patients')?.getAttribute('href')).toBe('/physio-dashboard/patients');
    expect(byRole(page.root, 'heading', 'Ali Haddad')?.tagName).toBe('H1');
    expect(byRole(page.root, 'button', /copy/i)).toBeNull();
    expect(byRole(page.root, 'button', 'Schedule')).not.toBeNull();
    expect(byRole(page.root, 'button', 'More actions')).not.toBeNull();
  });

  it('shows the record tabs only below 1024px', async () => {
    restore = mockMedia(['(min-width: 1024px)']);
    const wide = await open();
    expect(byRole(wide.root, 'navigation', 'Patient record sections')).toBeNull();
    wide.unmount();
    restore();

    restore = mockMedia([]);
    const narrow = await open();
    expect(byRole(narrow.root, 'navigation', 'Patient record sections')).not.toBeNull();
  });

  it('folds the patient information card and remembers it, with the active badge in the toggle name', async () => {
    const page = await open();
    const toggle = byRole(page.root, 'button', 'Patient information, Active patient');

    expect(textOf(toggle)).toContain('Patient information');
    expect(textOf(toggle)).toContain('Demographics and contact');
    expect(textOf(toggle)).toContain('Active');
    expect(toggle?.getAttribute('aria-expanded')).toBe('true');

    await press(toggle);
    expect(toggle?.getAttribute('aria-expanded')).toBe('false');
    expect(textOf(toggle)).toContain('Show details');
    expect(window.localStorage.getItem('theralink.physio.patientProfile.infoOpen')).toBe('false');
    expect(valueOf(page.root, 'File number')?.closest('[inert]')).not.toBeNull();
    page.unmount();

    const inactive = await open({ active_cases: 0 });
    expect(byRole(inactive.root, 'button', 'Patient information, Inactive patient')?.getAttribute('aria-expanded')).toBe('false');
    expect(textOf(byRole(inactive.root, 'button', 'Patient information, Inactive patient'))).toContain('Inactive');
  });

  it('starts the information card closed on a phone', async () => {
    restore = mockMedia([], 375);
    const page = await open();

    expect(byRole(page.root, 'button', 'Patient information, Active patient')?.getAttribute('aria-expanded')).toBe('false');
  });

  it('lists identity and contact, with a dash when a value is missing', async () => {
    const page = await open({ date_of_birth: '1992-03-05', phone: ' +961 70 111222 ', phone_display: '+961 70 111 222' });

    expect(textOf(valueOf(page.root, 'File number'))).toBe('F-1001');
    expect(textOf(valueOf(page.root, 'Age'))).toBe('34 yrs');
    expect(textOf(valueOf(page.root, 'Gender'))).toBe('Male');
    expect(textOf(valueOf(page.root, 'Date of birth'))).toBe('Mar 05, 1992');
    const phone = byRole(page.root, 'link', '+961 70 111 222');
    expect(phone?.getAttribute('href')).toBe('tel:+96170111222');
    expect(phone?.getAttribute('dir')).toBe('ltr');
    const email = byRole(page.root, 'link', 'ali@example.test');
    expect(email?.getAttribute('href')).toBe('mailto:ali@example.test');
    expect(email?.getAttribute('title')).toBe('ali@example.test');
    page.unmount();

    const empty = await open({ file_no: null, age: null, age_years: null, gender: null, gender_key: null, date_of_birth: null, phone: null, phone_display: null, email: null });
    for (const label of ['File number', 'Age', 'Gender', 'Date of birth', 'Phone', 'Email']) {
      expect(textOf(valueOf(empty.root, label))).toBe('—');
    }
  });

  it('shows the case count, the folders and their links', async () => {
    const page = await open();
    const id = encodeURIComponent(PID);

    expect(textOf(byRole(page.root, 'button', /^Cases/))).toBe('Cases 1 active / 2');
    const intake = byRole(page.root, 'link', /^Subjective Info/);
    expect(intake?.getAttribute('href')).toBe(`/physio-dashboard/patients/subjective-info?patient_id=${id}`);
    expect(textOf(intake)).toContain('Intake forms');
    expect(intake?.getAttribute('title')).toBe('Overview and demographics');
    const health = byRole(page.root, 'link', /^Health Profile/);
    expect(health?.getAttribute('href')).toBe(`/physio-dashboard/patients/medical-history?patient_id=${id}`);
    expect(textOf(health)).toContain('Not filled');
    expect(health?.getAttribute('title')).toBe('Conditions, rehab, surgery, files');
    page.unmount();

    const one = await open({ health_profile_count: 1, active_cases: 2 });
    expect(textOf(byRole(one.root, 'link', /^Health Profile/))).toContain('1 record');
    expect(textOf(byRole(one.root, 'button', /^Cases/))).toBe('Cases 2 active');
    one.unmount();

    const many = await open({ health_profile_count: 3, cases: [], active_cases: 0, total_cases: 0 });
    expect(textOf(byRole(many.root, 'link', /^Health Profile/))).toContain('3 records');
    expect(textOf(byRole(many.root, 'button', /^Cases/))).toBe('Cases None yet');
  });

  it('books from "Book now" with the Schedule modal, and links the next visit when there is one', async () => {
    const page = await open({}, { 'GET /physio/patients/:id/appointments': { data: { name: 'Ali Haddad', initials: 'AH', file_no: null, reminders_enabled: true, locations: [], durations: { '45': '45 min' }, types: { followup: 'Follow-up' } } } });

    await press(byRole(page.root, 'button', /^Next visit Book now/));
    await waitFor(() => byRole(page.root, 'dialog', /New appointment/), 'the booking modal');
    page.unmount();

    const booked = await open({ next_appointment: { date: '2026-11-20', time: '10:00 AM' } });
    const visit = byRole(booked.root, 'link', /^Next visit/);
    expect(textOf(visit)).toBe('Next visit Nov 20 · 10:00 AM');
    expect(visit?.getAttribute('href')).toBe('/physio-dashboard/patients/appointments?patient_id=p');
  });

  it('opens the folded cases card and scrolls to it from the Cases tile', async () => {
    const scrolled = vi.spyOn(Element.prototype, 'scrollIntoView');
    const page = await open();
    const toggle = byRole(page.root, 'button', 'Toggle cases list');

    await press(toggle);
    expect(toggle?.getAttribute('aria-expanded')).toBe('false');
    expect(window.localStorage.getItem('theralink.physio.patientProfile.casesOpen')).toBe('false');
    expect(byRole(page.root, 'table')).toBeNull();

    await press(byRole(page.root, 'button', /^Cases/));
    expect(toggle?.getAttribute('aria-expanded')).toBe('true');
    expect(window.localStorage.getItem('theralink.physio.patientProfile.casesOpen')).toBe('true');
    expect(scrolled.mock.contexts.map((element) => (element as Element).id)).toContain('section-cases');
  });

  it('draws the cases table as production: caps headers, status dots, formatted dates, edit and view actions, and the footer', async () => {
    const page = await open({
      cases: [
        caseRow('c1', 'Knee sprain', { injury_date: '2026-11-10', assessment: 'done' }),
        caseRow('c2', 'Old shoulder', { status: 'closed', closed: true, severity: null }),
      ],
    });

    expect(Array.from(page.root.querySelectorAll('th')).map((cell) => textOf(cell))).toEqual(['#', 'Case title', 'Body area', 'Severity', 'Assessment', 'Status', 'Start date', '']);
    const [first, second] = allByRole(page.root, 'link', /^View case (?!details)/);
    expect(textOf(first)).toContain('Knee sprain');
    expect(textOf(first)).toContain('Done');
    expect(textOf(first)).toContain('Active');
    expect(textOf(first)).toContain('Nov 10, 2026');
    expect(first.querySelector('[data-slot="status-dot"]')).not.toBeNull();
    expect(textOf(second)).toContain('Pending');
    expect(textOf(second)).toContain('Closed');
    expect(textOf(second)).toContain('May 01, 2026');

    expect(byRole(page.root, 'link', 'View case details: Knee sprain')?.getAttribute('href')).toBe('/physio-dashboard/patients/case?patient_id=p&case_id=c1');
    expect(byRole(page.root, 'link', 'View case details: Old shoulder')).not.toBeNull();
    expect(byRole(page.root, 'button', 'Edit case: Knee sprain')).not.toBeNull();
    expect(byRole(page.root, 'button', 'Edit case: Old shoulder')).toBeNull();

    expect(hasText(page.root, 'Showing 1–2 of 2 cases')).toBe(true);
    expect(byRole(page.root, 'button', 'Go to next page')).toBeNull();
  });

  it('prints age and gender from the numeric and key fields, in English', async () => {
    const page = await open({ age_years: 36, gender_key: 'female' });

    expect(hasText(page.root, '36 yrs')).toBe(true);
    expect(hasText(page.root, 'Female')).toBe(true);
  });

  it('prints age and gender in Arabic with the Arabic plural, and a dash when unknown', async () => {
    const page = await open({ age_years: 36, gender_key: 'female' }, {}, 'ar');
    expect(hasText(page.root, '٣٦ سنة')).toBe(true);
    expect(hasText(page.root, 'أنثى')).toBe(true);
    page.unmount();

    const few = await open({ age_years: 5, gender_key: 'male' }, {}, 'ar');
    expect(hasText(few.root, '٥ سنوات')).toBe(true);
    expect(hasText(few.root, 'ذكر')).toBe(true);
    few.unmount();

    const none = await open({ age_years: null, gender_key: null });
    expect(hasText(none.root, '36 yrs')).toBe(false);
  });

  it('prints the start date with the Arabic month in Arabic', async () => {
    const page = await open({ cases: [caseRow('c1', 'Knee sprain', { injury_date: '2026-11-10' })] }, {}, 'ar');

    const row = byRole(page.root, 'link', 'عرض الحالة Knee sprain');
    expect(textOf(row)).toContain('نوفمبر');
    expect(textOf(row)).not.toContain('Nov');
  });

  it('lists the cases as cards below md, each opening its case, with edit and view', async () => {
    restore = mockMedia([], 375);
    const page = await open();

    expect(byRole(page.root, 'table')).toBeNull();
    const opener = byRole(page.root, 'link', 'View case Knee sprain');
    const card = opener?.closest<HTMLElement>('[role="listitem"]') ?? null;
    expect(card).not.toBeNull();
    expect(textOf(card)).toContain('Active');
    expect(textOf(card)).toContain('Knee');
    expect(textOf(card)).toContain('Mild');
    expect(textOf(card)).toContain('May 01, 2026');
    expect(byRole(card!, 'button', 'Edit case: Knee sprain')).not.toBeNull();
    expect(byRole(card!, 'link', 'View case details: Knee sprain')).not.toBeNull();
    expect(hasText(page.root, 'Showing 1–2 of 2 cases')).toBe(true);

    await press(opener);
    expect(page.location().search).toContain('case_id=c1');
  });
});
