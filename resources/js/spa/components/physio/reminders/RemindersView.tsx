import { useEffect, useRef, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { ErrorState } from '@/components/common/ErrorState';
import { InfoIcon } from '@/components/common/icons';
import { Page } from '@/components/common/layout/Page';
import { usePhysioReminders, type ReminderLabel, type ReminderTab, type RemindersPage as RemindersPayload } from '@/lib/api/physio/reminders';
import { useT } from '@/lib/i18n/I18nProvider';
import { usePageMeta } from '@/lib/shell/pageMeta';
import { RemindersEmpty } from './RemindersEmpty';
import { RemindersHeader } from './RemindersHeader';
import { RemindersList } from './RemindersList';
import { RemindersLocked } from './RemindersLocked';
import { RemindersToolbar } from './RemindersToolbar';
import {
  noticeBodyClass,
  noticeClass,
  noticeIconClass,
  noticeTitleClass,
  pageClass,
  panelClass,
  tabClass,
  tableSectionClass,
  tableWrapLoadingClass,
  tabsClass,
} from './remindersClasses';

/**
 * The therapist's WhatsApp reminders (/physio-dashboard/reminders) as Filament draws it (pages/reminders.blade.php and its
 * partials; utilities in remindersClasses.ts, variables in styles/reminders-skin.css): Past and Upcoming tabs, a search,
 * the Past date range, status filters with counts, a table that becomes cards on narrow content, the Past timeline under
 * each row, and pages. The URL keeps tab, search, status, range and page. A plan without reminders shows the lock screen
 * instead of data.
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
    return <RemindersLocked plan={data.upgrade_plan !== null && data.upgrade_plan !== '' ? data.upgrade_plan : null} />;
  }

  const list: RemindersPayload | undefined = data;
  const rows = list?.rows ?? [];
  const isPast = tab === 'past';
  const busy = query.isFetching && !query.isPending;

  return (
    <Page>
      <div className={pageClass}>
        <RemindersHeader subtitle={t('physio.reminders_page.subtitle')}>
          <nav className={tabsClass} role="tablist" aria-label={t('physio.reminders_page.tabs_label')} ref={listTop}>
            <button type="button" role="tab" className={tabClass(isPast)} aria-selected={isPast} onClick={() => update({ tab: '', status: '' })}>
              {t('physio.reminders_page.tab_past')}
            </button>
            <button type="button" role="tab" className={tabClass(!isPast)} aria-selected={!isPast} onClick={() => update({ tab: 'upcoming', status: '' })}>
              {t('physio.reminders_page.tab_upcoming')}
            </button>
          </nav>
        </RemindersHeader>

        {list?.paused ? (
          <div className={noticeClass} role="status" data-notice="paused">
            <InfoIcon className={noticeIconClass} strokeWidth={1.5} aria-hidden="true" />
            <div>
              <p className={noticeTitleClass}>{t('physio.reminders_page.paused_title')}</p>
              <p className={noticeBodyClass}>{t('physio.reminders_page.paused_body')}</p>
            </div>
          </div>
        ) : null}

        <section className={panelClass} data-view={tab} aria-label={isPast ? t('physio.reminders_page.section_past') : t('physio.reminders_page.section_upcoming')}>
          <RemindersToolbar
            text={text}
            onText={setText}
            ranges={list?.ranges ?? []}
            filters={list?.filters ?? []}
            labelText={labelText}
            onRange={(value) => update({ range: value })}
            onStatus={(value) => update({ status: value })}
          />

          <div className={tableSectionClass} aria-busy={query.isFetching} data-busy={busy ? 'true' : undefined}>
            {query.isError && data === undefined ? (
              <ErrorState onRetry={() => void query.refetch()} retrying={query.isFetching} />
            ) : list === undefined ? (
              <div className={tableWrapLoadingClass} />
            ) : rows.length === 0 ? (
              <RemindersEmpty
                state={list.empty_state}
                limited={list.range_limited}
                range={list.range}
                onClearSearch={() => {
                  setText('');
                  update({ q: '' });
                }}
                onClearStatus={() => update({ status: '' })}
                onShowAllDates={() => update({ range: 'all' })}
              />
            ) : (
              <RemindersList
                rows={rows}
                tab={tab}
                meta={list.meta}
                locale={locale}
                labelText={labelText}
                onPage={(number) => {
                  update({ page: String(number) }, false);
                  scrollListTop();
                }}
              />
            )}
          </div>
        </section>
      </div>
    </Page>
  );
}
