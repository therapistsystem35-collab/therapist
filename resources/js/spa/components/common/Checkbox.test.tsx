// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byRole, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { Checkbox } from './Checkbox';

function labelWithText(root: ParentNode, text: string): HTMLLabelElement | null {
  return Array.from(root.querySelectorAll('label')).find((label) => label.textContent?.trim() === text) ?? null;
}

describe('Checkbox', () => {
  it.each(['default', 'field'] as const)('is named by its label with labelSize="%s"', async (labelSize) => {
    const page = await renderPage(<Checkbox id="cb-clinic" label="Clinic" labelSize={labelSize} />);

    expect(byRole(page.root, 'checkbox', 'Clinic')).not.toBeNull();
  });

  it.each([undefined, 'cb-private'])('toggles when its field-size label is clicked (id: %s)', async (id) => {
    const onCheckedChange = vi.fn();
    const page = await renderPage(<Checkbox id={id} label="Private" labelSize="field" onCheckedChange={onCheckedChange} />);
    const box = byRole(page.root, 'checkbox', 'Private');
    expect(box?.getAttribute('aria-checked')).toBe('false');

    await press(labelWithText(page.root, 'Private'));
    expect(box?.getAttribute('aria-checked')).toBe('true');

    await press(labelWithText(page.root, 'Private'));
    expect(box?.getAttribute('aria-checked')).toBe('false');
    expect(onCheckedChange.mock.calls).toEqual([[true], [false]]);
  });
});
