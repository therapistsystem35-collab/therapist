// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { registry } from '../../renderer/registry/marketing';
import { renderPageParts } from '../../renderer/render/templates';

/** The Home fixture as the server renders it (two plans, one discounted yearly, waiting list open). */
function mountHome(): void {
  const entry = registry['marketing.home'];
  document.documentElement.lang = 'en';
  document.documentElement.dir = 'ltr';
  document.documentElement.className = '';
  document.body.className = '';
  document.body.innerHTML = renderPageParts(entry, entry.fixture, { locale: 'en', dir: 'ltr' }).body;
}

function stubMedia(reduce: boolean): void {
  vi.stubGlobal('matchMedia', (query: string) => ({ matches: query.includes('reduce') ? reduce : false, addEventListener: () => undefined, removeEventListener: () => undefined }));
}

async function run(reduce = true) {
  stubMedia(reduce);
  vi.resetModules();

  return import('./home');
}

const q = <T extends HTMLElement>(selector: string, root: ParentNode = document): T => root.querySelector(selector) as T;
const qa = <T extends HTMLElement>(selector: string, root: ParentNode = document): T[] => Array.from(root.querySelectorAll<T>(selector));
const card = (id: number) => q(`[data-plan-id="${id}"]`);

interface Reply {
  status: number;
  body: unknown;
}

/** fetch for the three URLs Home calls: the country list, the CSRF token and the waiting-list post (answered with `post`). */
function mockFetch(post: Reply): ReturnType<typeof vi.fn> {
  const fetchMock = vi.fn(async (url: string) => {
    const reply: Reply = url.includes('csrf-token') ? { status: 200, body: { token: 'tok-1' } } : url.includes('phone-countries') ? { status: 200, body: { data: [{ iso: 'LB', name: 'Lebanon', dial: '961', flag: 'x.png' }] } } : post;

    return { ok: reply.status >= 200 && reply.status < 300, status: reply.status, json: async () => reply.body };
  });
  vi.stubGlobal('fetch', fetchMock);

  return fetchMock;
}

const posts = (fetchMock: ReturnType<typeof vi.fn>) => fetchMock.mock.calls.filter(([, init]) => (init as RequestInit | undefined)?.method === 'POST');

async function openModal(): Promise<void> {
  q('[data-waiting-list-open]').click();
  await vi.waitFor(() => expect(q('[data-phone-country-static]').dataset.phoneCountryStaticInitialized).toBe('1'));
}

function fillForm(name: string, local: string): void {
  q<HTMLInputElement>('#waiting-list-full-name').value = name;
  const input = q<HTMLInputElement>('[data-static-local]');
  input.value = local;
  input.dispatchEvent(new Event('input', { bubbles: true }));
}

const submit = () => q<HTMLFormElement>('[data-waiting-list-form]').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));

beforeEach(() => {
  mountHome();
});

afterEach(() => {
  vi.unstubAllGlobals();
  // Hero timers from earlier mounts still fire (2 s fallback); they need a matchMedia.
  stubMedia(true);
  document.body.innerHTML = '';
});

describe('home hero', () => {
  it('draws a smooth cubic per segment through the card points', async () => {
    const { smoothPathThrough } = await run();

    expect(smoothPathThrough([])).toBe('');
    expect(smoothPathThrough([{ x: 1, y: 2 }])).toBe('M 1 2');
    const d = smoothPathThrough([{ x: 100, y: 22 }, { x: 100, y: 40 }, { x: 40, y: 140 }]);
    expect(d.startsWith('M 100 22 C')).toBe(true);
    expect(d.match(/ C /g)).toHaveLength(2);
  });

  it('gates the hero on hero-loading until its image is ready, and reveals it at once under reduced motion', async () => {
    await run(true);

    expect(q('.tl-ph-hero').classList.contains('hero-loading')).toBe(true);
    vi.useFakeTimers();
    await run(true);
    vi.advanceTimersByTime(2100);
    vi.useRealTimers();
    expect(q('.tl-ph-hero').classList.contains('hero-ready')).toBe(true);
    expect(q('.tl-ph-hero').classList.contains('hero-loading')).toBe(false);
  });
});

