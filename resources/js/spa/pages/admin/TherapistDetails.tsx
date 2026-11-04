import { useState } from 'react';
import { DownloadIcon, Icon, SquarePenIcon, Trash2Icon } from '@/components/common/icons';
import { useSearchParams } from 'react-router-dom';
import { isAxiosError } from 'axios';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Input } from '@/components/common/Input';
import { PeriodPicker } from '@/components/common/PeriodPicker';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { SearchInput } from '@/components/common/SearchInput';
import { Select } from '@/components/common/Select';
import { Switch } from '@/components/common/Switch';
import { Textarea } from '@/components/common/Textarea';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Avatar } from '@/components/common/Avatar';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DescriptionList } from '@/components/common/DescriptionList';
import { ErrorState } from '@/components/common/ErrorState';
import { DetailHeader } from '@/components/common/layout/DetailHeader';
import { Page } from '@/components/common/layout/Page';
import { Pagination } from '@/components/common/Pagination';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { Tabs } from '@/components/common/Tabs';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { api } from '../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import type { PhoneCountryOption } from '../../lib/phone';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';

type Detail = {
  id: string;
  name: string;
  email: string;
  initials: string;
  is_active: boolean;
  can_resend_activation: boolean;
  has_known_password: boolean;
  account_status: string;
  subscription_plan: string;
  subscription_status: string;
  total_patients: number;
  patient_limit_breakdown: string;
  extra_patients: number;
  plan_max_patients: number | null;
  plan_max_patients_unlimited: boolean;
  max_patients: number | null;
  specialty: string;
  registration_date: string;
  last_login_at: string;
  phone: string;
  phone_display: string;
  reminder_mode: string;
  reminder_mode_label: string;
  reminder_time_label: string;
  renewal_date: string;
  subscription_ends_at: string;
  subscription_ends_at_human: string;
  subscription_days_remaining: number | null;
  subscription_ends_state: string;
  edit: {
    first_name: string;
    middle_name: string;
    last_name: string;
    email: string;
    phone: string;
    date_of_birth: string;
    type: string;
    license_nb: string;
    clinic_address: string;
  };
  export: ExportStatus;
  storage: { used_label: string; status: string; used_percent: number; file_count: number; remaining_label: string };
};

type ExportStatus = {
  status: string | null;
  progress_percent: number | null;
  current_step: string | null;
  patients_processed: number | null;
  total_patients: number | null;
  eta_seconds: number | null;
};

type Tab = 'profile' | 'subscription' | 'quota' | 'activity';
type Meta = { total: number; per_page: number; current_page: number; last_page: number };
type HistoryRow = { id: string; plan_name: unknown; duration: unknown; total_price: unknown; status_label: unknown; created_at: unknown };
type QuotaRow = { id: string; type_label: string; amount: string; created_at: string };

function textOf(value: unknown): string {
  if (value && typeof value === 'object' && 'text' in value) return String((value as { text: string }).text);
  return String(value ?? '');
}

function subTone(status: string): 'success' | 'neutral' | 'danger' {
  if (status === 'Active') return 'success';
  if (status === 'Trial' || status === 'None') return 'neutral';
  return 'danger';
}

