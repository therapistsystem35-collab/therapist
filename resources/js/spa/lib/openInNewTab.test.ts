// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { openInNewTab } from './openInNewTab';

function fakeTab() {
  return { opener: {} as unknown, closed: false, location: { href: '' }, close: vi.fn() };
}

describe('openInNewTab', () => {
  afterEach(() => vi.restoreAllMocks());

  it('opens a blank tab on the click, cut from this page, and sends it to the link once it arrives', () => {
    const tab = fakeTab();
    const open = vi.spyOn(window, 'open').mockReturnValue(tab as unknown as Window);
    let done: { onSuccess: (url: string) => void; onError: () => void } | undefined;

    openInNewTab((callbacks) => { done = callbacks; });
    expect(open).toHaveBeenCalledTimes(1);
    expect(open).toHaveBeenCalledWith('', '_blank');
    expect(tab.opener).toBeNull();

    done?.onSuccess('https://files.example/a.pdf');
    expect(tab.location.href).toBe('https://files.example/a.pdf');
    expect(open).toHaveBeenCalledTimes(1);
  });

  it('closes the blank tab when the link cannot be fetched', () => {
    const tab = fakeTab();
    vi.spyOn(window, 'open').mockReturnValue(tab as unknown as Window);

    openInNewTab((done) => done.onError());
    expect(tab.close).toHaveBeenCalledTimes(1);
  });

  it('opens the link itself when the blank tab was blocked or closed', () => {
    const open = vi.spyOn(window, 'open').mockReturnValue(null);

    openInNewTab((done) => done.onSuccess('https://files.example/b.png'));
    expect(open).toHaveBeenNthCalledWith(2, 'https://files.example/b.png', '_blank', 'noopener');

    const closed = { ...fakeTab(), closed: true };
    open.mockReset().mockReturnValue(closed as unknown as Window);
    openInNewTab((done) => done.onSuccess('https://files.example/c.png'));
    expect(closed.location.href).toBe('');
    expect(open).toHaveBeenNthCalledWith(2, 'https://files.example/c.png', '_blank', 'noopener');
  });
});
