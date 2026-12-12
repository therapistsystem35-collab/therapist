import { useLayoutEffect, useMemo, useRef, useState } from 'react';
import { ChartJs } from '@/components/common/canvas/charts/ChartJs';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import { useDocumentTheme } from '@/lib/theme/useDocumentTheme';
import type { PainChartPoint } from '../../../lib/api/patient/cases';
import { caseChartCanvasClass, caseChartCardClass, caseChartLabelClass, caseChartSubClass } from '@/components/patient/caseClasses';
import { painChartConfig, readChartTheme, type ChartTheme } from '@/components/patient/casePainChart';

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
export function CasePainChartCard({ points }: { points: PainChartPoint[] }) {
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
    <div className={caseChartCardClass} data-pt="pain-chart" ref={cardRef}>
      <div className="mb-[0.875rem]">
        <p className={caseChartLabelClass}>{t('patient.case_detail_page.pain_progression')}</p>
        <p className={caseChartSubClass}>{t('patient.case_detail_page.before_and_after_pain_levels_across_sessions')}</p>
      </div>
      <div className="relative h-[180px]">
        <ChartJs lazy config={config} className={caseChartCanvasClass} role="img" aria-label={t('patient.case_detail_page.pain_levels_before_and_after_across_your')} />
      </div>
    </div>
  );
}
