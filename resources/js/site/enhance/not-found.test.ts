// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { registry } from '../../renderer/registry/errors';
import { renderPageParts } from '../../renderer/render/templates';
import { guestNotFoundProps } from '../errors/notFound/schema';

/** The page as the server renders it (errors.404 through renderPageParts), then the enhancement script. */
async function mount(signedIn: boolean): Promise<void> {
  const entry = registry['errors.404'];
  const props = { ...guestNotFoundProps(), isGuest: !signedIn, homeUrl: signedIn ? '/admin-dashboard' : '/' };
  document.body.innerHTML = renderPageParts(entry, props, { locale: 'en', dir: 'ltr' }).body;
  vi.resetModules();
  await import('./not-found');
}

const $ = <T extends Element>(selector: string): T => document.querySelector(selector) as T;

describe('not-found enhancement', () => {
  beforeEach(() => {
    // jsdom has no SVG geometry; the script only needs the two calls to exist.
    Object.defineProperty(SVGSVGElement.prototype, 'createSVGPoint', { configurable: true, value: () => ({ x: 0, y: 0, matrixTransform: () => ({ x: 0, y: 0 }) }) });
    Object.defineProperty(Element.prototype, 'getScreenCTM', { configurable: true, value: () => null });
    vi.useFakeTimers();
  });

  afterEach(() => {
    vi.useRealTimers();
    vi.restoreAllMocks();
    document.body.innerHTML = '';
  });

  it('serves the spine aligned with the game, the stretch and Go back hidden before the script runs', () => {
    const entry = registry['errors.404'];
    document.body.innerHTML = renderPageParts(entry, { ...guestNotFoundProps(), isGuest: false }, { locale: 'en', dir: 'ltr' }).body;

    expect(document.querySelectorAll('[data-nf-vertebra]')).toHaveLength(20);
    expect(document.querySelector('.is-displaced')).toBeNull();
    expect($<HTMLElement>('[data-nf-game-panel]').hidden).toBe(true);
    expect($<HTMLElement>('[data-nf-stretch]').hidden).toBe(true);
    expect($<HTMLElement>('[data-nf-back]').hidden).toBe(true);
  });

  it('lifts the configured number of bones into the tray and shuffles them again on demand', async () => {
    await mount(false);

    expect(document.querySelectorAll('.is-displaced')).toHaveLength(6);
    expect($<HTMLElement>('[data-nf-game-panel]').hidden).toBe(false);
    expect($('[data-nf-game-progress]').textContent).toBe('0 of 6 in place');
    expect($('[data-nf-game-count]').textContent).toBe('6');

    $<HTMLButtonElement>('[data-nf-game-reset]').click();

    expect(document.querySelectorAll('.is-displaced')).toHaveLength(6);
    expect($('[data-nf-live]').textContent).toBe('Shuffled. 6 loose bones are back in the tray.');
  });

  it('shows Go back only when there is somewhere to go back to', async () => {
    await mount(true);
    expect($<HTMLElement>('[data-nf-back]').hidden).toBe(true);

    vi.spyOn(document, 'referrer', 'get').mockReturnValue(`${window.location.origin}/somewhere`);
    await mount(true);
    expect($<HTMLElement>('[data-nf-back]').hidden).toBe(false);

    const back = vi.spyOn(window.history, 'back').mockImplementation(() => undefined);
    $<HTMLButtonElement>('[data-nf-back]').click();
    expect(back).toHaveBeenCalledOnce();
  });

  it('runs the neck stretch: counts down, steps through the four poses and finishes', async () => {
    await mount(false);

    expect($<HTMLElement>('[data-nf-stretch]').hidden).toBe(false);
    expect($('[data-nf-stretch-label]').textContent).toBe('Try a 20 second neck stretch');

    $<HTMLButtonElement>('[data-nf-stretch-toggle]').click();

    expect($<HTMLElement>('#nf-stretch-panel').hidden).toBe(false);
    expect($('[data-nf-stretch-label]').textContent).toBe('Close stretch');
    expect($('[data-nf-figure]').getAttribute('data-step')).toBe('tilt-right');
    expect($('[data-nf-count]').textContent).toBe('20');

    vi.advanceTimersByTime(5250);
    expect($('[data-nf-figure]').getAttribute('data-step')).toBe('tilt-left');
    expect($('[data-nf-count]').textContent).toBe('15');

    vi.advanceTimersByTime(10000);
    expect($('[data-nf-figure]').getAttribute('data-step')).toBe('roll');

    vi.advanceTimersByTime(5000);
    expect($<HTMLElement>('[data-nf-done]').hidden).toBe(false);
    expect($<HTMLElement>('[data-nf-restart]').hidden).toBe(false);
    expect($('[data-nf-live]').textContent).toBe('Stretch complete. Nice work.');

    $<HTMLButtonElement>('[data-nf-restart]').click();
    expect($<HTMLElement>('[data-nf-done]').hidden).toBe(true);
    expect($('[data-nf-count]').textContent).toBe('20');
  });
});
