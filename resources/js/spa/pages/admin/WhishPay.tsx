import { BanknotesIcon, InboxIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { useSearchParams } from 'react-router-dom';
import { BusyButton } from '../../components/loading/BusyButton';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { PageFrame } from '../../components/ui/PageFrame';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';

type Intent = { external_id: string; summary: string; last_error: string };
type EventRow = { at: string; type: string; payload_json: string };
type Detail = {
  external_id: string;
  status: string;
  purpose: string;
  amount_label: string;
  collect_url: string;
  last_error: string;
  payer_phone: string;
  linked_records: string;
  events: EventRow[];
  provider_response_json: string;
};
type PageData = {
  config: {
    enabled: boolean;
    configured: boolean;
    base_url: string;
    website_url: string;
    public_base_url: string;
    currency: string;
    success_callback_example: string;
  };
  flash: { type: string; message: string } | null;
  intents: Intent[];
  selected: Detail | null;
};

export function WhishPayPage() {
  usePageMeta({ title: 'Whish Pay', breadcrumbs: [{ url: null, label: 'Whish Pay' }] });
  usePageStyles({ page: ['css/filament/Admin/Pages/whish-pay.css'], bundles: adminBundleStyles('WhishPay') });
  const queryClient = useQueryClient();
  const [params, setParams] = useSearchParams();
  const externalId = params.get('external_id') ?? '';

  const page = useQuery({
    queryKey: queryKeys.admin.whishPay(externalId),
    queryFn: async () => (await api.get<{ data: PageData }>('/admin/whish-pay', { params: externalId !== '' ? { external_id: externalId } : {} })).data.data,
  });
  const data = page.data;
  const selected = data?.selected ?? null;

  const select = (id: string) => {
    const next = new URLSearchParams(params);
    next.set('external_id', id);
    setParams(next);
  };

  const pay = useMutation({
    mutationFn: async () => (await api.post<{ data: { external_id: string; collect_url: string } }>('/admin/whish-pay/test-checkout')).data.data,
    onSuccess: (result) => {
      if (result.collect_url !== '') {
        window.location.assign(result.collect_url);
        return;
      }
      toast({ title: 'Whish checkout failed', body: 'Whish did not return a collectUrl.', status: 'danger' });
    },
    onError: (error) => {
      const body = messageOf(error);
      const id = externalIdOf(error);
      if (id) select(id);
      else void queryClient.invalidateQueries({ queryKey: ['admin', 'whish-pay'] });
      toast({ title: 'Whish checkout failed', body, status: 'danger' });
    },
  });

  const refresh = useMutation({
    mutationFn: async () => (await api.post<{ message: string; toast: string; data: Detail }>(`/admin/whish-pay/intents/${encodeURIComponent(selected!.external_id)}/refresh`)).data,
    onSuccess: (result) => {
      toast({ title: 'Status refreshed', body: result.toast, status: 'success' });
      void queryClient.invalidateQueries({ queryKey: ['admin', 'whish-pay'] });
    },
    onError: (error) => toast({ title: 'Status refresh failed', body: messageOf(error), status: 'danger' }),
  });

  const flash = data?.flash && data.flash.message !== '' ? data.flash : null;

  return (
    <PageFrame>
      <div className="whish-pay-page">
        <AdminPageHeader title="Whish Pay - react" subtitle="Live $1 test checkout and failure follow-up for Whish integration." />
        {flash && (
          <div className={`whish-pay-page__flash whish-pay-page__flash--${flash.type}`} role={flash.type === 'error' ? 'alert' : 'status'}>
            {flash.message}
          </div>
        )}
        {pay.isError && <div className="whish-pay-page__flash whish-pay-page__flash--error" role="alert">{messageOf(pay.error)}</div>}
        {refresh.isError && <div className="whish-pay-page__flash whish-pay-page__flash--error" role="alert">{messageOf(refresh.error)}</div>}

        <section className="whish-pay-page__config" aria-label="Whish configuration">
          <h2 className="whish-pay-page__section-title">Configuration</h2>
          <dl className="whish-pay-page__dl">
            <div><dt>Enabled</dt><dd>{data ? (data.config.enabled ? 'yes' : 'no') : '—'}</dd></div>
            <div><dt>Credentials ready</dt><dd>{data ? (data.config.configured ? 'yes' : 'no') : '—'}</dd></div>
            <div><dt>API base</dt><dd><code>{data?.config.base_url}</code></dd></div>
            <div><dt>websiteUrl</dt><dd><code>{data?.config.website_url}</code></dd></div>
            <div><dt>Public callback base</dt><dd><code>{data?.config.public_base_url}</code></dd></div>
            <div><dt>Currency</dt><dd>{data?.config.currency}</dd></div>
            <div className="whish-pay-page__dl-full"><dt>Example success callback</dt><dd><code>{data?.config.success_callback_example}</code></dd></div>
          </dl>
          <p className="whish-pay-page__hint">Secret is never shown here. For local tests, set <code>WHISH_PUBLIC_BASE_URL</code> to a public HTTPS tunnel — Whish rejects localhost callbacks.</p>
        </section>

        <section className="whish-pay-page__actions" aria-label="Test payment">
          <button type="button" className="pcd-btn pcd-btn--primary" disabled={pay.isPending} onClick={() => pay.mutate()}>
            <BusyButton busy={pay.isPending} idleLabel="Pay $1 (test)" busyLabel="Starting Whish…" />
          </button>
          <button type="button" className="pcd-btn pcd-btn--secondary" disabled={selected === null || refresh.isPending} onClick={() => refresh.mutate()}>
            <BusyButton busy={refresh.isPending} idleLabel="Check status" busyLabel="Checking…" />
          </button>
        </section>

        <div className="whish-pay-page__grid">
          <section className="whish-pay-page__list" aria-label="Recent Whish intents">
            <h2 className="whish-pay-page__section-title">Recent intents</h2>
            {(data?.intents.length ?? 0) === 0 && !page.isLoading ? (
              <EmptyState icon={BanknotesIcon} size="compact" title="No Whish intents yet" description="Start with Pay $1 to create the first intent." />
            ) : (data?.intents ?? []).map((intent) => (
              <button key={intent.external_id} type="button" className={`whish-pay-page__intent${selected?.external_id === intent.external_id ? ' is-active' : ''}`} onClick={() => select(intent.external_id)}>
                <span className="whish-pay-page__intent-id">{intent.external_id}</span>
                <span className="whish-pay-page__intent-meta">{intent.summary}</span>
                {intent.last_error !== '' && <span className="whish-pay-page__intent-error">{intent.last_error}</span>}
              </button>
            ))}
          </section>

          <section className="whish-pay-page__detail" aria-label="Intent detail">
            <h2 className="whish-pay-page__section-title">Follow-up detail</h2>
            {selected === null && !page.isLoading ? (
              <EmptyState icon={InboxIcon} size="compact" title="Select an intent" description="Choose an intent to inspect errors and the event log." />
            ) : selected && (
              <>
                <dl className="whish-pay-page__dl">
                  <div><dt>externalId</dt><dd><code>{selected.external_id}</code></dd></div>
                  <div><dt>Status</dt><dd>{selected.status}</dd></div>
                  <div><dt>Purpose</dt><dd>{selected.purpose}</dd></div>
                  <div><dt>Amount</dt><dd>{selected.amount_label}</dd></div>
                  <div className="whish-pay-page__dl-full">
                    <dt>Collect URL</dt>
                    <dd>{selected.collect_url !== '' ? <a href={selected.collect_url} target="_blank" rel="noopener noreferrer">Open payment link</a> : '—'}</dd>
                  </div>
                  <div className="whish-pay-page__dl-full">
                    <dt>Last error</dt>
                    <dd className={selected.last_error !== '' ? 'whish-pay-page__error-text' : ''}>{selected.last_error !== '' ? selected.last_error : '—'}</dd>
                  </div>
                  <div><dt>Payer phone</dt><dd>{selected.payer_phone !== '' ? selected.payer_phone : '—'}</dd></div>
                  <div><dt>Payment / Subscription</dt><dd>{selected.linked_records}</dd></div>
                </dl>
                <h3 className="whish-pay-page__subheading">Event log</h3>
                <ol className="whish-pay-page__events">
                  {selected.events.length === 0 ? <li>No events recorded.</li> : selected.events.map((event, index) => (
                    <li key={`${event.at}-${event.type}-${index}`}>
                      <span className="whish-pay-page__event-at">{event.at}</span>
                      <strong>{event.type}</strong>
                      {event.payload_json !== '' && <pre>{event.payload_json}</pre>}
                    </li>
                  ))}
                </ol>
                <h3 className="whish-pay-page__subheading">Last provider response</h3>
                <pre className="whish-pay-page__raw">{selected.provider_response_json}</pre>
              </>
            )}
          </section>
        </div>
      </div>
    </PageFrame>
  );
}

function messageOf(error: unknown): string {
  if (!isAxiosError(error)) return '';
  return String(error.response?.data?.message ?? '');
}

function externalIdOf(error: unknown): string {
  if (!isAxiosError(error)) return '';
  const id = error.response?.data?.data?.external_id;
  return typeof id === 'string' ? id : '';
}
