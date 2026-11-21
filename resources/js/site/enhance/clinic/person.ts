/*
 * One walking figure for the clinic scene, built from the ported line-art engine: solved gait (planted feet), open-stroke
 * limbs, two-bone IK arms, springs for what hangs or trails. Two roles share the rig: the physiotherapist (scrubs, ponytail,
 * badge, clipboard) and the patient (sweatshirt, cap, cane). Positions in and out are in scene units.
 */
import { gait, type Gait } from './gait';
import { blot, el, f, joint, limb, pen, place, pt, reachPoint, shape, shoe, toLocal, toScene, type Limb, type Vec } from './ink';
import { pendulum, spring } from './motion';

export type Role = 'physio' | 'patient';

export interface FrameIn {
  x: number;
  y: number;
  s: number;
  dt: number;
  t: number;
  /** 0 stands still, 1 walks. */
  go: number;
  wind: number;
  /** Scene point the near hand goes to (the physio's hand on the gait belt; a raised palm for the high-five). */
  near?: Vec;
  /** Scene point the far hand goes to (the patient's raised palm). */
  far?: Vec;
}

/** Walking speed in figure units per second for both people, so they move as one pair. */
export const PAIR_SPEED = 22;

const UPPER = 17;
const FORE = 16;
export const ARM_REACH = UPPER + FORE - 0.4;

/** A gait with the given stride and duty whose travel speed equals `PAIR_SPEED`. */
export function pairGait(stride: number, duty: number, lift: number, heelOff: number): Gait {
  return gait({ kind: 'walk', stride, duty, lift, heelOff, period: stride / (duty * PAIR_SPEED) });
}

export class Person {
  readonly g: SVGGElement;
  readonly walk: Gait;
  phase = 0;
  x = 0;
  y = 0;
  s = 1;
  /** Latest figure-local positions, for the other person and for tests. */
  shoulderNear: Vec = [0, 0];
  shoulderFar: Vec = [0, 0];
  handNear: Vec = [0, 0];
  handFar: Vec = [0, 0];
  belt: Vec = [0, 0];
  feet: [Vec, Vec] = [[0, 0], [0, 0]];
  stance: [boolean, boolean] = [true, true];

  private readonly role: Role;
  private readonly farArm: Limb;
  private readonly farSleeve: Limb | null;
  private readonly nearArm: Limb;
  private readonly nearSleeve: Limb | null;
  private readonly legs: [Limb, Limb];
  private readonly shoes: [SVGPathElement, SVGPathElement];
  private readonly torso: SVGPathElement;
  private readonly seam: SVGPathElement;
  private readonly head: SVGEllipseElement;
  private readonly hair: SVGPathElement;
  private readonly tail: SVGPathElement | null;
  private readonly handFarShape: SVGEllipseElement;
  private readonly handNearShape: SVGEllipseElement;
  private readonly armSpring = [spring(60, 9), spring(60, 9)];
  private readonly tailSpring = spring(34, 4);
  private readonly badgeSwing = pendulum(18, 2.2);
  private readonly badgeGroup: SVGGElement | null;
  private readonly lanyard: SVGPathElement | null;
  private readonly clipboard: SVGGElement | null;
  private readonly cane: SVGGElement | null;
  private readonly canePath: SVGPathElement | null;
  private readonly caneTip: SVGPathElement | null;

