import { describe, expect, it } from 'vitest';

import { e164For, formatLocalGrouped, formatTelInputDisplay, initialLocalDisplay, localOnBlur, splitPhone, type PhoneCountryOption } from './phone';

const options: PhoneCountryOption[] = [
  { iso: 'LB', name: 'Lebanon', dial: '961', flag: '' },
  { iso: 'CA', name: 'Canada', dial: '1', flag: '' },
  { iso: 'US', name: 'United States', dial: '1', flag: '' },
  { iso: 'AE', name: 'United Arab Emirates', dial: '971', flag: '' },
];

describe('phone', () => {
  it('groups Lebanese and international local numbers', () => {
    expect(formatLocalGrouped('LB', '03123456')).toBe('03 123 456');
    expect(formatLocalGrouped('LB', '1844622')).toBe('18 446 22');
    expect(formatLocalGrouped('AE', '501234567')).toBe('501 234 567');
    expect(formatLocalGrouped('AE', '5012345678')).toBe('501 234 5678');
  });

  it('formats stored numbers for display', () => {
    expect(formatTelInputDisplay('+9613123456')).toBe('+961 03 123 456');
    expect(formatTelInputDisplay('+96171123456')).toBe('+961 71 123 456');
    expect(formatTelInputDisplay('+971501234567')).toBe('+971 501 234 567');
    expect(formatTelInputDisplay('')).toBe('');
  });

  it('builds E.164 without the Lebanese trunk zero', () => {
    expect(e164For(options[0], '03 123 456', 'LB')).toBe('+9613123456');
    expect(e164For(options[3], '50 123 4567', 'AE')).toBe('+971501234567');
    expect(e164For(null, '123', 'LB')).toBe('');
  });

  it('splits E.164 by the longest dial code, with +1 going to the US', () => {
    expect(splitPhone('+9611844622', options)).toEqual({ iso: 'LB', local: '01844622' });
    expect(splitPhone('+12025550123', options)).toEqual({ iso: 'US', local: '2025550123' });
    expect(splitPhone('71123456', options)).toEqual({ iso: 'LB', local: '71123456' });
    expect(splitPhone(null, options)).toEqual({ iso: 'LB', local: '' });
  });
});

describe('phone field display', () => {
  const lebanon = options[0] ?? null;
  const emirates = options[3] ?? null;

  it('shows a split value padded and grouped', () => {
    expect(initialLocalDisplay({ iso: 'LB', local: '1844622' }, options)).toBe('01 844 622');
    expect(initialLocalDisplay({ iso: 'LB', local: '03123456' }, options)).toBe('03 123 456');
    expect(initialLocalDisplay({ iso: 'AE', local: '501234567' }, options)).toBe('501 234 567');
  });

  it('pads a Lebanese local on blur and flags one that is too short', () => {
    expect(localOnBlur('18 446 22', 'LB', lebanon)).toEqual({ formatted: '01 844 622', lebaneseIncomplete: false });
    expect(localOnBlur('7112', 'LB', lebanon)).toEqual({ formatted: '71 12', lebaneseIncomplete: true });
    expect(localOnBlur('', 'LB', lebanon)).toEqual({ formatted: '', lebaneseIncomplete: false });
    expect(localOnBlur('501234567', 'AE', emirates)).toEqual({ formatted: '501 234 567', lebaneseIncomplete: false });
  });
});