describe('home scroll reveal', () => {
  it('reveals everything when motion is reduced', async () => {
    await run(true);

    expect(document.documentElement.classList.contains('js-reveal')).toBe(true);
    expect(qa('.tl-reveal').every((el) => el.classList.contains('tl-reveal--in'))).toBe(true);
    expect(qa('[data-reveal]').every((el) => el.classList.contains('is-revealed'))).toBe(true);
  });

  it('reveals an element when the observer sees it, once', async () => {
    let notify = null as ((entries: { isIntersecting: boolean; target: Element }[]) => void) | null;
    const unobserve = vi.fn();
    vi.stubGlobal(
      'IntersectionObserver',
      class {
        constructor(callback: NonNullable<typeof notify>) {
          // The first observer is the reveal's; the marquee makes another later.
          notify = notify ?? callback;
        }
        observe() {}
        unobserve = unobserve;
        disconnect() {}
      },
    );
    await run(false);
    const heading = q('.tl-reveal');
    const cardEl = q('[data-reveal]');

    expect(heading.classList.contains('tl-reveal--in')).toBe(false);
    notify?.([{ isIntersecting: false, target: heading }, { isIntersecting: true, target: cardEl }]);
    expect(cardEl.classList.contains('is-revealed')).toBe(true);
    expect(heading.classList.contains('tl-reveal--in')).toBe(false);
    expect(unobserve).toHaveBeenCalledWith(cardEl);
  });
});

describe('home billing toggle', () => {
  it('swaps price, discount and the unavailable state from the payload', async () => {
    await run(true);

    expect(card(2).textContent).toContain('$39');
    q('[data-billing-months="12"]').click();

    expect(q('[data-billing-months="12"]').getAttribute('aria-pressed')).toBe('true');
    expect(q('[data-billing-months="1"]').getAttribute('aria-pressed')).toBe('false');
    expect(q('[data-pricing-root]', card(2)).textContent).toContain('$31');
    expect(q('.tl-public-plans__price-original', card(2)).textContent).toBe('$35');
    expect(q('[data-discount-root]', card(2)).textContent).toContain('10% off');
    expect(card(1).classList.contains('tl-public-plans__card--unavailable')).toBe(true);
    expect(card(1).textContent).toContain('Not offered');
    expect(card(1).textContent).toContain('This plan is not available for 12 months.');

    q('[data-billing-months="1"]').click();
    expect(card(1).classList.contains('tl-public-plans__card--unavailable')).toBe(false);
    expect(q('[data-discount-root]', card(2)).textContent).toBe('');
  });

  it('crossfades: fades the content out, swaps it on the next frame, then fades back in', async () => {
    const frames: (() => void)[] = [];
    vi.stubGlobal('requestAnimationFrame', (callback: () => void) => frames.push(callback));
    await run(false);
    const root = q('[data-pricing-root]', card(2));

    q('[data-billing-months="12"]').click();
    expect(root.classList.contains('is-fading')).toBe(true);
    expect(root.textContent).toContain('$39');

    frames.splice(0).forEach((frame) => frame());
    expect(root.classList.contains('is-fading')).toBe(false);
    expect(root.textContent).toContain('$31');
  });
});

