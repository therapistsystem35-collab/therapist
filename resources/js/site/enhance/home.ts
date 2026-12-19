/*
 * Site enhancement: home (vanilla TypeScript, no React). A near-verbatim port of production's public/js/public-home.js against
 * the same data-* hooks and state classes (hero-ready, is-revealed, tl-reveal--in, is-animating, is-active, is-open ...), with the
 * same durations, easings and triggers. The strings come from the `tl-i18n` JSON script (production's window.TL_I18N keys) and
 * the prices from `tl-plans-payload`.
 */

const EASTERN_ARABIC_DIGITS = '٠١٢٣٤٥٦٧٨٩';

const reducedMotion = (): boolean => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

function tlConvertDigits(value: string | number): string {
  if (document.documentElement.dir !== 'rtl') {
    return String(value);
  }

  return String(value).replace(/[0-9]/g, (digit) => EASTERN_ARABIC_DIGITS[digit.charCodeAt(0) - 48]);
}

let i18nStrings: Record<string, string> | null = null;

/** The `tl-i18n` JSON script, read once. */
function i18n(): Record<string, string> {
  if (i18nStrings === null) {
    try {
      i18nStrings = JSON.parse(document.getElementById('tl-i18n')?.textContent ?? '{}') as Record<string, string>;
    } catch {
      i18nStrings = {};
    }
  }

  return i18nStrings;
}

