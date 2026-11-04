// @vitest-environment jsdom
import { act, type ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ErrorState } from './ErrorState';

let cleanup: (() => void) | null = null;

afterEach(() => {
  cleanup?.();
  cleanup = null;
});

async function mount(node: ReactNode): Promise<HTMLElement> {
  (globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }).IS_REACT_ACT_ENVIRONMENT = true;
  const container = document.createElement('div');
  document.body.append(container);
  const root = createRoot(container);
  await act(async () => root.render(node));
  cleanup = () => {
    root.unmount();
    container.remove();
  };

  return container;
}

describe('ErrorState', () => {
  it('announces a failed load and retries on click', async () => {
    const retry = vi.fn();
    const view = await mount(<ErrorState onRetry={retry} />);

    expect(view.querySelector('[role="alert"]')).not.toBeNull();
    expect(view.textContent).toContain('Couldn’t load this');

    const button = view.querySelector('button');
    expect(button?.textContent).toContain('Try again');
    await act(async () => button?.click());
    expect(retry).toHaveBeenCalledTimes(1);
  });

  it('disables the retry button while the refetch runs', async () => {
    const view = await mount(<ErrorState onRetry={() => undefined} retrying />);

    expect(view.querySelector('button')?.disabled).toBe(true);
  });

  it('offers a reload and a home link for a crash', async () => {
    const view = await mount(<ErrorState kind="crash" onRetry={() => undefined} homeHref="/admin-dashboard" />);

    expect(view.textContent).toContain('Something went wrong');
    expect(view.textContent).toContain('Reload page');
    expect(view.querySelector('a[href="/admin-dashboard"]')?.textContent).toContain('Go to your dashboard');
  });

  it('renders no actions when it has none', async () => {
    const view = await mount(<ErrorState kind="not_found" />);

    expect(view.textContent).toContain('Page not found');
    expect(view.querySelector('button, a')).toBeNull();
  });
});
