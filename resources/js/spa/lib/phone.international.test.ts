import { describe, expect, it } from 'vitest';
import { clampLocalDigits, internationalE164, looksInternational, splitInternational } from './phone';
import type { PhoneCountryOption } from './phone';

const options = [
  { iso: 'LB', dial: '961' },
  { iso: 'FR', dial: '33' },
] as PhoneCountryOption[];

describe('a phone number written with its country code', () => {
  it.each([
    ['+961 71 123 456', 'LB', '71123456'],
    ['00961-71-123-456', 'LB', '71123456'],
    ['(+961) 3 123456', 'LB', '3123456'],
    ['961 71 123 456', 'LB', '71123456'],
    ['+33 6 12 34 56 78', 'FR', '612345678'],
  ])('reads %s', (typed, iso, local) => {
    expect(splitInternational(typed, options, 'LB')).toEqual({ iso, local });
  });

  it('leaves a national number and a half typed code alone', () => {
    expect(splitInternational('71 123 456', options, 'LB')).toBeNull();
    expect(splitInternational('(71) 123-456', options, 'LB')).toBeNull();
    expect(splitInternational('+9617', options, 'LB')).toBeNull();
    expect(looksInternational('03 123 456')).toBe(false);
  });

  it('keeps a country that is not offered, for the server to refuse', () => {
    expect(splitInternational('+44 7911 123456', options, 'LB')).toBeNull();
    expect(internationalE164('00 44 7911 123456')).toBe('+447911123456');
  });
});

describe('a Lebanese mobile written with a leading zero', () => {
  it('keeps every digit', () => {
    expect(clampLocalDigits('071123456', 'LB', null)).toBe('71123456');
  });

  it('leaves 8 digit numbers that start with zero as they are', () => {
    expect(clampLocalDigits('03123456', 'LB', null)).toBe('03123456');
    expect(clampLocalDigits('07123456', 'LB', null)).toBe('07123456');
  });
});
