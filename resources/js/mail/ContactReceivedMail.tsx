import { z } from 'zod';
import { useT } from '@/lib/i18n/I18nProvider';
import { MailLayout } from './MailLayout';
import { MailDetails, MailNote, MailPanel, MailPreformatted } from './parts';

/**
 * A public contact form enquiry, to the TheraLink inbox (App\Domains\PublicIntake\Submissions\Mail\ContactFormReceived).
 * Everything in it was typed by a visitor, so the mail says so first.
 */
export const contactReceivedSchema = z.object({
  name: z.string(),
  email: z.string(),
  /** Empty when the visitor gave none. */
  phoneDisplay: z.string(),
  enquiryTypeLabel: z.string(),
  subject: z.string(),
  message: z.string(),
  /** Formatted in the app's timezone. */
  submittedAt: z.string(),
});

export type ContactReceivedProps = z.infer<typeof contactReceivedSchema>;

export const contactReceivedFixture: ContactReceivedProps = {
  name: 'Lina Saad',
  email: 'lina@example.test',
  phoneDisplay: '+961 71 123 456',
  enquiryTypeLabel: 'Plans and pricing',
  subject: 'Clinic plan',
  message: 'I would like to know more about the clinic plan.\nCan you call me?',
  submittedAt: '2026-10-15 09:00:00 EEST',
};

export function ContactReceivedMail(props: ContactReceivedProps) {
  const { t } = useT();

  return (
    <MailLayout title={t('mail.contact_received.title')}>
      <MailNote>{t('mail.contact_received.warning')}</MailNote>
      <MailDetails
        rows={[
          { label: t('mail.contact_received.submitted'), value: props.submittedAt },
          { label: t('mail.contact_received.name'), value: props.name },
          { label: t('mail.contact_received.email'), value: props.email },
          { label: t('mail.contact_received.phone'), value: props.phoneDisplay === '' ? t('mail.contact_received.phone_missing') : props.phoneDisplay },
          { label: t('mail.contact_received.enquiry_type'), value: props.enquiryTypeLabel },
          { label: t('mail.contact_received.subject_label'), value: props.subject },
        ]}
      />
      <MailPanel title={t('mail.contact_received.message')}>
        <MailPreformatted text={props.message} />
      </MailPanel>
    </MailLayout>
  );
}
