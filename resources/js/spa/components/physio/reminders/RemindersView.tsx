import { useEffect, useRef, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { CalendarDaysIcon, ChevronDownIcon, ChevronRightIcon, FunnelIcon, InfoIcon, LockIcon, MessagesSquareIcon, SearchIcon } from '@/components/common/icons';
import { Page } from '@/components/common/layout/Page';
import { Ltr, ltrText } from '@/components/common/Ltr';
import {
  usePhysioReminders,
  type ReminderFilter,
  type ReminderLabel,
  type ReminderRange,
  type ReminderRow,
  type ReminderTab,
  type RemindersPage as RemindersPayload,
} from '@/lib/api/physio/reminders';
import { formatNumber } from '@/lib/format';
import { useT } from '@/lib/i18n/I18nProvider';
import type { Locale } from '@/lib/i18n/translator';
import { usePageMeta } from '@/lib/shell/pageMeta';
import { barSegments, CHIP_TONE, filterTone, hintKey, localEvent, localStamp, pageWindow, stepLabelKey } from './remindersFormat';

const SUBSCRIPTION = '/physio-dashboard/subscription';

const profileUrl = (patientId: string) => `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}`;

/** Server-printed English that has no Arabic form (backend frozen) keeps its reading order inside Arabic text. */
const raw = (text: string, locale: Locale) => (locale === 'ar' && /[A-Za-z]/.test(text) ? <Ltr>{text}</Ltr> : text);

const cx = (...names: Array<string | false | null | undefined>) => names.filter(Boolean).join(' ');

type Translate = ReturnType<typeof useT>['t'];

/**
 * The therapist's WhatsApp reminders (/physio-dashboard/reminders) as Filament draws it (pages/reminders.blade.php and its
 * partials; styles in styles/reminders-skin.css): Past and Upcoming tabs, a search, the Past date range, status filters
 * with counts, a table that becomes cards on narrow content, the Past timeline under each row, and pages. The URL keeps
 * tab, search, status, range and page. A plan without reminders shows the lock screen instead of data.
 */
export function RemindersView() {
  const { t, locale } = useT();
  usePageMeta({ title: t('physio.reminders_page.title'), breadcrumbs: [{ url: null, label: t('physio.reminders_page.title') }] });

  const [params, setParams] = useSearchParams();
  const tab: ReminderTab = params.get('tab') === 'upcoming' ? 'upcoming' : 'past';
  const search = params.get('q') ?? '';
  const status = params.get('status') ?? '';
  const range = params.get('range') ?? '';
  const page = Math.max(1, Number(params.get('page') ?? '1') || 1);

  const update = (changes: Record<string, string>, resetPage = true) =>
    setParams(
      (current) => {
        const next = new URLSearchParams(current);
        for (const [key, value] of Object.entries({ ...changes, ...(resetPage ? { page: '' } : {}) })) {
          if (value === '') next.delete(key);
          else next.set(key, value);
        }
        return next;
      },
      { replace: true },
    );

  // The search box types freely and reaches the URL after a pause (Filament: wire:model.live.debounce.400ms).
  const [text, setText] = useState(search);
  const pushed = useRef(search);
  useEffect(() => {
    if (search !== pushed.current) {
      pushed.current = search;
      setText(search);
    }
  }, [search]);
  useEffect(() => {
    if (text === pushed.current) return undefined;
    const timer = window.setTimeout(() => {
      pushed.current = text;
      update({ q: text });
    }, 400);
    return () => window.clearTimeout(timer);
    // `update` only wraps setParams, which the router keeps stable enough for one pending timer.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [text]);

  const query = usePhysioReminders({ tab, q: search.trim(), status, range, page });
  const data = query.data;
  const listTop = useRef<HTMLElement>(null);
  const labelText = (label: ReminderLabel) => t(`physio.reminders_page.label_${label}`);

  const scrollListTop = () => {
    const reduceMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;
    listTop.current?.scrollIntoView?.({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
  };

  if (data?.locked) {
    const plan = data.upgrade_plan !== null && data.upgrade_plan !== '' ? data.upgrade_plan : null;

    return (
      <Page>
        <div className="rm-page rm-page--locked">
          <header className="rm-page__header">
            <div className="rm-page__heading">
              <h1 className="rm-page__title">{t('physio.reminders_page.title')}</h1>
              <p className="rm-page__subtitle">{t('physio.reminders_page.locked_subtitle')}</p>
            </div>
          </header>

          <section className="tl-feature-lock" aria-labelledby="tl-feature-lock-title">
            <div className="tl-feature-lock__card">
              <span className="tl-feature-lock__icon-wrap" aria-hidden="true">
                <LockIcon className="tl-feature-lock__icon" strokeWidth={1.5} />
              </span>
              {plan !== null ? <p className="tl-feature-lock__badge">{t('physio.reminders_page.locked_plan_badge', { plan: ltrText(plan) })}</p> : null}
              <h2 id="tl-feature-lock-title" className="tl-feature-lock__title">
                {plan !== null ? t('physio.reminders_page.locked_title_plan', { plan: ltrText(plan) }) : t('physio.reminders_page.locked_title_none')}
              </h2>
              <p className="tl-feature-lock__body">{t('physio.reminders_page.locked_body')}</p>
              <Link to={SUBSCRIPTION} className="tl-feature-lock__button">
                <span>{t('physio.reminders_page.upgrade')}</span>
                <ChevronRightIcon className="tl-feature-lock__button-icon rtl:rotate-180" strokeWidth={1.5} aria-hidden="true" />
              </Link>
            </div>
          </section>
        </div>
      </Page>
    );
  }

  const list: RemindersPayload | undefined = data;
  const rows = list?.rows ?? [];
  const meta = list?.meta;
  const isPast = tab === 'past';
  const busy = query.isFetching && !query.isPending;

  const filterLabel = (filter: ReminderFilter) =>
    filter.value === '' ? t('physio.reminders_page.filter_all') : filter.value === 'no_confirmation' ? t('physio.reminders_page.filter_no_confirmation') : labelText(filter.value);

  const showAllDates = () => update({ range: 'all' });

  return (
    <Page>
      <div className="rm-page">
        <header className="rm-page__header">
          <div className="rm-page__heading">
            <h1 className="rm-page__title">{t('physio.reminders_page.title')}</h1>
            <p className="rm-page__subtitle">{t('physio.reminders_page.subtitle')}</p>
          </div>
          <nav className="rm-tabs" role="tablist" aria-label={t('physio.reminders_page.tabs_label')} ref={listTop}>
            <button type="button" role="tab" className={cx('rm-tabs__tab', isPast && 'rm-tabs__tab--active')} aria-selected={isPast} onClick={() => update({ tab: '', status: '' })}>
              {t('physio.reminders_page.tab_past')}
            </button>
            <button type="button" role="tab" className={cx('rm-tabs__tab', !isPast && 'rm-tabs__tab--active')} aria-selected={!isPast} onClick={() => update({ tab: 'upcoming', status: '' })}>
              {t('physio.reminders_page.tab_upcoming')}
            </button>
          </nav>
        </header>

        {list?.paused ? (
          <div className="rm-notice" role="status" data-notice="paused">
            <InfoIcon className="rm-notice__icon" strokeWidth={1.5} aria-hidden="true" />
            <div>
              <p className="rm-notice__title">{t('physio.reminders_page.paused_title')}</p>
              <p className="rm-notice__body">{t('physio.reminders_page.paused_body')}</p>
            </div>
          </div>
        ) : null}

        <section className="rm-panel" data-view={tab} aria-label={isPast ? t('physio.reminders_page.section_past') : t('physio.reminders_page.section_upcoming')}>
          <div className="rm-toolbar">
            <div className="rm-search" role="search">
              <label className="rm-sr-only" htmlFor="rm-search">
                {t('physio.reminders_page.search')}
              </label>
              <SearchIcon className="rm-search__icon" strokeWidth={1.5} aria-hidden="true" />
              <input id="rm-search" type="search" dir="auto" maxLength={100} placeholder={t('physio.reminders_page.search')} value={text} onChange={(event) => setText(event.target.value)} />
            </div>

            {(list?.ranges ?? []).length > 0 ? (
              <div className="rm-range" role="group" aria-label={t('physio.reminders_page.range_group')}>
                {(list?.ranges ?? []).map((option) => (
                  <button key={option.value} type="button" className={cx('rm-range__opt', option.active && 'rm-range__opt--active')} data-range={option.value} aria-pressed={option.active} onClick={() => update({ range: option.value })}>
                    {t(`physio.reminders_page.range_${option.value as ReminderRange}`)}
                  </button>
                ))}
              </div>
            ) : null}

            {(list?.filters ?? []).length > 0 ? (
              <div className="rm-filters" role="group" aria-label={t('physio.reminders_page.filter_group')}>
                {(list?.filters ?? []).map((filter) => {
                  const tone = filterTone(filter);

                  return (
                    <button
                      key={filter.value || 'all'}
                      type="button"
                      className={cx('rm-filter', filter.active && 'rm-filter--active', tone === 'alert' && 'rm-filter--alert', tone === 'warn' && 'rm-filter--warn')}
                      data-filter={filter.value !== '' ? filter.value : 'all'}
                      aria-pressed={filter.active}
                      onClick={() => update({ status: filter.value })}
                    >
                      <span className="rm-filter__label">{filterLabel(filter)}</span>
                      {filter.count !== null ? <span className="rm-filter__count">{formatNumber(filter.count)}</span> : null}
                    </button>
                  );
                })}
              </div>
            ) : null}
          </div>

          <div className="rm-table-section" aria-busy={query.isFetching} data-busy={busy ? 'true' : undefined}>
            {query.isError && data === undefined ? (
              <ErrorState onRetry={() => void query.refetch()} retrying={query.isFetching} />
            ) : list === undefined ? (
              <div className="rm-table-wrap rm-table-wrap--loading" />
            ) : rows.length === 0 ? (
              <Empty t={t} state={list.empty_state} limited={list.range_limited} range={list.range} onClearSearch={() => { setText(''); update({ q: '' }); }} onClearStatus={() => update({ status: '' })} onShowAllDates={showAllDates} />
            ) : (
              <>
                <div className="rm-table-wrap">
                  <table className="rm-table">
                    <caption className="rm-sr-only">{isPast ? t('physio.reminders_page.caption_past') : t('physio.reminders_page.caption_upcoming')}</caption>
                    <thead>
                      <tr>
                        <th scope="col" className="rm-col-patient">{t('physio.reminders_page.col_patient')}</th>
                        <th scope="col" className="rm-col-appt">{t('physio.reminders_page.col_appointment')}</th>
                        <th scope="col" className="rm-col-status" aria-describedby="rm-read-note">{t('physio.reminders_page.col_status')}</th>
                      </tr>
                    </thead>

                    {rows.map((row, index) => {
                      const newDay = !isPast && row.day_key !== null && row.day_key !== rows[index - 1]?.day_key;

                      return (
                        <ReminderItem
                          key={row.key}
                          row={row}
                          tab={tab}
                          t={t}
                          locale={locale}
                          labelText={labelText}
                          dayHeading={newDay ? row.day_label : null}
                        />
                      );
                    })}
                  </table>
                </div>

                <p className="rm-note" id="rm-read-note">
                  <InfoIcon className="rm-note__icon" strokeWidth={1.5} aria-hidden="true" />
                  <span>{t('physio.reminders_page.read_note')}</span>
                </p>

                {meta ? (
                  <nav className="rm-pagination" aria-label={t('physio.reminders_page.pages_label')}>
                    <p aria-live="polite">
                      {t('physio.reminders_page.showing', { from: formatNumber(meta.from ?? 0), to: formatNumber(meta.to ?? 0), total: formatNumber(meta.total) })}
                    </p>
                    {meta.last_page > 1 ? (
                      <div className="rm-pagination__controls">
                        <button type="button" disabled={meta.current_page <= 1} aria-label={t('physio.reminders_page.previous_page')} onClick={() => { update({ page: String(Math.max(1, meta.current_page - 1)) }, false); scrollListTop(); }}>
                          {t('physio.reminders_page.previous')}
                        </button>
                        {pageWindow(meta.current_page, meta.last_page).map((number) => (
                          <button key={number} type="button" aria-current={number === meta.current_page ? 'page' : undefined} onClick={() => { update({ page: String(number) }, false); scrollListTop(); }}>
                            {formatNumber(number)}
                          </button>
                        ))}
                        <button type="button" disabled={meta.current_page >= meta.last_page} aria-label={t('physio.reminders_page.next_page')} onClick={() => { update({ page: String(Math.min(meta.last_page, meta.current_page + 1)) }, false); scrollListTop(); }}>
                          {t('physio.reminders_page.next')}
                        </button>
                      </div>
                    ) : null}
                  </nav>
                ) : null}
              </>
            )}
          </div>
        </section>
      </div>
    </Page>
  );
}

/** One reminder: an optional day heading (Upcoming), the row, and on Past the expandable timeline. */
function ReminderItem({
  row,
  tab,
  t,
  locale,
  labelText,
  dayHeading,
}: {
  row: ReminderRow;
  tab: ReminderTab;
  t: Translate;
  locale: Locale;
  labelText: (label: ReminderLabel) => string;
  dayHeading: string | null;
}) {
  const [open, setOpen] = useState(false);
  const isPast = tab === 'past';
  const tone = CHIP_TONE[row.label];
  const latest = row.sends_at ?? localEvent(row.latest_event, locale, labelText);
  const hint = hintKey(row.label, tab);
  const hintText = row.hint === null ? null : hint !== null ? t(`physio.reminders_page.${hint}`) : row.hint;
  const profile = row.patient_id !== null ? profileUrl(row.patient_id) : null;
  const appointment = isPast ? row.appointment : row.appointment_time !== '' ? row.appointment_time : row.appointment;
  const detailId = `rm-detail-${row.key}`;

  return (
    <>
      {dayHeading !== null ? (
        <tbody className="rm-group">
          <tr>
            <th colSpan={3} scope="colgroup">{raw(dayHeading, locale)}</th>
          </tr>
        </tbody>
      ) : null}

      <tbody className="rm-item">
        <tr className="rm-row">
          <td className="rm-cell-patient">
            {profile !== null ? (
              <Link className="rm-name" dir="auto" to={profile}><bdi>{row.patient_name}</bdi></Link>
            ) : (
              <span className="rm-name" dir="auto"><bdi>{row.patient_name}</bdi></span>
            )}
          </td>
          <td className="rm-cell-appt">
            <span className="rm-nowrap">{raw(localStamp(appointment, locale), locale)}</span>
            <small className="rm-muted" dir="auto">{row.location}</small>
          </td>
          <td className="rm-cell-status">
            <div className="rm-status">
              <span className={`rm-chip rm-chip--${tone}`} data-label-key={row.label}>{labelText(row.label)}</span>
              {isPast || latest !== null ? (
                <span className="rm-meta">
                  {isPast ? (
                    <span className="rm-bar" role="img" aria-label={t('physio.reminders_page.progress_label', { step: String(row.progress), label: labelText(row.label) })}>
                      {barSegments(row.progress, row.label).map((segment, index) => (
                        <span key={index} className="rm-bar__seg" data-seg={segment} />
                      ))}
                    </span>
                  ) : null}
                  {latest !== null ? <span className="rm-latest">{raw(latest, locale)}</span> : null}
                </span>
              ) : null}
              {isPast ? (
                <button type="button" className="rm-toggle" aria-expanded={open} aria-controls={detailId} aria-label={t('physio.reminders_page.timeline_for', { name: row.patient_name })} onClick={() => setOpen(!open)}>
                  <ChevronDownIcon className="rm-toggle__icon" strokeWidth={1.5} aria-hidden="true" />
                </button>
              ) : null}
              {hintText !== null ? (
                <div className={`rm-alert rm-alert--${tone}`}>
                  <p className="rm-hint">{hintText}</p>
                  {profile !== null ? <Link className="rm-action" to={profile}>{t('physio.reminders_page.open_patient')}</Link> : null}
                </div>
              ) : null}
            </div>
          </td>
        </tr>
        {isPast && open ? (
          <tr className="rm-detail" id={detailId}>
            <td colSpan={3}>
              <ol className="rm-tracker" aria-label={t('physio.reminders_page.tracker_label')}>
                {row.steps.map((step) => (
                  <li key={step.key} className={cx('rm-step', step.reached && 'rm-step--reached', step.problem && 'rm-step--problem', step.waiting && 'rm-step--waiting')} data-step={step.key} data-reached={step.reached ? 'true' : 'false'}>
                    <span className="rm-step__dot" aria-hidden="true" />
                    <span className="rm-step__label">{labelText(stepLabelKey(step))}</span>
                    {step.time !== null ? <span className="rm-step__time">{localStamp(step.time, locale)}</span> : null}
                    <span className="rm-sr-only">
                      {step.problem ? t('physio.reminders_page.step_problem') : step.waiting ? t('physio.reminders_page.step_waiting') : step.reached ? t('physio.reminders_page.step_done') : t('physio.reminders_page.step_not_yet')}
                    </span>
                  </li>
                ))}
              </ol>
            </td>
          </tr>
        ) : null}
      </tbody>
    </>
  );
}

/** The page's empty states (partials/empty-state.blade.php): while a limited Past range is in force every one offers all dates. */
function Empty({
  t,
  state,
  limited,
  range,
  onClearSearch,
  onClearStatus,
  onShowAllDates,
}: {
  t: Translate;
  state: RemindersPayload['empty_state'];
  limited: boolean;
  range: ReminderRange | null;
  onClearSearch: () => void;
  onClearStatus: () => void;
  onShowAllDates: () => void;
}) {
  const link = (label: string, onClick: () => void, extra?: string) => (
    <button type="button" className="rm-link" onClick={onClick} data-action={extra}>{label}</button>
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
