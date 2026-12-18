// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { mountBookingScreen, press, recorded, renderBookingScreen, textOf, unmountAll } from './testing';
import type { BookingPayload } from './types';

afterEach(() => {
  unmountAll();
});

/** The recorded code screen reshaped into the "who is this for" screen: same chrome, first names only. */
function chooser(locale: 'en' | 'ar' = 'en'): BookingPayload {
  const payload = recorded('code', locale);
  payload.screen = 'patient';
  payload.props = {
    ...payload.props,
    patients: [
      { id: 'enc-own', firstName: 'Rana' },
      { id: 'enc-child', firstName: 'Omar' },
    ],
  };

  return payload;
}

describe('patient screen', () => {
  it('asks who the appointment is for and lists first names only', () => {
    const html = renderBookingScreen(chooser());
    const text = textOf(html);

    expect(text).toContain('Who is this appointment for?');
    expect(text).toContain('Choose the person you are booking for.');
    expect(text).toContain('Rana');
    expect(text).toContain('Omar');
    expect(html).not.toContain('enc-own');
    expect(html.match(/data-patient-choice/g)).toHaveLength(2);
  });

  it('is in Arabic too', () => {
    const text = textOf(renderBookingScreen(chooser('ar')));

    expect(text).toContain('لمن هذا الموعد؟');
    expect(text).toContain('اختر الشخص الذي تحجز له.');
  });

  it('asks the clinic for help when first names are indistinguishable', () => {
    const payload = chooser();
    payload.props.patients = [{id:'a',firstName:'Rana'},{id:'b',firstName:' RANA '}];
    const html = renderBookingScreen(payload);
    expect(html).not.toContain('data-patient-choice');
    expect(textOf(html)).toContain('Contact the clinic');
  });

  it('posts the chosen id as patient, the field the server reads', async () => {
    const submit = vi.fn(async () => undefined);
    const { root } = await mountBookingScreen(chooser(), { submit });

    await press([...root.querySelectorAll('button')].find((button) => button.textContent?.includes('Omar')) ?? null);

    expect(submit).toHaveBeenCalledWith('/book/{slug}/patient', { patient: 'enc-child' });
  });
});
