import { useState } from 'react';
import { ClipboardListIcon, EyeIcon, Icon, PlusIcon, SquarePenIcon, TagIcon, Trash2Icon } from '@/components/common/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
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
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Pagination } from '@/components/common/Pagination';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';

type PlanEdit = {
  name: string;
  price: string;
  max_patients: number;
  max_storage_gb: number;
  desc: string;
  is_active: boolean;
  has_1_month: boolean;
  has_12_month: boolean;
  duration_days: number | null;
  features: Record<string, unknown>;
};
type SubscriptionRow = {
  therapist_name: string;
  therapist_email: string;
  plan_name: string;
  total_price: string;
  discount: string;
  created_at: string;
  cancelled_at: string;
  notes: string;
};
type DiscountRow = {
  id: string;
  type: string;
  type_label: string;
  value: string;
  is_active: boolean;
  status_label: string;
  billing_periods: string;
  expiry_date: string;
  is_expired: boolean;
  created_at: string;
};
type Details = {
  id: string;
  name: string;
  price_label: string;
  is_active: boolean;
  max_patients: number;
  storage_label: string;
  billing_periods: string;
  desc: string;
  can_delete: boolean;
  edit: PlanEdit;
  subscriptions: SubscriptionRow[];
  discounts: DiscountRow[];
  meta: {
    discount_total: number;
    has_active_discount: boolean;
    discount_types: Array<{ value: string; label: string }>;
    subscriptions: { total: number; per_page: number; current_page: number; has_more: boolean };
  };
};

const blankDiscount = () => ({ discount_type: 'percentage', discount_value: '', is_active: true, expiry_date: '', has_1_month: true, has_12_month: false });

