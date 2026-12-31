import { useCallback, useEffect, useRef, useState, type PointerEvent } from 'react';
import { cssVar } from '@/lib/theme/cssVar';
import { useDocumentTheme } from '@/lib/theme/useDocumentTheme';

/** One stick: `level` 0..5 picks the heat colour (0 = nothing, drawn as a short track stick), `size` 0..1 its length. */
export type HalfDayArcSlot = { size: number; level: number; highlight?: boolean; tooltip: string };

export type HalfDayArcCallout = { slot: number; time: string; title: string; tone: 'accent' | 'plain' };

export type HalfDayArcProps = {
  /** The sticks, left (start of the day) to right (end of the day). */
  slots: HalfDayArcSlot[];
  /** A run of slots underlined by an amber arc inside the sticks (inclusive). */
  band?: { from: number; to: number } | null;
  callouts?: HalfDayArcCallout[];
  /** Labels inside the arc at slot edges (0 = left end, slots.length = right end). */
  marks?: Array<{ edge: number; text: string }>;
  title?: string;
  subtitle?: string;
  label: string;
  /** Stick colours: the teal heat scale (default) or the portal's brand blue. */
  scale?: 'heat' | 'brand';
};

/** Drawing space; the canvas scales it to its CSS width. */
const WIDTH = 480;
const HEIGHT = 250;
const CX = WIDTH / 2;
const CY = 222;
const INNER = 100;
const MIN_LENGTH = 8;
const MAX_LENGTH = 62;
const EMPTY_LENGTH = 5;
const STICK_WIDTH = 5;
const BAND_RADIUS = INNER - 9;
const MARK_RADIUS = INNER - 24;
/** How far below the baseline the 00:00 / 24:00 labels sit. */
const END_MARK_DROP = 16;
const CALLOUT_GAP = 10;
/** Pointer slack around the sticks that still counts as hovering one. */
const HIT_SLACK = 14;
const SCALE_TOKENS = {
  heat: ['--chart-track', '--chart-heat-1', '--chart-heat-2', '--chart-heat-3', '--chart-heat-4', '--chart-heat-5'],
  brand: ['--chart-track', '--chart-brand-heat-1', '--chart-brand-heat-2', '--chart-brand-heat-3', '--chart-brand-heat-4', '--chart-brand-heat-5'],
};

type Palette = { heat: string[]; accent: string; band: string; ink: string; muted: string; tick: string; font: string };

function palette(scale: keyof typeof SCALE_TOKENS): Palette {
  return {
    heat: SCALE_TOKENS[scale].map((token) => cssVar(token)),
    accent: cssVar('--chart-danger'),
    band: cssVar('--chart-amber'),
    ink: cssVar('--chart-ink'),
    muted: cssVar('--chart-text-muted'),
    tick: cssVar('--chart-tick'),
    font: getComputedStyle(document.body).fontFamily || 'sans-serif',
  };
}

function edgeAngle(edge: number, count: number): number {
  return Math.PI - (edge * Math.PI) / count;
}

function at(angle: number, radius: number): { x: number; y: number } {
  return { x: CX + radius * Math.cos(angle), y: CY - radius * Math.sin(angle) };
}

function stickLength(slot: HalfDayArcSlot): number {
  return slot.level <= 0 ? EMPTY_LENGTH : MIN_LENGTH + (MAX_LENGTH - MIN_LENGTH) * Math.min(1, Math.max(0, slot.size));
}

/** The slot under a point of the drawing space, or null off the sticks. */
export function halfDayArcSlotAt(x: number, y: number, count: number): number | null {
  const dx = x - CX;
  const dy = CY - y;
  const radius = Math.hypot(dx, dy);
  if (count <= 0 || dy < -HIT_SLACK / 2 || radius < INNER - HIT_SLACK || radius > INNER + MAX_LENGTH + HIT_SLACK) {
    return null;
  }
  const angle = Math.atan2(Math.max(dy, 0), dx);
  return Math.min(count - 1, Math.max(0, Math.floor(((Math.PI - angle) / Math.PI) * count)));
}

