import { useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { Alert } from '@/components/common/Alert';
import { Badge, type BadgeTone } from '@/components/common/Badge';
import { Button, ButtonLink } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DescriptionList } from '@/components/common/DescriptionList';
import { Drawer } from '@/components/common/Drawer';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { FilterBar } from '@/components/common/FilterBar';
import { FilterPill } from '@/components/common/FilterPill';
import { BellOffIcon, EyeIcon, Icon, MessagesSquareIcon } from '@/components/common/icons';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { ListRow } from '@/components/common/List';
import { RowActions } from '@/components/common/RowActions';
import { Tabs } from '@/components/common/Tabs';
import { Text } from '@/components/common/Text';
import {
  usePhysioReminders,
  type ReminderFilter,
  type ReminderLabel,
  type ReminderRange,
  type ReminderRow,
  type ReminderTab,
  type RemindersPage as RemindersPayload,
} from '@/lib/api/physio/reminders';
import { useT } from '@/lib/i18n/I18nProvider';
import { usePageMeta } from '@/lib/shell/pageMeta';

const TONE: Record<ReminderLabel, BadgeTone> = {
  scheduled: 'neutral',
  sent: 'info',
  delivered: 'primary',
  read: 'success',
  not_delivered: 'danger',
  no_confirmation: 'warning',
};

const profileUrl = (patientId: string) => `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}`;

/**
 * The therapist's WhatsApp reminders (/physio-dashboard/reminders): Upcoming and Past tabs, a status filter with
 * counts, the Past date range, and a drawer with the four-step tracker. The URL keeps tab, search, status, range
 * and page. A plan without reminders shows the lock instead of data.
 */
