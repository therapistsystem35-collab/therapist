import { useState } from 'react';
import { CheckIcon, CircleCheckIcon, ClipboardIcon, ClockIcon, EyeIcon, Icon, PlusIcon, Trash2Icon, UsersIcon } from '@/components/common/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FilterSelect } from '@/components/common/FilterSelect';
import { SearchInput } from '@/components/common/SearchInput';
import { Switch } from '@/components/common/Switch';
import { Avatar } from '@/components/common/Avatar';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Pagination } from '@/components/common/Pagination';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import type { PhoneCountryOption } from '../../lib/phone';
import { TherapistCreateModal } from './TherapistCreateModal';
import { t } from '@/lib/i18n/t';

type PlanOption = { id: string; name: string };
type Row = {
  id: string;
  name: string;
  initials: string;
  type: string;
  phone_display: string;
  email: string;
  subscription: { label: string; variant: 'success' | 'danger' | 'neutral' };
  is_active: boolean;
};
type List = {
  data: Row[];
  meta: { total: number; per_page: number; current_page: number; last_page: number };
  stats: { total: number; active: number; expiring_soon: number };
  plans: PlanOption[];
  phone_countries: PhoneCountryOption[];
};

type Filters = { search: string; status: string; planId: string; ending: string; page: number };

const EMPTY: Filters = { search: '', status: 'all', planId: '', ending: 'all', page: 1 };

