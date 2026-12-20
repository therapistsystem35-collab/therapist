import { z } from 'zod';
import { MailLayout } from './MailLayout';
import { MailButton, MailText } from './parts';

/**
 * A short therapist notice about a booking request (App\Domains\Booking\Mail\BookingProposalNotSentMail): one line and one
 * button. The PHP side sends the strings already translated, so no patient identity beyond the name in the line.
 */
export const bookingNoticeSchema = z.object({
  title: z.string().min(1),
  line: z.string().min(1),
  buttonLabel: z.string().min(1),
  buttonUrl: z.string().url(),
});

export type BookingNoticeProps = z.infer<typeof bookingNoticeSchema>;

export const bookingNoticeFixture: BookingNoticeProps = {
  title: 'Time not sent to Rami Haddad',
  line: 'The time you proposed to Rami Haddad was taken before the message went out. Nothing was sent; the request is waiting for you.',
  buttonLabel: 'Open requests',
  buttonUrl: 'https://theralink.test/physio/appointments?booking_requests=1',
};

export function BookingNoticeMail(props: BookingNoticeProps) {
  return (
    <MailLayout title={props.title} portal="physio">
      <MailText portal="physio">{props.line}</MailText>
      <MailButton portal="physio" href={props.buttonUrl}>
        {props.buttonLabel}
      </MailButton>
    </MailLayout>
  );
}
