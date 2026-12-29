import { lazy, Suspense, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Button } from '@/components/common/Button';
import { AssessmentDetailCard, AssessmentNote, type AssessmentFact } from '@/components/common/casepage/AssessmentDetailCard';
import { caseAction } from '@/components/common/casepage/CaseControls';
import { ErrorState } from '@/components/common/ErrorState';
import { Icon, PencilIcon, Trash2Icon } from '@/components/common/icons';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { OutlinedAction } from '@/components/common/RowActionOutlined';
import { formatServerLabel } from '@/lib/dates/format';
import { formatNumber } from '@/lib/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import type { CaseProgress } from '../../../../../lib/api/physio/caseProgress';
import { useCaseTemplateEntry, useSaveCaseTemplateEntry, type CaseAssessment } from '../../../../../lib/api/physio/cases';
import { useCaseUnsaved } from '../caseUnsaved';
import { emptyCells, gridAnswer, gridCells, largestGap, measuredCount, measurementGrid, previousValues, sameCells, type GridCells } from '@/components/common/casepage/assessmentGrid';
import { MeasurementGridTable } from '@/components/common/casepage/MeasurementGridTable';

// SurveyJS (~360 KB gzipped) loads when a template other than the ROM and strength grids opens.
const SurveyForm = lazy(() => import('@/components/common/canvas/survey/SurveyForm').then((m) => ({ default: m.SurveyForm })));

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

/**
 * The open assessment beside the list: its name and state, the facts strip (assigned; for a ROM or strength grid also
 * how many values are measured and the widest left/right gap), then the answers. A form not filled yet opens ready to
 * fill on an open case; a filled one reads until Edit answers. The ROM and strength grids are a plain table showing the
 * previous form's values; any other template is its SurveyJS form. Unsaved edits are reported to the page's leave
 * guard and to the list (`onDirty`).
 */
