import { useEffect, useRef, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { useWhatsAppMessages } from '@/lib/api/admin/whatsappMessages';
import { usePageMeta } from '@/lib/shell/pageMeta';
import { Filters, filterChips, type FilterKey } from './whatsapp-messages/Filters';
import { MessagesTable } from './whatsapp-messages/MessagesTable';
import { PeriodControls } from './whatsapp-messages/PeriodControls';
import { SummaryCards } from './whatsapp-messages/SummaryCards';
import './whatsapp-messages/whatsapp-messages.css';
import { WhatsAppMessageDrawer } from './WhatsAppMessageDrawer';
import { DEFAULT_PERIOD, formatDay, PER_PAGE_OPTIONS, PERIODS, SOURCE_OPTIONS, STATUS_OPTIONS, TYPE_OPTIONS } from './whatsappMessageDisplay';

const ROOT = 'whatsapp-reminders-page';
const PRESETS = PERIODS.map((period) => period.value) as string[];

const values = (options: readonly { value: string }[]) => options.map((option) => option.value);

/**
 * Admin WhatsApp Messages (/admin-dashboard/whatsapp-messages): the React port of main's Filament page. Every message in
 * the outbound log, of every type. Period pills apply at once, a custom range waits for Apply; the summary cards set the
 * filter they count. The URL keeps every filter, so a view can be shared or reloaded. View opens the details modal.
 */
export function WhatsAppMessagesPage() {
  usePageMeta({ title: 'WhatsApp Messages', breadcrumbs: [{ url: null, label: 'WhatsApp Messages' }] });

  const [params, setParams] = useSearchParams();
  const search = params.get('q') ?? '';
  const status = pick(params.get('status'), values(STATUS_OPTIONS), 'all');
  const therapist = params.get('therapist') ?? '';
  const type = pick(params.get('type'), values(TYPE_OPTIONS), 'all');
  const reason = /^[a-z0-9_]{1,40}$/.test(params.get('reason') ?? '') ? (params.get('reason') ?? 'all') : 'all';
  const source = pick(params.get('source'), values(SOURCE_OPTIONS), 'all');
  const from = params.get('from') ?? '';
  const to = params.get('to') ?? '';
  const requestedPeriod = params.get('period') ?? DEFAULT_PERIOD;
  const period = requestedPeriod === 'custom' ? (from !== '' && to !== '' && from <= to ? 'custom' : DEFAULT_PERIOD) : pick(requestedPeriod, PRESETS, DEFAULT_PERIOD);
  const perPage = PER_PAGE_OPTIONS.includes(Number(params.get('perPage'))) ? Number(params.get('perPage')) : 50;
  const page = Math.max(1, Number(params.get('page') ?? '1') || 1);
  const [viewing, setViewing] = useState<string | null>(null);
  const tableCard = useRef<HTMLElement>(null);

  const update = (changes: Record<string, string>, resetPage = true) =>
    setParams(
      (current) => {
        const next = new URLSearchParams(current);
        for (const [key, value] of Object.entries({ ...changes, ...(resetPage ? { page: '' } : {}) })) {
          if (value === '' || (key !== 'period' && value === 'all') || (key === 'period' && value === DEFAULT_PERIOD)) next.delete(key);
          else next.set(key, value);
        }
        return next;
      },
      { replace: true },
    );

  const list = useWhatsAppMessages({ search: search.trim(), status, therapist, type, reason, source, period, from, to, perPage, page });
  const data = list.data;
  const rows = data?.data ?? [];
  const meta = data?.meta;
  const therapists = data?.options.therapists ?? [];
  const reasons = data?.options.reasons ?? [];
  const chips = filterChips({ search: search.trim(), status, therapist, type, reason, source }, therapists, reasons);

  // A page beyond the last one falls back to page 1.
  useEffect(() => {
    if (meta !== undefined && !list.isPlaceholderData && page > meta.last_page && page > 1) {
      update({ page: '' }, false);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [meta?.last_page, list.isPlaceholderData, page]);

  const periodLabel = (() => {
    if (data === undefined) return '';
    if (data.period.preset === 'custom' && data.period.from !== null) return `${formatDay(data.period.from)} to ${formatDay(data.period.to)}`;
    if (data.period.preset === 'all') return data.period.first_message_at !== null ? `All time, since ${formatDay(data.period.first_message_at)}` : 'All time';
    return { today: 'Today', '30d': 'Last 30 days', '90d': 'Last 90 days' }[data.period.preset] ?? 'Last 7 days';
  })();

  const scrollTableTop = () => {
    const reduceMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;
    tableCard.current?.scrollIntoView?.({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
  };

  const changeFilter = (key: FilterKey, value: string) => update({ [key === 'search' ? 'q' : key]: value });

  return (
    <div className={ROOT}>
      <div className={`${ROOT}__header`}>
        <PageHeader title="WhatsApp Messages" subtitle="Every WhatsApp message sent through Meta, of every type, with its delivery status" />
        <PeriodControls
          period={period}
          from={period === 'custom' ? from : ''}
          to={period === 'custom' ? to : ''}
          onPreset={(value) => update({ period: value, from: '', to: '' })}
          onApply={(applyFrom, applyTo) => update({ period: 'custom', from: applyFrom, to: applyTo })}
          onClear={() => update({ period: DEFAULT_PERIOD, from: '', to: '' })}
        />
      </div>

      <SummaryCards
        summary={data?.summary}
        periodLabel={periodLabel}
        status={status}
        reason={reason}
        onStatus={(value) => update({ status: value, reason: '' })}
        onReason={(value) => update({ reason: value, status: 'problems' })}
      />

      <section className={`${ROOT}__panel`} aria-label="Messages" ref={tableCard}>
        <Filters
          values={{ search: search.trim(), status, therapist, type, reason, source }}
          therapists={therapists}
          reasons={reasons}
          chips={chips}
          onChange={changeFilter}
          onRemove={(key) => update({ [key === 'search' ? 'q' : key]: '' })}
          onClear={() => update({ q: '', status: '', therapist: '', type: '', reason: '', source: '' })}
        />

        {list.isFetching && !list.isPending ? <p role="status" className={`${ROOT}__sr-only`}>Updating</p> : null}

        <MessagesTable
          rows={rows}
          meta={meta}
          loading={list.isPending}
          refetching={list.isFetching && !list.isPending}
          error={list.isError && data === undefined}
          onRetry={() => void list.refetch()}
          perPage={meta?.per_page ?? perPage}
          perPageOptions={data?.options.per_page ?? PER_PAGE_OPTIONS}
          filtered={chips.length > 0}
          onView={setViewing}
          onPage={(next) => {
            update({ page: next > 1 ? String(next) : '' }, false);
            scrollTableTop();
          }}
          onPerPage={(value) => update({ perPage: value === 50 ? '' : String(value) })}
        />
      </section>

      <WhatsAppMessageDrawer id={viewing} onClose={() => setViewing(null)} />
    </div>
  );
}

function pick<T extends string>(value: string | null, allowed: readonly T[], fallback: T): T {
  return value !== null && (allowed as readonly string[]).includes(value) ? (value as T) : fallback;
}
