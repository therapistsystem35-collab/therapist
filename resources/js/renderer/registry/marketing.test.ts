import { describe, expect, it } from 'vitest';
import { box, curvedPath, layoutArms, pointOnCircle, pointOnRectToward } from '@site/marketing/about/connectionMap';
import { smoothPathThrough, threadPoints } from '@site/marketing/home/heroThread';
import { INERTIA_STOP, inertiaSteps, nearestIndex, normalize, shortestDelta, spokeTransform, targetRotation, wrapIndex } from '@site/marketing/home/wheelMath';
import { describeRegistry } from '../testing/contract';
import { registry } from './marketing';

describeRegistry('marketing', registry, 'page');

describe('About connection map geometry', () => {
    const hub = box(150, 150, 100, 100);

    it('starts each arm on the hub circle, toward the node', () => {
        expect(pointOnCircle(200, 200, 50, 300, 200)).toEqual({ x: 250, y: 200 });
        expect(pointOnCircle(200, 200, 50, 200, 200)).toEqual({ x: 200, y: 200 });
    });

    it('ends each arm on the node rectangle edge facing the hub', () => {
        const node = box(300, 180, 80, 40);

        expect(pointOnRectToward(node, 200, 200)).toEqual({ x: 300, y: 200 });
        expect(pointOnRectToward(node, node.cx, node.cy)).toEqual({ x: node.cx, y: node.cy });
    });

    it('bows the curve away from the hub', () => {
        expect(curvedPath({ x: 250, y: 200 }, { x: 300, y: 200 }, box(0, 150, 100, 100))).toBe('M 250 200 C 266.5 207, 283 207, 300 200');
    });

    it('lays out one arm per node with a rounded endpoint', () => {
        const arms = layoutArms(hub, [box(300, 180, 80, 40), box(20, 20, 60, 30)]);

        expect(arms).toHaveLength(2);
        expect(arms[0].end).toEqual({ x: 300, y: 200 });
        expect(arms[0].d.startsWith('M 250 200 C')).toBe(true);
    });
});

describe('Home hero thread', () => {
    const cards = [
        { left: 100, top: 20, width: 80, height: 40 },
        { left: 40, top: 120, width: 80, height: 40 },
    ];

    it('joins the left edges on desktop and the right edges when stacked, with a lead-in from above', () => {
        expect(threadPoints(cards, true)).toEqual([
            { x: 100, y: 22 },
            { x: 100, y: 40 },
            { x: 40, y: 140 },
        ]);
        expect(threadPoints(cards, false)[1]).toEqual({ x: 180, y: 40 });
        expect(threadPoints([], true)).toEqual([]);
    });

    it('draws one smooth cubic per segment', () => {
        const d = smoothPathThrough(threadPoints(cards, true));

        expect(d.startsWith('M 100 22 C')).toBe(true);
        expect(d.match(/ C /g)).toHaveLength(2);
        expect(smoothPathThrough([])).toBe('');
    });
});

describe('Home feature wheel', () => {
    it('normalizes angles and takes the short way round', () => {
        expect(normalize(-90)).toBe(270);
        expect(shortestDelta(350, 10)).toBe(20);
        expect(shortestDelta(10, 350)).toBe(-20);
    });

    it('maps rotations to the spoke under the pointer', () => {
        expect(nearestIndex(0, 8)).toBe(0);
        expect(nearestIndex(-45, 8)).toBe(1);
        expect(nearestIndex(-350, 8)).toBe(0);
        expect(nearestIndex(44, 8)).toBe(7);
        expect(wrapIndex(-1, 8)).toBe(7);
    });

    it('turns to a spoke the short way, plus whole spins', () => {
        expect(targetRotation(0, 7, 8)).toBe(45);
        expect(targetRotation(0, 2, 8, 2)).toBe(-90 + 720);
    });

    it('decays a fling by 5% a frame until it stops', () => {
        const steps = inertiaSteps(10);

        expect(steps[0]).toBeCloseTo(9.5);
        expect(Math.abs(steps[steps.length - 1])).toBeLessThan(INERTIA_STOP);
        expect(inertiaSteps(0.05)).toEqual([]);
    });

    it('positions a spoke at a CSS radius and keeps it upright', () => {
        expect(spokeTransform(2, 8, -90, '7rem')).toBe('translate(-50%, -50%) rotate(0deg) translateX(7rem) rotate(0deg)');
    });
});
