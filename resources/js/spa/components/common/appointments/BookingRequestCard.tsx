import { Alert } from '@/components/common/Alert';
import { Avatar } from '@/components/common/Avatar';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Checkbox } from '@/components/common/Checkbox';
import { Text } from '@/components/common/Text';
import { CalendarDaysIcon, CheckIcon, ClockIcon, Icon, MapPinIcon, TriangleAlertIcon, UsersRoundIcon, XIcon } from '@/components/common/icons';
import { Cluster } from '@/components/common/layout/layout';
import type { BookingRequestRow } from '@/lib/api/physio/appointments';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n/I18nProvider';
import { ProposalWaiting } from './ProposalWaiting';
import { RequestContact } from './RequestContact';

type BookingRequestCardProps = {
  row: BookingRequestRow;
  selected: boolean;
  onSelect?: (selected: boolean) => void;
  onAccept: () => void;
  onOptions: () => void;
  onEdit: () => void;
  onPropose: () => void;
  onWithdraw: () => void;
  onSendNow: () => void;
  onReject: () => void;
  onReset: () => void;
  acceptingId?: string;
  withdrawing: boolean;
  resetting: boolean;
};

export function BookingRequestCard({
  row, selected, onSelect, onAccept, onOptions, onEdit, onPropose, onWithdraw, onSendNow, onReject, onReset,
  acceptingId, withdrawing, resetting,
}: BookingRequestCardProps) {
  const { t } = useT();
  const initials = row.name.trim().split(/\s+/).slice(0, 2).map((word) => word.charAt(0)).join('').toUpperCase();
  const name = <Text as="span" size="base" weight="semibold" dir="auto">{row.name}</Text>;

  return (
    <li
      className={cn(
        'flex min-w-0 flex-col gap-3 rounded-xl border bg-card p-3 text-sm shadow-sm [overflow-wrap:anywhere] sm:p-4',
        selected ? 'border-primary ring-1 ring-primary/25' : 'border-border',
      )}
      data-request-row
    >
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div className="flex min-w-0 items-center gap-2.5">
          {onSelect ? null : <Avatar size="md" tone="primary" fallback={initials} />}
          <div className="flex min-w-0 flex-col items-start gap-0.5 text-xs">
            {onSelect
              ? <Checkbox id={`request-${row.id}`} label={name} checked={selected} onCheckedChange={onSelect} />
              : name}
            <span className={cn('text-muted-foreground', onSelect && 'ps-6')}>{row.typeLabel}</span>
          </div>
        </div>
        {row.timeLeft ? (
          <Badge tone={row.expiresSoon ? 'danger' : 'warning'}>
            <Icon icon={row.expiresSoon ? TriangleAlertIcon : ClockIcon} />
            {row.timeLeft}
          </Badge>
        ) : null}
      </div>

      {row.proposal ? <ProposalWaiting proposal={row.proposal} busy={withdrawing} onCancel={onWithdraw} onSendNow={onSendNow} /> : null}
      <div className="grid grid-cols-[auto_minmax(0,1fr)] items-center gap-x-2 gap-y-1.5 rounded-lg bg-primary/8 px-3 py-2.5 text-primary-ink">
        <Icon icon={CalendarDaysIcon} />
        <div className="flex flex-wrap items-baseline justify-between gap-x-2 gap-y-1">
          <Text as="span" weight="semibold" tone="inherit">{row.dateLabel} · {row.timeLabel}</Text>
          <Text as="span" size="caption" tone="inherit">{row.durationLabel}</Text>
        </div>
        {row.locationName ? (
          <>
            <Icon icon={MapPinIcon} />
            <Text size="label">{row.locationName}</Text>
          </>
        ) : null}
      </div>

      <div className="flex flex-col gap-2">
        {row.forText || row.editDetails ? (
          <div className="flex items-start gap-2 text-muted-foreground" data-booking-for={row.forText ? true : undefined}>
            {row.forText ? <Icon icon={UsersRoundIcon} /> : null}
            <div className="min-w-0 grow">{row.forText ? <Text size="label">{row.forText}</Text> : null}</div>
            {row.editDetails ? (
              <Button writes touch variant="secondary" size="sm" onClick={onEdit}>{t('physio.appointments_page.edit_details')}</Button>
            ) : null}
          </div>
        ) : null}
        <RequestContact
          phone={row.phone}
          whatsAppUrl={row.proposal ? row.proposal.whatsAppUrl : row.whatsAppUrl}
          callUrl={row.callUrl}
          whatsAppLabel={t('physio.appointments_page.whatsapp')}
          callLabel={t('physio.appointments_page.call')}
        />
        {row.ownerPatientName ? (
          <div data-owner-file>
            <Text size="caption" tone="muted">{t('physio.appointments_page.number_on_file', { name: row.ownerPatientName })}</Text>
          </div>
        ) : null}
      </div>

      {row.conflictText ? <Alert tone="warning" icon={TriangleAlertIcon}>{row.conflictText}</Alert> : null}
      {row.limitWarning ? <div data-limit-warning><Alert tone="warning" icon={TriangleAlertIcon}>{row.limitWarning}</Alert></div> : null}
      {row.proposalLimitText ? <div data-proposal-limit><Alert tone="warning" icon={TriangleAlertIcon}>{row.proposalLimitText}</Alert></div> : null}
      {row.blockedText ? <Alert tone="danger" icon={TriangleAlertIcon}>{row.blockedText}</Alert> : null}
      {row.strikes > 0 ? (
        <Cluster>
          <Text size="caption" tone="muted">{t('physio.appointment_status.missed_bookings')}: {row.strikesLabel}</Text>
          <Button writes touch variant="secondary" size="sm" disabled={resetting} onClick={onReset}>{t('physio.appointment_status.reset')}</Button>
        </Cluster>
      ) : null}

      <div className="flex flex-col gap-2 border-t border-border pt-3">
        {row.canAccept && row.canChoose ? (
          <div className="flex flex-wrap gap-2">
            <Button writes touch variant="tinted" faceClassName="grow" onClick={onOptions}>{t('physio.appointments_page.more_options')}</Button>
          </div>
        ) : null}
        <div className="flex flex-wrap gap-2">
          <Button writes touch variant="danger-outline" icon={<Icon icon={XIcon} />} faceClassName="grow" onClick={onReject}>
            {t('physio.appointments_page.reject')}
          </Button>
          {row.canPropose ? (
            <Button writes touch variant="tinted" faceClassName="grow" onClick={onPropose}>{t('physio.appointments_page.propose_time')}</Button>
          ) : null}
          {row.proposal?.sent ? (
            <Button writes touch variant="secondary" faceClassName="grow" disabled={withdrawing} onClick={onWithdraw}>
              {t('physio.appointments_page.cancel_proposal')}
            </Button>
          ) : null}
          {row.canAccept ? (
            <Button
              writes touch icon={<Icon icon={CheckIcon} />} faceClassName="grow-2"
              disabled={acceptingId !== undefined}
              busy={acceptingId === row.id}
              busyLabel={t('physio.appointments_page.accepting')}
              onClick={onAccept}
            >
              {t('physio.appointments_page.accept')}
            </Button>
          ) : null}
          {!row.canAccept && !row.proposal && row.acceptBlockedText ? (
            <div className="flex w-full flex-col gap-1" data-accept-blocked>
              <Button writes touch icon={<Icon icon={CheckIcon} />} disabled>{t('physio.appointments_page.accept')}</Button>
              <Text size="caption" tone="muted">{row.acceptBlockedText}</Text>
            </div>
          ) : null}
        </div>
      </div>
    </li>
  );
}
