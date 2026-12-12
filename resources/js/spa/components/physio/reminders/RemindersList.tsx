import { InfoIcon } from '@/components/common/icons';
import type { ReminderLabel, ReminderRow, ReminderTab, RemindersPage as RemindersPayload } from '@/lib/api/physio/reminders';
import { formatNumber } from '@/lib/format';
import { useT } from '@/lib/i18n/I18nProvider';
import type { Locale } from '@/lib/i18n/translator';
import { ReminderItem } from './ReminderItem';
import { pageWindow } from './remindersFormat';
import {
  captionClass,
  colHeadClass,
  headRowClass,
  noteClass,
  noteIconClass,
  pageButtonClass,
  paginationClass,
  paginationControlsClass,
  paginationTextClass,
  tableClass,
  tableWrapClass,
  theadClass,
} from './remindersClasses';

type RemindersListProps = {
  rows: ReminderRow[];
  tab: ReminderTab;
  meta: RemindersPayload['meta'] | undefined;
  locale: Locale;
  labelText: (label: ReminderLabel) => string;
  onPage: (number: number) => void;
};

/** The reminders table (cards on narrow content), the read-receipts note and the pages. */
export function RemindersList({ rows, tab, meta, locale, labelText, onPage }: RemindersListProps) {
  const { t } = useT();
  const isPast = tab === 'past';

  return (
    <>
      <div className={tableWrapClass}>
        <table className={tableClass}>
          <caption className={captionClass}>{isPast ? t('physio.reminders_page.caption_past') : t('physio.reminders_page.caption_upcoming')}</caption>
          <thead className={theadClass}>
            <tr className={headRowClass}>
              <th scope="col" className={colHeadClass('patient')}>{t('physio.reminders_page.col_patient')}</th>
              <th scope="col" className={colHeadClass('appt')}>{t('physio.reminders_page.col_appointment')}</th>
              <th scope="col" className={colHeadClass('status')} aria-describedby="rm-read-note">{t('physio.reminders_page.col_status')}</th>
            </tr>
          </thead>

          {rows.map((row, index) => {
            const newDay = !isPast && row.day_key !== null && row.day_key !== rows[index - 1]?.day_key;

            return <ReminderItem key={row.key} row={row} tab={tab} locale={locale} labelText={labelText} dayHeading={newDay ? row.day_label : null} />;
          })}
        </table>
      </div>

      <p className={noteClass} id="rm-read-note">
        <InfoIcon className={noteIconClass} strokeWidth={1.5} aria-hidden="true" />
        <span>{t('physio.reminders_page.read_note')}</span>
      </p>

      {meta ? (
        <nav className={paginationClass} aria-label={t('physio.reminders_page.pages_label')}>
          <p className={paginationTextClass} aria-live="polite">
            {t('physio.reminders_page.showing', { from: formatNumber(meta.from ?? 0), to: formatNumber(meta.to ?? 0), total: formatNumber(meta.total) })}
          </p>
          {meta.last_page > 1 ? (
            <div className={paginationControlsClass}>
              <button type="button" className={pageButtonClass()} disabled={meta.current_page <= 1} aria-label={t('physio.reminders_page.previous_page')} onClick={() => onPage(Math.max(1, meta.current_page - 1))}>
                {t('physio.reminders_page.previous')}
              </button>
              {pageWindow(meta.current_page, meta.last_page).map((number) => (
                <button key={number} type="button" className={pageButtonClass(number === meta.current_page)} aria-current={number === meta.current_page ? 'page' : undefined} onClick={() => onPage(number)}>
                  {formatNumber(number)}
                </button>
              ))}
              <button type="button" className={pageButtonClass()} disabled={meta.current_page >= meta.last_page} aria-label={t('physio.reminders_page.next_page')} onClick={() => onPage(Math.min(meta.last_page, meta.current_page + 1))}>
                {t('physio.reminders_page.next')}
              </button>
            </div>
          ) : null}
        </nav>
      ) : null}
    </>
  );
}
