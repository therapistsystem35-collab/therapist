import { isAxiosError } from 'axios';
import { useState } from 'react';
import { ClipboardListIcon, EyeIcon, Icon, PlusIcon, SquarePenIcon, TagIcon, Trash2Icon } from '@/components/common/icons';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { Checkbox } from '@/components/common/Checkbox';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { Switch } from '@/components/common/Switch';
import { Textarea } from '@/components/common/Textarea';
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
import { RowActions } from '@/components/common/RowActions';
import { Badge } from '@/components/common/Badge';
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
  type PlanEdit,
  type SubscriptionRow,
} from '@/lib/api/admin/subscriptionPlans';
import type { Option } from '@/lib/api/types';
import { useFormModal, type FormModalState } from '@/lib/hooks/useFormModal';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';

const blankDiscount = (): DiscountForm => ({ discount_type: 'percentage', discount_value: '', is_active: true, expiry_date: '', has_1_month: true, has_12_month: false });

export function PlanDetailsPage() {
  const [params] = useSearchParams();
  const planId = params.get('plan_id') ?? '';
  const navigate = useNavigate();
  const [type, setType] = useState('all');
  const [status, setStatus] = useState('all');
  const [subscriptionPage, setSubscriptionPage] = useState(1);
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
  const edit = useFormModal(useSavePlan(), { empty: blankPlan, variables: (fields) => ({ ...fields, id: planId }) });
  const adding = useFormModal(useCreateDiscount(planId), { empty: blankDiscount, variables: (fields) => fields });
  const remove = useDeletePlan(planId);
  const setActive = useToggleDiscount(planId);

  const blocked = toggle !== null && !toggle.is_active && (toggle.is_expired || (plan?.meta.has_active_discount ?? false));
  const blockReason = toggle?.is_expired
    ? 'This discount has expired. Update its expiry date before activating it.'
    : 'Another discount is already active for this plan. Deactivate it first.';

  const notFound = planId === '' || (details.isError && !details.isLoading && isAxiosError(details.error) && details.error.response?.status === 404);
  if (notFound) {
    return <Page><BackLink to="/admin-dashboard/subscription-plans" label={t('admin.plan_details.back_to_plans')} /><EmptyState icon={TagIcon} title={t('admin.plan_details.plan_not_found')} description={t('admin.plan_details.open_a_plan_from_subscription_plans')} /></Page>;
  }
  const subscriptionColumns: DataTableColumn<SubscriptionRow>[] = [
    {
      key: 'therapist',
      header: t('admin.plan_details.therapist'),
      render: (row) => <IdentityCell name={row.therapist_name} subtitle={row.therapist_email} />,
    },
    { key: 'total_price', header: t('admin.plan_details.total_price') },
    { key: 'created_at', header: t('admin.plan_details.created') },
    {
      key: 'actions',
      header: <span className="sr-only">{t('admin.plan_details.details')}</span>,
      align: 'end',
      render: (row) => (
        <RowActions label={row.therapist_name} primary={{ label: t('admin.plan_details.view_full_subscription_details'), icon: <Icon icon={EyeIcon} />, onSelect: () => setSubscription(row) }} />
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
      render: (row) => (
        <RowActions label={`${row.type_label} ${row.value}`} primary={{ label: t('admin.plan_details.view_full_discount_details'), icon: <Icon icon={EyeIcon} />, onSelect: () => setDiscount(row) }} />
      ),
    },
  ];

  return (
    <Page>
      <QueryBoundary query={details} variant="detail">
        {(plan) => (
          <div className="flex flex-col gap-6">
            <EntityHeader
              back={{ to: '/admin-dashboard/subscription-plans', label: t('admin.plan_details.back_to_plans') }}
              title={plan.name}
              meta={t('admin.plan_details.review_limits_pricing_subscriptions_and_discounts_for_this')}
              badges={<Badge tone={plan.is_active ? 'success' : 'neutral'}>{plan.is_active ? t('admin.plan_details.active') : t('admin.plan_details.inactive')}</Badge>}
              actions={(
                <span className="flex flex-wrap items-center gap-2" aria-label={t('admin.plan_details.plan_actions')}>
                  <Button variant="secondary" type="button" icon={<Icon icon={SquarePenIcon} />} onClick={() => edit.openWith(plan.edit)}>{t('admin.plan_details.edit')}</Button>
                  <Button variant="secondary" type="button" icon={<Icon icon={Trash2Icon} />} disabled={!plan.can_delete} title={plan.can_delete ? t('admin.plan_details.delete_this_subscription_plan') : t('admin.plan_details.remove_or_reassign_all_subscriptions_before_deleting_this')} onClick={() => plan.can_delete && setDeleting(true)}>{t('admin.plan_details.delete')}</Button>
                </span>
              )}
            />

            <Card title={t('admin.plan_details.general_information')}>
              <DescriptionList
                columns={2}
                items={[
                  { label: t('admin.plan_details.plan_name'), value: plan.name },
                  { label: t('admin.plan_details.price'), value: plan.price_label },
                  { label: t('admin.plan_details.status'), value: plan.is_active ? 'Active' : 'Inactive' },
                  { label: t('admin.plan_details.max_patients'), value: plan.max_patients.toLocaleString() },
                  { label: t('admin.plan_details.storage_limit'), value: plan.storage_label },
                  { label: t('admin.plan_details.billing_periods'), value: plan.billing_periods },
                  ...(plan.desc !== '' ? [{ label: t('admin.plan_details.description'), value: plan.desc }] : []),
                ]}
              />
            </Card>

            <Card title={t('admin.plan_details.subscriptions')}>
              <DataTable
                columns={subscriptionColumns}
                rows={plan.subscriptions}
                rowKey={(row, index) => `${row.therapist_email}-${index}`}
                refetching={details.isFetching}
                mobile={(row) => <ListRow title={row.therapist_name} meta={`${row.total_price} · ${row.created_at}`} />}
                pagination={plan.subscriptions.length > 0 ? { mode: 'cursor', currentPage: plan.meta.subscriptions.current_page, perPage: plan.meta.subscriptions.per_page, total: plan.meta.subscriptions.total, hasPrev: plan.meta.subscriptions.current_page > 1, hasMore: plan.meta.subscriptions.has_more, onPrev: () => setSubscriptionPage((current) => Math.max(1, current - 1)), onNext: () => setSubscriptionPage((current) => current + 1), label: t('admin.plan_details.subscriptions_2') } : undefined}
                empty={<EmptyState icon={ClipboardListIcon} size="compact" title={t('admin.plan_details.no_subscriptions_yet')} description={t('admin.plan_details.no_subscriptions_use_this_plan_yet')} />}
              />
            </Card>

            <Card
              title={t('admin.plan_details.discounts')}
              headerActions={
                <Button variant="primary" type="button" icon={<Icon icon={PlusIcon} />} disabled={plan.meta.has_active_discount} title={plan.meta.has_active_discount ? t('admin.plan_details.this_plan_already_has_an_active_discount_deactivate') : undefined} onClick={() => adding.openWith()}>{t('admin.plan_details.add_discount')}</Button>
              }
            >
              <div className="flex flex-col gap-3">
                {plan.meta.has_active_discount ? <p>{t('admin.plan_details.this_plan_already_has_an_active_discount')}</p> : null}
                <FilterBar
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

      <EditPlanModal form={edit} />
      <DiscountModal form={adding} types={plan?.meta.discount_types ?? []} />
      <ViewModal title={t('admin.plan_details.subscription')} open={subscription !== null} onClose={() => setSubscription(null)} rows={subscription ? [['Therapist', subscription.therapist_name], ['Email', subscription.therapist_email], ['Plan', subscription.plan_name], ['Total price', subscription.total_price], ['Discount', subscription.discount], ['Created', subscription.created_at], ['Cancelled at', subscription.cancelled_at]] : []} notes={subscription?.notes} />
      <ViewModal title={t('admin.plan_details.discount')} open={discount !== null} onClose={() => setDiscount(null)} rows={discount ? [['Type', discount.type_label], ['Value', discount.value], ['Status', discount.status_label], ['Expiry date', discount.expiry_date], ['Billing periods', discount.billing_periods], ['Created', discount.created_at]] : []} />
      <ConfirmModal title={t('admin.plan_details.delete_subscription_plan')} subtitle={plan ? t('admin.plan_details.remove_name_permanently', { name: plan.name }) : ''} dialogId="delete-subscription-plan" open={deleting} locked={remove.isPending} onClose={() => setDeleting(false)} onConfirm={() => remove.mutate(undefined, { onSuccess: () => void navigate('/admin-dashboard/subscription-plans') })} confirmLabel={t('admin.plan_details.delete_plan')} busy={remove.isPending} busyLabel={t('admin.plan_details.deleting')} confirmDisabled={remove.isPending} variant="danger">
        <p>{t('admin.plan_details.are_you_sure_you_want_to_delete')}<strong>{plan?.name}</strong>?</p>
        <p>{t('admin.plan_details.you_can_only_delete_a_plan_when_no_therapist')}</p>
      </ConfirmModal>
      <ConfirmModal title={t('admin.plan_details.update_discount_status')} subtitle={t('admin.plan_details.confirm_before_changing_this_discount_s_availability')} dialogId="toggle-discount-status" open={toggle !== null} locked={setActive.isPending} onClose={() => setToggle(null)} onConfirm={() => toggle && !blocked && setActive.mutate(toggle, { onSuccess: () => setToggle(null) })} confirmDisabled={setActive.isPending || blocked}>
        <p>{blocked ? t('admin.plan_details.this_discount_cannot_be_activated') : toggle?.is_active ? t('admin.plan_details.deactivate_the_discount') : t('admin.plan_details.activate_the_discount')} <strong>{toggle?.type_label} · {toggle?.value}</strong>.</p>
        <p>{blocked ? blockReason : toggle?.is_active ? t('admin.plan_details.subscribers_will_no_longer_be_able_to_use') : t('admin.plan_details.it_will_become_available_to_subscribers_immediately')}</p>
      </ConfirmModal>
    </Page>
  );
}

function EditPlanModal({ form }: { form: FormModalState<PlanEdit, never> }) {
  const { fields, errors, set } = form;
  return (
    <FormModal title={t('admin.plan_details.edit_plan')} dialogId="edit-tier-details" busyLabel={t('admin.plan_details.saving')} submitLabel={t('admin.plan_details.save_changes')} {...form.modal}>
      <FormSection title={t('admin.plan_details.plan_section')} columns={2}>
        <Field id="pd-name" label={t('admin.plan_details.plan_name')} required error={errors.name}><Input id="pd-name" required placeholder={t('admin.plan_details.plan_name_placeholder')} value={fields.name} onChange={(event) => set({ name: event.target.value })} /></Field>
        <Field id="pd-price" label={t('admin.plan_details.price')} required error={errors.price}><Input id="pd-price" required inputMode="decimal" placeholder={t('admin.plan_details.price_placeholder')} value={fields.price} onChange={(event) => set({ price: event.target.value })} /></Field>
      </FormSection>
      <FormSection title={t('admin.plan_details.limits_section')} columns={2}>
        <Field id="pd-patients" label={t('admin.plan_details.max_patients')}><Input id="pd-patients" type="number" min={0} placeholder={t('admin.plan_details.max_patients_placeholder')} value={fields.max_patients} onChange={(event) => set({ max_patients: Number(event.target.value) })} /></Field>
        <Field id="pd-storage" label={t('admin.plan_details.max_storage_gb')}><Input id="pd-storage" type="number" min={0} placeholder={t('admin.plan_details.max_storage_placeholder')} value={fields.max_storage_gb} onChange={(event) => set({ max_storage_gb: Number(event.target.value) })} /></Field>
      </FormSection>
      <FormSection title={t('admin.plan_details.billing_periods')} columns={2}>
        <Field id="pd-desc" full label={t('admin.plan_details.description')}><Textarea id="pd-desc" rows={3} placeholder={t('admin.plan_details.description_placeholder')} value={fields.desc} onChange={(event) => set({ desc: event.target.value })} /></Field>
        <Checkbox checked={fields.is_active} onCheckedChange={(checked) => set({ is_active: checked })} label={t('admin.plan_details.active')} />
        <Checkbox checked={fields.has_1_month} onCheckedChange={(checked) => set({ has_1_month: checked })} label={t('admin.plan_details.n1_month')} />
        <Checkbox checked={fields.has_12_month} onCheckedChange={(checked) => set({ has_12_month: checked })} label={t('admin.plan_details.n12_months')} />
        {errors.has_12_month ? <p>{errors.has_12_month}</p> : null}
      </FormSection>
    </FormModal>
  );
}

function DiscountModal({ form, types }: { form: FormModalState<DiscountForm, never>; types: Option[] }) {
  const { fields, errors, set } = form;
  return (
    <FormModal title={t('admin.plan_details.add_discount')} dialogId="add-discount" busyLabel={t('admin.plan_details.adding')} submitLabel={t('admin.plan_details.add_discount')} {...form.modal}>
      <FormSection title={t('admin.plan_details.discounts')} columns={2}>
        <Field id="pd-discount-type" label={t('admin.plan_details.type')} required>
          <Select id="pd-discount-type" required value={fields.discount_type} onChange={(event) => set({ discount_type: event.target.value })}>
            {types.map((item) => <option key={item.value} value={item.value}>{item.label}</option>)}
          </Select>
        </Field>
        <Field id="pd-discount-value" label={t('admin.plan_details.value')} required error={errors.discount_value}>
          <Input id="pd-discount-value" required inputMode="decimal" placeholder={t('admin.plan_details.discount_value_placeholder')} value={fields.discount_value} onChange={(event) => set({ discount_value: event.target.value })} />
        </Field>
        <Field id="pd-discount-expiry" label={t('admin.plan_details.expiry_date')} error={errors.expiry_date}>
          <DatePicker id="pd-discount-expiry" value={fields.expiry_date} onChange={(value) => set({ expiry_date: value })} />
        </Field>
        <Checkbox checked={fields.has_1_month} onCheckedChange={(checked) => set({ has_1_month: checked })} label={t('admin.plan_details.n1_month')} />
        <Checkbox checked={fields.has_12_month} onCheckedChange={(checked) => set({ has_12_month: checked })} label={t('admin.plan_details.n12_months')} />
        {errors.has_1_month ? <p>{errors.has_1_month}</p> : null}
      </FormSection>
    </FormModal>
  );
}

function ViewModal({ title, open, onClose, rows, notes }: { title: string; open: boolean; onClose: () => void; rows: Array<[string, string]>; notes?: string }) {
  return (
    <FormModal title={title} dialogId={`view-${title.toLowerCase()}`} open={open} onClose={onClose} cancelLabel={t('admin.plan_details.close')}>
      <div className="flex flex-col gap-3">
        <DescriptionList items={rows.map(([label, value]) => ({ label, value }))} columns={2} />
        {notes !== undefined ? (
          <div className="flex flex-col gap-1">
            <span>{t('admin.plan_details.notes')}</span>
            <p>{notes}</p>
          </div>
        ) : null}
      </div>
    </FormModal>
  );
}
