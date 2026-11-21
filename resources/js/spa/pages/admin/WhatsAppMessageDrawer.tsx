import { Fragment, type ReactNode } from 'react';
import { Alert } from '@/components/common/Alert';
import { Badge } from '@/components/common/Badge';
import { ButtonAnchor } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DescriptionList } from '@/components/common/DescriptionList';
import { Drawer } from '@/components/common/Drawer';
import { ArrowUpRightIcon, TriangleAlertIcon } from '@/components/common/icons';
import { InfoTip } from '@/components/common/InfoTip';
import { Stack } from '@/components/common/layout/layout';
import { QueryBoundary } from '@/components/common/QueryBoundary';
import { Separator } from '@/components/common/Separator';
import { Text } from '@/components/common/Text';
import { Timeline } from '@/components/common/Timeline';
import { useWhatsAppMessage, type WhatsAppMessageDetail, type WhatsAppTimelineStep } from '@/lib/api/admin/whatsappMessages';
import { useT } from '@/lib/i18n/I18nProvider';
import { PanelLink } from '@/lib/navigation/PanelLink';
import { statusLabel, TIMELINE_TONE, TONE, typeLabel } from './whatsappMessageDisplay';

/**
 * One WhatsApp message in full, in a side drawer: the message as the recipient saw it, who it was from and to
 * (the phone is decrypted for this request only), what went wrong, the timeline, button taps and link clicks.
 * Button codes are never stored, so they are never shown. The message loads when the drawer opens.
 */
export function WhatsAppMessageDrawer({ id, onClose }: { id: string | null; onClose: () => void }) {
  const { t } = useT();
  const detail = useWhatsAppMessage(id);

  return (
    <Drawer open={id !== null} size="xl" title={t('admin.whatsapp_messages.details_title')} subtitle={t('admin.whatsapp_messages.details_subtitle')} onClose={onClose}>
      {id !== null ? (
        <QueryBoundary query={detail} variant="detail" size="compact">
          {(message) => <MessageBody message={message} />}
        </QueryBoundary>
      ) : null}
    </Drawer>
  );
}

