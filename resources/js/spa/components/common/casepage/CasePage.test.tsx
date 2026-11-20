// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { allByRole, byRole, hasText, press, textOf } from '@/test/dom';
import { mockMedia } from '@/test/media';
import { renderPage } from '@/test/renderPage';
import { Tabs } from '@/components/common/Tabs';
import { CaseClosedNotice, CaseHeader, CaseMetaItems, CaseMetaSeparator, CaseStickyScope } from './CasePageParts';
import { CaseCardTitle, CaseEmptyLine, CaseMissingLine, CaseTabGrid, PainMapSeverityLegend, PainMapThumbButton } from './CaseRead';
import { CaseDischargeDraft } from './CaseDischargeDraft';
import { CaseFactsLine, CaseField, CaseFieldEmpty, CaseFieldGroup, CaseFieldGroups, CaseFieldItems, CaseFieldList } from './CaseFieldList';
import { CaseLongText } from './CaseLongText';
import { CaseNoteText } from './CaseNoteText';
import { UserIcon } from '@/components/common/icons';
import { CaseOverviewGrid } from './CaseOverviewGrid';
import { CaseSafetyBanner } from './CaseSafetyBanner';
import { hoistAlerts, parseNotes } from './caseText';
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

    const thirds = await renderPage(<CaseTabGrid from="xl" split="two-thirds" main={<p>Referral</p>} side={<p>Activities</p>} />, { panel: null });
    expect(textOf(thirds.root)).toBe('ReferralActivities');
    thirds.unmount();

    const single = await renderPage(<CaseTabGrid main={<p>To do</p>} />, { panel: null });
    expect(single.root.querySelector('p')?.parentElement?.parentElement?.children).toHaveLength(1);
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

const LABELS = {
  precautions: ['Precautions', 'Contraindications'],
  red_flags: ['Red flags'],
  goals: ['Goals'],
  plan: ['Plan', 'Home programme'],
};
const TITLES = { precautions: 'Precautions', red_flags: 'Red flags', goals: 'Goals' };

describe('case field list', () => {
  it('reads a field as a term and its value, line breaks kept, in one paragraph', async () => {
    const page = await renderPage(
      <CaseFieldList>
        <CaseField label="Referred by">
          <CaseLongText text={'Dr. Salem\nOrthopaedics'} />
        </CaseField>
      </CaseFieldList>,
      { panel: null },
    );

    const term = page.root.querySelector('dl dt')!;
    expect(term.textContent).toBe('Referred by');
    expect(term.nextElementSibling?.tagName).toBe('DD');
    expect(term.nextElementSibling?.querySelectorAll('p')).toHaveLength(1);
    expect(term.nextElementSibling?.textContent).toBe('Dr. Salem\nOrthopaedics');
  });

  it('draws rows in order, the lead value never clamped', async () => {
    const page = await renderPage(
      <CaseFieldList>
        <CaseField label="Diagnosis"><CaseLongText text="One" lead /></CaseField>
        <CaseField label="Cause"><CaseLongText text="Two" /></CaseField>
      </CaseFieldList>,
      { panel: null },
    );

    const rows = [...page.root.querySelectorAll('[data-slot="case-field"]')];
    expect(rows.map((row) => row.querySelector('dt')?.textContent)).toEqual(['Diagnosis', 'Cause']);
    expect(rows[0]?.querySelector('[data-case-lead]')).not.toBeNull();
    expect(rows[0]?.querySelector('[data-case-clamp]')).toBeNull();
    expect(rows[1]?.querySelector('[data-case-clamp]')).not.toBeNull();
  });

  it('keeps compact rows in order', async () => {
    const page = await renderPage(
      <CaseFieldList density="compact">
        <CaseField label="Work">One</CaseField>
        <CaseField label="Personal">Two</CaseField>
      </CaseFieldList>,
      { panel: null },
    );

    expect([...page.root.querySelectorAll('dt')].map((term) => term.textContent)).toEqual(['Work', 'Personal']);
  });

  it('draws facts as term and value pairs, items as a list, and an empty value with its action only when it can act', async () => {
    const add = vi.fn();
    const page = await renderPage(
      <>
        <CaseFactsLine items={[{ label: 'Referred by', value: 'Dr. Salem' }, { label: 'Date', value: 'May 01' }]} />
        <CaseFieldItems items={['A', 'B', 'C']} />
        <CaseFieldEmpty hint="Fill an exam first" action="Add" actionLabel="Add cause" onAction={add}>Not set</CaseFieldEmpty>
        <CaseFieldEmpty action="Add" actionLabel="Add other">Nothing</CaseFieldEmpty>
      </>,
      { panel: null },
    );

    expect([...page.root.querySelectorAll('[data-slot="case-facts"] dt')].map((term) => term.textContent)).toEqual(['Referred by', 'Date']);
    expect([...page.root.querySelectorAll('[data-slot="case-facts"] dd')].map((value) => value.textContent)).toEqual(['Dr. Salem', 'May 01']);
    expect(page.root.querySelector('[data-slot="case-facts"] svg')).toBeNull();
    expect(page.root.querySelectorAll('li')).toHaveLength(3);
    expect(hasText(page.root, 'Fill an exam first')).toBe(true);
    expect(byRole(page.root, 'button', 'Add other')).toBeNull();
    await press(byRole(page.root, 'button', 'Add cause'));
    expect(add).toHaveBeenCalledTimes(1);
  });
});

