import { z } from 'zod';
import { useT } from '@/lib/i18n/I18nProvider';
import { DocumentHeader, Logo, PrintLayout, PrintSection } from './PrintLayout';
import { PrintTable } from './components/PrintTable';

/**
 * The receipt of one confirmed subscription payment (App\Domains\Subscriptions\Services\PaymentReceiptService).
 * Amounts and dates come formatted in the document's language.
 */
export const paymentReceiptSchema = z.object({
  logo: z.string(),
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

export type PaymentReceiptProps = z.infer<typeof paymentReceiptSchema>;

export const paymentReceiptFixture: PaymentReceiptProps = {
  logo: '',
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

const ROWS = ['therapistName', 'planName', 'months', 'amount', 'paidOn', 'reference', 'oldEndDate', 'newEndDate'] as const;

export function PaymentReceipt(props: PaymentReceiptProps) {
  const { t } = useT();

  return (
    <PrintLayout
      title={t('print.payment_receipt.title')}
      header={
        <DocumentHeader
          logo={props.logo !== '' ? <Logo src={props.logo} width="sm" /> : undefined}
          title={t('print.payment_receipt.title')}
          meta={[<span key="number" dir="ltr">{props.receiptNumber}</span>]}
        />
      }
    >
      <PrintSection title={t('print.payment_receipt.details')}>
        <PrintTable
          columns={[
            { key: 'label', header: t('print.payment_receipt.item') },
            { key: 'value', header: t('print.payment_receipt.value'), align: 'end' },
          ]}
          rows={ROWS.map((key) => ({ label: t(`print.payment_receipt.${key}`), value: <span dir="auto">{props[key]}</span> }))}
        />
      </PrintSection>
    </PrintLayout>
  );
}
