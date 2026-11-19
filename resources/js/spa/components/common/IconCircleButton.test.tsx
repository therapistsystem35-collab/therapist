// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byRole, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { IconCircleButton } from './IconCircleButton';
import { Trash2Icon } from './icons';

describe('IconCircleButton', () => {
  it('is named by its label, titled, and runs onClick', async () => {
    const onClick = vi.fn();
    const page = await renderPage(<IconCircleButton label="Delete entry" icon={Trash2Icon} tone="danger" onClick={onClick} />, { panel: null });
    const button = byRole(page.root, 'button', 'Delete entry');

    expect(button?.getAttribute('title')).toBe('Delete entry');
    expect(button?.className).toContain('hover:bg-soft-danger');
    await press(button);
    expect(onClick).toHaveBeenCalledTimes(1);
  });

  it('does not run when disabled, and reports pressed', async () => {
    const onClick = vi.fn();
    const page = await renderPage(<IconCircleButton label="Pin" icon={Trash2Icon} pressed disabled onClick={onClick} />, { panel: null });
    const button = byRole(page.root, 'button', 'Pin');

    expect(button?.getAttribute('aria-pressed')).toBe('true');
    await press(button);
    expect(onClick).not.toHaveBeenCalled();
  });
});
