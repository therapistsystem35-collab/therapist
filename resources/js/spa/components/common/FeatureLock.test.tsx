// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { byRole, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { FeatureLock, LockedActionButton } from './FeatureLock';

describe('FeatureLock', () => {
  it('names the plan that unlocks the panel and offers an upgrade', async () => {
    const page = await renderPage(<FeatureLock plan="Pro" height={180} />, { panel: 'physio' });

    expect(byRole(page.root, 'status', 'Available on Pro plan')).not.toBeNull();
    expect(page.root.textContent).toContain('Upgrade your subscription to unlock this insight.');
  });

  it('says it is not included, and points to support, when no plan grants it', async () => {
    const page = await renderPage(<FeatureLock plan={null} overlay />, { panel: 'physio' });

    expect(byRole(page.root, 'status', 'Not included in your plan')).not.toBeNull();
    expect(page.root.textContent).toContain('Contact support if you need this insight.');
  });
});

describe('LockedActionButton', () => {
  it('stays focusable with aria-disabled, does nothing, and gives its reason on a click', async () => {
    const page = await renderPage(<LockedActionButton label="Export PDF" reason="Exports are available on the Pro plan." />, { panel: 'physio' });
    const button = byRole(page.root, 'button', 'Export PDF') as HTMLButtonElement;

    expect(button.getAttribute('aria-disabled')).toBe('true');
    expect(button.disabled).toBe(false);

    await press(button);
    expect(byRole(page.root, 'tooltip')?.textContent).toBe('Exports are available on the Pro plan.');
  });
});
