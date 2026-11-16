// @vitest-environment jsdom
import { useState } from 'react';
import { describe, expect, it } from 'vitest';
import { byRole, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { ToggleChip } from './ToggleChip';

function Practice() {
  const [clinic, setClinic] = useState(true);
  const [privatePractice, setPrivatePractice] = useState(false);
  return (
    <>
      <ToggleChip pressed={clinic} onPressedChange={setClinic}>Clinic</ToggleChip>
      <ToggleChip pressed={privatePractice} onPressedChange={setPrivatePractice}>Private</ToggleChip>
    </>
  );
}

describe('ToggleChip', () => {
  it('is a pressed / not-pressed button, and several can be on at once', async () => {
    const page = await renderPage(<Practice />, { panel: null });
    const clinic = () => byRole(page.root, 'button', 'Clinic');
    const priv = () => byRole(page.root, 'button', 'Private');

    expect(clinic()?.getAttribute('aria-pressed')).toBe('true');
    expect(priv()?.getAttribute('aria-pressed')).toBe('false');

    await press(priv());
    expect(clinic()?.getAttribute('aria-pressed')).toBe('true');
    expect(priv()?.getAttribute('aria-pressed')).toBe('true');

    await press(clinic());
    expect(clinic()?.getAttribute('aria-pressed')).toBe('false');
  });

  it('does not toggle while disabled', async () => {
    const page = await renderPage(<ToggleChip pressed={false} onPressedChange={() => { throw new Error('should not fire'); }} disabled>Clinic</ToggleChip>, { panel: null });
    const chip = byRole(page.root, 'button', 'Clinic');
    expect(chip?.hasAttribute('disabled')).toBe(true);
  });
});
