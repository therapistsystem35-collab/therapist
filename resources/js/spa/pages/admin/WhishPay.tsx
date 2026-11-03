import { Button } from '@/components/common/Button';
import { BanknotesIcon, InboxIcon } from '@/components/common/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { useSearchParams } from 'react-router-dom';
import { Alert } from '@/components/common/Alert';
import { Card } from '@/components/common/Card';
import { DescriptionList } from '@/components/common/DescriptionList';
import { EmptyState } from '@/components/common/EmptyState';
import { List, ListRow } from '@/components/common/List';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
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
    <Page>
      <PageHeader title="Whish Pay" subtitle="Live $1 test checkout and failure follow-up for Whish integration." />
      {flash ? <Alert tone={flash.type === 'error' ? 'danger' : 'neutral'}>{flash.message}</Alert> : null}
      {pay.isError ? <Alert tone="danger">{messageOf(pay.error)}</Alert> : null}
      {refresh.isError ? <Alert tone="danger">{messageOf(refresh.error)}</Alert> : null}

      <Card title="Configuration">
        <DescriptionList
          items={[
            { label: 'Enabled', value: data ? (data.config.enabled ? 'yes' : 'no') : '—' },
            { label: 'Credentials ready', value: data ? (data.config.configured ? 'yes' : 'no') : '—' },
            { label: 'API base', value: <code>{data?.config.base_url}</code> },
            { label: 'websiteUrl', value: <code>{data?.config.website_url}</code> },
            { label: 'Public callback base', value: <code>{data?.config.public_base_url}</code> },
            { label: 'Currency', value: data?.config.currency ?? '—' },
            { label: 'Example success callback', value: <code>{data?.config.success_callback_example}</code> },
          ]}
        />
        <p>
          Secret is never shown here. For local tests, set <code>WHISH_PUBLIC_BASE_URL</code> to a public HTTPS tunnel — Whish rejects localhost callbacks.
        </p>
      </Card>

      <div className="flex flex-wrap items-center gap-2">
        <Button variant="primary" type="button" disabled={pay.isPending} onClick={() => pay.mutate()} busy={pay.isPending} busyLabel="Starting Whish…">
          Pay $1 (test)
        </Button>
        <Button variant="secondary" type="button" disabled={selected === null || refresh.isPending} onClick={() => refresh.mutate()} busy={refresh.isPending} busyLabel="Checking…">
          Check status
        </Button>
      </div>

      <div className="grid gap-4 lg:grid-cols-2">
        <Card title="Recent intents">
          {(data?.intents.length ?? 0) === 0 && !page.isLoading ? (
            <EmptyState icon={BanknotesIcon} size="compact" title="No Whish intents yet" description="Start with Pay $1 to create the first intent." />
          ) : (
            <List label="Recent Whish intents">
              {(data?.intents ?? []).map((intent) => (
                <ListRow
                  key={intent.external_id}
                  title={intent.external_id}
                  meta={intent.last_error !== '' ? `${intent.summary} — ${intent.last_error}` : intent.summary}
                  onClick={() => select(intent.external_id)}
                  unread={selected?.external_id === intent.external_id}
                />
              ))}
            </List>
          )}
        </Card>

        <Card title="Follow-up detail">
          {selected === null && !page.isLoading ? (
            <EmptyState icon={InboxIcon} size="compact" title="Select an intent" description="Choose an intent to inspect errors and the event log." />
          ) : selected ? (
            <div className="flex flex-col gap-4">
              <DescriptionList
                items={[
                  { label: 'externalId', value: <code>{selected.external_id}</code> },
                  { label: 'Status', value: selected.status },
                  { label: 'Purpose', value: selected.purpose },
                  { label: 'Amount', value: selected.amount_label },
                  {
                    label: 'Collect URL',
                    value:
                      selected.collect_url !== '' ? (
                        <a href={selected.collect_url} target="_blank" rel="noopener noreferrer">
                          Open payment link
                        </a>
                      ) : (
                        '—'
                      ),
                  },
                  { label: 'Last error', value: selected.last_error !== '' ? selected.last_error : '—' },
                  { label: 'Payer phone', value: selected.payer_phone !== '' ? selected.payer_phone : '—' },
                  { label: 'Payment / Subscription', value: selected.linked_records },
                ]}
              />
              <h3>Event log</h3>
              {selected.events.length === 0 ? (
                <p>No events recorded.</p>
              ) : (
                <List label="Event log">
                  {selected.events.map((event, index) => (
                    <ListRow
                      key={`${event.at}-${event.type}-${index}`}
                      title={event.type}
                      meta={event.at}
                      trailing={event.payload_json !== '' ? <pre>{event.payload_json}</pre> : null}
                    />
                  ))}
                </List>
              )}
              <h3>Last provider response</h3>
              <pre>{selected.provider_response_json}</pre>
            </div>
          ) : null}
        </Card>
      </div>
    </Page>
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
