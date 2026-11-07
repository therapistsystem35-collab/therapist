// @vitest-environment jsdom
import { useRef } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { byRole, key, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { useClickOutside, useEscapeKey } from './overlay';

function Panel({ active, onClose }: { active: boolean; onClose: () => void }) {
  const ref = useRef<HTMLDivElement>(null);
  useEscapeKey(active, onClose);
  useClickOutside(ref, active, onClose);
  return (
    <>
      <div ref={ref}>
        <button type="button">Inside</button>
      </div>
      <button type="button">Outside</button>
    </>
  );
}

describe('useEscapeKey and useClickOutside', () => {
  it('close on Escape and on a click outside, not on a click inside', async () => {
    const onClose = vi.fn();
    const page = await renderPage(<Panel active onClose={onClose} />);

    await press(byRole(page.root, 'button', 'Inside'));
    expect(onClose).not.toHaveBeenCalled();

    await press(byRole(page.root, 'button', 'Outside'));
    expect(onClose).toHaveBeenCalledTimes(1);

    await key(byRole(page.root, 'button', 'Inside'), 'Enter');
    expect(onClose).toHaveBeenCalledTimes(1);

    await key(byRole(page.root, 'button', 'Inside'), 'Escape');
    expect(onClose).toHaveBeenCalledTimes(2);
  });

  it('do nothing while inactive', async () => {
    const onClose = vi.fn();
    const page = await renderPage(<Panel active={false} onClose={onClose} />);

    await press(byRole(page.root, 'button', 'Outside'));
    await key(byRole(page.root, 'button', 'Inside'), 'Escape');

    expect(onClose).not.toHaveBeenCalled();
  });
});