export function PlanDetailsPage() {
  const [params] = useSearchParams();
  const planId = params.get('plan_id') ?? '';
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [type, setType] = useState('all');
  const [status, setStatus] = useState('all');
  const [subscriptionPage, setSubscriptionPage] = useState(1);
  const [editing, setEditing] = useState(false);
  const [deleting, setDeleting] = useState(false);
  const [adding, setAdding] = useState(false);
  const [subscription, setSubscription] = useState<SubscriptionRow | null>(null);
  const [discount, setDiscount] = useState<DiscountRow | null>(null);
  const [toggle, setToggle] = useState<DiscountRow | null>(null);

  const [pagePlanId, setPagePlanId] = useState(planId);
  if (planId !== pagePlanId) {
    setPagePlanId(planId);
    setSubscriptionPage(1);
  }

  const details = useQuery({
    queryKey: queryKeys.admin.planDetails(planId, type, status, subscriptionPage),
    enabled: planId !== '',
    queryFn: async () => (await api.get<{ data: Details }>(`/admin/subscription-plans/${encodeURIComponent(planId)}/details`, {
      params: { type, status, subscriptions_page: subscriptionPage },
    })).data.data,
  });
  const plan = details.data;
  usePageMeta({
    title: plan?.name || 'Plan details',
    breadcrumbs: [{ url: '/admin-dashboard/subscription-plans', label: 'Subscription Plans' }, { url: null, label: plan?.name || 'Plan details' }],
  });
  const refresh = () => void queryClient.invalidateQueries({ queryKey: ['admin', 'tier-details', planId] });
  const remove = useMutation({
    mutationFn: async () => api.delete(`/admin/subscription-plans/${encodeURIComponent(planId)}`),
    onSuccess: () => { toast({ title: 'Subscription plan deleted', status: 'success' }); void navigate('/admin-dashboard/subscription-plans'); },
    onError: (error) => toast({ title: 'Could not delete the plan', body: messageOf(error), status: 'danger' }),
  });
  const setActive = useMutation({
    mutationFn: async (row: DiscountRow) => api.patch(`/admin/subscription-plans/${encodeURIComponent(planId)}/discounts/${encodeURIComponent(row.id)}`, { is_active: !row.is_active }),
    onSuccess: (_data, row) => { toast({ title: row.is_active ? 'Discount deactivated' : 'Discount activated', status: 'success' }); setToggle(null); refresh(); },
    onError: (error) => toast({ title: 'Cannot activate this discount', body: messageOf(error), status: 'danger' }),
  });

  const blocked = toggle !== null && !toggle.is_active && (toggle.is_expired || (plan?.meta.has_active_discount ?? false));
  const blockReason = toggle?.is_expired
    ? 'This discount has expired. Update its expiry date before activating it.'
    : 'Another discount is already active for this plan. Deactivate it first.';

  if (planId === '' || (details.isError && !details.isLoading)) {
    return <Page><EmptyState icon={TagIcon} title={t('admin.plan_details.plan_not_found')} description={t('admin.plan_details.open_a_plan_from_subscription_plans')} /></Page>;
  }

  const subscriptionColumns: DataTableColumn<SubscriptionRow>[] = [
    {
      key: 'therapist',
      header: 'Therapist',
      render: (row) => (
        <span className="flex min-w-0 flex-col gap-1">
          <span>{row.therapist_name}</span>
          <span>{row.therapist_email}</span>
        </span>
      ),
    },
    { key: 'total_price', header: 'Total price' },
    { key: 'created_at', header: 'Created' },
    {
      key: 'actions',
      header: 'Details',
      render: (row) => (
        <Button variant="ghost" type="button" size="sm" iconOnly icon={<Icon icon={EyeIcon} size="md" />} title={t('admin.plan_details.view_full_subscription_details')} aria-label={t('admin.plan_details.view_full_subscription_details')} onClick={() => setSubscription(row)} />
      ),
    },
  ];

  const discountColumns: DataTableColumn<DiscountRow>[] = [
    { key: 'type_label', header: 'Type' },
    { key: 'value', header: 'Value' },
    {
      key: 'status',
      header: 'Status',
      render: (row) => <Switch checked={row.is_active} onChange={() => setToggle(row)} label={row.is_active ? 'On' : 'Off'} />,
    },
    { key: 'expiry_date', header: 'Expiry' },
    {
      key: 'actions',
      header: 'Details',
      render: (row) => (
        <Button variant="ghost" type="button" size="sm" iconOnly icon={<Icon icon={EyeIcon} size="md" />} title={t('admin.plan_details.view_full_discount_details')} aria-label={t('admin.plan_details.view_full_discount_details')} onClick={() => setDiscount(row)} />
      ),
    },
  ];

  return (
    <Page>
      <PageHeader
        title={plan?.name ?? 'Plan details'}
        subtitle="Review limits, pricing, subscriptions, and discounts for this plan."
        actions={plan ? (
          <span className="flex flex-wrap items-center gap-2" aria-label={t('admin.plan_details.plan_actions')}>
            <Button variant="secondary" type="button" icon={<Icon icon={SquarePenIcon} />} onClick={() => setEditing(true)}>{t('admin.plan_details.edit')}</Button>
            <Button variant="secondary" type="button" icon={<Icon icon={Trash2Icon} />} disabled={!plan.can_delete} title={plan.can_delete ? 'Delete this subscription plan' : 'Remove or reassign all subscriptions before deleting this plan.'} onClick={() => plan.can_delete && setDeleting(true)}>{t('admin.plan_details.delete')}</Button>
          </span>
        ) : undefined}
      />

      {plan ? (
        <div className="flex flex-col gap-6">
          <Card title={t('admin.plan_details.general_information')}>
            <DescriptionList
              columns={2}
              items={[
                { label: 'Plan name', value: plan.name },
                { label: 'Price', value: plan.price_label },
                { label: 'Status', value: plan.is_active ? 'Active' : 'Inactive' },
                { label: 'Max patients', value: plan.max_patients.toLocaleString() },
                { label: 'Storage limit', value: plan.storage_label },
                { label: 'Billing periods', value: plan.billing_periods },
                ...(plan.desc !== '' ? [{ label: 'Description', value: plan.desc }] : []),
              ]}
            />
          </Card>

          <Card title={t('admin.plan_details.subscriptions')}>
            {plan.subscriptions.length === 0 ? (
              <EmptyState icon={ClipboardListIcon} size="compact" title={t('admin.plan_details.no_subscriptions_yet')} description={t('admin.plan_details.no_subscriptions_use_this_plan_yet')} />
            ) : (
              <div className="flex flex-col gap-3">
                <DataTable columns={subscriptionColumns} rows={plan.subscriptions} rowKey={(row, index) => `${row.therapist_email}-${index}`} />
                <Pagination
                  variant="footer"
                  total={plan.meta.subscriptions.total}
                  perPage={plan.meta.subscriptions.per_page}
                  currentPage={plan.meta.subscriptions.current_page}
                  hasMore={plan.meta.subscriptions.has_more}
                  hasPrev={plan.meta.subscriptions.current_page > 1}
                  onNext={() => setSubscriptionPage((current) => current + 1)}
                  onPrev={() => setSubscriptionPage((current) => Math.max(1, current - 1))}
                  label={t('admin.plan_details.subscriptions_2')}
                  busy={details.isFetching}
                />
              </div>
            )}
          </Card>

          <Card
            title={t('admin.plan_details.discounts')}
            actions={
              <Button variant="primary" type="button" icon={<Icon icon={PlusIcon} />} disabled={plan.meta.has_active_discount} title={plan.meta.has_active_discount ? 'This plan already has an active discount. Deactivate it before creating a new one.' : undefined} onClick={() => setAdding(true)}>{t('admin.plan_details.add_discount')}</Button>
            }
          >
            <div className="flex flex-col gap-3">
              {plan.meta.has_active_discount ? <p>{t('admin.plan_details.this_plan_already_has_an_active_discount')}</p> : null}
              <Toolbar
                filters={
                  <>
                    <FilterSelect
                      label={t('admin.plan_details.type')}
                      value={type}
                      options={[{ value: 'all', label: 'All types' }, ...plan.meta.discount_types]}
                      onChange={setType}
                    />
                    <FilterSelect
                      label={t('admin.plan_details.status')}
                      value={status}
                      options={[
                        { value: 'all', label: 'All' },
                        { value: 'active', label: 'Active' },
                        { value: 'inactive', label: 'Inactive' },
                      ]}
                      onChange={setStatus}
                    />
                  </>
                }
              />
              {plan.discounts.length === 0 ? (
                <EmptyState icon={TagIcon} size="compact" title={plan.meta.discount_total === 0 ? 'No discounts yet' : 'No discounts match the current filters'} description={plan.meta.discount_total === 0 ? 'No discounts created for this plan yet.' : 'Try adjusting or clearing your filters.'} />
              ) : (
                <DataTable columns={discountColumns} rows={plan.discounts} rowKey={(row) => row.id} />
              )}
            </div>
          </Card>
        </div>
      ) : null}

      <EditPlanModal open={editing} planId={planId} initial={plan?.edit} onClose={() => setEditing(false)} onSaved={() => { setEditing(false); refresh(); }} />
      <DiscountModal open={adding} planId={planId} types={plan?.meta.discount_types ?? []} onClose={() => setAdding(false)} onSaved={() => { setAdding(false); refresh(); }} />
      <ViewModal title={t('admin.plan_details.subscription')} open={subscription !== null} onClose={() => setSubscription(null)} rows={subscription ? [['Therapist', subscription.therapist_name], ['Email', subscription.therapist_email], ['Plan', subscription.plan_name], ['Total price', subscription.total_price], ['Discount', subscription.discount], ['Created', subscription.created_at], ['Cancelled at', subscription.cancelled_at]] : []} notes={subscription?.notes} />
      <ViewModal title={t('admin.plan_details.discount')} open={discount !== null} onClose={() => setDiscount(null)} rows={discount ? [['Type', discount.type_label], ['Value', discount.value], ['Status', discount.status_label], ['Expiry date', discount.expiry_date], ['Billing periods', discount.billing_periods], ['Created', discount.created_at]] : []} />
      <ConfirmModal title={t('admin.plan_details.delete_subscription_plan')} subtitle={plan ? `Remove ${plan.name} permanently.` : ''} dialogId="delete-subscription-plan" open={deleting} locked={remove.isPending} onClose={() => setDeleting(false)} onConfirm={() => remove.mutate()} confirmLabel="Delete plan" busy={remove.isPending} busyLabel="Deleting…" confirmDisabled={remove.isPending} variant="danger">
        <p>{t('admin.plan_details.are_you_sure_you_want_to_delete')}<strong>{plan?.name}</strong>?</p>
        <p>{t('admin.plan_details.you_can_only_delete_a_plan_when_no_therapist')}</p>
      </ConfirmModal>
      <ConfirmModal title={t('admin.plan_details.update_discount_status')} subtitle="Confirm before changing this discount's availability." dialogId="toggle-discount-status" open={toggle !== null} locked={setActive.isPending} onClose={() => setToggle(null)} onConfirm={() => toggle && setActive.mutate(toggle)} confirmDisabled={setActive.isPending}>
        <p>{blocked ? 'This discount cannot be activated' : toggle?.is_active ? 'Deactivate the discount' : 'Activate the discount'} <strong>{toggle?.type_label} · {toggle?.value}</strong>.</p>
        <p>{blocked ? blockReason : toggle?.is_active ? 'Subscribers will no longer be able to use it.' : 'It will become available to subscribers immediately.'}</p>
      </ConfirmModal>
    </Page>
  );
}

