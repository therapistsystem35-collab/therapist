import { describe, expect, it } from 'vitest';
import { box, curvedPath, layoutArms, pointOnCircle, pointOnRectToward } from '@site/marketing/about/connectionMap';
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
        const d = curvedPath({ x: 250, y: 200 }, { x: 300, y: 200 }, box(0, 150, 100, 100));

        expect(d).toBe('M 250 200 C 266.5 207, 283 207, 300 200');
    });

    it('lays out one arm per node with a rounded endpoint', () => {
        const arms = layoutArms(hub, [box(300, 180, 80, 40), box(20, 20, 60, 30)]);

        expect(arms).toHaveLength(2);
        expect(arms[0].end).toEqual({ x: 300, y: 200 });
        expect(arms[0].d.startsWith('M 250 200 C')).toBe(true);
    });
});
