import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { isAxiosError } from 'axios';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Button } from '../../components/ui/Button';
import { Input } from '../../components/form/Input';
import { Select } from '../../components/form/Select';
import { Switch } from '../../components/form/Switch';
import { Textarea } from '../../components/form/Textarea';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { FormModal } from '../../components/modal/FormModal';
import { PhoneCountryInput } from '../../components/form/PhoneCountryInput';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { Icon } from '../../components/ui/Icon';
import { PageFrame } from '../../components/ui/PageFrame';
import { PaginationFooter } from '../../components/ui/PaginationFooter';
import { api } from '../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import type { PhoneCountryOption } from '../../lib/phone';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';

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
    return <PageFrame><p className="therapist-details">Therapist not found.</p></PageFrame>;
  }

  const exportStatus = row?.export.status ?? null;
  const exportBusy = exportStatus === 'pending' || exportStatus === 'generating';
  const subscriptionVariant = row?.subscription_status === 'Active' ? 'success' : row?.subscription_status === 'Trial' || row?.subscription_status === 'None' ? 'neutral' : 'danger';

  return (
    <PageFrame>
      <div className="therapist-details">
        <nav className="fi-breadcrumbs" aria-label="Breadcrumb">
          <PanelLink to="/admin-dashboard/therapists">Therapists</PanelLink>
          <span aria-hidden="true"> / </span>
          <span>{row?.name}</span>
        </nav>

        <AdminPageHeader
          title={row ? `${row.name} - react` : 'Therapist - react'}
          subtitle={row?.email ?? ''}
          leading={<div className="therapist-details__avatar" aria-hidden="true">{row?.initials}</div>}
          meta={row && (
            <>
              <span className={`admin-dashboard__badge admin-dashboard__badge--${row.is_active ? 'success' : 'danger'}`} title="Account status">{row.account_status}</span>
              {row.subscription_plan !== '' && row.subscription_status !== '' && (
                <span className={`admin-dashboard__badge admin-dashboard__badge--${subscriptionVariant}`} title="Subscription">{row.subscription_plan} · {row.subscription_status}</span>
              )}
            </>
          )}
          actions={row && (
            <div className="therapist-details__quick-actions" aria-label="Quick actions">
              <Button type="button" variant="secondary" icon={<Icon name="pencil" className="pcd-icon pcd-icon--sm" />} onClick={() => setEditOpen(true)}>Edit therapist</Button>
              {row.can_resend_activation && (
                <Button variant="secondary" disabled={resend.isPending} busy={resend.isPending} busyLabel="Sending…" onClick={() => resend.mutate()}>
                  Resend activation link
                </Button>
              )}
              <Button type="button" variant="secondary" disabled={exportBusy} icon={<Icon name="download" className="pcd-icon pcd-icon--sm" />} onClick={() => setExportOpen(true)}>{exportBusy ? 'Export in progress…' : 'Export data'}</Button>
              <div className="therapist-details__account-toggle">
                <span className="therapist-details__account-toggle-label">Active</span>
                <Switch checked={row.is_active} disabled={toggle.isPending} label={row.is_active ? 'On' : 'Off'} onChange={(checked) => toggle.mutate(checked)} />
              </div>
            </div>
          )}
        />

        {row && exportStatus === 'generating' && (
          <div className="therapist-details__export-progress" aria-label="Export progress">
            <span className="therapist-details__export-progress-label">
              <strong className="therapist-details__export-progress-percent">{row.export.progress_percent ?? 0}%</strong>
              {row.export.current_step ? ` — ${row.export.current_step}` : ''}
            </span>
            <div className="therapist-details__export-progress-track">
              <div className="therapist-details__export-progress-fill therapist-details__export-progress-fill--active" style={{ width: `${row.export.progress_percent ?? 0}%` }} />
            </div>
          </div>
        )}

        <section className="therapist-details__overview" aria-label="Overview cards">
          <article className="therapist-details__overview-card">
            <p className="therapist-details__overview-label">Total patients</p>
            <p className="therapist-details__overview-value">{row?.total_patients ?? '—'}</p>
          </article>
          <article className="therapist-details__overview-card">
            <p className="therapist-details__overview-label">Current plan</p>
            <p className="therapist-details__overview-value">{row?.subscription_plan || '—'}</p>
          </article>
        </section>

        <nav className="therapist-details__tabs" role="tablist" aria-label="Therapist detail sections">
          {(['profile', 'subscription', 'quota', 'activity'] as const).map((key) => (
            <Button
              key={key}
              type="button"
              id={`td-tab-${key}`}
              variant={tab === key ? 'primary' : 'secondary'}
              aria-pressed={tab === key}
              onClick={() => setTab(key)}
            >
              {key[0].toUpperCase() + key.slice(1)}
            </Button>
          ))}
        </nav>

        {row && tab === 'profile' && <ProfilePanel row={row} />}
        {row && tab === 'subscription' && <SubscriptionPanel id={id} row={row} />}
        {row && tab === 'quota' && <QuotaPanel id={id} row={row} />}
        {row && tab === 'activity' && <ActivityPanel id={id} row={row} />}

        {row && <EditModal id={id} row={row} open={editOpen} onClose={() => setEditOpen(false)} />}

        <ConfirmModal
          title="Export therapist data?"
          subtitle="We'll email you when the file is ready."
          dialogId="export-therapist"
          open={exportOpen}
          locked={startExport.isPending}
          onClose={() => { if (!startExport.isPending) setExportOpen(false); }}
           onConfirm={() => startExport.mutate()} confirmLabel="Start export" busy={startExport.isPending} busyLabel="Starting…" confirmDisabled={startExport.isPending}
        >
          <p className="tm-confirm-text">Export this therapist&apos;s data. You&apos;ll get a notification when the file is ready.</p>
        </ConfirmModal>
      </div>
    </PageFrame>
  );
}

