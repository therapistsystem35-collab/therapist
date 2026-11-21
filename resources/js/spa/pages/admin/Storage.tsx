import { useState } from 'react';
import { EyeIcon, Icon, ServerIcon } from '@/components/common/icons';
import { Badge, type BadgeTone } from '@/components/common/Badge';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { FilterBar } from '@/components/common/FilterBar';
import { IdentityCell } from '@/components/common/IdentityCell';
import { ListRow } from '@/components/common/List';
import { Meter } from '@/components/common/Meter';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { RowActions } from '@/components/common/RowActions';
import { SummaryStrip } from '@/components/common/SummaryStrip';
import { Text } from '@/components/common/Text';
import { Stack } from '@/components/common/layout/layout';
import { useStorageOverview, type StorageRow } from '../../lib/api/admin/system';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

function statusTone(status: StorageRow['status']): BadgeTone {
  if (status === 'full') return 'danger';
  if (status === 'warning') return 'warning';
  return 'success';
}

export function StoragePage() {
  usePageMeta({ title: t('admin.storage.storage'), breadcrumbs: [{ url: null, label: t('admin.storage.storage') }] });

  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);

  const list = useStorageOverview(search.trim(), page);

  const data = list.data?.data;
  const meta = list.data?.meta;
  const rows = data?.therapists ?? [];

  const actionsFor = (row: StorageRow) => (
    <RowActions
      label={row.name}
      primary={{ label: t('admin.storage.view'), icon: <Icon icon={EyeIcon} />, to: `/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(row.id)}` }}
    />
  );

  const columns: DataTableColumn<StorageRow>[] = [
    {
      key: 'name',
      header: t('admin.storage.therapist'),
      render: (row) => <IdentityCell name={row.name} subtitle={row.email ?? '—'} initials={row.initial} />,
    },
    { key: 'file_count', header: t('admin.storage.files'), numeric: true, render: (row) => row.file_count.toLocaleString('en-US') },
    { key: 'used_label', header: t('admin.storage.used'), numeric: true },
    { key: 'quota_label', header: t('admin.storage.quota'), hideBelow: 'lg', numeric: true },
    {
      key: 'usage',
      header: t('admin.storage.usage'),
      render: (row) => (
        <Stack gap="2">
          <div className="flex items-baseline justify-between gap-2">
            <Text as="span" size="caption" weight="semibold">{`${row.used_percent}%`}</Text>
            <Text as="span" size="caption" tone="muted">{t('admin.storage.utilized')}</Text>
          </div>
          <Meter size="sm" value={row.used_percent} label={`${t('admin.storage.usage')}: ${row.name}`} valueText={`${row.used_percent}%`} tone={row.status === 'full' ? 'danger' : row.status === 'warning' ? 'warning' : 'success'} />
        </Stack>
      ),
    },
    {
      key: 'status',
      header: t('admin.storage.status'),
      render: (row) => <Badge tone={statusTone(row.status)}>{t(`admin.storage.status_${row.status}`)}</Badge>,
    },
    {
      key: 'actions',
      header: <span className="sr-only">{t('admin.storage.actions')}</span>,
      align: 'end',
      render: actionsFor,
    },
  ];

  return (
    <Page>
      <PageHeader title={t('admin.storage.storage')} subtitle={t('admin.storage.monitor_file_storage_usage_across_all_therapists')} />

      <SummaryStrip
        label={t('admin.storage.storage')}
        loading={list.isPending}
        items={[
          { label: `${t('admin.storage.total_used')} (${t('admin.storage.across_value_therapists', { value: data?.total_therapists ?? 0 })})`, value: data?.total_used_label ?? '0 B' },
          { label: `${t('admin.storage.near_limit')} (${t('admin.storage.utilization_above_80')})`, value: String(data?.near_limit_count ?? 0) },
          { label: `${t('admin.storage.at_limit')} (${t('admin.storage.utilization_above_95')})`, value: String(data?.at_limit_count ?? 0) },
        ]}
      />

      <FilterBar
        search={{ value: search, onChange: (value) => { setSearch(value); setPage(1); }, placeholder: t('admin.storage.search_by_name_email_phone'), debounceMs: 300 }}
        active={search !== ''}
        onClear={() => { setSearch(''); setPage(1); }}
        busy={list.isFetching}
      />

      <DataTable
        columns={columns}
        rows={rows}
        rowKey={(row) => row.id}
        loading={list.isPending}
        refetching={list.isFetching && !list.isPending}
        error={list.isError && list.data === undefined}
        onRetry={() => void list.refetch()}
        mobile={(row) => <ListRow title={row.name} meta={`${row.used_label} / ${row.quota_label} · ${row.used_percent}% · ${t(`admin.storage.status_${row.status}`)} · ${t('admin.storage.count_files', { count: row.file_count.toLocaleString('en-US') })}`} actions={actionsFor(row)} />}
        pagination={meta && rows.length > 0 ? { mode: 'cursor', currentPage: meta.current_page, perPage: meta.per_page, total: meta.total, hasPrev: meta.current_page > 1, hasMore: meta.has_more, onPrev: () => setPage((current) => Math.max(1, current - 1)), onNext: () => setPage((current) => current + 1), label: t('admin.storage.therapists') } : undefined}
        empty={<EmptyState icon={ServerIcon} title={t('admin.storage.no_therapists_found')} description={t('admin.storage.try_adjusting_your_search')} />}
      />
    </Page>
  );
}
