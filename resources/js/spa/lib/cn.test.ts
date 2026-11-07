import { describe, expect, it } from 'vitest';
import { cn } from './cn';
import { formatNumber } from './format';

describe('cn', () => {
  it('lets the later utility win a conflict and drops falsy parts', () => {
    expect(cn('px-2', false, undefined, 'px-4')).toBe('px-4');
    expect(cn('rounded-md', { 'rounded-full': true, hidden: false })).toBe('rounded-full');
  });

  it('merges the app theme steps by what they are, not as colors', () => {
    expect(cn('text-sm', 'text-label')).toBe('text-label');
    expect(cn('text-primary', 'text-label')).toBe('text-primary text-label');
    expect(cn('shadow-sm', 'shadow-card')).toBe('shadow-card');
    expect(cn('p-4', 'p-page-gutter')).toBe('p-page-gutter');
  });
});

describe('formatNumber', () => {
  it('rounds and groups thousands like PHP number_format', () => {
    expect(formatNumber(1234567.6)).toBe('1,234,568');
    expect(formatNumber(999.4)).toBe('999');
    expect(formatNumber(-1500)).toBe('-1,500');
  });
});
