import { useState } from 'react';
import { Icon, ServerIcon } from '@/components/common/icons';
import { SearchInput } from '@/components/common/SearchInput';
import { Avatar } from '@/components/common/Avatar';
import { Badge, type BadgeTone } from '@/components/common/Badge';
import { Button, ButtonLink } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Pagination } from '@/components/common/Pagination';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { useStorageOverview, type StorageRow } from '../../lib/api/admin/system';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { useDebouncedValue } from '@/lib/hooks/useDebouncedValue';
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
  const [debounced, settleSearch] = useDebouncedValue(search.trim(), () => setPage(1));

  const list = useStorageOverview(debounced, page);

  const data = list.data?.data;
  const rows = data?.therapists ?? [];
  const listFailed = list.isError && list.data === undefined;

  const columns: DataTableColumn<StorageRow>[] = [
    {
      key: 'name',
      header: t('admin.storage.therapist'),
      render: (row) => (
        <span className="flex items-center gap-3">
          <Avatar alt={row.name} fallback={row.initial} />
          <span className="flex min-w-0 flex-col gap-1">
            <span>{row.name}</span>
            <span>{row.email ?? '—'}</span>
          </span>
        </span>
      ),
    },
    { key: 'file_count', header: t('admin.storage.files'), render: (row) => row.file_count.toLocaleString('en-US') },
    { key: 'used_label', header: t('admin.storage.used') },
    { key: 'quota_label', header: t('admin.storage.quota') },
    {
      key: 'usage',
      header: t('admin.storage.usage'),
      render: (row) => (
        <span className="flex flex-col gap-1 min-w-0 w-full">
          <span>{row.used_percent_label}%</span>
          <span className="w-full" style={{ height: 8, background: 'var(--chart-track)', borderRadius: 999 }}>
            <span
              style={{
                display: 'block',
                width: `${Math.min(100, row.used_percent)}%`,
                height: '100%',
                background: row.status === 'full' ? 'var(--chart-danger)' : row.status === 'warning' ? 'var(--chart-amber)' : 'var(--chart-teal)',
                borderRadius: 999,
              }}
            />
          </span>
        </span>
      ),
    },
    {
      key: 'status',
      header: t('admin.storage.status'),
      render: (row) => <Badge tone={statusTone(row.status)}>{row.status.toUpperCase()}</Badge>,
    },
    {
      key: 'actions',
      header: t('admin.storage.actions'),
      render: (row) => (
        <ButtonLink to={`/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(row.id)}`} variant="secondary" size="sm">{t('admin.storage.view')}</ButtonLink>
      ),
    },
  ];

  return (
    <Page>
      <PageHeader title={t('admin.storage.storage')} subtitle={t('admin.storage.monitor_file_storage_usage_across_all_therapists')} />

      {listFailed ? null : (
        <StatGrid>
          <StatCard loading={list.isPending} label={t('admin.storage.total_used')} value={data?.total_used_label ?? '0 B'} delta={t('admin.storage.across_value_therapists', { value: data?.total_therapists ?? 0 })} icon={<Icon icon={ServerIcon} size="md" />} />
          <StatCard loading={list.isPending} label={t('admin.storage.near_limit')} value={String(data?.near_limit_count ?? 0)} delta={t('admin.storage.utilization_above_80')} tone="warning" />
          <StatCard loading={list.isPending} label={t('admin.storage.at_limit')} value={String(data?.at_limit_count ?? 0)} delta={t('admin.storage.utilization_above_95')} tone="danger" />
        </StatGrid>
      )}

      <Toolbar
        search={<SearchInput value={search} placeholder={t('admin.storage.search_by_name_email_phone')} onChange={setSearch} />}
        filters={<Button variant="secondary" type="button" onClick={() => { setSearch(''); settleSearch(''); setPage(1); }}>{t('admin.storage.clear_filters')}</Button>}
      />

      {listFailed ? (
        <ErrorState onRetry={() => void list.refetch()} retrying={list.isFetching} />
      ) : (
        <DataTable
          columns={columns}
          rows={rows}
          rowKey={(row) => row.id}
          loading={list.isPending || list.isFetching}
          empty={<EmptyState icon={ServerIcon} title={t('admin.storage.no_therapists_found')} description={t('admin.storage.try_adjusting_your_search')} />}
        />
      )}

      {list.data?.meta ? (
        <Pagination
          variant="footer"
          total={list.data.meta.total}
          perPage={list.data.meta.per_page}
          currentPage={list.data.meta.current_page}
          hasMore={list.data.meta.has_more}
          hasPrev={list.data.meta.current_page > 1}
          onNext={() => setPage((current) => current + 1)}
          onPrev={() => setPage((current) => Math.max(1, current - 1))}
          label={t('admin.storage.therapists')}
          busy={list.isFetching}
        />
      ) : null}
    </Page>
  );
}
