import { useState } from 'react';
import { DownloadIcon, Icon, SquarePenIcon, Trash2Icon } from '@/components/common/icons';
import { useSearchParams } from 'react-router-dom';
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
import {
  useAddQuotaIncrease,
  useAddTherapistDays,
  useAssignTherapistPlan,
  useRemoveQuotaIncrease,
  useResendTherapistActivation,
  useSendReferralGift,
  useSetTherapistActive,
  useStartTherapistExport,
  useTherapist,
  useTherapistActivity,
  useTherapistFormOptions,
  useTherapistQuota,
  useTherapistSubscriptions,
  useUpdateTherapist,
  type QuotaRow,
  type SubscriptionHistoryRow,
  type TherapistDetail,
} from '../../lib/api/admin/therapists';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';

type Tab = 'profile' | 'subscription' | 'quota' | 'activity';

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
  const [tab, setTab] = useState<Tab>('profile');
  const [editOpen, setEditOpen] = useState(false);
  const [exportOpen, setExportOpen] = useState(false);

  const detail = useTherapist(id);

  const row = detail.data;
  usePageMeta({
    title: row?.name || t('admin.therapist_details.therapist_details'),
    breadcrumbs: [
      { url: '/admin-dashboard/therapists', label: t('admin.therapist_details.therapists') },
      { url: null, label: row?.name || t('admin.therapist_details.therapist') },
    ],
  });

  const toggle = useSetTherapistActive();

  const resend = useResendTherapistActivation(id);

  const startExport = useStartTherapistExport(id);

  if (id === '') {
    return <Page><p>{t('admin.therapist_details.therapist_not_found')}</p></Page>;
  }
  const exportStatus = row?.export.status ?? null;
  const exportBusy = exportStatus === 'pending' || exportStatus === 'generating';

  return (
    <Page>
      <DetailHeader
        avatar={<Avatar alt={row?.name ?? ''} fallback={row?.initials ?? '?'} />}
        title={row?.name ?? t('admin.therapist_details.therapist')}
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
              <Button variant="secondary" disabled={resend.isPending} busy={resend.isPending} busyLabel={t('admin.therapist_details.sending')} onClick={() => resend.mutate()}>{t('admin.therapist_details.resend_activation_link')}</Button>
            ) : null}
            <Button type="button" variant="secondary" disabled={exportBusy} icon={<Icon icon={DownloadIcon} />} onClick={() => setExportOpen(true)}>
              {exportBusy ? t('admin.therapist_details.export_in_progress') : t('admin.therapist_details.export_data')}
            </Button>
            <Switch checked={row.is_active} disabled={toggle.isPending} label={row.is_active ? t('admin.therapist_details.active') : t('admin.therapist_details.inactive')} onChange={(checked) => toggle.mutate({ id, active: checked })} />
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
            <StatCard loading={detail.isPending} label={t('admin.therapist_details.total_patients')} value={row?.total_patients ?? '—'} />
            <StatCard loading={detail.isPending} label={t('admin.therapist_details.current_plan')} value={row?.subscription_plan || '—'} />
          </StatGrid>

          <Tabs
            label={t('admin.therapist_details.therapist_detail_sections')}
            value={tab}
            onChange={(next) => setTab(next as Tab)}
            tabs={[
              { id: 'profile', label: t('admin.therapist_details.profile') },
              { id: 'subscription', label: t('admin.therapist_details.subscription') },
              { id: 'quota', label: t('admin.therapist_details.quota') },
              { id: 'activity', label: t('admin.therapist_details.activity') },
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
        subtitle={t('admin.therapist_details.we_ll_email_you_when_the_file_is')}
        dialogId="export-clinician-data"
        open={exportOpen}
        locked={startExport.isPending}
        onClose={() => { if (!startExport.isPending) setExportOpen(false); }}
        onConfirm={() => startExport.mutate(undefined, { onError: () => void detail.refetch(), onSettled: () => setExportOpen(false) })}
        confirmLabel={t('admin.therapist_details.start_export')}
        busy={startExport.isPending}
        busyLabel={t('admin.therapist_details.starting')}
        confirmDisabled={startExport.isPending}
      >
        <p>{t('admin.therapist_details.export_this_therapist_s_data_you_ll_get_a')}</p>
      </ConfirmModal>
    </Page>
  );
}

