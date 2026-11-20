import type { ReactNode } from 'react';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { EmptyState } from '@/components/common/EmptyState';
import { PainMapImage } from '@/components/common/canvas/pain-map/PainMapImage';
import {
  CaseEditButton,
  CaseEmptyLine,
  CaseEmptyValue,
  CaseLinkButton,
  CaseReadField,
  CaseReadList,
  CaseTabGrid,
  CaseTodoItem,
  CaseTodoList,
  PainMapThumbButton,
} from '@/components/common/casepage/CaseRead';
import { PainChange } from '@/components/common/casepage/PainLevel';
import { PainProgressionCard } from '@/components/common/casepage/PainProgressionCard';
import { CalendarDaysIcon, Icon, PlusIcon } from '@/components/common/icons';
import { Cluster, Stack } from '@/components/common/layout/layout';
import { ClampedText } from '@/components/common/session/SessionText';
import { Text } from '@/components/common/Text';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import type { CaseDetail } from '../../../../lib/api/physio/cases';
import { painTrendSummary, sessionDay, sessionsNewestFirst } from './caseFormat';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

/**
 * Overview: where the case stands. To do (only when something is left to do), pain trend, last session (one line,
 * its pain chips and Open session), diagnosis and cause, notes, the discharge summary (closed case or written summary
 * only) and the pain map. From 1024px (`wide`) a main column (trend, diagnosis, notes,
 * discharge) beside a side column (to do, last session, pain map); below, one column in priority order.
 */
