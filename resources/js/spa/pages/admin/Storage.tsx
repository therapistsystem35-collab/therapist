import { useTableView } from './useTableView';
import { useListState } from '@/lib/admin/listState';
import { DatabaseIcon, EyeIcon, Icon, ServerIcon, TriangleAlertIcon, CircleAlertIcon } from '@/components/common/icons';
import { AdminStatCard } from '@/components/common/admin/AdminStatCard';
import { StatusBadge } from '@/components/common/admin/StatusBadge';
import { StatGrid } from '@/components/common/StatCard';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { FilterBar } from '@/components/common/FilterBar';
import { Ltr } from '@/components/common/Ltr';
import { IdentityCell } from '@/components/common/IdentityCell';
import { ListRow } from '@/components/common/List';
import { Meter } from '@/components/common/Meter';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { RowActions } from '@/components/common/RowActions';
import { Text } from '@/components/common/Text';
import { Cluster, Stack } from '@/components/common/layout/layout';
import { useStorageOverview, type StorageRow } from '../../lib/api/admin/system';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';
import { emptyValue, formatCount, formatPercent } from '@/lib/admin/format';

const METER_TONE = { normal: 'success', warning: 'warning', full: 'danger' } as const;

/** "24%", or "<0.1%" when the server's one-decimal percent is 0 but something is stored. */
function percentText(row: StorageRow): string {
  const hasUsage = !/^0(\.0+)?\s/.test(row.used_label.trim());

  return row.used_percent === 0 && hasUsage ? t('admin.storage.under_a_tenth_percent') : formatPercent(row.used_percent, Number.isInteger(row.used_percent) ? 0 : 1);
}

const usageText = (row: StorageRow) => t('admin.storage.used_of_quota', { used: row.used_label, quota: row.quota_label });

export function StoragePage() {
  usePageMeta({ title: t('admin.storage.storage'), breadcrumbs: [{ url: null, label: t('admin.storage.storage') }] });

  const [search, setSearch] = useListState('search', '');
  const [page, setPage] = useListState('page', 1);

  const list = useStorageOverview(search.trim(), page);

  const data = list.data?.data;
  const meta = list.data?.meta;
  const rows = data?.therapists ?? [];

  const actionsFor = (row: StorageRow) => (
    <RowActions
      label={row.name}
      appearance="admin"
      primary={{ label: t('admin.storage.view'), icon: <Icon icon={EyeIcon} />, to: `/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(row.id)}` }}
    />
  );

  const columns: DataTableColumn<StorageRow>[] = [
    {
      key: 'name',
      primary: true,
      header: t('admin.storage.therapist'),
      render: (row) => <IdentityCell to={`/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(row.id)}&tab=quota`} name={row.name} subtitle={row.email === null ? emptyValue() : <Ltr>{row.email}</Ltr>} />,
    },
    { key: 'file_count', header: t('admin.storage.files'), numeric: true, render: (row) => formatCount(row.file_count) },
    {
      key: 'usage',
      header: t('admin.storage.usage'),
      render: (row) => (
        <Stack gap="2">
          <div className="flex items-baseline justify-between gap-2">
            <Text as="span" size="caption" weight="semibold">{usageText(row)}</Text>
            <Cluster>
              <Text as="span" size="caption" tone="muted">{`${percentText(row)} ${t('admin.storage.utilized')}`}</Text>
              {row.status === 'normal' ? null : <StatusBadge status={row.status} />}
            </Cluster>
          </div>
          <Meter size="sm" value={row.used_percent} label={`${t('admin.storage.usage')}: ${row.name}`} valueText={percentText(row)} tone={METER_TONE[row.status]} />
        </Stack>
      ),
    },
    {
      key: 'actions',
      header: <span className="sr-only">{t('admin.storage.actions')}</span>,
      align: 'end',
      sticky: 'end',
      render: actionsFor,
    },
  ];
  const tableView = useTableView('Storage', columns);

  return (
    <Page>
      <PageHeader actions={tableView.control} layout="admin" title={t('admin.storage.storage')} subtitle={t('admin.storage.monitor_file_storage_usage_across_all_therapists')} />

      <StatGrid columns="auto">
        <AdminStatCard tone="primary" icon={<Icon icon={DatabaseIcon} />} label={t('admin.storage.total_used')} helper={t('admin.storage.across_value_therapists', { value: data?.total_therapists ?? 0 })} value={data?.total_used_label ?? '0 B'} loading={list.isPending} />
        <AdminStatCard icon={<Icon icon={TriangleAlertIcon} />} label={t('admin.storage.near_limit')} helper={t('admin.storage.utilization_above_80')} value={formatCount(data?.near_limit_count ?? 0)} tone={(data?.near_limit_count ?? 0) > 0 ? 'warning' : undefined} loading={list.isPending} />
        <AdminStatCard icon={<Icon icon={CircleAlertIcon} />} label={t('admin.storage.at_limit')} helper={t('admin.storage.utilization_above_95')} value={formatCount(data?.at_limit_count ?? 0)} tone={(data?.at_limit_count ?? 0) > 0 ? 'danger' : undefined} loading={list.isPending} />
      </StatGrid>

      <FilterBar
        search={{ value: search, onChange: (value) => { setSearch(value); setPage(1); }, placeholder: t('admin.storage.search_by_name_email_phone'), debounceMs: 300 }}
        appearance="admin"
        activeCount={search !== '' ? 1 : 0}
        active={search !== ''}
        onClear={() => { setSearch(''); setPage(1); }}
        busy={list.isFetching}
      />

      <DataTable
        columns={tableView.columns} density={tableView.density}
        rows={rows}
        rowKey={(row) => row.id}
        appearance="admin"
        loading={list.isPending}
        refetching={list.isFetching && !list.isPending}
        error={list.isError && list.data === undefined}
        onRetry={() => void list.refetch()}
        mobile={(row) => <ListRow title={row.name} meta={`${usageText(row)} · ${percentText(row)} · ${t('admin.storage.count_files', { count: formatCount(row.file_count) })}`} status={row.status === 'normal' ? undefined : <StatusBadge status={row.status} />} actions={actionsFor(row)} />}
        pagination={meta && rows.length > 0 ? { mode: 'cursor', currentPage: meta.current_page, perPage: meta.per_page, total: meta.total, hasPrev: meta.current_page > 1, hasMore: meta.has_more, onPrev: () => setPage((current) => Math.max(1, current - 1)), onNext: () => setPage((current) => current + 1), label: t('admin.storage.therapists') } : undefined}
        empty={<EmptyState icon={ServerIcon} title={t('admin.storage.no_therapists_found')} description={t('admin.storage.try_adjusting_your_search')} />}
      />
    </Page>
  );
}
