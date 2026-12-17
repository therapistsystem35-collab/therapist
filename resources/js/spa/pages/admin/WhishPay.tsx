import { copyAdminValue } from '@/lib/admin/copy';
import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { BanknoteIcon, CheckIcon, CopyIcon, Icon, InboxIcon } from '@/components/common/icons';
import { useSearchParams } from 'react-router-dom';
import { IconButton } from '@/components/common/IconButton';
import { StatusBadge } from '@/components/common/admin/StatusBadge';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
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
import { useApplyWhishIntent, useRefreshWhishIntent, useStartWhishTestCheckout, useWhishPay, type WhishIntentDetail } from '../../lib/api/admin/billing';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

function Flag({ on }: { on: boolean }) {
  return <Badge tone={on ? 'success' : 'neutral'}>{on ? t('admin.whish_pay.yes') : t('admin.whish_pay.no')}</Badge>;
}

/** How long "Copied" shows after a copy button is pressed. */
const COPIED_MS = 2000;

/** A URL or id in code type, with a button that copies it. */
function CopyValue({ value, label }: { value: string; label: string }) {
  const [copied, setCopied] = useState(false);
  const copy = async () => {
    if (await copyAdminValue(value)) {
      setCopied(true);
      window.setTimeout(() => setCopied(false), COPIED_MS);
    } else {
      setCopied(false);
    }
  };

  return (
    <span className="flex min-w-0 items-center gap-1">
      <Text as="code" tone="inherit" size="inherit" breakAll>{value}</Text>
      <IconButton size="sm" label={copied ? t('admin.whish_pay.copied') : label} icon={<Icon icon={copied ? CheckIcon : CopyIcon} />} onClick={() => void copy()} />
    </span>
  );
}