function MessageBody({ message }: { message: WhatsAppMessageDetail }) {
  const { t } = useT();
  const type = typeLabel(t, message.type_key, message.type_label);
  const therapistUrl = message.therapist_id !== null ? `/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(message.therapist_id)}` : null;
  const patientUrl = message.patient_id !== null ? `/admin-dashboard/patient-detail?patient=${encodeURIComponent(message.patient_id)}` : null;
  const problem = message.problem;
  const hasActions = message.taps.length > 0 || message.clicks.length > 0;

  return (
    <Stack gap="4">
      <Card title={t('admin.whatsapp_messages.section_message')}>
        <Stack gap="3">
          {message.message.header !== null ? <Text weight="semibold">{message.message.header}</Text> : null}
          {message.message.stored ? (
            <>
              <Text as="div" dir="ltr" preWrap>{boldText(message.message.ltr_text ?? '')}</Text>
              {message.message.rtl_text !== null ? (
                <>
                  <Separator />
                  <Text as="div" dir="rtl" preWrap>{boldText(message.message.rtl_text)}</Text>
                </>
              ) : null}
            </>
          ) : (
            <Text tone="muted">{message.is_reminder ? t('admin.whatsapp_messages.reminder_not_stored') : t('admin.whatsapp_messages.not_stored', { type })}</Text>
          )}
          {message.message.footer !== null ? <Text tone="muted" size="caption">{message.message.footer}</Text> : null}
          <Text tone="muted" size="caption">{message.sent_label}</Text>
          {message.message.buttons.length > 0 ? (
            <div className="flex flex-wrap items-center gap-2" role="group" aria-label={t('admin.whatsapp_messages.message_buttons')}>
              {message.message.buttons.map((label) => (
                <Badge key={label} tone="outline">{label}</Badge>
              ))}
            </div>
          ) : null}
          {message.message.copy_version !== null ? (
            <Text tone="muted" size="caption">{t('admin.whatsapp_messages.template_version', { type, version: message.message.copy_version })}</Text>
          ) : null}
        </Stack>
      </Card>

      <Card title={t('admin.whatsapp_messages.section_people')}>
        <DescriptionList
          columns={2}
          wrap
          items={[
            { label: t('admin.whatsapp_messages.from'), value: <Person name={message.from_name} note={message.from_note} url={therapistUrl} /> },
            {
              label: t('admin.whatsapp_messages.to'),
              value: <Person name={message.to_name} note={message.file_no !== null ? t('admin.whatsapp_messages.file', { number: message.file_no }) : ''} url={patientUrl} />,
            },
            ...(message.is_reminder
              ? [
                  {
                    label: t('admin.whatsapp_messages.sent_to'),
                    value: message.is_guardian
                      ? `${t('admin.whatsapp_messages.recipient_guardian')}${message.recipient_name ? ` · ${message.recipient_name}` : ''}`
                      : t('admin.whatsapp_messages.recipient_patient'),
                  },
                ]
              : []),
            {
              label: t('admin.whatsapp_messages.phone'),
              value: message.phone !== null ? <Text as="span" tone="inherit" dir="ltr">{message.phone}</Text> : t('admin.whatsapp_messages.phone_not_stored'),
            },
          ]}
        />
      </Card>

      <Card title={t('admin.whatsapp_messages.section_type')}>
        <DescriptionList
          columns={2}
          items={[
            { label: t('admin.whatsapp_messages.col_type'), value: type },
            { label: t('admin.whatsapp_messages.col_status'), value: <Badge tone={TONE[message.status_tone]}>{statusLabel(t, message.status, message.status_label)}</Badge> },
            ...(message.is_backfill ? [{ label: t('admin.whatsapp_messages.filter_source'), value: t('admin.whatsapp_messages.sources.backfill') }] : []),
          ]}
        />
      </Card>

      {message.is_reminder ? (
        <Card title={t('admin.whatsapp_messages.section_appointment')}>
          <DescriptionList
            columns={2}
            wrap
            items={[
              { label: t('admin.whatsapp_messages.when'), value: message.appointment_label ?? t('admin.whatsapp_messages.not_recorded') },
              { label: t('admin.whatsapp_messages.where'), value: message.location ?? '—' },
            ]}
          />
        </Card>
      ) : null}

      {problem !== null ? (
        <Alert tone="danger" icon={TriangleAlertIcon} title={problem.label}>
          <Stack gap="3">
            <Text weight="semibold">{problem.stage}</Text>
            <Text>{problem.explanation}</Text>
            <Text><Text as="strong" tone="inherit" weight="semibold">{t('admin.whatsapp_messages.what_to_do')}</Text> {problem.what_to_do}</Text>
            <DescriptionList
              columns={2}
              wrap
              items={[
                ...(problem.code !== null ? [{ label: t('admin.whatsapp_messages.meta_code'), value: problem.code }] : []),
                ...(problem.title !== null ? [{ label: t('admin.whatsapp_messages.meta_title'), value: problem.title }] : []),
                ...(problem.message !== null ? [{ label: t('admin.whatsapp_messages.meta_message'), value: problem.message }] : []),
                ...(problem.details !== null ? [{ label: t('admin.whatsapp_messages.meta_details'), value: problem.details }] : []),
              ]}
            />
            <div className="flex flex-wrap gap-2">
              <ButtonAnchor href={problem.reference_url} variant="secondary" size="sm" target="_blank" rel="noopener noreferrer" icon={<ArrowUpRightIcon aria-hidden="true" />}>
                {t('admin.whatsapp_messages.meta_reference')}
              </ButtonAnchor>
            </div>
          </Stack>
        </Alert>
      ) : null}

      {message.not_sent_reason !== null ? (
        <Alert tone="warning" title={t('admin.whatsapp_messages.section_not_sent')}>
          {message.not_sent_reason}
        </Alert>
      ) : null}

      <Card title={t('admin.whatsapp_messages.section_timeline')}>
        <Timeline<WhatsAppTimelineStep>
          items={message.timeline}
          getTone={(step) => TIMELINE_TONE[step.tone]}
          renderItem={(step) => <TimelineStep step={step} days={message.raw_retention_days} />}
        />
      </Card>

      <Card title={t('admin.whatsapp_messages.section_actions')}>
        {hasActions ? (
          <Stack gap="2">
            {message.clicks.map((click, index) => (
              <div key={`click-${index}`} className="flex flex-wrap items-center gap-2">
                <Text as="span" tone="inherit">{click.label}</Text>
                {click.at !== null ? <Text as="span" tone="muted" size="caption">{click.at}</Text> : null}
                {click.by_bot ? <Badge tone="outline">{t('admin.whatsapp_messages.link_preview')}</Badge> : null}
              </div>
            ))}
            {message.taps.map((tap, index) => (
              <div key={`tap-${index}`} className="flex flex-wrap items-center gap-2">
                <Text as="span" tone="inherit">{t('admin.whatsapp_messages.tapped', { label: tap.label })}</Text>
                {tap.at !== null ? <Text as="span" tone="muted" size="caption">{tap.at}</Text> : null}
              </div>
            ))}
          </Stack>
        ) : (
          <Text tone="muted">{t('admin.whatsapp_messages.no_actions')}</Text>
        )}
      </Card>

      {message.pricing !== null ? (
        <Card title={t('admin.whatsapp_messages.section_pricing')}>
          <DescriptionList
            columns={2}
            items={[
              { label: t('admin.whatsapp_messages.pricing_category'), value: message.pricing.category },
              { label: t('admin.whatsapp_messages.pricing_billable'), value: message.pricing.billable },
            ]}
          />
        </Card>
      ) : null}
    </Stack>
  );
}