describe('CaseLongText', () => {
  const withScrollHeight = async (height: number, run: () => Promise<void>) => {
    const scroll = Object.getOwnPropertyDescriptor(HTMLElement.prototype, 'scrollHeight');
    Object.defineProperty(HTMLElement.prototype, 'scrollHeight', { configurable: true, get: () => height });
    try {
      await run();
    } finally {
      if (scroll) Object.defineProperty(HTMLElement.prototype, 'scrollHeight', scroll);
      else Reflect.deleteProperty(HTMLElement.prototype, 'scrollHeight');
    }
  };

  it('draws a blank line as a paragraph gap, and clamps long text behind Show more and Show less', async () => {
    await withScrollHeight(400, async () => {
      const page = await renderPage(<CaseLongText text={'a\n\nb'} />, { panel: null });

      expect(page.root.querySelectorAll('p')).toHaveLength(2);
      expect(page.root.querySelector('[data-clamped]')).not.toBeNull();
      const more = byRole(page.root, 'button', 'Show more');
      expect(more).not.toBeNull();
      await press(more);
      const less = byRole(page.root, 'button', 'Show less');
      expect(less?.getAttribute('aria-expanded')).toBe('true');
    });
  });

  it('shows text whole, with no toggle, when fewer than three lines would be hidden', async () => {
    await withScrollHeight(250, async () => {
      const page = await renderPage(<CaseLongText text="a" />, { panel: null });

      expect(byRole(page.root, 'button', 'Show more')).toBeNull();
      expect(page.root.querySelector('[data-clamped]')).toBeNull();
    });
  });

  it('never clamps a lead text', async () => {
    await withScrollHeight(400, async () => {
      const page = await renderPage(<CaseLongText text="a" lead />, { panel: null });

      expect(byRole(page.root, 'button', 'Show more')).toBeNull();
      expect(page.root.querySelector('[data-case-clamp]')).toBeNull();
    });
  });
});

