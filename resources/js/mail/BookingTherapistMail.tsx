import { z } from 'zod';
import { useT } from '@/lib/i18n/I18nProvider';
import { MailLayout } from './MailLayout';
import { MailButton, MailDetails, MailText } from './parts';

/**
 * The therapist's booking emails (App\Domains\Booking\Mail\Booking{Request,Confirmed,CancelledByPatient,ChangedByPatient}Mail,
 * spec 12.1). Patient name, date, time, length, location, new or returning, and one button. Never a phone,
 * file number or other identity data. Dates, times and the length come formatted in the mail's language.
 */
export const bookingTherapistSchema = z.object({
  kind: z.enum(['request', 'confirmed', 'cancelled', 'changed']),
  therapistName: z.string().min(1),
  patientName: z.string().min(1),
  dateLabel: z.string().min(1),
  timeLabel: z.string().min(1),
  durationLabel: z.string().min(1),
  locationName: z.string(),
  returning: z.boolean(),
  buttonUrl: z.string().url(),
  // The same patient's other changed bookings, merged into this one email.
  moreLines: z.array(z.string()).default([]),
});

export type BookingTherapistProps = z.input<typeof bookingTherapistSchema>;

export const bookingTherapistFixture: BookingTherapistProps = {
  kind: 'request',
  therapistName: 'Rana Khoury',
  patientName: 'Rami Haddad',
  dateLabel: 'Wednesday 4 November',
  timeLabel: '10:00',
  durationLabel: '45 min',
  locationName: 'Hamra Clinic',
  returning: false,
  buttonUrl: 'https://theralink.test/physio/appointments',
};

/** The `:patient … :date … :time … :location` replacements of the subject and the lead line. */
export function bookingLine(props: BookingTherapistProps) {
  return { patient: props.patientName, date: props.dateLabel, time: props.timeLabel, location: props.locationName };
}

export function BookingTherapistMail(props: BookingTherapistProps) {
  const { t } = useT();
  const line = bookingLine(props);

  return (
    <MailLayout title={t(`booking_mail.${props.kind}.subject`, line)} portal="physio">
      <MailText portal="physio">{t('booking_mail.greeting', { name: props.therapistName })}</MailText>
      <MailText portal="physio" strong>
        {t(`booking_mail.${props.kind}.line`, line)}
      </MailText>
      {props.moreLines?.map((text) => (
        <MailText key={text} portal="physio">
          {text}
        </MailText>
      ))}
      <MailDetails
        portal="physio"
        rows={[
          { label: t('booking_mail.detail_when'), value: `${props.dateLabel}, ${props.timeLabel}` },
          { label: t('booking_mail.detail_duration'), value: props.durationLabel },
          { label: t('booking_mail.detail_location'), value: props.locationName },
          { label: t('booking_mail.detail_patient'), value: props.returning ? t('booking_mail.returning') : t('booking_mail.new') },
        ]}
      />
      <MailButton portal="physio" href={props.buttonUrl}>
        {t(`booking_mail.${props.kind}.button`)}
      </MailButton>
    </MailLayout>
  );
}
