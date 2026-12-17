import { useMemo, type ReactNode } from 'react';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { EmptyState } from '@/components/common/EmptyState';
import { PainMapImage } from '@/components/common/canvas/pain-map/PainMapImage';
import { CaseDischargeDraft } from '@/components/common/casepage/CaseDischargeDraft';
import { CaseField, CaseFieldEmpty, CaseFieldList } from '@/components/common/casepage/CaseFieldList';
import { CaseLongText } from '@/components/common/casepage/CaseLongText';
import { CaseNoteText } from '@/components/common/casepage/CaseNoteText';
import { CaseOverviewGrid } from '@/components/common/casepage/CaseOverviewGrid';
import { CaseSafetyBanner } from '@/components/common/casepage/CaseSafetyBanner';
import { hoistAlerts, isFilled, parseNotes } from '@/components/common/casepage/caseText';
import {
  CaseCardTitle,
  CaseEditButton,
  CaseEmptyLine,
  CaseInlineLabel,
  CaseTabGrid,
  CaseTodoItem,
  CaseTodoList,
  PainMapSeverityLegend,
  PainMapThumbButton,
} from '@/components/common/casepage/CaseRead';
import { PainChange } from '@/components/common/casepage/PainLevel';
import { PainProgressionCard } from '@/components/common/casepage/PainProgressionCard';
import {
  CalendarCheckIcon,
  CalendarDaysIcon,
  ClipboardCheckIcon,
  ClipboardListIcon,
  Icon,
  NotebookTextIcon,
  PersonStandingIcon,
  PlusIcon,
  StethoscopeIcon,
  TrendingDownIcon,
} from '@/components/common/icons';
import { Cluster } from '@/components/common/layout/layout';
import { Text } from '@/components/common/Text';
import { formatServerLabel } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import type { CaseProgress } from '../../../../lib/api/physio/caseProgress';
import type { CaseDetail } from '../../../../lib/api/physio/cases';
import { largestChange } from './progress/progressModel';
import { noteBlockTitles, noteLabelSets, painTrendSummary, SEVERITY_KEYS, sessionDay, sessionsNewestFirst } from './caseFormat';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

/**
 * Overview: where the case stands. To do (only when something is left to do), pain trend, last session (one line,
 * its pain chips and Open session), the clinical summary (diagnosis, cause), notes, the discharge summary and the
 * pain map. From 1024px (`wide`) the trend beside a side column (to do, last session, pain map), then the summary
 * and notes side by side, then the discharge summary; below, one column in priority order.
 */
