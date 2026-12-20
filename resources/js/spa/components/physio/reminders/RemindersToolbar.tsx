import { SearchIcon } from '@/components/common/icons';
import type { ReminderFilter, ReminderLabel, ReminderRange } from '@/lib/api/physio/reminders';
import { formatNumber } from '@/lib/format';
import { useT } from '@/lib/i18n/I18nProvider';
import { filterTone } from './remindersFormat';
import {
  filterClass,
  filterCountClass,
  filtersClass,
  rangeClass,
  rangeOptionClass,
  searchClass,
  searchIconClass,
  searchInputClass,
  srOnlyClass,
  toolbarClass,
} from './remindersClasses';

type RemindersToolbarProps = {
  text: string;
  onText: (text: string) => void;
  ranges: { value: ReminderRange; active: boolean }[];
  filters: ReminderFilter[];
  labelText: (label: ReminderLabel) => string;
  onRange: (value: ReminderRange) => void;
  onStatus: (value: ReminderFilter['value']) => void;
};

/** The search, the Past date range and the status filters with their counts. */
export function RemindersToolbar({ text, onText, ranges, filters, labelText, onRange, onStatus }: RemindersToolbarProps) {
  const { t } = useT();

  const filterLabel = (filter: ReminderFilter) =>
    filter.value === '' ? t('physio.reminders_page.filter_all') : filter.value === 'no_confirmation' ? t('physio.reminders_page.filter_no_confirmation') : labelText(filter.value);

  return (
    <div className={toolbarClass}>
      <div className={searchClass} role="search">
        <label className={srOnlyClass} htmlFor="rm-search">
          {t('physio.reminders_page.search')}
        </label>
        <SearchIcon className={searchIconClass} strokeWidth={1.5} aria-hidden="true" />
        <input id="rm-search" className={searchInputClass} type="search" dir="auto" maxLength={100} placeholder={t('physio.reminders_page.search')} value={text} onChange={(event) => onText(event.target.value)} />
      </div>

      {ranges.length > 0 ? (
        <div className={rangeClass} role="group" aria-label={t('physio.reminders_page.range_group')}>
          {ranges.map((option) => (
            <button key={option.value} type="button" className={rangeOptionClass(option.active)} data-range={option.value} aria-pressed={option.active} onClick={() => onRange(option.value)}>
              {t(`physio.reminders_page.range_${option.value}`)}
            </button>
          ))}
        </div>
      ) : null}

      {filters.length > 0 ? (
        <div className={filtersClass} role="group" aria-label={t('physio.reminders_page.filter_group')}>
          {filters.map((filter) => {
            const tone = filterTone(filter);

            return (
              <button
                key={filter.value || 'all'}
                type="button"
                className={filterClass(filter.active, tone === 'alert')}
                data-filter={filter.value !== '' ? filter.value : 'all'}
                aria-pressed={filter.active}
                onClick={() => onStatus(filter.value)}
              >
                <span>{filterLabel(filter)}</span>
                {filter.count !== null ? <span className={filterCountClass(filter.active, tone)}>{formatNumber(filter.count)}</span> : null}
              </button>
            );
          })}
        </div>
      ) : null}
    </div>
  );
}
