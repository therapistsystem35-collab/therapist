import { useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { Badge } from '@/components/common/Badge';
import { Combobox } from '@/components/common/Combobox';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DateRangeFilter } from '@/components/common/DateRangeFilter';
import { EmptyState } from '@/components/common/EmptyState';
import { FilterBar } from '@/components/common/FilterBar';
import { FilterPill } from '@/components/common/FilterPill';
import { FilterSelect } from '@/components/common/FilterSelect';
import { EyeIcon, Icon, MessagesSquareIcon } from '@/components/common/icons';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { ListRow } from '@/components/common/List';
import { RowActions } from '@/components/common/RowActions';
import { SummaryStrip } from '@/components/common/SummaryStrip';
import { Text } from '@/components/common/Text';
import { useWhatsAppMessages, type WhatsAppMessageRow } from '@/lib/api/admin/whatsappMessages';
import type { Option } from '@/lib/api/types';
import { formatNumber } from '@/lib/format';
import { useT } from '@/lib/i18n/I18nProvider';
import { usePageMeta } from '@/lib/shell/pageMeta';
import { WhatsAppMessageDrawer } from './WhatsAppMessageDrawer';
import { statusLabel, TONE, typeLabel } from './whatsappMessageDisplay';

const PRESETS = ['today', '7d', '30d', '90d', 'all'] as const;
const STATUSES = ['all', 'queued', 'sent', 'delivered', 'read', 'not_sent', 'failed', 'problems'] as const;
const TYPES = ['all', 'reminder', 'activation', 'login_ready', 'otp', 'account_locked', 'subscription_expiry', 'booking_confirmed', 'auto_reply', 'other'] as const;
const SOURCES = ['all', 'live', 'backfill'] as const;
const PER_PAGE = [50, 100, 200];
const DEFAULT_PERIOD = '7d';

/**
 * Admin WhatsApp Messages (/admin-dashboard/whatsapp-messages): every message in the outbound log, of every
 * type. Period pills apply at once, a custom range waits for Apply; the status cards are filters that show
 * exactly what they count. The URL keeps every filter, so a view can be shared or reloaded. A row opens the
 * message drawer, which loads that one message (text, phone, timeline, taps and clicks).
 */