function EditPlanModal({ open, planId, initial, onClose, onSaved }: { open: boolean; planId: string; initial?: PlanEdit; onClose: () => void; onSaved: () => void }) {
  const [fields, setFields] = useState<PlanEdit | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [synced, setSynced] = useState<{ open: boolean; initial?: PlanEdit } | null>(null);
  if (synced === null || synced.open !== open || synced.initial !== initial) {
    setSynced({ open, initial });
    if (open && initial) { setFields(initial); setErrors({}); }
  }
  const save = useMutation({
    mutationFn: async () => api.put(`/admin/subscription-plans/${encodeURIComponent(planId)}`, fields),
    onSuccess: () => { toast({ title: 'Subscription plan updated successfully', status: 'success' }); onSaved(); },
    onError: (error) => setErrors(fieldErrors(error, 'Could not save the plan')),
  });
  if (!fields) return <FormModal title={t('admin.plan_details.edit_plan')} dialogId="edit-tier-details" open={false} onClose={onClose}><span /></FormModal>;
  const set = (patch: Partial<PlanEdit>) => setFields((current) => current ? { ...current, ...patch } : current);
  return (
    <FormModal title={t('admin.plan_details.edit_plan')} dialogId="edit-tier-details" open={open} locked={save.isPending} busy={save.isPending} busyLabel="Saving…" submitLabel="Save changes" onClose={onClose} onSubmit={() => save.mutate()}>
      <div className="grid gap-3 md:grid-cols-2">
        <Field id="pd-name" label={t('admin.plan_details.plan_name')} required error={errors.name}><Input id="pd-name" required value={fields.name} onChange={(event) => set({ name: event.target.value })} /></Field>
        <Field id="pd-price" label={t('admin.plan_details.price')} required error={errors.price}><Input id="pd-price" required inputMode="decimal" value={fields.price} onChange={(event) => set({ price: event.target.value })} /></Field>
        <Field id="pd-patients" label={t('admin.plan_details.max_patients')}><Input id="pd-patients" type="number" min={0} value={fields.max_patients} onChange={(event) => set({ max_patients: Number(event.target.value) })} /></Field>
        <Field id="pd-storage" label={t('admin.plan_details.max_storage_gb')}><Input id="pd-storage" type="number" min={0} value={fields.max_storage_gb} onChange={(event) => set({ max_storage_gb: Number(event.target.value) })} /></Field>
        <Field id="pd-desc" label={t('admin.plan_details.description')}><Textarea id="pd-desc" rows={3} value={fields.desc} onChange={(event) => set({ desc: event.target.value })} /></Field>
        <Checkbox checked={fields.is_active} onCheckedChange={(checked) => set({ is_active: checked })} label={t('admin.plan_details.active')} />
        <Checkbox checked={fields.has_1_month} onCheckedChange={(checked) => set({ has_1_month: checked })} label={t('admin.plan_details.n1_month')} />
        <Checkbox checked={fields.has_12_month} onCheckedChange={(checked) => set({ has_12_month: checked })} label={t('admin.plan_details.n12_months')} />
        {errors.has_12_month ? <p>{errors.has_12_month}</p> : null}
      </div>
    </FormModal>
  );
}

