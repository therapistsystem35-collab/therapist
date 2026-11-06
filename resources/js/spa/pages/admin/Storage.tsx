import { useEffect, useState } from 'react';
import { Icon, ServerIcon } from '@/components/common/icons';
import { useQuery } from '@tanstack/react-query';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { SearchInput } from '@/components/common/SearchInput';
import { FormModal } from '@/components/common/modal/FormModal';
import { Avatar } from '@/components/common/Avatar';
import { Badge, type BadgeTone } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Pagination } from '@/components/common/Pagination';
import { SettingsSection } from '@/components/common/SettingsSection';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import type { PageMeta } from '../../lib/api/types';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

type StorageRow = {
  id: string;
  name: string;
  initial: string;
  email: string | null;
  file_count: number;
  used_label: string;
  quota_label: string;
  used_percent: number;
  used_percent_label: string;
  status: 'normal' | 'warning' | 'full';
};

type StoragePayload = {
  data: {
    total_used_label: string;
    total_therapists: number;
    near_limit_count: number;
    at_limit_count: number;
    therapists: StorageRow[];
  };
  meta: PageMeta;
};

const QUOTA_PRESETS: Array<[number, string]> = [[1024, '1 GB'], [2048, '2 GB'], [5120, '5 GB'], [10240, '10 GB'], [20480, '20 GB']];

function statusTone(status: StorageRow['status']): BadgeTone {
  if (status === 'full') return 'danger';
  if (status === 'warning') return 'warning';
  return 'success';
}

export function StoragePage() {
  usePageMeta({ title: t('admin.storage.storage'), breadcrumbs: [{ url: null, label: t('admin.storage.storage') }] });

  const [search, setSearch] = useState('');
  const [debounced, setDebounced] = useState('');
  const [page, setPage] = useState(1);

  useEffect(() => {
    const timer = window.setTimeout(() => {
      setDebounced(search.trim());
      setPage(1);
    }, 300);
    return () => window.clearTimeout(timer);
  }, [search]);

  const list = useQuery({
    queryKey: queryKeys.admin.storage(debounced, page),
    queryFn: async () => (await api.get<StoragePayload>('/admin/storage', { params: { search: debounced || undefined, page } })).data,
  });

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
        <PanelLink to={`/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(row.id)}`}>
          <Button type="button" variant="secondary" size="sm">{t('admin.storage.view')}</Button>
        </PanelLink>
      ),
    },
  ];

  return (
    <Page>
      <PageHeader title={t('admin.storage.storage')} subtitle={t('admin.storage.monitor_file_storage_usage_across_all_therapists')} />

      {listFailed ? null : (
        <StatGrid>
          <StatCard label={t('admin.storage.total_used')} value={data?.total_used_label ?? '0 B'} delta={t('admin.storage.across_value_therapists', { value: data?.total_therapists ?? 0 })} icon={<Icon icon={ServerIcon} size="md" />} />
          <StatCard label={t('admin.storage.near_limit')} value={String(data?.near_limit_count ?? 0)} delta={t('admin.storage.utilization_above_80')} tone="warning" />
          <StatCard label={t('admin.storage.at_limit')} value={String(data?.at_limit_count ?? 0)} delta={t('admin.storage.utilization_above_95')} tone="danger" />
        </StatGrid>
      )}

      <Toolbar
        search={<SearchInput value={search} placeholder={t('admin.storage.search_by_name_email_phone')} onChange={setSearch} />}
        filters={<Button variant="secondary" type="button" onClick={() => { setSearch(''); setDebounced(''); setPage(1); }}>{t('admin.storage.clear_filters')}</Button>}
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

      <FormModal title={t('admin.storage.adjust_storage_quota')} subtitle={t('admin.storage.therapist_2')} dialogId="adjust-storage-quota" open={false} onClose={() => undefined} size="narrow">
        <fieldset className="flex flex-col gap-4" disabled>
          <p>{t('admin.storage.current_quota')}<strong>{t('admin.storage.n0_mb')}</strong></p>
          <SettingsSection title={t('admin.storage.set_to')}>
            <span className="flex flex-wrap gap-2">
              {QUOTA_PRESETS.map(([mb, label]) => <Button key={mb} variant="secondary" type="button">{label}</Button>)}
            </span>
          </SettingsSection>
          <SettingsSection title={t('admin.storage.add_to_current')}>
            <span className="flex flex-wrap gap-2">
              <Button variant="secondary" type="button">{t('admin.storage.n1_gb')}</Button>
              <Button variant="secondary" type="button">{t('admin.storage.n2_gb')}</Button>
              <Button variant="secondary" type="button">{t('admin.storage.n5_gb')}</Button>
            </span>
          </SettingsSection>
          <Field id="adjust-storage-quota-mb" label={t('admin.storage.custom_value_mb')}>
            <Input id="adjust-storage-quota-mb" type="number" defaultValue="" min={1024} max={102400} step={1024} placeholder={t('admin.storage.e_g_5120')} readOnly />
          </Field>
        </fieldset>
      </FormModal>
    </Page>
  );
}
