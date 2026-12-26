// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { describe, expect, it } from 'vitest';
import { HalfDayArc, halfDayArcSlotAt } from './HalfDayArc';

/** Drawing-space centre and stick ring (see HalfDayArc): sticks run from radius 100 to 162 around (240, 222). */
const CX = 240;
const CY = 222;
const RING = 130;

function onRing(angle: number): [number, number] {
  return [CX + RING * Math.cos(angle), CY - RING * Math.sin(angle)];
}

describe('halfDayArcSlotAt', () => {
  it('reads the day left to right across the half circle', () => {
    expect(halfDayArcSlotAt(...onRing(Math.PI - 0.01), 48)).toBe(0);
    expect(halfDayArcSlotAt(...onRing(Math.PI / 2 + 0.01), 48)).toBe(23);
    expect(halfDayArcSlotAt(...onRing(Math.PI / 2 - 0.01), 48)).toBe(24);
    expect(halfDayArcSlotAt(...onRing(0.01), 48)).toBe(47);
  });

  it('ignores the centre, the far outside and below the baseline', () => {
    expect(halfDayArcSlotAt(CX, CY - 20, 48)).toBeNull();
    expect(halfDayArcSlotAt(CX, CY - 220, 48)).toBeNull();
    expect(halfDayArcSlotAt(CX - RING, CY + 40, 48)).toBeNull();
  });
});

describe('HalfDayArc', () => {
  it('renders one labelled canvas with a hidden tooltip', () => {
    const host = document.createElement('div');
    const root = createRoot(host);
    act(() => root.render(<HalfDayArc slots={[{ size: 1, level: 5, highlight: true, tooltip: '10:00' }]} label="Sessions running at once by half hour" />));

    const canvas = host.querySelector('canvas');
    expect(canvas?.getAttribute('role')).toBe('img');
    expect(canvas?.getAttribute('aria-label')).toBe('Sessions running at once by half hour');
    expect(host.querySelector('span[hidden]')).not.toBeNull();
    act(() => root.unmount());
  });
});
