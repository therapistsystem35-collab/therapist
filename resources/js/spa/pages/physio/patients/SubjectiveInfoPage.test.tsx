// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it } from 'vitest';
import { bodyOf, invalid, reply, type Handler, type RecordedRequest } from '@/test/api';
import { byLabel, byRole, choose, hasText, press, submit, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { SubjectiveInfo } from '../../../lib/api/physio/patientRecord';
import { SubjectiveInfoPage } from './SubjectiveInfoPage';

const SUBJECTIVE = '/physio/patients/p1/subjective';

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
  };
}

const open = (routes: Record<string, Handler> = {}, search = '?patient_id=p1') =>
  renderPage(<SubjectiveInfoPage />, { path: `/physio-dashboard/patients/subjective-info${search}`, routes: { [`GET ${SUBJECTIVE}`]: { data: info() }, ...routes } });

async function loaded(routes: Record<string, Handler> = {}) {
  const page = await open(routes);
  await waitFor(() => byRole(page.root, 'tablist', 'Subjective info sections'), 'the subjective info');
  return page;
}

const form = (root: HTMLElement) => root.querySelector('form');
const saved = () => ({ data: { ...info(), saved: true } });

describe('SubjectiveInfoPage', () => {
  it('sums up the patient, and locks the fields this therapist may not change', async () => {
    const page = await loaded();

    expect(hasText(page.root, '34 yrs · Female · Lebanese')).toBe(true);
    expect(hasText(page.root, '1 active of 3 cases · Next Nov 9 10:00')).toBe(true);
    expect(hasText(page.root, 'Files access: Pending')).toBe(true);
    expect(byLabel(page.root, 'First name')?.hasAttribute('readonly')).toBe(true);
    expect(byLabel(page.root, 'Email')?.hasAttribute('readonly')).toBe(false);
    expect(byRole(page.root, 'link', 'Intake')?.getAttribute('aria-current')).toBe('page');
    expect(byRole(page.root, 'button', 'Save changes')?.hasAttribute('disabled')).toBe(true);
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