function ProfilePanel({ row }: { row: Detail }) {
  return (
    <div id="td-panel-profile" className="therapist-details__tab-panel" role="tabpanel">
      <article className="therapist-details__section-card">
        <h2 className="therapist-details__section-title">Information</h2>
        <div className="therapist-details__kv-grid">
          <Kv label="Contact info" value={row.email} sub="Official email for account and verification communication." />
          <Kv label="Phone number" value={row.phone_display} />
          <Kv label="Registration date" value={row.registration_date || '—'} />
          <Kv label="Last login" value={row.last_login_at} />
          <Kv label="Specialty / category" value={row.specialty || '—'} />
          <Kv label="Password" value={row.has_known_password ? '••••••••' : 'Not set'} />
        </div>
      </article>
    </div>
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
        await api.get<{ data: { history: { data: Array<Record<string, unknown>>; meta: Meta }; validity_days: { data: Array<Record<string, string>>; meta: Meta } } }>(
          `/admin/therapists/${encodeURIComponent(id)}/subscriptions`,
          { params: { page, search, status } },
        )
      ).data.data,
  });

  const refresh = () => {
    void queryClient.invalidateQueries({ queryKey: ['admin', 'therapist', id] });
  };

  const variant = row.subscription_status === 'Active' ? 'success' : row.subscription_status === 'None' ? 'neutral' : 'danger';
  const history = query.data?.history;

  return (
    <div id="td-panel-subscription" className="therapist-details__tab-panel" role="tabpanel">
      <article className="therapist-details__section-card therapist-details__section-card--subscription">
        <h2 className="therapist-details__section-title">Subscription</h2>
        <div className="therapist-details__sub-grid">
          <Kv label="Current plan" value={row.subscription_plan || '—'} />
          <Kv label="Renewal date" value={row.renewal_date || '—'} />
          <div className="therapist-details__kv">
            <p className="therapist-details__kv-label">Status</p>
            <p className="therapist-details__kv-value">
              {row.subscription_status !== '' ? <span className={`admin-dashboard__badge admin-dashboard__badge--${variant}`}>{row.subscription_status}</span> : '—'}
            </p>
          </div>
        </div>
        <article className={`therapist-details__sub-end therapist-details__sub-end--in-card therapist-details__sub-end--${row.subscription_ends_state}`}>
          <p className="therapist-details__kv-label">Ends</p>
          <p className="therapist-details__kv-value">{row.subscription_ends_at_human || row.subscription_ends_at || '—'}</p>
        </article>
      </article>

      <section className="therapist-details__subscription-actions" aria-label="Subscription actions">
        <div className="therapist-details__subscription-actions-buttons">
          <Button type="button" variant="primary" onClick={() => setPlanOpen(true)}>Assign plan</Button>
          <Button type="button" variant="secondary" onClick={() => setDaysOpen(true)}>Add days</Button>
          <Button type="button" variant="secondary" onClick={() => setGiftOpen(true)}>Referral gift</Button>
        </div>
      </section>

      <section className="therapist-details__section-card" aria-label="Subscription history">
        <h2 className="therapist-details__section-title">History</h2>
        <div className="therapists-page__filter-actions">
          <Input placeholder="Search" value={search} onChange={(event) => { setSearch(event.target.value); setPage(1); }} />
          <Select value={status} onChange={(event) => { setStatus(event.target.value); setPage(1); }}>
            <option value="all">All statuses</option>
            <option value="active">Active</option>
            <option value="expired">Expired</option>
            <option value="cancelled">Cancelled</option>
          </Select>
        </div>
        <table className="therapists-page__table">
          <thead><tr><th>Plan</th><th>Duration</th><th>Price</th><th>Status</th><th>Created</th></tr></thead>
          <tbody>
            {(history?.data ?? []).map((item) => (
              <tr key={String(item.id)}>
                <td>{textOf(item.plan_name)}</td>
                <td>{String(item.duration ?? '')}</td>
                <td>{String(item.total_price ?? '')}</td>
                <td>{String(item.status_label ?? '')}</td>
                <td>{String(item.created_at ?? '')}</td>
              </tr>
            ))}
          </tbody>
        </table>
        {history && (
          <PaginationFooter
            total={history.meta.total}
            perPage={history.meta.per_page}
            currentPage={history.meta.current_page}
            hasMore={history.meta.current_page < history.meta.last_page}
            hasPrev={history.meta.current_page > 1}
            label="subscriptions"
            onNext={() => setPage((current) => current + 1)}
            onPrev={() => setPage((current) => Math.max(1, current - 1))}
          />
        )}
      </section>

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
      (await api.get<{ data: { limits: { data: Array<{ id: string; type_label: string; amount: string; created_at: string }>; meta: Meta } } }>(`/admin/therapists/${encodeURIComponent(id)}/quota`, { params: { page } })).data.data,
  });
  const remove = useMutation({
    mutationFn: async (limitId: string) => api.delete(`/admin/therapists/${encodeURIComponent(id)}/quota/${encodeURIComponent(limitId)}`),
    onSuccess: () => {
      toast({ title: 'Quota increase removed', status: 'success' });
      setPending(null);
      void queryClient.invalidateQueries({ queryKey: ['admin', 'therapist', id] });
    },
    onError: (error) => toast({ title: 'Could not remove the quota increase', body: axiosMessage(error), status: 'danger' }),
  });

  return (
    <div id="td-panel-quota" className="therapist-details__tab-panel" role="tabpanel">
      <article className="therapist-details__section-card">
        <h2 className="therapist-details__section-title">Storage</h2>
        <p className="therapist-details__kv-value">{row.storage.used_label}</p>
        <p className="therapist-details__kv-sub">{row.storage.file_count} files · {row.storage.remaining_label} remaining</p>
      </article>
      <section className="therapist-details__subscription-actions">
        <div className="therapist-details__subscription-actions-head">
          <div>
            <h2 className="therapist-details__section-title">Patient quota</h2>
            <p className="therapist-details__subscription-actions-hint">Manually increase the therapist&apos;s patient limit. Each addition is recorded in the quota history below.</p>
          </div>
          <Button type="button" variant="secondary" onClick={() => setOpen(true)}>Add patients</Button>
        </div>
        <p className="tsd-stat-label">Patient limit</p>
        <p className="tsd-stat-value">{row.patient_limit_breakdown}</p>
        <table className="therapists-page__table">
          <thead><tr><th>Type</th><th>Amount</th><th>Created</th><th /></tr></thead>
          <tbody>
            {(query.data?.limits.data ?? []).map((limit) => (
              <tr key={limit.id}>
                <td>{limit.type_label}</td>
                <td>{limit.amount}</td>
                <td>{limit.created_at}</td>
                <td><Button type="button" variant="danger" aria-label="Remove" icon={<Icon name="trash" className="pcd-icon" />} onClick={() => setPending({ id: limit.id, label: limit.amount })} /></td>
              </tr>
            ))}
          </tbody>
        </table>
        {query.data && (
          <PaginationFooter
            total={query.data.limits.meta.total}
            perPage={query.data.limits.meta.per_page}
            currentPage={query.data.limits.meta.current_page}
            hasMore={query.data.limits.meta.current_page < query.data.limits.meta.last_page}
            hasPrev={query.data.limits.meta.current_page > 1}
            label="quota increases"
            onNext={() => setPage((current) => current + 1)}
            onPrev={() => setPage((current) => Math.max(1, current - 1))}
          />
        )}
      </section>
      <QuotaModal id={id} open={open} onClose={() => setOpen(false)} onDone={() => void queryClient.invalidateQueries({ queryKey: ['admin', 'therapist', id] })} />
      <ConfirmModal title="Remove quota increase?" dialogId="remove-quota" open={pending !== null} locked={remove.isPending} onClose={() => setPending(null)}  onConfirm={() => pending && remove.mutate(pending.id)} confirmLabel="Remove" busy={remove.isPending} busyLabel="Removing…" confirmDisabled={remove.isPending} variant="danger">
        <p className="tm-confirm-text">Remove the <strong className="tm-confirm-name">{pending?.label}</strong> increase?</p>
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

  return (
    <div id="td-panel-activity" className="therapist-details__tab-panel" role="tabpanel">
      <article className="therapist-details__section-card therapist-details__section-card--whatsapp" aria-label="Patient-facing WhatsApp usage">
        <div className="therapist-details__whatsapp-head">
          <div>
            <h2 className="therapist-details__section-title">WhatsApp usage</h2>
            <p className="therapist-details__whatsapp-subtitle">Patient-facing activation links and appointment reminders sent on behalf of this therapist.</p>
          </div>
          <p className="therapist-details__whatsapp-period">{query.data?.period_label ?? 'This month'}</p>
        </div>
        <div className="therapist-details__whatsapp-preference">
          <p className="therapist-details__whatsapp-preference-label">Reminder timing</p>
          <p className="therapist-details__whatsapp-preference-mode">{row.reminder_mode_label}</p>
          {row.reminder_mode === 'fixed_time' && <p className="therapist-details__whatsapp-preference-time-value">{row.reminder_time_label || '—'}</p>}
        </div>
        <div className="therapist-details__whatsapp-period-pills" role="group">
          {[['daily', 'Day'], ['weekly', 'Week'], ['monthly', 'Month'], ['yearly', 'Year']].map(([value, label]) => (
            <Button key={value} type="button" variant={period === value && applied.from === '' ? 'primary' : 'secondary'} aria-pressed={period === value && applied.from === ''} onClick={() => { setPeriod(value); setApplied({ from: '', to: '' }); setFrom(''); setTo(''); }}>
              {label}
            </Button>
          ))}
        </div>
        <div className="therapists-page__filter-actions">
          <Input type="date" value={from} onChange={(event) => setFrom(event.target.value)} />
          <Input type="date" value={to} onChange={(event) => setTo(event.target.value)} />
          <Button type="button" variant="secondary" onClick={() => setApplied({ from, to })}>Apply</Button>
        </div>
        <div className="therapist-details__overview">
          <article className="therapist-details__overview-card"><p className="therapist-details__overview-label">Activation</p><p className="therapist-details__overview-value">{query.data?.activation ?? 0}</p></article>
          <article className="therapist-details__overview-card"><p className="therapist-details__overview-label">Reminders</p><p className="therapist-details__overview-value">{query.data?.reminders ?? 0}</p></article>
          <article className="therapist-details__overview-card"><p className="therapist-details__overview-label">Total</p><p className="therapist-details__overview-value">{query.data?.total ?? 0}</p></article>
        </div>
      </article>
    </div>
  );
}