function DiscountModal({ open, planId, types, onClose, onSaved }: { open: boolean; planId: string; types: Array<{ value: string; label: string }>; onClose: () => void; onSaved: () => void }) {
  const [fields, setFields] = useState(blankDiscount());
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [wasOpen, setWasOpen] = useState(false);
  if (open !== wasOpen) {
    setWasOpen(open);
    if (open) { setFields(blankDiscount()); setErrors({}); }
  }
  const save = useMutation({
    mutationFn: async () => api.post(`/admin/subscription-plans/${encodeURIComponent(planId)}/discounts`, fields),
    onSuccess: () => { toast({ title: 'Discount created successfully', status: 'success' }); onSaved(); },
    onError: (error) => setErrors(fieldErrors(error, 'Could not create the discount')),
  });
  const set = (patch: Partial<ReturnType<typeof blankDiscount>>) => setFields((current) => ({ ...current, ...patch }));
  return (
    <FormModal title={t('admin.plan_details.add_discount')} dialogId="add-discount" open={open} locked={save.isPending} busy={save.isPending} busyLabel="Adding…" submitLabel="Add discount" onClose={onClose} onSubmit={() => save.mutate()}>
      <div className="grid gap-3 md:grid-cols-2">
        <Field id="pd-discount-type" label={t('admin.plan_details.type')} required>
          <Select id="pd-discount-type" required value={fields.discount_type} onChange={(event) => set({ discount_type: event.target.value })}>
            {types.map((item) => <option key={item.value} value={item.value}>{item.label}</option>)}
          </Select>
        </Field>
        <Field id="pd-discount-value" label={t('admin.plan_details.value')} required error={errors.discount_value}>
          <Input id="pd-discount-value" required inputMode="decimal" value={fields.discount_value} onChange={(event) => set({ discount_value: event.target.value })} />
        </Field>
        <Field id="pd-discount-expiry" label={t('admin.plan_details.expiry_date')} error={errors.expiry_date}>
          <DatePicker id="pd-discount-expiry" value={fields.expiry_date} onChange={(value) => set({ expiry_date: value })} />
        </Field>
        <Checkbox checked={fields.has_1_month} onCheckedChange={(checked) => set({ has_1_month: checked })} label={t('admin.plan_details.n1_month')} />
        <Checkbox checked={fields.has_12_month} onCheckedChange={(checked) => set({ has_12_month: checked })} label={t('admin.plan_details.n12_months')} />
        {errors.has_1_month ? <p>{errors.has_1_month}</p> : null}
      </div>
    </FormModal>
  );
}