export function TherapistDetailsPage() {
  const [params] = useSearchParams();
  const id = params.get('therapist_id') ?? '';
  const queryClient = useQueryClient();
  const [tab, setTab] = useState<Tab>('profile');
  const [editOpen, setEditOpen] = useState(false);
  const [exportOpen, setExportOpen] = useState(false);

  const detail = useQuery({
    queryKey: queryKeys.admin.therapist(id),
    enabled: id !== '',
    queryFn: async () => (await api.get<{ data: Detail }>(`/admin/therapists/${encodeURIComponent(id)}`)).data.data,
    refetchInterval: (query) => {
      const status = query.state.data?.export.status;
      return status === 'pending' || status === 'generating' ? 3000 : false;
    },
  });

  const row = detail.data;
  usePageMeta({
    title: row?.name || 'Therapist Details',
    breadcrumbs: [
      { url: '/admin-dashboard/therapists', label: 'Therapists' },
      { url: null, label: row?.name || 'Therapist' },
    ],
  });

  const toggle = useMutation({
    mutationFn: async (next: boolean) => api.patch(`/admin/therapists/${encodeURIComponent(id)}/active`, { is_active: next }),
    onSuccess: (_data, next) => {
      toast({ title: next ? 'Therapist activated' : 'Therapist deactivated', status: next ? 'success' : 'warning' });
      void queryClient.invalidateQueries({ queryKey: queryKeys.admin.therapist(id) });
    },
  });

  const resend = useMutation({
    mutationFn: async () => api.post(`/admin/therapists/${encodeURIComponent(id)}/activation`),
    onSuccess: () => toast({ title: 'Activation WhatsApp queued. The therapist will receive a message to set their password shortly.', status: 'success' }),
    onError: (error) => toast({ title: 'Could not resend', body: axiosMessage(error), status: 'warning' }),
  });

  const startExport = useMutation({
    mutationFn: async () => api.post(`/admin/therapists/${encodeURIComponent(id)}/export`),
    onSuccess: () => {
      toast({ title: "Export started — you'll be notified when it's ready.", status: 'success' });
      setExportOpen(false);
      void queryClient.invalidateQueries({ queryKey: queryKeys.admin.therapist(id) });
    },
    onError: (error) => {
      if (isAxiosError(error) && error.response?.status === 409) {
        toast({ title: 'Export already in progress', body: axiosMessage(error), status: 'warning' });
      } else {
        toast({ title: 'Could not start the export. Please try again.', status: 'danger' });
      }
      setExportOpen(false);
      void queryClient.invalidateQueries({ queryKey: queryKeys.admin.therapist(id) });
    },
  });

  if (id === '') {
    return <Page><p>{t('admin.therapist_details.therapist_not_found')}</p></Page>;
  }
  const exportStatus = row?.export.status ?? null;
  const exportBusy = exportStatus === 'pending' || exportStatus === 'generating';

  return (
    <Page>
      <DetailHeader
        avatar={<Avatar alt={row?.name ?? ''} fallback={row?.initials ?? '?'} />}
        title={row?.name ?? 'Therapist'}
        meta={row?.email}
        badges={row ? (
          <>
            <Badge tone={row.is_active ? 'success' : 'danger'}>{row.account_status}</Badge>
            {row.subscription_plan !== '' && row.subscription_status !== '' ? (
              <Badge tone={subTone(row.subscription_status)}>{row.subscription_plan} · {row.subscription_status}</Badge>
            ) : null}
          </>
        ) : null}
        actions={row ? (
          <span className="flex flex-wrap items-center gap-2">
            <Button type="button" variant="secondary" icon={<Icon icon={SquarePenIcon} />} onClick={() => setEditOpen(true)}>{t('admin.therapist_details.edit_therapist')}</Button>
            {row.can_resend_activation ? (
              <Button variant="secondary" disabled={resend.isPending} busy={resend.isPending} busyLabel="Sending…" onClick={() => resend.mutate()}>{t('admin.therapist_details.resend_activation_link')}</Button>
            ) : null}
            <Button type="button" variant="secondary" disabled={exportBusy} icon={<Icon icon={DownloadIcon} />} onClick={() => setExportOpen(true)}>
              {exportBusy ? 'Export in progress…' : 'Export data'}
            </Button>
            <Switch checked={row.is_active} disabled={toggle.isPending} label={row.is_active ? 'Active' : 'Inactive'} onChange={(checked) => toggle.mutate(checked)} />
          </span>
        ) : null}
      />

      {row && exportStatus === 'generating' ? (
        <Card title={t('admin.therapist_details.export_progress')}>
          <p>
            <strong>{row.export.progress_percent ?? 0}%</strong>
            {row.export.current_step ? ` — ${row.export.current_step}` : ''}
          </p>
        </Card>
      ) : null}

      {detail.isError && row === undefined ? (
        <ErrorState onRetry={() => void detail.refetch()} retrying={detail.isFetching} />
      ) : (
        <>
          <StatGrid>
            <StatCard label={t('admin.therapist_details.total_patients')} value={row?.total_patients ?? '—'} />
            <StatCard label={t('admin.therapist_details.current_plan')} value={row?.subscription_plan || '—'} />
          </StatGrid>

          <Tabs
            label={t('admin.therapist_details.therapist_detail_sections')}
            value={tab}
            onChange={(next) => setTab(next as Tab)}
            tabs={[
              { id: 'profile', label: 'Profile' },
              { id: 'subscription', label: 'Subscription' },
              { id: 'quota', label: 'Quota' },
              { id: 'activity', label: 'Activity' },
            ]}
          >
            {row && tab === 'profile' ? <ProfilePanel row={row} /> : null}
            {row && tab === 'subscription' ? <SubscriptionPanel id={id} row={row} /> : null}
            {row && tab === 'quota' ? <QuotaPanel id={id} row={row} /> : null}
            {row && tab === 'activity' ? <ActivityPanel id={id} row={row} /> : null}
          </Tabs>
        </>
      )}

      {row ? <EditModal id={id} row={row} open={editOpen} onClose={() => setEditOpen(false)} /> : null}

      <ConfirmModal
        title={t('admin.therapist_details.export_therapist_data')}
        subtitle="We'll email you when the file is ready."
        dialogId="export-clinician-data"
        open={exportOpen}
        locked={startExport.isPending}
        onClose={() => { if (!startExport.isPending) setExportOpen(false); }}
        onConfirm={() => startExport.mutate()}
        confirmLabel="Start export"
        busy={startExport.isPending}
        busyLabel="Starting…"
        confirmDisabled={startExport.isPending}
      >
        <p>{t('admin.therapist_details.export_this_therapist_s_data_you_ll_get_a')}</p>
      </ConfirmModal>
    </Page>
  );
}