export function WhatsAppMessagesPage() {
  const { t } = useT();
  usePageMeta({ title: t('admin.whatsapp_messages.title'), breadcrumbs: [{ url: null, label: t('admin.whatsapp_messages.title') }] });

  const [params, setParams] = useSearchParams();
  const search = params.get('q') ?? '';
  const status = pick(params.get('status'), STATUSES, 'all');
  const therapist = params.get('therapist') ?? '';
  const type = pick(params.get('type'), TYPES, 'all');
  const reason = /^[a-z0-9_]{1,40}$/.test(params.get('reason') ?? '') ? (params.get('reason') ?? 'all') : 'all';
  const source = pick(params.get('source'), SOURCES, 'all');
  const requestedPeriod = params.get('period') ?? DEFAULT_PERIOD;
  const from = params.get('from') ?? '';
  const to = params.get('to') ?? '';
  const period = requestedPeriod === 'custom' ? (from !== '' && to !== '' ? 'custom' : DEFAULT_PERIOD) : pick(requestedPeriod, PRESETS, DEFAULT_PERIOD);
  const [viewing, setViewing] = useState<string | null>(null);
  const [customOpen, setCustomOpen] = useState(false);
  const perPage = PER_PAGE.includes(Number(params.get('perPage'))) ? Number(params.get('perPage')) : 50;
  const page = Math.max(1, Number(params.get('page') ?? '1') || 1);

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
  const summary = data?.summary;
  const top = summary?.top_reason ?? null;
  const therapists = data?.options.therapists ?? [];
  const reasons = data?.options.reasons ?? [];
  const perPageOptions = data?.options.per_page ?? [50, 100, 200];
  const active = search.trim() !== '' || status !== 'all' || therapist !== '' || type !== 'all' || reason !== 'all' || source !== 'all';
  const periodOptions = PRESETS.map((value) => ({ value, label: t(`admin.whatsapp_messages.preset_${value}`) }));

  const periodLabel = (() => {
    if (data === undefined) return '';
    if (data.period.preset === 'custom') return t('admin.whatsapp_messages.period_custom', { from: data.period.from ?? '', to: data.period.to });
    if (data.period.preset === 'all') {
      return data.period.first_message_at !== null ? t('admin.whatsapp_messages.period_all_since', { date: data.period.first_message_at }) : t('admin.whatsapp_messages.period_all');
    }
    return t(`admin.whatsapp_messages.period_${data.period.preset}`);
  })();

  const clearFilters = () => update({ q: '', status: '', therapist: '', type: '', reason: '', source: '' });
  const cardStatus = (value: string) => update({ status: status === value ? '' : value, reason: '' });

  const actionsFor = (row: WhatsAppMessageRow) => (
    <RowActions
      label={row.to_name}
      primary={{ label: t('admin.whatsapp_messages.view'), icon: <Icon icon={EyeIcon} />, onSelect: () => setViewing(row.id) }}
    />
  );

  const columns: DataTableColumn<WhatsAppMessageRow>[] = [
    {
      key: 'sent',
      header: t('admin.whatsapp_messages.col_sent'),
      render: (row) => (
        <span className="flex flex-col gap-1">
          <time dateTime={row.sent_iso} title={row.sent_label}>{`${row.sent_date}, ${row.sent_time}`}</time>
          <Text as="span" tone="muted" size="caption">{row.sent_relative}</Text>
        </span>
      ),
    },
    {
      key: 'from',
      header: t('admin.whatsapp_messages.col_from'),
      wrap: true,
      render: (row) => (
        <span className="flex flex-col gap-1">
          <Text as="span" tone="inherit" weight="medium">{row.from_name}</Text>
          {row.from_note !== '' ? <Text as="span" tone="muted" size="caption">{row.from_note}</Text> : null}
        </span>
      ),
    },
    {
      key: 'to',
      header: t('admin.whatsapp_messages.col_to'),
      wrap: true,
      render: (row) => (
        <span className="flex flex-col gap-1">
          <Text as="span" tone="inherit" weight="medium">{row.to_name}</Text>
          {row.to_note !== '' ? <Text as="span" tone="muted" size="caption">{row.to_note}</Text> : null}
          {row.is_guardian ? <Badge tone="outline">{t('admin.whatsapp_messages.guardian')}</Badge> : null}
        </span>
      ),
    },
    {
      key: 'type',
      header: t('admin.whatsapp_messages.col_type'),
      render: (row) => <Badge tone={row.is_private ? 'primary' : 'neutral'}>{typeLabel(t, row.type_key, row.type_label)}</Badge>,
    },
    {
      key: 'about',
      header: t('admin.whatsapp_messages.col_about'),
      wrap: true,
      hideBelow: 'lg',
      render: (row) =>
        row.about_label !== null ? (
          <span className="flex flex-col gap-1">
            <Text as="span" tone="inherit" weight="medium" title={row.about_title ?? undefined}>{row.about_label}</Text>
            <Text as="span" tone="muted" size="caption" dir="auto">{row.about_note}</Text>
          </span>
        ) : (
          '—'
        ),
    },
    {
      key: 'status',
      header: t('admin.whatsapp_messages.col_status'),
      wrap: true,
      render: (row) => (
        <span className="flex flex-col items-start gap-1" title={row.status_title}>
          <Badge tone={TONE[row.status_tone]}>{statusLabel(t, row.status, row.status_label)}</Badge>
          {row.reason !== null ? <Text as="span" tone="danger" size="caption">{row.reason}</Text> : null}
          {row.is_backfill ? <Badge tone="outline">{t('admin.whatsapp_messages.older_record')}</Badge> : null}
        </span>
      ),
    },
    {
      key: 'last_update',
      header: t('admin.whatsapp_messages.col_last_update'),
      hideBelow: 'lg',
      render: (row) =>
        row.last_update_label !== null ? (
          <span className="flex flex-col gap-1">
            <time dateTime={row.last_update_iso ?? undefined} title={row.last_update_title ?? undefined}>{row.last_update_label}</time>
            <Text as="span" tone="muted" size="caption">{row.last_update_relative}</Text>
          </span>
        ) : (
          <Text as="span" tone="muted">{t('admin.whatsapp_messages.not_recorded')}</Text>
        ),
    },
    { key: 'actions', header: <span className="sr-only">{t('admin.whatsapp_messages.col_actions')}</span>, align: 'end', render: actionsFor },
  ];

  return (
    <Page>
      <PageHeader title={t('admin.whatsapp_messages.title')} subtitle={t('admin.whatsapp_messages.subtitle')} />

      <DateRangeFilter
        value={period === 'custom' || customOpen ? 'custom' : period}
        options={periodOptions}
        onChange={(value) => {
          if (value === 'custom') {
            setCustomOpen(true);
            return;
          }
          setCustomOpen(false);
          update({ period: value, from: '', to: '' });
        }}
        range={{ from: period === 'custom' ? from : '', to: period === 'custom' ? to : '' }}
        onRange={(range) => {
          setCustomOpen(false);
          update({ period: 'custom', from: range.from, to: range.to });
        }}
        onClear={() => {
          setCustomOpen(false);
          update({ period: DEFAULT_PERIOD, from: '', to: '' });
        }}
      />

      <SummaryStrip
        label={t('admin.whatsapp_messages.summary_label', { period: periodLabel })}
        loading={summary === undefined}
        items={[
          { label: t('admin.whatsapp_messages.summary_period'), value: periodLabel },
          { label: t('admin.whatsapp_messages.stat_not_sent'), value: summary ? formatNumber(summary.not_sent) : '' },
          { label: t('admin.whatsapp_messages.stat_failed_after'), value: summary ? formatNumber(summary.failed) : '' },
          {
            label: t('admin.whatsapp_messages.stat_read_rate'),
            value: summary?.read_percent != null ? t('admin.whatsapp_messages.read_rate_value', { percent: formatNumber(summary.read_percent) }) : t('admin.whatsapp_messages.nothing_delivered'),
          },
          {
            label: t('admin.whatsapp_messages.stat_failure_rate'),
            value: summary?.failure_rate != null ? `${formatNumber(summary.failure_rate)}%` : t('admin.whatsapp_messages.none_yet'),
          },
        ]}
      />

      <div className="flex flex-wrap items-center gap-2" role="group" aria-label={t('admin.whatsapp_messages.cards_label')}>
        <FilterPill active={status === 'sent'} onClick={() => cardStatus('sent')}>
          {`${t('admin.whatsapp_messages.card_sent')}: ${summary ? formatNumber(summary.sent) : '…'}`}
        </FilterPill>
        <FilterPill active={status === 'delivered'} onClick={() => cardStatus('delivered')}>
          {`${t('admin.whatsapp_messages.card_delivered')}: ${summary ? formatNumber(summary.delivered) : '…'}`}
        </FilterPill>
        <FilterPill active={status === 'read'} onClick={() => cardStatus('read')}>
          {`${t('admin.whatsapp_messages.card_read')}: ${summary ? formatNumber(summary.read) : '…'}`}
        </FilterPill>
        <FilterPill active={status === 'problems'} onClick={() => cardStatus('problems')}>
          {`${t('admin.whatsapp_messages.card_failed')}: ${summary ? formatNumber(summary.problems) : '…'}`}
        </FilterPill>
        {top !== null ? (
          <FilterPill active={reason === top.reason} onClick={() => update({ reason: reason === top.reason ? '' : top.reason, status: reason === top.reason ? '' : 'problems' })}>
            {t('admin.whatsapp_messages.card_top_reason', { reason: top.label, count: formatNumber(top.count) })}
          </FilterPill>
        ) : null}
      </div>

      <FilterBar
        search={{ value: search, onChange: (value) => update({ q: value }), placeholder: t('admin.whatsapp_messages.search'), debounceMs: 300 }}
        filters={
          <>
            <FilterSelect
              label={t('admin.whatsapp_messages.filter_status')}
              value={status}
              defaultValue="all"
              options={STATUSES.map((value) => ({ value, label: t(`admin.whatsapp_messages.statuses.${value}`) }))}
              onChange={(value) => update({ status: value, reason: value === 'problems' || value === 'failed' || value === 'not_sent' ? reason : '' })}
            />
            <FilterSelect
              label={t('admin.whatsapp_messages.filter_type')}
              value={type}
              defaultValue="all"
              options={TYPES.map((value) => ({ value, label: t(`admin.whatsapp_messages.types.${value}`) }))}
              onChange={(value) => update({ type: value })}
            />
            <TherapistFilter options={therapists} value={therapist} onChange={(value) => update({ therapist: value })} />
            <FilterSelect
              label={t('admin.whatsapp_messages.filter_reason')}
              value={reason}
              defaultValue="all"
              options={[{ value: 'all', label: t('admin.whatsapp_messages.all_reasons') }, ...reasons]}
              onChange={(value) => update({ reason: value, status: value === 'all' ? status : 'problems' })}
            />
            <FilterSelect
              label={t('admin.whatsapp_messages.filter_source')}
              value={source}
              defaultValue="all"
              options={SOURCES.map((value) => ({ value, label: t(`admin.whatsapp_messages.sources.${value}`) }))}
              onChange={(value) => update({ source: value })}
            />
            <FilterSelect
              label={t('admin.whatsapp_messages.filter_per_page')}
              value={String(meta?.per_page ?? perPage)}
              options={perPageOptions.map((value) => ({ value: String(value), label: String(value) }))}
              onChange={(value) => update({ perPage: value === '50' ? '' : value })}
            />
          </>
        }
        active={active}
        onClear={clearFilters}
        busy={list.isFetching}
      />

      {list.isFetching && !list.isPending ? <p role="status" className="sr-only">{t('admin.whatsapp_messages.updating')}</p> : null}

      <DataTable
        columns={columns}
        rows={rows}
        rowKey={(row) => row.id}
        loading={list.isPending}
        refetching={list.isFetching && !list.isPending}
        error={list.isError && data === undefined}
        onRetry={() => void list.refetch()}
        mobile={(row) => (
          <ListRow
            title={row.to_name}
            meta={`${typeLabel(t, row.type_key, row.type_label)} · ${statusLabel(t, row.status, row.status_label)} · ${row.sent_date}, ${row.sent_time}`}
            actions={actionsFor(row)}
          />
        )}
        pagination={
          meta && meta.last_page > 1
            ? {
                page: meta.current_page,
                lastPage: meta.last_page,
                total: meta.total,
                perPage: meta.per_page,
                onPage: (next) => update({ page: next > 1 ? String(next) : '' }, false),
                label: t('admin.whatsapp_messages.messages'),
              }
            : undefined
        }
        empty={
          active ? (
            <EmptyState
              title={t('admin.whatsapp_messages.empty_filtered_title')}
              description={t('admin.whatsapp_messages.empty_filtered_body')}
              icon={MessagesSquareIcon}
            />
          ) : (
            <EmptyState title={t('admin.whatsapp_messages.empty_title')} description={t('admin.whatsapp_messages.empty_body')} icon={MessagesSquareIcon} />
          )
        }
      />

      <WhatsAppMessageDrawer id={viewing} onClose={() => setViewing(null)} />
    </Page>
  );
}

