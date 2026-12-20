// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byRole, hasText, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { AttentionTable, type AttentionRow, type AttentionTableLabels } from './AttentionTable';
import { BarList } from './BarList';
import { CompletionSummary } from './CompletionSummary';
import { InsightPage } from './InsightLayout';
import { PainChangeBars, PainChangeTiles } from './PainChange';

vi.mock('@/components/common/canvas/charts/ChartJs', () => ({ ChartJs: () => <div data-chart="" /> }));

const labels: AttentionTableLabels = {
  patient: 'Patient',
  lastActivity: 'Last activity',
  days: 'Days since activity',
  openCases: 'Open cases',
  actions: 'Actions',
  book: 'Book',
  noVisits: 'No visits yet',
  empty: 'Everyone is booked',
};

const row = (overrides: Partial<AttentionRow> = {}): AttentionRow => ({
  key: 'a',
  name: 'Rana Haddad',
  initials: 'RH',
  to: '/physio-dashboard/patients/profile?patient_id=a',
  lastActivity: 'Oct 02, 2026',
  days: 40,
  daysText: '40 days',
  openCases: 1,
  openText: '1 open',
  bookLabel: 'Book an appointment for Rana Haddad',
  onBook: () => undefined,
  ...overrides,
});

describe('AttentionTable', () => {
  it('draws the five columns, a profile link and a Book button that calls back with its row', async () => {
    const onBook = vi.fn();
    const page = await renderPage(<AttentionTable rows={[row({ onBook })]} labels={labels} />, { panel: 'physio' });

    expect(Array.from(page.root.querySelectorAll('th')).map((head) => head.textContent)).toEqual(['Patient', 'Last activity', 'Days since activity', 'Open cases', 'Actions']);
    expect(byRole(page.root, 'link', 'Rana Haddad')?.getAttribute('href')).toBe('/physio-dashboard/patients/profile?patient_id=a');
    await press(byRole(page.root, 'button', 'Book an appointment for Rana Haddad'));
    expect(onBook).toHaveBeenCalledTimes(1);
  });

  it('says there were no visits, and reads a zero open count as muted text', async () => {
    const page = await renderPage(<AttentionTable rows={[row({ lastActivity: null, openCases: 0, openText: '0 open' })]} labels={labels} footnote="Showing the 1 longest-waiting of 3" />, { panel: 'physio' });

    expect(hasText(page.root, 'No visits yet')).toBe(true);
    expect(hasText(page.root, '0 open')).toBe(true);
    expect(hasText(page.root, 'Showing the 1 longest-waiting of 3')).toBe(true);
  });

  it('shows the empty message in one row when there is nobody', async () => {
    const page = await renderPage(<AttentionTable rows={[]} labels={labels} />, { panel: 'physio' });

    expect(hasText(page.root, 'Everyone is booked')).toBe(true);
    expect(byRole(page.root, 'button', /^Book/)).toBeNull();
  });
});

describe('PainChange', () => {
  it('shows a figure with its unit, or the pending line, with the meta under each tile', async () => {
    const page = await renderPage(
      <PainChangeTiles
        metrics={[
          { key: 's', label: 'Session change', value: '2.4', unit: 'points', pending: 'Not enough sessions yet', meta: '20 sessions' },
          { key: 'c', label: 'Case change', value: null, unit: 'points', pending: 'Not enough cases yet', meta: '1 case (a figure needs 3)' },
        ]}
      />,
      { panel: 'physio' },
    );

    expect(hasText(page.root, '2.4 points')).toBe(true);
    expect(hasText(page.root, 'Not enough cases yet')).toBe(true);
    expect(hasText(page.root, '1 case (a figure needs 3)')).toBe(true);
  });

  it('names the comparison group and fills each bar to its share', async () => {
    const page = await renderPage(
      <PainChangeBars
        label="Pain change comparison"
        bars={[
          { key: 's', label: 'Session', percent: 50, value: '2.4', tone: 'volume' },
          { key: 'c', label: 'Case', percent: 100, value: '—', tone: 'closed' },
        ]}
      />,
      { panel: 'physio' },
    );

    expect(byRole(page.root, 'group', 'Pain change comparison')).not.toBeNull();
    expect(byRole(page.root, 'progressbar', 'Session')?.getAttribute('aria-valuenow')).toBe('50');
    expect(byRole(page.root, 'progressbar', 'Case')?.getAttribute('aria-valuenow')).toBe('100');
    expect(hasText(page.root, '—')).toBe(true);
  });
});

describe('CompletionSummary', () => {
  const summary = (trend: 'up' | 'down' | 'flat') => (
    <CompletionSummary period="Nov 1 – Nov 30" value={62.5} rate="62.5%" caption="Completion rate" counts="5 of 8 cases closed" trend={trend} trendText="+10% vs previous period" />
  );

  it('reads the period, the rate, the counts and the trend', async () => {
    const page = await renderPage(summary('up'), { panel: 'physio' });

    expect(hasText(page.root, 'Nov 1 – Nov 30')).toBe(true);
    expect(hasText(page.root, '62.5%Completion rate')).toBe(true);
    expect(hasText(page.root, '5 of 8 cases closed')).toBe(true);
    expect(hasText(page.root, '+10% vs previous period')).toBe(true);
  });

  it('draws an arrow only for a rising or falling trend', async () => {
    const up = await renderPage(summary('up'), { panel: 'physio' });
    expect(up.root.querySelectorAll('svg').length).toBe(1);
  });

  it('draws no arrow for a flat trend', async () => {
    const flat = await renderPage(summary('flat'), { panel: 'physio' });
    expect(flat.root.querySelectorAll('svg').length).toBe(0);
  });
});

describe('the page container', () => {
  it('draws the bar of a bar list inside the page container, which sets the 40rem rule', async () => {
    const page = await renderPage(
      <InsightPage>
        <BarList items={[{ key: 'a', label: 'Bridge', percent: 80, value: '9×', sub: '3 patients' }]} />
      </InsightPage>,
      { panel: 'physio' },
    );

    expect(byRole(page.root, 'progressbar', 'Bridge')?.getAttribute('aria-valuenow')).toBe('80');
    // The bar list and the tables measure the page, as Filament does, not a container of their own.
    const containers = Array.from(page.root.querySelectorAll('[class*="@container"]'));
    expect(containers).toHaveLength(1);
    expect(containers[0].className).toContain('@container/insight');
  });
});
