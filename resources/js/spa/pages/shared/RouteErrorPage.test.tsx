// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { createMemoryRouter, Outlet, RouterProvider } from 'react-router-dom';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { NotFoundPage, RouteErrorPage } from './RouteErrorPage';

let cleanup: (() => void) | null = null;

afterEach(() => {
  cleanup?.();
  cleanup = null;
  vi.restoreAllMocks();
});

function Crash(): never {
  throw new Error('render failed');
}

async function visit(path: string): Promise<HTMLElement> {
  (globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }).IS_REACT_ACT_ENVIRONMENT = true;
  window.__theralinkSpa = { panel: 'physio', basename: '', echo: null, rum: { enabled: false, endpoint: '', script: '', sample_rate: 1 } };

  const router = createMemoryRouter(
    [
      {
        path: '/physio-dashboard',
        element: (
          <div data-testid="shell">
            <Outlet />
          </div>
        ),
        children: [
          {
            errorElement: <RouteErrorPage />,
            children: [
              { index: true, element: <p>dashboard</p> },
              { path: 'broken', element: <Crash /> },
              { path: '*', element: <NotFoundPage /> },
            ],
          },
        ],
      },
    ],
    { initialEntries: [path] },
  );

  const container = document.createElement('div');
  document.body.append(container);
  const root = createRoot(container);
  await act(async () => root.render(<RouterProvider router={router} />));
  await act(async () => undefined);
  cleanup = () => {
    root.unmount();
    container.remove();
    delete window.__theralinkSpa;
  };

  return container;
}

describe('route error screens', () => {
  it('keeps a crashed page inside the shell with reload and home actions', async () => {
    vi.spyOn(console, 'error').mockImplementation(() => undefined);
    vi.spyOn(console, 'warn').mockImplementation(() => undefined);
    const page = await visit('/physio-dashboard/broken');

    expect(page.querySelector('[data-testid="shell"] [role="alert"]')).not.toBeNull();
    expect(page.textContent).toContain('Something went wrong');
    expect(page.textContent).toContain('Reload page');
    expect(page.querySelector('a[href="/physio-dashboard"]')).not.toBeNull();
  });

  it('shows not found for an unknown panel URL inside the shell', async () => {
    const page = await visit('/physio-dashboard/no-such-page');

    expect(page.querySelector('[data-testid="shell"] [role="alert"]')).not.toBeNull();
    expect(page.textContent).toContain('Page not found');
    expect(page.textContent).not.toContain('Reload page');
  });
});