function IntentDetail({ intent }: { intent: WhishIntentDetail }) {
  return (
    <div className="flex flex-col gap-4">
      <DescriptionList columns={2} wrap
        items={[
          { label: t('admin.whish_pay.external_id'), value: <code>{intent.external_id}</code> },
          { label: t('admin.whish_pay.status'), value: <StatusBadge status={intent.status} /> },
          { label: t('admin.whish_pay.purpose'), value: intent.purpose },
          { label: t('admin.whish_pay.amount'), value: intent.amount_label },
          {
            label: t('admin.whish_pay.collect_url'),
            value:
              intent.collect_url !== '' ? (
                <span className="flex items-center gap-1">
                  <a href={intent.collect_url} target="_blank" rel="noopener noreferrer">{t('admin.whish_pay.open_payment_link')}</a>
                  <IconButton size="sm" label={t('admin.whish_pay.copy_payment_link')} icon={<Icon icon={CopyIcon} />} onClick={() => void copyAdminValue(intent.collect_url, t('admin.whish_pay.copied'))} />
                </span>
              ) : (
                '—'
              ),
          },
          { label: t('admin.whish_pay.last_error'), value: intent.last_error !== '' ? intent.last_error : '—' },
          { label: t('admin.whish_pay.payer_phone'), value: intent.payer_phone !== '' ? intent.payer_phone : '—' },
          { label: t('admin.whish_pay.payment_subscription'), value: intent.linked_records },
          ...(intent.amount_verified === null ? [] : [{
            label: t('admin.whish_pay.amount_check'),
            value: <Badge tone={intent.amount_verified ? 'success' : 'warning'}>{intent.amount_verified ? t('admin.whish_pay.amount_verified') : t('admin.whish_pay.amount_not_verified')}</Badge>,
          }]),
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

  const [payOpen, setPayOpen] = useState(false);
  const pay = useStartWhishTestCheckout();
  const startCheckout = () => pay.mutate(undefined, {
    onSuccess: (result) => {
      setPayOpen(false);
      if (result.collect_url !== '') window.location.assign(result.collect_url);
    },
    onError: () => {
      setPayOpen(false);
      showNewest();
    },
  });

  const refresh = useRefreshWhishIntent();
  const apply = useApplyWhishIntent();
  const [applyOpen, setApplyOpen] = useState(false);

  const flash = page.data?.flash && page.data.flash.message !== '' ? page.data.flash : null;

  return (
    <Page>
      <PageHeader
        layout="admin"
        title={t('admin.whish_pay.whish_pay')}
        subtitle={t('admin.whish_pay.live_1_test_checkout_and_failure_follow_up')}
      />
      {flash ? <Alert tone={flash.type === 'error' ? 'danger' : flash.type === 'success' ? 'success' : 'neutral'}>{flash.message}</Alert> : null}
      {pay.isError ? <Alert tone="danger">{axiosMessage(pay.error)}</Alert> : null}
      {refresh.isError ? <Alert tone="danger">{axiosMessage(refresh.error)}</Alert> : null}
      {refresh.isSuccess && refresh.data.external_id === selected?.external_id ? <Alert tone="success">{t('admin.whish_pay.status_refresh_ok_collect_status_processed_see_event_log_below')}</Alert> : null}

      {apply.isError ? <Alert tone="danger">{axiosMessage(apply.error)}</Alert> : null}

      {(page.data?.review?.length ?? 0) > 0 ? (
        <Card title={t('admin.whish_pay.needs_review')}>
          <List label={t('admin.whish_pay.needs_review')}>
            {page.data?.review.map((intent) => (
              <ListRow
                key={intent.external_id}
                title={intent.external_id}
                meta={intent.last_error !== '' ? `${intent.summary} — ${intent.last_error}` : intent.summary}
                onClick={() => select(intent.external_id)}
                unread={selected?.external_id === intent.external_id}
              />
            ))}
          </List>
        </Card>
      ) : null}

      {page.data ? (
        <Card title={t('admin.whish_pay.configuration')}>
          <div className="flex flex-col gap-3">
            <DescriptionList
              wrap
              columns={2}
              items={[
                { label: t('admin.whish_pay.enabled'), value: <Flag on={page.data.config.enabled} /> },
                { label: t('admin.whish_pay.credentials_ready'), value: <Flag on={page.data.config.configured} /> },
                { label: t('admin.whish_pay.currency'), value: page.data.config.currency },
                { label: t('admin.whish_pay.api_base'), value: <CopyValue value={page.data.config.base_url} label={t('admin.whish_pay.copy_api_base')} /> },
                { label: t('admin.whish_pay.website_url'), value: <CopyValue value={page.data.config.website_url} label={t('admin.whish_pay.copy_website_url')} /> },
                { label: t('admin.whish_pay.public_callback_base'), value: <CopyValue value={page.data.config.public_base_url} label={t('admin.whish_pay.copy_public_callback_base')} /> },
                { label: t('admin.whish_pay.example_success_callback'), value: <CopyValue value={page.data.config.success_callback_example} label={t('admin.whish_pay.copy_example_success_callback')} /> },
              ]}
            />
            <Text tone="muted" size="caption">{t('admin.whish_pay.secret_is_never_shown_here_for_local_tests')}<code>{t('admin.whish_pay.whish_public_base_url')}</code>{t('admin.whish_pay.to_a_public_https_tunnel_whish_rejects')}</Text>
          </div>
        </Card>
      ) : null}
      <div className="flex flex-wrap items-center gap-2">
        <Button variant="secondary" type="button" disabled={pay.isPending} onClick={() => setPayOpen(true)}>{t('admin.whish_pay.pay_1_test')}</Button>
        <Button variant="secondary" type="button" disabled={selected === null || refresh.isPending} onClick={() => selected && refresh.mutate(selected.external_id)} busy={refresh.isPending} busyLabel={t('admin.whish_pay.checking')}>{t('admin.whish_pay.check_status')}</Button>
        {selected?.can_apply ? <Button variant="primary" type="button" disabled={apply.isPending} onClick={() => setApplyOpen(true)}>{t('admin.whish_pay.apply_now')}</Button> : null}
      </div>

      <ConfirmModal
        title={t('admin.whish_pay.live_charge_title')}
        dialogId="whish-test-checkout-confirm"
        variant="danger"
        open={payOpen}
        locked={pay.isPending}
        onClose={() => { if (!pay.isPending) setPayOpen(false); }}
        onConfirm={startCheckout}
        confirmLabel={t('admin.whish_pay.charge_1_now')}
        busy={pay.isPending}
        busyLabel={t('admin.whish_pay.starting_whish')}
        confirmDisabled={pay.isPending}
        impact={<Text weight="medium">{t('admin.whish_pay.live_charge_impact')}</Text>}
      >
        <Text>{t('admin.whish_pay.live_charge_body')}</Text>
      </ConfirmModal>

      <ConfirmModal
        title={t('admin.whish_pay.apply_this_payment')}
        dialogId="whish-apply-confirm"
        open={applyOpen}
        locked={apply.isPending}
        busy={apply.isPending}
        onClose={() => setApplyOpen(false)}
        onConfirm={() => selected && apply.mutate(selected.external_id, { onSettled: () => setApplyOpen(false) })}
        confirmLabel={t('admin.whish_pay.apply_now')}
      >
        <Text>{t('admin.whish_pay.apply_body')}</Text>
      </ConfirmModal>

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