describe('home waiting-list dialog', () => {
  it('opens on the trigger and closes on Escape, the close button and the backdrop, locking page scroll while open', async () => {
    mockFetch({ status: 200, body: {} });
    await run(true);
    const shell = q('[data-waiting-list-modal-shell]');
    const trigger = q('[data-waiting-list-open]');

    expect(shell.hidden).toBe(true);
    await openModal();
    expect(shell.hidden).toBe(false);
    expect(trigger.getAttribute('aria-expanded')).toBe('true');
    expect(document.documentElement.classList.contains('tl-modal-open')).toBe(true);

    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    expect(shell.hidden).toBe(true);
    expect(document.documentElement.classList.contains('tl-modal-open')).toBe(false);

    trigger.click();
    q('.tl-waiting-list__close').click();
    expect(shell.hidden).toBe(true);

    trigger.click();
    q('.tl-waiting-list__modal-backdrop').click();
    expect(shell.hidden).toBe(true);
  });

  it('keeps Tab inside the dialog: the last control wraps to the first, and Shift+Tab the other way', async () => {
    Object.defineProperty(HTMLElement.prototype, 'offsetParent', { configurable: true, get() { return this.parentNode; } });
    mockFetch({ status: 200, body: {} });
    await run(true);
    await openModal();
    const nodes = qa('a[href], button:not([disabled]), input:not([disabled]), [tabindex]:not([tabindex="-1"])', q('[data-waiting-list-dialog]')).filter((node) => !node.hidden);
    const first = nodes[0];
    const last = nodes[nodes.length - 1];

    last.focus();
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Tab', bubbles: true, cancelable: true }));
    expect(document.activeElement).toBe(first);

    first.focus();
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Tab', shiftKey: true, bubbles: true, cancelable: true }));
    expect(document.activeElement).toBe(last);
    delete (HTMLElement.prototype as unknown as Record<string, unknown>).offsetParent;
  });

  it('validates on the client before posting', async () => {
    const fetchMock = mockFetch({ status: 200, body: { ok: true } });
    await run(true);
    await openModal();

    submit();
    expect(q('[data-waiting-list-error="full_name"]').hidden).toBe(false);
    expect(q('[data-waiting-list-error="full_name"]').textContent).toBe('Enter your full name.');
    expect(q('[data-waiting-list-error="phone"]').textContent).toBe('Enter your phone number.');
    expect(posts(fetchMock)).toHaveLength(0);
  });

  it('shows the server messages under their fields on 422', async () => {
    const fetchMock = mockFetch({ status: 422, body: { errors: { phone: ['This phone number is already on the waiting list.'] } } });
    await run(true);
    await openModal();
    fillForm('Jane Doe', '71234567');
    submit();

    await vi.waitFor(() => expect(q('[data-waiting-list-error="phone"]').textContent).toBe('This phone number is already on the waiting list.'));
    expect(q('[data-waiting-list-error="phone"]').hidden).toBe(false);
    const [, init] = posts(fetchMock)[0];
    expect((init as RequestInit).headers).toMatchObject({ 'X-CSRF-TOKEN': 'tok-1', Accept: 'application/json' });
    expect(((init as RequestInit).body as FormData).get('phone')).toBe('+96171234567');
    expect(q<HTMLButtonElement>('[data-waiting-list-submit]').disabled).toBe(false);
  });

  it('shows the session-expired copy on 419', async () => {
    mockFetch({ status: 419, body: { message: 'CSRF token mismatch.' } });
    await run(true);
    await openModal();
    fillForm('Jane Doe', '71234567');
    submit();

    await vi.waitFor(() => expect(q('[data-waiting-list-feedback]').textContent).toBe('Your form session expired. Please try again.'));
    expect(q('[data-waiting-list-feedback] p').getAttribute('role')).toBe('alert');
  });

  it('closes the dialog and shows the confirmation naming the first name on success', async () => {
    mockFetch({ status: 200, body: { ok: true, message: 'ok' } });
    await run(true);
    await openModal();
    fillForm('Jane Doe', '71234567');
    submit();

    await vi.waitFor(() => expect(q('[data-waiting-list-success-dialog]')).not.toBeNull());
    const dialog = q('[data-waiting-list-success-dialog]');
    expect(q('#tl-waiting-list-success-title', dialog).textContent).toBe("You're on the list, Jane.");
    expect(dialog.hidden).toBe(false);
    expect(q('[data-waiting-list-modal-shell]').hidden).toBe(true);
    expect(document.body.classList.contains('tl-success-modal-open')).toBe(true);
    expect(q<HTMLInputElement>('#waiting-list-full-name').value).toBe('');

    q('.tl-waiting-list-success__ok', dialog).click();
    expect(dialog.classList.contains('is-visible')).toBe(false);
    expect(document.body.classList.contains('tl-success-modal-open')).toBe(false);
  });
});

