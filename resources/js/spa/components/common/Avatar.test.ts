import { describe, expect, it } from 'vitest';
import { avatarToneClass } from './Avatar';

describe('avatarToneClass', () => {
  it('picks the same soft color for the same letters', () => {
    expect(avatarToneClass('MS')).toBe(avatarToneClass('ms'));
    expect(avatarToneClass('AH')).toMatch(/bg-(?:primary|success|warning|destructive)\/(?:10|15)/);
  });

  it('spreads different initials across the palette', () => {
    const tones = new Set(['MS', 'AH', 'NS', 'RH', 'JK', 'ZL'].map((seed) => avatarToneClass(seed)));
    expect(tones.size).toBeGreaterThan(1);
  });
});
