import { useState, type FormEvent, type ReactNode } from 'react';
import { Button, ButtonLink } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DatePicker } from '@/components/common/DatePicker';
import { EmptyState } from '@/components/common/EmptyState';
import { Field } from '@/components/common/Field';
import { FormSection } from '@/components/common/FormSection';
import { Icon, SquarePenIcon, TagIcon, Trash2Icon } from '@/components/common/icons';
import { Input } from '@/components/common/Input';
import { ListRow } from '@/components/common/List';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { Select } from '@/components/common/Select';
import { Stack } from '@/components/common/layout/layout';
import { Text } from '@/components/common/Text';
import {
  useCreateTransaction,
  useDeleteTransaction,
  useUpdateTransaction,
  type IncomeTransaction,
  type TransactionFields,
} from '@/lib/api/physio/income';
import { useSettingsCategories } from '@/lib/api/physio/settings';
import type { FieldErrors } from '@/lib/api/mutation';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { t } from '@/lib/i18n/t';

const today = (): string => new Date().toISOString().slice(0, 10);

const blank = (): TransactionFields => ({
  type: 'income',
  transaction_category_id: '',
  description: '',
  amount: '',
  transaction_date: today(),
});

type Props = {
  rows: IncomeTransaction[];
  currency: string;
  loading: boolean;
  refetching: boolean;
  error: boolean;
  onRetry: () => void;
  onSaved: () => void;
  pagination?: {
    page: number;
    lastPage: number;
    onPage: (page: number) => void;
  };
};

/** Accounting: Quick Entry plus the period's transactions with edit / delete. */
export function IncomeAccountingTab({
  rows,
  currency,
  loading,
  refetching,
  error,
  onRetry,
  onSaved,
  pagination,
}: Props) {
  const [quick, setQuick] = useState<TransactionFields>(blank);
  const [deleting, setDeleting] = useState<IncomeTransaction | null>(null);

  const quickSave = useCreateTransaction();
  const edit = useFormModal(useUpdateTransaction(), {
    empty: blank,
    variables: (fields, row: IncomeTransaction | null) => ({ ...fields, id: row?.id ?? '' }),
    onSaved,
  });
  const remove = useDeleteTransaction();

  const quickCategories = useSettingsCategories(quick.type);
  const editCategories = useSettingsCategories(edit.fields.type);
  const amountHint = currency === 'LBP'
    ? t('physio.income_statement_page.amount_lbp_hint')
    : t('physio.income_statement_page.amount_usd_hint');

  const patchQuick = (patch: Partial<TransactionFields>) => {
    setQuick((current) => {
      if (patch.type !== undefined && patch.type !== current.type) {
        return { ...current, ...patch, transaction_category_id: '' };
      }
      return { ...current, ...patch };
    });
  };

  const saveQuick = (event: FormEvent) => {
    event.preventDefault();
    quickSave.mutate(quick, {
      onSuccess: () => {
        setQuick(blank());
        quickSave.reset();
        onSaved();
      },
    });
  };

  const openEdit = (row: IncomeTransaction) => edit.openWith({
    type: row.type === 'expense' ? 'expense' : 'income',
    transaction_category_id: row.category_id,
    description: row.category ? row.description : '',
    amount: row.amount_input,
    transaction_date: row.transaction_date,
  }, row);

  const actionsFor = (row: IncomeTransaction) => (
    <span className="flex items-center justify-end gap-1">
      <Button
        variant="ghost"
        size="sm"
        iconOnly
        icon={<Icon icon={SquarePenIcon} />}
        onClick={() => openEdit(row)}
      >
        {`${t('physio.income_statement_page.edit')}: ${row.description}`}
      </Button>
      <Button
        variant="danger"
        size="sm"
        iconOnly
        icon={<Icon icon={Trash2Icon} />}
        onClick={() => setDeleting(row)}
      >
        {`${t('physio.income_statement_page.delete')}: ${row.description}`}
      </Button>
    </span>
  );

  const columns: DataTableColumn<IncomeTransaction>[] = [
    { key: 'index', header: '#', render: (row) => String(rows.indexOf(row) + 1) },
    { key: 'date', header: t('physio.income_statement_page.date') },
    { key: 'description', header: t('physio.income_statement_page.description'), render: (row) => (row.category ? `${row.description} · ${row.category}` : row.description) },
    { key: 'credit', header: t('physio.income_statement_page.credit_income'), align: 'end', render: (row) => (row.type === 'income' ? `+${row.amount}` : '—') },
    { key: 'debit', header: t('physio.income_statement_page.debit_expense'), align: 'end', render: (row) => (row.type === 'expense' ? `-${row.amount}` : '—') },
    {
      key: 'actions',
      header: <span className="sr-only">{t('physio.income_statement_page.actions')}</span>,
      align: 'end',
      render: actionsFor,
    },
  ];

  return (
    <>
      <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div className="min-w-0">
          <DataTable
            columns={columns}
            rows={rows}
            rowKey={(row) => row.id}
            loading={loading}
            refetching={refetching}
            error={error}
            onRetry={onRetry}
            mobile={(row) => <ListRow title={row.description} meta={`${row.date} · ${row.type === 'income' ? '+' : '-'}${row.amount}`} actions={actionsFor(row)} />}
            empty={<EmptyState title={t('physio.income_statement_page.no_transactions_in_this_period')} description={t('physio.income_statement_page.change_the_period_filter_or_add_a')} />}
            pagination={pagination}
          />
        </div>

        <Card
          title={t('physio.income_statement_page.quick_entry')}
          headerActions={(
            <ButtonLink to="/physio-dashboard/settings?section=categories" variant="ghost" size="sm" icon={<Icon icon={TagIcon} />}>
              {t('physio.income_statement_page.categories')}
            </ButtonLink>
          )}
        >
          <form onSubmit={saveQuick}>
            <TransactionFieldsForm
              idPrefix="quick"
              form={quick}
              errors={quickSave.fieldErrors}
              categories={quickCategories.data ?? []}
              amountHint={amountHint}
              columns={1}
              onChange={patchQuick}
              actions={(
                <Button type="submit" variant="primary" busy={quickSave.isPending} busyLabel={t('physio.income_statement_page.saving')}>
                  {t('physio.income_statement_page.save')}
                </Button>
              )}
            />
          </form>
        </Card>
      </div>

      <FormModal
        title={t('physio.income_statement_page.edit_transaction')}
        dialogId="edit-income-transaction-modal"
        busyLabel={t('physio.income_statement_page.saving')}
        submitLabel={t('physio.income_statement_page.save_changes')}
        {...edit.modal}
      >
        <TransactionFieldsForm
          idPrefix="edit"
          form={edit.fields}
          errors={edit.errors}
          categories={editCategories.data ?? []}
          amountHint={amountHint}
          onChange={(patch) => {
            if (patch.type !== undefined && patch.type !== edit.fields.type) {
              edit.set({ ...patch, transaction_category_id: '' });
              return;
            }
            edit.set(patch);
          }}
        />
      </FormModal>

      <ConfirmModal
        title={t('physio.income_statement_page.delete_transaction')}
        dialogId="delete-income-transaction-modal"
        open={deleting !== null}
        locked={remove.isPending}
        onClose={() => { if (!remove.isPending) setDeleting(null); }}
        onConfirm={() => deleting && remove.mutate(deleting.id, { onSuccess: () => { setDeleting(null); onSaved(); } })}
        confirmLabel={t('physio.income_statement_page.delete')}
        busy={remove.isPending}
        busyLabel={t('physio.income_statement_page.deleting')}
        confirmDisabled={remove.isPending}
        variant="alert"
      >
        <Text>
          {t('physio.income_statement_page.delete_transaction_for')}
          <Text as="strong" weight="medium">{deleting?.description}</Text>
          {t('physio.income_statement_page.this_cannot_be_undone')}
        </Text>
      </ConfirmModal>
    </>
  );
}