function ProfilePanel({ row }: { row: Detail }) {
  return (
    <Card title={t('admin.therapist_details.information')}>
      <DescriptionList
        items={[
          {
            label: 'Contact info',
            value: (
              <span className="flex flex-col gap-1">
                <span>{row.email}</span>
                <span>{t('admin.therapist_details.official_email_for_account_and_verification')}</span>
              </span>
            ),
          },
          { label: 'Phone number', value: row.phone_display },
          { label: 'Registration date', value: row.registration_date || '—' },
          { label: 'Last login', value: row.last_login_at },
          { label: 'Specialty / category', value: row.specialty || '—' },
          { label: 'Password', value: row.has_known_password ? '••••••••' : 'Not set' },
        ]}
      />
    </Card>
  );
}

function SubscriptionPanel({ id, row }: { id: string; row: Detail }) {
  const queryClient = useQueryClient();
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('all');
  const [planOpen, setPlanOpen] = useState(false);
  const [daysOpen, setDaysOpen] = useState(false);
  const [giftOpen, setGiftOpen] = useState(false);

  const query = useQuery({
    queryKey: queryKeys.admin.therapistSubscriptions(id, page, 1, search, status),
    queryFn: async () =>
      (
        await api.get<{ data: { history: { data: HistoryRow[]; meta: Meta }; validity_days: { data: Array<Record<string, string>>; meta: Meta } } }>(
          `/admin/therapists/${encodeURIComponent(id)}/subscriptions`,
          { params: { page, search, status } },
        )
      ).data.data,
  });

  const refresh = () => {
    void queryClient.invalidateQueries({ queryKey: queryKeys.admin.therapist(id) });
  };

  const history = query.data?.history;
  const historyRows = history?.data ?? [];

  const columns: DataTableColumn<HistoryRow>[] = [
    { key: 'plan', header: 'Plan', render: (item) => textOf(item.plan_name) },
    { key: 'duration', header: 'Duration', render: (item) => String(item.duration ?? '') },
    { key: 'price', header: 'Price', render: (item) => String(item.total_price ?? '') },
    { key: 'status', header: 'Status', render: (item) => String(item.status_label ?? '') },
    { key: 'created', header: 'Created', render: (item) => String(item.created_at ?? '') },
  ];

  return (
    <div className="flex flex-col gap-4">
      <Card title={t('admin.therapist_details.subscription')}>
        <DescriptionList
          items={[
            { label: 'Current plan', value: row.subscription_plan || '—' },
            { label: 'Renewal date', value: row.renewal_date || '—' },
            {
              label: 'Status',
              value: row.subscription_status !== '' ? <Badge tone={subTone(row.subscription_status)}>{row.subscription_status}</Badge> : '—',
            },
            { label: 'Ends', value: row.subscription_ends_at_human || row.subscription_ends_at || '—' },
          ]}
        />
      </Card>

      <div className="flex flex-wrap items-center gap-2">
        <Button type="button" variant="primary" onClick={() => setPlanOpen(true)}>{t('admin.therapist_details.assign_plan')}</Button>
        <Button type="button" variant="secondary" onClick={() => setDaysOpen(true)}>{t('admin.therapist_details.add_days')}</Button>
        <Button type="button" variant="secondary" onClick={() => setGiftOpen(true)}>{t('admin.therapist_details.referral_gift')}</Button>
      </div>

      <Card title={t('admin.therapist_details.history')}>
        <div className="flex flex-col gap-3">
          <Toolbar
            search={<SearchInput value={search} placeholder={t('admin.therapist_details.search')} onChange={(value) => { setSearch(value); setPage(1); }} />}
            filters={
              <FilterSelect
                label={t('admin.therapist_details.status')}
                value={status}
                options={[
                  { value: 'all', label: 'All statuses' },
                  { value: 'active', label: 'Active' },
                  { value: 'expired', label: 'Expired' },
                  { value: 'cancelled', label: 'Cancelled' },
                ]}
                onChange={(value) => { setStatus(value); setPage(1); }}
              />
            }
          />
          {query.isError && query.data === undefined ? (
            <ErrorState size="compact" onRetry={() => void query.refetch()} retrying={query.isFetching} />
          ) : (
            <DataTable columns={columns} rows={historyRows} rowKey={(item) => String(item.id)} loading={query.isFetching} />
          )}
          {history ? (
            <Pagination
              variant="footer"
              total={history.meta.total}
              perPage={history.meta.per_page}
              currentPage={history.meta.current_page}
              hasMore={history.meta.current_page < history.meta.last_page}
              hasPrev={history.meta.current_page > 1}
              label={t('admin.therapist_details.subscriptions')}
              onNext={() => setPage((current) => current + 1)}
              onPrev={() => setPage((current) => Math.max(1, current - 1))}
            />
          ) : null}
        </div>
      </Card>

      <PlanModal id={id} open={planOpen} onClose={() => setPlanOpen(false)} onDone={refresh} />
      <DaysModal id={id} open={daysOpen} onClose={() => setDaysOpen(false)} onDone={refresh} />
      <GiftModal id={id} open={giftOpen} onClose={() => setGiftOpen(false)} onDone={refresh} />
    </div>
  );
}

