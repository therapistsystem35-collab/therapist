// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { renderPage } from '@/test/renderPage';
import { PainChange, PainLevel, painTone } from './PainLevel';

describe('painTone', () => {
  it.each([
    [0, 'mild'],
    [3, 'mild'],
    [4, 'moderate'],
    [6, 'moderate'],
    [7, 'severe'],
    [10, 'severe'],
    [null, null],
  ] as const)('%s is %s', (value, tone) => {
    expect(painTone(value)).toBe(tone);
  });
});

describe('PainLevel', () => {
  it.each([
    [0, 'severity-mild'],
    [3, 'severity-mild'],
    [4, 'severity-moderate'],
    [6, 'severity-moderate'],
    [7, 'severity-severe'],
    [10, 'severity-severe'],
  ])('shows %s as text in the %s pill', async (value, token) => {
    const page = await renderPage(<PainLevel value={value} />, { panel: null });
    const pill = page.root.querySelector('span span, span');

    expect(page.root.textContent).toContain(String(value));
    expect(pill?.className).toContain(token);
  });

  it('shows a muted dash without a pill for null', async () => {
    const page = await renderPage(<PainLevel value={null} />, { panel: null });

    expect(page.root.textContent).toContain('—');
    expect(page.root.innerHTML).not.toContain('severity-');
  });
});

describe('PainChange', () => {
  it('shows both values with the label for screen readers', async () => {
    const page = await renderPage(<PainChange before={8} after={3} label="Pain went from 8 to 3" />, { panel: null });

    expect(page.root.querySelector('.sr-only')?.textContent).toBe('Pain went from 8 to 3');
    expect(page.root.textContent).toContain('8');
    expect(page.root.textContent).toContain('3');
  });
});