function draw(canvas: HTMLCanvasElement, props: HalfDayArcProps, hovered: number | null): void {
  const ctx = canvas.getContext('2d');
  const cssWidth = canvas.clientWidth;
  if (!ctx || cssWidth <= 0) return;

  const dpr = window.devicePixelRatio || 1;
  const scale = cssWidth / WIDTH;
  canvas.width = Math.round(cssWidth * dpr);
  canvas.height = Math.round(HEIGHT * scale * dpr);
  ctx.setTransform(dpr * scale, 0, 0, dpr * scale, 0, 0);
  ctx.clearRect(0, 0, WIDTH, HEIGHT);

  const c = palette(props.scale ?? 'heat');
  /** Keeps text readable when the arc is drawn narrow (phones). */
  const text = (size: number) => size * Math.max(1, 0.8 / scale);
  const font = (size: number, weight = 400) => `${weight} ${text(size)}px ${c.font}`;
  const count = props.slots.length;

  if (props.band && count > 0) {
    ctx.beginPath();
    ctx.arc(CX, CY, BAND_RADIUS, -edgeAngle(props.band.from, count), -edgeAngle(props.band.to + 1, count));
    ctx.strokeStyle = c.band;
    ctx.lineWidth = 4;
    ctx.lineCap = 'round';
    ctx.stroke();
  }

  props.slots.forEach((slot, index) => {
    const angle = edgeAngle(index + 0.5, count);
    const from = at(angle, INNER);
    const to = at(angle, INNER + stickLength(slot) + (index === hovered ? 3 : 0));
    ctx.beginPath();
    ctx.moveTo(from.x, from.y);
    ctx.lineTo(to.x, to.y);
    ctx.strokeStyle = index === hovered ? c.ink : slot.highlight ? c.accent : c.heat[slot.level] ?? c.heat[0];
    ctx.lineWidth = index === hovered ? STICK_WIDTH + 1 : STICK_WIDTH;
    ctx.lineCap = 'round';
    ctx.stroke();
  });

  ctx.fillStyle = c.tick;
  ctx.font = font(10);
  ctx.textBaseline = 'middle';
  ctx.textAlign = 'center';
  for (const mark of props.marks ?? []) {
    /** The two ends sit under the first and last stick; the others inside the arc. */
    const end = mark.edge === 0 || mark.edge === count;
    const point = end ? at(edgeAngle(mark.edge, count), INNER + EMPTY_LENGTH / 2) : at(edgeAngle(mark.edge, count), MARK_RADIUS);
    ctx.fillText(mark.text, point.x, end ? point.y + END_MARK_DROP : point.y);
  }

  ctx.textAlign = 'center';
  ctx.textBaseline = 'alphabetic';
  if (props.title) {
    ctx.fillStyle = c.ink;
    ctx.font = font(20, 600);
    ctx.fillText(props.title, CX, CY - 16);
  }
  if (props.subtitle) {
    ctx.fillStyle = c.muted;
    ctx.font = font(12);
    ctx.fillText(props.subtitle, CX, CY + 4);
  }

  for (const callout of props.callouts ?? []) {
    const slot = props.slots[callout.slot];
    if (!slot) continue;
    const angle = edgeAngle(callout.slot + 0.5, count);
    const length = INNER + stickLength(slot);
    const tip = at(angle, length + 5);
    const label = at(angle, length + CALLOUT_GAP + 6);
    const cos = Math.cos(angle);
    const align: CanvasTextAlign = cos < -0.25 ? 'right' : cos > 0.25 ? 'left' : 'center';
    const y = align === 'center' ? label.y - text(16) : label.y - 2;
    const color = callout.tone === 'accent' ? c.accent : c.ink;

    ctx.beginPath();
    ctx.arc(tip.x, tip.y, 3.5, 0, Math.PI * 2);
    ctx.fillStyle = color;
    ctx.fill();

    ctx.textAlign = align;
    ctx.fillStyle = c.ink;
    ctx.font = font(11, 600);
    ctx.fillText(callout.time, label.x, y);
    ctx.fillStyle = callout.tone === 'accent' ? c.accent : c.muted;
    ctx.font = font(10);
    ctx.fillText(callout.title, label.x, y + text(13));
  }
}

/**
 * Sticks on a half circle, one per slot of the day (e.g. 48 half hours), left to right like a clock read across.
 * Drawn on a canvas from the chart tokens, redrawn on resize and theme change. Hovering a stick shows its `tooltip`.
 * Give the page an accessible table of the same values next to it; the canvas itself is one labelled image.
 */
export function HalfDayArc(props: HalfDayArcProps) {
  const canvasRef = useRef<HTMLCanvasElement>(null);
  const theme = useDocumentTheme();
  const tipRef = useRef<HTMLSpanElement>(null);
  const [hovered, setHovered] = useState<number | null>(null);

  useEffect(() => {
    const canvas = canvasRef.current;
    if (!canvas) return;
    const render = () => draw(canvas, props, hovered);
    render();
    if (!('ResizeObserver' in window)) return;
    const observer = new ResizeObserver(render);
    observer.observe(canvas);
    return () => observer.disconnect();
  }, [props, hovered, theme]);

  const onMove = useCallback(
    (event: PointerEvent<HTMLCanvasElement>) => {
      const canvas = event.currentTarget;
      const rect = canvas.getBoundingClientRect();
      if (rect.width <= 0) return;
      const scale = rect.width / WIDTH;
      const slot = halfDayArcSlotAt((event.clientX - rect.left) / scale, (event.clientY - rect.top) / scale, props.slots.length);
      setHovered(slot);
      const tip = tipRef.current;
      if (tip === null) return;
      if (slot === null) {
        tip.hidden = true;
        return;
      }
      const point = at(edgeAngle(slot + 0.5, props.slots.length), INNER + stickLength(props.slots[slot]) + 8);
      tip.textContent = props.slots[slot].tooltip;
      tip.hidden = false;
      tip.style.left = `${Math.round(point.x * scale)}px`;
      tip.style.top = `${Math.round(point.y * scale)}px`;
    },
    [props.slots],
  );

  const onLeave = useCallback(() => {
    setHovered(null);
    if (tipRef.current !== null) tipRef.current.hidden = true;
  }, []);

  return (
    <div className="relative mx-auto w-full max-w-[560px] touch-pan-y" dir="ltr">
      <canvas ref={canvasRef} role="img" aria-label={props.label} className="block w-full aspect-[48/25]" onPointerMove={onMove} onPointerLeave={onLeave} />
      <span
        ref={tipRef}
        hidden
        aria-hidden="true"
        className="pointer-events-none absolute z-[1] -translate-x-1/2 -translate-y-full whitespace-nowrap rounded-md border border-(--chart-tooltip-border) bg-(--chart-tooltip-bg) px-2 py-1 text-[11px] text-(--chart-tooltip-text) shadow-sm"
      />
    </div>
  );
}