function QuotaPanel({ id, row }: { id: string; row: Detail }) {
  const queryClient = useQueryClient();
  const [page, setPage] = useState(1);
  const [open, setOpen] = useState(false);
  const [pending, setPending] = useState<{ id: string; label: string } | null>(null);
  const query = useQuery({
    queryKey: queryKeys.admin.therapistQuota(id, page),
    queryFn: async () =>
      (await api.get<{ data: { limits: { data: QuotaRow[]; meta: Meta } } }>(`/admin/therapists/${encodeURIComponent(id)}/quota`, { params: { page } })).data.data,
  });
  const remove = useMutation({
    mutationFn: async (limitId: string) => api.delete(`/admin/therapists/${encodeURIComponent(id)}/quota/${encodeURIComponent(limitId)}`),
    onSuccess: () => {
      toast({ title: 'Quota increase removed', status: 'success' });
      setPending(null);
      void queryClient.invalidateQueries({ queryKey: queryKeys.admin.therapist(id) });
    },
    onError: (error) => toast({ title: 'Could not remove the quota increase', body: axiosMessage(error), status: 'danger' }),
  });

  const rows = query.data?.limits.data ?? [];
  const columns: DataTableColumn<QuotaRow>[] = [
    { key: 'type', header: 'Type', render: (limit) => limit.type_label },
    { key: 'amount', header: 'Amount', render: (limit) => limit.amount },
    { key: 'created', header: 'Created', render: (limit) => limit.created_at },
    {
      key: 'actions',
      header: 'Actions',
      render: (limit) => (
        <Button type="button" variant="danger" size="sm" aria-label={t('admin.therapist_details.remove')} icon={<Icon icon={Trash2Icon} size="md" />} onClick={() => setPending({ id: limit.id, label: limit.amount })} />
      ),
    },
  ];

  return (
    <div className="flex flex-col gap-4">
      <Card title={t('admin.therapist_details.storage')}>
        <p>{row.storage.used_label}</p>
        <p>{row.storage.file_count}{t('admin.therapist_details.files')}{row.storage.remaining_label}{t('admin.therapist_details.remaining')}</p>
      </Card>

      <Card
        title={t('admin.therapist_details.patient_quota')}
        subtitle="Manually increase the therapist's patient limit. Each addition is recorded in the quota history below."
        actions={<Button type="button" variant="secondary" onClick={() => setOpen(true)}>{t('admin.therapist_details.add_patients')}</Button>}
      >
        <div className="flex flex-col gap-3">
          <StatCard label={t('admin.therapist_details.patient_limit')} value={row.patient_limit_breakdown} />
          {query.isError && query.data === undefined ? (
            <ErrorState size="compact" onRetry={() => void query.refetch()} retrying={query.isFetching} />
          ) : (
            <DataTable columns={columns} rows={rows} rowKey={(limit) => limit.id} loading={query.isFetching} />
          )}
          {query.data ? (
            <Pagination
              variant="footer"
              total={query.data.limits.meta.total}
              perPage={query.data.limits.meta.per_page}
              currentPage={query.data.limits.meta.current_page}
              hasMore={query.data.limits.meta.current_page < query.data.limits.meta.last_page}
              hasPrev={query.data.limits.meta.current_page > 1}
              label={t('admin.therapist_details.quota_increases')}
              onNext={() => setPage((current) => current + 1)}
              onPrev={() => setPage((current) => Math.max(1, current - 1))}
            />
          ) : null}
        </div>
      </Card>

      <QuotaModal id={id} open={open} onClose={() => setOpen(false)} onDone={() => void queryClient.invalidateQueries({ queryKey: queryKeys.admin.therapist(id) })} />
      <ConfirmModal
        title={t('admin.therapist_details.remove_quota_increase')}
        dialogId="remove-quota-increase"
        open={pending !== null}
        locked={remove.isPending}
        onClose={() => setPending(null)}
        onConfirm={() => pending && remove.mutate(pending.id)}
        confirmLabel="Remove"
        busy={remove.isPending}
        busyLabel="Removing…"
        confirmDisabled={remove.isPending}
        variant="alert"
      >
        <p>{t('admin.therapist_details.remove_the')}<strong>{pending?.label}</strong>{t('admin.therapist_details.increase')}</p>
      </ConfirmModal>
    </div>
  );
}

