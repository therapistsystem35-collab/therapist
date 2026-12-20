import { caseAction } from '@/components/common/casepage/CaseControls';
import { useState, type ReactNode } from 'react';
import { Switch } from '@/components/common/Switch';
import { Button } from '@/components/common/Button';
import { ErrorState } from '@/components/common/ErrorState';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { ChevronLeftIcon, EyeIcon, Icon, UiIcon } from '@/components/common/icons';
import { useCaseProgress } from '@/lib/api/physio/caseProgress';
import { useCaseSessionData, type SessionPanelData } from '@/lib/api/physio/caseSession';
import type { CaseSessionCard } from '@/lib/api/physio/cases';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import { cn } from '@/lib/cn';
import { sessionDay } from '../caseFormat';
import { panelText, currencyText } from '../session/sessionFormat';
import { paymentDifference, changedRows, COMPARE_ROWS, matchExercises, olderFirst, pairedMeasurements } from './compareRows';
import { TemplateFillModal } from '../session/TemplateFillModal';
import { visitTone, Difference, ExerciseComparison, Measurements, type MeasurementPair } from './ComparisonDetails';

const text = (key: string, replace?: Record<string, string | number>) => t(`physio.patients_case_detail_page.${key}`, replace);
const control = cn(caseAction, 'cursor-pointer border border-border bg-card hover:bg-muted');
const card = 'rounded-lg border border-border bg-card p-4';
type Pair = [string, string];
type PickerProps = {
  sessions: CaseSessionCard[];
  onCompare: (ids: Pair) => void;
};

export function CompareShortcuts({ sessions, onCompare }: PickerProps) {
  if (sessions.length < 2) return null;
  return (
    <>
      <button type="button" className={control} onClick={() => onCompare([sessions[1].id, sessions[0].id])}>
        {text('compare_previous')}
      </button>
      {sessions.length > 2 && (
        <button type="button" className={control} onClick={() => onCompare([sessions[sessions.length - 1].id, sessions[0].id])}>
          {text('compare_first')}
        </button>
      )}
    </>
  );
}

type Props = PickerProps & {
  patientId: string;
  closed: boolean;
  caseId: string;
  caseTitle: string;
  patientName: string;
  ids: Pair;
  wide: boolean;
  onBack: () => void;
  onOpenSession: (id: string) => void;
};

