// @vitest-environment jsdom
import { act } from 'react';
import { afterEach, describe, expect, it } from 'vitest';
import { bodyOf, invalid, reply, type Handler, type RecordedRequest } from '@/test/api';
import { byLabel, byRole, choose, hasText, press, submit, textOf, typeInto, waitFor } from '@/test/dom';
import { mockMedia } from '@/test/media';
import { renderPage } from '@/test/renderPage';
import type { PatientProfile } from '../../../lib/api/physio/patientProfile';
import type { SubjectiveInfo } from '../../../lib/api/physio/patientRecord';
import { SubjectiveInfoPage } from './SubjectiveInfoPage';

const SUBJECTIVE = '/physio/patients/p1/subjective';
const PROFILE = 'GET /physio/patients/p1/profile';

/** The patient information card reads the profile (file number, age, contact, cases, next visit). */
function profile(extra: Partial<PatientProfile> = {}): PatientProfile {
  return {
    patient_id: 'p1',
    name: 'Rana Haddad',
    initials: 'RH',
    file_no: 'F-1001',
    reminders_enabled: true,
    reminders_locked_by: null,
    can_remove: true,
    activation: { can_send: false, can_resend: false, phone: '' },
    age: '34 yrs',
    age_years: 34,
    gender_key: 'female',
    date_of_birth: '1992-03-04',
    health_profile_count: 0,
    gender: 'Female',
    phone: '+96170123456',
    phone_display: '+961 70 123 456',
    email: 'rana@example.test',
    active_cases: 1,
    total_cases: 3,
    next_appointment: null,
    links: { appointments: '/physio-dashboard/patients/appointments?patient_id=p1', patients: '/physio-dashboard/patients' },
    cases: [],
    body_areas: [],
    ...extra,
  };
}

function info(extra: Partial<SubjectiveInfo> = {}): SubjectiveInfo {
  return {
    patient_id: 'p1',
    reports_access: { label: 'Pending', can_resend: true },
    name: 'Rana Haddad',
    initials: 'RH',
    age: '34 yrs',
    gender: 'Female',
    nationality: 'Lebanese',
    active_cases: 1,
    total_cases: 3,
    next_appointment: { date: 'Nov 9', time: '10:00' },
    links: { profile: '/physio-dashboard/patients/profile?patient_id=p1', appointments: '/physio-dashboard/patients/appointments?patient_id=p1' },
    profileForm: { first_name: 'Rana', last_name: 'Haddad', middle_name: '', email: 'rana@example.test', phone: '+96170123456', address: '', profession: '', clinical_note: '' },
    form_blood_type: 'O+',
    editable: ['middle_name', 'email', 'blood_type'],
    phone_countries: [{ iso: 'LB', name: 'Lebanon', dial: '961', flag: '' }],
    nationalities: [],
    ...extra,
    lock_reason: extra.lock_reason ?? 'locked',
  };
}

const open = (routes: Record<string, Handler> = {}, search = '?patient_id=p1') =>
  renderPage(<SubjectiveInfoPage />, { path: `/physio-dashboard/patients/subjective-info${search}`, routes: { [`GET ${SUBJECTIVE}`]: { data: info() }, [PROFILE]: { data: profile() }, ...routes } });

async function loaded(routes: Record<string, Handler> = {}) {
  const page = await open(routes);
  await waitFor(() => byRole(page.root, 'tablist', 'Subjective info sections'), 'the subjective info');
  return page;
}

const form = (root: HTMLElement) => root.querySelector('form');
const saved = () => ({ data: { ...info(), saved: true } });

