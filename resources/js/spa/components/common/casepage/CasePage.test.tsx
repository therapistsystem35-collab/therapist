// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { allByRole, byRole, hasText, press, textOf } from '@/test/dom';
import { mockMedia } from '@/test/media';
import { renderPage } from '@/test/renderPage';
import { Tabs } from '@/components/common/Tabs';
import { CaseClosedNotice, CaseHeader, CaseMetaSeparator, CaseStickyScope } from './CasePageParts';
import { CaseEmptyLine, CaseMissingLine, CaseReadField, CaseReadList, CaseTabGrid, PainMapThumbButton } from './CaseRead';
import { CaseSessionList, CaseSessionNav, CaseSessionRow, CaseSessionView, CaseSplitView, scrollUnderCaseHeader } from './CaseSessionList';
import { PainProgressionCard } from './PainProgressionCard';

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
});

describe('CaseHeader', () => {
  let restore: (() => void) | undefined;
  afterEach(() => {
    restore?.();
    restore = undefined;
  });

  const meta = (
    <>
      <span>Moderate</span>
      <CaseMetaSeparator />
      <span>Lower back</span>
    </>
  );

  it('draws the h1, the status, the meta line and the end actions inside the sticky header from 768px', async () => {
    restore = mockMedia([], 1280);
    const add = vi.fn();
    const page = await renderPage(
      <CaseHeader title="Knee sprain" status={<span>Open</span>} meta={meta} actions={<button type="button" onClick={add}>Add session</button>} />,
      { panel: null },
    );

    const heading = byRole(page.root, 'heading', 'Knee sprain')!;
    expect(heading.tagName).toBe('H1');
    const header = heading.closest('header')!;
    expect(hasText(header, 'Open')).toBe(true);
    expect(textOf(header.querySelector('[data-case-meta]'))).toBe('Moderate · Lower back');
    expect(header.querySelector('[data-case-meta] [aria-hidden="true"]')?.textContent).toBe('·');
    await press(byRole(header, 'button', 'Add session'));
    expect(add).toHaveBeenCalledTimes(1);
  });

  it('below 768px keeps only the title row sticky: the meta line follows the header, once', async () => {
    restore = mockMedia(['(max-width: 767px)'], 390);
    const page = await renderPage(<CaseHeader title="Knee sprain" meta={meta} />, { panel: null });

    const header = byRole(page.root, 'heading', 'Knee sprain')!.closest('header')!;
    expect(header.querySelector('[data-case-meta]')).toBeNull();
    expect(page.root.querySelectorAll('[data-case-meta]')).toHaveLength(1);
    expect(header.nextElementSibling?.hasAttribute('data-case-meta')).toBe(true);
  });

  it('leaves out the slots it is not given', async () => {
    const page = await renderPage(<CaseHeader title="Knee sprain" />, { panel: null });

    expect(page.root.querySelector('[data-case-meta]')).toBeNull();
    expect(allByRole(page.root, 'button')).toHaveLength(0);
  });

  it('publishes its height on the sticky scope, for the tab bar under it', async () => {
    const height = Object.getOwnPropertyDescriptor(HTMLElement.prototype, 'offsetHeight');
    Object.defineProperty(HTMLElement.prototype, 'offsetHeight', { configurable: true, get: () => 72 });
    try {
      const page = await renderPage(
        <CaseStickyScope>
          <CaseHeader title="Knee sprain" />
          <Tabs appearance="underline" sticky tabs={[{ id: 'overview', label: 'Overview' }]} value="overview" onChange={() => undefined} label="Case sections">
            <p>Overview panel</p>
          </Tabs>
        </CaseStickyScope>,
        { panel: null },
      );

      const scope = page.root.querySelector<HTMLElement>('[data-case-sticky-scope]')!;
      expect(scope.style.getPropertyValue('--sticky-header-h')).toBe('72px');
      expect(scope.contains(byRole(page.root, 'tablist', 'Case sections'))).toBe(true);
      page.unmount();
      expect(scope.style.getPropertyValue('--sticky-header-h')).toBe('');
    } finally {
      if (height !== undefined) {
        Object.defineProperty(HTMLElement.prototype, 'offsetHeight', height);
      }
    }
  });
});

