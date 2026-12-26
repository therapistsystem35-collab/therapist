// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { allByRole, byRole, hasText, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { Pagination, visiblePageWindow } from './Pagination';

describe('visiblePageWindow', () => {
  it('centres the current page and stays inside the first and last page', () => {
    expect(visiblePageWindow(1, 1, 7)).toEqual([]);
    expect(visiblePageWindow(2, 5, 7)).toEqual([1, 2, 3, 4, 5]);
    expect(visiblePageWindow(10, 20, 7)).toEqual([7, 8, 9, 10, 11, 12, 13]);
    expect(visiblePageWindow(1, 20, 7)).toEqual([1, 2, 3, 4, 5, 6, 7]);
    expect(visiblePageWindow(20, 20, 7)).toEqual([14, 15, 16, 17, 18, 19, 20]);
  });
});

describe('Pagination (numbered)', () => {
  it('prints the summary in Arabic', async () => {
    const page = await renderPage(<Pagination variant="numbered" currentPage={1} lastPage={1} total={2} perPage={10} label="حالات" onPage={() => undefined} />, { locale: 'ar' });
    expect(page.root.textContent).toContain('عرض ');
    expect(page.root.textContent).toContain(' من ');
    expect(page.root.textContent).not.toContain('Showing');
  });

  it('shows the range, marks the current page and jumps to another', async () => {
    const onPage = vi.fn();
    const page = await renderPage(<Pagination variant="numbered" currentPage={10} lastPage={20} total={200} perPage={10} label="patients" onPage={onPage} />);

    expect(hasText(page.root, 'Showing 91–100 of 200 patients')).toBe(true);
    expect(byRole(page.root, 'button', '10')?.getAttribute('aria-current')).toBe('page');
    expect(hasText(page.root, 'More pages')).toBe(true);

    await press(byRole(page.root, 'button', '12'));
    await press(byRole(page.root, 'button', 'Go to previous page'));
    await press(byRole(page.root, 'button', 'Go to next page'));
    expect(onPage.mock.calls).toEqual([[12], [9], [11]]);
  });

  it('turns off the steps at the edges and every control while busy', async () => {
    const first = await renderPage(<Pagination currentPage={1} lastPage={3} onPage={() => undefined} />);
    expect(byRole(first.root, 'button', 'Go to previous page')?.hasAttribute('disabled')).toBe(true);
    expect(byRole(first.root, 'button', 'Go to next page')?.hasAttribute('disabled')).toBe(false);
    first.unmount();

    const busy = await renderPage(<Pagination currentPage={2} lastPage={3} onPage={() => undefined} busy />);
    expect(allByRole(busy.root, 'button').every((button) => button.hasAttribute('disabled'))).toBe(true);
  });

  it('clamps an out-of-range page, and says when there is nothing', async () => {
    const onPage = vi.fn();
    const past = await renderPage(<Pagination currentPage={9} lastPage={3} onPage={onPage} />);
    expect(byRole(past.root, 'button', '3')?.getAttribute('aria-current')).toBe('page');
    past.unmount();

    const empty = await renderPage(<Pagination variant="numbered" currentPage={1} lastPage={1} total={0} label="leads" onPage={onPage} />);
    expect(hasText(empty.root, 'No leads found')).toBe(true);
    expect(byRole(empty.root, 'button')).toBeNull();
  });
});

describe('Pagination (footer)', () => {
  it('shows the range and page count, and steps back and forth', async () => {
    const onNext = vi.fn();
    const onPrev = vi.fn();
    const page = await renderPage(
      <Pagination variant="footer" total={25} perPage={10} currentPage={2} hasMore hasPrev onNext={onNext} onPrev={onPrev} label="invoices" />,
    );

    expect(hasText(page.root, 'Showing 11–20 of 25 invoices · Page 2 of 3')).toBe(true);
    await press(byRole(page.root, 'button', 'Go to next page'));
    await press(byRole(page.root, 'button', 'Go to previous page'));
    expect(onNext).toHaveBeenCalledTimes(1);
    expect(onPrev).toHaveBeenCalledTimes(1);
  });

  it('turns off a step with nowhere to go, and hides on a single page', async () => {
    const onNextAtStart = vi.fn();
    const last = await renderPage(<Pagination variant="footer" total={25} perPage={10} currentPage={3} hasMore={false} hasPrev onNext={() => undefined} onPrev={() => undefined} />);
    expect(byRole(last.root, 'button', 'Go to next page')?.hasAttribute('disabled')).toBe(true);
    last.unmount();

    const first = await renderPage(<Pagination variant="footer" total={25} perPage={10} currentPage={1} hasMore hasPrev={false} onNext={onNextAtStart} onPrev={() => undefined} />);
    const previous = byRole(first.root, 'button', 'Go to previous page');
    const next = byRole(first.root, 'button', 'Go to next page');
    expect([previous?.tagName, next?.tagName]).toEqual(['BUTTON', 'BUTTON']);
    expect(previous?.hasAttribute('disabled')).toBe(true);
    expect(next?.hasAttribute('disabled')).toBe(false);
    await press(next);
    expect(onNextAtStart).toHaveBeenCalledTimes(1);
    first.unmount();

    const single = await renderPage(<Pagination variant="footer" total={5} perPage={10} currentPage={1} hasMore={false} hasPrev={false} onNext={() => undefined} onPrev={() => undefined} />);
    expect(byRole(single.root, 'navigation')).toBeNull();
  });
});

describe('Pagination without a total', () => {
  it('shows the page and how many there are, in both variants', async () => {
    const numbered = await renderPage(<Pagination variant="numbered" currentPage={2} lastPage={5} onPage={() => undefined} />);
    expect(hasText(numbered.root, 'Page 2 of 5')).toBe(true);
    expect(hasText(numbered.root, 'Showing')).toBe(false);
    numbered.unmount();

    const footer = await renderPage(<Pagination variant="footer" perPage={10} currentPage={2} hasMore hasPrev onNext={() => undefined} onPrev={() => undefined} />);
    expect(hasText(footer.root, 'Page 2')).toBe(true);
    expect(hasText(footer.root, 'Showing')).toBe(false);
    expect(byRole(footer.root, 'button', 'Go to next page')?.hasAttribute('disabled')).toBe(false);
  });
});

describe('Pagination (centred summary)', () => {
  it('shows the summary on a single page with its label, and no page buttons', async () => {
    const page = await renderPage(<Pagination currentPage={1} lastPage={1} total={2} perPage={10} label="cases" showSummary align="center" onPage={() => undefined} />);

    expect(hasText(page.root, 'Showing 1–2 of 2 cases')).toBe(true);
    expect(allByRole(page.root, 'button')).toEqual([]);
  });
});
