/*
 * Site enhancement: about (vanilla TypeScript, no React). A near-verbatim port of production's
 * public/js/filament/public/about-connection-map.js against the same data-connection-* hooks and state classes.
 *
 * It builds the arms of the hero connection map from the live positions of the hub and the nodes, and traces each arm once
 * when the map first scrolls into view (IntersectionObserver at .25, 720 ms draw, 90 ms stagger, the endpoint fades in
 * and then pulses by CSS). A resize lays the map out again without the animation (160 ms debounce). With reduced motion the
 * arms appear drawn. The dash offsets are set before the line is painted, then the layout is forced, so no frame shows the
 * solid line first.
 */
const DRAW_MS = 720;
const STAGGER_MS = 90;
const SVG_NS = 'http://www.w3.org/2000/svg';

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

export function round(value: number): number {
  return Math.round(value * 10) / 10;
}

function relativeBox(el: Element, root: Element): Box {
  const er = el.getBoundingClientRect();
  const rr = root.getBoundingClientRect();

  return {
    left: er.left - rr.left,
    top: er.top - rr.top,
    width: er.width,
    height: er.height,
    cx: er.left - rr.left + er.width / 2,
    cy: er.top - rr.top + er.height / 2,
  };
}

export function pointOnCircle(cx: number, cy: number, radius: number, towardX: number, towardY: number): Point {
  const dx = towardX - cx;
  const dy = towardY - cy;
  const len = Math.hypot(dx, dy) || 1;

  return { x: cx + (dx / len) * radius, y: cy + (dy / len) * radius };
}

export function pointOnRectToward(box: Box, towardX: number, towardY: number): Point {
  const dx = towardX - box.cx;
  const dy = towardY - box.cy;

  if (dx === 0 && dy === 0) {
    return { x: box.cx, y: box.cy };
  }

  const scaleX = dx !== 0 ? box.width / 2 / Math.abs(dx) : Number.POSITIVE_INFINITY;
  const scaleY = dy !== 0 ? box.height / 2 / Math.abs(dy) : Number.POSITIVE_INFINITY;
  const scale = Math.min(scaleX, scaleY);

  return { x: box.cx + dx * scale, y: box.cy + dy * scale };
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

function clearGroup(group: Element): void {
  while (group.firstChild) {
    group.removeChild(group.firstChild);
  }
}

function revealPath(path: SVGPathElement): void {
  path.style.transition = 'none';
  path.style.strokeDasharray = '';
  path.style.strokeDashoffset = '0';
  path.classList.add('is-drawn');
}

function drawPath(path: SVGPathElement, durationMs: number, delayMs: number): void {
  let length = 0;

  try {
    length = path.getTotalLength();
  } catch {
    revealPath(path);
    return;
  }

  if (!(length > 0)) {
    revealPath(path);
    return;
  }

  path.classList.remove('is-drawn');
  path.style.transition = 'none';
  path.style.strokeDasharray = String(length);
  path.style.strokeDashoffset = String(length);
  path.getBoundingClientRect();

  window.setTimeout(() => {
    path.style.transition = `stroke-dashoffset ${durationMs / 1000}s ease-out`;
    path.style.strokeDashoffset = '0';

    window.setTimeout(() => {
      // Swap draw-mask dashes for the visible dashed stroke.
      path.style.transition = 'none';
      path.style.strokeDasharray = '';
      path.style.strokeDashoffset = '0';
      path.classList.add('is-drawn');
    }, durationMs + 20);
  }, delayMs);
}

function layoutMap(map: HTMLElement, animate: boolean): void {
  const svg = map.querySelector<SVGSVGElement>('[data-connection-svg]');
  const linesGroup = map.querySelector<SVGGElement>('[data-connection-lines]');
  const endsGroup = map.querySelector<SVGGElement>('[data-connection-ends]');
  const hubEl = map.querySelector<HTMLElement>('[data-connection-hub]');
  const nodes = map.querySelectorAll<HTMLElement>('[data-connection-node]');

  if (svg === null || linesGroup === null || endsGroup === null || hubEl === null || nodes.length === 0) {
    return;
  }

  const width = Math.max(1, map.clientWidth);
  const height = Math.max(1, map.clientHeight);

  svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
  svg.setAttribute('width', String(width));
  svg.setAttribute('height', String(height));

  clearGroup(linesGroup);
  clearGroup(endsGroup);

  const hub = relativeBox(hubEl, map);
  const hubRadius = Math.min(hub.width, hub.height) / 2;
  const reduceMotion = typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const shouldAnimate = animate && !reduceMotion && !map.classList.contains('is-traced');

  nodes.forEach((nodeEl, index) => {
    const node = relativeBox(nodeEl, map);
    const from = pointOnCircle(hub.cx, hub.cy, hubRadius, node.cx, node.cy);
    const to = pointOnRectToward(node, hub.cx, hub.cy);

    const path = document.createElementNS(SVG_NS, 'path');
    path.setAttribute('class', 'tl-connection-map__connector');
    path.setAttribute('d', curvedPath(from, to, hub));
    linesGroup.appendChild(path);

    const end = document.createElementNS(SVG_NS, 'circle');
    end.setAttribute('class', 'tl-connection-map__endpoint');
    end.setAttribute('cx', String(round(to.x)));
    end.setAttribute('cy', String(round(to.y)));
    end.setAttribute('r', '4.5');
    endsGroup.appendChild(end);

    if (shouldAnimate) {
      end.style.opacity = '0';
      drawPath(path, DRAW_MS, index * STAGGER_MS);
      window.setTimeout(() => {
        end.style.transition = 'opacity 0.25s ease-out';
        end.style.opacity = '';
        end.classList.add('is-visible');
      }, index * STAGGER_MS + DRAW_MS * 0.72);
    } else {
      revealPath(path);
      end.classList.add('is-visible');
    }
  });

  map.classList.add(shouldAnimate ? 'is-traced' : 'is-ready');
}

function initConnectionMap(map: HTMLElement): void {
  if (map.dataset.enhanced === 'true') {
    return;
  }

  map.dataset.enhanced = 'true';

  const start = (): void => layoutMap(map, true);

  if ('IntersectionObserver' in window) {
    const observer = new IntersectionObserver(
      (entries) => {
        entries.forEach((entry) => {
          if (!entry.isIntersecting) {
            return;
          }

          observer.disconnect();
          window.requestAnimationFrame(() => {
            window.requestAnimationFrame(start);
          });
        });
      },
      { threshold: 0.25 },
    );

    observer.observe(map);
  } else {
    start();
  }

  let resizeTimer: number | undefined;
  window.addEventListener('resize', () => {
    window.clearTimeout(resizeTimer);
    resizeTimer = window.setTimeout(() => layoutMap(map, false), 160);
  });
}

function boot(): void {
  document.querySelectorAll<HTMLElement>('[data-connection-map]').forEach(initConnectionMap);
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', boot);
} else {
  boot();
}