function Person({ name, note, url }: { name: string; note: string; url: string | null }) {
  return (
    <span className="flex flex-col gap-1">
      {url !== null ? <PanelLink to={url} target="_blank" rel="noopener noreferrer">{name}</PanelLink> : <Text as="span" tone="inherit">{name}</Text>}
      {note !== '' ? <Text as="span" tone="muted" size="caption">{note}</Text> : null}
    </span>
  );
}

function TimelineStep({ step, days }: { step: WhatsAppTimelineStep; days: number }) {
  const { t } = useT();

  return (
    <Stack gap="2">
      <div className="flex flex-wrap items-center gap-2">
        <Text as="span" tone="inherit" weight="medium">{step.label}</Text>
        {step.hint !== null ? <InfoTip label={t('admin.whatsapp_messages.what_does_this_mean')}>{step.hint}</InfoTip> : null}
        {step.at !== null ? <time dateTime={step.at_iso ?? undefined}>{step.at}</time> : null}
      </div>
      {step.note !== null ? <Text tone="muted" size="caption">{step.note}</Text> : null}
      {step.raw !== null ? (
        <details>
          <summary>{t('admin.whatsapp_messages.raw_data')}</summary>
          <Text as="div" size="caption" dir="ltr" preWrap>{step.raw}</Text>
        </details>
      ) : null}
      {step.raw_pruned ? <Text tone="muted" size="caption">{t('admin.whatsapp_messages.raw_removed', { days })}</Text> : null}
    </Stack>
  );
}

/** WhatsApp's `*bold*` markers as <strong>; everything else stays plain text (never HTML from the server). */
function boldText(text: string): ReactNode[] {
  return text.split(/(\*[^*\n]+\*)/u).map((part, index) =>
    part.length > 2 && part.startsWith('*') && part.endsWith('*') ? <strong key={index}>{part.slice(1, -1)}</strong> : <Fragment key={index}>{part}</Fragment>,
  );
}