function escapeHtml(value: unknown): string {
  return String(value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

/* ==========================================================
   1. HERO STAGGERED REVEAL
   Adds .hero-ready after hero assets load (2 s fallback), then
   builds ONE SVG path through live card positions and traces it.
   ========================================================== */
const HERO_ASSET_FALLBACK_MS = 2000;

function whenHeroImageReady(img: HTMLImageElement | null): Promise<void> {
  return new Promise((resolve) => {
    if (img === null) {
      resolve();

      return;
    }

    const finish = (): void => {
      if (typeof img.decode === 'function') {
        img.decode().then(() => resolve(), () => resolve());

        return;
      }

      resolve();
    };

    if (img.complete && img.naturalWidth > 0) {
      finish();

      return;
    }

    img.addEventListener('load', finish, { once: true });
    img.addEventListener('error', finish, { once: true });
  });
}

function waitForHeroAssets(hero: HTMLElement): Promise<unknown> {
  const images: HTMLImageElement[] = [];
  const bg = hero.querySelector<HTMLImageElement>('.tl-ph-hero__bg');

  if (bg !== null) {
    images.push(bg);
  }

  hero.querySelectorAll<HTMLImageElement>('.tl-ph-hero__brand-icon').forEach((img) => images.push(img));

  return images.length === 0 ? Promise.resolve() : Promise.all(images.map(whenHeroImageReady));
}

interface Point {
  x: number;
  y: number;
}

const roundCoord = (value: number): number => Math.round(value * 10) / 10;

/** A Catmull-Rom curve through the points, as cubic Beziers. */
export function smoothPathThrough(points: Point[]): string {
  if (points.length === 0) {
    return '';
  }

  if (points.length === 1) {
    return `M ${roundCoord(points[0].x)} ${roundCoord(points[0].y)}`;
  }

  let d = `M ${roundCoord(points[0].x)} ${roundCoord(points[0].y)}`;

  for (let i = 0; i < points.length - 1; i += 1) {
    const p0 = points[i === 0 ? 0 : i - 1];
    const p1 = points[i];
    const p2 = points[i + 1];
    const p3 = points[i + 2] ?? p2;
    const cp1x = p1.x + (p2.x - p0.x) / 6;
    const cp1y = p1.y + (p2.y - p0.y) / 6;
    const cp2x = p2.x - (p3.x - p1.x) / 6;
    const cp2y = p2.y - (p3.y - p1.y) / 6;

    d += ` C ${roundCoord(cp1x)} ${roundCoord(cp1y)}, ${roundCoord(cp2x)} ${roundCoord(cp2y)}, ${roundCoord(p2.x)} ${roundCoord(p2.y)}`;
  }

  return d;
}

function collectHeroThreadPoints(cards: NodeListOf<HTMLElement>): Point[] {
  const isDesktop = window.matchMedia('(min-width: 961px)').matches;
  const points: Point[] = [];

  cards.forEach((card) => {
    // offset* ignores CSS translate/scale used by the entrance animation.
    const y = card.offsetTop + card.offsetHeight / 2;
    const x = isDesktop ? card.offsetLeft : card.offsetLeft + card.offsetWidth;

    points.push({ x, y });
  });

  if (points.length === 0) {
    return points;
  }

  // Lead-in from above the first card so the stroke starts at the top.
  points.unshift({ x: points[0].x, y: Math.max(4, points[0].y - Math.min(36, points[0].y * 0.45)) });

  return points;
}

function layoutHeroThread(hero: HTMLElement): SVGPathElement | null {
  const visual = hero.querySelector<HTMLElement>('.tl-ph-hero__visual');
  const svg = hero.querySelector<SVGSVGElement>('.tl-ph-hero__thread');
  const path = hero.querySelector<SVGPathElement>('.tl-ph-hero__thread-path');
  const cards = hero.querySelectorAll<HTMLElement>('.tl-ph-hero__fcard');

  if (visual === null || svg === null || path === null || cards.length === 0) {
    return null;
  }

  const width = Math.max(1, visual.clientWidth);
  const height = Math.max(1, visual.clientHeight);

  svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
  svg.setAttribute('width', String(width));
  svg.setAttribute('height', String(height));

  const d = smoothPathThrough(collectHeroThreadPoints(cards));

  if (d === '') {
    return null;
  }

  path.setAttribute('d', d);

  return path;
}

function showHeroThread(path: SVGPathElement | null): void {
  if (path === null) {
    return;
  }

  path.style.transition = 'none';
  path.style.strokeDasharray = 'none';
  path.style.strokeDashoffset = '0';
}

function drawHeroThread(path: SVGPathElement | null, durationMs: number): void {
  if (path === null || typeof path.getTotalLength !== 'function') {
    return;
  }

  let length = 0;

  try {
    length = path.getTotalLength();
  } catch {
    showHeroThread(path);

    return;
  }

  if (!(length > 0)) {
    showHeroThread(path);

    return;
  }

  path.style.transition = 'none';
  path.style.strokeDasharray = String(length);
  path.style.strokeDashoffset = String(length);
  // Force paint of the hidden stroke before animating.
  path.getBoundingClientRect();

  requestAnimationFrame(() => {
    path.style.transition = `stroke-dashoffset ${durationMs / 1000}s linear`;
    path.style.strokeDashoffset = '0';
  });
}

function startHeroThread(hero: HTMLElement): void {
  const chainStartMs = 900;
  const walkDurMs = 2800;

  window.setTimeout(() => {
    const path = layoutHeroThread(hero);
    hero.classList.add('hero-chain-walking');

    if (reducedMotion()) {
      showHeroThread(path);

      return;
    }

    drawHeroThread(path, walkDurMs);
  }, chainStartMs);
}

function markHeroReady(hero: HTMLElement): void {
  if (hero.classList.contains('hero-ready')) {
    return;
  }

  hero.classList.remove('hero-loading');

  if (reducedMotion()) {
    hero.classList.add('hero-ready');
    hero.classList.add('hero-chain-walking');
    showHeroThread(layoutHeroThread(hero));

    return;
  }

  requestAnimationFrame(() => {
    requestAnimationFrame(() => {
      hero.classList.add('hero-ready');
      startHeroThread(hero);
    });
  });
}

function initHeroReveal(): void {
  const hero = document.querySelector<HTMLElement>('.tl-ph-hero');

  if (hero === null) {
    return;
  }

  hero.classList.add('hero-loading');

  const fallbackTimer = window.setTimeout(() => markHeroReady(hero), HERO_ASSET_FALLBACK_MS);

  void waitForHeroAssets(hero).then(() => {
    window.clearTimeout(fallbackTimer);
    markHeroReady(hero);
  });

  let resizeTimer = 0;
  window.addEventListener('resize', () => {
    window.clearTimeout(resizeTimer);
    resizeTimer = window.setTimeout(() => {
      if (!hero.classList.contains('hero-chain-walking')) {
        return;
      }

      showHeroThread(layoutHeroThread(hero));
    }, 160);
  });
}

/* ==========================================================
   2. SCROLL REVEAL
   Two patterns, one shared observer:
     .tl-reveal   adds .tl-reveal--in  (section headings)
     [data-reveal] adds .is-revealed   (staggered cards, gated on .js-ready)
   Each element is unobserved after its first reveal.
   ========================================================== */
function initReveal(): void {
  // .js-reveal gates the hidden state for .tl-reveal elements; [data-reveal] is gated on .js-ready (the inline head script).
  document.documentElement.classList.add('js-reveal');

  const revealEls = document.querySelectorAll<HTMLElement>('.tl-reveal');
  const dataRevealEls = document.querySelectorAll<HTMLElement>('[data-reveal]');

  // Reduced motion, or no IntersectionObserver: reveal everything at once.
  if (reducedMotion() || !('IntersectionObserver' in window)) {
    revealEls.forEach((el) => el.classList.add('tl-reveal--in'));
    dataRevealEls.forEach((el) => el.classList.add('is-revealed'));

    return;
  }

  // The threshold is a little above the hero's so cards reveal before they are fully visible; the rootMargin trims
  // the bottom of the trigger zone so deeply scrolled content does not fire early.
  const observer = new IntersectionObserver(
    (entries) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting) {
          return;
        }

        entry.target.classList.add(entry.target.hasAttribute('data-reveal') ? 'is-revealed' : 'tl-reveal--in');
        observer.unobserve(entry.target);
      });
    },
    { threshold: 0.15, rootMargin: '0px 0px -40px 0px' },
  );

  revealEls.forEach((el) => observer.observe(el));
  dataRevealEls.forEach((el) => observer.observe(el));
}

