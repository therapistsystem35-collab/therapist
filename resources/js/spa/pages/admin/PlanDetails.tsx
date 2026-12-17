import { useListState } from '@/lib/admin/listState';
import { isAxiosError } from 'axios';
import { Text } from '@/components/common/Text';
import { Cluster } from '@/components/common/layout/layout';
import { useState } from 'react';
import { ClipboardListIcon, Icon, PlusIcon, SquarePenIcon, TagIcon, Trash2Icon } from '@/components/common/icons';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { Checkbox } from '@/components/common/Checkbox';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { Switch } from '@/components/common/Switch';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DescriptionList } from '@/components/common/DescriptionList';
import { EmptyState } from '@/components/common/EmptyState';
import { ListRow } from '@/components/common/List';
import { FilterBar } from '@/components/common/FilterBar';
import { FormSection } from '@/components/common/FormSection';
import { IdentityCell } from '@/components/common/IdentityCell';
import { QueryBoundary } from '@/components/common/QueryBoundary';
import { StatusBadge } from '@/components/common/admin/StatusBadge';
import { emptyValue, formatDateTime } from '@/lib/admin/format';
import { BackLink, EntityHeader } from '@/components/common/layout/EntityHeader';
import { Page } from '@/components/common/layout/Page';
import {
  blankPlan,
  useCreateDiscount,
  useDeletePlan,
  usePlanDetails,
  useSavePlan,
  useToggleDiscount,
  type DiscountForm,
  type DiscountRow,
  type PlanDetails as PlanDetailsType,
  type PlanEdit,
  type PlanFeatureCatalog,
  type SubscriptionRow,
} from '@/lib/api/admin/subscriptionPlans';
import type { Option } from '@/lib/api/types';
import { useFormModal, type FormModalState } from '@/lib/hooks/useFormModal';
import { PlanFormFields } from './PlanFormFields';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';
import { formatCount } from './analyticsFormat';

/** A subscription's start in the admin date format; the server's own text when it is not a date. */
const startedOn = (value: string): string => {
  const text = formatDateTime(value);
  return text === emptyValue() ? value : text;
};

const blankDiscount = (): DiscountForm => ({ discount_type: 'percentage', discount_value: '', is_active: true, expiry_date: '', has_1_month: false, has_12_month: false });