function EditModal({ id, row, open, onClose }: { id: string; row: Detail; open: boolean; onClose: () => void }) {
  const queryClient = useQueryClient();
  const [fields, setFields] = useState({ ...row.edit, password: '', password_confirmation: '' });
  const [errors, setErrors] = useState<Record<string, string>>({});
  useEffect(() => {
    if (open) setFields({ ...row.edit, password: '', password_confirmation: '' });
  }, [open, row]);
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
    <FormModal title="Edit therapist" dialogId="edit-therapist-modal" open={open} locked={save.isPending} onClose={onClose}>
      <form className="tm-form-body" onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) save.mutate(); }}>
        <label className="tm-label" htmlFor="et-first-name">First name <span className="tm-required">*</span></label>
        <Input id="et-first-name" required value={fields.first_name} onChange={(event) => setFields({ ...fields, first_name: event.target.value })} />
        {errors.first_name && <span className="tm-error">{errors.first_name}</span>}
        <label className="tm-label" htmlFor="et-last-name">Last name <span className="tm-required">*</span></label>
        <Input id="et-last-name" required value={fields.last_name} onChange={(event) => setFields({ ...fields, last_name: event.target.value })} />
        <label className="tm-label" htmlFor="et-email">Email</label>
        <Input id="et-email" type="email" value={fields.email} onChange={(event) => setFields({ ...fields, email: event.target.value })} />
        {errors.email && <span className="tm-error">{errors.email}</span>}
        <label className="tm-label" htmlFor="et-phone">Phone <span className="tm-required">*</span></label>
        <PhoneCountryInput id="et-phone" options={countries.data ?? []} value={fields.phone} onChange={(phone) => setFields({ ...fields, phone })} blurSync error={errors.phone} />
        <label className="tm-label" htmlFor="et-license">License number</label>
        <Input id="et-license" value={fields.license_nb} onChange={(event) => setFields({ ...fields, license_nb: event.target.value })} />
        <label className="tm-label" htmlFor="et-clinic">Clinic address</label>
        <Input id="et-clinic" value={fields.clinic_address} onChange={(event) => setFields({ ...fields, clinic_address: event.target.value })} />
        <label className="tm-label" htmlFor="et-password">New password</label>
        <Input id="et-password" type="password" value={fields.password} onChange={(event) => setFields({ ...fields, password: event.target.value })} />
        {errors.password && <span className="tm-error">{errors.password}</span>}
        <label className="tm-label" htmlFor="et-password-confirmation">Confirm password</label>
        <Input id="et-password-confirmation" type="password" value={fields.password_confirmation} onChange={(event) => setFields({ ...fields, password_confirmation: event.target.value })} />
        <div className="tm-footer">
          <Button type="button" variant="secondary" onClick={onClose}>Cancel</Button>
          <Button type="submit" variant="primary" busy={save.isPending} busyLabel="Saving…">Save changes</Button>
        </div>
      </form>
    </FormModal>
  );
}

