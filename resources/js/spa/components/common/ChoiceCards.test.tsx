// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byRole, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { FileTextIcon, FolderOpenIcon } from '@/components/common/icons';
import { ChoiceCards } from './ChoiceCards';

const options = [
  { value: 'full', icon: FileTextIcon, title: 'Full record', description: 'All sections & history' },
  { value: 'cases', icon: FolderOpenIcon, title: 'Cases only', description: 'Sessions & notes' },
];

describe('ChoiceCards', () => {
  it('is a named radio group: each card named by its title, described by its line, the chosen one checked', async () => {
    const page = await renderPage(<ChoiceCards label="Export scope" value="full" onChange={() => undefined} options={options} />);

    expect(byRole(page.root, 'radiogroup', 'Export scope')).not.toBeNull();
    const full = byRole(page.root, 'radio', 'Full record');
    expect(full?.getAttribute('aria-checked')).toBe('true');
    expect(document.getElementById(full?.getAttribute('aria-describedby') ?? '')?.textContent).toBe('All sections & history');
    expect(byRole(page.root, 'radio', 'Cases only')?.getAttribute('aria-checked')).toBe('false');
  });

  it('reports the card picked', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<ChoiceCards label="Export scope" value="full" onChange={onChange} options={options} />);

    await press(byRole(page.root, 'radio', 'Cases only'));

    expect(onChange).toHaveBeenCalledWith('cases');
  });
});
