import { useTableView } from './useTableView';
import { copyAdminValue } from '@/lib/admin/copy';
import { useListState } from '@/lib/admin/listState';
import { useState } from 'react';
import { Text } from '@/components/common/Text';
import { Clipped, Inline } from '@/components/common/layout/layout';
import { BanknoteIcon, CircleCheckIcon, CircleXIcon, ClockIcon, CopyIcon, Icon, PencilIcon, CircleUserIcon } from '@/components/common/icons';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { FormFieldError } from '@/components/common/FormFieldError';
import { Input } from '@/components/common/Input';
import { FormModal } from '@/components/common/modal/FormModal';
import { Badge } from '@/components/common/Badge';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DescriptionList } from '@/components/common/DescriptionList';
import { EmptyState } from '@/components/common/EmptyState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { FilterBar } from '@/components/common/FilterBar';
import { IdentityCell } from '@/components/common/IdentityCell';
import { ListRow } from '@/components/common/List';
import { RowActions } from '@/components/common/RowActions';
import { AdminStatCard } from '@/components/common/admin/AdminStatCard';
import { StatusBadge } from '@/components/common/admin/StatusBadge';
import { StatGrid } from '@/components/common/StatCard';
import { IconButton } from '@/components/common/IconButton';
import { Ltr } from '@/components/common/Ltr';
import { usePayments, useUpdatePaymentAmount, type Payment } from '../../lib/api/admin/billing';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';
import { resolveStatus, statusTone } from '../../lib/admin/statusTone';
import { formatCount, formatDate, formatMoney } from '@/lib/admin/format';

/** The payment's status pill: the shared status map when it knows the word, else the server's own variant. */
function PaymentStatus({ row }: { row: Payment }) {
  return resolveStatus(row.status_label) === null
    ? <Badge tone={statusTone(row.status_variant, 'danger')}>{row.status_label}</Badge>
    : <StatusBadge status={row.status_label} />;
}

/** The recorded amount, through the one money format; the server's label only if the raw value is unreadable. */
function amountText(row: Payment): string {
  const value = Number(row.amount_raw);

  return row.amount_raw.trim() === '' || Number.isNaN(value) ? row.amount : formatMoney(value, row.currency || 'USD');
}

