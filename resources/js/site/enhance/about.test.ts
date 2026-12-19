// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { renderPageParts } from '../../renderer/render/templates';
import { registry } from '../../renderer/registry/marketing';
import { curvedPath, pointOnCircle, pointOnRectToward } from './about';

const box = (left: number, top: number, width: number, height: number) => ({ left, top, width, height, cx: left + width / 2, cy: top + height / 2 });

describe('about connection map geometry', () => {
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
});

/** The About page as the server renders it, mounted with fixed geometry: the map is 400x360, the hub in the middle, six nodes around it. */
function mountAbout(locale: 'en' | 'ar' = 'en'): HTMLElement {
  const entry = registry['marketing.about'];
  document.documentElement.lang = locale;
  document.body.innerHTML = renderPageParts(entry, entry.fixture, { locale, dir: locale === 'ar' ? 'rtl' : 'ltr' }).body;
  const map = document.querySelector<HTMLElement>('[data-connection-map]') as HTMLElement;

  Object.defineProperty(map, 'clientWidth', { value: 400, configurable: true });
  Object.defineProperty(map, 'clientHeight', { value: 360 });
  map.getBoundingClientRect = () => ({ left: 0, top: 0, width: 400, height: 360, right: 400, bottom: 360, x: 0, y: 0, toJSON: () => ({}) });

  const hub = document.querySelector<HTMLElement>('[data-connection-hub]') as HTMLElement;
  hub.getBoundingClientRect = () => ({ left: 150, top: 130, width: 100, height: 100, right: 250, bottom: 230, x: 150, y: 130, toJSON: () => ({}) });

  const spots: [number, number][] = [[10, 20], [300, 290], [160, 20], [320, 160], [160, 300], [10, 160]];
  document.querySelectorAll<HTMLElement>('[data-connection-node]').forEach((node, index) => {
    const [left, top] = spots[index];
    node.getBoundingClientRect = () => ({ left, top, width: 80, height: 40, right: left + 80, bottom: top + 40, x: left, y: top, toJSON: () => ({}) });
  });

  return map;
}

let observed: { callback: IntersectionObserverCallback; options: IntersectionObserverInit | undefined; disconnect: () => void }[] = [];

function stubEnvironment(reducedMotion: boolean): void {
  observed = [];
  vi.stubGlobal('matchMedia', () => ({ matches: reducedMotion, addEventListener: () => undefined, removeEventListener: () => undefined }));
  vi.stubGlobal(
    'IntersectionObserver',
    class {
      readonly disconnect = vi.fn();

      constructor(callback: IntersectionObserverCallback, options?: IntersectionObserverInit) {
        observed.push({ callback, options, disconnect: this.disconnect });
      }

      observe(): void {}
    },
  );
  vi.stubGlobal('requestAnimationFrame', (callback: FrameRequestCallback) => window.setTimeout(() => callback(0), 0));
  (SVGElement.prototype as unknown as { getTotalLength: () => number }).getTotalLength = () => 100;
}

async function runAbout(): Promise<void> {
  vi.resetModules();
  await import('./about');
}

function intersect(): void {
  observed[0].callback([{ isIntersecting: true } as IntersectionObserverEntry], {} as IntersectionObserver);
}

