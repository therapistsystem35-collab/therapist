// @vitest-environment jsdom
import { afterEach, describe, expect, it } from 'vitest';
import { renderPage } from '@/test/renderPage';
import { mockMedia } from '@/test/media';
import { useMediaQuery } from './useMediaQuery';

function Probe() {
  return <p>{useMediaQuery('(min-width: 1024px)') ? 'wide' : 'narrow'}</p>;
}

let restore: () => void = () => undefined;

afterEach(() => restore());

describe('useMediaQuery', () => {
  it('reports whether the query matches', async () => {
    restore = mockMedia(['(min-width: 1024px)']);
    const wide = await renderPage(<Probe />);
    expect(wide.root.textContent).toContain('wide');
    wide.unmount();
    restore();

    restore = mockMedia([]);
    const narrow = await renderPage(<Probe />);
    expect(narrow.root.textContent).toContain('narrow');
  });
});
