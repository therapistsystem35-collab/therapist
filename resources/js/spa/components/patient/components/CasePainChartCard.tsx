import { ActivityIcon, ChevronDownIcon } from '@/components/common/icons';
import { careCardClass, careTitleClass, careSummaryClass } from '@/components/patient/classes';
import { formatNumber } from '@/lib/format';
import { useLayoutEffect, useMemo, useRef, useState } from 'react';
import { ChartJs } from '@/components/common/canvas/charts/ChartJs';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t, tChoice } from '@/lib/i18n/t';
import { useDocumentTheme } from '@/lib/theme/useDocumentTheme';
import type { PainChart, PainChartPoint } from '@/lib/api/patient/cases';
import { caseChartCanvasClass, caseScoreTableClass } from '@/components/patient/caseClasses';
import { pointDay, painChartConfig, readChartTheme, type ChartTheme } from '@/components/patient/casePainChart';

const emptyTheme: ChartTheme = {
  before: '',
  after: '',
  beforeSoft: '',
  afterSoft: '',
  grid: '',
  tick: '',
  tickSoft: '',
  textMuted: '',
  tooltipBg: '',
  tooltipText: '',
  tooltipBorder: '',
};

/** The case page's pain chart card: a Chart.js line chart in the theme's colours, re-read on a theme switch. */
function PainChartCanvas({ points }: { points: PainChartPoint[] }) {
  const { locale } = useLocale();
  const cardRef = useRef<HTMLDivElement>(null);
  const [theme, setTheme] = useState<ChartTheme>(() => (typeof document !== 'undefined' ? readChartTheme(document.documentElement) : emptyTheme));
  const config = useMemo(() => painChartConfig(points, theme, locale), [points, theme, locale]);
  const documentTheme = useDocumentTheme();
  useLayoutEffect(() => {
    if (cardRef.current) {
      setTheme(readChartTheme(cardRef.current));
    }
  }, [documentTheme]);

  return (
    <div
      className="relative h-[200px] min-w-0 [--pt-case-chart-tick-soft:var(--care-secondary)] [--pt-case-chart-text-muted:var(--care-secondary)]"
      data-pt="pain-chart"
      ref={cardRef}
    >
      <ChartJs
        lazy
        config={config}
        className={caseChartCanvasClass}
        role="img"
        aria-label={t('patient.case_detail_page.pain_levels_before_and_after_across_your')}
      />
    </div>
  );
}

export function CasePainChartCard({ pain }: { pain: PainChart }) {
  const { locale } = useLocale();
  const { sessionsWithPainData: painSessions, points, hasChart } = pain;
  if (!painSessions) return null;

  return (
    <section className={careCardClass} aria-label={t('patient.case_detail_page.pain_progression')}>
      <header>
        <h2 className={careTitleClass}>
          <ActivityIcon className="text-(--care-blue)" aria-hidden="true" />
          {t('patient.case_detail_page.pain_progression')}
        </h2>
        <p className="flex items-baseline gap-1.5 mt-1 text-[0.89rem] text-(--care-secondary)">
          <strong>{formatNumber(painSessions)}</strong>
          <span>{tChoice('patient.case_detail_page.sessions_with_pain_data', painSessions)}</span>
        </p>
      </header>
      {hasChart && <PainChartCanvas points={points} />}
      {points.length > 0 && (
        <details className="group pt-scores border-t border-(--care-line) text-(--care-blue) -mb-2 open:mb-0">
          <summary className={careSummaryClass}>
            {t('patient.mobile.scores')}
            <ChevronDownIcon aria-hidden="true" />
          </summary>
          <table className={caseScoreTableClass} aria-label={t('patient.mobile.scores')}>
            <thead>
              <tr>
                <th scope="col">{t('patient.case_detail_page.session_2')}</th>
                <th scope="col">{t('patient.case_detail_page.pain_before')}</th>
                <th scope="col">{t('patient.case_detail_page.pain_after')}</th>
              </tr>
            </thead>
            <tbody>
              {points.map((point) => (
                <tr key={point.ordinal}>
                  <th scope="row">
                    {formatNumber(point.ordinal)} · {pointDay(point.label, locale)}
                  </th>
                  <td>{point.before == null ? '—' : formatNumber(point.before)}</td>
                  <td>{point.after == null ? '—' : formatNumber(point.after)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </details>
      )}
    </section>
  );
}
