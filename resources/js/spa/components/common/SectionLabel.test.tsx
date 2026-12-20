// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { byRole } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { ModalSection, SectionDivider, SectionLabel } from './SectionLabel';

describe('SectionLabel', () => {
  it('renders an h3 by default, in the modal look', async () => {
    const page = await renderPage(<SectionLabel>Visit</SectionLabel>, { panel: null });
    const heading = byRole(page.root, 'heading', 'Visit');

    expect(heading?.tagName).toBe('H3');
    expect(heading?.className).toContain('text-label-section');
  });

  it('takes the element and the variant', async () => {
    const page = await renderPage(<SectionLabel as="h2" variant="page">Records</SectionLabel>, { panel: null });
    const heading = byRole(page.root, 'heading', 'Records');

    expect(heading?.tagName).toBe('H2');
    expect(heading?.className).toContain('text-label-heading');
  });

  it('labels a ModalSection by its label and draws a separator', async () => {
    const page = await renderPage(
      <>
        <ModalSection label="Symptoms" labelId="symptoms"><p>Body</p></ModalSection>
        <SectionDivider />
      </>,
      { panel: null },
    );

    expect(byRole(page.root, 'region', 'Symptoms')).not.toBeNull();
    expect(byRole(page.root, 'separator')).not.toBeNull();
  });
});