function PlanModal({ id, open, onClose, onDone }: { id: string; open: boolean; onClose: () => void; onDone: () => void }) {
  const [planId, setPlanId] = useState('');
  const [duration, setDuration] = useState('');
  const [extra, setExtra] = useState('');
  const options = useQuery({
    queryKey: queryKeys.admin.therapistOptions,
    enabled: open,
    queryFn: async () => (await api.get<{ data: { plans: Array<{ id: string; name: string; durations: number[]; duration_days: number | null }> } }>('/admin/therapists/options')).data.data.plans,
  });
  const save = useMutation({
    mutationFn: async () => api.post(`/admin/therapists/${encodeURIComponent(id)}/subscriptions`, { plan_id: planId, duration_months: duration, extra_days: extra, include_discount: '0' }),
    onSuccess: (response) => {
      const failed = (response.data as { data?: { extra_days_failed?: boolean } }).data?.extra_days_failed;
      toast({ title: failed ? 'Subscription assigned, but extra days failed' : 'Subscription assigned successfully', status: failed ? 'warning' : 'success' });
      onClose();
      onDone();
    },
    onError: (error) => toast({ title: 'Could not assign the subscription', body: axiosMessage(error), status: 'danger' }),
  });
  const plan = options.data?.find((item) => item.id === planId);

  return (
    <FormModal title="Assign plan" dialogId="assign-plan" open={open} locked={save.isPending} onClose={onClose}>
      <form className="tm-form-body" onSubmit={(event) => { event.preventDefault(); save.mutate(); }}>
        <label className="tm-label" htmlFor="assign-plan-id">Plan</label>
        <Select id="assign-plan-id" required value={planId} onChange={(event) => setPlanId(event.target.value)}>
          <option value="">Select a plan</option>
          {(options.data ?? []).map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
        </Select>
        <label className="tm-label" htmlFor="assign-duration">Duration</label>
        <Select id="assign-duration" required value={duration} onChange={(event) => setDuration(event.target.value)}>
          <option value="">Select a duration</option>
          {(plan?.durations ?? []).map((months) => <option key={months} value={String(months)}>{months} months</option>)}
          {plan?.duration_days ? <option value={`d:${plan.duration_days}`}>{plan.duration_days} days</option> : null}
        </Select>
        <label className="tm-label" htmlFor="assign-extra">Extra days</label>
        <Input id="assign-extra" inputMode="numeric" value={extra} onChange={(event) => setExtra(event.target.value)} />
        <div className="tm-footer">
          <Button type="button" variant="secondary" onClick={onClose}>Cancel</Button>
          <Button type="submit" variant="primary" disabled={save.isPending}>Assign plan</Button>
        </div>
      </form>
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
    <FormModal title="Add days" dialogId="add-days" open={open} locked={save.isPending} onClose={onClose}>
      <form className="tm-form-body" onSubmit={(event) => { event.preventDefault(); save.mutate(); }}>
        <label className="tm-label" htmlFor="manual-days">Days</label>
        <Input id="manual-days" required value={days} onChange={(event) => setDays(event.target.value)} />
        <label className="tm-label" htmlFor="manual-notes">Notes</label>
        <Textarea id="manual-notes" rows={3} value={notes} onChange={(event) => setNotes(event.target.value)} />
        <div className="tm-footer">
          <Button type="button" variant="secondary" onClick={onClose}>Cancel</Button>
          <Button type="submit" variant="primary" disabled={save.isPending}>Add days</Button>
        </div>
      </form>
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
    <FormModal title="Referral gift" dialogId="referral-gift" open={open} locked={save.isPending} onClose={onClose}>
      <form className="tm-form-body" onSubmit={(event) => { event.preventDefault(); save.mutate(); }}>
        <label className="tm-label" htmlFor="gift-notes">Notes</label>
        <Textarea id="gift-notes" rows={3} value={notes} onChange={(event) => setNotes(event.target.value)} />
        <div className="tm-footer">
          <Button type="button" variant="secondary" onClick={onClose}>Cancel</Button>
          <Button type="submit" variant="primary" disabled={save.isPending}>Send gift</Button>
        </div>
      </form>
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
    <FormModal title="Add patients" dialogId="add-quota" open={open} locked={save.isPending} onClose={onClose}>
      <form className="tm-form-body" onSubmit={(event) => { event.preventDefault(); save.mutate(); }}>
        <label className="tm-label" htmlFor="quota-nb">Patients</label>
        <Input id="quota-nb" required value={nb} onChange={(event) => setNb(event.target.value)} />
        <label className="tm-label" htmlFor="quota-note">Note</label>
        <Textarea id="quota-note" rows={3} value={note} onChange={(event) => setNote(event.target.value)} />
        <div className="tm-footer">
          <Button type="button" variant="secondary" onClick={onClose}>Cancel</Button>
          <Button type="submit" variant="primary" disabled={save.isPending}>Add patients</Button>
        </div>
      </form>
    </FormModal>
  );
}

function Kv({ label, value, sub }: { label: string; value: string; sub?: string }) {
  return (
    <div className="therapist-details__kv">
      <p className="therapist-details__kv-label">{label}</p>
      <p className="therapist-details__kv-value">{value}</p>
      {sub && <p className="therapist-details__kv-sub">{sub}</p>}
    </div>
  );
}

type Meta = { total: number; per_page: number; current_page: number; last_page: number };

function textOf(value: unknown): string {
  if (value && typeof value === 'object' && 'text' in value) return String((value as { text: string }).text);
  return String(value ?? '');
}
