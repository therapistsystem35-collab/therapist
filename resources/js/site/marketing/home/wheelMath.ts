/**
 * Feature wheel rotation (was public/js/public-home.js, section 5): the selected spoke sits at
 * angle 0 (the pointer on the right), drags keep their angular velocity, and inertia decays
 * by 5% a frame until the wheel settles on the nearest spoke.
 */
export const INERTIA_DECAY = 0.95;
export const INERTIA_STOP = 0.08;

export function normalize(deg: number): number {
  const value = deg % 360;

  return value < 0 ? value + 360 : value;
}

export function shortestDelta(from: number, to: number): number {
  const delta = normalize(to - from);

  return delta > 180 ? delta - 360 : delta;
}

export function rotationForIndex(index: number, count: number): number {
  return -index * (360 / count);
}

export function nearestIndex(rotation: number, count: number): number {
  const raw = Math.round(-rotation / (360 / count));

  return ((raw % count) + count) % count;
}

export function wrapIndex(index: number, count: number): number {
  return ((index % count) + count) % count;
}

/** The rotation that brings `index` under the pointer, the short way round plus whole extra spins. */
export function targetRotation(current: number, index: number, count: number, spins = 0): number {
  return current + shortestDelta(current, rotationForIndex(index, count)) + spins * 360;
}

/**
 * The spoke transform at `rotation`: out to `radius` (any CSS length, so the server HTML is
 * already laid out) and back upright.
 */
export function spokeTransform(index: number, count: number, rotation: number, radius: string): string {
  const angle = index * (360 / count) + rotation;

  return `translate(-50%, -50%) rotate(${angle}deg) translateX(${radius}) rotate(${-angle}deg)`;
}

/** Inertia frames after a fling: the rotation per frame until it falls under INERTIA_STOP. */
export function inertiaSteps(velocity: number): number[] {
  const steps: number[] = [];
  let current = velocity;

  while (Math.abs(current) >= INERTIA_STOP && steps.length < 1000) {
    current *= INERTIA_DECAY;
    steps.push(current);
  }

  return steps;
}