function TransactionFieldsForm({
  idPrefix,
  form,
  errors,
  categories,
  amountHint,
  onChange,
  actions,
  columns = 2,
}: {
  idPrefix: string;
  form: TransactionFields;
  errors: FieldErrors;
  categories: { id: string; name: string }[];
  amountHint: string;
  onChange: (patch: Partial<TransactionFields>) => void;
  actions?: ReactNode;
  columns?: 1 | 2;
}) {
  return (
    <Stack gap="4">
      <FormSection title={t('physio.income_statement_page.transaction_details')} columns={columns}>
        <Field id={`${idPrefix}-tx-type`} label={t('physio.income_statement_page.type')} required error={errors.type}>
          <SegmentedControl
            label={t('physio.income_statement_page.type')}
            value={form.type}
            full
            options={[
              { value: 'income', label: t('physio.income_statement_page.income') },
              { value: 'expense', label: t('physio.income_statement_page.expense') },
            ]}
            onChange={(value) => onChange({ type: value === 'expense' ? 'expense' : 'income' })}
          />
        </Field>
        <Field id={`${idPrefix}-tx-category`} label={t('physio.income_statement_page.category')} required error={errors.transaction_category_id}>
          <Select
            id={`${idPrefix}-tx-category`}
            required
            invalid={Boolean(errors.transaction_category_id)}
            value={form.transaction_category_id}
            onChange={(event) => onChange({ transaction_category_id: event.target.value })}
          >
            <option value="">{t('physio.income_statement_page.select')}</option>
            {categories.map((category) => (
              <option key={category.id} value={category.id}>{category.name}</option>
            ))}
          </Select>
        </Field>
        <Field id={`${idPrefix}-tx-amount`} label={t('physio.income_statement_page.amount')} required hint={amountHint} error={errors.amount}>
          <Input
            id={`${idPrefix}-tx-amount`}
            type="text"
            required
            invalid={Boolean(errors.amount)}
            placeholder={amountHint}
            value={form.amount}
            onChange={(event) => onChange({ amount: event.target.value })}
          />
        </Field>
        <Field id={`${idPrefix}-tx-date`} label={t('physio.income_statement_page.date')} required error={errors.transaction_date}>
          <DatePicker
            id={`${idPrefix}-tx-date`}
            required
            invalid={Boolean(errors.transaction_date)}
            value={form.transaction_date}
            onChange={(value) => onChange({ transaction_date: value })}
          />
        </Field>
        <Field id={`${idPrefix}-tx-description`} full label={t('physio.income_statement_page.description')} hint={t('physio.income_statement_page.optional')} error={errors.description}>
          <Input
            id={`${idPrefix}-tx-description`}
            type="text"
            maxLength={255}
            invalid={Boolean(errors.description)}
            placeholder={t('physio.income_statement_page.description_placeholder')}
            value={form.description}
            onChange={(event) => onChange({ description: event.target.value })}
          />
        </Field>
      </FormSection>
      {actions}
    </Stack>
  );
}
