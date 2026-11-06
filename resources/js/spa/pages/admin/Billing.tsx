import { ErrorState } from '@/components/common/ErrorState';
import { Button } from '@/components/common/Button';
import { useEffect, useState } from 'react';
import { BanknoteIcon, Icon, PencilIcon } from '@/components/common/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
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
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import type { PageMeta } from '../../lib/api/types';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { t } from '@/lib/i18n/t';

type Payment = {
  id: string;
  therapist_id: string | null;
  therapist_name: string;
  therapist_name_title: string;
  therapist_name_full: string;
  therapist_email: string;
  therapist_email_title: string;
  therapist_initials: string;
  plan_name: string;
  plan_name_title: string;
  plan_name_full: string;
  amount: string;
  amount_raw: string;
  currency: string;
  status_label: string;
  status_variant: string;
  billing_date: string;
  invoice_number: string;
  invoice_number_title: string;
};
type Payload = {
  data: Payment[];
  stats: { total_paid_formatted: string; paid_count: number; failed_count: number; outstanding_count: number };
  meta: PageMeta & { unfiltered: number };
  plans: Array<{ id: string; name: string }>;
};

function badgeTone(variant: string): BadgeTone {
  if (variant === 'success') return 'success';
  if (variant === 'warning') return 'warning';
  if (variant === 'gray') return 'neutral';
  return 'danger';
}

export function BillingPage() {
  usePageMeta({ title: t('admin.billing.billing'), breadcrumbs: [{ url: null, label: t('admin.billing.billing') }] });
  const queryClient = useQueryClient();
  const [search, setSearch] = useState('');
  const [debounced, setDebounced] = useState('');
  const [status, setStatus] = useState('all');
  const [plan, setPlan] = useState('all');
  const [order, setOrder] = useState('newest');
  const [page, setPage] = useState(1);
  const [editing, setEditing] = useState<Payment | null>(null);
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

  const list = useQuery({
    queryKey: queryKeys.admin.billing({ search: debounced, status, plan, order, page }),
    queryFn: async () => (await api.get<Payload>('/admin/billing', { params: { search: debounced, status, plan, order, page } })).data,
  });
  const rows = list.data?.data ?? [];
  const stats = list.data?.stats;
  const meta = list.data?.meta;
  const refresh = () => void queryClient.invalidateQueries({ queryKey: ['admin', 'billing'] });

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
        <Button type="button" variant="secondary" size="sm" icon={<Icon icon={PencilIcon} />} aria-label={t('admin.billing.edit_amount_for_therapist_name_full', { therapist_name_full: row.therapist_name_full })} onClick={() => setEditing(row)}>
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
          <Button type="button" variant="secondary" size="sm" onClick={() => setEditing(row)}>{t('admin.billing.edit_amount')}</Button>
          {row.therapist_id ? (
            <PanelLink to={`/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(row.therapist_id)}`}>{t('admin.billing.view_therapist')}</PanelLink>
          ) : (
            <span>{t('admin.billing.view_therapist')}</span>
          )}
        </span>
      ),
    },
  ];

  return (
    <Page>
      <PageHeader title={t('admin.billing.billing')} subtitle={t('admin.billing.track_therapist_payments_and_subscription_charges_across_the')} />
      <StatGrid>
        <StatCard label={t('admin.billing.total_paid')} value={stats?.total_paid_formatted ?? '—'} icon={<Icon icon={BanknoteIcon} size="md" />} />
        <StatCard label={t('admin.billing.paid_payments')} value={stats ? stats.paid_count.toLocaleString() : '—'} tone="success" />
        <StatCard label={t('admin.billing.failed_payments')} value={stats ? stats.failed_count.toLocaleString() : '—'} tone="danger" />
        <StatCard label={t('admin.billing.outstanding')} value={stats ? stats.outstanding_count.toLocaleString() : '—'} tone="warning" />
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

      <AmountModal
        payment={editing}
        onClose={() => setEditing(null)}
        onSaved={() => {
          setEditing(null);
          refresh();
        }}
      />
    </Page>
  );
}

function AmountModal({ payment, onClose, onSaved }: { payment: Payment | null; onClose: () => void; onSaved: () => void }) {
  const [amount, setAmount] = useState('');
  const [error, setError] = useState('');
  const [shownPayment, setShownPayment] = useState<Payment | null>(null);
  if (payment !== shownPayment) {
    setShownPayment(payment);
    if (payment) {
      setAmount(payment.amount_raw);
      setError('');
    }
  }
  const save = useMutation({
    mutationFn: async () => api.put(`/admin/billing/payments/${encodeURIComponent(payment!.id)}`, { amount }),
    onSuccess: () => {
      toast({ title: t('admin.billing.payment_amount_updated'), status: 'success' });
      onSaved();
    },
    onError: (reason) => {
      const text = messageOf(reason);
      setError(text);
      toast({ title: t('admin.billing.please_fix_the_highlighted_fields'), body: text, status: 'danger' });
    },
  });
  return (
    <FormModal
      title={t('admin.billing.edit_amount')}
      dialogId="edit-payment-amount"
      open={payment !== null}
      locked={save.isPending}
      busy={save.isPending}
      submitLabel={t('admin.billing.save_changes')}
      busyLabel={t('admin.billing.saving')}
      onSubmit={() => save.mutate()}
      onClose={onClose}
      size="narrow"
    >
      <div className="flex flex-col gap-3">
        <DescriptionList
          items={[
            { label: t('admin.billing.therapist'), value: payment?.therapist_name_full || '—' },
            { label: t('admin.billing.plan'), value: payment?.plan_name_full || '—' },
            { label: t('admin.billing.invoice_2'), value: payment?.invoice_number || '—' },
          ]}
        />
        <Field id="payment-edit-amount" label={t('admin.billing.amount')} required error={error || null}>
          <span className="flex items-center gap-2">
            <span aria-hidden="true">$</span>
            <Input required inputMode="decimal" value={amount} onChange={(event) => setAmount(event.target.value)} />
            <span>{payment?.currency || 'USD'}</span>
          </span>
        </Field>
        <FormFieldError field="payment-edit-amount" error={error} />
        <p>{t('admin.billing.updates_the_recorded_payment_only_not_the')}</p>
      </div>
    </FormModal>
  );
}

function messageOf(error: unknown): string {
  if (!isAxiosError(error)) return '';
  const bag = error.response?.data?.errors;
  if (bag && typeof bag === 'object') {
    const first = Object.values(bag as Record<string, string[]>)[0]?.[0];
    if (typeof first === 'string') return first;
  }
  return String(error.response?.data?.message ?? '');
}
