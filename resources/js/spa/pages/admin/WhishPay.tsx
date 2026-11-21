import { Button } from '@/components/common/Button';
import { BanknoteIcon, InboxIcon } from '@/components/common/icons';
import { useSearchParams } from 'react-router-dom';
import { Alert } from '@/components/common/Alert';
import { Badge } from '@/components/common/Badge';
import { Card } from '@/components/common/Card';
import { DescriptionList } from '@/components/common/DescriptionList';
import { EmptyState } from '@/components/common/EmptyState';
import { List, ListRow } from '@/components/common/List';
import { QueryBoundary } from '@/components/common/QueryBoundary';
import { Subsection } from '@/components/common/Subsection';
import { Text } from '@/components/common/Text';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { axiosMessage } from '@/lib/api/errors';
import { useRefreshWhishIntent, useStartWhishTestCheckout, useWhishPay, type WhishIntentDetail } from '../../lib/api/admin/billing';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

function Flag({ on }: { on: boolean }) {
  return <Badge tone={on ? 'success' : 'neutral'}>{on ? t('admin.whish_pay.yes') : t('admin.whish_pay.no')}</Badge>;
}

function IntentDetail({ intent }: { intent: WhishIntentDetail }) {
  return (
    <div className="flex flex-col gap-4">
      <DescriptionList
        items={[
          { label: t('admin.whish_pay.external_id'), value: <code>{intent.external_id}</code> },
          { label: t('admin.whish_pay.status'), value: intent.status },
          { label: t('admin.whish_pay.purpose'), value: intent.purpose },
          { label: t('admin.whish_pay.amount'), value: intent.amount_label },
          {
            label: t('admin.whish_pay.collect_url'),
            value:
              intent.collect_url !== '' ? (
                <a href={intent.collect_url} target="_blank" rel="noopener noreferrer">{t('admin.whish_pay.open_payment_link')}</a>
              ) : (
                '—'
              ),
          },
          { label: t('admin.whish_pay.last_error'), value: intent.last_error !== '' ? intent.last_error : '—' },
          { label: t('admin.whish_pay.payer_phone'), value: intent.payer_phone !== '' ? intent.payer_phone : '—' },
          { label: t('admin.whish_pay.payment_subscription'), value: intent.linked_records },
        ]}
      />
      <Subsection title={t('admin.whish_pay.event_log')}>
        {intent.events.length === 0 ? (
          <Text tone="muted">{t('admin.whish_pay.no_events_recorded')}</Text>
        ) : (
          <List label={t('admin.whish_pay.event_log')}>
            {intent.events.map((event, index) => (
              <ListRow
                key={`${event.at}-${event.type}-${index}`}
                title={event.type}
                meta={event.at}
                trailing={event.payload_json !== '' ? <pre>{event.payload_json}</pre> : null}
              />
            ))}
          </List>
        )}
      </Subsection>
      <Subsection title={t('admin.whish_pay.last_provider_response')}>
        <pre>{intent.provider_response_json}</pre>
      </Subsection>
    </div>
  );
}

export function WhishPayPage() {
  usePageMeta({ title: t('admin.whish_pay.whish_pay'), breadcrumbs: [{ url: null, label: t('admin.whish_pay.whish_pay') }] });
  const [params, setParams] = useSearchParams();
  const externalId = params.get('external_id') ?? '';

  const page = useWhishPay(externalId);
  const selected = page.data?.selected ?? null;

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
      if (result.collect_url !== '') window.location.assign(result.collect_url);
    },
    onError: showNewest,
  });

  const refresh = useRefreshWhishIntent();

  const flash = page.data?.flash && page.data.flash.message !== '' ? page.data.flash : null;

  return (
    <Page>
      <PageHeader
        title={t('admin.whish_pay.whish_pay')}
        subtitle={t('admin.whish_pay.live_1_test_checkout_and_failure_follow_up')}
      />
      {flash ? <Alert tone={flash.type === 'error' ? 'danger' : flash.type === 'success' ? 'success' : 'neutral'}>{flash.message}</Alert> : null}
      {pay.isError ? <Alert tone="danger">{axiosMessage(pay.error)}</Alert> : null}
      {refresh.isError ? <Alert tone="danger">{axiosMessage(refresh.error)}</Alert> : null}
      {refresh.isSuccess && refresh.data.external_id === selected?.external_id ? <Alert tone="success">{t('admin.whish_pay.status_refresh_ok_collect_status_processed_see_event_log_below')}</Alert> : null}

      {page.data ? (
        <Card title={t('admin.whish_pay.configuration')}>
          <div className="flex flex-col gap-3">
            <DescriptionList
              wrap
              items={[
                { label: t('admin.whish_pay.enabled'), value: <Flag on={page.data.config.enabled} /> },
                { label: t('admin.whish_pay.credentials_ready'), value: <Flag on={page.data.config.configured} /> },
                { label: t('admin.whish_pay.api_base'), value: <code>{page.data.config.base_url}</code> },
                { label: t('admin.whish_pay.website_url'), value: <code>{page.data.config.website_url}</code> },
                { label: t('admin.whish_pay.public_callback_base'), value: <code>{page.data.config.public_base_url}</code> },
                { label: t('admin.whish_pay.currency'), value: page.data.config.currency },
                { label: t('admin.whish_pay.example_success_callback'), value: <code>{page.data.config.success_callback_example}</code> },
              ]}
            />
            <Text tone="muted" size="caption">{t('admin.whish_pay.secret_is_never_shown_here_for_local_tests')}<code>{t('admin.whish_pay.whish_public_base_url')}</code>{t('admin.whish_pay.to_a_public_https_tunnel_whish_rejects')}</Text>
          </div>
        </Card>
      ) : null}
      <div className="flex flex-wrap items-center gap-2">
        <Button variant="primary" type="button" disabled={pay.isPending} onClick={startCheckout} busy={pay.isPending} busyLabel={t('admin.whish_pay.starting_whish')}>{t('admin.whish_pay.pay_1_test')}</Button>
        <Button variant="secondary" type="button" disabled={selected === null || refresh.isPending} onClick={() => selected && refresh.mutate(selected.external_id)} busy={refresh.isPending} busyLabel={t('admin.whish_pay.checking')}>{t('admin.whish_pay.check_status')}</Button>
      </div>

      <QueryBoundary query={page} variant="detail">
        {(data) => (
          <>
            <div className="grid gap-4 lg:grid-cols-2">
              <Card title={t('admin.whish_pay.recent_intents')}>
                {data.intents.length === 0 ? (
                  <EmptyState icon={BanknoteIcon} size="compact" title={t('admin.whish_pay.no_whish_intents_yet')} description={t('admin.whish_pay.start_with_pay_1_to_create_the_first_intent')} />
                ) : (
                  <List label={t('admin.whish_pay.recent_whish_intents')}>
                    {data.intents.map((intent) => (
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
                {selected === null ? (
                  <EmptyState icon={InboxIcon} size="compact" title={t('admin.whish_pay.select_an_intent')} description={t('admin.whish_pay.choose_an_intent_to_inspect_errors_and_the')} />
                ) : (
                  <IntentDetail intent={selected} />
                )}
              </Card>
            </div>
          </>
        )}
      </QueryBoundary>
    </Page>
  );
}