/* ==========================================================
   3. BILLING PERIOD TOGGLE
   Reads #tl-plans-payload and re-renders each card's price and
   discount when a period button is clicked.
   ========================================================== */
interface PlanPeriod {
  available: boolean;
  has_discount: boolean;
  base_display_label: string;
  discounted_display_label: string;
  supporting_price_label: string;
  discount: { label: string; expiry_label: string } | null;
}

interface Plan {
  id: number;
  contact_only: boolean;
  periods: Record<string, PlanPeriod>;
}

function initBillingToggle(): void {
  const root = document.getElementById('tl-public-plans');
  const payloadEl = document.getElementById('tl-plans-payload');

  // No root: the plans section was not rendered (no active plans).
  if (root === null || payloadEl === null) {
    return;
  }

  let plans: Plan[];

  try {
    plans = ((JSON.parse(payloadEl.textContent ?? '{}') as { plans?: Plan[] }).plans) ?? [];
  } catch {
    return;
  }

  let selectedMonths = 1;
  const strings = i18n();

  function periodLabel(months: number): string {
    if (months === 1) {
      return strings.billingOneMonth || '1 month';
    }

    const monthsTemplate = strings.billingMonths || 'months';

    if (monthsTemplate.indexOf(':n') !== -1) {
      return monthsTemplate.replace(':n', tlConvertDigits(months));
    }

    return `${tlConvertDigits(months)} ${monthsTemplate}`;
  }

  function renderPricing(plan: Plan, period: PlanPeriod | null): string {
    if (plan.contact_only) {
      return `<p class="tl-public-plans__contact-price"><strong>${escapeHtml(strings.contactUs || 'Contact us')}</strong></p>`;
    }

    if (period === null || !period.available) {
      const unavailableCopy = (strings.planNotAvailable || 'This plan is not available for :period.').replace(':period', periodLabel(selectedMonths));

      return (
        '<div class="tl-public-plans__pricing-unavailable">'
        + `<p class="tl-public-plans__pricing-unavailable-title">${escapeHtml(strings.notOffered || 'Not offered')}</p>`
        + `<p class="tl-public-plans__pricing-unavailable-copy">${escapeHtml(unavailableCopy)}</p>`
        + '</div>'
      );
    }

    let html = '<p class="tl-public-plans__price">';

    if (period.has_discount) {
      html += `<span class="tl-public-plans__price-original">${escapeHtml(period.base_display_label)}</span>`
        + `<span class="tl-public-plans__price-amount">${escapeHtml(period.discounted_display_label)}</span>`;
    } else {
      html += `<span class="tl-public-plans__price-amount">${escapeHtml(period.base_display_label)}</span>`;
    }

    html += `<span class="tl-public-plans__price-qualifier">${escapeHtml(strings.pricePerMonth || '/ month')}</span>`;

    if (period.supporting_price_label) {
      html += `<span class="tl-public-plans__price-supporting">${escapeHtml(period.supporting_price_label)}</span>`;
    }

    return `${html}</p>`;
  }

  function renderDiscount(period: PlanPeriod | null): string {
    if (period === null || !period.available || !period.has_discount || period.discount === null) {
      return '';
    }

    return (
      `<div class="tl-public-plans__discount-badge" aria-label="${escapeHtml(strings.activeDiscount || 'Active discount')}">`
      + '<svg class="tl-public-plans__discount-icon tl-icon" aria-hidden="true"><use href="#tl-icon-tag"></use></svg>'
      + '<div class="tl-public-plans__discount-copy">'
      + `<span class="tl-public-plans__discount-label">${escapeHtml(period.discount.label)}</span>`
      + `<span class="tl-public-plans__discount-expiry">${escapeHtml(period.discount.expiry_label)}</span>`
      + '</div></div>'
    );
  }

  // Fade the root out, swap its content, fade it back in. One rAF lets the browser paint the opacity:0 state before the swap,
  // so the incoming text fades in cleanly. Under reduced motion the content is replaced at once.
  function fadeUpdate(el: Element | null, html: string): void {
    if (el === null) {
      return;
    }

    if (reducedMotion()) {
      el.innerHTML = html;

      return;
    }

    el.classList.add('is-fading');

    requestAnimationFrame(() => {
      el.innerHTML = html;
      // Force a reflow so the browser acknowledges opacity:0 before the class goes.
      void (el as HTMLElement).offsetWidth;
      el.classList.remove('is-fading');
    });
  }

  function updateCards(): void {
    root?.querySelectorAll<HTMLElement>('[data-plan-id]').forEach((card) => {
      const id = parseInt(card.getAttribute('data-plan-id') ?? '', 10);
      const plan = plans.find((candidate) => candidate.id === id);

      if (plan === undefined) {
        return;
      }

      const period = plan.periods[String(selectedMonths)] ?? null;

      fadeUpdate(card.querySelector('[data-pricing-root]'), renderPricing(plan, period));
      fadeUpdate(card.querySelector('[data-discount-root]'), renderDiscount(period));

      card.classList.toggle('tl-public-plans__card--unavailable', period !== null && !period.available && !plan.contact_only);
    });
  }

  function updateToggleButtons(): void {
    root?.querySelectorAll<HTMLElement>('[data-billing-months]').forEach((btn) => {
      const isActive = parseInt(btn.getAttribute('data-billing-months') ?? '', 10) === selectedMonths;

      btn.classList.toggle('tl-public-plans__billing-toggle-btn--active', isActive);
      btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
    });
  }

  root.addEventListener('click', (event) => {
    const btn = (event.target as Element).closest<HTMLElement>('[data-billing-months]');

    if (btn === null) {
      return;
    }

    const months = parseInt(btn.getAttribute('data-billing-months') ?? '', 10);

    if (months === selectedMonths) {
      return;
    }

    selectedMonths = months;
    updateToggleButtons();
    updateCards();
  });

  // The server renders month 1 as active; confirm the script agrees.
  updateToggleButtons();
}

