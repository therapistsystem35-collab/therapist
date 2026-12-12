// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, describe, expect, it } from 'vitest';
import { PainMapImage, type PainMapPoint } from './PainMapImage';

let cleanup: (() => void) | null = null;

afterEach(() => {
  cleanup?.();
  cleanup = null;
});

async function mount(variant: 'thumb' | 'full', points: PainMapPoint[] = []): Promise<HTMLElement> {
  (globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }).IS_REACT_ACT_ENVIRONMENT = true;
  const container = document.createElement('div');
  document.body.append(container);
  const root = createRoot(container);
  await act(async () => root.render(<PainMapImage variant={variant} points={points} alt="Pain map body chart" />));
  cleanup = () => {
    root.unmount();
    container.remove();
  };

  return container;
}

describe('pain map body chart', () => {
  it('serves the editor chart through a picture element with avif and webp sources and a png fallback', async () => {
    const root = await mount('full');
    const sources = [...root.querySelectorAll('picture source')];
    const image = root.querySelector('picture img');

    expect(sources.map((source) => [source.getAttribute('type'), source.getAttribute('srcset')])).toEqual([
      ['image/avif', '/Images/pain_image.avif'],
      ['image/webp', '/Images/pain_image.webp'],
    ]);
    expect(image?.getAttribute('src')).toBe('/Images/pain_image.png');
    expect(image?.getAttribute('alt')).toBe('Pain map body chart');
  });

  it('serves the card preview from the thumbnail artwork', async () => {
    const root = await mount('thumb');

    expect(root.querySelector('source[type="image/avif"]')?.getAttribute('srcset')).toBe('/Images/pain_image-thumb.avif');
    expect(root.querySelector('picture img')?.getAttribute('src')).toBe('/Images/pain_image-thumb.webp');
    expect(root.querySelector('picture')?.parentElement?.className).toContain('w-[100px]');
  });

  it('places each marker at its point as a percentage, with its severity, hidden from screen readers', async () => {
    const root = await mount('full', [
      { x: 0.25, y: 0.5, severity: 'severe' },
      { x: 0.1, y: 0.9, severity: 'mild' },
    ]);
    const layer = root.querySelector('[aria-hidden="true"]');
    const markers = [...(layer?.querySelectorAll<HTMLElement>('span') ?? [])];

    expect(layer?.getAttribute('aria-hidden')).toBe('true');
    expect(markers.map((marker) => [
      marker.className.match(/bg-severity-(\w+)-border/)?.[1],
      marker.style.getPropertyValue('--pm-left'),
      marker.style.getPropertyValue('--pm-top'),
    ])).toEqual([
      ['severe', '25%', '50%'],
      ['mild', '10%', '90%'],
    ]);
  });

  it('marks a full chart without onPlace as read-only (no crosshair), and leaves the editor and the thumbnail alone', async () => {
    const readOnly = await mount('full');
    const readOnlyCanvas = readOnly.querySelector('picture')?.parentElement;
    expect(readOnlyCanvas?.classList.contains('cursor-default')).toBe(true);
    expect(readOnlyCanvas?.classList.contains('cursor-crosshair')).toBe(false);
    cleanup?.();

    const thumb = await mount('thumb');
    const thumbCanvas = thumb.querySelector('picture')?.parentElement;
    expect(thumbCanvas?.classList.contains('cursor-default')).toBe(false);
    expect(thumbCanvas?.classList.contains('cursor-crosshair')).toBe(false);
    cleanup?.();

    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    await act(async () => root.render(<PainMapImage variant="full" points={[]} alt="Pain map body chart" onPlace={() => undefined} />));
    cleanup = () => {
      root.unmount();
      container.remove();
    };
    const editorCanvas = container.querySelector('picture')?.parentElement;
    expect(editorCanvas?.classList.contains('cursor-crosshair')).toBe(true);
    expect(editorCanvas?.classList.contains('cursor-default')).toBe(false);
  });

  it('keeps the picture, the image and the marker layer out of hit-testing so clicks land on the editor container', async () => {
    const root = await mount('full', [{ x: 0.5, y: 0.5, severity: 'mild' }]);
    const picture = root.querySelector('picture');
    const image = root.querySelector('picture img');
    const layer = root.querySelector('[aria-hidden="true"]');

    for (const element of [picture, image, layer, layer?.querySelector('span')]) {
      expect(element?.classList.contains('pointer-events-none')).toBe(true);
    }
  });
});
