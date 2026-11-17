// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { textOf } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { StatusDot } from './StatusDot';

describe('StatusDot', () => {
  it('reads as its text, with a decorative dot', async () => {
    const page = await renderPage(
      <>
        <StatusDot tone="success">Active</StatusDot>
        <StatusDot tone="warning" size="md">On hold</StatusDot>
        <StatusDot>Closed</StatusDot>
      </>,
      { panel: null },
    );

    const dots = Array.from(page.root.querySelectorAll('[data-slot="status-dot"]'));
    expect(dots.map((dot) => textOf(dot))).toEqual(['Active', 'On hold', 'Closed']);
    expect(dots.map((dot) => dot.getAttribute('data-tone'))).toEqual(['success', 'warning', 'neutral']);
    for (const dot of dots) {
      expect(dot.querySelector('[aria-hidden="true"]')?.textContent).toBe('');
    }
  });
});
