import { DropdownMenuItem, DropdownMenuLinkItem } from '@/components/common/DropdownMenu';
import { Icon, PencilIcon, Trash2Icon, UserIcon } from '@/components/common/icons';
import { DetailActions, DetailNote, DetailSessionList, DetailSessionRow, DetailSheet, DetailValue, type DetailRow } from '@/components/common/modal/DetailSheet';
import { FormModal } from '@/components/common/modal/FormModal';
import { InlineLink } from '@/components/common/InlineLink';
import { ModalKebabMenu } from '@/components/common/modal/ModalKebabMenu';
import { AppointmentStatusPill, AppointmentTypeBadge, LocationChip, PaymentPill } from '@/components/common/Pill';
import { SoftButton, type SoftButtonTone } from '@/components/common/SoftButton';
import { useAppointmentDetailContext, useSetAppointmentStatus, type AppointmentStatusChoice } from '@/lib/api/physio/appointments';
import { formatClockLabel, formatServerDateTime, formatServerDay, formatWeekdayDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import { PanelLink } from '@/lib/navigation/PanelLink';
import { chainText, detailActions, locationText, STATUS_KEYS, TYPE_KEYS, type AppointmentDetailView } from './appointmentDetail';

/*
 * The appointment detail modal of the physio calendar and of a patient's appointment chain
 * (Filament appointment-detail-modal.blade.php; public/css/filament/Physio/Pages/appointments.css).
 */

const ACTION: Record<AppointmentStatusChoice, { tone: SoftButtonTone; label: string; busy: string }> = {
  completed: { tone: 'success', label: 'complete', busy: 'completing' },
  missed: { tone: 'danger-status', label: 'missed', busy: 'updating' },
  cancelled: { tone: 'neutral', label: 'cancel', busy: 'cancelling' },
  scheduled: { tone: 'primary', label: 'scheduled', busy: 'updating' },
};

export type AppointmentDetailModalProps = {
  detail: AppointmentDetailView | null;
  variant: 'calendar' | 'chain';
  onClose: () => void;
  onDelete: (detail: AppointmentDetailView) => void;
  /** Shows Edit in the actions menu; the page opens its booking form on the appointment. */
  onEdit?: (detail: AppointmentDetailView) => void;
  deleting?: boolean;
  onStatusChanged?: () => void;
};

export function AppointmentDetailModal({ detail, variant, onClose, onDelete, onEdit, deleting = false, onStatusChanged }: AppointmentDetailModalProps) {
  const { locale } = useLocale();
  const status = useSetAppointmentStatus();
  const context = useAppointmentDetailContext(detail?.id ?? null);
  const ctx = context.data;
  const sessions = ctx?.day_sessions ?? [];
  const many = sessions.length > 1;
  const busy = status.isPending || deleting;

  const rows: DetailRow[] = [];
  if (detail) {
    if (detail.timezoneName) {
      rows.push({
        key: 'tz',
        label: t('physio.appointment_detail.time_zone'),
        node: (
          <>
            <DetailValue>{detail.timezoneName}</DetailValue>
            {detail.timezoneNote ? <DetailNote narrow>{detail.timezoneNote}</DetailNote> : null}
          </>
        ),
      });
    }
    if (variant === 'calendar' && detail.isOnlineBooked && detail.onlineBookedAt && detail.onlinePatientType) {
      rows.push({
        key: 'online-booking',
        label: t('physio.appointments_page.booked_online'),
        node: (
          <DetailValue>
            {formatServerDateTime(detail.onlineBookedAt, locale)} · {t(`physio.appointments_page.${detail.onlinePatientType === 'new' ? 'new_patient' : 'returning_patient'}`)}
          </DetailValue>
        ),
      });
    }
    rows.push({
      key: 'type',
      label: t('physio.appointment_detail.type'),
      node: <AppointmentTypeBadge type={detail.typeClass}>{chainText(TYPE_KEYS, detail.typeClass, detail.typeLabel)}</AppointmentTypeBadge>,
    });
    rows.push({
      key: 'location',
      label: t('physio.appointment_detail.location'),
      node: <LocationChip kind={detail.isPrivate ? 'private' : 'clinic'}>{locationText(detail)}</LocationChip>,
    });
    rows.push({
      key: 'status',
      label: t('physio.appointment_detail.status'),
      node: <AppointmentStatusPill status={detail.displayStatusValue}>{chainText(STATUS_KEYS, detail.displayStatusValue, detail.statusLabel)}</AppointmentStatusPill>,
    });
    if (detail.phoneDisplay) {
      rows.push({
        key: 'phone',
        label: t('physio.appointment_detail.phone'),
        node: (
          <InlineLink href={`tel:${detail.phone ?? ''}`} dir="ltr" variant="detail" touchTarget={variant === 'calendar'}>
            {detail.phoneDisplay}
          </InlineLink>
        ),
      });
    }
    if (detail.notes) {
      rows.push({ key: 'notes', label: t('physio.appointment_detail.notes'), node: <DetailValue tone="muted"><bdi dir="auto">{detail.notes}</bdi></DetailValue> });
    }
    if (sessions.length > 0) {
      const amount = ctx?.day_paid_total_label ?? null;
      rows.push({
        key: 'sessions',
        label: (
          <>
            {t('physio.appointment_detail.sessions_this_day')}
            {many ? <>{' '}{t('physio.appointment_detail.sessions_count', { count: sessions.length })}</> : null}
          </>
        ),
        node: (
          <>
            <DetailSessionList>
              {sessions.map((session, index) => {
                const name = session.case_title?.trim() || t('physio.appointment_detail.session');

                return (
                  <DetailSessionRow
                    key={session.id}
                    name={many ? t('physio.appointment_detail.numbered_session', { number: index + 1, name }) : name}
                    trailing={(
                      <PaymentPill size="day" paid={ctx?.day_paid === true} title={amount ? t('physio.appointment_detail.fees_recorded', { amount }) : undefined}>
                        {ctx?.day_paid ? t('physio.appointment_detail.paid') : t('physio.appointment_detail.not_paid')}
                      </PaymentPill>
                    )}
                  />
                );
              })}
            </DetailSessionList>
            {many ? <DetailValue tone="fine">{t('physio.appointment_detail.fees_per_day')}</DetailValue> : null}
          </>
        ),
      });
    }
    if (ctx?.last_session) {
      rows.push({
        key: 'last',
        label: t('physio.appointment_detail.last_session'),
        node: <DetailValue>{formatServerDay(ctx.last_session.date_label, locale, ctx.last_session.date)}</DetailValue>,
      });
    }
  }

  const choose = (choice: AppointmentStatusChoice): void => {
    if (!detail) return;
    status.mutate({ id: detail.id, status: choice }, {
      onSuccess: () => {
        onClose();
        onStatusChanged?.();
      },
    });
  };

  /** An online booking from a returning patient: changing it sends the patient nothing. */
  const returningOnline = detail?.isOnlineBooked === true && detail.onlinePatientType === 'returning';

  return (
    <FormModal
      frame="physio"
      size="detail"
      open={detail !== null}
      onClose={onClose}
      locked={busy}
      dialogId={variant === 'calendar' ? 'appointment-detail' : 'patient-chain-appointment-detail'}
      title={detail?.patientName || t('physio.appointment_detail.appointment')}
      subtitle={detail
        ? t('physio.appointment_detail.subtitle', {
          date_label: locale === 'ar' ? (formatWeekdayDay(detail.date, locale) ?? detail.dateLabel) : detail.dateLabel,
          time_label: formatClockLabel(detail.timeLabel, locale),
          duration_minutes: detail.durationMinutes,
        })
        : ''}
      headerTrailing={detail ? (
        <ModalKebabMenu label={t('physio.appointment_detail.actions')} disabled={status.isPending}>
          {variant === 'calendar' && detail.patientProfileUrl ? (
            <DropdownMenuLinkItem>
              <PanelLink to={detail.patientProfileUrl}>
                <Icon icon={UserIcon} />
                {t('physio.appointment_detail.view_patient')}
              </PanelLink>
            </DropdownMenuLinkItem>
          ) : null}
          {onEdit ? (
            <DropdownMenuItem writes icon={<Icon icon={PencilIcon} />} disabled={busy} onSelect={() => onEdit(detail)}>
              {t('physio.appointment_detail.edit')}
            </DropdownMenuItem>
          ) : null}
          <DropdownMenuItem writes tone="danger" icon={<Icon icon={Trash2Icon} />} disabled={busy} onSelect={() => onDelete(detail)}>
            {t('physio.appointment_detail.delete')}
          </DropdownMenuItem>
        </ModalKebabMenu>
      ) : null}
    >
      {detail ? (
        <>
          <DetailSheet
            rows={rows}
            note={detail.remindersEnabled === false || returningOnline ? (
              <>
                {detail.remindersEnabled === false ? <DetailNote>{t('physio.appointment_detail.reminders_off')}</DetailNote> : null}
                {returningOnline ? <DetailNote>{t('physio.appointment_detail.patient_not_notified')}</DetailNote> : null}
              </>
            ) : undefined}
          />
          <DetailActions>
            {detailActions(detail.statusValue, detail.canRevertToScheduled, detail.hasStarted).map((choice) => {
              const action = ACTION[choice];

              return (
                <SoftButton writes
                  key={choice}
                  tone={action.tone}
                  size="action"
                  busy={status.isPending}
                  busyLabel={t(`physio.appointment_detail.${action.busy}`)}
                  onClick={() => choose(choice)}
                >
                  {t(`physio.appointment_detail.${action.label}`)}
                </SoftButton>
              );
            })}
          </DetailActions>
        </>
      ) : null}
    </FormModal>
  );
}
