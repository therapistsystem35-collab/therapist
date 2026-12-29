import { lazy, Suspense, useState } from 'react';
import { AssessmentCompareCard, CompareColumns, GridComparisonTable, type CompareSide } from '@/components/common/casepage/AssessmentCompareCard';
import { compareCells, gridCells, measurementGrid } from '@/components/common/casepage/assessmentGrid';
import { ErrorState } from '@/components/common/ErrorState';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { formatServerLabel } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import { useCaseTemplateEntry, type CaseTemplateEntry } from '../../../../../lib/api/physio/cases';

const SurveyForm = lazy(() => import('@/components/common/canvas/survey/SurveyForm').then((m) => ({ default: m.SurveyForm })));

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

/** When the form was filled (else assigned), for ordering the two oldest first. */
const when = (entry: CaseTemplateEntry): number => Date.parse(entry.filled_at ?? entry.assigned_at ?? '') || 0;

/**
 * Two forms of one template, compared in place of the open assessment (the Sessions compare's logic and look): the
 * earlier against the later whatever order they were picked in. A ROM or strength grid is a line per joint and side
 * with the change, "Show changed rows only" on at first; any other template is both forms read-only, side by side.
 */
export function AssessmentCompare({ patientId, caseId, ids, onBack }: { patientId: string; caseId: string; ids: [string, string]; onBack: () => void }) {
  const { locale } = useLocale();
  const first = useCaseTemplateEntry(patientId, caseId, ids[0]);
  const second = useCaseTemplateEntry(patientId, caseId, ids[1]);
  const [only, setOnly] = useState(true);

  if (!first.data || !second.data) {
    const failed = first.isError || second.isError;
    return (
      <AssessmentCompareCard title="" sides={[{ label: text('visit_earlier'), date: '' }, { label: text('visit_later'), date: '' }]} onBack={onBack}>
        {failed ? (
          <ErrorState size="compact" onRetry={() => void Promise.all([first.refetch(), second.refetch()])} retrying={first.isFetching || second.isFetching} />
        ) : (
          <PageSkeleton variant="form" />
        )}
      </AssessmentCompareCard>
    );
  }

  const [a, b] = when(first.data) <= when(second.data) ? [first.data, second.data] : [second.data, first.data];
  const date = (entry: CaseTemplateEntry) => formatServerLabel(entry.filled_at_label ?? entry.assigned_at_label ?? '', locale);
  const sides: [CompareSide, CompareSide] = [
    { label: text('visit_earlier'), date: date(a) },
    { label: text('visit_later'), date: date(b) },
  ];
  const grid = measurementGrid(b.schema);
  const sameGrid = grid !== null && measurementGrid(a.schema)?.name === grid.name;

  if (grid && sameGrid) {
    const rows = compareCells(grid, gridCells(grid, a.answers), gridCells(grid, b.answers));
    const changed = rows.filter((row) => row.changed).length;
    return (
      <AssessmentCompareCard
        title={b.name}
        sides={sides}
        summary={text('assess_compare_changed', { changed, total: rows.length })}
        only={{ checked: only, onChange: setOnly }}
        onBack={onBack}
      >
        <GridComparisonTable rows={rows} unit={grid.unit === '°' ? '°' : ''} sides={sides} only={only} />
      </AssessmentCompareCard>
    );
  }

  return (
    <AssessmentCompareCard title={b.name} sides={sides} onBack={onBack}>
      <Suspense fallback={<PageSkeleton variant="form" />}>
        <CompareColumns sides={sides}>
          {[
            <SurveyForm key={a.id} schema={a.schema} data={a.answers} readOnly />,
            <SurveyForm key={b.id} schema={b.schema} data={b.answers} readOnly />,
          ]}
        </CompareColumns>
      </Suspense>
    </AssessmentCompareCard>
  );
}
