import type { ReactNode } from 'react';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { EmptyState } from '@/components/common/EmptyState';
import { CaseSessionList, CaseSessionNav, CaseSessionRow, CaseSessionView, CaseSplitView } from '@/components/common/casepage/CaseSessionList';
import { PainChange } from '@/components/common/casepage/PainLevel';
import { CalendarDaysIcon, ChevronLeftIcon, ChevronRightIcon, Icon, PlusIcon } from '@/components/common/icons';
import { useIsMobile } from '@/lib/hooks/use-mobile';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import type { CaseDetail } from '../../../../lib/api/physio/cases';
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
 * No sessions: one empty state across the tab, with Add session on an open case. The header's Add session is the only
 * other one.
 */
export function CaseSessionsTab({
  data,
  split,
  selectedId,
  selectedOrdinal,
  returnId,
  onSelect,
  onBack,
  onStep,
  onAddSession,
  panel,
}: {
  data: CaseDetail;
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
  panel: ReactNode;
}) {
  const { locale } = useLocale();
  // Below 768px previous and next are 44px icon buttons, so the bar keeps to one row beside Back to sessions.
  const phone = useIsMobile();
  const sessions = sessionsNewestFirst(data.sessions);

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
            <Button writes variant="primary" size="record" type="button" icon={<Icon icon={PlusIcon} />} onClick={onAddSession}>{text('add_session')}</Button>
          )}
        />
      </Card>
    );
  }

  const current = openSessionIndex(sessions, selectedId, selectedOrdinal);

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
            onClick={() => onSelect(session.id)}
          />
        );
      })}
    </CaseSessionList>
  );

  if (split) {
    return <CaseSplitView list={list}>{selectedId === '' ? null : panel}</CaseSplitView>;
  }

  if (selectedId === '') {
    return list;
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
            <Button variant="outlined" size="record" type="button" icon={<Icon icon={ChevronLeftIcon} mirrored />} onClick={onBack}>
              {text('back_to_sessions')}
            </Button>
          )}
        >
          <Button
            variant="outlined"
            size="record"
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
            size="record"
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
