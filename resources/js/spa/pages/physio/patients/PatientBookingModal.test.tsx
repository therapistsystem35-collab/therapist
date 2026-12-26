// @vitest-environment jsdom
import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { afterEach, describe, expect, it } from 'vitest';
import { bodyOf, invalid, type Handler } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, key, press, typeInto, waitFor, waitForGone } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { clearModalDrafts } from '@/lib/hooks/useModalDraft';
import { usePatientAppointments, type PatientAppointments } from '@/lib/api/physio/appointments';
import { PatientBookingModal } from './PatientBookingModal';

const APPOINTMENTS = '/physio/patients/p1/appointments';

const payload = (extra: Partial<PatientAppointments> = {}): { data: PatientAppointments } => ({
  data: {
    patient_id: 'p1',
    name: 'Rana Haddad',
    file_no: 'F-102',
    initials: 'RH',
    reminders_enabled: true,
    today: '2026-11-07',
    seed: { year: 2026, month: 11 },
    counts: {},
    appointments: [],
    locations: [{ id: 'loc1', name: 'Hamra Clinic' }, { id: 'loc2', name: 'Achrafieh Clinic' }],
    default_location_id: 'loc1',
    requires_clinic_location: false,
    durations: { '30': '30 min', '45': '45 min', '60': '60 min' },
    types: { initial: 'Initial', followup: 'Follow-up', reassessment: 'Re-assessment', discharge: 'Discharge' },
    ...extra,
  } as PatientAppointments,
});

/** Loads the visits first, as the Visits page does, so the modal opens with the server's today and the default clinic. */
function Host({ patientId = 'p1' }: { patientId?: string }) {
  const [open, setOpen] = useState(false);
  const visits = usePatientAppointments(patientId);

  if (!visits.data) {
    return null;
  }

  return (
    <>
      <Button variant="secondary" type="button" onClick={() => setOpen(true)}>Open booking</Button>
      <PatientBookingModal patientId={patientId} open={open} onClose={() => setOpen(false)} />
    </>
  );
}

const loaded = async (routes: Record<string, Handler> = {}, locale: 'en' | 'ar' = 'en') =>
  renderPage(<Host />, { panel: null, locale, routes: { [`GET ${APPOINTMENTS}`]: payload(), [`POST ${APPOINTMENTS}`]: { data: { id: 'a9' } }, ...routes } });

const openIt = async (page: Awaited<ReturnType<typeof loaded>>, title: RegExp = /New appointment/): Promise<HTMLElement> => {
  await press(await waitFor(() => byRole(page.root, 'button', 'Open booking'), 'the page'));
  const dialog = await waitFor(() => byRole(page.root, 'dialog', title), 'the booking modal');
  return dialog;
};

const closed = (page: Awaited<ReturnType<typeof loaded>>) => waitForGone(() => byRole(page.root, 'dialog', /New appointment/), 'the booking modal');

afterEach(() => clearModalDrafts());

