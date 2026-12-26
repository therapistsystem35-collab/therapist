// @vitest-environment jsdom
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { HoverPlayCover } from './HoverPlayCover';

describe('HoverPlayCover', () => {
  let root: Root;
  let host: HTMLDivElement;

  beforeEach(() => {
    (globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }).IS_REACT_ACT_ENVIRONMENT = true;
    window.matchMedia = (query: string) =>
      ({
        matches: false,
        media: query,
        onchange: null,
        addEventListener() {},
        removeEventListener() {},
        addListener() {},
        removeListener() {},
        dispatchEvent: () => false,
      }) as MediaQueryList;
  });

  afterEach(() => {
    act(() => root.unmount());
    host.remove();
    vi.restoreAllMocks();
  });

  function mount(src = 'https://cdn.example/cover.webp') {
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
    act(() => {
      root.render(<HoverPlayCover src={src} />);
    });
    return host;
  }

  it('keeps the cover src after freezing the first frame onto a canvas', async () => {
    const drawImage = vi.fn();
    vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue({ drawImage } as unknown as CanvasRenderingContext2D);

    const node = mount();
    const img = node.querySelector('img') as HTMLImageElement;
    expect(img.getAttribute('src')).toBe('https://cdn.example/cover.webp');
    expect(img.getAttribute('loading')).toBe('lazy');

    Object.defineProperty(img, 'naturalWidth', { configurable: true, get: () => 80 });
    Object.defineProperty(img, 'naturalHeight', { configurable: true, get: () => 60 });

    await act(async () => {
      img.dispatchEvent(new Event('load'));
    });

    expect(drawImage).toHaveBeenCalled();
    expect(img.getAttribute('src')).toBe('https://cdn.example/cover.webp');
    expect(img.className).toContain('hidden');
    expect(node.querySelector('canvas')?.className).not.toContain('hidden');
  });

  it('shows the live image on pointer enter without changing src', async () => {
    const drawImage = vi.fn();
    vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue({ drawImage } as unknown as CanvasRenderingContext2D);

    const node = mount('https://cdn.example/move.webp');
    const img = node.querySelector('img') as HTMLImageElement;
    Object.defineProperty(img, 'naturalWidth', { configurable: true, get: () => 40 });
    Object.defineProperty(img, 'naturalHeight', { configurable: true, get: () => 40 });
    await act(async () => {
      img.dispatchEvent(new Event('load'));
    });

    const shell = node.firstElementChild as HTMLElement;
    await act(async () => {
      shell.dispatchEvent(new PointerEvent('pointerover', { bubbles: true }));
    });
    expect(img.getAttribute('src')).toBe('https://cdn.example/move.webp');
    expect(img.className).not.toContain('hidden');

    await act(async () => {
      shell.dispatchEvent(new PointerEvent('pointerout', { bubbles: true }));
    });
    expect(img.getAttribute('src')).toBe('https://cdn.example/move.webp');
    expect(img.className).toContain('hidden');
  });
});
