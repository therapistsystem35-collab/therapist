// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { MemoryRouter } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { api } from '@/lib/api/client';
import { t } from '@/lib/i18n/t';
import { TherapistsPage } from './Therapists';

let cleanup: (() => void) | null = null;

afterEach(() => {
  cleanup?.();
  cleanup = null;
  vi.restoreAllMocks();
});

async function open(): Promise<HTMLElement> {
  (globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }).IS_REACT_ACT_ENVIRONMENT = true;
  const host = document.body.appendChild(document.createElement('div'));
  const root = createRoot(host);
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });

  await act(async () => {
    root.render(
      <QueryClientProvider client={client}>
        <MemoryRouter>
          <TherapistsPage />
        </MemoryRouter>
      </QueryClientProvider>,
    );
  });
  await act(async () => {
    await new Promise((resolve) => setTimeout(resolve, 0));
  });

  cleanup = () => {
    act(() => root.unmount());
    host.remove();
  };

  return host;
}

describe('therapists list', () => {
  it('reports a failed load instead of an empty list', async () => {
    vi.spyOn(api, 'get').mockRejectedValue(new Error('offline'));

    const page = await open();

    expect(page.querySelector('[role="alert"]')?.textContent).toContain(t('kit.error_state.load_title'));
    expect(page.textContent).not.toContain(t('admin.therapists.no_therapists_found'));
  });

  it('shows the empty state when the load succeeds with no rows', async () => {
    vi.spyOn(api, 'get').mockResolvedValue({ data: { data: [], meta: { current_page: 1, last_page: 1, per_page: 15, total: 0 } } });

    const page = await open();

    expect(page.querySelector('[role="alert"]')).toBeNull();
    expect(page.textContent).toContain(t('admin.therapists.no_therapists_found'));
  });
});
