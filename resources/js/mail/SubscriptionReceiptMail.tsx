import { z } from 'zod';
import { useT } from '@/lib/i18n/I18nProvider';
import { MailLayout } from './MailLayout';
import { MailDetails, MailText } from './parts';

/** Payment confirmation, the receipt PDF attached (App\Domains\Subscriptions\Mail\SubscriptionReceiptMail). */
export const subscriptionReceiptSchema = z.object({
  receiptNumber: z.string().min(1),
  therapistName: z.string(),
  planName: z.string(),
  months: z.string(),
  amount: z.string(),
  paidOn: z.string(),
  reference: z.string(),
  oldEndDate: z.string(),
  newEndDate: z.string(),
});

export type SubscriptionReceiptProps = z.infer<typeof subscriptionReceiptSchema>;

export const subscriptionReceiptFixture: SubscriptionReceiptProps = {
  receiptNumber: 'INV-2026-000042',
  therapistName: 'Maya Haddad',
  planName: 'Starter',
  months: '1 month',
  amount: '20.00 USD',
  paidOn: 'Dec 13, 2026',
  reference: 'tl_example',
  oldEndDate: 'Dec 20, 2026',
  newEndDate: 'Jan 19, 2027',
};

const ROWS = ['planName', 'months', 'amount', 'paidOn', 'reference', 'oldEndDate', 'newEndDate'] as const;

export function SubscriptionReceiptMail(props: SubscriptionReceiptProps) {
  const { t } = useT();

  return (
    <MailLayout title={t('mail.subscription_receipt.title')} portal="physio">
      <MailText portal="physio">{t('mail.subscription_receipt.greeting', { name: props.therapistName })}</MailText>
      <MailText portal="physio" strong>
        {t('mail.subscription_receipt.line', { date: props.newEndDate })}
      </MailText>
      <MailDetails portal="physio" rows={ROWS.map((key) => ({ label: t(`print.payment_receipt.${key}`), value: props[key] }))} />
      <MailText portal="physio" muted>
        {t('mail.subscription_receipt.attached')}
      </MailText>
    </MailLayout>
  );
}