export function RemindersPage() {
  const { t } = useT();
  usePageMeta({ title: t('physio.reminders_page.title'), breadcrumbs: [{ url: null, label: t('physio.reminders_page.title') }] });

  const [params, setParams] = useSearchParams();
  const tab: ReminderTab = params.get('tab') === 'upcoming' ? 'upcoming' : 'past';
  const search = params.get('q') ?? '';
  const status = params.get('status') ?? '';
  const range = params.get('range') ?? '';
  const page = Math.max(1, Number(params.get('page') ?? '1') || 1);
  const [viewing, setViewing] = useState<ReminderRow | null>(null);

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

  const query = usePhysioReminders({ tab, q: search.trim(), status, range, page });
  const data = query.data;
  const labelText = (label: ReminderLabel) => t(`physio.reminders_page.label_${label}`);

  if (data?.locked) {
    return (
      <Page>
        <PageHeader title={t('physio.reminders_page.title')} subtitle={t('physio.reminders_page.subtitle')} />
        <EmptyState
          title={t('physio.reminders_page.locked_title')}
          description={
            data.upgrade_plan !== null
              ? `${t('physio.reminders_page.locked_body')} ${t('physio.reminders_page.locked_plan', { plan: data.upgrade_plan })}`
              : t('physio.reminders_page.locked_body')
          }
          icon={MessagesSquareIcon}
          action={<ButtonLink to="/physio-dashboard/subscription">{t('physio.reminders_page.upgrade')}</ButtonLink>}
        />
      </Page>
    );
  }

  const list: RemindersPayload | undefined = data;
  const rows = list?.rows ?? [];
  const meta = list?.meta;
  const filtered = search.trim() !== '' || status !== '';

  const filterLabel = (filter: ReminderFilter) =>
    filter.value === ''
      ? t('physio.reminders_page.filter_all')
      : filter.value === 'no_confirmation'
        ? t('physio.reminders_page.filter_no_confirmation')
        : labelText(filter.value);

  const actionsFor = (row: ReminderRow) => (
    <RowActions
      label={row.patient_name}
      primary={{ label: t('physio.reminders_page.view'), icon: <Icon icon={EyeIcon} />, onSelect: () => setViewing(row) }}
      items={row.patient_id !== null ? [{ label: t('physio.reminders_page.open_profile'), to: profileUrl(row.patient_id) }] : []}
    />
  );

  const columns: DataTableColumn<ReminderRow>[] = [
    { key: 'patient_name', header: t('physio.reminders_page.col_patient') },
    {
      key: 'appointment',
      header: t('physio.reminders_page.col_appointment'),
      render: (row) => `${tab === 'upcoming' && row.day_label ? row.day_label : row.appointment} · ${row.appointment_time}`,
    },
    { key: 'location', header: t('physio.reminders_page.col_location'), wrap: true },
    { key: 'label', header: t('physio.reminders_page.col_status'), render: (row) => <Badge tone={TONE[row.label]}>{labelText(row.label)}</Badge> },
    {
      key: 'latest_event',
      header: t('physio.reminders_page.col_latest'),
      wrap: true,
      render: (row) => row.sends_at !== null ? t('physio.reminders_page.sends_at', { time: row.sends_at }) : (row.latest_event ?? '—'),
    },
    { key: 'actions', header: <span className="sr-only">{t('physio.reminders_page.col_actions')}</span>, align: 'end', render: actionsFor },
  ];

  const empty = (() => {
    switch (list?.empty_state) {
      case 'search':
        return { title: t('physio.reminders_page.empty_search_title'), description: t('physio.reminders_page.empty_search_body') };
      case 'filter':
        return { title: t('physio.reminders_page.empty_filter_title'), description: t('physio.reminders_page.empty_filter_body') };
      case 'range':
        return { title: t('physio.reminders_page.empty_range_title'), description: t('physio.reminders_page.empty_range_body') };
      case 'upcoming':
        return { title: t('physio.reminders_page.empty_upcoming_title'), description: t('physio.reminders_page.empty_upcoming_body') };
      default:
        return { title: t('physio.reminders_page.empty_past_title'), description: t('physio.reminders_page.empty_past_body') };
    }
  })();

  return (
    <Page>
      <PageHeader title={t('physio.reminders_page.title')} subtitle={t('physio.reminders_page.subtitle')} />

      {list?.paused ? (
        <Alert tone="warning" icon={BellOffIcon} title={t('physio.reminders_page.paused_title')}>
          {t('physio.reminders_page.paused_body')}
        </Alert>
      ) : null}

      <Tabs
        label={t('physio.reminders_page.tabs_label')}
        value={tab}
        onChange={(id) => update({ tab: id === 'upcoming' ? 'upcoming' : '', status: '', range: '' })}
        tabs={[
          { id: 'upcoming', label: t('physio.reminders_page.tab_upcoming') },
          { id: 'past', label: t('physio.reminders_page.tab_past') },
        ]}
      />

      <FilterBar
        search={{ value: search, onChange: (value) => update({ q: value }), placeholder: t('physio.reminders_page.search'), debounceMs: 300 }}
        filters={
          <div className="flex flex-wrap gap-2">
            {(list?.filters ?? []).map((filter) => (
              <FilterPill key={filter.value || 'all'} active={filter.active} count={filter.count ?? undefined} onClick={() => update({ status: filter.value })}>
                {filterLabel(filter)}
              </FilterPill>
            ))}
            {(list?.ranges ?? []).map((option) => (
              <FilterPill key={`range-${option.value}`} active={option.active} onClick={() => update({ range: option.value })}>
                {t(`physio.reminders_page.range_${option.value as ReminderRange}`)}
              </FilterPill>
            ))}
          </div>
        }
        active={filtered}
        onClear={() => update({ q: '', status: '' })}
        busy={query.isFetching}
      />

      {query.isError && data === undefined ? (
        <ErrorState onRetry={() => void query.refetch()} retrying={query.isFetching} />
      ) : (
        <DataTable
          columns={columns}
          rows={rows}
          rowKey={(row) => row.key}
          loading={query.isPending}
          refetching={query.isFetching && !query.isPending}
          error={false}
          onRetry={() => void query.refetch()}
          mobile={(row) => <ListRow title={row.patient_name} meta={`${row.appointment} · ${row.appointment_time} · ${labelText(row.label)}`} actions={actionsFor(row)} />}
          pagination={
            meta && meta.last_page > 1
              ? {
                  mode: 'cursor',
                  currentPage: meta.current_page,
                  perPage: meta.per_page,
                  total: meta.total,
                  hasPrev: meta.current_page > 1,
                  hasMore: meta.current_page < meta.last_page,
                  onPrev: () => update({ page: String(Math.max(1, meta.current_page - 1)) }, false),
                  onNext: () => update({ page: String(meta.current_page + 1) }, false),
                  label: t('physio.reminders_page.reminders'),
                }
              : undefined
          }
          empty={
            <EmptyState
              title={empty.title}
              description={empty.description}
              icon={MessagesSquareIcon}
              action={list?.empty_state === 'range' ? <Button type="button" variant="secondary" onClick={() => update({ range: 'all' })}>{t('physio.reminders_page.show_all')}</Button> : undefined}
            />
          }
        />
      )}

      <Drawer open={viewing !== null} title={t('physio.reminders_page.details')} subtitle={viewing?.patient_name} onClose={() => setViewing(null)}>
        {viewing ? (
          <div className="flex flex-col gap-4">
            <DescriptionList
              items={[
                { label: t('physio.reminders_page.col_appointment'), value: `${viewing.appointment} · ${viewing.appointment_time}` },
                { label: t('physio.reminders_page.col_location'), value: viewing.location },
                { label: t('physio.reminders_page.col_status'), value: <Badge tone={TONE[viewing.label]}>{labelText(viewing.label)}</Badge> },
                ...viewing.steps.map((step) => ({
                  label: step.label,
                  value: <Badge tone={step.problem ? 'danger' : step.waiting ? 'warning' : step.reached ? 'success' : 'neutral'}>{step.time ?? (step.reached ? '✓' : '—')}</Badge>,
                })),
              ]}
            />
            {viewing.hint !== null ? <Text tone="muted">{viewing.hint}</Text> : null}
            {viewing.patient_id !== null ? (
              <ButtonLink to={profileUrl(viewing.patient_id)} variant="secondary">{t('physio.reminders_page.open_profile')}</ButtonLink>
            ) : null}
          </div>
        ) : null}
      </Drawer>
    </Page>
  );
}