export function PlanDetailsPage() {
  const [params] = useSearchParams();
  const planId = params.get('plan_id') ?? '';
  const navigate = useNavigate();
  const [type, setType] = useListState('type', 'all');
  const [status, setStatus] = useListState('status', 'all');
  const [subscriptionPage, setSubscriptionPage] = useListState('subscriptionPage', 1);
  const [deleting, setDeleting] = useState(false);
  const [subscription, setSubscription] = useState<SubscriptionRow | null>(null);
  const [discount, setDiscount] = useState<DiscountRow | null>(null);
  const [toggle, setToggle] = useState<DiscountRow | null>(null);

  const [pagePlanId, setPagePlanId] = useState(planId);
  if (planId !== pagePlanId) {
    setPagePlanId(planId);
    setSubscriptionPage(1);
  }

  const details = usePlanDetails(planId, { type, status, subscriptionsPage: subscriptionPage });
  const plan = details.data;
  usePageMeta({
    title: plan?.name || t('admin.plan_details.plan_details'),
    breadcrumbs: [{ url: '/admin-dashboard/subscription-plans', label: t('admin.plan_details.subscription_plans') }, { url: null, label: plan?.name || t('admin.plan_details.plan_details') }],
  });
  // The edit goes to the plan's own (encrypted) id, which the page may have been opened without (`?plan_id=3`).
  const edit = useFormModal(useSavePlan(), { empty: () => blankPlan(), variables: (fields) => ({ ...fields, id: plan?.id ?? planId }) });
  const adding = useFormModal(useCreateDiscount(planId), { empty: blankDiscount, variables: (fields) => fields });
  const remove = useDeletePlan(planId);
  const setActive = useToggleDiscount(planId);

  const blocked = toggle !== null && !toggle.is_active && (toggle.is_expired || (plan?.meta.has_active_discount ?? false));
  const blockReason = toggle?.is_expired
    ? t('admin.plan_details.block_expired')
    : t('admin.plan_details.block_active_exists');

  const notFound = planId === '' || (details.isError && !details.isLoading && isAxiosError(details.error) && details.error.response?.status === 404);
  if (notFound) {
    return <Page><BackLink to="/admin-dashboard/subscription-plans" label={t('admin.plan_details.back_to_plans')} /><EmptyState icon={TagIcon} title={t('admin.plan_details.plan_not_found')} description={t('admin.plan_details.open_a_plan_from_subscription_plans')} /></Page>;
  }
  const subscriptionColumns: DataTableColumn<SubscriptionRow>[] = [
    {
      key: 'therapist',
      header: t('admin.plan_details.therapist'),
      primary: true,
      wrap: true,
      render: (row) => <IdentityCell name={row.therapist_name} subtitle={row.therapist_email} />,
    },
    { key: 'total_price', header: t('admin.plan_details.total_price'), numeric: true },
    { key: 'created_at', header: t('admin.plan_details.started'), render: (row) => startedOn(row.created_at) },
    {
      key: 'actions',
      header: <span className="sr-only">{t('admin.plan_details.details')}</span>,
      align: 'end',
      sticky: 'end',
      render: (row) => (
        <Button type="button" variant="secondary" size="md" aria-label={`${t('admin.plan_details.view_full_subscription_details')}: ${row.therapist_name}`} onClick={() => setSubscription(row)}>{t('admin.plan_details.view')}</Button>
      ),
    },
  ];

  const discountColumns: DataTableColumn<DiscountRow>[] = [
    { key: 'type_label', header: t('admin.plan_details.type') },
    { key: 'value', header: t('admin.plan_details.value') },
    {
      key: 'status',
      header: t('admin.plan_details.status'),
      render: (row) => <Switch checked={row.is_active} onChange={() => setToggle(row)} label={row.is_active ? t('admin.plan_details.on') : t('admin.plan_details.off')} />,
    },
    { key: 'expiry_date', header: t('admin.plan_details.expiry') },
    {
      key: 'actions',
      header: <span className="sr-only">{t('admin.plan_details.details')}</span>,
      align: 'end',
      sticky: 'end',
      render: (row) => (
        <Button type="button" variant="secondary" size="md" aria-label={`${t('admin.plan_details.view_full_discount_details')}: ${row.type_label} ${row.value}`} onClick={() => setDiscount(row)}>{t('admin.plan_details.view')}</Button>
      ),
    },
  ];

  return (
    <Page>
      <QueryBoundary query={details} variant="detail">
        {(plan) => (
          <div className="flex flex-col gap-3">
            <EntityHeader
              layout="identity"
              back={{ to: '/admin-dashboard/subscription-plans', label: t('admin.plan_details.back_to_plans') }}
              title={plan.name}
              meta={t('admin.plan_details.review_limits_pricing_subscriptions_and_discounts_for_this')}
              badges={<StatusBadge status={plan.is_active ? 'active' : 'inactive'} label={plan.is_active ? t('admin.plan_details.active') : t('admin.plan_details.inactive')} />}
              actions={(
                <Cluster wide label={t('admin.plan_details.plan_actions')}>
                  <Button variant="secondary" type="button" touch icon={<Icon icon={SquarePenIcon} />} onClick={() => edit.openWith(plan.edit)}>{t('admin.plan_details.edit')}</Button>
                  <span className="flex flex-col items-start gap-1">
                    <Button variant="danger-outline" type="button" touch icon={<Icon icon={Trash2Icon} />} disabled={!plan.can_delete} title={plan.can_delete ? t('admin.plan_details.delete_this_subscription_plan') : t('admin.plan_details.remove_or_reassign_all_subscriptions_before_deleting_this')} onClick={() => plan.can_delete && setDeleting(true)}>{t('admin.plan_details.delete')}</Button>
                    {plan.can_delete ? null : <Text as="span" size="caption" tone="muted">{t('admin.plan_details.delete_blocked_reason')}</Text>}
                  </span>
                </Cluster>
              )}
            />

            <Card title={t('admin.plan_details.general_information')}>
              <DescriptionList
                columns={2}
                wrap
                items={[
                  { label: t('admin.plan_details.plan_name'), value: plan.name },
                  { label: t('admin.plan_details.price'), value: plan.price_label },
                  { label: t('admin.plan_details.max_patients'), value: formatCount(plan.max_patients) },
                  { label: t('admin.plan_details.storage_limit'), value: plan.storage_label },
                  { label: t('admin.plan_details.billing_periods'), value: plan.billing_periods },
                  ...(plan.desc !== '' ? [{ label: t('admin.plan_details.description'), value: plan.desc }] : []),
                ]}
              />
            </Card>

            <Card title={t('admin.plan_details.subscriptions')}>
              <DataTable
                appearance="admin"
                columns={subscriptionColumns}
                rows={plan.subscriptions}
                rowKey={(row, index) => `${row.therapist_email}-${index}`}
                refetching={details.isFetching}
                mobile={(row) => <ListRow title={row.therapist_name} meta={`${row.therapist_email} · ${t('admin.plan_details.total_started', { total: row.total_price, date: startedOn(row.created_at) })}`} actions={<Button type="button" variant="secondary" size="md" touch aria-label={`${t('admin.plan_details.view_full_subscription_details')}: ${row.therapist_name}`} onClick={() => setSubscription(row)}>{t('admin.plan_details.view')}</Button>} />}
                pagination={plan.subscriptions.length > 0 ? { mode: 'cursor', currentPage: plan.meta.subscriptions.current_page, perPage: plan.meta.subscriptions.per_page, total: plan.meta.subscriptions.total, hasPrev: plan.meta.subscriptions.current_page > 1, hasMore: plan.meta.subscriptions.has_more, onPrev: () => setSubscriptionPage((current) => Math.max(1, current - 1)), onNext: () => setSubscriptionPage((current) => current + 1), label: t('admin.plan_details.subscriptions_2') } : undefined}
                empty={<EmptyState icon={ClipboardListIcon} size="compact" title={t('admin.plan_details.no_subscriptions_yet')} description={t('admin.plan_details.no_subscriptions_use_this_plan_yet')} />}
              />
            </Card>

            <Card
              title={t('admin.plan_details.discounts')}
              headerActions={
                <Button variant="primary" type="button" touch icon={<Icon icon={PlusIcon} />} disabled={plan.meta.has_active_discount} title={plan.meta.has_active_discount ? t('admin.plan_details.this_plan_already_has_an_active_discount_deactivate') : undefined} onClick={() => adding.openWith()}>{t('admin.plan_details.add_discount')}</Button>
              }
            >
              <div className="flex flex-col gap-3">
                {plan.meta.has_active_discount ? <Text>{t('admin.plan_details.this_plan_already_has_an_active_discount')}</Text> : null}
                <FilterBar
                  appearance="admin"
                  activeCount={(type !== 'all' ? 1 : 0) + (status !== 'all' ? 1 : 0)}
                  filters={
                    <>
                      <FilterSelect
                        label={t('admin.plan_details.type')}
                        value={type}
                        options={[{ value: 'all', label: t('admin.plan_details.all_types') }, ...plan.meta.discount_types]}
                        onChange={setType}
                      />
                      <FilterSelect
                        label={t('admin.plan_details.status')}
                        value={status}
                        options={[
                          { value: 'all', label: t('admin.plan_details.all') },
                          { value: 'active', label: t('admin.plan_details.active') },
                          { value: 'inactive', label: t('admin.plan_details.inactive') },
                        ]}
                        onChange={setStatus}
                      />
                    </>
                  }
                  active={type !== 'all' || status !== 'all'}
                  onClear={() => { setType('all'); setStatus('all'); }}
                  busy={details.isFetching}
                />
                <DataTable
                  appearance="admin"
                  columns={discountColumns}
                  rows={plan.discounts}
                  rowKey={(row) => row.id}
                  refetching={details.isFetching}
                  mobile={(row) => <ListRow title={`${row.type_label} · ${row.value}`} meta={`${row.status_label} · ${row.expiry_date}`} />}
                  empty={<EmptyState icon={TagIcon} size="compact" title={plan.meta.discount_total === 0 ? t('admin.plan_details.no_discounts_yet') : t('admin.plan_details.no_discounts_match_the_current_filters')} description={plan.meta.discount_total === 0 ? t('admin.plan_details.no_discounts_created_for_this_plan_yet') : t('admin.plan_details.try_adjusting_or_clearing_your_filters')} />}
                />
              </div>
            </Card>
          </div>
        )}
      </QueryBoundary>

      <EditPlanModal form={edit} catalog={plan?.meta.feature_catalog} />
      <DiscountModal form={adding} types={plan?.meta.discount_types ?? []} constraints={plan?.meta.discount_constraints} priceLabel={plan?.price_label ?? ''} />
      <ViewModal
        title={t('admin.plan_details.subscription_details')}
        subtitle={t('admin.plan_details.subscription_details_subtitle')}
        dialogId="subscription-view"
        open={subscription !== null}
        onClose={() => setSubscription(null)}
        rows={subscription ? [
          [t('admin.plan_details.therapist'), subscription.therapist_name],
          [t('admin.plan_details.email'), subscription.therapist_email],
          [t('admin.plan_details.plan'), subscription.plan_name],
          [t('admin.plan_details.total_price'), subscription.total_price],
          [t('admin.plan_details.discount'), subscription.discount],
          [t('admin.plan_details.created'), subscription.created_at],
          [t('admin.plan_details.cancelled_at'), subscription.cancelled_at],
        ] : []}
        notes={subscription?.notes}
      />
      <ViewModal
        title={t('admin.plan_details.discount_details')}
        subtitle={t('admin.plan_details.discount_details_subtitle')}
        dialogId="discount-view"
        open={discount !== null}
        onClose={() => setDiscount(null)}
        rows={discount ? [
          [t('admin.plan_details.type'), discount.type_label],
          [t('admin.plan_details.value'), discount.value],
          [t('admin.plan_details.status'), discount.status_label],
          [t('admin.plan_details.expiry_date'), discount.expiry_date],
          [t('admin.plan_details.billing_periods'), discount.billing_periods],
          [t('admin.plan_details.created'), discount.created_at],
        ] : []}
      />
      <ConfirmModal title={t('admin.plan_details.delete_subscription_plan')} subtitle={plan ? t('admin.plan_details.remove_name_permanently', { name: plan.name }) : ''} dialogId="delete-subscription-plan" open={deleting} locked={remove.isPending} onClose={() => setDeleting(false)} onConfirm={() => remove.mutate(undefined, { onSuccess: () => void navigate('/admin-dashboard/subscription-plans') })} confirmLabel={t('admin.plan_details.delete_plan')} busy={remove.isPending} busyLabel={t('admin.plan_details.deleting')} confirmDisabled={remove.isPending} variant="danger">
        <Text>{t('admin.plan_details.are_you_sure_you_want_to_delete')}<strong>{plan?.name}</strong>?</Text>
        <Text>{t('admin.plan_details.you_can_only_delete_a_plan_when_no_therapist')}</Text>
      </ConfirmModal>
      <ConfirmModal title={t('admin.plan_details.update_discount_status')} subtitle={t('admin.plan_details.confirm_before_changing_this_discount_s_availability')} dialogId="toggle-discount-status" open={toggle !== null} locked={setActive.isPending} onClose={() => setToggle(null)} onConfirm={() => toggle && !blocked && setActive.mutate(toggle, { onSuccess: () => setToggle(null) })} confirmLabel={toggle?.is_active ? t('admin.plan_details.deactivate') : t('admin.plan_details.activate')} cancelLabel={blocked ? t('admin.plan_details.close') : undefined} busy={setActive.isPending} busyLabel={t('admin.plan_details.saving')} confirmDisabled={setActive.isPending || blocked}>
        <Text>{blocked ? t('admin.plan_details.this_discount_cannot_be_activated') : toggle?.is_active ? t('admin.plan_details.deactivate_the_discount') : t('admin.plan_details.activate_the_discount')} <strong>{toggle?.type_label} · {toggle?.value}</strong>{blocked ? '.' : '?'}</Text>
        <Text>{blocked ? blockReason : toggle?.is_active ? t('admin.plan_details.subscribers_will_no_longer_be_able_to_use') : t('admin.plan_details.it_will_become_available_to_subscribers_immediately')}</Text>
      </ConfirmModal>
    </Page>
  );
}