describe('about connection map', () => {
  beforeEach(() => {
    vi.useFakeTimers();
  });

  afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
    document.body.innerHTML = '';
  });

  it.each([
    ['en', 'stays connected.'],
    ['ar', 'يبقى كل شيء مترابطاً.'],
  ] as const)('emphasizes the connected-care phrase and keeps all six map labels in %s', (locale, phrase) => {
    const map = mountAbout(locale);
    const hero = map.closest('.tl-about-hero');
    const background = map.closest('.tl-support-background');
    expect(background).toBe(document.querySelector('.tl-about-page'));
    expect(background?.querySelectorAll('.tl-about-faq .tl-faq__item')).toHaveLength(4);
    expect(background?.querySelector('.tl-about-final__panel')).toBeTruthy();
    expect(hero?.querySelector('h1 strong')?.textContent).toBe(phrase);
    expect(map.querySelectorAll('[data-connection-node]')).toHaveLength(6);
    expect(hero?.querySelectorAll('.tl-about-actions a')).toHaveLength(2);
  });

  it('draws nothing until the map is a quarter in view', async () => {
    stubEnvironment(false);
    const map = mountAbout();
    await runAbout();

    expect(observed).toHaveLength(1);
    expect(observed[0].options).toEqual({ threshold: 0.25 });
    expect(map.querySelectorAll('.tl-connection-map__connector')).toHaveLength(0);
  });

  it('puts the dash offsets on each arm before it is painted, then traces them one after another', async () => {
    stubEnvironment(false);
    const map = mountAbout();
    await runAbout();
    intersect();
    expect(observed[0].disconnect).toHaveBeenCalled();
    // Two animation frames later the arms exist, each already hidden by its dash mask (so no frame paints it solid).
    await vi.advanceTimersByTimeAsync(1);

    const paths = [...map.querySelectorAll<SVGPathElement>('.tl-connection-map__connector')];
    expect(paths).toHaveLength(6);
    expect(map.querySelector('svg')?.getAttribute('viewBox')).toBe('0 0 400 360');
    for (const path of paths) {
      expect(path.style.strokeDasharray).toBe('100');
      expect(path.classList.contains('is-drawn')).toBe(false);
    }
    for (const path of paths.slice(1)) {
      expect(path.style.strokeDashoffset).toBe('100');
    }
    expect([...map.querySelectorAll<SVGCircleElement>('.tl-connection-map__endpoint')].every((end) => end.style.opacity === '0')).toBe(true);
    expect(map.classList.contains('is-traced')).toBe(true);

    // The first arm starts at once, the second 90 ms later: 720 ms of draw, then the dashed stroke.
    await vi.advanceTimersByTimeAsync(1);
    expect(paths[0].style.strokeDashoffset).toBe('0');
    expect(paths[0].style.transition).toBe('stroke-dashoffset 0.72s ease-out');
    expect(paths[1].style.strokeDashoffset).toBe('100');
    await vi.advanceTimersByTimeAsync(90);
    expect(paths[1].style.strokeDashoffset).toBe('0');
    await vi.advanceTimersByTimeAsync(720 + 20);
    expect(paths[0].classList.contains('is-drawn')).toBe(true);
    expect(paths[0].style.strokeDasharray).toBe('');

    // The endpoints fade in at 72% of the draw, plus the stagger, then the stylesheet pulses them.
    await vi.advanceTimersByTimeAsync(6 * STAGGER_AND_DRAW);
    const ends = [...map.querySelectorAll<SVGCircleElement>('.tl-connection-map__endpoint')];
    expect(ends.every((end) => end.classList.contains('is-visible') && end.style.opacity === '')).toBe(true);
    expect(ends[0].getAttribute('r')).toBe('4.5');
  });

  it('shows the arms drawn at once with reduced motion', async () => {
    stubEnvironment(true);
    const map = mountAbout();
    await runAbout();
    intersect();
    await vi.advanceTimersByTimeAsync(10);

    expect(map.classList.contains('is-ready')).toBe(true);
    expect(map.classList.contains('is-traced')).toBe(false);
    expect([...map.querySelectorAll('.tl-connection-map__connector')].every((path) => path.classList.contains('is-drawn'))).toBe(true);
    expect([...map.querySelectorAll('.tl-connection-map__endpoint')].every((end) => end.classList.contains('is-visible'))).toBe(true);
  });

  it('lays the map out again after a resize, 160 ms later and without the animation', async () => {
    stubEnvironment(false);
    const map = mountAbout();
    await runAbout();
    intersect();
    await vi.advanceTimersByTimeAsync(2000);

    Object.defineProperty(map, 'clientWidth', { value: 320, configurable: true });
    window.dispatchEvent(new Event('resize'));
    await vi.advanceTimersByTimeAsync(100);
    expect(map.querySelector('svg')?.getAttribute('viewBox')).toBe('0 0 400 360');
    await vi.advanceTimersByTimeAsync(70);
    expect(map.querySelector('svg')?.getAttribute('viewBox')).toBe('0 0 320 360');
    expect([...map.querySelectorAll('.tl-connection-map__connector')].every((path) => path.classList.contains('is-drawn'))).toBe(true);
  });

  it('enhances a map once', async () => {
    stubEnvironment(false);
    mountAbout();
    await runAbout();
    await runAbout();

    expect(observed).toHaveLength(1);
  });
});

const STAGGER_AND_DRAW = 90 + 720;