describe('CaseRead', () => {
  it('puts the main column before the side column, and draws one column with no side', async () => {
    const page = await renderPage(<CaseTabGrid main={<p>Pain trend</p>} side={<p>Last session</p>} />, { panel: null });
    expect(textOf(page.root)).toBe('Pain trendLast session');
    page.unmount();

    const halves = await renderPage(<CaseTabGrid from="xl" split="halves" main={<p>Referral</p>} side={<p>Activities</p>} />, { panel: null });
    expect(textOf(halves.root)).toBe('ReferralActivities');
    halves.unmount();

    const single = await renderPage(<CaseTabGrid main={<p>To do</p>} />, { panel: null });
    expect(single.root.querySelector('p')?.parentElement?.parentElement?.children).toHaveLength(1);
  });

  it('reads a field as a term and its value, line breaks kept', async () => {
    const page = await renderPage(
      <CaseReadList>
        <CaseReadField label="Referred by">{'Dr. Salem\nOrthopaedics'}</CaseReadField>
      </CaseReadList>,
      { panel: null },
    );

    const term = page.root.querySelector('dl dt')!;
    expect(term.textContent).toBe('Referred by');
    expect(term.nextElementSibling?.tagName).toBe('DD');
    expect(term.nextElementSibling?.textContent).toBe('Dr. Salem\nOrthopaedics');
  });

  it('reads fields in two columns when asked, a wide field still a term and its value', async () => {
    const page = await renderPage(
      <CaseReadList columns={2}>
        <CaseReadField label="Referred by">Dr. Salem</CaseReadField>
        <CaseReadField label="Chief complaint" wide>Knee gave way on the stairs</CaseReadField>
      </CaseReadList>,
      { panel: null },
    );

    expect([...page.root.querySelectorAll('dl dt')].map((term) => term.textContent)).toEqual(['Referred by', 'Chief complaint']);
    expect([...page.root.querySelectorAll('dl dd')].map((value) => value.textContent)).toEqual(['Dr. Salem', 'Knee gave way on the stairs']);
  });

  it('collapses empty fields into one line with an optional named action', async () => {
    const add = vi.fn();
    const page = await renderPage(
      <>
        <CaseEmptyLine action="Add" actionLabel="Add referral details" onAction={add}>3 fields empty</CaseEmptyLine>
        <CaseEmptyLine action="Add">1 field empty</CaseEmptyLine>
      </>,
      { panel: null },
    );

    expect(hasText(page.root, '3 fields empty')).toBe(true);
    expect(hasText(page.root, '1 field empty')).toBe(true);
    expect(allByRole(page.root, 'button')).toHaveLength(1);
    await press(byRole(page.root, 'button', 'Add referral details'));
    expect(add).toHaveBeenCalledTimes(1);
  });

  it('shows missing fields as a warning badge, with the action only when there is one', async () => {
    const add = vi.fn();
    const page = await renderPage(
      <>
        <CaseMissingLine action="Add" actionLabel="Add referral details" onAction={add}>3 fields empty</CaseMissingLine>
        <CaseMissingLine>1 field empty</CaseMissingLine>
      </>,
      { panel: null },
    );

    expect([...page.root.querySelectorAll('[data-slot="badge"]')].map((badge) => badge.textContent)).toEqual(['3 fields empty', '1 field empty']);
    expect(allByRole(page.root, 'button')).toHaveLength(1);
    await press(byRole(page.root, 'button', 'Add referral details'));
    expect(add).toHaveBeenCalledTimes(1);
  });

  it('opens the pain map from the thumbnail', async () => {
    const open = vi.fn();
    const page = await renderPage(
      <PainMapThumbButton label="Open pain map" caption="3 points marked" onClick={open}>
        <img alt="" />
      </PainMapThumbButton>,
      { panel: null },
    );

    await press(byRole(page.root, 'button', 'Open pain map'));
    expect(open).toHaveBeenCalledTimes(1);
    expect(hasText(page.root, '3 points marked')).toBe(true);
  });
});