describe('SubjectiveInfoPage', () => {
  let restoreMedia: (() => void) | null = null;
  afterEach(() => {
    restoreMedia?.();
    restoreMedia = null;
  });

  it('shows the production title with no summary line, and locks the fields this therapist may not change', async () => {
    const page = await loaded();

    expect(textOf(byRole(page.root, 'heading', 'Subjective Info'))).toBe('Subjective Info');
    expect(hasText(page.root, '34 yrs · Female · Lebanese')).toBe(false);
    expect(hasText(page.root, '1 active of 3 cases')).toBe(false);
    expect(hasText(page.root, 'Files access: Pending')).toBe(true);
    expect(byLabel(page.root, 'First name')?.hasAttribute('readonly')).toBe(true);
    expect(byLabel(page.root, 'Email')?.hasAttribute('readonly')).toBe(false);
    expect(byRole(page.root, 'link', 'Intake')?.getAttribute('aria-current')).toBe('page');
    expect(byRole(page.root, 'button', 'Save changes')?.hasAttribute('disabled')).toBe(true);
  });

  it('draws the trail in the page (Patients / name / Subjective Info) and keeps the panel label in the top bar', async () => {
    const page = await loaded();

    expect(page.meta().header).toBe('panel');
    expect(page.meta().breadcrumbs).toBeUndefined();
    expect(byRole(page.root, 'link', 'Patients')?.getAttribute('href')).toContain('/physio-dashboard/patients');
    expect(byRole(page.root, 'link', 'Rana Haddad')?.getAttribute('href')).toContain('/physio-dashboard/patients/profile?patient_id=p1');
  });

  it('shows the record tabs only below 1024px', async () => {
    restoreMedia = mockMedia(['(min-width: 1024px)']);
    const page = await loaded();

    expect(byRole(page.root, 'link', 'Intake')).toBeNull();
  });

  it('sums up the patient in the information card: identity, contact, additional details, cases and next visit', async () => {
    const page = await loaded({
      [`GET ${SUBJECTIVE}`]: { data: info({ profileForm: { ...info().profileForm, address: 'Beirut', emergency_contact_name: 'Nadia', emergency_contact_relation: 'Mother', family_tel: '+96171000111' } }) },
    });
    const card = byRole(page.root, 'button', 'Patient information, Active patient')?.closest('section') as HTMLElement;

    expect(byRole(page.root, 'button', 'Patient information, Active patient')?.getAttribute('aria-expanded')).toBe('true');
    expect(hasText(card, 'Demographics, contact, and clinical details')).toBe(true);
    expect(hasText(card, 'F-1001')).toBe(true);
    expect(hasText(card, 'Additional details')).toBe(true);
    expect(hasText(card, 'Lebanese')).toBe(true);
    expect(hasText(card, 'O+')).toBe(true);
    expect(hasText(card, 'Beirut')).toBe(true);
    expect(hasText(card, 'Nadia · Mother')).toBe(true);
    const phone = byRole(card, 'link', '+961 70 123 456');
    expect(phone?.getAttribute('href')).toBe('tel:+96170123456');
    expect(phone?.getAttribute('dir')).toBe('ltr');
    expect(byRole(card, 'link', /Cases/)?.getAttribute('href')).toContain('/physio-dashboard/patients/profile?patient_id=p1');
    expect(byRole(card, 'button', /Next visit/)).not.toBeNull();
  });

  it('links the next visit to the appointment chain when there is one', async () => {
    const page = await loaded({ [PROFILE]: { data: profile({ next_appointment: { date: '2026-11-20', time: '10:00 AM' } }) } });

    expect(byRole(page.root, 'link', /Next visit/)?.getAttribute('href')).toContain('/physio-dashboard/patients/appointments?patient_id=p1');
  });

  it('shows the identity lock line while a shared field is locked, and the edit line when every field is open', async () => {
    const locked = await loaded();
    expect(hasText(locked.root, 'Identity is locked. Ask admin to change it.')).toBe(true);
    locked.unmount();

    const unlocked = await loaded({
      [`GET ${SUBJECTIVE}`]: { data: info({ editable: ['first_name', 'last_name', 'middle_name', 'date_of_birth', 'gender', 'nationality', 'phone', 'email', 'blood_type', 'address'], lock_reason: 'none' }) },
    });
    expect(hasText(unlocked.root, 'Identity is locked. Ask admin to change it.')).toBe(false);
    expect(hasText(unlocked.root, 'Edit fields directly — save when something changes')).toBe(true);
  });

  it('shows the shared-patient identity notice when lock_reason is shared', async () => {
    const page = await loaded({
      [`GET ${SUBJECTIVE}`]: { data: info({ lock_reason: 'shared' }) },
    });
    expect(hasText(page.root, 'This patient is also followed by another practitioner. Ask admin to change identity.')).toBe(true);
  });

  it('colours the files access pill by its state', async () => {
    const page = await loaded({ [`GET ${SUBJECTIVE}`]: { data: info({ reports_access: { label: 'Accepted', can_resend: false } }) } });

    const pill = Array.from(page.root.querySelectorAll('[data-tone]')).find((node) => textOf(node).includes('Files access: Accepted'));
    expect(pill?.getAttribute('data-tone')).toBe('success');
    expect(byRole(page.root, 'button', 'Resend access request')).toBeNull();
  });

  it('keeps the record tabs and shows a busy form skeleton while it loads', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await open({ [`GET ${SUBJECTIVE}`]: () => new Promise((resolve) => { release = resolve; }) });

    expect(byRole(page.root, 'link', 'Intake')?.getAttribute('aria-current')).toBe('page');
    expect(page.root.querySelector('[aria-busy="true"]')).not.toBeNull();
    release({ data: info() });
    await waitFor(() => byRole(page.root, 'tablist', 'Subjective info sections'));
    expect(page.root.querySelector('[aria-busy="true"]')).toBeNull();
  });

  it('saves from the pinned bar through the same form', async () => {
    const page = await loaded({ [`PUT ${SUBJECTIVE}/overview`]: saved() });
    const save = byRole(page.root, 'button', 'Save changes');

    expect(save?.getAttribute('type')).toBe('submit');
    expect(save?.getAttribute('form')).toBe(form(page.root)?.id);
    await typeInto(byLabel(page.root, 'Email'), 'rana.h@example.test');
    await press(byRole(page.root, 'button', 'Save changes'));
    await waitFor(() => page.api.calls(`PUT ${SUBJECTIVE}/overview`).length === 1);
  });

  it('resends the files access request', async () => {
    const page = await loaded({ 'POST /physio/patients/p1/reports-access/resend': { data: { sent: true } } });

    await press(byRole(page.root, 'button', 'Resend access request'));
    await waitFor(() => page.api.calls('POST /physio/patients/p1/reports-access/resend').length === 1);
  });

  it('saves the overview with what changed, then has nothing unsaved', async () => {
    const page = await loaded({ [`PUT ${SUBJECTIVE}/overview`]: saved() });

    await typeInto(byLabel(page.root, 'Email'), 'rana.h@example.test');
    await choose(byLabel(page.root, 'Blood type'), 'A+');
    expect(hasText(page.root, 'Unsaved changes')).toBe(true);
    await submit(form(page.root));

    await waitFor(() => hasText(page.root, 'No unsaved changes'));
    const body = bodyOf<{ profileForm: Record<string, unknown>; form_blood_type: string; confirm_handoff: boolean }>(page.api.last(`PUT ${SUBJECTIVE}/overview`));
    expect(body.profileForm).toMatchObject({ first_name: 'Rana', email: 'rana.h@example.test' });
    expect(body.form_blood_type).toBe('A+');
    expect(body.confirm_handoff).toBe(false);
  });

  it('capitalises a name when the field is left', async () => {
    const page = await loaded({ [`PUT ${SUBJECTIVE}/overview`]: saved() });
    const middle = byLabel(page.root, 'Middle name')!;

    await typeInto(middle, "rose-marie o'neil");
    await act(async () => {
      middle.dispatchEvent(new FocusEvent('focusout', { bubbles: true }));
    });

    expect((middle as HTMLInputElement).value).toBe("Rose-Marie O'Neil");
  });

  it('shows a 422 until that field is changed', async () => {
    const page = await loaded({ [`PUT ${SUBJECTIVE}/overview`]: invalid({ 'profileForm.email': ['The email has already been taken.'] }) });

    await typeInto(byLabel(page.root, 'Email'), 'taken@example.test');
    await submit(form(page.root));
    await waitFor(() => hasText(page.root, 'The email has already been taken.'));

    await typeInto(byLabel(page.root, 'Email'), 'rana@example.test');
    expect(hasText(page.root, 'The email has already been taken.')).toBe(false);
  });

  it('asks before moving portal access from the guardian to the patient, then saves with the confirmation', async () => {
    const answer = (request: RecordedRequest) =>
      (request.data as { confirm_handoff: boolean }).confirm_handoff
        ? saved()
        : { data: { saved: false, requires_handoff_confirmation: true, handoff: { guardian_name: 'Nadia Haddad', relationship: 'Mother', patient_name: 'Rana Haddad' } } };
    const page = await loaded({ [`PUT ${SUBJECTIVE}/overview`]: answer });

    await typeInto(byLabel(page.root, 'Email'), 'rana.own@example.test');
    await submit(form(page.root));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'), 'the handoff confirmation');
    expect(hasText(dialog, 'Guardian Nadia Haddad (Mother) will lose portal access to this patient.')).toBe(true);
    expect(hasText(page.root, 'Unsaved changes')).toBe(true);

    await press(byRole(dialog, 'button', 'Confirm transfer'));
    await waitFor(() => hasText(page.root, 'No unsaved changes'));
    expect(page.api.calls(`PUT ${SUBJECTIVE}/overview`).map((request) => (request.data as { confirm_handoff: boolean }).confirm_handoff)).toEqual([false, true]);
  });

  it('discards the edits', async () => {
    const page = await loaded();

    await typeInto(byLabel(page.root, 'Email'), 'other@example.test');
    await press(byRole(page.root, 'button', 'Discard'));

    expect((byLabel(page.root, 'Email') as HTMLInputElement).value).toBe('rana@example.test');
    expect(hasText(page.root, 'No unsaved changes')).toBe(true);
  });

  it('saves the demographic tab on its own URL', async () => {
    const page = await loaded({ [`PUT ${SUBJECTIVE}/clinical`]: saved() });

    await press(byRole(page.root, 'tab', 'Demographic'));
    await typeInto(byLabel(page.root, 'Profession'), 'Engineer');
    await typeInto(byLabel(page.root, 'Clinical note'), 'Prefers morning sessions.');
    await submit(form(page.root));

    await waitFor(() => page.api.calls(`PUT ${SUBJECTIVE}/clinical`).length === 1);
    expect(bodyOf<{ profileForm: Record<string, unknown> }>(page.api.last(`PUT ${SUBJECTIVE}/clinical`)).profileForm).toMatchObject({ profession: 'Engineer', clinical_note: 'Prefers morning sessions.' });
  });

  /*
   * Pinned before the production layout rebuild: the two saves keep their URL, method and body, and the
   * unsaved-changes note keeps working the same way (one draft shared by both tabs).
   */
  describe('save contract', () => {
    it('saves the overview with PUT …/subjective/overview: the whole form, the blood type and the handoff flag, nothing else', async () => {
      const page = await loaded({ [`PUT ${SUBJECTIVE}/overview`]: saved() });

      await typeInto(byLabel(page.root, 'Email'), 'rana.h@example.test');
      await submit(form(page.root));
      await waitFor(() => page.api.calls(`PUT ${SUBJECTIVE}/overview`).length === 1);

      const request = page.api.last(`PUT ${SUBJECTIVE}/overview`)!;
      expect(request.method).toBe('PUT');
      expect(request.url).toBe(`${SUBJECTIVE}/overview`);
      expect(request.data).toEqual({
        profileForm: { ...info().profileForm, email: 'rana.h@example.test' },
        form_blood_type: 'O+',
        confirm_handoff: false,
      });
    });

    it('saves the demographic tab with PUT …/subjective/clinical and the same body shape', async () => {
      const page = await loaded({ [`PUT ${SUBJECTIVE}/clinical`]: saved() });

      await press(byRole(page.root, 'tab', 'Demographic'));
      await typeInto(byLabel(page.root, 'Profession'), 'Engineer');
      await submit(form(page.root));
      await waitFor(() => page.api.calls(`PUT ${SUBJECTIVE}/clinical`).length === 1);

      const request = page.api.last(`PUT ${SUBJECTIVE}/clinical`)!;
      expect(request.method).toBe('PUT');
      expect(request.url).toBe(`${SUBJECTIVE}/clinical`);
      expect(request.data).toEqual({
        profileForm: { ...info().profileForm, profession: 'Engineer' },
        form_blood_type: 'O+',
        confirm_handoff: false,
      });
      expect(page.api.calls(`PUT ${SUBJECTIVE}/overview`)).toHaveLength(0);
    });

    it('says when there is something unsaved, offers Discard only then, and keeps the draft across the tabs', async () => {
      const page = await loaded();

      expect(hasText(page.root, 'No unsaved changes')).toBe(true);
      expect(byRole(page.root, 'button', 'Save changes')?.hasAttribute('disabled')).toBe(true);
      expect(byRole(page.root, 'button', 'Discard')).toBeNull();

      await typeInto(byLabel(page.root, 'Email'), 'rana.h@example.test');
      expect(hasText(page.root, 'Unsaved changes')).toBe(true);
      expect(hasText(page.root, 'No unsaved changes')).toBe(false);
      expect(byRole(page.root, 'button', 'Save changes')?.hasAttribute('disabled')).toBe(false);
      expect(byRole(page.root, 'button', 'Discard')).not.toBeNull();

      await press(byRole(page.root, 'tab', 'Demographic'));
      expect(hasText(document.body, 'You have unsaved changes')).toBe(true);
      await press(byRole(document.body, 'button', 'Keep editing'));
      expect(hasText(page.root, 'Unsaved changes')).toBe(true);
      expect(hasText(page.root, 'No unsaved changes')).toBe(false);
      expect((byLabel(page.root, 'Email') as HTMLInputElement).value).toBe('rana.h@example.test');

      await press(byRole(page.root, 'button', 'Discard'));
      expect(hasText(page.root, 'No unsaved changes')).toBe(true);
      expect(byRole(page.root, 'button', 'Discard')).toBeNull();
    });
  });

  it('says the patient is not on the list for a 404, offers a retry for other failures, and asks for a patient without one', async () => {
    const missing = await open({ [`GET ${SUBJECTIVE}`]: reply(404, {}) });
    await waitFor(() => hasText(missing.root, 'This patient is not on your list.'));
    missing.unmount();

    const failed = await open({ [`GET ${SUBJECTIVE}`]: reply(500, {}) });
    await waitFor(() => byRole(failed.root, 'alert'));
    failed.unmount();

    const none = await open({}, '');
    expect(hasText(none.root, 'Open subjective info from a patient profile.')).toBe(true);
  });
});
