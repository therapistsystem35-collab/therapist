import { caseAction, caseIconAction } from '@/components/common/casepage/CaseControls';
import { useState, type ReactNode } from 'react';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { EmptyState } from '@/components/common/EmptyState';
import { CaseSessionList, CaseSessionNav, CaseSessionRow, CaseSessionView, CaseSplitView } from '@/components/common/casepage/CaseSessionList';
import { PainChange } from '@/components/common/casepage/PainLevel';
import { CalendarDaysIcon, ChevronLeftIcon, ChevronRightIcon, ClipboardListIcon, Icon, PlusIcon } from '@/components/common/icons';
import { useIsMobile } from '@/lib/hooks/use-mobile';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import type { CaseDetail } from '../../../../lib/api/physio/cases';
import { CaseCompare, CompareShortcuts } from './compare/CaseCompare';
import { openSessionIndex, sessionDay, sessionsNewestFirst } from './caseFormat';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

/**
 * Sessions, as list and detail. The list is newest first, one compact row per session (number, date, duration, pain
 * before and after), the whole row opening that session.
 *
 * - `split` (1280px and up): the list in a sticky start pane beside the open session (`panel`). The page picks the
 *   latest session when none is in the URL.
 * - Below: the full-width list with no session open; with one open, only the session under a bar holding Back to
 *   sessions and the previous (older) and next (newer) session, each disabled at its end of the list (icon buttons
 *   below 768px, named "Previous session" / "Next session").
 *
 * Compare (two or more sessions): a button over the list turns on selection (a checkbox per row, at most two) with a bar
 * holding "2 selected", Compare and Cancel. The compare view (`compare`, the two ids from the URL) takes the place of the
 * whole tab, with a way back at every width.
 *
 * No sessions: one empty state across the tab, with Add session on an open case. The header's Add session is the only
 * other one.
 */
