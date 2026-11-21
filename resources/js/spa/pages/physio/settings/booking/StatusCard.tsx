import { BookingCard } from '@/components/common/booking-settings/BookingCard';
import { BookingMasterSwitch } from '@/components/common/booking-settings/BookingControls';
import { BookingCopyButton, BookingLinkBlock, BookingLinkBox, BookingLinkFoot, BookingReason, BookingSteps, BookingStatusLine, type BookingStatusLink } from '@/components/common/booking-settings/BookingStatus';
import { BOOKING_BTN_QUIET, BOOKING_BTN_RAW } from '@/components/common/booking-settings/classes';
import { Button } from '@/components/common/Button';
import { DropdownMenu, DropdownMenuItem } from '@/components/common/DropdownMenu';
import { Text } from '@/components/common/Text';
import { EllipsisIcon, Icon, MessageSquareMoreIcon, RefreshCwIcon } from '@/components/common/icons';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { useState } from 'react';
import { t } from '@/lib/i18n/t';
import { BOOKING_QR_PNG_URL, BOOKING_QR_SVG_URL, useResetBookingLink, type BookingSettingsPayload } from '../../../../lib/api/physio/settings';
import { setupStatus, type BookingDraft } from './logic';

const SUBSCRIPTION_URL = '/physio-dashboard/subscription';

/** Where the status line's link goes: the live page in a new tab, or the place on this page (or the subscription) that fixes the state. */
function statusLink(server: BookingSettingsPayload): BookingStatusLink | undefined {
  const { state, link_label: label } = server.page_status;
  if (label === null) return undefined;
  if (state === 'live') return { label, href: server.link.url, external: true };
  if (state === 'switched_off') return { label, href: '#booking-enabled' };
  if (state === 'subscription_ended') return { label, href: SUBSCRIPTION_URL };
  if (state === 'no_location' || state === 'no_hours') return { label, href: '#booking-where-and-when' };

  return undefined;
}

/** The first card: the booking switch, the page status, the setup steps, the link and what to do with it. */
export function StatusCard({ server, draft, dirty, onEnabled }: { server: BookingSettingsPayload; draft: BookingDraft; dirty: boolean; onEnabled: (enabled: boolean) => void }) {
  const [resetOpen, setResetOpen] = useState(false);
  const reset = useResetBookingLink();
  const status = setupStatus(draft);
  const locked = !status.canEnable && !draft.form.enabled;
  const reason =
    status.reason === 'no_location'
      ? t('physio.settings_booking_tab.reason_no_location')
      : status.reason === 'not_offered'
        ? t('physio.settings_booking_tab.reason_not_offered')
        : t('physio.settings_booking_tab.reason_no_hours', { names: status.withoutHours.join(t('physio.settings_booking_tab.list_separator')) });
  const stepStatus = (done: boolean) => (done ? t('physio.settings_booking_tab.step_done') : t('physio.settings_booking_tab.step_todo'));
  const whatsApp = `https://wa.me/?text=${encodeURIComponent(server.link.url)}`;

  return (
    <BookingCard
      title={t('physio.settings_booking_tab.heading')}
      headerActions={
        <BookingMasterSwitch
          id="booking-enabled"
          label={t('physio.settings_booking_tab.enabled_label')}
          hint={t('physio.settings_booking_tab.enabled_info')}
          infoLabel={t('physio.settings_booking_tab.info_label', { label: t('physio.settings_booking_tab.enabled_label') })}
          describedBy={locked ? 'booking-enabled-reason' : undefined}
          checked={draft.form.enabled}
          disabled={locked}
          onChange={onEnabled}
        />
      }
    >
      {dirty ? (
        <BookingStatusLine
          tone="warning"
          label={t('physio.booking_block.page_label')}
          text={t('physio.booking_block.status_unsaved')}
          link={{ label: t('physio.booking_block.status_unsaved_link'), href: '#booking-savebar' }}
        />
      ) : (
        <BookingStatusLine tone={server.page_status.tone} label={t('physio.booking_block.page_label')} text={server.page_status.text} link={statusLink(server)} />
      )}
      {locked ? <BookingReason id="booking-enabled-reason">{reason}</BookingReason> : null}
      {!server.form.enabled ? (
        <BookingSteps
          label={t('physio.settings_booking_tab.steps_label')}
          steps={[
            { label: t('physio.settings_booking_tab.step_places'), done: status.steps.places, status: stepStatus(status.steps.places) },
            { label: t('physio.settings_booking_tab.step_hours'), done: status.steps.hours, status: stepStatus(status.steps.hours) },
            { label: t('physio.settings_booking_tab.step_enable'), done: status.steps.enabled, status: stepStatus(status.steps.enabled) },
          ]}
        />
      ) : null}
      <BookingLinkBlock
        box={<BookingLinkBox label={t('physio.settings_booking_tab.link_label')} display={server.link.display} />}
        foot={
          <BookingLinkFoot
            qrLabel={t('physio.settings_booking_tab.qr_label')}
            qrGroupLabel={t('physio.settings_booking_tab.qr_group')}
            qr={[
              { label: t('physio.settings_booking_tab.png'), ariaLabel: t('physio.settings_booking_tab.qr_png'), href: BOOKING_QR_PNG_URL },
              { label: t('physio.settings_booking_tab.svg'), ariaLabel: t('physio.settings_booking_tab.qr_svg'), href: BOOKING_QR_SVG_URL },
            ]}
            end={server.page_status.month_line}
          />
        }
      >
        <BookingCopyButton text={server.link.url} label={t('physio.settings_booking_tab.copy_link')} copiedLabel={t('physio.settings_booking_tab.copied')} />
        <a data-quiet href={whatsApp} target="_blank" rel="noopener noreferrer" className={BOOKING_BTN_RAW}>
          <Icon icon={MessageSquareMoreIcon} />
          <span>{t('physio.settings_booking_tab.share_whatsapp')}</span>
        </a>
        <DropdownMenu
          align="end"
          appearance="physio"
          label={t('physio.settings_booking_tab.link_menu')}
          trigger={
            <Button variant="outlined" size="record" iconOnly icon={<Icon icon={EllipsisIcon} />} data-menu data-quiet className={`h-10 w-10 min-w-10 rounded-[0.65rem] px-0 py-0 max-lg:min-h-10 max-lg:min-w-10 ${BOOKING_BTN_QUIET}`}>
              {t('physio.settings_booking_tab.link_menu')}
            </Button>
          }
        >
          <DropdownMenuItem tone="danger" icon={<Icon icon={RefreshCwIcon} />} onSelect={() => setResetOpen(true)}>
            {t('physio.settings_booking_tab.reset_menu')}
          </DropdownMenuItem>
        </DropdownMenu>
      </BookingLinkBlock>
      <ConfirmModal
        title={t('physio.settings_booking_tab.reset_title')}
        subtitle={t('physio.settings_booking_tab.reset_subtitle')}
        dialogId="booking-reset"
        open={resetOpen}
        locked={reset.isPending}
        onClose={() => setResetOpen(false)}
        onConfirm={() => reset.mutate(undefined, { onSuccess: () => setResetOpen(false) })}
        confirmLabel={t('physio.settings_booking_tab.reset_link')}
        cancelLabel={t('physio.settings_booking_tab.keep_link')}
        busy={reset.isPending}
        busyLabel={t('physio.settings_booking_tab.resetting')}
        variant="danger"
      >
        <Text>{t('physio.settings_booking_tab.reset_text')}</Text>
      </ConfirmModal>
    </BookingCard>
  );
}
