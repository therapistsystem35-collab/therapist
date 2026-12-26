// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { Button } from '@/components/common/Button';
import { IconButton } from '@/components/common/IconButton';
import { RowActions } from '@/components/common/RowActions';
import { byRole, key, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { ReadOnlyContext } from './readOnly';
import { WriteArea } from './WriteArea';

const readOnly = (node: React.ReactElement) => renderPage(<ReadOnlyContext.Provider value={true}>{node}</ReadOnlyContext.Provider>, { panel: null });
const writable = (node: React.ReactElement) => renderPage(node, { panel: null });

const button = (root: HTMLElement, name: string | RegExp) => byRole(root, 'button', name) as HTMLButtonElement;

describe('read only controls', () => {
  it('disables a write button and says why, and leaves other buttons alone', async () => {
    const onClick = vi.fn();
    const page = await readOnly(
      <>
        <Button writes onClick={onClick}>Add patient</Button>
        <Button onClick={onClick}>Export</Button>
      </>,
    );

    expect(button(page.root, 'Add patient').disabled).toBe(true);
    expect(button(page.root, 'Add patient').title).toContain('plan has ended');
    expect(button(page.root, 'Export').disabled).toBe(false);
  });

  it('keeps a write button working while the plan runs', async () => {
    const page = await writable(<Button writes>Add patient</Button>);

    expect(button(page.root, 'Add patient').disabled).toBe(false);
  });

  it('disables a write icon button', async () => {
    const page = await readOnly(<IconButton writes label="Delete file" icon={<span />} />);

    expect(button(page.root, 'Delete file').disabled).toBe(true);
  });

  it('disables write row actions inline and in the menu, not the view ones', async () => {
    const onSelect = vi.fn();
    const page = await readOnly(
      <RowActions
        label="Ali"
        primary={{ label: 'Edit', icon: <span />, writes: true, onSelect }}
        items={[{ label: 'Open', onSelect }, { label: 'Remove', writes: true, tone: 'danger', onSelect }]}
      />,
    );

    expect(button(page.root, 'Edit: Ali').disabled).toBe(true);
    await key(button(page.root, 'More actions for Ali'), 'Enter');
    const menu = await waitFor(() => byRole(page.root, 'menu'), 'the menu');
    expect(byRole(menu, 'menuitem', /Remove/)!.getAttribute('aria-disabled')).toBe('true');
    expect(byRole(menu, 'menuitem', /Open/)!.getAttribute('aria-disabled')).toBeNull();
  });

  it('disables every field inside a write area', async () => {
    const onClick = vi.fn();
    const page = await readOnly(
      <WriteArea>
        <input aria-label="Name" />
        <button type="button" onClick={onClick}>Save</button>
      </WriteArea>,
    );

    await press(button(page.root, 'Save'));

    expect(onClick).not.toHaveBeenCalled();
    expect(page.root.querySelector('input')!.matches(':disabled')).toBe(true);
    expect(page.root.textContent).toContain('plan has ended');
  });
});
