/*
 * The clinic scene above the closing call to action: a physiotherapist walks a patient (with a cane) through gait training
 * past a wall of clinic equipment. Everything is drawn live in SVG with the ported line-art engine (see ink.ts). The pair
 * stops at mid-card to celebrate and the progress chart on the wall advances as they walk; click the pair to celebrate
 * on demand. Pointer movement is wind for the plant, the resistance band and the physio's ponytail.
 * With reduced motion the scene is drawn once, mid-stride.
 */
import { bow, el, f, inkDefs, pen, pt, shape, type Vec } from './ink';
import { ease, minJerk, pendulum, pointerWind, seeded, smooth, clamp, type Pendulum } from './motion';
import { PAIR_SPEED, Person, pairGait } from './person';

export const W = 960;
export const H = 380;
export const GROUND = 322;
export const SCALE = 1.5;
/** Scene distance between the physio and the patient, so her hand lands on his gait belt. */
export const GAP = 33;
const START_X = -90;
const END_X = 1070;
const CHEER_AT = 520;
const SPEED = PAIR_SPEED * SCALE;

/** The celebration: slow to a stop, raise a hand each, hold, lower, walk on. Times in seconds from the trigger. */
export const BEAT = { stop: 0.6, raise: 0.5, up: 1.1, down: 2.3, lowered: 2.8, walk: 3.3 };

/** 0 walking, 1 stopped, as a function of seconds since the trigger. */
export function pace(b: number): number {
  if (b < 0) {
    return 1;
  }

  if (b < BEAT.stop) {
    return 1 - ease(b / BEAT.stop);
  }

  if (b < BEAT.lowered) {
    return 0;
  }

  return ease((b - BEAT.lowered) / (BEAT.walk - BEAT.lowered));
}

/** How far the hands are raised: 0 down, 1 up. */
export function raised(b: number): number {
  if (b < BEAT.raise || b > BEAT.lowered) {
    return 0;
  }

  if (b < BEAT.up) {
    return ease((b - BEAT.raise) / (BEAT.up - BEAT.raise));
  }

  if (b < BEAT.down) {
    return 1;
  }

  return 1 - ease((b - BEAT.down) / (BEAT.lowered - BEAT.down));
}

const CHART_POINTS = 26;
const CHART = { x: 776, y: 76, w: 118, h: 56 };

/** The recovery curve: a slow start, a steady climb, a small dip, then a plateau at the top. */
function recovery(i: number): number {
  const u = i / (CHART_POINTS - 1);
  const dip = Math.exp(-Math.pow((u - 0.46) / 0.05, 2)) * 0.07;

  return clamp(smooth(0.02, 0.92, u) * 0.94 - dip + 0.04, 0, 1);
}

export interface Clinic {
  /** Advance by `dt` seconds and redraw. */
  step(dt: number): void;
  /** Start the cheer now (ignored while one is playing). */
  cheer(): void;
  stop(): void;
  readonly patient: Person;
  readonly physio: Person;
  readonly state: { x: number; beat: number; fired: boolean; done: number };
}

interface Leaf {
  angle: number;
  length: number;
  sway: Pendulum;
  path: SVGPathElement;
  rib: SVGPathElement;
}

