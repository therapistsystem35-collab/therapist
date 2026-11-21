import { DatePicker } from '@/components/common/DatePicker';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import type { FieldErrors } from '@/lib/api/mutation';
import type { TransactionFields } from '@/lib/api/physio/income';
import { formatAmountInput, stripAmountInput } from '@/lib/format/statementAmount';
import { t } from '@/lib/i18n/t';

export const today = (): string => new Date().toISOString().slice(0, 10);

export const blankTransaction = (): TransactionFields => ({
  type: 'income',
  transaction_category_id: '',
  description: '',
  amount: '',
  transaction_date: today(),
});

/** Changing the type clears the category, as Filament does; the amount is kept as typed, with its separators. */
export function patchTransaction(current: TransactionFields, patch: Partial<TransactionFields>): TransactionFields {
  const next = { ...current, ...patch };
  if (patch.amount !== undefined) {
    next.amount = formatAmountInput(patch.amount);
  }
  return patch.type !== undefined && patch.type !== current.type ? { ...next, transaction_category_id: '' } : next;
}

/** The fields as the API takes them: the amount without separators. */
export const submittable = (fields: TransactionFields): TransactionFields => ({ ...fields, amount: stripAmountInput(fields.amount) });

/**
 * Filament's five transaction fields in its order (Type, Category, Description, Amount, Date), as bare cells for a grid:
 * the Quick Entry row and the Add / Edit modals lay the same cells out. `idPrefix` keeps the ids apart when two forms
 * are mounted.
 */
export function TransactionFieldCells({
  idPrefix,
  form,
  errors,
  categories,
  currency,
  descriptionFull = false,
  onChange,
}: {
  idPrefix: string;
  form: TransactionFields;
  errors: FieldErrors;
  categories: { id: string; name: string }[];
  currency: string;
  descriptionFull?: boolean;
  onChange: (patch: Partial<TransactionFields>) => void;
}) {
  const lbp = currency === 'LBP';
  const unit = lbp ? t('physio.income_statement_page.amount_unit_lbp') : t('physio.income_statement_page.amount_unit_usd');

  return (
    <>
      <Field id={`${idPrefix}-type`} label={t('physio.income_statement_page.type')} required error={errors.type}>
        <Select id={`${idPrefix}-type`} required value={form.type} onChange={(event) => onChange({ type: event.target.value === 'expense' ? 'expense' : 'income' })}>
          <option value="income">{t('physio.income_statement_page.income')}</option>
          <option value="expense">{t('physio.income_statement_page.expense')}</option>
        </Select>
      </Field>
      <Field id={`${idPrefix}-category`} label={t('physio.income_statement_page.category')} required error={errors.transaction_category_id}>
        <Select id={`${idPrefix}-category`} required value={form.transaction_category_id} onChange={(event) => onChange({ transaction_category_id: event.target.value })}>
          <option value="">{t('physio.income_statement_page.select')}</option>
          {categories.map((category) => (
            <option key={category.id} value={category.id}>{category.name}</option>
          ))}
        </Select>
      </Field>
      <Field id={`${idPrefix}-description`} full={descriptionFull} label={t('physio.income_statement_page.description')} error={errors.description}>
        <Input
          id={`${idPrefix}-description`}
          type="text"
          maxLength={255}
          placeholder={t('physio.income_statement_page.description_placeholder')}
          value={form.description}
          onChange={(event) => onChange({ description: event.target.value })}
        />
      </Field>
      <Field id={`${idPrefix}-amount`} label={`${t('physio.income_statement_page.amount')} ${unit}`} required error={errors.amount}>
        <Input
          id={`${idPrefix}-amount`}
          type="text"
          inputMode="decimal"
          dir="ltr"
          required
          placeholder={lbp ? t('physio.income_statement_page.amount_lbp_hint') : t('physio.income_statement_page.amount_usd_hint')}
          value={form.amount}
          onChange={(event) => onChange({ amount: event.target.value })}
        />
      </Field>
      <Field id={`${idPrefix}-date`} label={t('physio.income_statement_page.date')} required error={errors.transaction_date}>
        <DatePicker id={`${idPrefix}-date`} required value={form.transaction_date} onChange={(value) => onChange({ transaction_date: value })} />
      </Field>
    </>
  );
}