export function AssessmentPane({
  patientId,
  caseId,
  row,
  closed,
  progress,
  onDelete,
  onDirty,
}: {
  patientId: string;
  caseId: string;
  row: CaseAssessment;
  closed: boolean;
  progress: CaseProgress | undefined;
  onDelete: (entry: CaseAssessment) => void;
  onDirty: (dirty: boolean) => void;
}) {
  const { locale } = useLocale();
  const entry = useCaseTemplateEntry(patientId, caseId, row.id);
  const save = useSaveCaseTemplateEntry(patientId, caseId);
  const loaded = entry.data;
  const canWrite = !closed && loaded !== undefined && !loaded.read_only;
  const grid = useMemo(() => (loaded ? measurementGrid(loaded.schema) : null), [loaded]);
  const saved = useMemo(() => (grid && loaded ? gridCells(grid, loaded.answers) : null), [grid, loaded]);

  const [editing, setEditing] = useState(!row.filled);
  const [cells, setCells] = useState<GridCells | null>(null);
  const [answers, setAnswers] = useState<Record<string, unknown> | null>(null);
  // Bumped to rebuild the survey with the saved answers after Cancel.
  const [surveyVersion, setSurveyVersion] = useState(0);
  const [finishing, setFinishing] = useState(false);
  const reader = useRef<() => Record<string, unknown>>(null);

  const isEditing = editing && canWrite;
  // Answers already stored (filled, or partly): leaving the form is Cancel, not Clear.
  const hasSaved = row.filled || row.filled_at_label !== null;
  const shown = cells ?? saved;
  const dirty = isEditing && (grid ? cells !== null && saved !== null && !sameCells(cells, saved) : answers !== null);
  useCaseUnsaved('case-assessment', dirty);
  useEffect(() => onDirty(dirty), [dirty, onDirty]);
  useEffect(() => () => onDirty(false), [onDirty]);

  const day = (value: string | null) => (value ? formatServerLabel(value, locale) : '');
  const errors = useMemo(
    () => Object.fromEntries(Object.entries(save.fieldErrors).map(([key, message]) => [key.replace(/^answers\./, ''), message])),
    [save.fieldErrors],
  );

  const stopEditing = () => {
    save.reset();
    setCells(null);
    setAnswers(null);
    setSurveyVersion((version) => version + 1);
    setEditing(false);
  };

  const submit = () => {
    if (!loaded || save.isPending || finishing) return;
    const payload = grid ? { ...loaded.answers, [grid.name]: gridAnswer(shown ?? emptyCells(grid)) } : (reader.current?.() ?? answers ?? loaded.answers);
    save.mutate(
      { entryId: row.id, answers: payload },
      {
        onSuccess: () => {
          // Show the saved answers, not the ones from before the save.
          setFinishing(true);
          void entry.refetch().finally(() => {
            setFinishing(false);
            stopEditing();
          });
        },
      },
    );
  };

  const title = loaded?.name ?? row.name;
  const state = row.filled && row.filled_at_label
    ? text('assess_filled_on', { date: day(row.filled_at_label) })
    : !row.filled && row.filled_at_label
      ? text('partial')
      : text('not_yet');
  const deleteName = row.assigned_at_label
    ? text('template_action_assigned', { action: text('delete'), name: row.name, date: day(row.assigned_at_label) })
    : text('template_action', { action: text('delete'), name: row.name });

  const count = grid && shown ? measuredCount(grid, shown) : null;
  const gap = grid && shown ? largestGap(grid, shown) : null;
  const unit = grid?.unit === '°' ? '°' : '';
  const previous = grid && isEditing ? previousValues(grid, grid.unit === '°' ? progress?.rom : progress?.strength, loaded?.filled_at ?? null) : null;

  const headerActions = closed ? undefined : (
    <>
      {hasSaved && !isEditing && canWrite ? (
        <Button writes variant="outlined" size="record" faceClassName={caseAction} type="button" icon={<Icon icon={PencilIcon} />} onClick={() => setEditing(true)}>
          {text('assess_edit_answers')}
        </Button>
      ) : null}
      <OutlinedAction action={{ writes: true, icon: <Icon icon={Trash2Icon} />, tone: 'danger', title: text('delete'), label: deleteName, onSelect: () => onDelete(row) }} row="" separator="" large={false} />
    </>
  );

  const left = count ? count.total - count.measured : 0;
  const footerActions = isEditing ? (
    <>
      {hasSaved ? (
        <Button variant="ghost" size="record" faceClassName={caseAction} type="button" disabled={save.isPending || finishing} onClick={stopEditing}>
          {t('kit.cancel')}
        </Button>
      ) : grid ? (
        <Button variant="ghost" size="record" faceClassName={caseAction} type="button" disabled={save.isPending || finishing || count?.measured === 0} onClick={() => setCells(emptyCells(grid))}>
          {text('assess_clear')}
        </Button>
      ) : null}
      <Button writes variant="primary" size="record" faceClassName={caseAction} type="button" busy={save.isPending || finishing} busyLabel={text('saving')} onClick={submit}>
        {text('assess_save')}
      </Button>
    </>
  ) : undefined;

  const facts: AssessmentFact[] = [{ label: text('assigned'), value: day(row.assigned_at_label) || '—' }];
  if (count) facts.push({ label: text('assess_measured'), value: text('assess_measured_count', { measured: formatNumber(count.measured), total: formatNumber(count.total) }) });
  if (grid) facts.push({ label: text('assess_largest_gap'), value: gap ? `${gap.row.label} ${formatNumber(gap.gap)}${unit}` : '—' });

  let body: ReactNode;
  if (loaded === undefined) {
    body = entry.isError ? <ErrorState size="compact" onRetry={() => void entry.refetch()} retrying={entry.isFetching} /> : <PageSkeleton variant="form" />;
  } else if (!row.filled && row.filled_at_label === null && !canWrite) {
    body = <AssessmentNote>{text('assess_closed_pending')}</AssessmentNote>;
  } else if (grid && shown) {
    body = (
      <MeasurementGridTable
        grid={grid}
        cells={shown}
        previous={previous}
        onChange={isEditing ? (rowKey, column, value) => setCells((current) => {
          const base = current ?? shown;
          return { ...base, [rowKey]: { ...base[rowKey], [column]: value } };
        }) : undefined}
      />
    );
  } else {
    body = (
      <Suspense fallback={<PageSkeleton variant="form" />}>
        <SurveyForm
          key={`${loaded.id}-${surveyVersion}`}
          readAnswers={reader}
          schema={loaded.schema}
          data={loaded.answers}
          errors={errors}
          readOnly={!isEditing}
          onChange={isEditing ? setAnswers : undefined}
        />
      </Suspense>
    );
  }

  return (
    <AssessmentDetailCard
      title={title}
      state={state}
      headerActions={headerActions}
      facts={facts}
      error={save.isError ? (Object.values(save.fieldErrors)[0] ?? text('save_error')) : null}
      footerNote={count ? (left > 0 ? text('assess_left_to_fill', { count: left }) : text('assess_all_measured')) : null}
      footerActions={footerActions}
    >
      {body}
    </AssessmentDetailCard>
  );
}
