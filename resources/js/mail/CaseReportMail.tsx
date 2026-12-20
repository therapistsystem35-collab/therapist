import { z } from 'zod';
import { useT } from '@/lib/i18n/I18nProvider';
import { MailLayout } from './MailLayout';
import { MailText } from './parts';

/** A patient's case report, the PDF attached (App\Domains\PatientPortal\Mail\PatientCaseReportMail). */
export const caseReportSchema = z.object({
  recipientName: z.string().min(1),
  patientName: z.string().min(1),
});

export type CaseReportProps = z.infer<typeof caseReportSchema>;

export const caseReportFixture: CaseReportProps = {
  recipientName: 'Rami Haddad',
  patientName: 'Rami Haddad',
};

export function CaseReportMail(props: CaseReportProps) {
  const { t } = useT();

  return (
    <MailLayout title={t('mail.case_report.title')} portal="patient" footer={t('mail.case_report.sign_off')}>
      <MailText portal="patient">{t('mail.case_report.greeting', { name: props.recipientName })}</MailText>
      <MailText portal="patient">{t('mail.case_report.attached', { patient: props.patientName })}</MailText>
      <MailText portal="patient" muted>
        {t('mail.case_report.private')}
      </MailText>
    </MailLayout>
  );
}
