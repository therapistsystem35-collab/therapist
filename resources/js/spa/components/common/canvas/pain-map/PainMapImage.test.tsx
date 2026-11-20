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
    const sources = [...root.querySelectorAll('picture.pcd-pain-map-picture source')];
    const image = root.querySelector('picture img');

    expect(sources.map((source) => [source.getAttribute('type'), source.getAttribute('srcset')])).toEqual([
      ['image/avif', '/Images/pain_image.avif'],
      ['image/webp', '/Images/pain_image.webp'],
    ]);
    expect(image?.getAttribute('src')).toBe('/Images/pain_image.png');
    expect(image?.getAttribute('alt')).toBe('Pain map body chart');
    expect(image?.className).toBe('pcd-pain-map-editor__image');
  });

  it('serves the card preview from the thumbnail artwork', async () => {
    const root = await mount('thumb');

    expect(root.querySelector('source[type="image/avif"]')?.getAttribute('srcset')).toBe('/Images/pain_image-thumb.avif');
    expect(root.querySelector('picture img')?.getAttribute('src')).toBe('/Images/pain_image-thumb.webp');
    expect(root.querySelector('.pcd-pain-map-thumb__canvas')).not.toBeNull();
  });

  it('places each marker at its point as a percentage, with its severity, hidden from screen readers', async () => {
    const root = await mount('full', [
      { x: 0.25, y: 0.5, severity: 'severe' },
      { x: 0.1, y: 0.9, severity: 'mild' },
    ]);
    const layer = root.querySelector('.pcd-pain-map-editor__markers');
    const markers = [...root.querySelectorAll<HTMLElement>('.pcd-pain-map-marker')];

    expect(layer?.getAttribute('aria-hidden')).toBe('true');
    expect(markers.map((marker) => [
      marker.className,
      marker.style.getPropertyValue('--pm-left'),
      marker.style.getPropertyValue('--pm-top'),
    ])).toEqual([
      ['pcd-pain-map-marker pcd-pain-map-marker--severe', '25%', '50%'],
      ['pcd-pain-map-marker pcd-pain-map-marker--mild', '10%', '90%'],
    ]);
  });

  it('marks a full chart without onPlace as read-only (no crosshair), and leaves the editor and the thumbnail alone', async () => {
    const readOnly = await mount('full');
    expect(readOnly.querySelector('.pcd-pain-map-editor__canvas')?.classList.contains('pcd-pain-map-editor__canvas--static')).toBe(true);
    cleanup?.();

    const thumb = await mount('thumb');
    expect(thumb.querySelector('.pcd-pain-map-thumb__canvas')?.className).toBe('pcd-pain-map-thumb__canvas');
    cleanup?.();

    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    await act(async () => root.render(<PainMapImage variant="full" points={[]} alt="Pain map body chart" onPlace={() => undefined} />));
    cleanup = () => {
      root.unmount();
      container.remove();
    };
    expect(container.querySelector('.pcd-pain-map-editor__canvas')?.className).toBe('pcd-pain-map-editor__canvas');
  });
});
