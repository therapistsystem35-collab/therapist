// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byRole, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { SegmentedControl } from './SegmentedControl';

const views = [
  { value: 'list', label: 'List' },
  { value: 'calendar', label: 'Calendar' },
];

describe('SegmentedControl', () => {
  it('switches to another segment and ignores a press on the current one', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<SegmentedControl label="Layout" value="list" options={views} onChange={onChange} />);

    expect(byRole(page.root, 'radiogroup', 'Layout')).not.toBeNull();
    expect(byRole(page.root, 'radio', 'List')?.getAttribute('aria-checked')).toBe('true');

    await press(byRole(page.root, 'radio', 'List'));
    expect(onChange).not.toHaveBeenCalled();

    await press(byRole(page.root, 'radio', 'Calendar'));
    expect(onChange).toHaveBeenCalledWith('calendar');
  });

  it('stretches options evenly when full', async () => {
    const page = await renderPage(
      <SegmentedControl label="Type" value="list" options={views} onChange={() => undefined} full />,
    );

    const group = byRole(page.root, 'radiogroup', 'Type');
    expect(group?.className).toContain('w-full');
    expect(byRole(page.root, 'radio', 'List')?.className).toContain('flex-1');
    expect(byRole(page.root, 'radio', 'Calendar')?.className).toContain('flex-1');
  });

  it('draws the tint variant in the medium size without changing the value contract', async () => {
    const onChange = vi.fn();
    const page = await renderPage(
      <SegmentedControl label="Sections" value="list" options={views} onChange={onChange} variant="tint" size="md" />,
    );

    const group = byRole(page.root, 'radiogroup', 'Sections');
    expect(group?.className).toContain('bg-band');
    expect(byRole(page.root, 'radio', 'List')?.className).toContain('data-[state=on]:bg-primary-soft');
    expect(byRole(page.root, 'radio', 'List')?.className).toContain('font-semibold');

    await press(byRole(page.root, 'radio', 'Calendar'));
    expect(onChange).toHaveBeenCalledWith('calendar');
  });

  it('keeps the default and track looks when no variant is given', async () => {
    const page = await renderPage(<SegmentedControl label="Plain" value="list" options={views} onChange={() => undefined} />);

    expect(byRole(page.root, 'radio', 'List')?.className).toContain('data-[state=on]:bg-primary');
    expect(byRole(page.root, 'radio', 'List')?.className).not.toContain('primary-soft');
  });

  it('keeps the default track classes and draws the compact track with a ring instead of a border', async () => {
    const plain = await renderPage(<SegmentedControl label="Track" value="list" options={views} onChange={() => undefined} variant="track" />);
    expect(byRole(plain.root, 'radiogroup', 'Track')?.className).toContain('rounded-lg bg-muted p-[3px]');
    expect(byRole(plain.root, 'radio', 'List')?.className).toContain('rounded-md border border-transparent');
    expect(byRole(plain.root, 'radio', 'List')?.className).toContain('data-[state=on]:border-border');
    plain.unmount();

    const compact = await renderPage(<SegmentedControl label="Track" value="list" options={views} onChange={() => undefined} variant="track" size="compact" />);
    expect(byRole(compact.root, 'radiogroup', 'Track')?.className).toContain('rounded-sm bg-muted p-[3px]');
    const item = byRole(compact.root, 'radio', 'List')?.className ?? '';
    expect(item).toContain('data-[state=on]:ring-1');
    expect(item).toContain('rounded-[6px]');
    expect(item).not.toContain('border-transparent');
    expect(item).not.toContain('data-[state=on]:border-border');
  });

  it('adds the insight-container touch sizing only when touchBelowInsight is set', async () => {
    const off = await renderPage(<SegmentedControl label="Tint" variant="tint" value="list" options={views} onChange={() => undefined} />);
    expect(byRole(off.root, 'radio', 'List')?.className).not.toContain('/insight:');
    off.unmount();

    const on = await renderPage(<SegmentedControl label="Tint" variant="tint" touchBelowInsight value="list" options={views} onChange={() => undefined} />);
    const item = byRole(on.root, 'radio', 'List')?.className ?? '';
    expect(item).toContain('@max-[51.9375rem]/insight:min-h-11');
    expect(item).toContain('@max-[51.9375rem]/insight:flex-1');
    expect(item).toContain('any-pointer-coarse:text-base');
    expect(byRole(on.root, 'radiogroup', 'Tint')?.className).toContain('@max-[51.9375rem]/insight:w-full');
  });
});
