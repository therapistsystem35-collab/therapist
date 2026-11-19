import { Badge } from '@/components/common/Badge';
import { DatePicker } from '@/components/common/DatePicker';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { Label } from '@/components/common/Label';
import { FormModal } from '@/components/common/modal/FormModal';
import { ModalFieldCell, ModalFieldGrid, PhysioModalForm } from '@/components/common/modal/PhysioModalForm';
import { ModalSection } from '@/components/common/SectionLabel';
import { useRecordPayment, type SessionPanelData } from '@/lib/api/physio/caseSession';
import { useCaseUnsaved } from '../caseUnsaved';
import { panelText } from './sessionFormat';
import { useOpenFields } from './useOpenFields';

const FORM_ID = 'session-payment-form';

/** The symbol of a currency code (CurrencyHelper::MAP); payments are stored in USD, so USD is the default. */
const SYMBOLS: Record<string, string> = { USD: '$', LBP: 'L.L' };

/** Add Payment (Filament add-session-payment-modal.blade.php): the amount, its date and the fixed Session Fees category. */
export function AddPaymentModal({
  patientId,
  caseId,
  session,
  currency,
  open,
  onClose,
}: {
  patientId: string;
  caseId: string;
  session: SessionPanelData;
  /** The therapist's currency code; the amount label shows its symbol. */
  currency?: string;
  open: boolean;
  onClose: () => void;
}) {
  const save = useRecordPayment(patientId, caseId, session.id);
  const { fields, set, dirty } = useOpenFields(open, () => ({ amount: '', transactionDate: session.date }));
  const errors = save.fieldErrors;
  useCaseUnsaved('session-payment', dirty);

  const close = () => {
    save.reset();
    onClose();
  };
  const submit = () => save.mutate(fields, { onSuccess: onClose });

  return (
    <FormModal
      title={panelText('add_payment')}
      subtitle={panelText('add_payment_subtitle')}
      dialogId="session-add-payment"
      size="form"
      frame="physio"
      mobileFullScreen
      open={open}
      onClose={close}
      busy={save.isPending}
      dirty={dirty}
      formId={FORM_ID}
      submitLabel={panelText('save_payment')}
      busyLabel={panelText('saving')}
    >
      <PhysioModalForm id={FORM_ID} pending={save.isPending} onSubmit={submit}>
        <ModalSection label={panelText('section_payment_details')} labelId="session-payment-section">
          <ModalFieldGrid>
            <ModalFieldCell>
              <Field id="session-payment-amount" label={panelText('amount_label', { symbol: SYMBOLS[currency ?? 'USD'] ?? currency ?? '$' })} required error={errors['paymentForm.amount']}>
                <Input type="number" step="0.01" min="0.01" required placeholder={panelText('amount_placeholder')} value={fields.amount} onChange={(event) => set({ amount: event.target.value })} />
              </Field>
            </ModalFieldCell>
            <ModalFieldCell>
              <Field id="session-payment-date" label={panelText('field_date')} required error={errors['paymentForm.transactionDate']}>
                <DatePicker required iconPosition="end" value={fields.transactionDate} onChange={(transactionDate) => set({ transactionDate })} />
              </Field>
            </ModalFieldCell>
            <ModalFieldCell wide>
              <Label>{panelText('category')}</Label>
              <div className="flex">
                <Badge tone="primary">{panelText('category_session_fees')}</Badge>
              </div>
            </ModalFieldCell>
          </ModalFieldGrid>
        </ModalSection>
      </PhysioModalForm>
    </FormModal>
  );
}