export function CaseCompare({ closed, patientId, caseId, caseTitle, patientName, ids, sessions, wide, onBack, onCompare, onOpenSession }: Props) {
  const { locale } = useLocale();
  const first = useCaseSessionData(patientId, caseId, ids[0]);
  const second = useCaseSessionData(patientId, caseId, ids[1]);
  const progress = useCaseProgress(patientId, caseId, true);
  const [view, setView] = useState<{
    sessionId: string;
    visitLabel: string;
    entryId: string;
  } | null>(null);
  const [only, setOnly] = useState(true);
  const [expanded, setExpanded] = useState(false);
  const back = (
    <Button variant="outlined" size="record" faceClassName={caseAction} type="button" icon={<Icon icon={ChevronLeftIcon} mirrored />} onClick={onBack}>
      {text('back_to_sessions')}
    </Button>
  );
  if (!first.data || !second.data) {
    return (
      <div className="grid gap-4 justify-items-start">
        {back}
        {first.isError || second.isError ? (
          <ErrorState
            size="compact"
            description={text('compare_load_failed')}
            onRetry={() => void Promise.all([first.refetch(), second.refetch()])}
            retrying={first.isFetching || second.isFetching}
          />
        ) : (
          <PageSkeleton variant="detail" />
        )}
      </div>
    );
  }

  const [a, b] = olderFirst(first.data, second.data);
  // Deep links may contain older ciphertext. Use the current case list's IDs for the pickers.
  const current = (session: SessionPanelData) => {
    const requested = session === first.data ? ids[0] : ids[1];
    return (
      sessions.find((row) => row.id === requested)?.id ??
      sessions.find((row) => session.case_ordinal !== null && row.case_ordinal === session.case_ordinal)?.id ??
      requested
    );
  };
  const pair: Pair = [current(a), current(b)];
  const duplicate = pair[0] === pair[1];
  const title = (row: CaseSessionCard) =>
    row.case_ordinal === null ? panelText('session_heading_plain') : text('session_title', { number: row.case_ordinal });
  const viewFormLabel = (name: string, row: CaseSessionCard) => [text('view'), name, title(row)].join(' · ');
  const measures = progress.data
    ? [progress.data.rom, progress.data.strength]
        .map((series) => pairedMeasurements(series, a.case_ordinal, b.case_ordinal))
        .filter((entry): entry is MeasurementPair => entry !== null)
    : [];
  const matches = matchExercises(a.exercises, b.exercises);
  const changed = changedRows(a, b, matches);
  changed.assessments ||= measures.some(({ rows }) => rows.some(({ from, to }) => from !== to));
  const keys = COMPARE_ROWS.filter((key) => changed[key]);
  const summary = keys.length
    ? text(keys.length === 1 ? 'compare_summary_one' : 'compare_summary_many', {
        count: keys.length,
      })
    : text('compare_no_changes');
  // Two forms with the same name and status can still have different answers.
  const showAssessments = changed.assessments || [a, b].some((session) => session.templates.some((form) => form.filled));
  const hiddenDetails =
    [
      changed.notes,
      changed.feedback,
      changed.treatment,
      changed.payment,
      showAssessments,
      ...matches.map((match) => match.status !== 'same' || match.check),
    ].filter((flag) => !flag).length + (matches.length === 0 ? 1 : 0);
  const stats = [
    {
      label: text('visit_pain_before'),
      from: a.pain_before,
      to: b.pain_before,
      unit: '/10',
    },
    {
      label: text('visit_pain_after'),
      from: a.pain_after,
      to: b.pain_after,
      unit: '/10',
    },
    {
      label: text('compare_row_duration'),
      from: a.duration,
      to: b.duration,
      unit: 'minutes',
    },
    {
      label: text('compare_row_exercises'),
      from: a.exercises.length,
      to: b.exercises.length,
      unit: '',
    },
  ];
  const visibleStats = stats.filter(({ from, to }) => !only || from !== to);
  const hidden =
    hiddenDetails +
    stats.filter(({ from, to }) => from === to).length +
    measures.reduce((sum, entry) => sum + entry.rows.filter(({ from, to }) => from === to).length, 0);
  const numbers = [a.case_ordinal, b.case_ordinal];
  const visitName = (i: number) => (
    <span className={cn('inline-flex flex-wrap items-center gap-x-1 text-xs font-semibold', visitTone[i].label)}>
      {text(i ? 'visit_later' : 'visit_earlier')} <bdi dir="ltr">#{numbers[i] ?? '—'}</bdi>
    </span>
  );
  const columns = (render: (row: SessionPanelData) => ReactNode) => (
    <div className="grid gap-2 lg:grid-cols-2">
      {[a, b].map((session, index) => (
        <div key={index} className={cn('min-w-0 rounded-md px-3 py-2.5', visitTone[index].surface)}>
          <div className="mb-1">{visitName(index)}</div>
          {render(session)}
        </div>
      ))}
    </div>
  );

  return (
    <div data-session-comparison="" className="flex min-w-0 flex-col gap-3 text-sm [overflow-wrap:anywhere]">
      <div className="flex flex-wrap items-center gap-2">
        <div className="print:hidden">{back}</div>
        <h2 className="grow text-base font-semibold sm:ps-2 sm:text-lg">{text('compare_title')}</h2>
        <div className="flex flex-wrap items-center gap-2 print:hidden">
          <CompareShortcuts sessions={sessions} onCompare={onCompare} />
          {!duplicate && (
            <button
              type="button"
              aria-label={text('compare_print')}
              title={text('compare_print')}
              className={cn(control, 'inline-flex min-w-11 items-center justify-center gap-2')}
              disabled={progress.isPending}
              onClick={() => window.print()}
            >
              <UiIcon name="printer" size="sm" />
              <span className="hidden xl:inline">{text('compare_print')}</span>
            </button>
          )}
        </div>
      </div>
      <div className="hidden print:block">
        <bdi>{patientName}</bdi> · <bdi>{caseTitle}</bdi>
      </div>
      <div className="sticky top-[calc(var(--sticky-header-h,0px)+2.75rem+1px)] z-10 grid grid-cols-2 divide-x divide-border overflow-hidden rounded-lg border border-border bg-card shadow-card tabular-nums print:static">
        {[a, b].map((session, index) => (
          <div
            key={index}
            className={cn(
              'flex min-w-0 flex-wrap items-center gap-x-2 border-t-[3px] px-1.5 py-1 sm:px-3',
              visitTone[index].edge,
              visitTone[index].header,
            )}
          >
            <span className={cn('w-full px-1 pt-1 text-xs font-semibold sm:w-auto', visitTone[index].label)}>
              {text(index ? 'compare_later' : 'compare_earlier')}
            </span>
            <select
              aria-label={text(index ? 'compare_later' : 'compare_earlier')}
              value={pair[index]}
              className="min-h-11 min-w-0 w-full sm:w-auto sm:flex-1 sm:max-w-52 cursor-pointer text-xs sm:text-sm rounded-md border border-transparent hover:border-border bg-transparent px-1 font-semibold [&_option]:bg-card [&_option]:text-foreground print:hidden"
              onChange={(event) => onCompare(index ? [pair[0], event.target.value] : [event.target.value, pair[1]])}
            >
              {sessions.map((row) => (
                <option key={row.id} disabled={row.id === pair[1 - index]} value={row.id}>
                  #{row.case_ordinal} · {sessionDay(row, locale)}
                </option>
              ))}
            </select>
            <button
              className="ms-auto hidden lg:block min-h-11 cursor-pointer whitespace-nowrap text-center font-medium text-primary-ink hover:underline print:hidden"
              type="button"
              aria-label={text('open_session_number', {
                number: session.case_ordinal ?? '—',
              })}
              onClick={() => onOpenSession(pair[index])}
            >
              {text('open_session')}
            </button>
            <strong className="hidden print:block">
              {title(session)} · {sessionDay(session, locale)}
            </strong>
          </div>
        ))}
      </div>
      {duplicate ? (
        <p role="alert">{text('compare_same_session')}</p>
      ) : (
        <>
          {!wide && (
            <div className="grid grid-cols-2 gap-2 print:hidden">
              {[a, b].map((row, i) => (
                <button key={i} type="button" className={control} onClick={() => onOpenSession(pair[i])}>
                  {text('open_session_number', {
                    number: row.case_ordinal ?? '—',
                  })}
                </button>
              ))}
            </div>
          )}
          {visibleStats.length > 0 && (
            <div className="overflow-hidden rounded-lg border border-border bg-card">
              <table
                aria-label={text('visit_comparison')}
                className="w-full table-fixed text-start text-[13px] tabular-nums sm:text-sm [&_th]:text-start [&_td]:px-1 [&_th]:px-1 sm:[&_td]:px-4 sm:[&_th]:px-4 max-sm:[&_td:last-child_bdi]:px-1 max-sm:[&_th:first-child]:ps-2 [&_td]:py-2.5 [&_th]:py-2.5"
              >
                <thead className="text-xs text-field-label-foreground">
                  <tr>
                    <th scope="col" className="max-sm:w-[33%] max-sm:rtl:w-[28%]">
                      {text('compare_measure')}
                    </th>
                    <th scope="col" className={visitTone[0].header}>
                      {visitName(0)}
                    </th>
                    <th scope="col" className={visitTone[1].header}>
                      {visitName(1)}
                    </th>
                    <th scope="col" className="max-sm:rtl:w-[26%]">
                      {text('visit_change')}
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {visibleStats.map(({ label, from, to, unit }) => (
                    <tr key={label} className="border-t border-border">
                      <th scope="row" className="font-medium">
                        {label}
                      </th>
                      {[from, to].map((v, i) => (
                        <td key={i} className={cn(visitTone[i].surface, i === 1 && 'font-semibold')}>
                          {v === null ? (
                            <span aria-label={text('score_empty')}>—</span>
                          ) : (
                            <bdi dir="ltr">
                              {unit === 'minutes'
                                ? panelText('minutes', {
                                    count: v,
                                  })
                                : String(v) + unit}
                            </bdi>
                          )}
                        </td>
                      ))}
                      <td>
                        {from == null || to == null ? (
                          '—'
                        ) : from === to ? (
                          text('compare_same')
                        ) : (
                          <Difference from={from} to={to} unit={unit === 'minutes' ? 'minutes' : ''} />
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
          <div className="flex flex-wrap items-center justify-between gap-2">
            <p className="font-semibold" aria-live="polite">
              {!progress.isPending && !progress.isError && summary}
            </p>
            <div className="flex flex-wrap items-center gap-3 print:hidden">
              <Switch id="compare-changed" checked={only} onChange={setOnly} label={text('compare_only')} />
              <button
                type="button"
                className="min-h-11 cursor-pointer text-sm font-medium text-primary-ink hover:underline disabled:cursor-default disabled:text-muted-foreground"
                disabled={!only}
                onClick={() => setOnly(false)}
              >
                {text('compare_show_all', {
                  count: only ? hidden : 0,
                })}
              </button>
              <button type="button" className={control} onClick={() => setExpanded(!expanded)}>
                {text(expanded ? 'compare_collapse' : 'compare_expand')}
              </button>
            </div>
            {only && <span className="hidden print:block">{text('compare_only')}</span>}
          </div>
          <div className="divide-y divide-border rounded-lg bg-card empty:hidden border border-border">
            {(['notes', 'feedback', 'treatment'] as const).map(
              (key) =>
                (!only || changed[key]) && (
                  <Narrative
                    key={key + expanded + pair.join()}
                    title={text('compare_row_' + key)}
                    expanded={expanded}
                    long={[a, b].some((row) => (row[key]?.length ?? 0) > 160 || (row[key]?.split('\n').length ?? 0) > 3)}
                    changed={changed[key]}
                  >
                    {columns((session) => (
                      <p dir="auto" className="whitespace-pre-wrap leading-relaxed">
                        {session[key]?.trim() || '—'}
                      </p>
                    ))}
                  </Narrative>
                ),
            )}
          </div>
          {(!only || changed.exercises) && (
            <section className={card}>
              <h3 className="mb-2 text-base font-semibold">{text('compare_row_exercises')}</h3>
              {matches.length > 0 && (
                <div className="hidden grid-cols-[1.2fr_1fr_1fr] gap-2 px-2 pb-2 lg:grid">
                  <span />
                  {visitName(0)}
                  {visitName(1)}
                </div>
              )}
              {!matches.length && text('compare_no_exercises')}
              {matches
                .filter((match) => !only || match.status !== 'same' || match.check)
                .map((match) => (
                  <ExerciseComparison numbers={numbers} key={String(expanded) + (match.a?.id ?? match.b?.id)} match={match} expanded={expanded} />
                ))}
            </section>
          )}
          {(!only || showAssessments || progress.isError || progress.isPending) && (
            <section className={card}>
              <h3 className="mb-3 text-base font-semibold">{text('compare_row_assessments')}</h3>
              {columns((session) =>
                session.templates.length
                  ? session.templates.map((form) => (
                      <div key={form.id} className="flex flex-wrap items-center justify-between gap-2 py-1">
                        <span>{text(form.filled ? 'compare_template_filled' : 'compare_template_open', { name: form.name })}</span>
                        {form.filled && (
                          <span className="print:hidden">
                            <Button
                              type="button"
                              size="record" faceClassName={caseAction}
                              variant="outlined"
                              icon={<Icon icon={EyeIcon} />}
                              aria-label={viewFormLabel(form.name, session)}
                              onClick={() =>
                                setView({
                                  sessionId: session.id,
                                  visitLabel: [title(session), sessionDay(session, locale)].join(' · '),
                                  entryId: form.id,
                                })
                              }
                            >
                              {text('view')}
                            </Button>
                          </span>
                        )}
                      </div>
                    ))
                  : text('compare_none_assigned'),
              )}
              {view && (
                <TemplateFillModal
                  patientId={patientId}
                  caseId={caseId}
                  sessionId={view.sessionId}
                  visitLabel={view.visitLabel}
                  closed={closed}
                  target={{
                    entryId: view.entryId,
                    mode: 'view',
                  }}
                  onClose={() => setView(null)}
                />
              )}
              {progress.isError ? (
                <p role="alert">
                  {text('compare_load_measures')}{' '}
                  <button type="button" className={control} onClick={() => void progress.refetch()}>
                    {text('compare_retry')}
                  </button>
                </p>
              ) : progress.isPending ? (
                <PageSkeleton variant="detail" />
              ) : !measures.length ? (
                <p className="mt-3 text-muted-foreground">{text('compare_unpaired')}</p>
              ) : (
                measures.map((entry) => <Measurements numbers={numbers} key={entry.series.template_name} pair={entry} only={only} />)
              )}
            </section>
          )}
          {(!only || changed.payment) && (
            <section className={card}>
              <h3 className="mb-2 text-base font-semibold">
                {text('compare_row_payment')} ·{' '}
                <bdi dir="ltr">
                  {a.payment.total !== b.payment.total
                    ? (paymentDifference(a.payment.total, b.payment.total) ?? text('compare_changed'))
                    : text('compare_same')}
                </bdi>
              </h3>
              {columns(({ payment }) =>
                payment.count
                  ? text('compare_payment_recorded', {
                      count: payment.count,
                      total: currencyText(payment.total),
                    })
                  : text('compare_payment_none'),
              )}
            </section>
          )}
        </>
      )}
    </div>
  );
}

function Narrative({
  title,
  changed,
  expanded,
  long,
  children,
}: {
  title: string;
  changed: boolean;
  expanded: boolean;
  long: boolean;
  children: ReactNode;
}) {
  const [show, setShow] = useState(expanded);
  return (
    <section className="px-4 py-3">
      <div className="mb-2 flex items-center justify-between gap-2">
        <h3 className="flex flex-wrap items-center gap-2 text-base font-semibold">
          {title}{' '}
          {changed && <span className="rounded-md bg-primary-soft px-2 py-0.5 text-xs font-medium text-primary-ink">{text('compare_changed')}</span>}
        </h3>
        {long && (
          <button
            type="button"
            aria-expanded={show}
            className="min-h-11 cursor-pointer text-[13px] font-medium text-primary-ink hover:underline print:hidden"
            onClick={() => setShow(!show)}
          >
            {text(show ? 'compare_less' : 'compare_both')}
          </button>
        )}
      </div>
      <div className={cn(long && !show && '[&_p]:line-clamp-4 print:[&_p]:line-clamp-none')}>{children}</div>
    </section>
  );
}
