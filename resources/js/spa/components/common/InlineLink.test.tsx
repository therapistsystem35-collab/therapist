// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { byRole } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { InlineLink } from './InlineLink';

describe('InlineLink', () => {
  it('stays a plain underlined link with no tooltip by default', async () => {
    const page = await renderPage(<InlineLink href="https://example.test">Site</InlineLink>, { panel: null });
    const link = byRole(page.root, 'link', 'Site');

    expect(link?.getAttribute('href')).toBe('https://example.test');
    expect(link?.hasAttribute('title')).toBe(false);
    expect(link?.className).toBe('text-primary underline-offset-2 hover:underline');
  });

  it('shows the whole text as a tooltip when truncated, or the title it is given', async () => {
    const page = await renderPage(
      <>
        <InlineLink variant="info" truncate href="mailto:maya.saab@example.test">maya.saab@example.test</InlineLink>
        <InlineLink variant="info" href="tel:+96181995000" title="Call">+961 81 995 000</InlineLink>
      </>,
      { panel: null },
    );

    expect(byRole(page.root, 'link', 'maya.saab@example.test')?.getAttribute('title')).toBe('maya.saab@example.test');
    expect(byRole(page.root, 'link', '+961 81 995 000')?.getAttribute('title')).toBe('Call');
  });

  it('keeps a number in reading order when asked (dir), and sets no direction otherwise', async () => {
    const page = await renderPage(
      <>
        <InlineLink variant="info" dir="ltr" href="tel:+96181995000">+961 81 995 000</InlineLink>
        <InlineLink href="mailto:a@example.test">a@example.test</InlineLink>
      </>,
      { panel: null },
    );

    expect(byRole(page.root, 'link', '+961 81 995 000')?.getAttribute('dir')).toBe('ltr');
    expect(byRole(page.root, 'link', 'a@example.test')?.hasAttribute('dir')).toBe(false);
  });
});
