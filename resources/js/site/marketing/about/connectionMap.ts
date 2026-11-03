/**
 * Geometry of the About hero connection map (was public/js/filament/public/about-connection-map.js):
 * one curved arm from the hub's edge to each node's edge, bowed away from the hub.
 */
export interface Box {
  left: number;
  top: number;
  width: number;
  height: number;
  cx: number;
  cy: number;
}

export interface Point {
  x: number;
  y: number;
}

export interface Arm {
  d: string;
  end: Point;
}

export function round(value: number): number {
  return Math.round(value * 10) / 10;
}

export function box(left: number, top: number, width: number, height: number): Box {
  return { left, top, width, height, cx: left + width / 2, cy: top + height / 2 };
}

export function pointOnCircle(cx: number, cy: number, radius: number, towardX: number, towardY: number): Point {
  const dx = towardX - cx;
  const dy = towardY - cy;
  const length = Math.hypot(dx, dy) || 1;

  return { x: cx + (dx / length) * radius, y: cy + (dy / length) * radius };
}

export function pointOnRectToward(rect: Box, towardX: number, towardY: number): Point {
  const dx = towardX - rect.cx;
  const dy = towardY - rect.cy;

  if (dx === 0 && dy === 0) {
    return { x: rect.cx, y: rect.cy };
  }

  const scaleX = dx !== 0 ? rect.width / 2 / Math.abs(dx) : Number.POSITIVE_INFINITY;
  const scaleY = dy !== 0 ? rect.height / 2 / Math.abs(dy) : Number.POSITIVE_INFINITY;
  const scale = Math.min(scaleX, scaleY);

  return { x: rect.cx + dx * scale, y: rect.cy + dy * scale };
}

export function curvedPath(from: Point, to: Point, hub: Box): string {
  const dx = to.x - from.x;
  const dy = to.y - from.y;
  const midX = (from.x + to.x) / 2;
  const midY = (from.y + to.y) / 2;
  let nx = -dy * 0.14;
  let ny = dx * 0.14;

  if (nx * (midX - hub.cx) + ny * (midY - hub.cy) < 0) {
    nx = -nx;
    ny = -ny;
  }

  const c1x = from.x + dx * 0.33 + nx;
  const c1y = from.y + dy * 0.33 + ny;
  const c2x = from.x + dx * 0.66 + nx;
  const c2y = from.y + dy * 0.66 + ny;

  return `M ${round(from.x)} ${round(from.y)} C ${round(c1x)} ${round(c1y)}, ${round(c2x)} ${round(c2y)}, ${round(to.x)} ${round(to.y)}`;
}

/** One arm per node, from the hub circle to the node's rectangle. */
export function layoutArms(hub: Box, nodes: Box[]): Arm[] {
  const radius = Math.min(hub.width, hub.height) / 2;

  return nodes.map((node) => {
    const from = pointOnCircle(hub.cx, hub.cy, radius, node.cx, node.cy);
    const to = pointOnRectToward(node, hub.cx, hub.cy);

    return { d: curvedPath(from, to, hub), end: { x: round(to.x), y: round(to.y) } };
  });
}