/* ==========================================================
   4. TESTIMONIALS MARQUEE
   Adds .is-animated when motion is allowed. Pauses with
   .is-paused while the carousel is off screen (hover and focus
   pause are CSS only).
   ========================================================== */
function initTestimonialsCarousel(): void {
  const root = document.querySelector<HTMLElement>('[data-testimonials-carousel]');
  const track = root?.querySelector<HTMLElement>('.tl-testimonials__track') ?? null;

  if (root === null || track === null || reducedMotion()) {
    return;
  }

  function syncLoop(): void {
    const list = Array.from(track?.querySelectorAll<HTMLElement>('.tl-testimonial-card') ?? []);
    const half = list.length / 2;

    if (half < 1 || list[0] === undefined || list[half] === undefined) {
      return;
    }

    const loop = Math.abs(list[half].offsetLeft - list[0].offsetLeft);

    if (loop <= 0) {
      return;
    }

    root?.style.setProperty('--tl-testimonials-loop', `${loop}px`);
    root?.style.setProperty('--tl-testimonials-duration', `${loop / 42}s`);
    root?.classList.add('is-animated');
  }

  const scheduleSync = (): void => {
    window.requestAnimationFrame(syncLoop);
  };

  scheduleSync();

  if (typeof ResizeObserver !== 'undefined') {
    new ResizeObserver(scheduleSync).observe(track);
  } else {
    window.addEventListener('resize', scheduleSync);
  }

  if (document.fonts && typeof document.fonts.ready === 'object' && document.fonts.ready.then) {
    document.fonts.ready.then(scheduleSync).catch(() => undefined);
  }

  if (!('IntersectionObserver' in window)) {
    return;
  }

  new IntersectionObserver(
    (entries) => {
      entries.forEach((entry) => root.classList.toggle('is-paused', !entry.isIntersecting));
    },
    { threshold: 0.05 },
  ).observe(root);
}

