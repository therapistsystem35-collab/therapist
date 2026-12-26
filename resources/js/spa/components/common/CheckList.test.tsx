// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { allByRole, byRole, nameOf, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { CheckList } from './CheckList';

const items = [
  { value: 'cases', label: 'Cases', checked: true },
  { value: 'notes', label: 'Notes', checked: false },
];

describe('CheckList', () => {
  it('lists each box under its label, in order, with its state', async () => {
    const page = await renderPage(<CheckList items={items} onChange={() => undefined} />);

    const boxes = allByRole(page.root, 'checkbox');
    expect(boxes.map(nameOf)).toEqual(['Cases', 'Notes']);
    expect(boxes.map((box) => box.getAttribute('aria-checked'))).toEqual(['true', 'false']);
  });

  it('reports the box toggled and its new state', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<CheckList items={items} onChange={onChange} />);

    await press(byRole(page.root, 'checkbox', 'Cases'));
    await press(byRole(page.root, 'checkbox', 'Notes'));

    expect(onChange.mock.calls).toEqual([['cases', false], ['notes', true]]);
  });
});
