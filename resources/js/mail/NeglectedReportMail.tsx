import { z } from 'zod';
import { useT } from '@/lib/i18n/I18nProvider';
import { MailLayout } from './MailLayout';
import { MailText } from './parts';

/**
 * The monthly neglected cases report, to the therapist, with the PDF attached
 * (App\Domains\Patients\Mail\MonthlyNeglectedCasesReportMail).
 */
export const neglectedReportSchema = z.object({
  therapistName: z.string().min(1),
  /** "September 2026". */
  monthLabel: z.string().min(1),
  caseCount: z.number().int().min(0),
});

export type NeglectedReportProps = z.infer<typeof neglectedReportSchema>;

export const neglectedReportFixture: NeglectedReportProps = {
  therapistName: 'Rana Khoury',
  monthLabel: 'September 2026',
  caseCount: 3,
};

export function NeglectedReportMail(props: NeglectedReportProps) {
  const { t, tChoice } = useT();

  return (
    <MailLayout title={t('mail.neglected_report.title')} portal="physio">
      <MailText portal="physio">{t('mail.neglected_report.greeting', { name: props.therapistName })}</MailText>
      <MailText portal="physio">{t('mail.neglected_report.attached', { month: props.monthLabel })}</MailText>
      <MailText portal="physio">{tChoice('mail.neglected_report.contains', props.caseCount)}</MailText>
      <MailText portal="physio" muted>
        {t('mail.neglected_report.confidential')}
      </MailText>
    </MailLayout>
  );
}