describe('CaseNoteText', () => {
  it('draws red flags and precautions first and untinted blocks after, outside any clamp', async () => {
    const page = await renderPage(
      <CaseNoteText text={'Seen today.\n\nHome programme: quads daily\n\nRed flags: none\nPrecautions: no squats'} labels={LABELS} titles={TITLES} />,
      { panel: null },
    );

    const titles = [...page.root.querySelectorAll('[data-note-title]')].map((title) => title.textContent);
    expect(titles).toEqual(['Red flags', 'Precautions', 'Home programme']);
    const alert = page.root.querySelector('[data-note-block="red_flags"]')!;
    expect(alert.hasAttribute('data-note-alert')).toBe(true);
    expect(alert.closest('[data-case-clamp]')).toBeNull();
    const plan = page.root.querySelector('[data-note-block="plan"]')!;
    expect(plan.hasAttribute('data-note-alert')).toBe(false);
    expect(plan.querySelector('[data-case-clamp]')).not.toBeNull();
    expect(page.root.querySelector('[data-note-block]')?.getAttribute('data-note-block')).toBe('red_flags');
  });

  it('never clamps goals, and titles a precautions alias as typed', async () => {
    const goals = await renderPage(<CaseNoteText text="Goals: walk 5 km" labels={LABELS} titles={TITLES} />, { panel: null });
    const block = goals.root.querySelector('[data-note-block="goals"]')!;
    expect(block.querySelector('[data-note-title]')?.textContent).toBe('Goals');
    expect(block.querySelector('[data-case-clamp]')).toBeNull();
    goals.unmount();

    const alias = await renderPage(<CaseNoteText text="Contraindications: no ultrasound" labels={LABELS} titles={TITLES} />, { panel: null });
    expect(alias.root.querySelector('[data-note-title]')?.textContent).toBe('Contraindications');
    alias.unmount();

    const plain = await renderPage(<CaseNoteText text="precautions: x" labels={LABELS} titles={TITLES} />, { panel: null });
    expect(plain.root.querySelector('[data-note-title]')?.textContent).toBe('Precautions');
  });

  it('draws the blocks it is given as they are', async () => {
    const { rest } = hoistAlerts(parseNotes('Red flags: none\nPlan: rest', LABELS));
    const page = await renderPage(<CaseNoteText blocks={rest} titles={TITLES} />, { panel: null });

    expect(page.root.querySelector('[data-note-alert]')).toBeNull();
    expect([...page.root.querySelectorAll('[data-note-title]')].map((title) => title.textContent)).toEqual(['Plan']);
  });

  it('draws a short label in semibold, and no clamp when asked not to', async () => {
    const page = await renderPage(<CaseNoteText text="Pain: 4 of 10" labels={LABELS} titles={TITLES} clamp={false} />, { panel: null });

    expect(page.root.querySelector('strong')?.textContent).toBe('Pain:');
    expect(page.root.querySelector('[data-case-clamp]')).toBeNull();
  });
});

describe('CaseSafetyBanner', () => {
  it('lists the safety blocks with one Edit action, never clamped', async () => {
    const { alerts } = hoistAlerts(parseNotes('Red flags: none\nContraindications: no squats\nPlan: x', LABELS));
    const page = await renderPage(
      <CaseSafetyBanner blocks={alerts} titles={TITLES} label="Safety notes" action={<button type="button">Edit</button>} />,
      { panel: null },
    );

    const region = byRole(page.root, 'region', 'Safety notes')!;
    expect([...region.querySelectorAll('[data-note-title]')].map((title) => title.textContent)).toEqual(['Red flags', 'Contraindications']);
    expect(region.textContent).not.toContain('Plan');
    expect(allByRole(region, 'button', 'Edit')).toHaveLength(1);
    expect(region.querySelector('[data-note-block]')?.querySelector('button')).not.toBeNull();
    expect(byRole(region, 'button', 'Show more')).toBeNull();
    expect(region.querySelector('[data-case-clamp]')).toBeNull();
  });

  it('draws nothing when the notes hold no safety block', async () => {
    const page = await renderPage(<CaseSafetyBanner blocks={parseNotes('Plan: x', LABELS)} titles={TITLES} label="Safety notes" />, { panel: null });

    expect(page.root.querySelector('[data-slot="case-safety-banner"]')).toBeNull();
  });
});

describe('CaseFieldGroups', () => {
  it('draws each group under its subheading, skips empty ones and renders nothing when none', async () => {
    const both = await renderPage(
      <CaseFieldGroups>
        <CaseFieldGroup title="Referral"><p>A</p></CaseFieldGroup>
        <CaseFieldGroup title="Medical history"><p>B</p></CaseFieldGroup>
      </CaseFieldGroups>,
      { panel: null },
    );
    expect([...both.root.querySelectorAll('h3')].map((heading) => heading.textContent)).toEqual(['Referral', 'Medical history']);
    both.unmount();

    const one = await renderPage(
      <CaseFieldGroups>
        {null}
        <CaseFieldGroup title="Medical history"><p>B</p></CaseFieldGroup>
      </CaseFieldGroups>,
      { panel: null },
    );
    expect([...one.root.querySelectorAll('h3')].map((heading) => heading.textContent)).toEqual(['Medical history']);
    one.unmount();

    const none = await renderPage(<CaseFieldGroups>{null}</CaseFieldGroups>, { panel: null });
    expect(none.root.querySelector('[data-slot="case-field-groups"]')).toBeNull();
  });
});

