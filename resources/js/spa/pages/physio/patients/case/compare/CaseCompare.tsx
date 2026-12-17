import { useMemo, useState, type ReactNode } from 'react';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { CaseSessionNav, CaseSessionView } from '@/components/common/casepage/CaseSessionList';
import { CaseLongText } from '@/components/common/casepage/CaseLongText';
import { CaseCardTitle } from '@/components/common/casepage/CaseRead';
import { isFilled } from '@/components/common/casepage/caseText';
import { PainChange } from '@/components/common/casepage/PainLevel';
import { ErrorState } from '@/components/common/ErrorState';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { ChevronLeftIcon, ClipboardListIcon, Icon } from '@/components/common/icons';
import { PaymentPill } from '@/components/common/Pill';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { useCaseSessionData, type SessionExerciseRow, type SessionPanelData } from '@/lib/api/physio/caseSession';
import { formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import { cn } from '@/lib/cn';
import { frequencyParts, panelText, SIDE_KEYS } from '../session/sessionFormat';
import { changedRows, COMPARE_ROWS, matchExercises, olderFirst, type CompareRowKey, type ExerciseMatch } from './compareRows';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

type Loaded = { id: string; session: SessionPanelData };

/** "3 sets, 10 reps, 5 kg, 30 sec, 2 times a day" (the side is shown beside the name). */
function doseLine(row: SessionExerciseRow): string {
  const parts = [
    row.sets !== null ? text('compare_sets', { count: row.sets }) : null,
    row.reps !== null ? text('compare_reps', { count: row.reps }) : null,
    row.weight !== null ? panelText('weight_kg', { count: row.weight }) : null,
    row.duration_seconds !== null ? panelText('duration_sec', { count: row.duration_seconds }) : null,
    // frequencyParts ends with the side; the side is already in the name.
    ...frequencyParts({ ...row, side: null }),
  ].filter((part): part is string => part !== null);

  return parts.length === 0 ? text('compare_no_dose') : parts.join(text('list_separator'));
}

const longText = (value: string | null) => (isFilled(value) ? <CaseLongText text={value ?? ''} /> : <span className="text-faint-foreground">—</span>);

/** Two sessions side by side (A/B switch below 1024px): the rows that differ are tinted and marked "Changed". */
export function CaseCompare({
  patientId,
  caseId,
  ids,
  wide,
  showBack,
  onBack,
  onOpenSession,
}: {
  patientId: string;
  caseId: string;
  ids: [string, string];
  wide: boolean;
  /** The Back to sessions bar; off beside the list (from 1280px). */
  showBack: boolean;
  onBack: () => void;
  onOpenSession: (id: string) => void;
}) {
  const { locale } = useLocale();
  const first = useCaseSessionData(patientId, caseId, ids[0]);
  const second = useCaseSessionData(patientId, caseId, ids[1]);
  const [shown, setShown] = useState<'a' | 'b'>('a');
  const phone = !wide;

  const loaded = first.data !== undefined && second.data !== undefined;
  const [a, b] = useMemo<[Loaded, Loaded] | [null, null]>(() => {
    if (first.data === undefined || second.data === undefined) return [null, null];
    const [older, newer] = olderFirst({ id: ids[0], session: first.data, case_ordinal: first.data.case_ordinal }, { id: ids[1], session: second.data, case_ordinal: second.data.case_ordinal });
    return [older, newer];
  }, [first.data, second.data, ids]);
  const matches = useMemo(() => (a === null || b === null ? [] : matchExercises(a.session.exercises, b.session.exercises)), [a, b]);

  const back = (
    <Button variant="outlined" size="record" type="button" icon={<Icon icon={ChevronLeftIcon} mirrored />} onClick={onBack}>
      {text('back_to_sessions')}
    </Button>
  );
  const nav = showBack ? <CaseSessionNav label={text('session_navigation')} back={back} /> : null;

  if (!loaded || a === null || b === null) {
    const failed = first.isError || second.isError;

    return (
      <CaseSessionView nav={nav}>
        {failed ? (
          <ErrorState
            size="compact"
            description={text('compare_load_failed')}
            onRetry={() => void Promise.all([first.refetch(), second.refetch()])}
            retrying={first.isFetching || second.isFetching}
          />
        ) : (
          <PageSkeleton variant="detail" />
        )}
      </CaseSessionView>
    );
  }

  const changed = changedRows(a.session, b.session, matches);
  const changedKeys = COMPARE_ROWS.filter((key) => changed[key]);
  const title = (session: SessionPanelData) => (session.case_ordinal === null ? panelText('session_heading_plain') : text('session_title', { number: session.case_ordinal }));
  const summary = changedKeys.length === 0
    ? text('compare_no_changes')
    : changedKeys.length === 1
      ? text('compare_summary_one', { rows: text(`compare_row_${changedKeys[0]}`) })
      : text('compare_summary_many', { count: changedKeys.length, rows: changedKeys.map((key) => text(`compare_row_${key}`)).join(text('list_separator')) });

  const cell = (key: CompareRowKey, session: SessionPanelData, side: 'a' | 'b'): ReactNode => {
    switch (key) {
      case 'date':
        return formatServerDay(session.date_label, locale, session.date);
      case 'duration':
        return session.duration ? panelText('minutes', { count: session.duration }) : '—';
      case 'pain':
        return session.pain_before === null && session.pain_after === null ? '—' : (
          <PainChange before={session.pain_before} after={session.pain_after} label={text('pain_before_after_value', { before: session.pain_before ?? '—', after: session.pain_after ?? '—' })} />
        );
      case 'notes':
        return longText(session.notes);
      case 'feedback':
        return longText(session.feedback);
      case 'treatment':
        return longText(session.treatment);
      case 'exercises':
        return <ExerciseList matches={matches} side={side} />;
      case 'payment':
        return session.payment.count > 0
          ? <PaymentPill paid>{text('compare_payment_recorded', { count: session.payment.count, total: session.payment.total })}</PaymentPill>
          : <PaymentPill paid={false}>{text('compare_payment_none')}</PaymentPill>;
      case 'assessments':
        return session.templates.length === 0 ? text('compare_none_assigned') : (
          <ul className="m-0 flex list-none flex-col gap-1 p-0">
            {session.templates.map((template) => (
              <li key={template.id}>{text(template.filled ? 'compare_template_filled' : 'compare_template_open', { name: template.name })}</li>
            ))}
          </ul>
        );
    }
  };

  const open = (entry: Loaded) => (
    <Button
      variant="outlined"
      size="record"
      type="button"
      aria-label={entry.session.case_ordinal === null ? text('open_session') : text('open_session_number', { number: entry.session.case_ordinal })}
      onClick={() => onOpenSession(entry.id)}
    >
      {text('open_session')}
    </Button>
  );

  const rowShell = (key: CompareRowKey, children: ReactNode) => (
    <div
      key={key}
      data-changed={changed[key] ? '' : undefined}
      className={cn(
        'grid gap-x-4 gap-y-1.5 rounded-md px-3 py-2.5 text-sm',
        wide ? 'grid-cols-[8rem_minmax(0,1fr)_minmax(0,1fr)]' : 'grid-cols-1',
        changed[key] && 'bg-primary-soft',
      )}
    >
      <div className="flex flex-wrap content-start items-baseline gap-x-2 gap-y-0.5 self-start font-semibold text-foreground">
        <span>{text(`compare_row_${key}`)}</span>
        {changed[key] ? <span className="text-xs font-medium text-primary-ink">{text('compare_changed')}</span> : null}
      </div>
      {children}
    </div>
  );

  const body = phone
    ? (() => {
        const entry = shown === 'a' ? a : b;
        return COMPARE_ROWS.map((key) => rowShell(key, <div className="min-w-0">{cell(key, entry.session, shown)}</div>));
      })()
    : COMPARE_ROWS.map((key) => rowShell(key, (
        <>
          <div className="min-w-0">{cell(key, a.session, 'a')}</div>
          <div className="min-w-0">{cell(key, b.session, 'b')}</div>
        </>
      )));

  return (
    <CaseSessionView nav={nav}>
      <Card spacing="relaxed" header={<CaseCardTitle icon={ClipboardListIcon}>{text('compare_title')}</CaseCardTitle>} divided={false}>
        <div className="flex min-w-0 flex-col gap-3">
          <p className="m-0 text-sm leading-normal text-muted-foreground" aria-live="polite">{summary}</p>
          {phone ? (
            <>
              <SegmentedControl
                variant="tint"
                fillBelow
                label={text('compare_switch')}
                value={shown}
                onChange={(next) => setShown(next === 'b' ? 'b' : 'a')}
                options={[{ value: 'a', label: title(a.session) }, { value: 'b', label: title(b.session) }]}
              />
              <div>{open(shown === 'a' ? a : b)}</div>
            </>
          ) : (
            <div className="grid grid-cols-[8rem_minmax(0,1fr)_minmax(0,1fr)] gap-x-4 px-3">
              <span />
              {[a, b].map((entry) => (
                <div key={entry.id} className="flex min-w-0 flex-col items-start gap-2">
                  <h3 className="m-0 text-base font-semibold">{title(entry.session)}</h3>
                  {open(entry)}
                </div>
              ))}
            </div>
          )}
          <div className="flex flex-col gap-1">{body}</div>
        </div>
      </Card>
    </CaseSessionView>
  );
}

/** One session's exercises (from the matches): a changed one says so, an added one is "Added", a removed one "Removed" (on the older session). */
function ExerciseList({ matches, side }: { matches: ExerciseMatch[]; side: 'a' | 'b' }) {
  const rows = matches.flatMap((match) => {
    const row = side === 'a' ? match.a : match.b;
    return row === null ? [] : [{ row, status: match.status }];
  });
  if (rows.length === 0) return <span className="text-faint-foreground">{text('compare_no_exercises')}</span>;

  return (
    <ul className="m-0 flex list-none flex-col gap-2 p-0">
      {rows.map(({ row, status }, index) => (
        <li key={index} className="min-w-0">
          <div className="flex flex-wrap items-baseline gap-x-2">
            <span className="font-medium [overflow-wrap:anywhere]">
              {row.side === null ? row.name : `${row.name} (${panelText(SIDE_KEYS[row.side])})`}
            </span>
            {status === 'same' ? null : (
              <span className="text-xs font-medium text-primary-ink">
                {status === 'added' ? text('compare_exercise_added') : status === 'removed' ? text('compare_exercise_removed') : text('compare_changed')}
              </span>
            )}
          </div>
          <div className="text-muted-foreground">{doseLine(row)}</div>
        </li>
      ))}
    </ul>
  );
}
