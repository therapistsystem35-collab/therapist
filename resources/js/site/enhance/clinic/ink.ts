/*
 * Adapted from JDhruv14/line-art-animation (MIT License, Copyright (c) 2026 JDhruv14).
 * Permission is hereby granted, free of charge, to any person obtaining a copy of this software and associated
 * documentation files (the "Software"), to deal in the Software without restriction, including without limitation the
 * rights to use, copy, modify, merge, publish, distribute, sublicense, and/or sell copies of the Software. The above
 * copyright notice and this permission notice shall be included in all copies or substantial portions of the Software.
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND.
 *
 * ink.ts: pen, paper and the drawing primitives every figure shares. Differences from the original: colours are CSS
 * classes (`cl-*`, defined in home.css on the site tokens) instead of literals, and there is no inline styling.
 *
 *  - A figure is drawn in its own space: ~95 units tall, feet on y = 120, facing +x, standing on x = 40. `place()` puts
 *    it into the scene.
 *  - Ink is `currentColor`. Paper and flat colours are classes.
 *  - Nodes are created once; each frame only updates `d` and transforms.
 */

export type Vec = [number, number];
export type Pt = readonly number[];
export type Attrs = Record<string, string | number>;

export const NS = 'http://www.w3.org/2000/svg';
export const PEN = 1.35;

export function el<K extends keyof SVGElementTagNameMap>(tag: K, attrs: Attrs = {}, parent?: Element | null): SVGElementTagNameMap[K] {
  const node = document.createElementNS(NS, tag);

  for (const key in attrs) {
    node.setAttribute(key, String(attrs[key]));
  }

  if (parent) {
    parent.appendChild(node);
  }

  return node;
}

export const f = (n: number): string => n.toFixed(2);
export const pt = (p: Pt): string => `${f(p[0])} ${f(p[1])}`;

/** Open pen stroke; `cls` can recolour it (a resistance band, a chart line). */
export function pen(parent: Element, w = PEN, cls = ''): SVGPathElement {
  return el('path', { fill: 'none', stroke: 'currentColor', 'stroke-width': w, 'stroke-linecap': 'round', 'stroke-linejoin': 'round', class: cls }, parent);
}

/** Closed outline filled with paper (or a flat colour class): hides what is behind it. */
export function shape(parent: Element, w = PEN, cls = 'cl-paper'): SVGPathElement {
  return el('path', { stroke: 'currentColor', 'stroke-width': w, 'stroke-linejoin': 'round', 'stroke-linecap': 'round', class: cls }, parent);
}

/** Solid ink: shoes, hair, small dark details. */
export function blot(parent: Element, cls = 'cl-ink'): SVGPathElement {
  return el('path', { class: cls }, parent);
}

export interface Limb {
  g: SVGGElement;
  /** joints: [start, end] or [start, bend, end]. endGap: how far each pen line stops short at the far end. */
  draw(joints: readonly Pt[], endGap?: readonly [number, number]): void;
}

/**
 * A limb drawn as two separate pen lines either side of a soft curve through the joints, open at the far end, paper (or a
 * flat colour class) between them. This open double stroke is the style's signature, so limbs are never closed tubes.
 */
export function limb(parent: Element, width: number, w = PEN, fillClass = 'cl-paper'): Limb {
  const g = el('g', {}, parent);
  const fill = el('path', { class: fillClass }, g);
  const a = pen(g, w);
  const b = pen(g, w);
  const half = (width - w) / 2;

  return {
    g,
    draw(joints, endGap = [0.4, 0.9]) {
      const s = joints[0];
      const e = joints[joints.length - 1];
      let c: Vec = [(s[0] + e[0]) / 2, (s[1] + e[1]) / 2];

      if (joints.length === 3) {
        const m = joints[1];
        c = [m[0] + 0.55 * (m[0] - c[0]), m[1] + 0.55 * (m[1] - c[1])];
      }

      const P: Vec[] = [];

      for (let i = 0; i <= 16; i++) {
        const t = i / 16;
        const u = 1 - t;
        P.push([u * u * s[0] + 2 * u * t * c[0] + t * t * e[0], u * u * s[1] + 2 * u * t * c[1] + t * t * e[1]]);
      }

      const side = (sgn: number): Vec[] => P.map((p, i) => {
        const q = P[Math.min(P.length - 1, i + 1)];
        const o = P[Math.max(0, i - 1)];
        const dx = q[0] - o[0];
        const dy = q[1] - o[1];
        const l = Math.hypot(dx, dy) || 1;

        return [p[0] - (dy / l) * half * sgn, p[1] + (dx / l) * half * sgn];
      });
      const L = side(1);
      const R = side(-1);

      fill.setAttribute('d', 'M' + L.map(pt).join('L') + 'L' + R.slice().reverse().map(pt).join('L') + 'Z');

      const cut = (arr: Vec[], gap: number): Vec[] => arr.slice(0, arr.length - Math.round(gap * 2));

      a.setAttribute('d', 'M' + cut(L, endGap[0]).map(pt).join('L'));
      b.setAttribute('d', 'M' + cut(R, endGap[1]).map(pt).join('L'));
    },
  };
}

