import { describe, expect, it } from 'vitest';
import { FOCUS_PADDING, icfFocusView } from './icfFocus';

const card = { x: 340, y: 270, width: 260, height: 184 };
const screen = { width: 1400, height: 1000 };

describe('icfFocusView', () => {
  it('fits the whole card, with padding, into the canvas left of the sheet and centres it there', () => {
    // Canvas 1300×300 at (50, 200); the sheet covers x 888..1400, so the free part is 50..888 × 200..500.
    const view = icfFocusView(card, { left: 50, top: 200, right: 1350, bottom: 500 }, screen, 512);

    // Height is the tight side: (300 - 48) / 184.
    expect(view.zoom).toBeCloseTo((300 - 2 * FOCUS_PADDING) / 184, 5);
    // The free part's middle (x 469) is 231px left of the canvas middle (x 700): the camera aims that far right.
    expect(view.x).toBeCloseTo(470 + 231 / view.zoom, 5);
    expect(view.y).toBeCloseTo(362, 5);

    // The card then sits whole inside the free part.
    const left = 700 + (card.x - view.x) * view.zoom;
    const right = left + card.width * view.zoom;
    const top = 350 + (card.y - view.y) * view.zoom;
    const bottom = top + card.height * view.zoom;
    expect(left).toBeGreaterThanOrEqual(50 + FOCUS_PADDING - 0.001);
    expect(right).toBeLessThanOrEqual(888 - FOCUS_PADDING + 0.001);
    expect(top).toBeGreaterThanOrEqual(200 + FOCUS_PADDING - 0.001);
    expect(bottom).toBeLessThanOrEqual(500 - FOCUS_PADDING + 0.001);
  });

  it('aims only at the visible rows of a canvas that runs below the screen', () => {
    // Canvas 200..500 tall on a 400px screen: only 200..400 can be seen.
    const view = icfFocusView(card, { left: 50, top: 200, right: 1350, bottom: 500 }, { width: 1400, height: 400 }, 512);

    expect(view.zoom).toBeCloseTo((200 - 2 * FOCUS_PADDING) / 184, 5);
    // The visible middle (y 300) is 50px above the canvas middle (y 350).
    expect(view.y).toBeCloseTo(362 + 50 / view.zoom, 5);
  });

  it('uses the whole canvas when the sheet leaves too little beside it, and caps the zoom', () => {
    // A narrow canvas that the sheet would cover almost entirely.
    const narrow = icfFocusView(card, { left: 700, top: 100, right: 1350, bottom: 400 }, screen, 640);
    expect(narrow.zoom).toBeCloseTo((300 - 2 * FOCUS_PADDING) / 184, 5);
    expect(narrow.x).toBeCloseTo(470, 5);

    // A huge canvas would zoom past the cap.
    expect(icfFocusView(card, { left: 0, top: 0, right: 3000, bottom: 2000 }, { width: 3000, height: 2000 }, 0).zoom).toBe(1.6);
  });
});
