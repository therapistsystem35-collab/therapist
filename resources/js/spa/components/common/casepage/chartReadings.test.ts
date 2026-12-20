import { describe, expect, it } from 'vitest';
import { spacedTicks } from './chartReadings';

describe('clinical chart ticks', () => {
  it('shows every visit when space allows and keeps the last on a narrow plot', () => {
    const visits = Array.from({ length: 10 }, (_, i) => i);
    expect(spacedTicks(visits, 900, 44)).toEqual(visits);
    expect(spacedTicks(visits, 200, 44)).toEqual([0, 2, 4, 6, 9]);
  });

  it('respects elapsed time, dropping a crowded intermediate date instead of the endpoint', () => {
    expect(spacedTicks([0, 25, 99, 100], 400, 60)).toEqual([0, 25, 100]);
    expect(spacedTicks([30, 30], 300, 60)).toEqual([30]);
    expect(spacedTicks([], 300, 60)).toEqual([]);
  });
});