export function CaseOverviewTab({
  data,
  wide,
  onEditCase,
  onEditNotes,
  onEditDischarge,
  onPainMap,
  onAddSession,
  onOpenSession,
  onGoAssessments,
}: {
  data: CaseDetail;
  wide: boolean;
  onEditCase: () => void;
  onEditNotes: () => void;
  onEditDischarge: () => void;
  onPainMap: () => void;
  onAddSession: () => void;
  onOpenSession: (id: string) => void;
  onGoAssessments: () => void;
}) {
  const { locale } = useLocale();
  const closed = data.closed;
  const unfilled = data.assessments.filter((entry) => !entry.filled).length;
  const showTodo = !closed && (unfilled > 0 || !data.diagnose);
  const last = sessionsNewestFirst(data.sessions)[0];
  const progression = data.pain_progression;
  const trend = progression.hasChart ? painTrendSummary(progression.points) : null;
  const pointCount = data.pain_points.length;
  // "Session 7, May 9, 2026, 45 min": the parts it has, in one line.
  const lastLine = last === undefined
    ? ''
    : [
        last.case_ordinal === null ? '' : text('session_title', { number: last.case_ordinal }),
        sessionDay(last, locale),
        last.duration ? text('minutes_short', { count: last.duration }) : '',
      ].filter((part) => part !== '').join(text('list_separator'));
  const openSessionLabel = last === undefined || last.case_ordinal === null ? text('open_session') : text('open_session_number', { number: last.case_ordinal });
  const painMapLabel = closed ? text('view_pain_map') : text('edit_pain_map');
  let painMapCaption = text('many_points_marked', { count: pointCount });
  if (pointCount === 0) {
    painMapCaption = text('not_yet_assessed');
  } else if (pointCount === 1) {
    painMapCaption = text('one_point_marked');
  }

  const todo = showTodo ? (
    <Card key="todo" title={text('to_do')} divided={false}>
      <CaseTodoList>
        {unfilled > 0 ? (
          <CaseTodoItem>
            <CaseLinkButton onClick={onGoAssessments}>
              {unfilled === 1 ? text('assessments_to_fill_one') : text('assessments_to_fill_many', { count: unfilled })}
            </CaseLinkButton>
          </CaseTodoItem>
        ) : null}
        {data.diagnose ? null : (
          <CaseTodoItem>
            <CaseEmptyLine action={text('add_diagnosis')} onAction={onEditCase}>
              {text('diagnosis_missing')}
            </CaseEmptyLine>
          </CaseTodoItem>
        )}
      </CaseTodoList>
    </Card>
  ) : null;

  const painTrend = (
    <Card key="trend" title={text('pain_trend')} divided={false}>
      <PainProgressionCard
        summary={trend ? text('pain_trend_summary', { from: trend.from ?? '—', to: trend.to ?? '—', count: trend.count }) : undefined}
        chartLabel={text('pain_chart_label')}
        points={progression.points}
        hasChart={progression.hasChart}
        labels={{ before: text('pain_before'), after: text('pain_after'), progression: (value) => text('progression_line', { value }) }}
        empty={<CaseEmptyLine>{text('pain_trend_empty')}</CaseEmptyLine>}
      />
    </Card>
  );

  const lastSession = (
    <Card key="last" title={text('last_session')} divided={false}>
      {last === undefined ? (
        <EmptyState
          appearance="physio"
          size="compact"
          icon={CalendarDaysIcon}
          title={text('no_sessions_yet')}
          action={closed ? undefined : (
            <Button variant="primary" size="record" type="button" icon={<Icon icon={PlusIcon} />} onClick={onAddSession}>{text('add_session')}</Button>
          )}
        />
      ) : (
        <div className="flex flex-col gap-3">
          <Text>{lastLine}</Text>
          <PainChange
            before={last.pain_before}
            after={last.pain_after}
            label={text('pain_before_after_value', { before: last.pain_before ?? '—', after: last.pain_after ?? '—' })}
          />
          <Cluster>
            <Button variant="outlined" size="record" type="button" aria-label={openSessionLabel} onClick={() => onOpenSession(last.id)}>
              {text('open_session')}
            </Button>
          </Cluster>
        </div>
      )}
    </Card>
  );

  const diagnosis = (
    <Card
      key="diagnosis"
      title={text('diagnosis_and_cause')}
      divided={false}
      headerActions={closed ? undefined : <CaseEditButton label={text('edit_case_details')} onClick={onEditCase}>{text('edit')}</CaseEditButton>}
    >
      <Stack>
        <CaseReadList>
          <CaseReadField label={text('diagnosis')}>
            {data.diagnose ? (
              <ClampedText expandable>{data.diagnose}</ClampedText>
            ) : (
              <CaseEmptyValue hint={data.assessment_completed ? undefined : text('assign_and_fill_a_physical_examination')}>
                {text('no_diagnosis_yet')}
              </CaseEmptyValue>
            )}
          </CaseReadField>
          {data.cause ? <CaseReadField label={text('cause')}>{data.cause}</CaseReadField> : null}
        </CaseReadList>
        {data.cause ? null : (
          <CaseEmptyLine action={closed ? undefined : text('add')} actionLabel={text('add_cause')} onAction={closed ? undefined : onEditCase}>
            {text('fields_empty_one')}
          </CaseEmptyLine>
        )}
      </Stack>
    </Card>
  );

  const notes = (
    <Card key="notes" title={text('notes')} divided={false} headerActions={closed ? undefined : <CaseEditButton label={text('edit_notes')} onClick={onEditNotes}>{text('edit')}</CaseEditButton>}>
      {data.notes ? <ClampedText expandable>{data.notes}</ClampedText> : <CaseEmptyLine>{text('no_notes')}</CaseEmptyLine>}
    </Card>
  );

  const discharge = closed || data.discharge_summary ? (
    <Card
      key="discharge"
      title={text('discharge_summary')}
      divided={false}
      headerActions={closed ? undefined : <CaseEditButton label={text('edit_discharge')} onClick={onEditDischarge}>{text('edit')}</CaseEditButton>}
    >
      {data.discharge_summary ? <ClampedText expandable>{data.discharge_summary}</ClampedText> : <CaseEmptyLine>{text('no_discharge_summary')}</CaseEmptyLine>}
    </Card>
  ) : null;

  const painMap = (
    <Card key="painmap" title={text('pain_map')} divided={false}>
      <PainMapThumbButton
        label={painMapLabel}
        caption={painMapCaption}
        onClick={onPainMap}
      >
        <PainMapImage variant="thumb" points={data.pain_points} alt="" />
      </PainMapThumbButton>
    </Card>
  );

  const cards = (list: ReactNode[]) => list.filter((card) => card !== null);

  if (wide) {
    return <CaseTabGrid main={cards([painTrend, diagnosis, notes, discharge])} side={cards([todo, lastSession, painMap])} />;
  }

  return <CaseTabGrid main={cards([todo, painTrend, lastSession, diagnosis, notes, discharge, painMap])} />;
}