export function CaseSessionsTab({
  patientId,
  caseId,
  data,
  wide,
  split,
  selectedId,
  selectedOrdinal,
  returnId,
  onSelect,
  onBack,
  onStep,
  onAddSession,
  onPrefetch,
  compare,
  onCompare,
  onCloseCompare,
  panel,
}: {
  patientId: string;
  caseId: string;
  data: CaseDetail;
  /** 1024px and up (the compare view's two columns). */
  wide: boolean;
  /** 1280px and up: list and session side by side. */
  split: boolean;
  /** The `session_id` in the URL, or ''. */
  selectedId: string;
  selectedOrdinal: number | null;
  /** The row to focus as the list comes back (the session the user just left with Back to sessions). */
  returnId: string | null;
  onSelect: (id: string) => void;
  onBack: () => void;
  /** Previous or next: the session to show instead of the open one. */
  onStep: (id: string) => void;
  onAddSession: () => void;
  /** Pointer over or focus on a session row: warm that session's data. */
  onPrefetch: (id: string) => void;
  /** The two session ids of `?compare=`, or null. */
  compare: [string, string] | null;
  onCompare: (ids: [string, string]) => void;
  /** Back from the compare view to the list. */
  onCloseCompare: () => void;
  panel: ReactNode;
}) {
  const { locale } = useLocale();
  // Below 768px previous and next are 44px icon buttons, so the bar keeps to one row beside Back to sessions.
  const phone = useIsMobile();
  const sessions = sessionsNewestFirst(data.sessions);
  const [selecting, setSelecting] = useState(false);
  const [picked, setPicked] = useState<string[]>([]);
  const endSelecting = () => {
    setSelecting(false);
    setPicked([]);
  };

  if (sessions.length === 0) {
    return (
      <Card spacing="relaxed">
        <EmptyState
          appearance="physio"
          size="compact"
          icon={CalendarDaysIcon}
          title={text('no_sessions_yet')}
          description={text('add_the_first_session')}
          action={data.closed ? undefined : (
            <Button writes variant="primary" size="record" faceClassName={caseAction} type="button" icon={<Icon icon={PlusIcon} />} onClick={onAddSession}>{text('add_session')}</Button>
          )}
        />
      </Card>
    );
  }

  const current = openSessionIndex(sessions, selectedId, selectedOrdinal);

  if (compare !== null) {
    return (
      <CaseCompare
        closed={data.closed}
        patientId={patientId}
        caseId={caseId}
        caseTitle={data.title}
        patientName={data.patient_name}
        sessions={sessions}
        ids={compare}
        wide={wide}
        onCompare={onCompare}
        onBack={onCloseCompare}
        onOpenSession={onSelect}
      />
    );
  }

  const list = (
    <CaseSessionList label={text('sessions')} scroll={split} currentId={selectedId}>
      {sessions.map((session, index) => {
        const number = session.case_ordinal === null ? '—' : `#${session.case_ordinal}`;
        const date = sessionDay(session, locale);
        const duration = session.duration ? text('minutes_short', { count: session.duration }) : '';
        const pain = text('pain_before_after_value', { before: session.pain_before ?? '—', after: session.pain_after ?? '—' });
        const label = [number, date, duration, pain].filter((part) => part !== '').join(text('list_separator'));

        return (
          <CaseSessionRow
            key={session.id}
            selected={index === current}
            label={label}
            number={number}
            date={date}
            duration={duration}
            pain={<PainChange before={session.pain_before} after={session.pain_after} label={pain} />}
            focusOnMount={returnId !== null && session.id === returnId}
            onPrefetch={() => onPrefetch(session.id)}
            selection={selecting ? {
              checked: picked.includes(session.id),
              disabled: picked.length >= 2,
              label: text('compare_select_session', { label }),
              onChange: (checked) => setPicked((now) => (checked ? [...now, session.id].slice(0, 2) : now.filter((id) => id !== session.id))),
            } : undefined}
            onClick={() => onSelect(session.id)}
          />
        );
      })}
    </CaseSessionList>
  );

  const toolbar = sessions.length < 2 ? null : selecting ? (
    <div role="group" aria-label={text('compare')} className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-border bg-card px-3 py-2">
      <span role="status" className="text-sm text-muted-foreground">{picked.length === 2 ? text('compare_selected', { count: picked.length }) : text('compare_pick_two')}</span>
      <span className="flex items-center gap-2">
        <Button
          variant="primary"
          size="record" faceClassName={caseAction}
          type="button"
          disabled={picked.length !== 2}
          onClick={() => {
            const [first, second] = picked;
            endSelecting();
            if (first !== undefined && second !== undefined) onCompare([first, second]);
          }}
        >
          {text('compare')}
        </Button>
        <Button variant="outlined" size="record" faceClassName={caseAction} type="button" onClick={endSelecting}>{t('kit.cancel')}</Button>
      </span>
    </div>
  ) : (
    <div className="flex flex-wrap items-center gap-2 rounded-lg border border-border bg-card p-2 xl:flex-col xl:items-stretch">
      <Button variant="tinted" size="record" faceClassName={caseAction} type="button" icon={<Icon icon={ClipboardListIcon} />} onClick={() => setSelecting(true)}>{text('compare')}</Button>
      <div className="flex w-full items-stretch divide-x divide-border sm:w-auto sm:flex-1 [&_button]:flex-1 [&_button]:border-0 [&_button]:px-2 [&_button]:text-[13px] [&_button]:text-primary-ink">
        <CompareShortcuts sessions={sessions} onCompare={onCompare} />
      </div>
    </div>
  );
  const listWithToolbar = (
    <div className="flex min-w-0 flex-col gap-2">
      {toolbar}
      <div className="text-end text-xs font-medium tabular-nums text-muted-foreground">{text('pain_key')}</div>
      {list}
    </div>
  );
  if (split) {
    return <CaseSplitView list={listWithToolbar}>{selectedId === '' ? null : panel}</CaseSplitView>;
  }

  if (selectedId === '') {
    return listWithToolbar;
  }

  // Newest first: the previous (older) session is the next row down, the next (newer) one the row above.
  const older = current >= 0 ? sessions[current + 1] : undefined;
  const newer = current > 0 ? sessions[current - 1] : undefined;

  return (
    <CaseSessionView
      nav={(
        <CaseSessionNav
          label={text('session_navigation')}
          back={(
            <Button variant="outlined" size="record" faceClassName={caseAction} type="button" icon={<Icon icon={ChevronLeftIcon} mirrored />} onClick={onBack}>
              {text('back_to_sessions')}
            </Button>
          )}
        >
          <Button
            variant="outlined"
            size="record" faceClassName={phone ? caseIconAction : caseAction}
            type="button"
            iconOnly={phone}
            aria-label={text('previous_session')}
            disabled={older === undefined}
            icon={<Icon icon={ChevronLeftIcon} mirrored />}
            onClick={() => {
              if (older !== undefined) onStep(older.id);
            }}
          >
            {text('previous')}
          </Button>
          <Button
            variant="outlined"
            size="record" faceClassName={phone ? caseIconAction : caseAction}
            type="button"
            iconOnly={phone}
            aria-label={text('next_session')}
            disabled={newer === undefined}
            icon={phone ? <Icon icon={ChevronRightIcon} mirrored /> : undefined}
            onClick={() => {
              if (newer !== undefined) onStep(newer.id);
            }}
          >
            {text('next')}
            {phone ? null : <Icon icon={ChevronRightIcon} mirrored />}
          </Button>
        </CaseSessionNav>
      )}
    >
      {panel}
    </CaseSessionView>
  );
}