function pick<T extends string>(value: string | null, allowed: readonly T[], fallback: T): T {
  return value !== null && (allowed as readonly string[]).includes(value) ? (value as T) : fallback;
}

/** "Search, then pick one" therapist filter on the kit Combobox. The ids are EncryptedIds. */
function TherapistFilter({ options, value, onChange }: { options: Option[]; value: string; onChange: (value: string) => void }) {
  const { t } = useT();
  const items: Option[] = [{ value: '', label: t('admin.whatsapp_messages.all_therapists') }, ...options];

  return (
    <Combobox
      options={items}
      getKey={(item) => item.value}
      value={value}
      onChange={(item) => onChange(item.value)}
      matches={(item, query) => item.label.toLocaleLowerCase().includes(query)}
      renderValue={(item) => (item.value === '' ? item.label : `${t('admin.whatsapp_messages.filter_therapist')}: ${item.label}`)}
      renderOption={(item) => item.label}
      placeholder={t('admin.whatsapp_messages.all_therapists')}
      searchPlaceholder={t('admin.whatsapp_messages.find_a_therapist')}
      emptyText={t('admin.whatsapp_messages.no_therapists_match')}
      aria-label={t('admin.whatsapp_messages.filter_therapist')}
      tinted={value !== ''}
    />
  );
}
