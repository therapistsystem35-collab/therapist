// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { renderPage } from '@/test/renderPage';
import { NotificationRow } from './NotificationRow';

const row = (
  <NotificationRow checkbox={null} from="System" subject="Export ready" dateLabel="Nov 7, 2025" dateTime="2025-11-07T09:00:00Z" dateTitle="Nov 07, 2025 9:00 AM" label="Export ready" onOpen={() => undefined} />
);

describe('NotificationRow', () => {
  it('prints the server date as sent in English', async () => {
    const page = await renderPage(row, { panel: null });
    const time = page.root.querySelector('time')!;

    expect(time.textContent).toBe('Nov 7, 2025');
    expect(time.getAttribute('title')).toBe('Nov 07, 2025 9:00 AM');
  });

  it('reprints it in Arabic', async () => {
    const page = await renderPage(row, { panel: null, locale: 'ar' });
    const time = page.root.querySelector('time')!;

    expect(time.textContent).toContain('نوفمبر');
    expect(time.getAttribute('title')).toContain('نوفمبر');
    expect(time.getAttribute('title')).toContain('ص');
  });
});