function ActivityPanel({ id, row }: { id: string; row: Detail }) {
  const [period, setPeriod] = useState('monthly');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [applied, setApplied] = useState({ from: '', to: '' });
  const query = useQuery({
    queryKey: queryKeys.admin.therapistActivity(id, period, applied.from, applied.to),
    queryFn: async () =>
      (await api.get<{ data: { activation: number; reminders: number; total: number; period_label: string } }>(`/admin/therapists/${encodeURIComponent(id)}/activity`, {
        params: { period, from: applied.from || undefined, to: applied.to || undefined },
      })).data.data,
  });

  const periodValue = applied.from !== '' && applied.to !== '' ? 'custom' : period;

  return (
    <Card title={t('admin.therapist_details.whatsapp_usage')} subtitle="Patient-facing activation links and appointment reminders sent on behalf of this therapist.">
      <div className="flex flex-col gap-4">
        <p>{query.data?.period_label ?? 'This month'}</p>
        <DescriptionList
          items={[
            { label: 'Reminder timing', value: row.reminder_mode_label },
            ...(row.reminder_mode === 'fixed_time' ? [{ label: 'Reminder time', value: row.reminder_time_label || '—' }] : []),
          ]}
        />
        <PeriodPicker
          value={periodValue}
          onChange={(next) => {
            if (next === 'custom') {
              setPeriod('custom');
              return;
            }
            setPeriod(next);
            setApplied({ from: '', to: '' });
            setFrom('');
            setTo('');
          }}
          options={[
            { value: 'daily', label: 'Day' },
            { value: 'weekly', label: 'Week' },
            { value: 'monthly', label: 'Month' },
            { value: 'yearly', label: 'Year' },
          ]}
          custom={(
            <div className="flex flex-wrap items-end gap-3">
              <Field id="clinician-activity-from" label={t('admin.therapist_details.from')}>
                <DatePicker id="clinician-activity-from" value={from} onChange={(value) => setFrom(value)} />
              </Field>
              <Field id="clinician-activity-to" label={t('admin.therapist_details.to')}>
                <DatePicker id="clinician-activity-to" value={to} onChange={(value) => setTo(value)} />
              </Field>
              <Button type="button" variant="secondary" onClick={() => setApplied({ from, to })}>{t('admin.therapist_details.apply')}</Button>
            </div>
          )}
        />
        {query.isError && query.data === undefined ? (
          <ErrorState size="compact" onRetry={() => void query.refetch()} retrying={query.isFetching} />
        ) : (
          <StatGrid>
            <StatCard label={t('admin.therapist_details.activation')} value={query.data?.activation ?? 0} />
            <StatCard label={t('admin.therapist_details.reminders')} value={query.data?.reminders ?? 0} />
            <StatCard label={t('admin.therapist_details.total')} value={query.data?.total ?? 0} />
          </StatGrid>
        )}
      </div>
    </Card>
  );
}

