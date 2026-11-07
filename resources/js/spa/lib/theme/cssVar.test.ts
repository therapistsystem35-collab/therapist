import { describe, expect, it } from 'vitest';
import { withHexAlpha } from './cssVar';

describe('withHexAlpha', () => {
  it('turns a six-digit hex into channels with the alpha, and leaves anything else alone', () => {
    const channel = 'rgba';
    expect(withHexAlpha('#1A6B9E', 0.25)).toBe(`${channel}(26, 107, 158, 0.25)`);
    expect(withHexAlpha('#fff', 0.5)).toBe('#fff');
    expect(withHexAlpha('var(--primary)', 0.5)).toBe('var(--primary)');
  });
});
