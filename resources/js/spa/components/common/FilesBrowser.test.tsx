// @vitest-environment jsdom
import { act, useState } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { allByRole, byRole, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { FilesTree, FilesTreeEmpty, FilesTreeGroup, FilesTreeTools, FilesUploadBar, FileTypePills } from './FilesBrowser';

function Pills({ onChange }: { onChange: (value: string) => void }) {
  const [value, setValue] = useState<'all' | 'pdf'>('all');
  return (
    <FileTypePills
      label="Type"
      value={value}
      options={[{ value: 'all', label: 'All' }, { value: 'pdf', label: 'PDF' }]}
      onChange={(next) => {
        setValue(next);
        onChange(next);
      }}
    />
  );
}

describe('FilesBrowser', () => {
  it('type pills are one choice: a radio group whose checked pill follows the pick, and a re-press keeps it', async () => {
    const changed = vi.fn();
    const page = await renderPage(<Pills onChange={changed} />, { panel: null });
    const group = byRole(page.root, 'radiogroup', 'Type')!;

    await press(byRole(group, 'radio', 'PDF'));
    expect(byRole(group, 'radio', 'PDF')?.getAttribute('aria-checked')).toBe('true');
    expect(byRole(group, 'radio', 'All')?.getAttribute('aria-checked')).toBe('false');
    await press(byRole(group, 'radio', 'PDF'));
    expect(byRole(group, 'radio', 'PDF')?.getAttribute('aria-checked')).toBe('true');
    expect(changed.mock.calls).toEqual([['pdf']]);
  });

  it('groups toggle with aria-expanded, and the tools run expand and collapse', async () => {
    const toggled = vi.fn();
    const expand = vi.fn();
    const collapse = vi.fn();
    const page = await renderPage(
      <>
        <FilesTreeTools summary="0 of 0 files" expandLabel="Expand all" collapseLabel="Collapse all" onExpand={expand} onCollapse={collapse} />
        <FilesTree title="Patient files" count={0}>
          <FilesTreeGroup title="General" count={0} open onOpenChange={toggled}>
            <FilesTreeEmpty>No files yet</FilesTreeEmpty>
          </FilesTreeGroup>
          <FilesTreeGroup title="Old case" count={0} open={false} onOpenChange={() => undefined} closedLabel="Closed" />
        </FilesTree>
      </>,
      { panel: null },
    );

    const general = byRole(page.root, 'button', /^General/)!;
    expect(general.getAttribute('aria-expanded')).toBe('true');
    expect(byRole(page.root, 'button', /^Old case/)?.textContent).toBe('Old caseClosed0');
    expect(allByRole(page.root, 'listitem').map((item) => item.textContent)).toContain('No files yet');
    await press(general);
    expect(toggled).toHaveBeenCalledWith(false);
    await press(byRole(page.root, 'button', 'Expand all'));
    await press(byRole(page.root, 'button', 'Collapse all'));
    expect(expand).toHaveBeenCalledTimes(1);
    expect(collapse).toHaveBeenCalledTimes(1);
  });

  it('the upload bar labels its select, hands over the picked files and shows progress only while busy', async () => {
    const picked = vi.fn();
    const props = {
      id: 'g', label: 'Upload to', groupLabel: 'Group', group: 'general', groups: [{ value: 'general', label: 'General', count: 2 }],
      onGroupChange: () => undefined, buttonLabel: 'Choose files and upload', busyLabel: 'Uploading…', progress: 40,
      progressLabel: 'Upload progress', accept: '.pdf', onFiles: picked, status: 'Pick a group, then add files.',
    };
    const page = await renderPage(<FilesUploadBar {...props} busy={false} />, { panel: null });

    const select = byRole(page.root, 'combobox', 'Group') as HTMLSelectElement;
    expect(select.labels?.[0]?.textContent).toBe('Upload to');
    expect(select.options[0]?.textContent).toBe('General (2)');
    expect(page.root.querySelector('output')?.textContent).toBe('Pick a group, then add files.');
    expect(byRole(page.root, 'progressbar')).toBeNull();

    const input = page.root.querySelector<HTMLInputElement>('input[type="file"]')!;
    const file = new File(['x'], 'a.pdf');
    Object.defineProperty(input, 'files', { value: [file], configurable: true });
    await act(async () => {
      input.dispatchEvent(new Event('change', { bubbles: true }));
    });
    expect(picked).toHaveBeenCalledWith([file]);
    page.unmount();

    const busy = await renderPage(<FilesUploadBar {...props} busy />, { panel: null });
    expect(byRole(busy.root, 'progressbar')?.getAttribute('aria-valuenow')).toBe('40');
  });
});