function EditModal({ id, row, open, onClose }: { id: string; row: Detail; open: boolean; onClose: () => void }) {
  const queryClient = useQueryClient();
  const [fields, setFields] = useState({ ...row.edit, password: '', password_confirmation: '' });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [synced, setSynced] = useState<{ open: boolean; row: Detail } | null>(null);
  if (synced === null || synced.open !== open || synced.row !== row) {
    setSynced({ open, row });
    if (open) setFields({ ...row.edit, password: '', password_confirmation: '' });
  }
  const countries = useQuery({
    queryKey: queryKeys.admin.therapistOptions,
    enabled: open,
    queryFn: async () => (await api.get<{ data: { phone_countries: PhoneCountryOption[] } }>('/admin/therapists/options')).data.data.phone_countries,
  });
  const save = useMutation({
    mutationFn: async () => api.put(`/admin/therapists/${encodeURIComponent(id)}`, fields),
    onSuccess: () => {
      toast({ title: 'Therapist updated successfully', status: 'success' });
      setErrors({});
      onClose();
      void queryClient.invalidateQueries({ queryKey: queryKeys.admin.therapist(id) });
    },
    onError: (error) => setErrors(axiosFieldErrors(error)),
  });

  return (
    <FormModal
      title={t('admin.therapist_details.edit_therapist')}
      dialogId="edit-clinician-modal"
      open={open}
      locked={save.isPending}
      busy={save.isPending}
      busyLabel="Saving…"
      submitLabel="Save changes"
      onClose={onClose}
      onSubmit={() => save.mutate()}
    >
      <div className="grid gap-3 md:grid-cols-2">
        <Field id="et-first-name" label={t('admin.therapist_details.first_name')} required error={errors.first_name}>
          <Input id="et-first-name" required value={fields.first_name} onChange={(event) => setFields({ ...fields, first_name: event.target.value })} />
        </Field>
        <Field id="et-last-name" label={t('admin.therapist_details.last_name')} required>
          <Input id="et-last-name" required value={fields.last_name} onChange={(event) => setFields({ ...fields, last_name: event.target.value })} />
        </Field>
        <Field id="et-email" label={t('admin.therapist_details.email')} error={errors.email}>
          <Input id="et-email" type="email" value={fields.email} onChange={(event) => setFields({ ...fields, email: event.target.value })} />
        </Field>
        {countries.isError && countries.data === undefined ? (
          <ErrorState size="compact" onRetry={() => void countries.refetch()} retrying={countries.isFetching} />
        ) : (
          <Field id="et-phone" label={t('admin.therapist_details.phone')} required error={errors.phone}>
            <PhoneCountryInput id="et-phone" options={countries.data ?? []} value={fields.phone} onChange={(phone) => setFields({ ...fields, phone })} blurSync error={errors.phone} />
          </Field>
        )}
        <Field id="et-license" label={t('admin.therapist_details.license_number')}>
          <Input id="et-license" value={fields.license_nb} onChange={(event) => setFields({ ...fields, license_nb: event.target.value })} />
        </Field>
        <Field id="et-clinic" label={t('admin.therapist_details.clinic_address')}>
          <Input id="et-clinic" value={fields.clinic_address} onChange={(event) => setFields({ ...fields, clinic_address: event.target.value })} />
        </Field>
        <Field id="et-password" label={t('admin.therapist_details.new_password')} error={errors.password}>
          <Input id="et-password" type="password" value={fields.password} onChange={(event) => setFields({ ...fields, password: event.target.value })} />
        </Field>
        <Field id="et-password-confirmation" label={t('admin.therapist_details.confirm_password')}>
          <Input id="et-password-confirmation" type="password" value={fields.password_confirmation} onChange={(event) => setFields({ ...fields, password_confirmation: event.target.value })} />
        </Field>
      </div>
    </FormModal>
  );
}