  constructor(parent: Element, role: Role, walk: Gait) {
    this.role = role;
    this.walk = walk;
    this.g = el('g', {}, parent);

    const physio = role === 'physio';
    const sleeveCls = physio ? 'cl-scrub' : 'cl-sweat';
    const legCls = physio ? 'cl-scrub-legs' : 'cl-jeans';

    // back to front
    this.farArm = limb(this.g, 3.4, 1.2, physio ? 'cl-paper' : sleeveCls);
    this.farSleeve = physio ? limb(this.g, 4.5, 1.2, sleeveCls) : null;
    this.handFarShape = el('ellipse', { rx: 1.7, ry: 1.9, class: 'cl-paper', stroke: 'currentColor', 'stroke-width': 1 }, this.g);
    this.legs = [limb(this.g, 4.4, 1.25, legCls), limb(this.g, 4.4, 1.25, legCls)];
    this.shoes = [blot(this.g, physio ? 'cl-shoe-light' : 'cl-ink'), blot(this.g, physio ? 'cl-shoe-light' : 'cl-ink')];
    this.shoes.forEach((node) => node.setAttribute('stroke', 'currentColor'));
    this.shoes.forEach((node) => node.setAttribute('stroke-width', '0.9'));
    this.torso = shape(this.g, 1.25, physio ? 'cl-scrub' : 'cl-sweat');
    this.seam = pen(this.g, 0.75);
    this.cane = patientOnly(role, () => el('g', {}, this.g));
    this.canePath = this.cane ? pen(this.cane, 1.5, 'cl-cane') : null;
    this.caneTip = this.cane ? blot(this.cane) : null;
    this.clipboard = physio ? el('g', {}, this.g) : null;

    if (this.clipboard) {
      shape(this.clipboard, 1, 'cl-board').setAttribute('d', 'M-3.6 -5.6H3.6V5.6H-3.6Z');
      shape(this.clipboard, 0.9, 'cl-paper').setAttribute('d', 'M-2.8 -4.4H2.8V4.6H-2.8Z');
      pen(this.clipboard, 0.5).setAttribute('d', 'M-1.8 -2.2H1.8M-1.8 -0.4H1.8M-1.8 1.4H0.8');
      pen(this.clipboard, 0.8, 'cl-accent-line').setAttribute('d', 'M0.6 2.8l1 1 1.8-2');
      shape(this.clipboard, 0.8, 'cl-metal').setAttribute('d', 'M-1.4 -6.4H1.4V-4.9H-1.4Z');
    }

    this.head = el('ellipse', { rx: 3.7, ry: 4.7, class: 'cl-paper', stroke: 'currentColor', 'stroke-width': 1.25 }, this.g);
    this.hair = blot(this.g);
    this.tail = physio ? blot(this.g) : null;
    this.lanyard = physio ? pen(this.g, 0.7) : null;
    this.badgeGroup = physio ? el('g', {}, this.g) : null;

    if (this.badgeGroup) {
      shape(this.badgeGroup, 0.8, 'cl-paper').setAttribute('d', 'M-1.9 0.4H1.9V6H-1.9Z');
      pen(this.badgeGroup, 0.5, 'cl-accent-line').setAttribute('d', 'M-1 2.2H1M-1 3.8H0.4');
    }

    this.nearSleeve = physio ? limb(this.g, 4.5, 1.2, sleeveCls) : null;
    this.nearArm = limb(this.g, 3.4, 1.2, physio ? 'cl-paper' : sleeveCls);
    this.handNearShape = el('ellipse', { rx: 1.7, ry: 1.9, class: 'cl-paper', stroke: 'currentColor', 'stroke-width': 1 }, this.g);

    // far-side parts sit behind the torso; the near arm and head sit in front
    this.g.insertBefore(this.farArm.g, this.legs[0].g);

    if (this.farSleeve) {
      this.g.insertBefore(this.farSleeve.g, this.legs[0].g);
    }

    this.g.insertBefore(this.handFarShape, this.legs[0].g);
  }

  /** A figure-local point in scene units. */
  scenePoint(lx: number, ly: number): Vec {
    return toScene(this.x, this.y, 1, lx, ly, this.s);
  }