describe('home feature wheel', () => {
  const tabs = () => qa('[data-feature-tab]');
  const panels = () => qa('[data-feature-panel]');
  const key = (target: HTMLElement, value: string) => target.dispatchEvent(new KeyboardEvent('keydown', { key: value, bubbles: true, cancelable: true }));

  it('starts on the first spoke with the disc upright', async () => {
    await run(true);

    expect(tabs()[0].classList.contains('is-active')).toBe(true);
    expect(tabs()[0].style.transform).toContain('translateX(96px)');
    expect(q('[data-wheel-disc]').style.transform).toBe('rotate(0deg)');
    expect(q('[data-feature-showcase]').getAttribute('data-wheel-ready')).toBe('1');
  });

  it('moves with the arrow, Home and End keys, swapping the panel, hub title and mobile caption', async () => {
    await run(true);
    tabs()[0].focus();

    key(tabs()[0], 'ArrowRight');
    expect(tabs()[1].getAttribute('aria-selected')).toBe('true');
    expect(tabs()[0].getAttribute('aria-selected')).toBe('false');
    expect(panels()[1].hidden).toBe(false);
    expect(panels()[0].hidden).toBe(true);
    expect(q('[data-wheel-hub-title]').textContent).toBe(panels()[1].dataset.featureTitle);
    expect(q('[data-feature-mobile-copy]').textContent).toBe(panels()[1].dataset.featureCopy);

    key(tabs()[1], 'End');
    expect(tabs()[7].classList.contains('is-active')).toBe(true);
    key(tabs()[7], 'ArrowRight');
    expect(tabs()[0].classList.contains('is-active')).toBe(true);
    key(tabs()[0], 'ArrowLeft');
    expect(tabs()[7].classList.contains('is-active')).toBe(true);
    key(tabs()[7], 'Home');
    expect(tabs()[0].classList.contains('is-active')).toBe(true);
  });

  it('turns the disc to the clicked spoke the short way and settles there', async () => {
    await run(true);

    tabs()[1].dispatchEvent(new MouseEvent('pointerdown', { bubbles: true, button: 0 }));
    expect(q('[data-wheel-disc]').style.transform).toBe('rotate(-45deg)');
    expect(tabs()[1].classList.contains('is-active')).toBe(true);

    tabs()[7].dispatchEvent(new MouseEvent('pointerdown', { bubbles: true, button: 0 }));
    expect(q('[data-wheel-disc]').style.transform).toBe('rotate(45deg)');
  });

  it('spins two full turns to a spoke at least two hops on', async () => {
    vi.spyOn(Math, 'random').mockReturnValue(0);
    await run(true);

    q('[data-wheel-spin]').click();
    expect(tabs()[2].classList.contains('is-active')).toBe(true);
    expect(q('[data-wheel-disc]').style.transform).toBe('rotate(630deg)');
    vi.restoreAllMocks();
  });

  it('adds is-animating while it turns, unless motion is reduced', async () => {
    vi.useFakeTimers();
    await run(false);
    tabs()[0].focus();

    key(tabs()[0], 'ArrowRight');
    expect(q('.tl-wheel').classList.contains('is-animating')).toBe(true);
    vi.advanceTimersByTime(760);
    vi.useRealTimers();
    expect(q('.tl-wheel').classList.contains('is-animating')).toBe(false);
  });
});

describe('home testimonials marquee', () => {
  it('starts when the loop distance is known, and pauses while off screen', async () => {
    const frames: (() => void)[] = [];
    vi.stubGlobal('requestAnimationFrame', (callback: () => void) => frames.push(callback));
    let notify: (entries: { isIntersecting: boolean }[]) => void = () => undefined;
    vi.stubGlobal(
      'IntersectionObserver',
      class {
        constructor(callback: typeof notify) {
          notify = callback;
        }
        observe() {}
        unobserve() {}
        disconnect() {}
      },
    );
    const cards = qa('.tl-testimonial-card');
    cards.forEach((cardEl, index) => Object.defineProperty(cardEl, 'offsetLeft', { value: index * 100 }));
    await run(false);
    frames.splice(0).forEach((frame) => frame());
    const root = q('[data-testimonials-carousel]');

    expect(root.classList.contains('is-animated')).toBe(true);
    expect(root.style.getPropertyValue('--tl-testimonials-loop')).toBe('600px');
    expect(root.style.getPropertyValue('--tl-testimonials-duration')).toBe(`${600 / 42}s`);

    notify([{ isIntersecting: false }]);
    expect(root.classList.contains('is-paused')).toBe(true);
    notify([{ isIntersecting: true }]);
    expect(root.classList.contains('is-paused')).toBe(false);
  });
});
