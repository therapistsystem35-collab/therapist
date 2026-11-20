// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { byRole } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { SearchIcon } from '@/components/common/icons';
import { CalendarFrame, CalendarFrameGrid } from '@/components/common/canvas/calendar/CalendarFrame';
import { ToolbarIconButton } from './ToolbarIconButton';

describe('ToolbarIconButton: look', () => {
  it('keeps the default look and offers the calendar looks', async () => {
    const page = await renderPage(
      <>
        <ToolbarIconButton label="Plain" icon={SearchIcon} />
        <ToolbarIconButton label="Tool" icon={SearchIcon} look="calendar" />
        <ToolbarIconButton label="Nav" icon={SearchIcon} look="calendar-nav" />
      </>,
    );

    expect(byRole(page.root, 'button', 'Plain')?.className).toContain('rounded-lg border border-border bg-muted text-muted-foreground');
    expect(byRole(page.root, 'button', 'Tool')?.className).toContain('rounded-sm border border-muted bg-band text-foreground [&_svg]:size-3.5');
    expect(byRole(page.root, 'button', 'Nav')?.className).toContain('rounded-sm border border-border bg-band');
    expect(byRole(page.root, 'button', 'Nav')?.className).not.toContain('size-3.5');
  });
});

describe('CalendarFrame', () => {
  it('renders the toolbar above the card, not inside it, and the grid inside the card', async () => {
    const page = await renderPage(
      <CalendarFrame toolbar={<div data-testid="toolbar" />} fill>
        <CalendarFrameGrid id="grid" fill>grid</CalendarFrameGrid>
      </CalendarFrame>,
    );

    const card = page.root.querySelector('section') as HTMLElement;
    const toolbar = page.root.querySelector('[data-testid="toolbar"]') as HTMLElement;
    expect(card.contains(toolbar)).toBe(false);
    expect(toolbar.nextElementSibling).toBe(card);
    expect(card.contains(page.root.querySelector('#grid'))).toBe(true);
    expect(card.className).toContain('lg:flex-1');
    expect(page.root.querySelector('#grid')?.className).toContain('lg:min-h-[480px]');
  });
});
