import { ErrorState } from '@/components/common/ErrorState';
import { Button } from '@/components/common/Button';
import { BanknoteIcon, InboxIcon } from '@/components/common/icons';
import { useSearchParams } from 'react-router-dom';
import { Alert } from '@/components/common/Alert';
import { Card } from '@/components/common/Card';
import { DescriptionList } from '@/components/common/DescriptionList';
import { EmptyState } from '@/components/common/EmptyState';
import { List, ListRow } from '@/components/common/List';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { axiosMessage } from '@/lib/api/errors';
import { useRefreshWhishIntent, useStartWhishTestCheckout, useWhishPay } from '../../lib/api/admin/billing';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { t } from '@/lib/i18n/t';

export function WhishPayPage() {
  usePageMeta({ title: t('admin.whish_pay.whish_pay'), breadcrumbs: [{ url: null, label: t('admin.whish_pay.whish_pay') }] });
  const [params, setParams] = useSearchParams();
  const externalId = params.get('external_id') ?? '';

  const page = useWhishPay(externalId);
  const data = page.data;
  const selected = data?.selected ?? null;

  const select = (id: string) => {
    const next = new URLSearchParams(params);
    next.set('external_id', id);
    setParams(next);
  };

  /** A failed checkout still records an intent; with no `external_id` the page shows the newest one. */
  const showNewest = () => {
    if (externalId === '') {
      void page.refetch();
      return;
    }
    const next = new URLSearchParams(params);
    next.delete('external_id');
    setParams(next);
  };

  const pay = useStartWhishTestCheckout();
  const startCheckout = () => pay.mutate(undefined, {
    onSuccess: (result) => {
      if (result.collect_url !== '') {
        window.location.assign(result.collect_url);
        return;
      }
      toast({ title: t('admin.whish_pay.whish_checkout_failed'), body: t('admin.whish_pay.whish_did_not_return_a_collect_url'), status: 'danger' });
    },
    onError: showNewest,
  });

  const refresh = useRefreshWhishIntent();

  const flash = data?.flash && data.flash.message !== '' ? data.flash : null;

  if (page.isError && page.data === undefined) {
    return <Page><ErrorState onRetry={() => void page.refetch()} retrying={page.isFetching} /></Page>;
  }

  return (
    <Page>
      <PageHeader title={t('admin.whish_pay.whish_pay')} subtitle={t('admin.whish_pay.live_1_test_checkout_and_failure_follow_up')} />
      {flash ? <Alert tone={flash.type === 'error' ? 'danger' : 'neutral'}>{flash.message}</Alert> : null}
      {pay.isError ? <Alert tone="danger">{axiosMessage(pay.error)}</Alert> : null}
      {refresh.isError ? <Alert tone="danger">{axiosMessage(refresh.error)}</Alert> : null}

      <Card title={t('admin.whish_pay.configuration')}>
        <DescriptionList
          items={[
            { label: t('admin.whish_pay.enabled'), value: data ? (data.config.enabled ? 'yes' : 'no') : '—' },
            { label: t('admin.whish_pay.credentials_ready'), value: data ? (data.config.configured ? 'yes' : 'no') : '—' },
            { label: t('admin.whish_pay.api_base'), value: <code>{data?.config.base_url}</code> },
            { label: t('admin.whish_pay.website_url'), value: <code>{data?.config.website_url}</code> },
            { label: t('admin.whish_pay.public_callback_base'), value: <code>{data?.config.public_base_url}</code> },
            { label: t('admin.whish_pay.currency'), value: data?.config.currency ?? '—' },
            { label: t('admin.whish_pay.example_success_callback'), value: <code>{data?.config.success_callback_example}</code> },
          ]}
        />
        <p>{t('admin.whish_pay.secret_is_never_shown_here_for_local_tests')}<code>{t('admin.whish_pay.whish_public_base_url')}</code>{t('admin.whish_pay.to_a_public_https_tunnel_whish_rejects')}</p>
      </Card>

      <div className="flex flex-wrap items-center gap-2">
        <Button variant="primary" type="button" disabled={pay.isPending} onClick={startCheckout} busy={pay.isPending} busyLabel={t('admin.whish_pay.starting_whish')}>{t('admin.whish_pay.pay_1_test')}</Button>
        <Button variant="secondary" type="button" disabled={selected === null || refresh.isPending} onClick={() => selected && refresh.mutate(selected.external_id)} busy={refresh.isPending} busyLabel={t('admin.whish_pay.checking')}>{t('admin.whish_pay.check_status')}</Button>
      </div>

      <div className="grid gap-4 lg:grid-cols-2">
        <Card title={t('admin.whish_pay.recent_intents')}>
          {(data?.intents.length ?? 0) === 0 && !page.isLoading ? (
            <EmptyState icon={BanknoteIcon} size="compact" title={t('admin.whish_pay.no_whish_intents_yet')} description={t('admin.whish_pay.start_with_pay_1_to_create_the_first_intent')} />
          ) : (
            <List label={t('admin.whish_pay.recent_whish_intents')}>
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

        <Card title={t('admin.whish_pay.follow_up_detail')}>
          {selected === null && !page.isLoading ? (
            <EmptyState icon={InboxIcon} size="compact" title={t('admin.whish_pay.select_an_intent')} description={t('admin.whish_pay.choose_an_intent_to_inspect_errors_and_the')} />
          ) : selected ? (
            <div className="flex flex-col gap-4">
              <DescriptionList
                items={[
                  { label: t('admin.whish_pay.external_id'), value: <code>{selected.external_id}</code> },
                  { label: t('admin.whish_pay.status'), value: selected.status },
                  { label: t('admin.whish_pay.purpose'), value: selected.purpose },
                  { label: t('admin.whish_pay.amount'), value: selected.amount_label },
                  {
                    label: t('admin.whish_pay.collect_url'),
                    value:
                      selected.collect_url !== '' ? (
                        <a href={selected.collect_url} target="_blank" rel="noopener noreferrer">{t('admin.whish_pay.open_payment_link')}</a>
                      ) : (
                        '—'
                      ),
                  },
                  { label: t('admin.whish_pay.last_error'), value: selected.last_error !== '' ? selected.last_error : '—' },
                  { label: t('admin.whish_pay.payer_phone'), value: selected.payer_phone !== '' ? selected.payer_phone : '—' },
                  { label: t('admin.whish_pay.payment_subscription'), value: selected.linked_records },
                ]}
              />
              <h3>{t('admin.whish_pay.event_log')}</h3>
              {selected.events.length === 0 ? (
                <p>{t('admin.whish_pay.no_events_recorded')}</p>
              ) : (
                <List label={t('admin.whish_pay.event_log')}>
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
              <h3>{t('admin.whish_pay.last_provider_response')}</h3>
              <pre>{selected.provider_response_json}</pre>
            </div>
          ) : null}
        </Card>
      </div>
    </Page>
  );
}
