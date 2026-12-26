// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { byRole, textOf } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { InfoActions, InfoGroup, InfoGroups } from './InfoGroup';
import { InlineLink } from './InlineLink';

describe('InfoGroup', () => {
  it('titles a box of label and value rows, and marks an empty value with a dash', async () => {
    const page = await renderPage(
      <InfoGroups>
        <InfoGroup
          title="Identity"
          rows={[
            { label: 'File number', value: 'P-0015' },
            { label: 'Age', value: null },
            { label: 'Date of birth', value: '' },
            { label: 'Phone', value: <InlineLink variant="info" href="tel:+96181995000">+961 81 995 000</InlineLink> },
          ]}
        />
        <InfoActions label="Patient shortcuts">
          <button type="button">Cases</button>
        </InfoActions>
      </InfoGroups>,
      { panel: null },
    );

    expect(byRole(page.root, 'heading', 'Identity')?.tagName).toBe('H3');
    const terms = Array.from(page.root.querySelectorAll('dt')).map((term) => textOf(term));
    const values = Array.from(page.root.querySelectorAll('dd'));
    expect(terms).toEqual(['File number', 'Age', 'Date of birth', 'Phone']);
    expect(values.map((value) => textOf(value))).toEqual(['P-0015', '—', '—', '+961 81 995 000']);
    expect(values.map((value) => value.hasAttribute('data-empty'))).toEqual([false, true, true, false]);
    expect(byRole(page.root, 'link', '+961 81 995 000')?.getAttribute('href')).toBe('tel:+96181995000');
    expect(byRole(byRole(page.root, 'group', 'Patient shortcuts') as HTMLElement, 'button', 'Cases')).not.toBeNull();
  });
});
