// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { byRole, hasText, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { AdminKitProvider } from '@/lib/kit/adminKit';
import { CollapsibleCard } from './CollapsibleCard';

afterEach(() => window.localStorage.clear());

describe('CollapsibleCard', () => {
  it('opens and closes from its toggle, which carries aria-expanded', async () => {
    const page = await renderPage(
      <CollapsibleCard title="Medical history" subtitle="3 entries">
        <p>Knee surgery</p>
      </CollapsibleCard>,
      { panel: null },
    );
    const toggle = byRole(page.root, 'button', /Medical history/);

    expect(toggle?.getAttribute('aria-expanded')).toBe('false');
    await press(toggle);
    expect(toggle?.getAttribute('aria-expanded')).toBe('true');
    expect(hasText(page.root, 'Knee surgery')).toBe(true);
  });

  it('takes the admin card title size (14px) on the admin panel, 15px elsewhere', async () => {
    const title = async (admin: boolean) => {
      const card = <CollapsibleCard title="More options"><p>Body</p></CollapsibleCard>;
      const page = await renderPage(admin ? <AdminKitProvider>{card}</AdminKitProvider> : card, { panel: null });
      const span = Array.from(page.root.querySelectorAll('span')).filter((el) => el.textContent === 'More options').pop();
      const className = span?.className ?? '';
      page.unmount();
      return className;
    };

    expect(await title(true)).toContain('text-sm');
    expect(await title(true)).not.toContain('text-[15px]');
    expect(await title(false)).toContain('text-[15px]');
  });

  it('shows collapsedSubtitle while closed and subtitle while open', async () => {
    const page = await renderPage(
      <CollapsibleCard title="Notes" subtitle="2 notes" collapsedSubtitle="Tap to expand">
        <p>Body</p>
      </CollapsibleCard>,
      { panel: null },
    );

    expect(hasText(page.root, 'Tap to expand')).toBe(true);
    await press(byRole(page.root, 'button', /Notes/));
    expect(hasText(page.root, '2 notes')).toBe(true);
    expect(hasText(page.root, 'Tap to expand')).toBe(false);
  });

  it('does not toggle when an action is clicked', async () => {
    const onAdd = vi.fn();
    const page = await renderPage(
      <CollapsibleCard title="Notes" actions={<button type="button" onClick={onAdd}>Add note</button>}>
        <p>Body</p>
      </CollapsibleCard>,
      { panel: null },
    );

    await press(byRole(page.root, 'button', 'Add note'));
    expect(onAdd).toHaveBeenCalledTimes(1);
    expect(byRole(page.root, 'button', /Notes/)?.getAttribute('aria-expanded')).toBe('false');
  });

  it('remembers open or closed under its persistKey', async () => {
    window.localStorage.setItem('physio.card', 'true');
    const page = await renderPage(<CollapsibleCard title="Notes" persistKey="physio.card"><p>Body</p></CollapsibleCard>, { panel: null });

    expect(byRole(page.root, 'button', /Notes/)?.getAttribute('aria-expanded')).toBe('true');
    await press(byRole(page.root, 'button', /Notes/));
    expect(window.localStorage.getItem('physio.card')).toBe('false');
  });
});
