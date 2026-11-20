// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byRole, key, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { NotificationRow, NotificationRowSkeleton } from './NotificationRow';

const mount = (props: Partial<Parameters<typeof NotificationRow>[0]> = {}) => {
  const onOpen = vi.fn();
  const onToggle = vi.fn();
  const view = renderPage(
    <NotificationRow
      checkbox={<input type="checkbox" aria-label="Pick" onChange={onToggle} />}
      from="TheraLink"
      subject="Session booked"
      preview="Rana booked Monday"
      dateLabel="9:00 AM"
      dateTime="2026-11-07T09:00:00Z"
      dateTitle="Nov 7, 2026 9:00 AM"
      label="Notification: Session booked"
      onOpen={onOpen}
      {...props}
    />,
    { panel: null },
  );
  return { view, onOpen, onToggle };
};

describe('NotificationRow', () => {
  it('opens on click and Enter, but not from its checkbox', async () => {
    const { view, onOpen } = mount();
    const page = await view;
    const row = byRole(page.root, 'button', 'Notification: Session booked') as HTMLElement;

    await press(row);
    await key(row, 'Enter');
    expect(onOpen).toHaveBeenCalledTimes(2);
    await press(byRole(page.root, 'checkbox', 'Pick'));
    expect(onOpen).toHaveBeenCalledTimes(2);
  });

  it('marks unread and selected rows, shows a chevron and the preview separator', async () => {
    const page = await mount({ unread: true, selected: true, tone: 'export-failed' }).view;
    const row = byRole(page.root, 'button') as HTMLElement;

    expect(row.dataset.unread).toBe('true');
    expect(row.dataset.selected).toBe('true');
    expect(row.dataset.tone).toBe('export-failed');
    expect(row.querySelector('svg')).not.toBeNull();
    expect(row.textContent).toContain('—');
    expect(row.querySelector('time')?.getAttribute('title')).toBe('Nov 7, 2026 9:00 AM');
  });

  it('draws a skeleton busy region', async () => {
    const page = await renderPage(<NotificationRowSkeleton rows={2} />, { panel: null });
    expect(page.root.querySelector('[aria-busy="true"]')).not.toBeNull();
  });
});
