// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byRole, hasText, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { EmptyState } from './EmptyState';
import { PageSkeleton } from './PageSkeleton';
import { QueryBoundary, type QuerySlice } from './QueryBoundary';

const slice = (extra: Partial<QuerySlice<string[]>> = {}): QuerySlice<string[]> => ({ data: undefined, isError: false, isFetching: false, refetch: () => undefined, ...extra });
const show = (names: string[]) => <p>{names.join(', ')}</p>;

describe('QueryBoundary', () => {
  it('shows a busy skeleton, and never the children, until there is an answer', async () => {
    const children = vi.fn(show);
    const page = await renderPage(<QueryBoundary query={slice({ isFetching: true })}>{children}</QueryBoundary>, { panel: null });

    expect(page.root.querySelector('[aria-busy="true"]')).not.toBeNull();
    expect(children).not.toHaveBeenCalled();
    expect(byRole(page.root, 'alert')).toBeNull();
  });

  it('shows the data once it is there', async () => {
    const page = await renderPage(<QueryBoundary query={slice({ data: ['Ali', 'Noor'] })}>{show}</QueryBoundary>, { panel: null });

    expect(hasText(page.root, 'Ali, Noor')).toBe(true);
    expect(page.root.querySelector('[aria-busy="true"]')).toBeNull();
  });

  it('shows the empty state instead of the children when the data counts as empty', async () => {
    const page = await renderPage(
      <QueryBoundary query={slice({ data: [] })} empty={{ when: (names) => names.length === 0, state: <EmptyState title="No patients yet" /> }}>{show}</QueryBoundary>,
      { panel: null },
    );

    expect(hasText(page.root, 'No patients yet')).toBe(true);
  });

  it('shows a retryable error, not an empty state, when the load failed with nothing to show', async () => {
    const refetch = vi.fn();
    const page = await renderPage(
      <QueryBoundary query={slice({ isError: true, refetch })} empty={{ when: () => true, state: <EmptyState title="No patients yet" /> }}>{show}</QueryBoundary>,
      { panel: null },
    );

    expect(byRole(page.root, 'alert')).not.toBeNull();
    expect(hasText(page.root, 'No patients yet')).toBe(false);
    await press(byRole(page.root, 'button', 'Try again'));
    expect(refetch).toHaveBeenCalledTimes(1);
  });

  it('keeps showing the data when a later refetch fails', async () => {
    const page = await renderPage(<QueryBoundary query={slice({ data: ['Ali'], isError: true })}>{show}</QueryBoundary>, { panel: null });

    expect(hasText(page.root, 'Ali')).toBe(true);
    expect(byRole(page.root, 'alert')).toBeNull();
  });

  it('shows the retrying state on the retry button while it refetches', async () => {
    const page = await renderPage(<QueryBoundary query={slice({ isError: true, isFetching: true })} size="compact">{show}</QueryBoundary>, { panel: null });

    expect(page.root.querySelector('button[aria-busy="true"]')).not.toBeNull();
  });

  it('takes a custom skeleton', async () => {
    const page = await renderPage(<QueryBoundary query={slice()} skeleton={<p>Custom wait</p>}>{show}</QueryBoundary>, { panel: null });

    expect(hasText(page.root, 'Custom wait')).toBe(true);
  });
});

describe('PageSkeleton', () => {
  it.each(['list', 'detail', 'form'] as const)('marks the %s skeleton busy with a screen-reader label and no numbers', async (variant) => {
    const page = await renderPage(<PageSkeleton variant={variant} />, { panel: null });
    const skeleton = page.root.querySelector('[aria-busy="true"]') as HTMLElement;

    expect(skeleton).not.toBeNull();
    expect(skeleton.textContent).toBe('Loading');
  });
});
