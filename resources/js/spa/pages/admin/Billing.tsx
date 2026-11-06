import { ErrorState } from '@/components/common/ErrorState';
import { Button } from '@/components/common/Button';
import { useEffect, useState } from 'react';
import { BanknoteIcon, Icon, PencilIcon } from '@/components/common/icons';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { FormFieldError } from '@/components/common/FormFieldError';
import { Input } from '@/components/common/Input';
import { SearchInput } from '@/components/common/SearchInput';
import { FormModal } from '@/components/common/modal/FormModal';
import { Avatar } from '@/components/common/Avatar';
import { Badge, type BadgeTone } from '@/components/common/Badge';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DescriptionList } from '@/components/common/DescriptionList';
import { EmptyState } from '@/components/common/EmptyState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Pagination } from '@/components/common/Pagination';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { usePayments, useUpdatePaymentAmount, type Payment } from '../../lib/api/admin/billing';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

function badgeTone(variant: string): BadgeTone {
  if (variant === 'success') return 'success';
  if (variant === 'warning') return 'warning';
  if (variant === 'gray') return 'neutral';
  return 'danger';
}

export function BillingPage() {
  usePageMeta({ title: t('admin.billing.billing'), breadcrumbs: [{ url: null, label: t('admin.billing.billing') }] });
  const [search, setSearch] = useState('');
  const [debounced, setDebounced] = useState('');
  const [status, setStatus] = useState('all');
  const [plan, setPlan] = useState('all');
  const [order, setOrder] = useState('newest');
  const [page, setPage] = useState(1);
  useEffect(() => {
    const timer = window.setTimeout(() => setDebounced(search.trim()), 300);
    return () => window.clearTimeout(timer);
  }, [search]);
  const filterKey = JSON.stringify([debounced, status, plan, order]);
  const [pageFilterKey, setPageFilterKey] = useState(filterKey);
  if (filterKey !== pageFilterKey) {
    setPageFilterKey(filterKey);
    setPage(1);
  }

  const list = usePayments({ search: debounced, status, plan, order, page });
  const rows = list.data?.data ?? [];
  const stats = list.data?.stats;
  const meta = list.data?.meta;

  const edit = useFormModal(useUpdatePaymentAmount(), {
    empty: () => ({ amount: '' }),
    variables: (fields, payment: Payment | null) => ({ id: payment?.id ?? '', amount: fields.amount }),
  });
  const openEdit = (row: Payment) => edit.openWith({ amount: row.amount_raw }, row);

  const columns: DataTableColumn<Payment>[] = [
    {
      key: 'therapist',
      header: t('admin.billing.therapist'),
      render: (row) => (
        <span className="flex items-center gap-3">
          <Avatar alt={row.therapist_name_full} fallback={row.therapist_initials} />
          <span className="flex min-w-0 flex-col gap-1">
            <span title={row.therapist_name_title || undefined}>{row.therapist_name}</span>
            <span title={row.therapist_email_title || undefined}>{row.therapist_email}</span>
          </span>
        </span>
      ),
    },
    {
      key: 'plan',
      header: t('admin.billing.plan'),
      render: (row) => <span title={row.plan_name_title || undefined}>{row.plan_name}</span>,
    },
    {
      key: 'amount',
      header: t('admin.billing.amount'),
      render: (row) => (
        <Button type="button" variant="secondary" size="sm" icon={<Icon icon={PencilIcon} />} aria-label={t('admin.billing.edit_amount_for_therapist_name_full', { therapist_name_full: row.therapist_name_full })} onClick={() => openEdit(row)}>
          {row.amount}
        </Button>
      ),
    },
    {
      key: 'status',
      header: t('admin.billing.payment_status_2'),
      render: (row) => <Badge tone={badgeTone(row.status_variant)}>{row.status_label}</Badge>,
    },
    { key: 'billing_date', header: t('admin.billing.billing_date') },
    {
      key: 'actions',
      header: t('admin.billing.actions'),
      render: (row) => (
        <span className="flex flex-col gap-1">
          <span title={row.invoice_number_title || undefined}>{t('admin.billing.invoice')}{row.invoice_number}</span>
          <Button type="button" variant="secondary" size="sm" onClick={() => openEdit(row)}>{t('admin.billing.edit_amount')}</Button>
          {row.therapist_id ? (
            <PanelLink to={`/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(row.therapist_id)}`}>{t('admin.billing.view_therapist')}</PanelLink>
          ) : (
            <span>{t('admin.billing.view_therapist')}</span>
          )}
        </span>
      ),
    },
  ];

  const payment = edit.target;

  return (
    <Page>
      <PageHeader title={t('admin.billing.billing')} subtitle={t('admin.billing.track_therapist_payments_and_subscription_charges_across_the')} />
      <StatGrid>
        <StatCard loading={list.isPending} label={t('admin.billing.total_paid')} value={stats?.total_paid_formatted ?? '—'} icon={<Icon icon={BanknoteIcon} size="md" />} />
        <StatCard loading={list.isPending} label={t('admin.billing.paid_payments')} value={stats ? stats.paid_count.toLocaleString() : '—'} tone="success" />
        <StatCard loading={list.isPending} label={t('admin.billing.failed_payments')} value={stats ? stats.failed_count.toLocaleString() : '—'} tone="danger" />
        <StatCard loading={list.isPending} label={t('admin.billing.outstanding')} value={stats ? stats.outstanding_count.toLocaleString() : '—'} tone="warning" />
      </StatGrid>

      <Toolbar
        search={<SearchInput value={search} placeholder={t('admin.billing.search_payments')} onChange={setSearch} />}
        filters={
          <>
            <FilterSelect
              label={t('admin.billing.payment_status')}
              value={status}
              options={[
                { value: 'all', label: t('admin.billing.all_statuses') },
                { value: 'paid', label: t('admin.billing.paid') },
                { value: 'failed', label: t('admin.billing.failed') },
                { value: 'pending', label: t('admin.billing.pending') },
                { value: 'overdue', label: t('admin.billing.overdue') },
                { value: 'refunded', label: t('admin.billing.refunded') },
              ]}
              onChange={setStatus}
            />
            <FilterSelect
              label={t('admin.billing.plan')}
              value={plan}
              options={[{ value: 'all', label: t('admin.billing.all_plans') }, ...(list.data?.plans ?? []).map((item) => ({ value: item.id, label: item.name }))]}
              onChange={setPlan}
            />
            <FilterSelect
              label={t('admin.billing.order')}
              value={order}
              options={[
                { value: 'newest', label: t('admin.billing.newest') },
                { value: 'oldest', label: t('admin.billing.oldest') },
              ]}
              onChange={setOrder}
            />
            <Button
              type="button"
              variant="secondary"
              onClick={() => {
                setSearch('');
                setStatus('all');
                setPlan('all');
                setOrder('newest');
              }}
            >{t('admin.billing.clear_filters')}</Button>
          </>
        }
      />

      {(meta?.unfiltered ?? 0) > 0 ? (
        <p>
          {meta?.total === meta?.unfiltered
            ? `${meta?.total.toLocaleString()} payments`
            : t('admin.billing.value_matching_value_2_total_unfiltered', { value: meta?.total.toLocaleString() ?? '', value_2: meta?.unfiltered.toLocaleString() ?? '' })}
        </p>
      ) : null}

      {list.isError && list.data === undefined ? (
        <ErrorState onRetry={() => void list.refetch()} retrying={list.isFetching} />
      ) : (
        <DataTable
          columns={columns}
          rows={rows}
          loading={list.isFetching}
          empty={
            <EmptyState
              icon={BanknoteIcon}
              title={(meta?.unfiltered ?? 0) === 0 ? t('admin.billing.no_payments_yet') : t('admin.billing.no_payments_match_the_selected_filters')}
              description={(meta?.unfiltered ?? 0) === 0 ? t('admin.billing.payments_will_appear_here_once_therapists_are_billed') : t('admin.billing.try_adjusting_or_clearing_your_filters')}
            />
          }
          rowKey={(row) => row.id}
        />
      )}

      {meta ? (
        <Pagination
          variant="footer"
          total={meta.total}
          perPage={meta.per_page}
          currentPage={meta.current_page}
          hasMore={meta.has_more}
          hasPrev={meta.current_page > 1}
          onNext={() => setPage((current) => current + 1)}
          onPrev={() => setPage((current) => Math.max(1, current - 1))}
          label={t('admin.billing.payments')}
          busy={list.isFetching}
        />
      ) : null}

      <FormModal
        title={t('admin.billing.edit_amount')}
        dialogId="edit-payment-amount"
        submitLabel={t('admin.billing.save_changes')}
        busyLabel={t('admin.billing.saving')}
        size="narrow"
        {...edit.modal}
      >
        <div className="flex flex-col gap-3">
          <DescriptionList
            items={[
              { label: t('admin.billing.therapist'), value: payment?.therapist_name_full || '—' },
              { label: t('admin.billing.plan'), value: payment?.plan_name_full || '—' },
              { label: t('admin.billing.invoice_2'), value: payment?.invoice_number || '—' },
            ]}
          />
          <Field id="payment-edit-amount" label={t('admin.billing.amount')} required error={edit.errors.amount ?? null}>
            <span className="flex items-center gap-2">
              <span aria-hidden="true">$</span>
              <Input required inputMode="decimal" value={edit.fields.amount} onChange={(event) => edit.set({ amount: event.target.value })} />
              <span>{payment?.currency || 'USD'}</span>
            </span>
          </Field>
          <FormFieldError field="payment-edit-amount" error={edit.errors.amount ?? ''} />
          <p>{t('admin.billing.updates_the_recorded_payment_only_not_the')}</p>
        </div>
      </FormModal>
    </Page>
  );
}
