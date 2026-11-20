import type { ReactNode } from 'react';
import { Badge } from '@/components/common/Badge';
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
  CaseReadGrid,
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
import { caseSeverityLabel, caseStatusLabel, caseTimeline, painTrendSummary, SEVERITY_KEYS, sessionDay, sessionsNewestFirst, STATUS_TONE } from './caseFormat';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

const SEVERITY_DOT: Record<string, string> = {
  mild: 'bg-severity-mild-border',
  moderate: 'bg-severity-moderate-border',
  severe: 'bg-severity-severe-border',
};

function NotSet() {
  return (
    <span className="text-muted-foreground">
      <span aria-hidden="true">—</span>
      <span className="sr-only">{text('not_set')}</span>
    </span>
  );
}

/**
 * Overview: where the case stands. To do (only when something is left to do), pain trend, last session (one line,
 * its pain chips and Open session), case details (labelled fields and the diagnosis), notes, the discharge summary
 * and the pain map. From 1024px (`wide`) a main column (trend, case details, notes,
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
  const severityCounts = Object.keys(SEVERITY_KEYS)
    .map((severity) => ({ severity, count: data.pain_points.filter((point) => point.severity === severity).length }))
    .filter((entry) => entry.count > 0);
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
          <CaseTodoItem onClick={onGoAssessments}>
            {unfilled === 1 ? text('assessments_to_fill_one') : text('assessments_to_fill_many', { count: unfilled })}
          </CaseTodoItem>
        ) : null}
        {data.diagnose ? null : (
          <CaseTodoItem onClick={onEditCase}>{text('add_diagnosis')}</CaseTodoItem>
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
          <div className="flex items-center gap-2">
            <span aria-hidden="true" className="text-label font-medium text-muted-foreground">{text('pain')}</span>
            <PainChange
              before={last.pain_before}
              after={last.pain_after}
              label={text('pain_before_after_value', { before: last.pain_before ?? '—', after: last.pain_after ?? '—' })}
            />
          </div>
          <Cluster>
            <Button variant="outlined" size="record" type="button" aria-label={openSessionLabel} onClick={() => onOpenSession(last.id)}>
              {text('open_session')}
            </Button>
          </Cluster>
        </div>
      )}
    </Card>
  );

  const severityLabel = caseSeverityLabel(data);
  const timeline = caseTimeline(data, locale);
  const caseDetails = (
    <Card
      key="details"
      title={text('case_details')}
      divided={false}
      headerActions={closed ? undefined : <CaseEditButton label={text('edit_case_details')} onClick={onEditCase}>{text('edit')}</CaseEditButton>}
    >
      <Stack>
        <CaseReadGrid>
          <CaseReadField label={text('case_type')}>{data.injury_type?.trim() ? data.injury_type : <NotSet />}</CaseReadField>
          <CaseReadField label={text('severity')}>
            {severityLabel ? (
              <span className="inline-flex items-center gap-1.5">
                <span aria-hidden="true" className={`size-2 shrink-0 rounded-full ${SEVERITY_DOT[data.severity ?? ''] ?? 'bg-muted-foreground'}`} />
                <span>{severityLabel}</span>
              </span>
            ) : <NotSet />}
          </CaseReadField>
          <CaseReadField label={text('body_area')}>{data.body_area?.trim() ? data.body_area : <NotSet />}</CaseReadField>
          <CaseReadField label={text('status')}>
            <Badge tone={STATUS_TONE[data.status] ?? 'neutral'} appearance="record">{caseStatusLabel(data)}</Badge>
          </CaseReadField>
          <CaseReadField label={text('timeline')}>{timeline === '' ? <NotSet /> : timeline}</CaseReadField>
          <CaseReadField label={text('cause')}>
            {data.cause?.trim() ? data.cause : (
              <span className="inline-flex flex-wrap items-center gap-x-3">
                <NotSet />
                {closed ? null : <CaseLinkButton label={text('add_cause')} onClick={onEditCase}>{text('add')}</CaseLinkButton>}
              </span>
            )}
          </CaseReadField>
        </CaseReadGrid>
        <dl className="m-0">
          <CaseReadField label={text('diagnosis')}>
            {data.diagnose ? (
              <ClampedText expandable>{data.diagnose}</ClampedText>
            ) : (
              <CaseEmptyValue hint={data.assessment_completed ? undefined : text('assign_and_fill_a_physical_examination')}>
                {text('no_diagnosis_yet')}
              </CaseEmptyValue>
            )}
          </CaseReadField>
        </dl>
      </Stack>
    </Card>
  );

  const notes = (
    <Card key="notes" title={text('notes')} divided={false} headerActions={closed ? undefined : <CaseEditButton label={text('edit_notes')} onClick={onEditNotes}>{text('edit')}</CaseEditButton>}>
      {data.notes ? (
        <ClampedText expandable>{data.notes}</ClampedText>
      ) : (
        <CaseEmptyLine action={closed ? undefined : text('add')} actionLabel={text('add_notes')} onAction={closed ? undefined : onEditNotes}>{text('no_notes')}</CaseEmptyLine>
      )}
    </Card>
  );

  const discharge = (
    <Card
      key="discharge"
      title={text('discharge_summary')}
      divided={false}
      headerActions={closed || !data.discharge_summary ? undefined : <CaseEditButton label={text('edit_discharge')} onClick={onEditDischarge}>{text('edit')}</CaseEditButton>}
    >
      {data.discharge_summary ? (
        <ClampedText expandable>{data.discharge_summary}</ClampedText>
      ) : (
        <CaseEmptyLine action={closed ? undefined : text('add')} actionLabel={text('add_discharge_summary')} onAction={closed ? undefined : onEditDischarge}>
          {text('no_discharge_summary')}
        </CaseEmptyLine>
      )}
    </Card>
  );

  const painMap = (
    <Card
      key="painmap"
      title={text('pain_map')}
      divided={false}
      headerActions={closed ? undefined : <CaseEditButton label={text('edit_pain_map')} onClick={onPainMap}>{text('edit')}</CaseEditButton>}
    >
      <PainMapThumbButton
        label={text('view_pain_map')}
        caption={painMapCaption}
        onClick={onPainMap}
        details={severityCounts.length === 0 ? undefined : (
          <span className="flex flex-col gap-1">
            {severityCounts.map(({ severity, count }) => (
              <span key={severity} className="inline-flex items-center gap-1.5 text-xs text-foreground">
                <span className={`size-2 shrink-0 rounded-full ${SEVERITY_DOT[severity]}`} />
                <span>{text(SEVERITY_KEYS[severity])}</span>
                <span className="tabular-nums text-muted-foreground">{count}</span>
              </span>
            ))}
          </span>
        )}
      >
        <PainMapImage variant="thumb" points={data.pain_points} alt="" />
      </PainMapThumbButton>
    </Card>
  );

  const cards = (list: ReactNode[]) => list.filter((card) => card !== null);

  if (wide) {
    return <CaseTabGrid main={cards([painTrend, caseDetails, notes, discharge])} side={cards([todo, lastSession, painMap])} />;
  }

  return <CaseTabGrid main={cards([todo, painTrend, lastSession, caseDetails, notes, discharge, painMap])} />;
}
