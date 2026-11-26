import { QueryClientProvider, type QueryClient } from '@tanstack/react-query';
import { act, type ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { createMemoryRouter, RouterProvider } from 'react-router-dom';
import { afterEach, vi } from 'vitest';
import { createQueryClient } from '@/lib/api/queryClient';
import { I18nProvider } from '@/lib/i18n/I18nProvider';
import { fullCatalog } from '@/lib/i18n/server';
import { PageMetaProvider, useCurrentPageMeta, type PageMeta } from '@/lib/shell/pageMeta';
import type { Panel, SpaConfig } from '@/lib/spaConfig';
import { stubApi, type ApiStub, type Handler } from './api';
import { enableDom, flush } from './dom';

/*
 * Mounts a portal page the way the app does: React Router (memory), a fresh TanStack query client,
 * the page-meta context and the real copy, with the API stubbed. A test file opts into the DOM with
 * `// @vitest-environment jsdom`, then:
 *
 *   const page = await renderPage(<PhysioPatientsPage />, {
 *     path: '/physio-dashboard/patients?q=ali',
 *     routes: { 'GET /physio/patients': listPayload },
 *   });
 *   expect(page.api.last('GET /physio/patients')?.params).toMatchObject({ q: 'ali' });
 *   await press(byRole(page.root, 'button', 'Add patient'));
 *
 * Pages and portals render dialogs and menus into <body>, so `page.root` is the whole document body.
 * Assert on roles, names, requests and payloads; never on class names or markup shape.
 */

export interface RenderOptions {
  /** The URL the page opens at, query and hash included. Defaults to the route. */
  path?: string;
  /** The router pattern the page is mounted on (for `useParams`). Defaults to the path without its query. */
  route?: string;
  panel?: Panel | null;
  locale?: 'en' | 'ar';
  /** Arabic digits: 'latn' for the physio panel's Western digits. */
  numerals?: 'latn' | 'arab';
  /** The API answers, keyed `'GET /physio/patients'`. Add or change them later with `page.api.on`. */
  routes?: Record<string, Handler>;
  /** More of the host document's config (the login or auth flash, Turnstile), merged into `window.__theralinkSpa`. */
  config?: Partial<SpaConfig>;
}

export interface RenderedPage {
  readonly root: HTMLElement;
  readonly api: ApiStub;
  readonly client: QueryClient;
  /** Where the router is now: assert redirects and `navigate()` calls here. */
  location: () => { pathname: string; search: string; hash: string };
  /** The title and breadcrumbs the page registered with `usePageMeta`. */
  meta: () => PageMeta;
  /** Goes to another URL inside the same router. */
  visit: (to: string) => Promise<void>;
  unmount: () => void;
}

// Page tests mount whole pages (some with FullCalendar); under a busy machine the default 5 s is too tight.
vi.setConfig({ testTimeout: 30_000 });

const mounted: Array<() => void> = [];

afterEach(() => {
  while (mounted.length > 0) {
    mounted.pop()?.();
  }
});

function MetaProbe({ into }: { into: { current: PageMeta } }): null {
  into.current = useCurrentPageMeta();
  return null;
}

export async function renderPage(element: ReactNode, options: RenderOptions = {}): Promise<RenderedPage> {
  enableDom();
  const path = options.path ?? options.route ?? '/';
  const route = options.route ?? path.split(/[?#]/)[0];
  const panel = options.panel === undefined ? 'physio' : options.panel;
  const locale = options.locale ?? 'en';

  window.__theralinkSpa = {
    panel,
    basename: '',
    echo: null,
    rum: { enabled: false, endpoint: '', script: '', sample_rate: 1 },
    ...options.config,
  };

  const api = stubApi(options.routes ?? {});
  const client = createQueryClient();
  client.setDefaultOptions({ queries: { retry: false, gcTime: Infinity } });
  const metaRef: { current: PageMeta } = { current: {} };
  const router = createMemoryRouter(
    [
      { path: route, element: <>{element}</> },
      { path: '*', element: null },
    ],
    { initialEntries: [path] },
  );

  const container = document.createElement('div');
  document.body.append(container);
  const root = createRoot(container);

  await act(async () => {
    root.render(
      <QueryClientProvider client={client}>
        <I18nProvider locale={locale} catalog={fullCatalog(locale)} numerals={options.numerals}>
          <PageMetaProvider>
            <MetaProbe into={metaRef} />
            <RouterProvider router={router} />
          </PageMetaProvider>
        </I18nProvider>
      </QueryClientProvider>,
    );
  });
  await flush();

  let gone = false;
  const unmount = () => {
    if (gone) return;
    gone = true;
    act(() => root.unmount());
    container.remove();
    client.clear();
    api.restore();
    delete window.__theralinkSpa;
    document.body.innerHTML = '';
  };
  mounted.push(unmount);

  return {
    root: document.body,
    api,
    client,
    location: () => ({ pathname: router.state.location.pathname, search: router.state.location.search, hash: router.state.location.hash }),
    meta: () => metaRef.current,
    visit: async (to) => {
      await act(async () => {
        await router.navigate(to);
      });
      await flush();
    },
    unmount,
  };
}