function EditPlanModal({ form, catalog }: { form: FormModalState<PlanEdit, never>; catalog: PlanFeatureCatalog | undefined }) {
  return (
    <FormModal title={t('admin.plan_details.edit_plan')} subtitle={t('admin.plan_details.edit_plan_subtitle')} dialogId="edit-tier-details" busyLabel={t('admin.plan_details.saving')} submitLabel={t('admin.plan_details.save_changes')} {...form.modal}>
      {catalog ? <PlanFormFields prefix="pd" fields={form.fields} errors={form.errors} set={form.set} catalog={catalog} /> : null}
    </FormModal>
  );
}

function DiscountModal({ form, types, constraints, priceLabel }: { form: FormModalState<DiscountForm, never>; types: Option[]; constraints: PlanDetailsType['meta']['discount_constraints'] | undefined; priceLabel: string }) {
  const { fields, errors, set } = form;
  const percentage = fields.discount_type === 'percentage';
  const onOff = (value: boolean) => (value ? t('admin.plan_details.on') : t('admin.plan_details.off'));
  const hint = constraints
    ? percentage
      ? t('admin.plan_details.percentage_hint', { min: constraints.value_min, max: constraints.percentage_max })
      : t('admin.plan_details.fixed_hint', { min: constraints.value_min, max: priceLabel })
    : undefined;

  return (
    <FormModal title={t('admin.plan_details.add_discount')} subtitle={t('admin.plan_details.add_discount_subtitle')} dialogId="add-discount" busyLabel={t('admin.plan_details.creating')} submitLabel={t('admin.plan_details.create_discount')} {...form.modal}>
      <FormSection title={t('admin.plan_details.discount_details_section')} columns={2}>
        <Field id="pd-discount-type" label={t('admin.plan_details.discount_type')} required error={errors.discount_type}>
          <Select id="pd-discount-type" required value={fields.discount_type} onChange={(event) => set({ discount_type: event.target.value })}>
            {types.map((item) => <option key={item.value} value={item.value}>{item.label}</option>)}
          </Select>
        </Field>
        <Field id="pd-discount-value" label={t('admin.plan_details.discount_value')} required hint={hint} error={errors.discount_value}>
          <Input id="pd-discount-value" required type="number" step="0.01" min={constraints?.value_min} max={percentage ? constraints?.percentage_max : constraints?.fixed_max} placeholder={percentage ? t('admin.plan_details.discount_value_placeholder') : t('admin.plan_details.discount_value_placeholder_fixed')} value={fields.discount_value} onChange={(event) => set({ discount_value: event.target.value })} />
        </Field>
        <Field id="pd-discount-expiry" full label={t('admin.plan_details.expiry_date')} hint={t('admin.plan_details.expiry_hint')} error={errors.expiry_date}>
          <DatePicker id="pd-discount-expiry" value={fields.expiry_date} onChange={(value) => set({ expiry_date: value })} />
        </Field>
      </FormSection>
      <FormSection title={t('admin.plan_details.billing_periods')} description={t('admin.plan_details.billing_periods_hint')} columns={2}>
        <Field id="pd-discount-has_1_month" label={t('admin.plan_details.n1_month')} error={errors.has_1_month}>
          <Switch id="pd-discount-has_1_month" checked={fields.has_1_month} onChange={(checked) => set({ has_1_month: checked })} label={onOff(fields.has_1_month)} />
        </Field>
        <Field id="pd-discount-has_12_month" label={t('admin.plan_details.n12_months')} error={errors.has_12_month}>
          <Switch id="pd-discount-has_12_month" checked={fields.has_12_month} onChange={(checked) => set({ has_12_month: checked })} label={onOff(fields.has_12_month)} />
        </Field>
      </FormSection>
      <FormSection title={t('admin.plan_details.status')}>
        <Checkbox checked={fields.is_active} label={t('admin.plan_details.discount_active_label')} onCheckedChange={(checked) => set({ is_active: checked })} />
        {errors.is_active ? <Text>{errors.is_active}</Text> : null}
      </FormSection>
    </FormModal>
  );
}

function ViewModal({ title, subtitle, dialogId, open, onClose, rows, notes }: { title: string; subtitle: string; dialogId: string; open: boolean; onClose: () => void; rows: Array<[string, string]>; notes?: string }) {
  return (
    <FormModal title={title} subtitle={subtitle} dialogId={dialogId} open={open} onClose={onClose} cancelLabel={t('admin.plan_details.close')}>
      <div className="flex flex-col gap-3">
        <DescriptionList items={rows.map(([label, value]) => ({ label, value }))} columns={2} />
        {notes !== undefined ? (
          <div className="flex flex-col gap-1">
            <Text as="span" tone="inherit">{t('admin.plan_details.notes')}</Text>
            <Text>{notes}</Text>
          </div>
        ) : null}
      </div>
    </FormModal>
  );
}
