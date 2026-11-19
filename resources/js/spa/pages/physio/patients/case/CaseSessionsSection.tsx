import type { ReactNode } from 'react';
import { Button } from '@/components/common/Button';
import { CollapsibleCard } from '@/components/common/CollapsibleCard';
import { EmptyState } from '@/components/common/EmptyState';
import { PainProgressionCard } from '@/components/common/casepage/PainProgressionCard';
import { SessionCard, SessionCarousel } from '@/components/common/casepage/SessionCarousel';
import { CalendarDaysIcon, ChartColumnIcon, Icon, PlusIcon } from '@/components/common/icons';
import { formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import type { CaseDetail } from '../../../../lib/api/physio/cases';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

/** Sessions (Filament #patient-case-sessions): the pain progression chart, the card carousel and the selected session's panel (`panel`). */
export function CaseSessionsSection({
  data,
  selectedId,
  selectedOrdinal,
  showPainProgression,
  onSelect,
  onNewSession,
  panel,
}: {
  data: CaseDetail;
  selectedId: string;
  /** The open session's case ordinal: ids are re-encrypted on every response, so the card is matched by this. */
  selectedOrdinal: number | null;
  showPainProgression: boolean;
  onSelect: (id: string, active: boolean) => void;
  onNewSession: () => void;
  panel: ReactNode;
}) {
  const { locale } = useLocale();
  const progression = data.pain_progression;
  const metaOf = (session: CaseDetail['sessions'][number]): string => {
    const minutes = session.duration ? text('minutes_short', { count: session.duration }) : '—';
    const pain = session.pain_before !== null || session.pain_after !== null
      ? ` · ${text('pain_change', { before: session.pain_before ?? '—', after: session.pain_after ?? '—' })}`
      : '';

    return `${minutes}${pain}`;
  };

  return (
    <CollapsibleCard
      id="patient-case-sessions"
      title={text('sessions')}
      subtitle={text('sessions_subtitle')}
      collapsedSubtitle={text('tap_to_expand')}
      defaultOpen
      persistKey="theralink.physio.caseDetail.sessionsOpen"
      actions={data.closed ? undefined : (
        <Button variant="primary" size="record" type="button" icon={<Icon icon={PlusIcon} />} onClick={onNewSession}>{text('new_session')}</Button>
      )}
    >
      {showPainProgression && (progression.hasChart || data.sessions.length > 0) ? (
        <PainProgressionCard
          title={text('pain_progression')}
          subtitle={text('pain_progression_subtitle')}
          chartLabel={text('pain_chart_label')}
          points={progression.points}
          hasChart={progression.hasChart}
          labels={{ before: text('pain_before'), after: text('pain_after'), progression: (value) => text('progression_line', { value }) }}
          empty={<EmptyState appearance="physio" size="compact" icon={ChartColumnIcon} title={text('not_enough_pain_data')} description={text('not_enough_pain_data_hint')} />}
        />
      ) : null}

      {data.sessions.length === 0 ? (
        <EmptyState appearance="physio" size="compact" icon={CalendarDaysIcon} title={text('no_sessions_yet')} description={text('add_the_first_session')} />
      ) : (
        <>
          <SessionCarousel label={text('case_sessions')} previousLabel={text('scroll_sessions_left')} nextLabel={text('scroll_sessions_right')}>
            {data.sessions.map((session) => {
              const active = selectedId === session.id || (selectedOrdinal !== null && session.case_ordinal === selectedOrdinal);
              return (
              <SessionCard
                key={session.id}
                ordinal={session.case_ordinal === null ? '#' : `#${session.case_ordinal}`}
                date={session.date_label ? formatServerDay(session.date_label, locale, session.date) : '—'}
                meta={metaOf(session)}
                active={active}
                onSelect={() => onSelect(session.id, active)}
              />
              );
            })}
          </SessionCarousel>
          {panel}
        </>
      )}
    </CollapsibleCard>
  );
}