describe('CaseSessionList', () => {
  const row = (number: number, selected: boolean, onClick = () => undefined, focusOnMount = false) => (
    <CaseSessionRow
      key={number}
      selected={selected}
      label={`#${number}, May ${number}, 2026, 45 min, Pain before 4, after 2`}
      number={`#${number}`}
      date={`May ${number}, 2026`}
      duration="45 min"
      pain={<span>4 → 2</span>}
      focusOnMount={focusOnMount}
      onClick={onClick}
    />
  );

  it('draws one named list of rows, each row one button, the open one marked current', async () => {
    const pick = vi.fn();
    const page = await renderPage(<CaseSessionList label="Sessions">{[row(2, true), row(1, false, pick)]}</CaseSessionList>, { panel: null });

    const list = byRole(page.root, 'list', 'Sessions')!;
    expect(allByRole(list, 'listitem')).toHaveLength(2);
    const buttons = allByRole(list, 'button');
    expect(buttons.map((button) => button.getAttribute('aria-current'))).toEqual(['true', null]);
    expect(textOf(buttons[0])).toContain('#2');
    await press(byRole(list, 'button', /^#1,/));
    expect(pick).toHaveBeenCalledTimes(1);
  });

  it('gives focus back to the row asked for, as it mounts', async () => {
    const page = await renderPage(<CaseSessionList label="Sessions">{[row(2, false), row(1, false, undefined, true)]}</CaseSessionList>, { panel: null });

    expect(document.activeElement).toBe(byRole(page.root, 'button', /^#1,/));
  });

  it('puts the list beside the session in the split view, and the bar above the session in the one-pane view', async () => {
    const back = vi.fn();
    const page = await renderPage(
      <>
        <CaseSplitView list={<p>List</p>}>
          <p>Session</p>
        </CaseSplitView>
        <CaseSessionView nav={<CaseSessionNav label="Session navigation" back={<button type="button" onClick={back}>Back to sessions</button>}><button type="button">Next</button></CaseSessionNav>}>
          <p>Session 7</p>
        </CaseSessionView>
      </>,
      { panel: null },
    );

    expect(textOf(page.root)).toBe('ListSessionBack to sessionsNextSession 7');
    const nav = byRole(page.root, 'navigation', 'Session navigation')!;
    await press(byRole(nav, 'button', 'Back to sessions'));
    expect(back).toHaveBeenCalledTimes(1);
  });

  it('scrolls the shell so a target sits under the sticky header and tab bar, and the whole one-pane view with its bar', async () => {
    const page = await renderPage(
      <div data-shell-body="">
        <div data-case-sticky-scope="">
          <div data-sticky="">tabs</div>
          <h2 tabIndex={-1}>Split heading</h2>
          <CaseSessionView nav={<p>Bar</p>}>
            <h2 tabIndex={-1}>One-pane heading</h2>
          </CaseSessionView>
        </div>
      </div>,
      { panel: null },
    );
    const scroller = page.root.querySelector<HTMLElement>('[data-shell-body]')!;
    const scope = page.root.querySelector<HTMLElement>('[data-case-sticky-scope]')!;
    scope.style.setProperty('--sticky-header-h', '60px');
    Object.defineProperty(page.root.querySelector('[data-sticky]'), 'offsetHeight', { configurable: true, value: 45 });
    const top = (element: Element, value: number) => {
      element.getBoundingClientRect = () => ({ top: value }) as DOMRect;
    };
    top(scroller, 50);
    top(byRole(page.root, 'heading', 'Split heading')!, 650);
    top(page.root.querySelector('[data-case-session-view]')!, 900);
    scroller.scrollTop = 100;

    scrollUnderCaseHeader(byRole(page.root, 'heading', 'Split heading')!);
    expect(scroller.scrollTop).toBe(100 + 650 - 50 - (60 + 45 + 16));

    scroller.scrollTop = 0;
    scrollUnderCaseHeader(byRole(page.root, 'heading', 'One-pane heading')!);
    expect(scroller.scrollTop).toBe(900 - 50 - (60 + 45 + 16));
  });
});

describe('PainProgressionCard', () => {
  it('shows the one-line summary above the chart area, and the empty state without a chart', async () => {
    const page = await renderPage(
      <PainProgressionCard
        summary="Pain 7 to 0 across 7 sessions"
        chartLabel="Pain chart"
        points={[]}
        hasChart={false}
        labels={{ before: 'Before', after: 'After', progression: (value) => value }}
        empty={<p>Log two sessions with pain levels to see the trend.</p>}
      />,
      { panel: null },
    );

    expect(textOf(page.root)).toBe('Pain 7 to 0 across 7 sessionsLog two sessions with pain levels to see the trend.');
    expect(byRole(page.root, 'img', 'Pain chart')).toBeNull();
  });
});
