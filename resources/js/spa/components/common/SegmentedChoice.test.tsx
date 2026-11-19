// @vitest-environment jsdom
import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { byRole, key, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { SegmentedChoice, type SegmentedChoiceOption } from './SegmentedChoice';

const OPTIONS: SegmentedChoiceOption[] = [
  { value: 'mild', label: 'Mild', tone: 'mild' },
  { value: 'moderate', label: 'Moderate', tone: 'moderate' },
  { value: 'severe', label: 'Severe', tone: 'severe' },
];

function Harness({ allowDeselect, onChange }: { allowDeselect?: boolean; onChange?: (v: string | null) => void }) {
  const [value, setValue] = useState<string | null>(null);

  return (
    <SegmentedChoice
      label="Severity"
      layout="severity"
      value={value}
      allowDeselect={allowDeselect}
      options={OPTIONS}
      onChange={(next) => {
        setValue(next);
        onChange?.(next);
      }}
    />
  );
}

describe('SegmentedChoice', () => {
  it('selects one option at a time', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<Harness onChange={onChange} />, { panel: null });
    const group = byRole(page.root, 'group', 'Severity') ?? byRole(page.root, 'radiogroup', 'Severity');

    expect(group).not.toBeNull();
    await press(byRole(page.root, 'radio', 'Mild'));
    await press(byRole(page.root, 'radio', 'Severe'));
    expect(onChange).toHaveBeenLastCalledWith('severe');
    expect(byRole(page.root, 'radio', 'Mild')?.getAttribute('aria-checked')).toBe('false');
    expect(byRole(page.root, 'radio', 'Severe')?.getAttribute('aria-checked')).toBe('true');
  });

  it('moves between cells with the arrow keys', async () => {
    const page = await renderPage(<Harness />, { panel: null });
    const mild = byRole(page.root, 'radio', 'Mild');

    mild?.focus();
    await key(mild, 'ArrowRight');
    expect(document.activeElement).toBe(byRole(page.root, 'radio', 'Moderate'));
  });

  it('clears the selection on a second click only with allowDeselect', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<Harness allowDeselect onChange={onChange} />, { panel: null });

    await press(byRole(page.root, 'radio', 'Mild'));
    await press(byRole(page.root, 'radio', 'Mild'));
    expect(onChange).toHaveBeenLastCalledWith(null);
  });

  it('keeps the selection without allowDeselect', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<Harness onChange={onChange} />, { panel: null });

    await press(byRole(page.root, 'radio', 'Mild'));
    await press(byRole(page.root, 'radio', 'Mild'));
    expect(onChange).toHaveBeenCalledTimes(1);
  });

  it('wears the severity tone classes', async () => {
    const page = await renderPage(<Harness />, { panel: null });

    expect(byRole(page.root, 'radio', 'Severe')?.className).toContain('data-[state=on]:bg-severity-severe');
  });

  it('selects a select option when its select changes', async () => {
    const onChange = vi.fn();
    const page = await renderPage(
      <SegmentedChoice
        label="Location"
        layout="pair"
        value="clinic"
        onChange={onChange}
        options={[
          { value: 'clinic', label: 'Clinic', select: { label: 'Clinic', value: 'a', onChange: vi.fn(), options: [{ value: 'a', label: 'A' }] } },
          { value: 'private', label: 'Private' },
        ]}
      />,
      { panel: null },
    );
    const select = page.root.querySelector('[data-slot="segmented-choice-control"] select') as HTMLSelectElement;

    select.dispatchEvent(new Event('change', { bubbles: true }));
    expect(onChange).toHaveBeenCalledWith('clinic');
  });

  it('passes the direction to the group in Arabic', async () => {
    const page = await renderPage(<Harness />, { panel: null, locale: 'ar' });

    expect(page.root.querySelector('[data-slot="toggle-group"]')?.getAttribute('dir')).toBe('rtl');
  });
});
