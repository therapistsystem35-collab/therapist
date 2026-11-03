import { z } from 'zod';
import { useT } from '@/lib/i18n/I18nProvider';
import { MailLayout } from './MailLayout';
import { MailDetails, MailLink, MailPanel, MailPreformatted } from './parts';

/** A website contact message, to the TheraLink inbox (App\Domains\Contact\Mail\ContactSubmissionMail). */
export const contactSubmissionSchema = z.object({
  name: z.string(),
  email: z.string(),
  message: z.string(),
});

export type ContactSubmissionProps = z.infer<typeof contactSubmissionSchema>;

export const contactSubmissionFixture: ContactSubmissionProps = {
  name: 'Lina Saad',
  email: 'lina@example.test',
  message: 'I would like to know more about the clinic plan.\nCan you call me?',
};

export function ContactSubmissionMail(props: ContactSubmissionProps) {
  const { t } = useT();

  return (
    <MailLayout title={t('mail.contact_submission.title')}>
      <MailDetails
        rows={[
          { label: t('mail.contact_submission.name'), value: props.name },
          { label: t('mail.contact_submission.email'), value: <MailLink href={`mailto:${props.email}`}>{props.email}</MailLink> },
        ]}
      />
      <MailPanel title={t('mail.contact_submission.message')}>
        <MailPreformatted text={props.message} />
      </MailPanel>
    </MailLayout>
  );
}