/** Two-bone IK. bend = +1 puts the middle joint toward +x (knees), -1 toward -x (elbows reaching forward). */
export function joint(a: Pt, b: Pt, l1: number, l2: number, bend: 1 | -1 = 1): Vec {
  const dx = b[0] - a[0];
  const dy = b[1] - a[1];
  const d = Math.max(0.01, Math.min(Math.hypot(dx, dy), l1 + l2 - 0.01));
  const th = Math.atan2(dy, dx);
  const al = Math.acos(Math.max(-1, Math.min(1, (l1 * l1 + d * d - l2 * l2) / (2 * l1 * d))));
  const c1: Vec = [a[0] + l1 * Math.cos(th - al), a[1] + l1 * Math.sin(th - al)];
  const c2: Vec = [a[0] + l1 * Math.cos(th + al), a[1] + l1 * Math.sin(th + al)];

  return (c1[0] - c2[0]) * bend > 0 ? c1 : c2;
}

/** Where a two-bone chain actually ends up: the target, pulled back to full reach when it is too far. */
export function reachPoint(a: Pt, b: Pt, reach: number): Vec {
  const dx = b[0] - a[0];
  const dy = b[1] - a[1];
  const d = Math.hypot(dx, dy);

  if (d <= reach) {
    return [b[0], b[1]];
  }

  return [a[0] + (dx / d) * reach, a[1] + (dy / d) * reach];
}

/** Shoe: a fat ink wedge at the ankle, pitched by `toe` degrees (toe down positive). */
export function shoe(node: SVGPathElement, ankle: Pt, toe = 0): void {
  const r = (toe * Math.PI) / 180;
  const c = Math.cos(r);
  const s = Math.sin(r);
  const S = (x: number, y: number): Vec => [ankle[0] + x * c - y * s, ankle[1] + x * s + y * c];

  node.setAttribute('d', `M${pt(S(-1.6, -0.6))} L${pt(S(4.6, -0.2))} Q${pt(S(6.6, 0.4))} ${pt(S(5.6, 1.6))} L${pt(S(-1.4, 1.5))} Q${pt(S(-2.2, 0.5))} ${pt(S(-1.6, -0.6))}Z`);
}

/** Place a figure group: its local (40, 120) lands on scene (x, y); dir ±1 mirrors it; s scales it. */
export function place(g: SVGGElement, x: number, y: number, dir: 1 | -1 = 1, s = 0.5): void {
  g.setAttribute('transform', `translate(${f(x)} ${f(y)}) scale(${f(dir * s)} ${f(s)}) translate(-40 -120)`);
}

/** Scene coordinates of a figure-local point. */
export const toScene = (x: number, y: number, dir: 1 | -1, lx: number, ly: number, s = 0.5): Vec => [x + dir * s * (lx - 40), y + s * (ly - 120)];

/** Figure-local coordinates of a scene point (the inverse of `toScene`). */
export const toLocal = (x: number, y: number, dir: 1 | -1, sx: number, sy: number, s = 0.5): Vec => [40 + (dir * (sx - x)) / s, 120 + (sy - y) / s];

/** A line that is never ruler-straight: a quadratic bowed sideways by up to `amt`, from a repeatable seed. */
export function bow(a: Pt, b: Pt, amt: number, k: number): string {
  const mx = (a[0] + b[0]) / 2;
  const my = (a[1] + b[1]) / 2;
  const dx = b[0] - a[0];
  const dy = b[1] - a[1];
  const l = Math.hypot(dx, dy) || 1;
  const off = amt * Math.sin(k * 12.9898 + (a[0] + b[1]) * 0.37);

  return `M${pt(a)} Q${f(mx - (dy / l) * off)} ${f(my + (dx / l) * off)} ${pt(b)}`;
}

/** The wobble filter that makes lines read as ink rather than vector. Returns the `filter` attribute value. */
export function inkDefs(svg: SVGSVGElement, id: string): string {
  const defs = el('defs', {}, svg);
  const flt = el('filter', { id: `${id}-edge`, x: '-1%', y: '-1%', width: '102%', height: '102%' }, defs);

  el('feTurbulence', { type: 'fractalNoise', baseFrequency: '0.55', numOctaves: 1, seed: 7, result: 'n' }, flt);
  el('feDisplacementMap', { in: 'SourceGraphic', in2: 'n', scale: 0.7, xChannelSelector: 'R', yChannelSelector: 'G' }, flt);

  return `url(#${id}-edge)`;
}