function PlanModal({ id, open, onClose, onDone }: { id: string; open: boolean; onClose: () => void; onDone: () => void }) {
  const [tierId, setTierId] = useState('');
  const [duration, setDuration] = useState('');
  const [extra, setExtra] = useState('');
  const options = useQuery({
    queryKey: queryKeys.admin.therapistOptions,
    enabled: open,
    queryFn: async () => (await api.get<{ data: { plans: Array<{ id: string; name: string; durations: number[]; duration_days: number | null }> } }>('/admin/therapists/options')).data.data.plans,
  });
  const save = useMutation({
    mutationFn: async () => api.post(`/admin/therapists/${encodeURIComponent(id)}/subscriptions`, { plan_id: tierId, duration_months: duration, extra_days: extra, include_discount: '0' }),
    onSuccess: (response) => {
      const failed = (response.data as { data?: { extra_days_failed?: boolean } }).data?.extra_days_failed;
      toast({ title: failed ? 'Subscription assigned, but extra days failed' : 'Subscription assigned successfully', status: failed ? 'warning' : 'success' });
      onClose();
      onDone();
    },
    onError: (error) => toast({ title: 'Could not assign the subscription', body: axiosMessage(error), status: 'danger' }),
  });
  const tier = options.data?.find((item) => item.id === tierId);

  return (
    <FormModal
      title={t('admin.therapist_details.assign_plan')}
      dialogId="assign-tier-modal"
      open={open}
      locked={save.isPending}
      busy={save.isPending}
      submitLabel="Assign plan"
      onClose={onClose}
      onSubmit={() => save.mutate()}
    >
      <div className="flex flex-col gap-3">
        {options.isError && options.data === undefined ? (
          <ErrorState size="compact" onRetry={() => void options.refetch()} retrying={options.isFetching} />
        ) : (
          <Field id="assign-tier-id" label={t('admin.therapist_details.plan')} required>
            <Select id="assign-tier-id" required value={tierId} onChange={(event) => setTierId(event.target.value)}>
              <option value="">{t('admin.therapist_details.select_a_plan')}</option>
              {(options.data ?? []).map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
            </Select>
          </Field>
        )}
        <Field id="assign-duration" label={t('admin.therapist_details.duration')} required>
          <Select id="assign-duration" required value={duration} onChange={(event) => setDuration(event.target.value)}>
            <option value="">{t('admin.therapist_details.select_a_duration')}</option>
            {(tier?.durations ?? []).map((months) => <option key={months} value={String(months)}>{months}{t('admin.therapist_details.months')}</option>)}
            {tier?.duration_days ? <option value={`d:${tier.duration_days}`}>{tier.duration_days}{t('admin.therapist_details.days')}</option> : null}
          </Select>
        </Field>
        <Field id="assign-extra" label={t('admin.therapist_details.extra_days')}>
          <Input id="assign-extra" inputMode="numeric" value={extra} onChange={(event) => setExtra(event.target.value)} />
        </Field>
      </div>
    </FormModal>
  );
}

function DaysModal({ id, open, onClose, onDone }: { id: string; open: boolean; onClose: () => void; onDone: () => void }) {
  const [days, setDays] = useState('');
  const [notes, setNotes] = useState('');
  const save = useMutation({
    mutationFn: async () => api.post(`/admin/therapists/${encodeURIComponent(id)}/subscription-days`, { days, notes }),
    onSuccess: () => { toast({ title: 'Subscription days added successfully', status: 'success' }); onClose(); onDone(); },
    onError: (error) => toast({ title: 'Could not add subscription days', body: axiosMessage(error), status: 'danger' }),
  });
  return (
    <FormModal title={t('admin.therapist_details.add_days')} dialogId="add-sub-days" open={open} locked={save.isPending} busy={save.isPending} submitLabel="Add days" onClose={onClose} onSubmit={() => save.mutate()}>
      <div className="flex flex-col gap-3">
        <Field id="manual-days" label={t('admin.therapist_details.days_2')} required>
          <Input id="manual-days" required value={days} onChange={(event) => setDays(event.target.value)} />
        </Field>
        <Field id="manual-notes" label={t('admin.therapist_details.notes')}>
          <Textarea id="manual-notes" rows={3} value={notes} onChange={(event) => setNotes(event.target.value)} />
        </Field>
      </div>
    </FormModal>
  );
}

function GiftModal({ id, open, onClose, onDone }: { id: string; open: boolean; onClose: () => void; onDone: () => void }) {
  const [notes, setNotes] = useState('');
  const save = useMutation({
    mutationFn: async () => api.post(`/admin/therapists/${encodeURIComponent(id)}/referral-gift`, { notes }),
    onSuccess: () => { toast({ title: 'Referral gift sent successfully', status: 'success' }); onClose(); onDone(); },
    onError: (error) => toast({ title: 'Could not send the referral gift', body: axiosMessage(error), status: 'danger' }),
  });
  return (
    <FormModal title={t('admin.therapist_details.referral_gift')} dialogId="referral-gift" open={open} locked={save.isPending} busy={save.isPending} submitLabel="Send gift" onClose={onClose} onSubmit={() => save.mutate()}>
      <Field id="gift-notes" label={t('admin.therapist_details.notes')}>
        <Textarea id="gift-notes" rows={3} value={notes} onChange={(event) => setNotes(event.target.value)} />
      </Field>
    </FormModal>
  );
}

function QuotaModal({ id, open, onClose, onDone }: { id: string; open: boolean; onClose: () => void; onDone: () => void }) {
  const [nb, setNb] = useState('');
  const [note, setNote] = useState('');
  const save = useMutation({
    mutationFn: async () => api.post(`/admin/therapists/${encodeURIComponent(id)}/quota`, { type: 'patients', nb, note }),
    onSuccess: () => { toast({ title: 'Quota increase recorded', status: 'success' }); onClose(); onDone(); },
    onError: (error) => toast({ title: 'Could not add the quota increase', body: axiosMessage(error), status: 'danger' }),
  });
  return (
    <FormModal title={t('admin.therapist_details.add_patients')} dialogId="add-quota" open={open} locked={save.isPending} busy={save.isPending} submitLabel="Add patients" onClose={onClose} onSubmit={() => save.mutate()}>
      <div className="flex flex-col gap-3">
        <Field id="quota-nb" label={t('admin.therapist_details.patients')} required>
          <Input id="quota-nb" required value={nb} onChange={(event) => setNb(event.target.value)} />
        </Field>
        <Field id="quota-note" label={t('admin.therapist_details.note')}>
          <Textarea id="quota-note" rows={3} value={note} onChange={(event) => setNote(event.target.value)} />
        </Field>
      </div>
    </FormModal>
  );
}
