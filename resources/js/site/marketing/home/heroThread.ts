/**
 * The hero's single connector thread (was public/js/public-home.js, section 1): one smooth
 * Catmull-Rom curve through a junction on each feature card, with a lead-in from above.
 */
export interface Point {
  x: number;
  y: number;
}

/** A card's box in the visual's coordinates (offset*, so entrance transforms don't move it). */
export interface CardBox {
  left: number;
  top: number;
  width: number;
  height: number;
}

function roundCoord(value: number): number {
  return Math.round(value * 10) / 10;
}

export function smoothPathThrough(points: Point[]): string {
  if (points.length === 0) {
    return '';
  }

  let d = `M ${roundCoord(points[0].x)} ${roundCoord(points[0].y)}`;

  for (let i = 0; i < points.length - 1; i += 1) {
    const p0 = points[i === 0 ? 0 : i - 1];
    const p1 = points[i];
    const p2 = points[i + 1];
    const p3 = points[i + 2] ?? p2;

    d += ` C ${roundCoord(p1.x + (p2.x - p0.x) / 6)} ${roundCoord(p1.y + (p2.y - p0.y) / 6)}, ${roundCoord(p2.x - (p3.x - p1.x) / 6)} ${roundCoord(p2.y - (p3.y - p1.y) / 6)}, ${roundCoord(p2.x)} ${roundCoord(p2.y)}`;
  }

  return d;
}

/** Desktop joins each card's left edge, the stacked layout its right edge. */
export function threadPoints(cards: CardBox[], desktop: boolean): Point[] {
  const points = cards.map((card) => ({ x: desktop ? card.left : card.left + card.width, y: card.top + card.height / 2 }));

  if (points.length === 0) {
    return points;
  }

  return [{ x: points[0].x, y: Math.max(4, points[0].y - Math.min(36, points[0].y * 0.45)) }, ...points];
}