function ViewModal({ title, open, onClose, rows, notes }: { title: string; open: boolean; onClose: () => void; rows: Array<[string, string]>; notes?: string }) {
  return (
    <FormModal title={title} dialogId={`view-${title.toLowerCase()}`} open={open} onClose={onClose} cancelLabel="Close">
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

function messageOf(error: unknown): string {
  if (!isAxiosError(error)) return '';
  const bag = error.response?.data?.errors;
  if (bag && typeof bag === 'object') {
    const first = Object.values(bag as Record<string, string[]>)[0]?.[0];
    if (typeof first === 'string') return first;
  }
  return String(error.response?.data?.message ?? '');
}

function fieldErrors(error: unknown, title: string): Record<string, string> {
  if (!isAxiosError(error) || error.response?.status !== 422) {
    toast({ title, status: 'danger' });
    return {};
  }
  const bag = error.response.data?.errors;
  const out: Record<string, string> = {};
  if (bag && typeof bag === 'object') {
    for (const [key, messages] of Object.entries(bag as Record<string, string[]>)) {
      if (typeof messages[0] === 'string') out[key] = messages[0];
    }
  }
  toast({ title: 'Please fix the highlighted fields', body: Object.values(out).slice(0, 4).join('\n'), status: 'danger' });
  return out;
}
