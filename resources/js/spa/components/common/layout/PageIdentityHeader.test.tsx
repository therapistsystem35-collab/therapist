// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { byRole } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { Button } from '../Button';
import { CalendarDaysIcon, EllipsisVerticalIcon, Icon } from '../icons';
import { PageIdentityHeader } from './PageIdentityHeader';

describe('PageIdentityHeader', () => {
  it('makes the name the page heading, hides the initials from screen readers and keeps the actions', async () => {
    const page = await renderPage(
      <PageIdentityHeader
        initials="HN"
        name="Hsen Test Najdi"
        actions={
          <>
            <Button variant="tinted" size="record" icon={<Icon icon={CalendarDaysIcon} />}>Schedule</Button>
            <Button variant="outlined" size="record" iconOnly icon={<Icon icon={EllipsisVerticalIcon} />}>More actions</Button>
          </>
        }
      />,
      { panel: null },
    );

    expect(byRole(page.root, 'heading', 'Hsen Test Najdi')?.tagName).toBe('H1');
    expect(page.root.querySelector('[aria-hidden="true"]')?.textContent).toBe('HN');
    expect(byRole(page.root, 'button', 'Schedule')).not.toBeNull();
    const more = byRole(page.root, 'button', 'More actions');
    expect(more).not.toBeNull();
    // The record overflow button keeps its outlined box: it is not drawn as the app's bare icon-only glyph.
    expect(more?.className.split(/\s+/)).not.toContain('bg-transparent');
  });
});
