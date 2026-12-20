// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { toLocal } from './ink';
import { BEAT, buildClinic, GAP, GROUND, pace, raised, SCALE } from './scene';

const dt = 1 / 60;

function mount() {
  document.body.innerHTML = '<figure id="host"></figure>';

  return buildClinic(document.getElementById('host') as Element);
}

describe('clinic scene', () => {
  it('draws finite geometry on every frame of a full crossing and the cheer', () => {
    const clinic = mount();
    let cheered = false;

    for (let i = 0; i < 60 * 45; i++) {
      clinic.step(dt);
      cheered ||= clinic.state.beat >= 0;

      if (i % 30 === 0) {
        const bad = Array.from(document.querySelectorAll('[d],[transform],[cx],[cy],[opacity]')).filter((n) => /NaN|Infinity|undefined/.test(`${n.getAttribute('d')}${n.getAttribute('transform')}${n.getAttribute('cx')}${n.getAttribute('opacity')}`));

        expect(bad).toHaveLength(0);
      }
    }

    expect(cheered).toBe(true);
    expect(clinic.state.beat).toBeLessThan(0);
    // 2,700 frames, each checked against the whole DOM every 30th: 3 to 10 s alone, far more on a busy machine.
  }, 60_000);

  it('keeps every planted foot still on the ground while the pair walks', () => {
    const clinic = mount();

    for (let i = 0; i < 120; i++) {
      clinic.step(dt);
    }

    for (const person of [clinic.patient, clinic.physio]) {
      let slip = 0;
      let samples = 0;
      let prev = person.scenePoint(person.feet[0][0], person.feet[0][1]);
      let prevStance = person.stance[0];

      for (let i = 0; i < 60 * 8; i++) {
        clinic.step(dt);

        if (clinic.state.beat >= 0) {
          break;
        }

        const now = person.scenePoint(person.feet[0][0], person.feet[0][1]);

        if (prevStance && person.stance[0] && Math.abs(person.feet[0][1] - person.walk.ankleY) < 0.02) {
          slip = Math.max(slip, Math.abs(now[0] - prev[0]));
          samples++;
        }

        prev = now;
        prevStance = person.stance[0];
      }

      expect(samples).toBeGreaterThan(60);
      expect(slip).toBeLessThan(0.25);
    }
  });

  it('keeps the physio a steady gap behind, with her hand on his gait belt', () => {
    const clinic = mount();

    for (let i = 0; i < 60 * 6; i++) {
      clinic.step(dt);

      if (clinic.state.beat >= 0) {
        break;
      }

      const { patient, physio } = clinic;
      const belt = patient.scenePoint(patient.belt[0], patient.belt[1]);
      const target = toLocal(physio.x, GROUND, 1, belt[0], belt[1], SCALE);
      const miss = Math.hypot(physio.handNear[0] - target[0], physio.handNear[1] - target[1]);

      expect(patient.x - physio.x).toBeCloseTo(GAP, 5);

      if (i > 30) {
        expect(miss).toBeLessThan(1.2);
      }
    }
  });

  it('plants the cane when the weak leg is planted', () => {
    const clinic = mount();
    let planted = 0;
    let lifted = 0;

    for (let i = 0; i < 60 * 6; i++) {
      clinic.step(dt);

      if (clinic.state.beat >= 0) {
        break;
      }

      const onGround = clinic.patient.tipY > 119.7;

      planted += onGround ? 1 : 0;
      lifted += onGround ? 0 : 1;
    }

    expect(planted).toBeGreaterThan(lifted);
    expect(lifted).toBeGreaterThan(0);
  });

  it('raises both hands during the cheer and lowers them again', () => {
    const clinic = mount();
    const restHand = (p: { shoulderFar: number[]; handFar: number[] }) => p.handFar[1] - p.shoulderFar[1];
    let peak = -Infinity;
    let low = Infinity;

    clinic.state.x = 515;

    for (let i = 0; i < 60 * 5; i++) {
      clinic.step(dt);

      if (clinic.state.beat >= BEAT.up && clinic.state.beat <= BEAT.down) {
        low = Math.min(low, restHand(clinic.patient));
      }

      peak = Math.max(peak, restHand(clinic.patient));
    }

    expect(low).toBeLessThan(-8);
    expect(peak).toBeGreaterThan(8);
    expect(clinic.state.beat).toBeLessThan(0);
  });

  it('stops, holds and resumes the walk on schedule', () => {
    expect(pace(-1)).toBe(1);
    expect(pace(BEAT.stop)).toBe(0);
    expect(pace((BEAT.stop + BEAT.lowered) / 2)).toBe(0);
    expect(pace(BEAT.walk)).toBe(1);
    expect(raised(BEAT.up + 0.2)).toBe(1);
    expect(raised(BEAT.walk)).toBe(0);
  });
});
