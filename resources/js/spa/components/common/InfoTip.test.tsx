// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { byRole, flush, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { InfoTip } from './InfoTip';

describe('InfoTip', () => {
  it('is a named button and opens its bubble on a click, as a tap on a phone does', async () => {
    const page = await renderPage(
      <InfoTip label="About sessions completed">Completed appointments in this period.</InfoTip>,
      { panel: null },
    );
    const button = byRole(page.root, 'button', 'About sessions completed');

    expect(button).not.toBeNull();
    expect(byRole(page.root, 'tooltip')).toBeNull();

    await press(button);
    expect(byRole(page.root, 'tooltip')?.textContent).toBe('Completed appointments in this period.');
  });

  it('stays open on a second click and closes on a tap outside it', async () => {
    const page = await renderPage(<InfoTip label="About reminders" align="end">Tip text.</InfoTip>, { panel: null });
    const button = byRole(page.root, 'button', 'About reminders');

    await press(button);
    await press(button);
    expect(byRole(page.root, 'tooltip')).not.toBeNull();

    document.body.dispatchEvent(new Event('pointerdown', { bubbles: true }));
    await flush();
    expect(byRole(page.root, 'tooltip')).toBeNull();
  });
});
