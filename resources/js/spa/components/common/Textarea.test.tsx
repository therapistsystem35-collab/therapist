// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { renderPage } from '@/test/renderPage';
import { Textarea } from './Textarea';

describe('Textarea', () => {
  it('draws 3 rows by default and takes 5 rows when asked', async () => {
    const page = await renderPage(
      <>
        <Textarea id="ta-default" aria-label="Default" />
        <Textarea id="ta-five" rows={5} aria-label="Five" />
      </>,
      { panel: null },
    );

    expect(page.root.querySelector('#ta-default')?.getAttribute('rows')).toBe('3');
    expect(page.root.querySelector('#ta-five')?.getAttribute('rows')).toBe('5');
  });
});