function ProfilePanel({ row }: { row: TherapistDetail }) {
  return (
    <Card title={t('admin.therapist_details.information')}>
      <DescriptionList
        items={[
          {
            label: t('admin.therapist_details.contact_info'),
            value: (
              <span className="flex flex-col gap-1">
                <span>{row.email}</span>
                <span>{t('admin.therapist_details.official_email_for_account_and_verification')}</span>
              </span>
            ),
          },
          { label: t('admin.therapist_details.phone_number'), value: row.phone_display },
          { label: t('admin.therapist_details.registration_date'), value: row.registration_date || '—' },
          { label: t('admin.therapist_details.last_login'), value: row.last_login_at },
          { label: t('admin.therapist_details.specialty_category'), value: row.specialty || '—' },
          { label: t('admin.therapist_details.password'), value: row.has_known_password ? '••••••••' : 'Not set' },
        ]}
      />
    </Card>
  );
}

function SubscriptionPanel({ id, row }: { id: string; row: TherapistDetail }) {
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('all');
  const [planOpen, setPlanOpen] = useState(false);
  const [daysOpen, setDaysOpen] = useState(false);
  const [giftOpen, setGiftOpen] = useState(false);

  const query = useTherapistSubscriptions(id, { page, search, status });

  const history = query.data?.history;
  const historyRows = history?.data ?? [];

  const columns: DataTableColumn<SubscriptionHistoryRow>[] = [
    { key: 'plan', header: t('admin.therapist_details.plan'), render: (item) => textOf(item.plan_name) },
    { key: 'duration', header: t('admin.therapist_details.duration'), render: (item) => String(item.duration ?? '') },
    { key: 'price', header: t('admin.therapist_details.price'), render: (item) => String(item.total_price ?? '') },
    { key: 'status', header: t('admin.therapist_details.status'), render: (item) => String(item.status_label ?? '') },
    { key: 'created', header: t('admin.therapist_details.created'), render: (item) => String(item.created_at ?? '') },
  ];

  return (
    <div className="flex flex-col gap-4">
      <Card title={t('admin.therapist_details.subscription')}>
        <DescriptionList
          items={[
            { label: t('admin.therapist_details.current_plan'), value: row.subscription_plan || '—' },
            { label: t('admin.therapist_details.renewal_date'), value: row.renewal_date || '—' },
            {
              label: t('admin.therapist_details.status'),
              value: row.subscription_status !== '' ? <Badge tone={subTone(row.subscription_status)}>{row.subscription_status}</Badge> : '—',
            },
            { label: t('admin.therapist_details.ends'), value: row.subscription_ends_at_human || row.subscription_ends_at || '—' },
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
                  { value: 'all', label: t('admin.therapist_details.all_statuses') },
                  { value: 'active', label: t('admin.therapist_details.active') },
                  { value: 'expired', label: t('admin.therapist_details.expired') },
                  { value: 'cancelled', label: t('admin.therapist_details.cancelled') },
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

      <PlanModal id={id} open={planOpen} onClose={() => setPlanOpen(false)} />
      <DaysModal id={id} open={daysOpen} onClose={() => setDaysOpen(false)} />
      <GiftModal id={id} open={giftOpen} onClose={() => setGiftOpen(false)} />
    </div>
  );
}

function QuotaPanel({ id, row }: { id: string; row: TherapistDetail }) {
  const [page, setPage] = useState(1);
  const [open, setOpen] = useState(false);
  const [pending, setPending] = useState<{ id: string; label: string } | null>(null);
  const query = useTherapistQuota(id, page);
  const remove = useRemoveQuotaIncrease(id);

  const rows = query.data?.limits.data ?? [];
  const columns: DataTableColumn<QuotaRow>[] = [
    { key: 'type', header: t('admin.therapist_details.type'), render: (limit) => limit.type_label },
    { key: 'amount', header: t('admin.therapist_details.amount'), render: (limit) => limit.amount },
    { key: 'created', header: t('admin.therapist_details.created'), render: (limit) => limit.created_at },
    {
      key: 'actions',
      header: t('admin.therapist_details.actions'),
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
        subtitle={t('admin.therapist_details.manually_increase_the_therapist_s_patient_limit_each')}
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

      <QuotaModal id={id} open={open} onClose={() => setOpen(false)} />
      <ConfirmModal
        title={t('admin.therapist_details.remove_quota_increase')}
        dialogId="remove-quota-increase"
        open={pending !== null}
        locked={remove.isPending}
        onClose={() => setPending(null)}
        onConfirm={() => { if (pending) remove.mutate(pending.id, { onSuccess: () => setPending(null) }); }}
        confirmLabel={t('admin.therapist_details.remove')}
        busy={remove.isPending}
        busyLabel={t('admin.therapist_details.removing')}
        confirmDisabled={remove.isPending}
        variant="alert"
      >
        <p>{t('admin.therapist_details.remove_the')}<strong>{pending?.label}</strong>{t('admin.therapist_details.increase')}</p>
      </ConfirmModal>
    </div>
  );
}

function ActivityPanel({ id, row }: { id: string; row: TherapistDetail }) {
  const [period, setPeriod] = useState('monthly');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [applied, setApplied] = useState({ from: '', to: '' });
  const query = useTherapistActivity(id, period, applied);

  const periodValue = applied.from !== '' && applied.to !== '' ? 'custom' : period;

  return (
    <Card title={t('admin.therapist_details.whatsapp_usage')} subtitle={t('admin.therapist_details.patient_facing_activation_links_and_appointment_reminders_sent')}>
      <div className="flex flex-col gap-4">
        <p>{query.data?.period_label ?? t('admin.therapist_details.this_month')}</p>
        <DescriptionList
          items={[
            { label: t('admin.therapist_details.reminder_timing'), value: row.reminder_mode_label },
            ...(row.reminder_mode === 'fixed_time' ? [{ label: t('admin.therapist_details.reminder_time'), value: row.reminder_time_label || '—' }] : []),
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
            { value: 'daily', label: t('admin.therapist_details.day') },
            { value: 'weekly', label: t('admin.therapist_details.week') },
            { value: 'monthly', label: t('admin.therapist_details.month') },
            { value: 'yearly', label: t('admin.therapist_details.year') },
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
            <StatCard loading={query.isPending} label={t('admin.therapist_details.activation')} value={query.data?.activation ?? 0} />
            <StatCard loading={query.isPending} label={t('admin.therapist_details.reminders')} value={query.data?.reminders ?? 0} />
            <StatCard loading={query.isPending} label={t('admin.therapist_details.total')} value={query.data?.total ?? 0} />
          </StatGrid>
        )}
      </div>
    </Card>
  );
}

function EditModal({ id, row, open, onClose }: { id: string; row: TherapistDetail; open: boolean; onClose: () => void }) {
  const [fields, setFields] = useState({ ...row.edit, password: '', password_confirmation: '' });
  const [synced, setSynced] = useState<{ open: boolean; row: TherapistDetail } | null>(null);
  if (synced === null || synced.open !== open || synced.row !== row) {
    setSynced({ open, row });
    if (open) setFields({ ...row.edit, password: '', password_confirmation: '' });
  }
  const options = useTherapistFormOptions(open);
  const save = useUpdateTherapist(id);
  const errors = save.fieldErrors;
  const close = () => {
    save.reset();
    onClose();
  };

  return (
    <FormModal
      title={t('admin.therapist_details.edit_therapist')}
      dialogId="edit-clinician-modal"
      open={open}
      locked={save.isPending}
      busy={save.isPending}
      busyLabel={t('admin.therapist_details.saving')}
      submitLabel={t('admin.therapist_details.save_changes')}
      onClose={close}
      onSubmit={() => save.mutate(fields, { onSuccess: onClose })}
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
        {options.isError && options.data === undefined ? (
          <ErrorState size="compact" onRetry={() => void options.refetch()} retrying={options.isFetching} />
        ) : (
          <Field id="et-phone" label={t('admin.therapist_details.phone')} required error={errors.phone}>
            <PhoneCountryInput id="et-phone" options={options.data?.phone_countries ?? []} value={fields.phone} onChange={(phone) => setFields({ ...fields, phone })} blurSync error={errors.phone} />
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

function PlanModal({ id, open, onClose }: { id: string; open: boolean; onClose: () => void }) {
  const [tierId, setTierId] = useState('');
  const [duration, setDuration] = useState('');
  const [extra, setExtra] = useState('');
  const options = useTherapistFormOptions(open);
  const save = useAssignTherapistPlan(id);
  const submit = () => save.mutate({ plan_id: tierId, duration_months: duration, extra_days: extra }, {
    onSuccess: (result) => {
      if (result.data.extra_days_failed) toast({ title: t('admin.therapist_details.subscription_assigned_but_extra_days_failed'), status: 'warning' });
      onClose();
    },
  });
  const tier = options.data?.plans.find((item) => item.id === tierId);

  return (
    <FormModal
      title={t('admin.therapist_details.assign_plan')}
      dialogId="assign-tier-modal"
      open={open}
      locked={save.isPending}
      busy={save.isPending}
      submitLabel={t('admin.therapist_details.assign_plan')}
      onClose={onClose}
      onSubmit={submit}
    >
      <div className="flex flex-col gap-3">
        {options.isError && options.data === undefined ? (
          <ErrorState size="compact" onRetry={() => void options.refetch()} retrying={options.isFetching} />
        ) : (
          <Field id="assign-tier-id" label={t('admin.therapist_details.plan')} required>
            <Select id="assign-tier-id" required value={tierId} onChange={(event) => setTierId(event.target.value)}>
              <option value="">{t('admin.therapist_details.select_a_plan')}</option>
              {(options.data?.plans ?? []).map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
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

function DaysModal({ id, open, onClose }: { id: string; open: boolean; onClose: () => void }) {
  const [days, setDays] = useState('');
  const [notes, setNotes] = useState('');
  const save = useAddTherapistDays(id);
  return (
    <FormModal title={t('admin.therapist_details.add_days')} dialogId="add-sub-days" open={open} locked={save.isPending} busy={save.isPending} submitLabel={t('admin.therapist_details.add_days')} onClose={onClose} onSubmit={() => save.mutate({ days, notes }, { onSuccess: onClose })}>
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

function GiftModal({ id, open, onClose }: { id: string; open: boolean; onClose: () => void }) {
  const [notes, setNotes] = useState('');
  const save = useSendReferralGift(id);
  return (
    <FormModal title={t('admin.therapist_details.referral_gift')} dialogId="referral-gift" open={open} locked={save.isPending} busy={save.isPending} submitLabel={t('admin.therapist_details.send_gift')} onClose={onClose} onSubmit={() => save.mutate({ notes }, { onSuccess: onClose })}>
      <Field id="gift-notes" label={t('admin.therapist_details.notes')}>
        <Textarea id="gift-notes" rows={3} value={notes} onChange={(event) => setNotes(event.target.value)} />
      </Field>
    </FormModal>
  );
}

function QuotaModal({ id, open, onClose }: { id: string; open: boolean; onClose: () => void }) {
  const [nb, setNb] = useState('');
  const [note, setNote] = useState('');
  const save = useAddQuotaIncrease(id);
  return (
    <FormModal title={t('admin.therapist_details.add_patients')} dialogId="add-quota" open={open} locked={save.isPending} busy={save.isPending} submitLabel={t('admin.therapist_details.add_patients')} onClose={onClose} onSubmit={() => save.mutate({ nb, note }, { onSuccess: onClose })}>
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