/* ==========================================================
   5a. FEATURE PREVIEW IMAGES: skeleton until fully loaded
   ========================================================== */
function initFeatureImageSkeletons(): void {
  document.querySelectorAll<HTMLElement>('[data-feature-media]').forEach((media) => {
    const img = media.querySelector<HTMLImageElement>('[data-feature-image]');

    const markReady = (): void => {
      media.classList.remove('is-loading');
      media.classList.add('is-ready');
    };

    if (img === null) {
      markReady();

      return;
    }

    const finish = (): void => {
      if (typeof img.decode === 'function') {
        img.decode().then(markReady, markReady);

        return;
      }

      markReady();
    };

    if (img.complete && img.naturalWidth > 0) {
      finish();

      return;
    }

    img.addEventListener('load', finish, { once: true });
    img.addEventListener('error', markReady, { once: true });
  });
}

/* ==========================================================
   5. FEATURE WHEEL SPINNER
   Decorative disc + spokes positioned in JS (siblings of the
   disc). Click / drag / Spin updates rotation + right preview.
   ========================================================== */
interface ActiveOptions {
  animate?: boolean;
  spins?: number;
  spinsDir?: number;
}

function initFeatureShowcase(): void {
  initFeatureImageSkeletons();

  const root = document.querySelector<HTMLElement>('[data-feature-showcase]');

  if (root === null) {
    return;
  }

  const wheel = root.querySelector<HTMLElement>('.tl-wheel');
  const viewport = root.querySelector<HTMLElement>('[data-wheel-viewport]');
  const disc = root.querySelector<HTMLElement>('[data-wheel-disc]');
  const hubTitle = root.querySelector<HTMLElement>('[data-wheel-hub-title]');
  const spinBtn = root.querySelector<HTMLElement>('[data-wheel-spin]');
  const mobileTitle = root.querySelector<HTMLElement>('[data-feature-mobile-title]');
  const mobileCopy = root.querySelector<HTMLElement>('[data-feature-mobile-copy]');
  const tabs = Array.from(root.querySelectorAll<HTMLElement>('[data-feature-tab]'));
  const panels = Array.from(root.querySelectorAll<HTMLElement>('[data-feature-panel]'));

  if (wheel === null || viewport === null || disc === null || tabs.length === 0 || tabs.length !== panels.length) {
    return;
  }

  const count = tabs.length;
  const step = 360 / count;
  let activeIndex = 0;
  let rotation = 0;
  let radiusPx = 0;
  const prefersReduced = reducedMotion();

  let dragging = false;
  let dragMoved = false;
  let lastAngle = 0;
  let lastTime = 0;
  let velocity = 0;
  let inertiaRaf: number | null = null;
  let animTimer: number | null = null;

  const normalize = (deg: number): number => {
    const value = deg % 360;

    return value < 0 ? value + 360 : value;
  };

  const shortestDelta = (from: number, to: number): number => {
    let delta = normalize(to - from);

    if (delta > 180) {
      delta -= 360;
    }

    return delta;
  };

  const rotationForIndex = (index: number): number => -index * step;

  const nearestIndex = (rot: number): number => {
    const raw = Math.round(-rot / step);

    return ((raw % count) + count) % count;
  };

  const measureRadius = (): void => {
    radiusPx = Math.max(96, (viewport.clientWidth) * 0.335);
  };

  function paint(rot: number): void {
    rotation = rot;
    (disc as HTMLElement).style.transform = `rotate(${rotation}deg)`;

    tabs.forEach((tab, i) => {
      const angle = i * step + rotation;
      tab.style.transform = `translate(-50%, -50%) rotate(${angle}deg) translateX(${radiusPx}px) rotate(${-angle}deg)`;
    });
  }

  function setAnimating(on: boolean): void {
    wheel?.classList.toggle('is-animating', on && !prefersReduced);

    if (animTimer !== null) {
      window.clearTimeout(animTimer);
      animTimer = null;
    }

    if (on && !prefersReduced) {
      animTimer = window.setTimeout(() => {
        wheel?.classList.remove('is-animating');
        animTimer = null;
      }, 750);
    }
  }

  function setActive(index: number, options: ActiveOptions = {}): void {
    activeIndex = ((index % count) + count) % count;

    let target = rotationForIndex(activeIndex);

    if (options.spins) {
      target = rotation + shortestDelta(rotation, target) + options.spins * 360 * (options.spinsDir ?? 1);
    } else if (options.animate !== false) {
      target = rotation + shortestDelta(rotation, target);
    }

    setAnimating(options.animate !== false && !prefersReduced);
    paint(target);

    tabs.forEach((tab, i) => {
      const selected = i === activeIndex;

      tab.classList.toggle('is-active', selected);
      tab.setAttribute('aria-selected', selected ? 'true' : 'false');
    });

    panels.forEach((panel, i) => {
      const selected = i === activeIndex;

      panel.classList.toggle('is-active', selected);

      if (selected) {
        panel.removeAttribute('hidden');
      } else {
        panel.setAttribute('hidden', '');
      }
    });

    const active = panels[activeIndex];

    if (hubTitle !== null) {
      hubTitle.textContent = active.getAttribute('data-feature-title') || '';
    }

    if (mobileTitle !== null) {
      mobileTitle.textContent = active.getAttribute('data-feature-title') || '';
    }

    if (mobileCopy !== null) {
      mobileCopy.textContent = active.getAttribute('data-feature-copy') || '';
    }
  }

  function pointerAngle(event: PointerEvent): number {
    const rect = viewport?.getBoundingClientRect() ?? new DOMRect();
    const cx = rect.left + rect.width / 2;
    const cy = rect.top + rect.height / 2;

    return Math.atan2(event.clientY - cy, event.clientX - cx) * (180 / Math.PI);
  }

  function stopInertia(): void {
    if (inertiaRaf !== null) {
      window.cancelAnimationFrame(inertiaRaf);
      inertiaRaf = null;
    }
  }

  function settleToNearest(): void {
    setActive(nearestIndex(rotation), { animate: true });
  }

  function runInertia(): void {
    stopInertia();

    if (prefersReduced || Math.abs(velocity) < 0.08) {
      settleToNearest();

      return;
    }

    const frame = (): void => {
      velocity *= 0.95;
      setAnimating(false);
      paint(rotation + velocity);

      if (Math.abs(velocity) < 0.08) {
        settleToNearest();

        return;
      }

      inertiaRaf = window.requestAnimationFrame(frame);
    };

    inertiaRaf = window.requestAnimationFrame(frame);
  }

  function onPointerDown(event: PointerEvent): void {
    if (event.button !== 0) {
      return;
    }

    const target = event.target as Element;
    const tab = target.closest<HTMLElement>('[data-feature-tab]');

    if (tab !== null && viewport?.contains(tab)) {
      const index = parseInt(tab.getAttribute('data-feature-index') ?? '', 10);

      if (!Number.isNaN(index)) {
        stopInertia();
        setActive(index, { animate: true });
      }

      event.preventDefault();

      return;
    }

    if (target.closest('[data-wheel-spin]') !== null) {
      return;
    }

    stopInertia();
    dragging = true;
    dragMoved = false;
    velocity = 0;
    lastAngle = pointerAngle(event);
    lastTime = performance.now();
    setAnimating(false);

    try {
      viewport?.setPointerCapture(event.pointerId);
    } catch {
      /* ignore */
    }

    event.preventDefault();
  }

  function onPointerMove(event: PointerEvent): void {
    if (!dragging) {
      return;
    }

    const angle = pointerAngle(event);
    const delta = shortestDelta(lastAngle, angle);
    const now = performance.now();
    const dt = Math.max(16, now - lastTime);

    if (Math.abs(delta) > 0.35) {
      dragMoved = true;
    }

    paint(rotation + delta);
    velocity = delta / (dt / 16);
    lastAngle = angle;
    lastTime = now;
  }

  function onPointerUp(): void {
    if (!dragging) {
      return;
    }

    dragging = false;

    if (dragMoved) {
      runInertia();
    } else {
      settleToNearest();
    }
  }

  spinBtn?.addEventListener('click', (event) => {
    event.preventDefault();
    event.stopPropagation();
    stopInertia();

    const hops = 2 + Math.floor(Math.random() * (count - 1));

    setActive(activeIndex + hops, { animate: true, spins: 2, spinsDir: 1 });
  });

  viewport.addEventListener('pointerdown', onPointerDown);
  window.addEventListener('pointermove', onPointerMove);
  window.addEventListener('pointerup', onPointerUp);
  window.addEventListener('pointercancel', onPointerUp);

  root.addEventListener('keydown', (event) => {
    if (!root.contains(document.activeElement)) {
      return;
    }

    let handled = true;

    if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
      stopInertia();
      setActive(activeIndex + 1);
    } else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
      stopInertia();
      setActive(activeIndex - 1);
    } else if (event.key === 'Home') {
      stopInertia();
      setActive(0);
    } else if (event.key === 'End') {
      stopInertia();
      setActive(count - 1);
    } else {
      handled = false;
    }

    if (handled) {
      event.preventDefault();
    }
  });

  measureRadius();
  paint(0);
  setActive(0, { animate: false });
  root.setAttribute('data-wheel-ready', '1');

  window.addEventListener('resize', () => {
    measureRadius();
    paint(rotation);
  });
}

/* ==========================================================
   INIT on DOMContentLoaded
   ========================================================== */
/** The clinic drawing is its own chunk, fetched once the page has settled (it starts and pauses itself by visibility). */
function initClinicScene(): void {
  const root = document.querySelector<HTMLElement>('[data-clinic-scene]');

  if (root === null) {
    return;
  }

  const load = (): void => {
    void import('./clinic/scene').then((m) => m.initClinicScene(root));
  };

  window.setTimeout(load, 2500);
}

function init(): void {
  initHeroReveal();
  initReveal();
  initBillingToggle();
  initTestimonialsCarousel();
  initFeatureShowcase();
  initClinicScene();
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init);
} else {
  init();
}