describe('PatientBookingModal', () => {
  it('shows the Filament sections, the pre-filled patient and the schedule fields', async () => {
    const page = await loaded();
    const dialog = await openIt(page);

    expect(hasText(dialog, 'Schedule a session for this patient.')).toBe(true);
    for (const label of ['Patient', 'Schedule', 'Appointment type', 'Notes']) {
      expect(allByRole(dialog, 'heading', label).length, label).toBe(1);
    }
    expect(allByRole(dialog, 'separator').length).toBe(3);
    expect(hasText(dialog, 'RH')).toBe(true);
    expect(hasText(dialog, 'Rana Haddad')).toBe(true);
    expect(hasText(dialog, 'F-102')).toBe(true);
    expect(hasText(dialog, 'Patient is pre-filled for this visit.')).toBe(true);
    expect(hasText(dialog, 'Reminders are off for this patient.')).toBe(false);
    expect(hasText(dialog, 'Nov 7, 2026')).toBe(true);
    expect(byRole(dialog, 'button', 'Cancel')).not.toBeNull();
    expect(byRole(dialog, 'button', 'Save appointment')).not.toBeNull();
  });

  it('stacks Cancel above Save on phones and sizes the date trigger like the other controls', async () => {
    const page = await loaded();
    const dialog = await openIt(page);
    const cancel = byRole(dialog, 'button', 'Cancel') as HTMLElement;
    const save = byRole(dialog, 'button', 'Save appointment') as HTMLElement;
    const form = dialog.querySelector('form') as HTMLElement;

    expect(cancel.parentElement).toBe(save.parentElement);
    expect(cancel.parentElement?.className).toContain('max-md:flex-col');
    expect(cancel.parentElement?.className).not.toContain('reverse');
    expect(cancel.compareDocumentPosition(save) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    expect(form.className).toContain('[&_[data-slot=popover-trigger][aria-required]]:h-10');
    expect(form.className).toContain('[data-slot=popover-trigger][aria-required]');
    expect(dialog.querySelector('[data-slot=popover-trigger][aria-required]')).not.toBeNull();
  });

  it('says when reminders are off', async () => {
    const page = await loaded({ [`GET ${APPOINTMENTS}`]: payload({ reminders_enabled: false }) });
    const dialog = await openIt(page);

    expect(hasText(dialog, 'Reminders are off for this patient.')).toBe(true);
  });

  it('starts as 9:00 AM, 45 min, a follow-up at the default clinic, with no blank clinic option', async () => {
    const page = await loaded();
    const dialog = await openIt(page);
    const duration = byLabel(dialog, /^Duration/) as HTMLSelectElement;
    const clinic = byLabel(dialog, 'Select clinic location') as HTMLSelectElement;

    expect((byLabel(dialog, 'Hour') as HTMLInputElement).value).toBe('9');
    expect((byLabel(dialog, 'Minute') as HTMLInputElement).value).toBe('00');
    expect(byRole(dialog, 'radio', 'AM')?.getAttribute('aria-checked')).toBe('true');
    expect(duration.value).toBe('45');
    expect(duration.selectedOptions[0].textContent).toBe('45 min');
    expect(Array.from(duration.options).map((option) => option.textContent)).toEqual(['30 min', '45 min', '60 min']);
    expect(byRole(dialog, 'radio', 'Follow-up')?.getAttribute('aria-checked')).toBe('true');
    expect(clinic.value).toBe('loc1');
    expect(Array.from(clinic.options).map((option) => option.value)).toEqual(['loc1', 'loc2']);
    expect(byRole(dialog, 'radio', 'Private')?.getAttribute('aria-checked')).toBe('false');
  });

  it('offers the four types as one segmented control and the notes as two 5000-character rows', async () => {
    const page = await loaded();
    const dialog = await openIt(page);
    const notes = byLabel(dialog, 'Pre-session notes') as HTMLTextAreaElement;

    expect(allByRole(byRole(dialog, 'radiogroup', 'Appointment type')!, 'radio').map((radio) => radio.textContent)).toEqual(['Initial', 'Follow-up', 'Re-assessment', 'Discharge']);
    expect(notes.rows).toBe(2);
    expect(notes.maxLength).toBe(5000);
    expect(notes.placeholder).toBe('Pre-session notes or reminders…');
  });

  it('shows a clinic select inside the Clinic option only with several clinics, and a hint with none', async () => {
    const single = await loaded({ [`GET ${APPOINTMENTS}`]: payload({ locations: [{ id: 'loc1', name: 'Hamra Clinic' }] }) });
    const dialog = await openIt(single);
    expect(byLabel(dialog, 'Select clinic location')).toBeNull();
    await press(byRole(dialog, 'button', 'Save appointment'));
    await waitFor(() => single.api.calls(`POST ${APPOINTMENTS}`).length === 1);
    expect(bodyOf(single.api.last(`POST ${APPOINTMENTS}`))).toMatchObject({ bookingLocationType: 'clinic', bookingTherapistLocationId: 'loc1' });
    single.unmount();

    const none = await loaded({ [`GET ${APPOINTMENTS}`]: payload({ locations: [], default_location_id: '', requires_clinic_location: true }) });
    const noneDialog = await openIt(none);
    expect(hasText(noneDialog, 'No clinic locations yet. Add one in Settings → Appointment before booking a clinic appointment.')).toBe(true);
  });

  it('sends the chosen values under the booking keys', async () => {
    const page = await loaded();
    const dialog = await openIt(page);

    await typeInto(byLabel(dialog, 'Hour'), '11');
    await typeInto(byLabel(dialog, 'Minute'), '30');
    await press(byRole(dialog, 'radio', 'PM'));
    await choose(byLabel(dialog, /^Duration/), '60');
    await choose(byLabel(dialog, 'Select clinic location'), 'loc2');
    await press(byRole(dialog, 'radio', 'Initial'));
    await typeInto(byLabel(dialog, 'Pre-session notes'), 'First assessment');
    await press(byRole(dialog, 'button', 'Save appointment'));

    await waitFor(() => page.api.calls(`POST ${APPOINTMENTS}`).length === 1);
    expect(bodyOf(page.api.last(`POST ${APPOINTMENTS}`))).toEqual({
      bookingDate: '2026-11-07',
      bookingTimeHour: '11',
      bookingTimeMinute: '30',
      bookingTimePeriod: 'PM',
      bookingDuration: '60',
      bookingType: 'initial',
      bookingLocationType: 'clinic',
      bookingTherapistLocationId: 'loc2',
      bookingNotes: 'First assessment',
    });
    await closed(page);
  });

  it('sends no clinic for a private visit', async () => {
    const page = await loaded();
    const dialog = await openIt(page);

    await press(byRole(dialog, 'radio', 'Private'));
    await press(byRole(dialog, 'button', 'Save appointment'));

    await waitFor(() => page.api.calls(`POST ${APPOINTMENTS}`).length === 1);
    expect(bodyOf(page.api.last(`POST ${APPOINTMENTS}`))).toMatchObject({ bookingLocationType: 'private', bookingTherapistLocationId: '' });
  });

  it('keeps the modal open with the 422 message under the time', async () => {
    const page = await loaded({ [`POST ${APPOINTMENTS}`]: invalid({ bookingTime: ['That time overlaps another appointment.'] }) });
    const dialog = await openIt(page);

    await press(byRole(dialog, 'button', 'Save appointment'));

    await waitFor(() => hasText(dialog, 'That time overlaps another appointment.'));
    expect(byRole(page.root, 'dialog', /New appointment/)).not.toBeNull();
  });

  describe('the silent draft', () => {
    it.each([
      ['the close button', async (_page: Awaited<ReturnType<typeof loaded>>, dialog: HTMLElement) => press(byRole(dialog, 'button', 'Close'))],
      ['Escape', async (_page: Awaited<ReturnType<typeof loaded>>, dialog: HTMLElement) => key(dialog, 'Escape')],
    ])('keeps what was typed when closed with %s, without asking, and restores it with a note', async (_name, closeIt) => {
      const page = await loaded();
      const dialog = await openIt(page);

      // Typed, never blurred: the draft still has the latest value.
      await typeInto(byLabel(dialog, 'Pre-session notes'), 'Bring the MRI');
      await typeInto(byLabel(dialog, 'Hour'), '4');
      await press(byRole(dialog, 'radio', 'Discharge'));
      await closeIt(page, dialog);

      await closed(page);
      expect(byRole(page.root, 'button', 'Keep editing')).toBeNull();
      expect(byRole(page.root, 'alertdialog')).toBeNull();

      const again = await openIt(page);
      expect(hasText(again, 'Restored unsaved changes')).toBe(true);
      expect((byLabel(again, 'Pre-session notes') as HTMLTextAreaElement).value).toBe('Bring the MRI');
      expect((byLabel(again, 'Hour') as HTMLInputElement).value).toBe('4');
      expect(byRole(again, 'radio', 'Discharge')?.getAttribute('aria-checked')).toBe('true');
    });

    it('closes an untouched form without keeping a draft', async () => {
      const page = await loaded();
      const dialog = await openIt(page);

      await press(byRole(dialog, 'button', 'Close'));
      await closed(page);

      const again = await openIt(page);
      expect(hasText(again, 'Restored unsaved changes')).toBe(false);
    });

    it('throws the draft away on Cancel', async () => {
      const page = await loaded();
      const dialog = await openIt(page);

      await typeInto(byLabel(dialog, 'Pre-session notes'), 'Bring the MRI');
      await press(byRole(dialog, 'button', 'Cancel'));
      await closed(page);

      const again = await openIt(page);
      expect(hasText(again, 'Restored unsaved changes')).toBe(false);
      expect((byLabel(again, 'Pre-session notes') as HTMLTextAreaElement).value).toBe('');
    });

    it('clears the draft once the appointment is saved', async () => {
      const page = await loaded();
      const dialog = await openIt(page);

      await typeInto(byLabel(dialog, 'Pre-session notes'), 'Bring the MRI');
      await press(byRole(dialog, 'button', 'Close'));
      await closed(page);

      const restored = await openIt(page);
      expect((byLabel(restored, 'Pre-session notes') as HTMLTextAreaElement).value).toBe('Bring the MRI');
      await press(byRole(restored, 'button', 'Save appointment'));
      await closed(page);

      const fresh = await openIt(page);
      expect(hasText(fresh, 'Restored unsaved changes')).toBe(false);
      expect((byLabel(fresh, 'Pre-session notes') as HTMLTextAreaElement).value).toBe('');
    });

    it('shares the draft of one patient between pages, and keeps patients apart', async () => {
      const first = await loaded();
      const dialog = await openIt(first);
      await typeInto(byLabel(dialog, 'Pre-session notes'), 'From the profile');
      await press(byRole(dialog, 'button', 'Close'));
      await closed(first);
      first.unmount();

      const second = await loaded();
      const again = await openIt(second);
      expect((byLabel(again, 'Pre-session notes') as HTMLTextAreaElement).value).toBe('From the profile');
      second.unmount();

      const other = await renderPage(<Host patientId="p2" />, { panel: null, routes: { 'GET /physio/patients/p2/appointments': payload({ patient_id: 'p2' }) } });
      await press(await waitFor(() => byRole(other.root, 'button', 'Open booking')));
      const otherDialog = await waitFor(() => byRole(other.root, 'dialog', /New appointment/));
      expect(hasText(otherDialog, 'Restored unsaved changes')).toBe(false);
    });

    it('never writes the draft to browser storage', async () => {
      const page = await loaded();
      const dialog = await openIt(page);

      await typeInto(byLabel(dialog, 'Pre-session notes'), 'Bring the MRI');
      await press(byRole(dialog, 'button', 'Close'));
      await closed(page);

      expect(window.localStorage.length).toBe(0);
      expect(window.sessionStorage.length).toBe(0);
    });
  });

  it('reads in Arabic with the Arabic copy and the duration plural', async () => {
    const page = await loaded({}, 'ar');
    const dialog = await openIt(page, /موعد جديد/);

    expect(hasText(dialog, 'موعد جديد')).toBe(true);
    expect(hasText(dialog, 'احجز جلسة لهذا المريض.')).toBe(true);
    expect((byLabel(dialog, /^المدة/) as HTMLSelectElement).selectedOptions[0].textContent).toBe('٤٥ دقيقة');
  });
});
