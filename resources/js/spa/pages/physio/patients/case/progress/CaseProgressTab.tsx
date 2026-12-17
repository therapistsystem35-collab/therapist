import { caseAction } from '@/components/common/casepage/CaseControls';
import type { ReactNode } from 'react';
import type { UseQueryResult } from '@tanstack/react-query';
import { Card } from '@/components/common/Card';
import { CaseCardTitle, CaseEmptyLine, CaseTabGrid } from '@/components/common/casepage/CaseRead';
import { PainProgressionCard } from '@/components/common/casepage/PainProgressionCard';
import { ErrorState } from '@/components/common/ErrorState';
import { ActivityIcon, TrendingDownIcon, TrendingUpIcon } from '@/components/common/icons';
import { Skeleton } from '@/components/common/Skeleton';
import type { CaseProgress } from '@/lib/api/physio/caseProgress';
import { formatServerLabel } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import type { CaseDetail } from '../../../../../lib/api/physio/cases';
import { Button } from '@/components/common/Button';
import { painTrendSummary, sessionsNewestFirst } from '../caseFormat';
import { ProgressSeriesCard } from './ProgressSeriesCard';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

/**
 * The Progress tab: the pain trend (as on Overview), then range of motion and muscle strength over the filled forms.
 * Loaded on demand (React.lazy), so Chart.js and this code only arrive when the tab opens. The pain card draws from the
 * case detail until the progress read lands.
 */
export default function CaseProgressTab({
  data,
  progress,
  onAssign,
  onFill,
  onCompare,
  onOpenAssessments,
}: {
  data: CaseDetail;
  progress: UseQueryResult<CaseProgress>;
  /** Opens the assign flow with this template selected. */
  onFill: (entry: CaseDetail['assessments'][number]) => void;
  onCompare: (ids: [string, string]) => void;
  onAssign: (templateId: string) => void;
  onOpenAssessments: () => void;
}) {
  const { locale } = useLocale();
  const pain = progress.data?.pain ?? data.pain_progression;
  const trend = pain.hasChart ? painTrendSummary(pain.points) : null;
  const assignId = (name: string): string | null => data.assignable_templates.find((option) => option.name === name)?.id ?? null;

  const sessions = sessionsNewestFirst(data.sessions);
  const pending = (name: string) => {
    const entry = data.assessments.find((item) => !item.filled && item.name === name);
    return entry ? () => onFill(entry) : undefined;
  };
  const painCard = (
    <Card
      spacing="relaxed"
      key="pain"
      headerActions={
        sessions.length > 1 ? (
          <Button type="button" variant="outlined" size="record" faceClassName={caseAction} onClick={() => onCompare([sessions[sessions.length - 1].id, sessions[0].id])}>
            {text('compare_first')}
          </Button>
        ) : undefined
      }
      header={<CaseCardTitle icon={TrendingDownIcon}>{text('pain_trend')}</CaseCardTitle>}
      divided={false}
    >
      <PainProgressionCard
        summary={trend && <span className="whitespace-pre-line">{trend}</span>}
        chartLabel={text('pain_chart_label')}
        points={pain.points}
        hasChart={pain.hasChart}
        labels={{
          before: text('pain_before'),
          after: text('pain_after'),
          progression: (value) => text('progression_line', { value }),
          date: (label) => formatServerLabel(label, locale),
        }}
        empty={<CaseEmptyLine>{text('pain_trend_empty')}</CaseEmptyLine>}
      />
    </Card>
  );

  let rest: ReactNode;
  if (progress.data === undefined) {
    rest = progress.isError ? (
      <Card spacing="relaxed" key="error" divided={false}>
        <ErrorState
          size="compact"
          description={text('progress_load_failed')}
          onRetry={() => void progress.refetch()}
          retrying={progress.isFetching}
        />
      </Card>
    ) : (
      [
        <Card spacing="relaxed" key="rom-wait" header={<CaseCardTitle icon={ActivityIcon}>{text('progress_rom')}</CaseCardTitle>} divided={false}>
          <Skeleton width="lg" />
        </Card>,
        <Card
          spacing="relaxed"
          key="strength-wait"
          header={<CaseCardTitle icon={TrendingUpIcon}>{text('progress_strength')}</CaseCardTitle>}
          divided={false}
        >
          <Skeleton width="lg" />
        </Card>,
      ]
    );
  } else {
    const { rom, strength } = progress.data;
    rest = [
      <ProgressSeriesCard
        key="rom"
        title={text('progress_rom')}
        icon={ActivityIcon}
        chartLabel={text('progress_rom_chart_label')}
        emptyTitle={text('progress_rom_none')}
        series={rom}
        onPending={pending(rom.template_name)}
        assignId={assignId(rom.template_name)}
        closed={data.closed}
        onAssign={onAssign}
        onOpenAssessments={onOpenAssessments}
      />,
      <ProgressSeriesCard
        key="strength"
        title={text('progress_strength')}
        icon={TrendingUpIcon}
        chartLabel={text('progress_strength_chart_label')}
        emptyTitle={text('progress_strength_none')}
        series={strength}
        onPending={pending(strength.template_name)}
        assignId={assignId(strength.template_name)}
        closed={data.closed}
        onAssign={onAssign}
        onOpenAssessments={onOpenAssessments}
      />,
    ];
  }

  return (
    <CaseTabGrid
      main={
        <>
          {painCard}
          {rest}
        </>
      }
    />
  );
}