export function CaseOverviewTab({
  data,
  wide,
  onEditSummary,
  onEditNotes,
  onEditDischarge,
  onPainMap,
  onAddSession,
  onOpenSession,
  onGoAssessments,
  progress,
  onGoProgress,
}: {
  data: CaseDetail;
  wide: boolean;
  /** Opens diagnosis + cause only (clinical summary card). */
  onEditSummary: () => void;
  onEditNotes: () => void;
  onEditDischarge: () => void;
  onPainMap: () => void;
  onAddSession: () => void;
  onOpenSession: (id: string) => void;
  onGoAssessments: () => void;
  /** The Progress read when it is already in the cache (the page never fetches it for Overview), else undefined. */
  progress: CaseProgress | undefined;
  onGoProgress: () => void;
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
  const lower = (value: string) => value.toLocaleLowerCase(locale);
  const romChange = progress === undefined ? null : largestChange(progress.rom);
  const strengthChange = progress === undefined ? null : largestChange(progress.strength);
  const progressLine = [
    progress !== undefined && romChange !== null
      ? text('progress_overview_rom', {
          joint: lower(progress.rom.rows.find((row) => row.key === romChange.row)?.label ?? ''),
          side: lower(progress.rom.columns.find((column) => column.key === romChange.column)?.label ?? ''),
          delta: `${romChange.delta > 0 ? '+' : '-'}${Math.abs(romChange.delta)}${progress.rom.unit}`,
        })
      : null,
    progress !== undefined && strengthChange !== null
      ? text('progress_overview_strength', {
          joint: lower(progress.strength.rows.find((row) => row.key === strengthChange.row)?.label ?? ''),
          side: lower(progress.strength.columns.find((column) => column.key === strengthChange.column)?.label ?? ''),
          from: strengthChange.from,
          to: strengthChange.to,
        })
      : null,
  ].filter((part): part is string => part !== null).join(text('list_separator'));
  const noteLabels = noteLabelSets();
  // The notes parsed once: safety blocks to the banner, the rest to the Notes card. Labels follow the language.
  // eslint-disable-next-line react-hooks/exhaustive-deps -- the labels are rebuilt each render; their strings only change with the locale
  const { alerts, rest } = useMemo(() => hoistAlerts(parseNotes(data.notes, noteLabelSets())), [data.notes, locale]);
  const noteTitles = noteBlockTitles();
  const severityCounts = Object.keys(SEVERITY_KEYS)
    .map((severity) => ({ severity, label: text(SEVERITY_KEYS[severity]), count: data.pain_points.filter((point) => point.severity === severity).length }))
    .filter((entry) => entry.count > 0);
  let painMapCaption = text('many_points_marked', { count: pointCount });
  if (pointCount === 0) {
    painMapCaption = text('not_yet_assessed');
  } else if (pointCount === 1) {
    painMapCaption = text('one_point_marked');
  }

  const banner = alerts.length === 0 ? null : (
    <CaseSafetyBanner
      key="safety"
      blocks={alerts}
      titles={noteTitles}
      label={text('safety_notes')}
      action={closed ? undefined : <CaseEditButton label={text('edit_safety_notes')} onClick={onEditNotes}>{text('edit')}</CaseEditButton>}
    />
  );

  const todo = showTodo ? (
    <Card spacing="relaxed" key="todo" header={<CaseCardTitle icon={ClipboardListIcon}>{text('to_do')}</CaseCardTitle>} divided={false}>
      <CaseTodoList>
        {unfilled > 0 ? (
          <CaseTodoItem onClick={onGoAssessments}>
            {unfilled === 1 ? text('assessments_to_fill_one') : text('assessments_to_fill_many', { count: unfilled })}
          </CaseTodoItem>
        ) : null}
        {data.diagnose ? null : (
          <CaseTodoItem writes onClick={onEditSummary}>{text('add_diagnosis')}</CaseTodoItem>
        )}
      </CaseTodoList>
    </Card>
  ) : null;

  const painTrend = (
    <Card spacing="relaxed" key="trend" header={<CaseCardTitle icon={TrendingDownIcon}>{text('pain_trend')}</CaseCardTitle>} divided={false}>
      <PainProgressionCard
        summary={trend ? text('pain_trend_summary', { from: trend.from ?? '—', to: trend.to ?? '—', count: trend.count }) : undefined}
        chartLabel={text('pain_chart_label')}
        points={progression.points}
        hasChart={progression.hasChart}
        fill={wide}
        labels={{ before: text('pain_before'), after: text('pain_after'), progression: (value) => text('progression_line', { value }), date: (label) => formatServerLabel(label, locale) }}
        empty={<CaseEmptyLine>{text('pain_trend_empty')}</CaseEmptyLine>}
      />
      {progressLine === '' ? null : (
        <div className="mt-3">
          <CaseEmptyLine writes={false} action={text('progress_see')} actionLabel={text('progress_see_label')} onAction={onGoProgress}>{progressLine}</CaseEmptyLine>
        </div>
      )}
    </Card>
  );

  const lastSession = (
    <Card spacing="relaxed" key="last" header={<CaseCardTitle icon={CalendarCheckIcon}>{text('last_session')}</CaseCardTitle>} divided={false}>
      {last === undefined ? (
        <EmptyState
          appearance="physio"
          size="compact"
          icon={CalendarDaysIcon}
          title={text('no_sessions_yet')}
          action={closed ? undefined : (
            <Button writes variant="primary" size="record" type="button" icon={<Icon icon={PlusIcon} />} onClick={onAddSession}>{text('add_session')}</Button>
          )}
        />
      ) : (
        <div className="flex flex-col gap-3">
          <Text>{lastLine}</Text>
          <div className="flex items-center gap-2">
            <CaseInlineLabel>{text('pain')}</CaseInlineLabel>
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

  const clinicalSummary = (
    <Card
      spacing="relaxed"
      key="summary"
      header={<CaseCardTitle icon={StethoscopeIcon}>{text('clinical_summary')}</CaseCardTitle>}
      divided={false}
      headerActions={closed ? undefined : <CaseEditButton label={text('edit_clinical_summary')} onClick={onEditSummary}>{text('edit')}</CaseEditButton>}
    >
      <CaseFieldList>
        <CaseField label={text('diagnosis')}>
          {isFilled(data.diagnose) ? (
            <CaseLongText text={data.diagnose} lead />
          ) : (
            <CaseFieldEmpty hint={data.assessment_completed ? undefined : text('assign_and_fill_a_physical_examination')}>
              {text('no_diagnosis_yet')}
            </CaseFieldEmpty>
          )}
        </CaseField>
        <CaseField label={text('cause')}>
          {isFilled(data.cause) ? (
            <CaseLongText text={data.cause} />
          ) : (
            <CaseFieldEmpty action={closed ? undefined : text('add')} actionLabel={text('add_cause')} onAction={closed ? undefined : onEditSummary}>
              {text('not_set')}
            </CaseFieldEmpty>
          )}
        </CaseField>
      </CaseFieldList>
    </Card>
  );

  const notes = (
    <Card
      spacing="relaxed"
      key="notes"
      header={<CaseCardTitle icon={NotebookTextIcon}>{text('notes')}</CaseCardTitle>}
      divided={false}
      headerActions={closed ? undefined : <CaseEditButton label={text('edit_notes')} onClick={onEditNotes}>{text('edit')}</CaseEditButton>}
    >
      {rest.length > 0 ? (
        <CaseNoteText blocks={rest} titles={noteTitles} />
      ) : (
        <CaseEmptyLine action={closed ? undefined : text('add')} actionLabel={text('add_notes')} onAction={closed ? undefined : onEditNotes}>{text('no_notes')}</CaseEmptyLine>
      )}
    </Card>
  );

  let dischargeBody: ReactNode = (
    <CaseEmptyLine action={closed ? undefined : text('add')} actionLabel={text('add_discharge_summary')} onAction={closed ? undefined : onEditDischarge}>
      {text('no_discharge_summary')}
    </CaseEmptyLine>
  );
  if (isFilled(data.discharge_summary)) {
    dischargeBody = closed ? (
      <CaseNoteText text={data.discharge_summary} labels={noteLabels} titles={noteTitles} />
    ) : (
      <CaseDischargeDraft
        text={data.discharge_summary}
        draftLabel={text('draft')}
        viewText={text('view')}
        viewLabel={text('view_discharge_summary')}
        hideText={text('hide')}
        hideLabel={text('hide_discharge_summary')}
        edit={<CaseEditButton label={text('edit_discharge')} onClick={onEditDischarge}>{text('edit')}</CaseEditButton>}
        labels={noteLabels}
        titles={noteTitles}
      />
    );
  }
  const discharge = (
    <Card spacing="relaxed" key="discharge" header={<CaseCardTitle icon={ClipboardCheckIcon}>{text('discharge_summary')}</CaseCardTitle>} divided={false}>
      {dischargeBody}
    </Card>
  );

  const painMap = (
    <Card
      spacing="relaxed"
      key="painmap"
      header={<CaseCardTitle icon={PersonStandingIcon}>{text('pain_map')}</CaseCardTitle>}
      divided={false}
      headerActions={closed ? undefined : <CaseEditButton label={text('edit_pain_map')} onClick={onPainMap}>{text('edit')}</CaseEditButton>}
    >
      <PainMapThumbButton
        label={text('view_pain_map')}
        caption={painMapCaption}
        onClick={onPainMap}
        details={severityCounts.length === 0 ? undefined : <PainMapSeverityLegend items={severityCounts} />}
      >
        <PainMapImage variant="thumb" points={data.pain_points} alt="" />
      </PainMapThumbButton>
    </Card>
  );

  const cards = (list: ReactNode[]) => list.filter((card) => card !== null);

  if (wide) {
    return <CaseOverviewGrid banner={banner} trend={painTrend} side={cards([todo, lastSession, painMap])} summary={clinicalSummary} notes={notes} discharge={discharge} />;
  }

  return <CaseTabGrid main={cards([banner, todo, painTrend, lastSession, clinicalSummary, notes, discharge, painMap])} />;
}
