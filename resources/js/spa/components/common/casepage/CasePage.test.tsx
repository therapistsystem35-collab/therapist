// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { allByRole, byRole, hasText, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { CaseAnchorNav, CaseClosedNotice, CaseHeader } from './CasePageParts';
import { CaseAssessRow, CaseBlock, CaseFact, CaseFactValue, CaseFacts, CaseInfoCard } from './CaseInfo';
import { SessionCard, SessionCarousel } from './SessionCarousel';

describe('case page parts', () => {
  it('draws the title as the h1 with its actions, and the closed notice as a status', async () => {
    const page = await renderPage(
      <>
        <CaseHeader title="Knee sprain" actions={<button type="button">Add</button>} />
        <CaseClosedNotice>This case is closed.</CaseClosedNotice>
      </>,
      { panel: null },
    );

    expect(byRole(page.root, 'heading', 'Knee sprain')?.tagName).toBe('H1');
    expect(byRole(page.root, 'button', 'Add')).not.toBeNull();
    expect(byRole(page.root, 'status')?.textContent).toBe('This case is closed.');
  });

  it('lists anchors as links and the rest as buttons', async () => {
    const onSelect = vi.fn();
    const page = await renderPage(
      <CaseAnchorNav label="Case sections" items={[{ id: 'a', label: 'Overview', href: '#a' }, { id: 'b', label: 'Templates', onSelect }]} />,
      { panel: null },
    );

    expect(byRole(page.root, 'link', 'Overview')?.getAttribute('href')).toBe('#a');
    await press(byRole(page.root, 'button', 'Templates'));
    expect(onSelect).toHaveBeenCalledTimes(1);
  });

  it('puts the facts in a list and names the info card', async () => {
    const page = await renderPage(
      <CaseInfoCard label="Case info">
        <CaseFacts>
          <CaseFact label="Cause"><CaseFactValue>Football</CaseFactValue></CaseFact>
          <CaseFact label="Diagnosis" wide><CaseFactValue tone="empty">No diagnosis yet</CaseFactValue></CaseFact>
        </CaseFacts>
      </CaseInfoCard>,
      { panel: null },
    );

    expect(allByRole(byRole(page.root, 'region', 'Case info') as HTMLElement, 'listitem')).toHaveLength(2);
    expect(hasText(page.root, 'No diagnosis yet')).toBe(true);
  });

  it('runs the actions of a block and an assessment row', async () => {
    const edit = vi.fn();
    const fill = vi.fn();
    const page = await renderPage(
      <>
        <CaseBlock label="Notes" actions={<button type="button" onClick={edit}>Edit notes</button>}>Text</CaseBlock>
        <CaseAssessRow name="Knee exam" badge="Not yet filled" meta="Not yet filled" actions={[{ key: 'fill', label: 'Fill', onSelect: fill }]} />
      </>,
      { panel: null },
    );

    await press(byRole(page.root, 'button', 'Edit notes'));
    await press(byRole(page.root, 'button', 'Fill'));
    expect(edit).toHaveBeenCalledTimes(1);
    expect(fill).toHaveBeenCalledTimes(1);
  });
});

describe('SessionCarousel', () => {
  it('is a tab list of cards; the selected one says so, and a click selects', async () => {
    const onSelect = vi.fn();
    const page = await renderPage(
      <SessionCarousel label="Case sessions" previousLabel="Scroll left" nextLabel="Scroll right">
        <SessionCard ordinal="#1" date="May 2, 2026" meta="45 min" active onSelect={() => undefined} />
        <SessionCard ordinal="#2" date="May 9, 2026" meta="30 min" active={false} onSelect={onSelect} />
      </SessionCarousel>,
      { panel: null },
    );

    expect(byRole(page.root, 'tablist', 'Case sessions')).not.toBeNull();
    const [first, second] = allByRole(page.root, 'tab');
    expect(first.getAttribute('aria-selected')).toBe('true');
    expect(second.getAttribute('aria-selected')).toBe('false');
    await press(second);
    expect(onSelect).toHaveBeenCalledTimes(1);
    expect(byRole(page.root, 'button', 'Scroll left')).not.toBeNull();
    expect(byRole(page.root, 'button', 'Scroll right')).not.toBeNull();
  });
});
