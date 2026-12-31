import { useMemo, useState } from 'react';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { ActivityIcon, ArrowRightIcon, Icon, PlusIcon, Trash2Icon } from '@/components/common/icons';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { RecordTable, RecordTableActions, RecordTableCell, RecordTableRow } from '@/components/common/RecordTable';
import { caseAction, caseIconAction } from '@/components/common/casepage/CaseControls';
import { IsncsciWarningOverlay } from '@/components/common/casepage/IsncsciParts';
import { CaseEmptyLine } from '@/components/common/casepage/CaseRead';
import { Text } from '@/components/common/Text';
import { formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import { useCaseIsncsci, useDeleteIsncsciExam, type CaseIsncsci, type IsncsciExamRecord } from '../../../../../lib/api/physio/caseIsncsci';
import { IsncsciCompare } from './IsncsciCompare';
import { IsncsciEditor } from './IsncsciEditor';
import { withCalculatedResults } from './isncsciModel';
import { resultText, totalText } from './IsncsciResults';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.case_isncsci.${key}`, replace);

/** A case's choice to use the tab anyway, kept for the browser session (a convenience: losing it only re-asks). */
const SKIP_KEY = 'isncsci-skip:';
function readSkip(caseId: string): boolean {
  try {
    return window.sessionStorage.getItem(SKIP_KEY + caseId) === '1';
  } catch {
    return false;
  }
}
function writeSkip(caseId: string): void {
  try {
    window.sessionStorage.setItem(SKIP_KEY + caseId, '1');
  } catch {
    // Storage blocked: the skip still holds until the tab is left.
  }
}

type View = { mode: 'list' } | { mode: 'edit'; exam: IsncsciExamRecord | null; version: number };

/**
 * ISNCSCI: the case's spinal cord injury exams, newest first, with New exam, open (edit while the case is open),
 * delete and compare. The tab is on every case; on one that does not read as a spinal cord injury, a warning covers
 * it until the user chooses Skip (an exam already recorded skips it).
 */
export function CaseIsncsciTab({
  patientId,
  caseId,
  caseTitle,
  guard,
}: {
  patientId: string;
  caseId: string;
  caseTitle: string;
  guard: (action: () => void) => void;
}) {
  const { locale } = useLocale();
  const query = useCaseIsncsci(patientId, caseId);
  const remove = useDeleteIsncsciExam(patientId, caseId);
  const [view, setView] = useState<View>({ mode: 'list' });
  const [skipped, setSkipped] = useState(() => readSkip(caseId));
  const [deleting, setDeleting] = useState<IsncsciExamRecord | null>(null);
  const data = query.data;
  // The history and the compare show what the stored scores calculate to, never the stored results as sent.
  const exams = useMemo(() => (data?.exams ?? []).map(withCalculatedResults), [data]);
  const closed = data?.closed ?? false;

  const open = (exam: IsncsciExamRecord | null) => setView((current) => ({ mode: 'edit', exam, version: current.mode === 'edit' ? current.version + 1 : 0 }));
  const onSaved = (list: CaseIsncsci) => {
    const saved = list.exams.find((row) => row.id === list.saved_id) ?? null;
    if (saved) open(saved);
    else setView({ mode: 'list' });
  };

  const credit = <Text size="caption" tone="muted">{text('credit')}</Text>;

  if (query.isPending) {
    return <Card spacing="relaxed" divided={false}><CaseEmptyLine>{text('loading')}</CaseEmptyLine></Card>;
  }
  if (query.isError || data === undefined) {
    return <ErrorState onRetry={() => void query.refetch()} retrying={query.isFetching} />;
  }

  if (view.mode === 'edit') {
    return (
      <div className="grid gap-4">
        <IsncsciEditor
          key={view.version}
          patientId={patientId}
          caseId={caseId}
          exam={view.exam}
          examinerName={data.examiner_name}
          readOnly={closed}
          onSaved={onSaved}
          onBack={() => guard(() => setView({ mode: 'list' }))}
        />
        {credit}
      </div>
    );
  }

  const newButton = closed ? null : (
    <Button writes variant="primary" size="record" faceClassName={caseAction} icon={<Icon icon={PlusIcon} />} onClick={() => open(null)}>
      {text('new_exam')}
    </Button>
  );
  const warn = !data.fits && !skipped && exams.length === 0;

  const list = exams.length === 0 ? (
    <EmptyState appearance="physio" size="compact" icon={ActivityIcon} title={text('no_exams')} description={text('no_exams_hint')} action={newButton ?? undefined} />
  ) : (
    <RecordTable
      label={text('history')}
      columns={[
        { key: 'date', header: text('date'), width: 'date' },
        { key: 'status', header: text('status'), width: 'short' },
        { key: 'grade', header: text('grade_short'), width: 'short' },
        { key: 'level', header: text('level_short'), width: 'short' },
        { key: 'totals', header: text('totals') },
        { key: 'actions', header: '', width: closed ? 'icon-actions' : 'icon-actions-3' },
      ]}
    >
      {exams.map((exam) => {
        const results = exam.results;
        const date = formatServerDay(exam.exam_date, locale);
        return (
          <RecordTableRow key={exam.id} onOpen={() => open(exam)}>
            <RecordTableCell label={text('date')}>{date}</RecordTableCell>
            <RecordTableCell label={text('status')}>
              {exam.status === 'completed' ? <Badge tone="success">{text('completed')}</Badge> : <Badge tone="warning">{text('draft')}</Badge>}
            </RecordTableCell>
            <RecordTableCell label={text('grade_short')}>{results ? resultText(results.classification.ASIAImpairmentScale, 'grade') : '—'}</RecordTableCell>
            <RecordTableCell label={text('level_short')}>{results ? resultText(results.classification.neurologicalLevelOfInjury) : '—'}</RecordTableCell>
            <RecordTableCell label={text('totals')} tone={results ? 'default' : 'faint'}>
              {results
                ? text('totals_line', {
                    uems: totalText(results.totals.upperExtremity, 50),
                    lems: totalText(results.totals.lowerExtremity, 50),
                    lt: totalText(results.totals.lightTouch, 112),
                    pp: totalText(results.totals.pinPrick, 112),
                  })
                : text('draft_no_results')}
            </RecordTableCell>
            <RecordTableCell label="">
              <RecordTableActions spacing="comfortable">
                <Button
                  variant="outlined"
                  size="record"
                  faceClassName={caseIconAction}
                  iconOnly
                  aria-label={text('open_exam', { date })}
                  icon={<Icon icon={ArrowRightIcon} />}
                  onClick={() => open(exam)}
                >
                  {text('open')}
                </Button>
                {closed ? null : (
                  <Button writes variant="outlined" size="record" faceClassName={caseIconAction} iconOnly aria-label={text('delete_exam', { date })} icon={<Icon icon={Trash2Icon} />} onClick={() => setDeleting(exam)}>
                    {text('delete')}
                  </Button>
                )}
              </RecordTableActions>
            </RecordTableCell>
          </RecordTableRow>
        );
      })}
    </RecordTable>
  );

  return (
    <>
      <IsncsciWarningOverlay
        active={warn}
        title={text('overlay_title')}
        body={text('overlay_body', { title: caseTitle || text('this_case') })}
        note={text('scope')}
        skipLabel={text('skip')}
        onSkip={() => {
          writeSkip(caseId);
          setSkipped(true);
        }}
      >
        <div className="grid gap-4">
          <Card spacing="relaxed" divided={false} title={exams.length > 0 ? text('history') : undefined} headerActions={exams.length > 0 ? (newButton ?? undefined) : undefined}>
            {list}
          </Card>
          {exams.length > 0 ? <IsncsciCompare exams={exams} /> : null}
          {credit}
        </div>
      </IsncsciWarningOverlay>

      <ConfirmModal
        writes
        title={text('delete_title')}
        dialogId="case-isncsci-delete"
        open={deleting !== null}
        locked={remove.isPending}
        onClose={() => setDeleting(null)}
        onConfirm={() => {
          if (deleting === null) return;
          remove.mutate(deleting.id, { onSuccess: () => setDeleting(null) });
        }}
        confirmLabel={text('delete')}
        busy={remove.isPending}
        busyLabel={text('deleting')}
        variant="danger"
        body={text('delete_body', { date: deleting ? formatServerDay(deleting.exam_date, locale) : '' })}
      />
    </>
  );
}