describe('CaseDischargeDraft', () => {
  it('shows a Draft badge, the first sentence and Edit, and expands in place with View and Hide', async () => {
    const page = await renderPage(
      <CaseDischargeDraft
        text="Back to sport. Review in six weeks."
        draftLabel="Draft"
        viewText="View"
        viewLabel="View discharge summary"
        hideText="Hide"
        hideLabel="Hide discharge summary"
        edit={<button type="button">Edit</button>}
        labels={LABELS}
        titles={TITLES}
      />,
      { panel: null },
    );

    expect(hasText(page.root, 'Draft')).toBe(true);
    expect(hasText(page.root, 'Back to sport.')).toBe(true);
    expect(hasText(page.root, 'Review in six weeks.')).toBe(false);
    expect(byRole(page.root, 'button', 'Edit')).not.toBeNull();
    await press(byRole(page.root, 'button', 'View discharge summary'));
    expect(byRole(page.root, 'button', 'Hide discharge summary')?.getAttribute('aria-expanded')).toBe('true');
    expect(hasText(page.root, 'Review in six weeks.')).toBe(true);
    await press(byRole(page.root, 'button', 'Hide discharge summary'));
    expect(byRole(page.root, 'button', 'View discharge summary')).not.toBeNull();
  });
});

describe('CaseCardTitle', () => {
  it('draws the icon well and keeps the title text exact', async () => {
    const page = await renderPage(<CaseCardTitle icon={UserIcon}>Discharge summary</CaseCardTitle>, { panel: null });

    expect(page.root.querySelector('[data-tone]')).toBeNull();
    expect(page.root.querySelector('span[aria-hidden="true"] svg')).not.toBeNull();
    expect(byRole(page.root, 'heading', 'Discharge summary')?.textContent).toBe('Discharge summary');
  });
});

describe('CaseMetaItems', () => {
  it('draws the severity dot before its text without changing the line text', async () => {
    const page = await renderPage(
      <CaseHeader title="Knee sprain" meta={<CaseMetaItems items={[{ text: 'Sprain' }, { text: 'Mild severity', severity: 'mild' }, { text: 'Knee' }]} />} />,
      { panel: null },
    );

    expect(textOf(page.root.querySelector('[data-case-meta]'))).toBe('Sprain · Mild severity · Knee');
    expect(page.root.querySelectorAll('[data-case-meta-dot][aria-hidden="true"]')).toHaveLength(1);
  });

  it('draws no dot for an unknown severity', async () => {
    const other = await renderPage(<CaseHeader title="Knee sprain" meta={<CaseMetaItems items={[{ text: 'Odd', severity: 'unknown' }]} />} />, { panel: null });
    expect(other.root.querySelector('[data-case-meta-dot]')).toBeNull();
  });
});

describe('CaseOverviewGrid', () => {
  it('keeps the order trend, side, summary, notes, discharge', async () => {
    const page = await renderPage(
      <CaseOverviewGrid trend={<p>T</p>} side={<p>S</p>} summary={<p>U</p>} notes={<p>N</p>} discharge={<p>D</p>} />,
      { panel: null },
    );

    expect(textOf(page.root)).toBe('TSUND');
    page.unmount();

    const withBanner = await renderPage(
      <CaseOverviewGrid banner={<p>B</p>} trend={<p>T</p>} side={<p>S</p>} summary={<p>U</p>} notes={<p>N</p>} discharge={<p>D</p>} />,
      { panel: null },
    );
    expect(textOf(withBanner.root)).toBe('BTSUND');
  });
});

describe('PainMapSeverityLegend', () => {
  it('lists each severity label with its count, in order', async () => {
    const page = await renderPage(
      <PainMapSeverityLegend items={[{ severity: 'mild', label: 'Mild', count: 2 }, { severity: 'severe', label: 'Severe', count: 1 }]} />,
      { panel: null },
    );

    expect(textOf(page.root)).toBe('Mild2Severe1');
  });
});

describe('PainProgressionCard fill', () => {
  it('still draws the chart image when it fills its parent', async () => {
    const page = await renderPage(
      <PainProgressionCard
        chartLabel="Pain chart"
        points={[{ label: 'May 01', ordinal: 1, before: 5, after: 3, progression: null }, { label: 'May 08', ordinal: 2, before: 4, after: 2, progression: null }]}
        hasChart
        labels={{ before: 'Before', after: 'After', progression: (value) => value }}
        empty={<p>Empty</p>}
        fill
      />,
      { panel: null },
    );

    expect(byRole(page.root, 'img', 'Pain chart')).not.toBeNull();
  });
});
