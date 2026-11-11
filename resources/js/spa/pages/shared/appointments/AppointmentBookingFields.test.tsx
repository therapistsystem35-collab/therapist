// @vitest-environment jsdom
import { useState } from 'react';
import { describe, expect, it } from 'vitest';
import { byLabel, byRole, choose, hasText, press, typeInto } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import {
  AppointmentBookingFields,
  blankBookingFields,
  fromBookingPatch,
  toBookingErrors,
  toBookingFields,
  type BookingFieldOptions,
  type BookingFields,
} from './AppointmentBookingFields';

const one: BookingFieldOptions = { durations: { '30': '30 min', '45': '45 min' }, types: { followup: 'Follow-up', assessment: 'Assessment' }, locations: [{ id: 'L1', name: 'Hamra clinic' }], requiresClinicLocation: false };
const two: BookingFieldOptions = { ...one, locations: [{ id: 'L1', name: 'Hamra clinic' }, { id: 'L2', name: 'Achrafieh clinic' }] };

function Harness({ options = one, errors, seen }: { options?: BookingFieldOptions; errors?: Parameters<typeof AppointmentBookingFields>[0]['errors']; seen?: { current: BookingFields } }) {
  const [fields, setFields] = useState(blankBookingFields('2026-06-10', 'L1'));
  if (seen) seen.current = fields;
  return <AppointmentBookingFields idPrefix="bk" fields={fields} options={options} errors={errors} onChange={(patch) => setFields((current) => ({ ...current, ...patch }))} />;
}

describe('AppointmentBookingFields', () => {
  it('starts as 9:00 AM, 45 minutes, a follow-up at the clinic', async () => {
    const page = await renderPage(<Harness />, { panel: null });

    expect((byLabel(page.root, 'Hour') as HTMLInputElement).value).toBe('9');
    expect((byLabel(page.root, 'Minute') as HTMLInputElement).value).toBe('00');
    expect(byRole(page.root, 'radio', 'AM')?.getAttribute('aria-checked')).toBe('true');
    expect((byLabel(page.root, /^Duration/) as HTMLSelectElement).value).toBe('45');
    expect((byLabel(page.root, /^Location\b/) as HTMLSelectElement).value).toBe('clinic');
    expect((byLabel(page.root, /^Appointment type/) as HTMLSelectElement).value).toBe('followup');
  });

  it('reports each choice as a patch and shows it as selected', async () => {
    const seen = { current: blankBookingFields('', '') };
    const page = await renderPage(<Harness seen={seen} />, { panel: null });

    await typeInto(byLabel(page.root, 'Hour'), '11');
    await press(byRole(page.root, 'radio', 'PM'));
    await choose(byLabel(page.root, /^Duration/), '30');
    await choose(byLabel(page.root, /^Appointment type/), 'assessment');
    await typeInto(byLabel(page.root, 'Notes'), 'Bring MRI');

    expect(seen.current).toMatchObject({ hour: '11', period: 'PM', duration: '30', type: 'assessment', notes: 'Bring MRI' });
    expect(byRole(page.root, 'radio', 'PM')?.getAttribute('aria-checked')).toBe('true');
    expect((byLabel(page.root, /^Appointment type/) as HTMLSelectElement).value).toBe('assessment');
  });

  it('hides the clinic picker with one location, shows it with several, and drops it for a private visit', async () => {
    const single = await renderPage(<Harness />, { panel: null });
    expect(byLabel(single.root, 'Clinic location')).toBeNull();
    single.unmount();

    const seen = { current: blankBookingFields('', '') };
    const several = await renderPage(<Harness options={two} seen={seen} />, { panel: null });
    expect(byLabel(several.root, 'Clinic location')).not.toBeNull();

    await choose(byLabel(several.root, 'Clinic location'), 'L2');
    expect(seen.current.locationId).toBe('L2');

    await choose(byLabel(several.root, /^Location\b/), 'private');
    expect(seen.current).toMatchObject({ locationType: 'private', locationId: '' });
    expect(byLabel(several.root, 'Clinic location')).toBeNull();
  });

  it('shows the clinic picker for a single location when the server requires one', async () => {
    const page = await renderPage(<Harness options={{ ...one, requiresClinicLocation: true }} />, { panel: null });

    expect(byLabel(page.root, /^Clinic location/)).not.toBeNull();
  });

  it('shows the server messages under their fields', async () => {
    const page = await renderPage(<Harness errors={{ date: 'Pick a date.', time: 'Enter a valid time.', type: 'Pick a type.' }} />, { panel: null });

    expect(hasText(page.root, 'Pick a date.')).toBe(true);
    expect(hasText(page.root, 'Enter a valid time.')).toBe(true);
    expect(hasText(page.root, 'Pick a type.')).toBe(true);
  });
});

describe('field name mapping', () => {
  const calendar = { newDate: '2026-06-10', newTimeHour: '9', newTimeMinute: '00', newTimePeriod: 'AM', newDuration: '45', newType: 'followup', newLocationType: 'clinic', newTherapistLocationId: 'L1', newNotes: '' };

  it('reads the calendar names and the visit names into the same fields', () => {
    expect(toBookingFields('new', calendar)).toEqual(blankBookingFields('2026-06-10', 'L1'));
    const visit = Object.fromEntries(Object.entries(calendar).map(([key, value]) => [key.replace('new', 'booking'), value]));
    expect(toBookingFields('booking', visit)).toEqual(blankBookingFields('2026-06-10', 'L1'));
  });

  it('writes a change back under the page\'s own names', () => {
    expect(fromBookingPatch('new', { locationType: 'private', locationId: '' })).toEqual({ newLocationType: 'private', newTherapistLocationId: '' });
    expect(fromBookingPatch('booking', { period: 'PM', hour: '2' })).toEqual({ bookingTimePeriod: 'PM', bookingTimeHour: '2' });
  });

  it('maps server errors back, with the three time boxes sharing one message', () => {
    expect(toBookingErrors('new', { newDate: 'Bad date', newTimeMinute: 'Bad minute' })).toEqual({ date: 'Bad date', time: 'Bad minute' });
    expect(toBookingErrors('booking', { bookingTime: 'Bad time', bookingTherapistLocationId: 'Pick a clinic' })).toEqual({ locationId: 'Pick a clinic', time: 'Bad time' });
  });
});