export function buildClinic(host: Element): Clinic {
  const svg = el('svg', { viewBox: `0 0 ${W} ${H}`, class: 'cl-svg', 'aria-hidden': 'true', focusable: 'false' }, host);
  const filter = inkDefs(svg, 'tl-clinic');
  const rnd = seeded(5);
  const scene = el('g', { filter }, svg);
  const wind = pointerWind(svg, 0.25);

  // ---- room
  el('rect', { x: 0, y: 0, width: W, height: 318, class: 'cl-wall' }, scene);
  el('rect', { x: 0, y: 318, width: W, height: H - 318, class: 'cl-floor' }, scene);
  pen(scene, 2.2).setAttribute('d', bow([0, 318], [W, 318], 1.2, 1));

  const tiles = pen(scene, 0.8, 'cl-faint');

  tiles.setAttribute('d', [346, 372].map((y, i) => bow([0, y], [W, y], 1.2, i + 2)).join(' ') + Array.from({ length: 13 }, (_, i) => `M${i * 84 + 20} 318 L${i * 84 - 14 + (i % 2) * 6} ${H}`).join(' '));

  // window with a drifting cloud, hills and a tree
  const clipId = 'tl-clinic-window';
  const clip = el('clipPath', { id: clipId }, svg.querySelector('defs'));

  el('rect', { x: 72, y: 44, width: 156, height: 150, rx: 4 }, clip);
  shape(scene, 2.4, 'cl-sky').setAttribute('d', 'M72 44H228V194H72Z');

  const view = el('g', { 'clip-path': `url(#${clipId})` }, scene);
  const cloud = shape(view, 1.4, 'cl-paper');

  pen(view, 1.2, 'cl-faint').setAttribute('d', 'M72 168Q110 146 148 164T228 156');
  pen(view, 1.4).setAttribute('d', 'M168 194V146M168 160l-14-14M168 152l12-12');

  for (const [cx, cy, r] of [[168, 126, 20], [150, 138, 15], [186, 136, 16], [168, 112, 14]] as const) {
    pen(view, 1.4).setAttribute('d', `M${cx - r} ${cy} a${r} ${r} 0 1 1 ${2 * r} 0`);
  }

  pen(scene, 2.4).setAttribute('d', 'M150 44V194M72 119H228');
  pen(scene, 2.6).setAttribute('d', 'M64 198H236');

  // anatomy poster: a stacked spine and a pelvis in a frame
  shape(scene, 1.8, 'cl-paper').setAttribute('d', 'M272 52H348V178H272Z');
  shape(scene, 0.8, 'cl-board').setAttribute('d', 'M278 58H342V172H278Z');

  const spine = pen(scene, 1.2, 'cl-accent-line');
  const verts: string[] = [];

  for (let i = 0; i < 15; i++) {
    const y = 70 + i * 6;
    const cx = 310 + Math.sin(i * 0.42 + 0.4) * 7;
    const w = 2.8 + (i > 11 ? 1.2 : 0) + i * 0.1;

    verts.push(`M${f(cx - w)} ${y} Q${f(cx)} ${y - 2.2} ${f(cx + w)} ${y} Q${f(cx)} ${y + 2.4} ${f(cx - w)} ${y}`);
  }

  spine.setAttribute('d', verts.join(' '));
  pen(scene, 1.1).setAttribute('d', 'M296 152Q310 140 324 152Q320 166 310 164Q300 166 296 152Z');
  pen(scene, 0.7, 'cl-faint').setAttribute('d', 'M286 66H300M322 66H334M286 74H296M324 74H334');

  // wall clock
  const clockC: Vec = [434, 74];

  shape(scene, 2.2, 'cl-paper').setAttribute('d', `M${clockC[0] - 26} ${clockC[1]} a26 26 0 1 0 52 0 a26 26 0 1 0 -52 0`);
  pen(scene, 1.2).setAttribute('d', Array.from({ length: 12 }, (_, i) => {
    const a = (i * Math.PI) / 6;
    const r1 = i % 3 === 0 ? 19 : 21.5;

    return `M${f(clockC[0] + Math.sin(a) * r1)} ${f(clockC[1] - Math.cos(a) * r1)} L${f(clockC[0] + Math.sin(a) * 23.5)} ${f(clockC[1] - Math.cos(a) * 23.5)}`;
  }).join(' '));

  const hourHand = pen(scene, 2.2);
  const minuteHand = pen(scene, 1.6);
  const secondHand = pen(scene, 0.9, 'cl-accent-line');

  // wall bars with a resistance band
  pen(scene, 2.6).setAttribute('d', 'M560 70V318M624 70V318');
  pen(scene, 1.6).setAttribute('d', Array.from({ length: 10 }, (_, i) => bow([560, 92 + i * 23], [624, 92 + i * 23], 0.8, i + 4)).join(' '));

  const bandAnchor: Vec = [592, 115];
  const band = pen(scene, 2, 'cl-band');
  const bandHandle = shape(scene, 1.2, 'cl-band-fill');
  const bandSwing = pendulum(12, 0.9);

  // exercise ball
  shape(scene, 2, 'cl-ball').setAttribute('d', 'M665 291 a27 27 0 1 0 54 0 a27 27 0 1 0 -54 0');
  pen(scene, 1, 'cl-faint').setAttribute('d', 'M676 276Q692 286 690 308M708 274Q696 290 702 316');
  pen(scene, 1.3).setAttribute('d', 'M674 276Q684 267 698 266');

  // treatment plinth with a pillow and a rolled towel
  pen(scene, 2.6).setAttribute('d', 'M772 274V318M906 274V318M772 300H906');
  shape(scene, 2.2, 'cl-cushion').setAttribute('d', 'M744 260Q744 252 752 252H926Q934 252 934 260Q934 274 926 274H752Q744 274 744 260Z');
  shape(scene, 1.6, 'cl-paper').setAttribute('d', 'M752 252Q752 236 770 236Q790 236 794 252Z');
  shape(scene, 1.6, 'cl-scrub').setAttribute('d', 'M870 252V240Q870 232 878 232H904Q912 232 912 240V252Z');
  pen(scene, 0.9).setAttribute('d', 'M882 233V252M896 233V252');

  // the progress screen on the wall
  shape(scene, 2.2, 'cl-paper').setAttribute('d', 'M760 52H910Q918 52 918 60V146Q918 154 910 154H760Q752 154 752 146V60Q752 52 760 52Z');
  pen(scene, 0.8, 'cl-faint').setAttribute('d', [0, 1, 2, 3].map((i) => bow([CHART.x, CHART.y + (i * CHART.h) / 3], [CHART.x + CHART.w, CHART.y + (i * CHART.h) / 3], 0.4, i + 9)).join(' '));
  pen(scene, 1.2).setAttribute('d', `M${CHART.x} ${CHART.y - 8}V${CHART.y + CHART.h + 2}H${CHART.x + CHART.w + 4}`);
  pen(scene, 1.1, 'cl-faint').setAttribute('d', 'M772 60H812M772 66H796');

  const trend = pen(scene, 3, 'cl-trend');
  const trendDot = el('circle', { r: 4.6, class: 'cl-trend-dot' }, scene);
  const badge = el('g', {}, scene);

  el('circle', { r: 11, class: 'cl-badge' }, badge);
  pen(badge, 2.4, 'cl-badge-check').setAttribute('d', 'M-5 0.5l3.6 3.8 6.8-8');
  badge.setAttribute('transform', 'translate(906 54) scale(0)');

  // plant, front-left
  el('path', { d: 'M22 322L26 290H54L58 322Z', class: 'cl-pot', stroke: 'currentColor', 'stroke-width': 2, 'stroke-linejoin': 'round' }, scene);
  pen(scene, 1.2).setAttribute('d', 'M24.4 299H55.6');

  const leaves: Leaf[] = Array.from({ length: 7 }, (_, i) => ({
    angle: -68 + i * 22.5 + rnd(-5, 5),
    length: 36 + rnd(0, 20) + (i === 3 ? 12 : 0),
    sway: pendulum(7 + rnd(0, 3), 0.7),
    path: shape(scene, 1.3, 'cl-leaf'),
    rib: pen(scene, 0.7),
  }));

  // ---- the pair (drawn in front of the set)
  const patient = new Person(scene, 'patient', pairGait(13, 0.66, 2.6, 11));
  const physio = new Person(scene, 'physio', pairGait(17, 0.62, 3.2, 14));
  const sparks = pen(scene, 2, 'cl-accent-line');
  const hit = el('rect', { class: 'cl-hit', width: 120, height: 170, x: 0, y: GROUND - 165 }, scene);
  const confetti = Array.from({ length: 7 }, (_, i) => ({ node: pen(scene, 2, 'cl-accent-line'), dx: -34 + i * 11 + rnd(-3, 3), rise: 30 + rnd(0, 30), delay: i * 0.07 }));

  const state = { x: START_X, beat: -1, fired: false, done: 0 };
  let t = 0;
  let timer: ReturnType<typeof setTimeout> | null = null;

  const startBeat = (): void => {
    if (state.beat < 0) {
      state.beat = 0;
    }
  };

  hit.addEventListener('pointerdown', startBeat);

  const drawLeaf = (leaf: Leaf, force: number, dt: number): void => {
    const bend = leaf.sway.step(force, dt) * 38;
    const a = ((leaf.angle + bend) * Math.PI) / 180;
    const base: Vec = [40, 291];
    const tip: Vec = [base[0] + Math.sin(a) * leaf.length, base[1] - Math.cos(a) * leaf.length];
    const mid: Vec = [(base[0] + tip[0]) / 2, (base[1] + tip[1]) / 2];
    const nx = Math.cos(a) * 8;
    const ny = Math.sin(a) * 8;

    leaf.path.setAttribute('d', `M${pt(base)} Q${f(mid[0] - nx)} ${f(mid[1] - ny)} ${pt(tip)} Q${f(mid[0] + nx)} ${f(mid[1] + ny)} ${pt(base)}Z`);
    leaf.rib.setAttribute('d', `M${pt(base)} Q${pt(mid)} ${pt(tip)}`);
  };

  const step = (dt: number): void => {
    t += dt;
    wind.step(t);

    // the timeline
    if (state.beat >= 0) {
      state.beat += dt;

      if (state.beat > BEAT.walk) {
        state.beat = -1;
      }
    }

    const go = pace(state.beat);
    const up = raised(state.beat);

    state.x += SPEED * dt * go;

    if (state.x > END_X) {
      state.x = START_X;
      state.fired = false;
      state.done = 0;
    }

    if (!state.fired && state.x >= CHEER_AT) {
      state.fired = true;
      startBeat();
    }

    // the patient first (the physio reaches for his belt), then the physio
    patient.frame({ x: state.x, y: GROUND, s: SCALE, dt, t, go, wind: wind.value, far: up > 0.001 ? raisedHand(patient, 'far', up) : undefined });
    const belt = patient.scenePoint(patient.belt[0], patient.belt[1]);
    const lift = up > 0.001 ? raisedHand(physio, 'near', up, belt) : belt;

    physio.frame({ x: state.x - GAP, y: GROUND, s: SCALE, dt, t, go, wind: wind.value, near: lift });

    hit.setAttribute('x', f(state.x - GAP - 20));

    // sparks at the raised hands, and a little confetti while the cheer lasts
    if (up > 0.95 && state.beat >= 0) {
      const wave = Math.sin(t * 22);
      const spark = (h: Vec, k: number): string => `M${f(h[0] - 9)} ${f(h[1] - 7 + wave * k)}L${f(h[0] - 14)} ${f(h[1] - 11)}M${f(h[0])} ${f(h[1] - 12)}V${f(h[1] - 18)}M${f(h[0] + 9)} ${f(h[1] - 7 + wave * k)}L${f(h[0] + 14)} ${f(h[1] - 11)}`;
      const hp = patient.scenePoint(patient.handFar[0], patient.handFar[1]);
      const hq = physio.scenePoint(physio.handNear[0], physio.handNear[1]);

      sparks.setAttribute('d', spark(hp, 1.2) + spark(hq, -1.2));
      state.done = Math.min(1, state.done + dt * 2.5);
    } else {
      sparks.setAttribute('d', '');
    }

    confetti.forEach((c, i) => {
      const u = clamp((state.beat - BEAT.up - c.delay) / 1.6, 0, 1);

      if (state.beat < 0 || u <= 0 || u >= 1) {
        c.node.setAttribute('d', '');

        return;
      }

      const o = patient.scenePoint(patient.shoulderNear[0], patient.shoulderNear[1] - 14);
      const cx = o[0] - 16 + c.dx + Math.sin(u * 6 + i) * 5;
      const cy = o[1] - c.rise * ease(u);

      c.node.setAttribute('d', `M${f(cx - 4)} ${f(cy)}H${f(cx + 4)}M${f(cx)} ${f(cy - 4)}V${f(cy + 4)}`);
      c.node.setAttribute('opacity', f(1 - u));
    });

    // the progress screen: the curve is drawn as far as the pair has walked; the badge pops after the cheer
    const prog = clamp((state.x - START_X) / (END_X - START_X), 0, 1);
    const upto = prog * (CHART_POINTS - 1);
    const pts: Vec[] = [];

    for (let i = 0; i <= Math.floor(upto); i++) {
      pts.push([CHART.x + (CHART.w * i) / (CHART_POINTS - 1), CHART.y + CHART.h - recovery(i) * CHART.h]);
    }

    const last = Math.floor(upto);

    if (last < CHART_POINTS - 1) {
      const fr = upto - last;
      const a = recovery(last);
      const b = recovery(last + 1);

      pts.push([CHART.x + (CHART.w * upto) / (CHART_POINTS - 1), CHART.y + CHART.h - (a + (b - a) * fr) * CHART.h]);
    }

    trend.setAttribute('d', pts.length > 1 ? 'M' + pts.map(pt).join('L') : '');

    const end = pts[pts.length - 1] ?? [CHART.x, CHART.y + CHART.h];

    trendDot.setAttribute('cx', f(end[0]));
    trendDot.setAttribute('cy', f(end[1]));

    const pop = state.fired ? ease(clamp(state.done, 0, 1)) : 0;

    badge.setAttribute('transform', `translate(906 54) scale(${f(pop * (1 + 0.18 * Math.sin(pop * Math.PI)))})`);

    // the clock ticks; the band and the plant answer the wind and the people passing
    const sec = Math.floor(t) + minJerk(clamp(((t % 1) - 0.78) / 0.22, 0, 1));

    hourHand.setAttribute('d', handPath(clockC, 305 + t * 0.008, 12));
    minuteHand.setAttribute('d', handPath(clockC, 60 + t * 0.1, 18));
    secondHand.setAttribute('d', handPath(clockC, sec * 6, 21));

    const swing = bandSwing.step(-wind.value * 0.16 + Math.sin(t * 0.9) * 0.02 - passing(state.x - GAP, 592) * 0.5, dt);
    const bandEnd: Vec = [bandAnchor[0] + Math.sin(swing) * 62, bandAnchor[1] + Math.cos(swing) * 62];

    band.setAttribute('d', `M${pt([bandAnchor[0] - 1.8, bandAnchor[1]])} L${pt([bandEnd[0] - 1.8, bandEnd[1]])}M${pt([bandAnchor[0] + 1.8, bandAnchor[1]])} L${pt([bandEnd[0] + 1.8, bandEnd[1]])}`);
    bandHandle.setAttribute('d', `M${f(bandEnd[0] - 4.4)} ${f(bandEnd[1])}h8.8v10h-8.8Z`);

    leaves.forEach((leaf, i) => drawLeaf(leaf, wind.value * 0.5 - passing(state.x - GAP, 40) * (0.7 + (i % 3) * 0.2), dt));
  };

  const cloudStep = (): void => {
    const cx = 100 + ((t * 3.2) % 190);

    cloud.setAttribute('d', `M${f(cx - 16)} 78 q-2 -9 8 -9 q4 -8 14 -3 q10 -3 12 6 q8 1 6 8 H${f(cx - 16)}Z`);
  };
  const frame = (dt: number): void => {
    step(dt);
    cloudStep();
  };

  return {
    step: frame,
    cheer: startBeat,
    stop: () => {
      if (timer !== null) {
        clearTimeout(timer);
      }
    },
    patient,
    physio,
    state,
  };
}

