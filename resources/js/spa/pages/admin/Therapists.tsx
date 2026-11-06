import { ErrorState } from '@/components/common/ErrorState';
import { useState } from 'react';
import { CheckIcon, CircleCheckIcon, ClipboardIcon, ClockIcon, EyeIcon, Icon, PlusIcon, Trash2Icon, UsersIcon } from '@/components/common/icons';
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
import { useDeleteTherapist, useSetTherapistActive, useTherapists, type TherapistFilters, type TherapistRow } from '../../lib/api/admin/therapists';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { TherapistCreateModal } from './TherapistCreateModal';
import { t } from '@/lib/i18n/t';


const EMPTY: TherapistFilters = { search: '', status: 'all', planId: '', ending: 'all', page: 1 };

export function TherapistsPage() {
  usePageMeta({ title: t('admin.therapists.therapists'), breadcrumbs: [{ url: null, label: t('admin.therapists.therapists') }] });

  const [draft, setDraft] = useState(EMPTY);
  const [applied, setApplied] = useState(EMPTY);
  const [copied, setCopied] = useState('');
  const [createOpen, setCreateOpen] = useState(false);
  const [pendingDelete, setPendingDelete] = useState<{ id: string; name: string } | null>(null);

  const list = useTherapists(applied);

  const toggle = useSetTherapistActive();

  const remove = useDeleteTherapist();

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

  const columns: DataTableColumn<TherapistRow>[] = [
    {
      key: 'name',
      header: t('admin.therapists.therapist_name'),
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
    { key: 'phone_display', header: t('admin.therapists.phone_number') },
    {
      key: 'email',
      header: t('admin.therapists.email'),
      render: (row) => (
        <span className="flex items-center gap-2">
          <span title={row.email}>{row.email}</span>
          <Button
            type="button"
            variant="ghost"
            size="sm"
            iconOnly
            title={copied === row.email ? t('admin.therapists.copied') : t('admin.therapists.copy_email')}
            aria-label={copied === row.email ? t('admin.therapists.copied_email', { email: row.email }) : t('admin.therapists.copy_email_2', { email: row.email })}
            icon={copied === row.email ? <Icon icon={CheckIcon} /> : <Icon icon={ClipboardIcon} />}
            onClick={() => void copyEmail(row.email)}
          />
        </span>
      ),
    },
    {
      key: 'subscription',
      header: t('admin.therapists.subscription'),
      render: (row) => <Badge tone={row.subscription.variant}>{row.subscription.label}</Badge>,
    },
    {
      key: 'is_active',
      header: t('admin.therapists.active'),
      render: (row) => (
        <Switch checked={row.is_active} disabled={toggle.isPending} label={row.is_active ? t('admin.therapists.on') : t('admin.therapists.off')} onChange={() => toggle.mutate({ id: row.id, active: !row.is_active })} />
      ),
    },
    {
      key: 'actions',
      header: t('admin.therapists.actions'),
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
      <PageHeader title={t('admin.therapists.therapists')} subtitle={t('admin.therapists.manage_therapist_accounts_subscriptions_and_platform_access')} />

      <StatGrid>
        <StatCard loading={list.isPending} label={t('admin.therapists.total_therapists')} value={(stats?.total ?? 0).toLocaleString()} delta={t('admin.therapists.all_therapists_on_the_platform')} icon={<Icon icon={UsersIcon} size="md" />} />
        <StatCard loading={list.isPending} label={t('admin.therapists.active_therapists')} value={(stats?.active ?? 0).toLocaleString()} delta={t('admin.therapists.accounts_currently_active')} tone="success" icon={<Icon icon={CircleCheckIcon} size="md" />} />
        <StatCard loading={list.isPending} label={t('admin.therapists.expiring_soon')} value={(stats?.expiring_soon ?? 0).toLocaleString()} delta={t('admin.therapists.subscriptions_expiring_within_30_days')} tone="warning" icon={<Icon icon={ClockIcon} size="md" />} />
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
                { value: 'all', label: t('admin.therapists.all_account_statuses') },
                { value: 'active', label: t('admin.therapists.active') },
                { value: 'suspended', label: t('admin.therapists.suspended') },
              ]}
              onChange={(value) => setDraft((current) => ({ ...current, status: value }))}
            />
            <FilterSelect
              value={draft.planId}
              options={[{ value: '', label: t('admin.therapists.all_plans') }, ...(list.data?.plans ?? []).map((plan) => ({ value: plan.id, label: plan.name }))]}
              onChange={(value) => setDraft((current) => ({ ...current, planId: value }))}
            />
            <FilterSelect
              value={draft.ending}
              options={[
                { value: 'all', label: t('admin.therapists.any_time') },
                { value: 'today', label: t('admin.therapists.ends_today') },
                { value: 'week', label: t('admin.therapists.ends_this_week') },
                { value: 'month', label: t('admin.therapists.ends_this_month') },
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

      {list.isError && list.data === undefined ? (
        <ErrorState onRetry={() => void list.refetch()} retrying={list.isFetching} />
      ) : (
        <DataTable
          columns={columns}
          rows={rows}
          loading={list.isFetching || toggle.isPending}
          empty={<EmptyState size="compact" icon={UsersIcon} title={t('admin.therapists.no_therapists_found')} description={t('admin.therapists.try_adjusting_your_filters_or_add_a_new')} />}
          rowKey={(row) => row.id}
        />
      )}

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
        }}
      />

      <ConfirmModal
        title={t('admin.therapists.delete_therapist')}
        subtitle={t('admin.therapists.this_cannot_be_undone')}
        dialogId="delete-therapist"
        open={pendingDelete !== null}
        locked={remove.isPending}
        onClose={() => {
          if (!remove.isPending) setPendingDelete(null);
        }}
        onConfirm={() => {
          if (pendingDelete) {
            remove.mutate(pendingDelete.id, {
              onSuccess: () => setApplied((current) => ({ ...current, page: 1 })),
              onSettled: () => setPendingDelete(null),
            });
          }
        }}
        confirmLabel={t('admin.therapists.delete_therapist_2')}
        busy={remove.isPending}
        busyLabel={t('admin.therapists.deleting')}
        confirmDisabled={remove.isPending}
        variant="danger"
        body={
          <p>{t('admin.therapists.delete_2')}<strong>{pendingDelete?.name}</strong>{t('admin.therapists.their_account_and_related_records_that_are')}</p>
        }
      />
    </Page>
  );
}
