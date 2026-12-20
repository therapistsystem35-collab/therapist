// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it } from 'vitest';
import { byRole, flush } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { ContentLoader } from './ContentLoader';

function busy(root: HTMLElement): string | null | undefined {
  return byRole(root, 'status')?.getAttribute('aria-busy');
}

async function wait(ms: number): Promise<void> {
  await act(async () => {
    await new Promise((resolve) => setTimeout(resolve, ms));
  });
}

describe('ContentLoader', () => {
  it('stays hidden on the first page', async () => {
    const page = await renderPage(<ContentLoader />, { path: '/physio-dashboard', route: '/physio-dashboard/*' });
    await wait(250);

    expect(busy(page.root)).toBe('false');
  });

  it('never flashes for a page that settles before the show delay', async () => {
    const page = await renderPage(<ContentLoader />, { path: '/physio-dashboard', route: '/physio-dashboard/*' });

    await page.visit('/physio-dashboard/patients');
    for (let elapsed = 0; elapsed < 300; elapsed += 50) {
      await wait(50);
      expect(busy(page.root)).toBe('false');
    }
  });

  it('shows while the new page still fetches, then goes once it settles', async () => {
    const page = await renderPage(<ContentLoader />, { path: '/physio-dashboard', route: '/physio-dashboard/*' });
    let finish: (value: unknown) => void = () => undefined;

    await act(async () => {
      void page.client.fetchQuery({ queryKey: ['slow-page'], queryFn: () => new Promise((resolve) => (finish = resolve)) });
    });
    await page.visit('/physio-dashboard/appointments');
    await wait(200);
    expect(busy(page.root)).toBe('true');

    await act(async () => finish({}));
    await flush();
    await wait(400);
    expect(busy(page.root)).toBe('false');
  });

  it('ignores search-only changes even while a query is fetching', async () => {
    const page = await renderPage(<ContentLoader />, {
      path: '/physio-dashboard/patients/case?case_id=c1',
      route: '/physio-dashboard/*',
    });
    let finish: (value: unknown) => void = () => undefined;

    await act(async () => {
      void page.client.fetchQuery({ queryKey: ['session-panel'], queryFn: () => new Promise((resolve) => (finish = resolve)) });
    });
    await page.visit('/physio-dashboard/patients/case?case_id=c1&session_id=s2');
    await wait(250);
    expect(busy(page.root)).toBe('false');

    await act(async () => finish({}));
  });
});
