import { describe, expect, it } from 'vitest';
import { statusTone } from './statusTone';

describe('statusTone', () => {
  it('maps the server variants', () => {
    expect(statusTone('success')).toBe('success');
    expect(statusTone('warning')).toBe('warning');
    expect(statusTone('danger')).toBe('danger');
    expect(statusTone('info')).toBe('info');
    expect(statusTone('primary')).toBe('primary');
    expect(statusTone('gray')).toBe('neutral');
    expect(statusTone('neutral')).toBe('neutral');
  });

  it('falls back for unknown values', () => {
    expect(statusTone('nope')).toBe('neutral');
    expect(statusTone('nope', 'danger')).toBe('danger');
    expect(statusTone(undefined, 'danger')).toBe('danger');
    expect(statusTone('toString')).toBe('neutral');
  });
});