function passing(x: number, at: number): number {
  const d = Math.abs(x - at);

  return d < 70 ? 1 - d / 70 : 0;
}

function handPath(c: Vec, deg: number, len: number): string {
  const a = (deg * Math.PI) / 180;

  return `M${f(c[0])} ${f(c[1])}L${f(c[0] + Math.sin(a) * len)} ${f(c[1] - Math.cos(a) * len)}`;
}

/** A raised-hand target in scene units: from the current rest position toward a point up and ahead of the shoulder. */
function raisedHand(who: Person, side: 'near' | 'far', up: number, from?: Vec): Vec {
  const sh = side === 'near' ? who.shoulderNear : who.shoulderFar;
  const palm = who.scenePoint(sh[0] + 8, sh[1] - 21);
  const rest = from ?? who.scenePoint(sh[0] + 2, sh[1] + 28);

  return [rest[0] + (palm[0] - rest[0]) * up, rest[1] + (palm[1] - rest[1]) * up];
}

/** Start the scene in `root`: it runs while on screen, draws one still frame with reduced motion. */
export function initClinicScene(root: HTMLElement): void {
  if (root.querySelector('svg')) {
    return;
  }

  const clinic = buildClinic(root);
  const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  if (reduced) {
    clinic.state.x = 330;

    for (let i = 0; i < 120; i++) {
      clinic.step(1 / 60);
    }

    root.classList.add('is-ready');

    return;
  }

  let id = 0;
  let prev = 0;
  let visible = false;

  const tick = (now: number): void => {
    const dt = clamp((now - prev) / 1000, 0, 0.05);

    prev = now;
    clinic.step(dt);
    id = requestAnimationFrame(tick);
  };
  const start = (): void => {
    if (id === 0 && visible) {
      prev = performance.now();
      id = requestAnimationFrame(tick);
    }
  };
  const halt = (): void => {
    cancelAnimationFrame(id);
    id = 0;
  };

  clinic.step(1 / 60);
  root.classList.add('is-ready');

  if (typeof IntersectionObserver === 'undefined') {
    visible = true;
    start();

    return;
  }

  new IntersectionObserver((entries) => {
    visible = entries.some((e) => e.isIntersecting);

    if (visible) {
      start();
    } else {
      halt();
    }
  }, { threshold: 0.05 }).observe(root);
}
