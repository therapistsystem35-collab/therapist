// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { byRole, hasText } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { SettingsCard } from './SettingsCard';
import { Subsection } from './Subsection';

describe('SettingsCard', () => {
  it('shows the title, description, tip, header actions, fields and actions', async () => {
    const page = await renderPage(
      <SettingsCard title="Locations" description="Where you see patients" tip={<span>tip</span>} headerActions={<button type="button">Add location</button>} actions={<button type="button">Save</button>}>
        <p>Fields</p>
      </SettingsCard>,
    );

    expect(byRole(page.root, 'heading', 'Locations')).not.toBeNull();
    for (const text of ['Where you see patients', 'tip', 'Fields']) {
      expect(hasText(page.root, text)).toBe(true);
    }
    expect(byRole(page.root, 'button', 'Add location')).not.toBeNull();
    expect(byRole(page.root, 'button', 'Save')).not.toBeNull();
  });

  it('splits from 1440px by default and stays stacked with layout="stacked"', async () => {
    const split = await renderPage(<SettingsCard title="A">x</SettingsCard>);
    expect(split.root.querySelector('section')?.className).toContain('min-[1440px]:grid-cols-[13rem_minmax(0,1fr)]');

    split.unmount();
    const stacked = await renderPage(<SettingsCard title="B" layout="stacked">x</SettingsCard>);
    expect(stacked.root.querySelector('section')?.className).not.toContain('1440px');
  });

  it('draws a divider above a divided Subsection only', async () => {
    const page = await renderPage(
      <div>
        <Subsection title="Plain">a</Subsection>
        <Subsection title="Divided" divided>b</Subsection>
      </div>,
    );
    const sections = page.root.querySelectorAll('section');
    expect(sections[0]?.className).not.toContain('border-t');
    expect(sections[1]?.className).toContain('border-t');
  });
});