export function BillingPage() {
  usePageMeta({ title: t('admin.billing.billing'), breadcrumbs: [{ url: null, label: t('admin.billing.billing') }] });
  const [search, setSearch] = useListState('search', '');
  const [status, setStatus] = useListState('status', 'all');
  const [plan, setPlan] = useListState('plan', 'all');
  const [order, setOrder] = useListState('order', 'newest');
  const [page, setPage] = useListState('page', 1);
  const filterKey = JSON.stringify([search.trim(), status, plan, order]);
  const [pageFilterKey, setPageFilterKey] = useState(filterKey);
  if (filterKey !== pageFilterKey) {
    setPageFilterKey(filterKey);
    setPage(1);
  }

  const list = usePayments({ search: search.trim(), status, plan, order, page });
  const rows = list.data?.data ?? [];
  const stats = list.data?.stats;
  const meta = list.data?.meta;

  const edit = useFormModal(useUpdatePaymentAmount(), {
    empty: () => ({ amount: '' }),
    variables: (fields, payment: Payment | null) => ({ id: payment?.id ?? '', amount: fields.amount }),
  });
  const openEdit = (row: Payment) => edit.openWith({ amount: row.amount_raw }, row);

  const actionsFor = (row: Payment) => (
    <RowActions
      label={row.therapist_name_full}
      appearance="admin"
      items={[
        { label: `${t('admin.billing.invoice')}${row.invoice_number}`, title: row.invoice_number_title || undefined, disabled: true },
        row.therapist_id
          ? { label: t('admin.billing.view_therapist'), icon: <Icon icon={CircleUserIcon} />, to: `/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(row.therapist_id)}` }
          : { label: t('admin.billing.view_therapist'), icon: <Icon icon={CircleUserIcon} />, disabled: true },
      ]}
    />
  );

  const clear = () => {
    setSearch('');
    setStatus('all');
    setPlan('all');
    setOrder('newest');
  };
  const filtered = search.trim() !== '' || status !== 'all' || plan !== 'all' || order !== 'newest';

  const columns: DataTableColumn<Payment>[] = [
    {
      key: 'therapist',
      primary: true,
      header: t('admin.billing.therapist'),
      render: (row) => (
        <IdentityCell
          name={<span title={row.therapist_name_title || undefined}>{row.therapist_name}</span>}
          subtitle={<Clipped title={row.therapist_email_title || row.therapist_email}><Ltr>{row.therapist_email}</Ltr></Clipped>}
          initials={row.therapist_initials}
          to={row.therapist_id ? `/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(row.therapist_id)}` : undefined}
        />
      ),
    },
    {
      key: 'invoice',
      header: t('admin.billing.invoice_2'),
      hideBelow: 'xl',
      render: (row) => {
        const number = row.invoice_number_title || row.invoice_number;
        return number && number !== '—' ? (
          <Inline>
            <Text as="span" size="label" tabular title={number}><Ltr>{row.invoice_number}</Ltr></Text>
            <IconButton size="sm" label={t('admin.ui.copy_invoice', { number })} icon={<Icon icon={CopyIcon} />} onClick={() => void copyAdminValue(number, t('admin.ui.invoice_copied'))} />
          </Inline>
        ) : '—';
      },
    },
    {
      key: 'plan',
      header: t('admin.billing.plan'),
      render: (row) => <span title={row.plan_name_title || undefined}>{row.plan_name}</span>,
    },
    {
      key: 'amount',
      header: t('admin.billing.amount'),
      numeric: true,
      align: 'end',
      render: (row) => (
        <Inline justify="end">
          <span>{amountText(row)}</span>
          {row.amount_verified === false ? <Badge tone="warning">{t('admin.billing.amount_not_verified')}</Badge> : null}
          <IconButton size="sm" label={t('admin.billing.edit_amount_for', { name: row.therapist_name_full })} icon={<Icon icon={PencilIcon} />} onClick={() => openEdit(row)} />
        </Inline>
      ),
    },
    {
      key: 'status',
      header: t('admin.billing.payment_status_2'),
      render: (row) => <PaymentStatus row={row} />,
    },
    { key: 'billing_date', header: t('admin.billing.billing_date'), render: (row) => formatDate(row.billing_date) },
    {
      key: 'actions',
      header: <span className="sr-only">{t('admin.billing.actions')}</span>,
      align: 'end',
      sticky: 'end',
      render: actionsFor,
    },
  ];
  const tableView = useTableView('Billing', columns);

  const payment = edit.target;

  return (
    <Page>
      <PageHeader actions={tableView.control} layout="admin" title={t('admin.billing.billing')} subtitle={t('admin.billing.track_therapist_payments_and_subscription_charges_across_the')} />
      <StatGrid columns="auto">
        <AdminStatCard tone="primary" icon={<Icon icon={BanknoteIcon} />} label={t('admin.billing.total_paid')} value={stats?.total_paid_formatted ?? '—'} loading={list.isPending} />
        <AdminStatCard icon={<Icon icon={CircleCheckIcon} />} label={t('admin.billing.paid_payments')} actionLabel={t('admin.billing.paid_payments')} pressed={status === 'paid'} onClick={() => setStatus(status === 'paid' ? 'all' : 'paid')} value={stats ? formatCount(stats.paid_count) : '—'} loading={list.isPending} />
        <AdminStatCard icon={<Icon icon={CircleXIcon} />} label={t('admin.billing.failed_payments')} actionLabel={t('admin.billing.failed_payments')} pressed={status === 'failed'} onClick={() => setStatus(status === 'failed' ? 'all' : 'failed')} value={stats ? formatCount(stats.failed_count) : '—'} tone={stats && stats.failed_count > 0 ? 'danger' : undefined} loading={list.isPending} />
        <AdminStatCard icon={<Icon icon={ClockIcon} />} label={t('admin.billing.outstanding')} value={stats ? formatCount(stats.outstanding_count) : '—'} tone={stats && stats.outstanding_count > 0 ? 'warning' : undefined} loading={list.isPending} />
      </StatGrid>
      {(meta?.unfiltered ?? 0) > 0 ? (
        <Text tone="muted" role="status">
          {meta?.total === meta?.unfiltered
            ? t('admin.billing.count_payments', { count: formatCount(meta?.total ?? 0) })
            : t('admin.billing.value_matching_value_2_total_unfiltered', { value: meta ? formatCount(meta.total) : '', value_2: meta ? formatCount(meta.unfiltered) : '' })}
        </Text>
      ) : null}

      <FilterBar
        search={{ value: search, onChange: setSearch, placeholder: t('admin.billing.search_therapist_name_or_email'), debounceMs: 300 }}
        filters={
          <>
            <FilterSelect
              label={t('admin.billing.payment_status')}
              value={status}
              options={[
                { value: 'all', label: t('admin.billing.all_statuses') },
                { value: 'paid', label: t('admin.billing.paid') },
                { value: 'pending', label: t('admin.billing.pending') },
                { value: 'failed', label: t('admin.billing.failed') },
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
                { value: 'newest', label: t('admin.billing.newest_first') },
                { value: 'oldest', label: t('admin.billing.oldest_first') },
              ]}
              onChange={setOrder}
            />
          </>
        }
        appearance="admin"
        activeCount={[search.trim() !== '', status !== 'all', plan !== 'all', order !== 'newest'].filter(Boolean).length}
        active={filtered}
        onClear={clear}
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
        mobile={(row) => <ListRow title={row.therapist_name_full} meta={`${amountText(row)} · ${formatDate(row.billing_date)}`} status={<PaymentStatus row={row} />} actions={actionsFor(row)} />}
        pagination={meta && rows.length > 0 ? { mode: 'cursor', currentPage: meta.current_page, perPage: meta.per_page, total: meta.total, hasPrev: meta.current_page > 1, hasMore: meta.has_more, onPrev: () => setPage((current) => Math.max(1, current - 1)), onNext: () => setPage((current) => current + 1), label: t('admin.billing.payments') } : undefined}
        empty={
          <EmptyState
            icon={BanknoteIcon}
            title={(meta?.unfiltered ?? 0) === 0 ? t('admin.billing.no_payments_yet') : t('admin.billing.no_payments_match_the_selected_filters')}
            description={(meta?.unfiltered ?? 0) === 0 ? t('admin.billing.payments_will_appear_here_once_therapists_are_billed') : t('admin.billing.try_adjusting_or_clearing_your_filters')}
          />
        }
      />

      <FormModal
        title={t('admin.billing.edit_payment_amount')}
        subtitle={t('admin.billing.correct_the_recorded_charge_this_does_not_refund_or_re_charge')}
        dialogId="edit-payment-amount"
        submitLabel={t('admin.billing.save_amount')}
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
              <Input required inputMode="decimal" pattern="^\d{1,8}(\.\d{1,2})?$" title={t('admin.billing.enter_a_non_negative_amount_with_up_to_two_decimal_places')} placeholder={t('admin.billing.amount_placeholder')} value={edit.fields.amount} onChange={(event) => edit.set({ amount: event.target.value })} />
              <Text as="span" tone="inherit">{payment?.currency || 'USD'}</Text>
            </span>
          </Field>
          <FormFieldError field="payment-edit-amount" error={edit.errors.amount ?? ''} />
          <Text>{t('admin.billing.updates_the_recorded_payment_only_not_the')}</Text>
        </div>
      </FormModal>
    </Page>
  );
}