export function TherapistsPage() {
  usePageMeta({ title: 'Therapists', breadcrumbs: [{ url: null, label: 'Therapists' }] });

  const queryClient = useQueryClient();
  const [draft, setDraft] = useState(EMPTY);
  const [applied, setApplied] = useState(EMPTY);
  const [copied, setCopied] = useState('');
  const [createOpen, setCreateOpen] = useState(false);
  const [pendingDelete, setPendingDelete] = useState<{ id: string; name: string } | null>(null);

  const list = useQuery({
    queryKey: queryKeys.admin.therapists(applied),
    queryFn: async () =>
      (
        await api.get<List>('/admin/therapists', {
          params: {
            page: applied.page,
            search: applied.search,
            status: applied.status,
            plan_id: applied.planId || undefined,
            ending_within: applied.ending,
          },
        })
      ).data,
  });

  const toggle = useMutation({
    mutationFn: async (row: Row) => api.patch(`/admin/therapists/${encodeURIComponent(row.id)}/active`, { is_active: !row.is_active }),
    onSuccess: (_data, row) => {
      toast({ title: row.is_active ? 'Therapist deactivated' : 'Therapist activated', status: row.is_active ? 'warning' : 'success' });
      void queryClient.invalidateQueries({ queryKey: ['admin', 'therapists'] });
    },
  });

  const remove = useMutation({
    mutationFn: async (id: string) => api.delete(`/admin/therapists/${encodeURIComponent(id)}`),
    onSuccess: () => {
      toast({ title: 'Therapist deleted', status: 'success' });
      setPendingDelete(null);
      setApplied((current) => ({ ...current, page: 1 }));
      void queryClient.invalidateQueries({ queryKey: ['admin', 'therapists'] });
    },
    onError: (error) => {
      const body = isAxiosError(error) ? firstError(error) : 'This therapist could not be deleted.';
      toast({ title: 'Cannot delete therapist', body, status: 'danger' });
      setPendingDelete(null);
    },
  });

  const rows = list.data?.data ?? [];
  const meta = list.data?.meta;
  const stats = list.data?.stats;

  const copyEmail = async (email: string) => {
    try {
      await navigator.clipboard.writeText(email);
      setCopied(email);
      window.setTimeout(() => setCopied((current) => (current === email ? '' : current)), 1600);
    } catch {
      setCopied('');
    }
  };

  const columns: DataTableColumn<Row>[] = [
    {
      key: 'name',
      header: 'Therapist Name',
      render: (row) => {
        const href = `/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(row.id)}`;
        return (
          <span className="flex items-center gap-3">
            <Avatar alt={row.name} fallback={row.initials} />
            <span className="flex min-w-0 flex-col gap-1">
              <PanelLink to={href}>{row.name}</PanelLink>
              <span>{row.type}</span>
            </span>
          </span>
        );
      },
    },
    { key: 'phone_display', header: 'Phone Number' },
    {
      key: 'email',
      header: 'Email',
      render: (row) => (
        <span className="flex items-center gap-2">
          <span title={row.email}>{row.email}</span>
          <Button
            type="button"
            variant="ghost"
            size="sm"
            iconOnly
            title={copied === row.email ? 'Copied' : 'Copy email'}
            aria-label={copied === row.email ? `Copied ${row.email}` : `Copy ${row.email}`}
            icon={copied === row.email ? <Icon icon={CheckIcon} /> : <Icon icon={ClipboardIcon} />}
            onClick={() => void copyEmail(row.email)}
          />
        </span>
      ),
    },
    {
      key: 'subscription',
      header: 'Subscription',
      render: (row) => <Badge tone={row.subscription.variant}>{row.subscription.label}</Badge>,
    },
    {
      key: 'is_active',
      header: 'Active',
      render: (row) => (
        <Switch checked={row.is_active} disabled={toggle.isPending} label={row.is_active ? 'On' : 'Off'} onChange={() => toggle.mutate(row)} />
      ),
    },
    {
      key: 'actions',
      header: 'Actions',
      render: (row) => {
        const href = `/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(row.id)}`;
        return (
          <span className="flex items-center gap-2">
            <PanelLink to={href} aria-label={t('admin.therapists.view')}>
              <Icon icon={EyeIcon} size="md" />
            </PanelLink>
            <Button type="button" variant="danger" size="sm" iconOnly aria-label={t('admin.therapists.delete')} icon={<Icon icon={Trash2Icon} size="md" />} onClick={() => setPendingDelete({ id: row.id, name: row.name })} />
          </span>
        );
      },
    },
  ];

  return (
    <Page>
      <PageHeader title={t('admin.therapists.therapists')} subtitle="Manage therapist accounts, subscriptions, and platform access." />

      <StatGrid>
        <StatCard label={t('admin.therapists.total_therapists')} value={(stats?.total ?? 0).toLocaleString()} delta="All therapists on the platform" icon={<Icon icon={UsersIcon} size="md" />} />
        <StatCard label={t('admin.therapists.active_therapists')} value={(stats?.active ?? 0).toLocaleString()} delta="Accounts currently active" tone="success" icon={<Icon icon={CircleCheckIcon} size="md" />} />
        <StatCard label={t('admin.therapists.expiring_soon')} value={(stats?.expiring_soon ?? 0).toLocaleString()} delta="Subscriptions expiring within 30 days" tone="warning" icon={<Icon icon={ClockIcon} size="md" />} />
      </StatGrid>

      <Toolbar
        search={
          <SearchInput
            value={draft.search}
            placeholder={t('admin.therapists.search_by_name_or_email')}
            onChange={(value) => setDraft((current) => ({ ...current, search: value }))}
            onSubmit={() => setApplied({ ...draft, page: 1 })}
          />
        }
        filters={
          <>
            <FilterSelect
              value={draft.status}
              options={[
                { value: 'all', label: 'All account statuses' },
                { value: 'active', label: 'Active' },
                { value: 'suspended', label: 'Suspended' },
              ]}
              onChange={(value) => setDraft((current) => ({ ...current, status: value }))}
            />
            <FilterSelect
              value={draft.planId}
              options={[{ value: '', label: 'All plans' }, ...(list.data?.plans ?? []).map((plan) => ({ value: plan.id, label: plan.name }))]}
              onChange={(value) => setDraft((current) => ({ ...current, planId: value }))}
            />
            <FilterSelect
              value={draft.ending}
              options={[
                { value: 'all', label: 'Any time' },
                { value: 'today', label: 'Ends today' },
                { value: 'week', label: 'Ends this week' },
                { value: 'month', label: 'Ends this month' },
              ]}
              onChange={(value) => setDraft((current) => ({ ...current, ending: value }))}
            />
            <Button type="button" variant="secondary" onClick={() => setApplied({ ...draft, page: 1 })}>{t('admin.therapists.apply')}</Button>
            <Button
              type="button"
              variant="secondary"
              onClick={() => {
                setDraft(EMPTY);
                setApplied(EMPTY);
              }}
            >{t('admin.therapists.clear')}</Button>
          </>
        }
        actions={
          <Button type="button" variant="primary" icon={<Icon icon={PlusIcon} />} onClick={() => setCreateOpen(true)}>{t('admin.therapists.add_therapist')}</Button>
        }
      />

      <DataTable
        columns={columns}
        rows={rows}
        loading={list.isFetching || toggle.isPending}
        empty={<EmptyState size="compact" icon={UsersIcon} title={t('admin.therapists.no_therapists_found')} description={t('admin.therapists.try_adjusting_your_filters_or_add_a_new')} />}
        rowKey={(row) => row.id}
      />

      {meta !== undefined ? (
        <Pagination
          variant="footer"
          total={meta.total}
          perPage={meta.per_page}
          currentPage={meta.current_page}
          hasMore={meta.current_page < meta.last_page}
          hasPrev={meta.current_page > 1}
          label={t('admin.therapists.therapists_2')}
          onNext={() => setApplied((current) => ({ ...current, page: current.page + 1 }))}
          onPrev={() => setApplied((current) => ({ ...current, page: Math.max(1, current.page - 1) }))}
        />
      ) : null}

      <TherapistCreateModal
        open={createOpen}
        countries={list.data?.phone_countries ?? []}
        onClose={() => setCreateOpen(false)}
        onCreated={() => {
          setCreateOpen(false);
          setApplied((current) => ({ ...current, page: 1 }));
          void queryClient.invalidateQueries({ queryKey: ['admin', 'therapists'] });
        }}
      />

      <ConfirmModal
        title={t('admin.therapists.delete_therapist')}
        subtitle="This cannot be undone."
        dialogId="delete-therapist"
        open={pendingDelete !== null}
        locked={remove.isPending}
        onClose={() => {
          if (!remove.isPending) setPendingDelete(null);
        }}
        onConfirm={() => pendingDelete && remove.mutate(pendingDelete.id)}
        confirmLabel="Delete therapist"
        busy={remove.isPending}
        busyLabel="Deleting…"
        confirmDisabled={remove.isPending}
        variant="danger"
        body={
          <p>{t('admin.therapists.delete_2')}<strong>{pendingDelete?.name}</strong>{t('admin.therapists.their_account_and_related_records_that_are')}</p>
        }
      />
    </Page>
  );
}

function firstError(error: unknown): string {
  if (!isAxiosError(error)) return 'This therapist could not be deleted.';
  const bag = error.response?.data?.errors;
  if (bag && typeof bag === 'object') {
    const first = Object.values(bag as Record<string, string[]>)[0]?.[0];
    if (typeof first === 'string') return first;
  }
  return String(error.response?.data?.message ?? 'This therapist could not be deleted.');
}
