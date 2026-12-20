import { EmptyState } from '@/components/common/EmptyState';
import { CalendarDaysIcon, FunnelIcon, MessagesSquareIcon, SearchIcon } from '@/components/common/icons';
import type { ReminderRange, RemindersPage as RemindersPayload } from '@/lib/api/physio/reminders';
import { useT } from '@/lib/i18n/I18nProvider';
import { emptyLinkClass } from './remindersClasses';

type RemindersEmptyProps = {
  state: RemindersPayload['empty_state'];
  limited: boolean;
  range: ReminderRange | null;
  onClearSearch: () => void;
  onClearStatus: () => void;
  onShowAllDates: () => void;
};

/** The page's empty states (partials/empty-state.blade.php): while a limited Past range is in force every one offers all dates. */
export function RemindersEmpty({ state, limited, range, onClearSearch, onClearStatus, onShowAllDates }: RemindersEmptyProps) {
  const { t } = useT();
  const link = (label: string, onClick: () => void, extra?: string) => (
    <button type="button" className={emptyLinkClass} onClick={onClick} data-action={extra}>{label}</button>
  );

  switch (state) {
    case 'search':
      return (
        <EmptyState
          appearance="physio"
          icon={SearchIcon}
          title={t('physio.reminders_page.empty_search_title')}
          action={
            <>
              {link(t('physio.reminders_page.clear_search'), onClearSearch)}
              {limited ? link(t('physio.reminders_page.search_all_dates'), onShowAllDates, 'show-all-dates') : null}
            </>
          }
        />
      );
    case 'filter':
      return (
        <EmptyState
          appearance="physio"
          icon={FunnelIcon}
          title={t('physio.reminders_page.empty_filter_title')}
          description={t('physio.reminders_page.empty_filter_body')}
          action={
            <>
              {link(t('physio.reminders_page.show_all'), onClearStatus)}
              {limited ? link(t('physio.reminders_page.show_all_dates'), onShowAllDates, 'show-all-dates') : null}
            </>
          }
        />
      );
    case 'range':
      return (
        <EmptyState
          appearance="physio"
          icon={CalendarDaysIcon}
          title={t(range === '30' ? 'physio.reminders_page.empty_range_title_30' : 'physio.reminders_page.empty_range_title_7')}
          description={t('physio.reminders_page.empty_range_body')}
          action={link(t('physio.reminders_page.show_all'), onShowAllDates, 'show-all-dates')}
        />
      );
    case 'past':
      return <EmptyState appearance="physio" icon={MessagesSquareIcon} title={t('physio.reminders_page.empty_past_title')} description={t('physio.reminders_page.empty_past_body')} />;
    default:
      return <EmptyState appearance="physio" icon={CalendarDaysIcon} title={t('physio.reminders_page.empty_upcoming_title')} description={t('physio.reminders_page.empty_upcoming_body')} />;
  }
}