  frame(input: FrameIn): void {
    const { dt, t, go, wind } = input;
    const physio = this.role === 'physio';
    const walk = this.walk;

    this.x = input.x;
    this.y = input.y;
    this.s = input.s;
    this.phase += (dt / walk.period) * go;
    place(this.g, this.x, this.y, 1, this.s);

    const p = walk.pose(this.phase, go);
    const b = p.bob;

    p.feet.forEach((fo, i) => {
      this.legs[i].draw([p.hip, fo.knee, fo.ankle], [0.3, 0.8]);
      shoe(this.shoes[i], fo.ankle, fo.pitch);
      this.feet[i] = fo.ankle;
      this.stance[i] = fo.stance;
    });
    this.g.insertBefore(this.legs[p.front].g, this.torso);
    this.g.insertBefore(this.shoes[p.front], this.torso);

    // torso: the physio stands tall, the patient leans a little into the cane
    const lean = physio ? 0.8 : 2.2;
    const sh: Vec = [40 + lean, 41 + b];
    const hemY = p.hip[1] + (physio ? 5.5 : 4);
    const hx = 40 + lean * 0.2;

    this.torso.setAttribute(
      'd',
      `M${f(sh[0] - 5.8)} ${f(sh[1] + 1.4)} Q${f(sh[0] - 1)} ${f(sh[1] - 2.6)} ${f(sh[0] + 5.6)} ${f(sh[1] + 1.4)} L${f(hx + 5.3)} ${f(hemY)} Q${f(hx)} ${f(hemY + 1.4)} ${f(hx - 5.4)} ${f(hemY)}Z`,
    );
    this.seam.setAttribute('d', `M${f(sh[0] + 2.4)} ${f(sh[1] + 4)} Q${f(sh[0] + 3)} ${f((sh[1] + hemY) / 2)} ${f(hx + 2.6)} ${f(hemY - 1)}`);

    // head and hair (faceless: character comes from the hair and what is worn)
    const hc: Vec = [sh[0] + 1.6, 31.4 + b];

    this.head.setAttribute('cx', f(hc[0]));
    this.head.setAttribute('cy', f(hc[1]));

    if (physio) {
      this.hair.setAttribute('d', `M${f(hc[0] - 4)} ${f(hc[1] + 0.4)} Q${f(hc[0] - 4.8)} ${f(hc[1] - 6.6)} ${f(hc[0] + 0.6)} ${f(hc[1] - 5.6)} Q${f(hc[0] + 4.4)} ${f(hc[1] - 5)} ${f(hc[0] + 3.7)} ${f(hc[1] - 1.8)} Q${f(hc[0] + 0.4)} ${f(hc[1] - 3.4)} ${f(hc[0] - 3)} ${f(hc[1] + 1.6)}Z`);
      const flow = this.tailSpring.step(-4.5 - go * 3 - wind * 3 + Math.sin(t * 7.3) * 0.5 * go, dt);

      this.tail?.setAttribute('d', `M${f(hc[0] - 3.8)} ${f(hc[1] - 3.4)} Q${f(hc[0] - 7 + flow * 0.3)} ${f(hc[1] - 3 + 1)} ${f(hc[0] - 6 + flow)} ${f(hc[1] + 7 + flow * 0.1)} Q${f(hc[0] - 4.6 + flow * 0.5)} ${f(hc[1] + 2)} ${f(hc[0] - 2.6)} ${f(hc[1] - 1.4)}Z`);
    } else {
      // flat cap: crown plus a forward brim
      this.hair.setAttribute('d', `M${f(hc[0] - 4.2)} ${f(hc[1] - 2.8)} Q${f(hc[0] - 3.4)} ${f(hc[1] - 7.6)} ${f(hc[0] + 1.2)} ${f(hc[1] - 7)} Q${f(hc[0] + 4.6)} ${f(hc[1] - 6.4)} ${f(hc[0] + 4.4)} ${f(hc[1] - 3)} L${f(hc[0] + 8)} ${f(hc[1] - 2.4)} Q${f(hc[0] + 8)} ${f(hc[1] - 1.4)} ${f(hc[0] + 4.6)} ${f(hc[1] - 1.6)}Z`);
    }

    // arms
    const shN: Vec = [sh[0] + 1.6, sh[1] + 2.6];
    const shF: Vec = [sh[0] - 1.2, sh[1] + 2.2];

    this.shoulderNear = shN;
    this.shoulderFar = shF;

    const legSwing = (p.feet[0].ankle[0] - 40) / (walk.stride / 2);
    const swingF = (this.armSpring[0].step(-legSwing * 15 * go, dt) * Math.PI) / 180;
    const swingN = (this.armSpring[1].step(legSwing * 13 * go, dt) * Math.PI) / 180;
    const rest = (a: number, sh0: Vec): Vec => [sh0[0] + (ARM_REACH - 3) * Math.sin(a), sh0[1] + (ARM_REACH - 3) * Math.cos(a)];

    // the cane arm follows the cane; the physio's near arm follows the target handed in
    let targetNear: Vec;
    let handleForCane: Vec | null = null;

    if (this.role === 'patient') {
      const weak = p.feet[1];
      const tip: Vec = [weak.ankle[0] + 10, 120 - (118.4 - weak.ankle[1]) * 1.3];
      const handle: Vec = [tip[0] - 3.2, 72 + b * 0.5];

      handleForCane = handle;
      targetNear = input.near ? this.toLocalPoint(input.near) : handle;
      this.drawCane(tip, handle);
    } else {
      targetNear = input.near ? this.toLocalPoint(input.near) : rest(swingN, shN);
    }

    const handN = reachPoint(shN, targetNear, ARM_REACH);
    const elbowN = joint(shN, handN, UPPER, FORE, -1);

    this.nearArm.draw([shN, elbowN, handN], [0.2, 0.4]);
    this.nearSleeve?.draw([shN, [shN[0] + (elbowN[0] - shN[0]) * 0.62, shN[1] + (elbowN[1] - shN[1]) * 0.62]], [0, 0]);
    this.handNearShape.setAttribute('cx', f(handN[0]));
    this.handNearShape.setAttribute('cy', f(handN[1]));
    this.handNear = handN;

    let targetFar: Vec;

    if (this.role === 'physio') {
      targetFar = input.far ? this.toLocalPoint(input.far) : [sh[0] + 7, sh[1] + 20];
    } else {
      targetFar = input.far ? this.toLocalPoint(input.far) : rest(swingF, shF);
    }

    const handF = reachPoint(shF, targetFar, ARM_REACH);
    const elbowF = joint(shF, handF, UPPER, FORE, -1);

    this.farArm.draw([shF, elbowF, handF], [0.2, 0.4]);
    this.farSleeve?.draw([shF, [shF[0] + (elbowF[0] - shF[0]) * 0.62, shF[1] + (elbowF[1] - shF[1]) * 0.62]], [0, 0]);
    this.handFarShape.setAttribute('cx', f(handF[0]));
    this.handFarShape.setAttribute('cy', f(handF[1]));
    this.handFar = handF;

    this.belt = [hx - 4.6, hemY - 6.5];

    if (handleForCane) {
      this.handNear = handN;
    }

    // physio props
    if (this.clipboard) {
      this.clipboard.setAttribute('transform', `translate(${f(sh[0] + 7.4)} ${f(sh[1] + 15.4)}) rotate(${f(-8 + b * 2)})`);
    }

    if (this.badgeGroup && this.lanyard) {
      const attach: Vec = [sh[0] + 1.6, sh[1] + 1.4];
      const swing = this.badgeSwing.step(-Math.cos(2 * Math.PI * this.phase * 2) * 1.4 * go - wind * 0.25, dt);

      this.lanyard.setAttribute('d', `M${pt([sh[0] - 0.4, sh[1] - 0.8])} Q${f(sh[0] + 0.6)} ${f(sh[1] + 0.6)} ${pt(attach)}`);
      this.badgeGroup.setAttribute('transform', `translate(${pt(attach)}) rotate(${f((swing * 180) / Math.PI)})`);
    }
  }

  private toLocalPoint(scene: Vec): Vec {
    return toLocal(this.x, this.y, 1, scene[0], scene[1], this.s);
  }

  private drawCane(tip: Vec, handle: Vec): void {
    if (!this.canePath || !this.caneTip) {
      return;
    }

    this.canePath.setAttribute('d', `M${pt(tip)} L${pt(handle)} L${f(handle[0] + 0.2)} ${f(handle[1] - 1.8)} Q${f(handle[0] + 0.4)} ${f(handle[1] - 4.4)} ${f(handle[0] + 3.4)} ${f(handle[1] - 3.8)}`);
    this.caneTip.setAttribute('d', `M${f(tip[0] - 1)} ${f(tip[1] - 1.8)} L${f(tip[0] + 1)} ${f(tip[1] - 1.8)} L${f(tip[0] + 1.3)} ${f(tip[1] + 0.2)} L${f(tip[0] - 1.3)} ${f(tip[1] + 0.2)}Z`);
    this.tipX = tip[0];
    this.tipY = tip[1];
  }

  /** The cane tip in figure-local units (patient only), for the planting check. */
  tipX = 0;
  tipY = 0;
}

function patientOnly<T>(role: Role, make: () => T): T | null {
  return role === 'patient' ? make() : null;
}
