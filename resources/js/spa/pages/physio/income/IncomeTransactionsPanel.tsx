import { useState } from 'react';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { Grid } from '@/components/common/layout/layout';
import { Icon, PencilIcon, ReceiptTextIcon, Trash2Icon } from '@/components/common/icons';
import { InsightCard } from '@/components/common/insights/InsightCard';
import { InsightSummary } from '@/components/common/insights/InsightSummary';
import { LabelledRowCard } from '@/components/common/LabelledRowCard';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { RowActions } from '@/components/common/RowActions';
import { Text } from '@/components/common/Text';
import {
  useDeleteTransaction,
  useUpdateTransaction,
  type IncomeStatement,
  type IncomeTransaction,
} from '@/lib/api/physio/income';
import { useSettingsCategories } from '@/lib/api/physio/settings';
import { Ltr } from '@/components/common/Ltr';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { formatAmountInput, formatStatementDate } from '@/lib/format/statementAmount';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { t } from '@/lib/i18n/t';
import { blankTransaction, patchTransaction, submittable, TransactionFieldCells } from './TransactionFieldCells';

type Props = {
  statement: IncomeStatement | undefined;
  loading: boolean;
  refetching: boolean;
  /** The 1-based page the cursor stands on, counted by the page (the API sends cursors, not numbers). */
  pageNumber: number;
  onNext: () => void;
  onPrev: () => void;
  /** A transaction was edited or deleted: the page goes back to its first page. */
  onChanged: () => void;
};

/** Sessions: the Transactions card (period range, table, edit and delete, cursor pager). */
export function IncomeTransactionsPanel({ statement, loading, refetching, pageNumber, onNext, onPrev, onChanged }: Props) {
  const { locale } = useLocale();
  const [deleting, setDeleting] = useState<IncomeTransaction | null>(null);
  const rows = statement?.transactions.rows ?? [];
  const meta = statement?.transactions.meta;
  const currency = statement?.currency ?? 'USD';

  const edit = useFormModal(useUpdateTransaction(), {
    empty: blankTransaction,
    variables: (fields, row: IncomeTransaction | null) => ({ ...submittable(fields), id: row?.id ?? '' }),
    onSaved: onChanged,
  });
  const remove = useDeleteTransaction();
  const editCategories = useSettingsCategories(edit.fields.type);

  const openEdit = (row: IncomeTransaction) => edit.openWith({
    type: row.type === 'expense' ? 'expense' : 'income',
    transaction_category_id: row.category_id,
    description: row.category ? row.description : '',
    amount: formatAmountInput(row.amount_input),
    transaction_date: row.transaction_date,
  }, row);

  const actionsFor = (row: IncomeTransaction) => (
    <RowActions
      label={row.description}
      variant="outlined"
      largeTouch
      primary={{ label: t('physio.income_statement_page.edit_transaction_aria'), icon: <Icon icon={PencilIcon} />, onSelect: () => openEdit(row), writes: true }}
      secondary={{ label: t('physio.income_statement_page.delete_transaction_aria'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', onSelect: () => setDeleting(row), writes: true }}
    />
  );

  const description = (row: IncomeTransaction) => (
    <>
      <Text as="div" dir="auto">{row.description}</Text>
      {row.category ? <Text as="div" size="caption" tone="muted" dir="auto">{row.category}</Text> : null}
    </>
  );
  const credit = (row: IncomeTransaction) => row.type === 'income'
    ? <Text as="span" tone="success" weight="semibold"><Ltr>{`+${row.amount}`}</Ltr></Text>
    : <Text as="span" tone="muted">—</Text>;
  const debit = (row: IncomeTransaction) => row.type === 'expense'
    ? <Text as="span" tone="danger" weight="semibold"><Ltr>{`-${row.amount}`}</Ltr></Text>
    : <Text as="span" tone="muted">—</Text>;

  const columns: DataTableColumn<IncomeTransaction>[] = [
    { key: 'date', header: t('physio.income_statement_page.date'), render: (row) => formatStatementDate(row.transaction_date, locale) },
    { key: 'description', header: t('physio.income_statement_page.description'), render: description },
    { key: 'credit', header: t('physio.income_statement_page.credit_income'), render: credit },
    { key: 'debit', header: t('physio.income_statement_page.debit_expense'), render: debit },
    { key: 'actions', header: t('physio.income_statement_page.actions'), render: actionsFor },
  ];

  const pageSize = meta?.per_page ?? 20;

  return (
    <>
      <InsightCard
        density="roomy"
        title={t('physio.income_statement_page.transactions')}
        summary={<InsightSummary pending={statement === undefined}>{statement?.period_label}</InsightSummary>}
      >
        <DataTable
          columns={columns}
          rows={rows}
          rowKey={(row) => row.id}
          mobileBelow="lg"
          loading={loading}
          refetching={refetching}
          mobile={(row) => (
            <LabelledRowCard
              fields={[
                { label: t('physio.income_statement_page.date'), value: formatStatementDate(row.transaction_date, locale) },
                { label: t('physio.income_statement_page.description'), value: description(row) },
                { label: t('physio.income_statement_page.credit'), value: credit(row) },
                { label: t('physio.income_statement_page.debit'), value: debit(row) },
              ]}
              actions={actionsFor(row)}
            />
          )}
          empty={(
            <EmptyState
              title={t('physio.income_statement_page.transactions_empty_title')}
              description={t('physio.income_statement_page.transactions_empty_description')}
              icon={ReceiptTextIcon}
              size="compact"
            />
          )}
          pagination={statement && meta ? {
            mode: 'cursor',
            currentPage: pageNumber,
            perPage: pageSize,
            total: statement.transactions.total,
            hasMore: meta.next_cursor !== null,
            hasPrev: pageNumber > 1 && meta.prev_cursor !== null,
            onNext,
            onPrev,
            label: t('physio.income_statement_page.pager_transactions'),
            look: 'filament',
            prevLabel: t('physio.income_statement_page.pager_prev'),
            nextLabel: t('physio.income_statement_page.pager_next'),
          } : undefined}
        />
      </InsightCard>

      <FormModal
        title={t('physio.income_statement_page.edit_transaction')}
        subtitle={t('physio.income_statement_page.edit_transaction_subtitle')}
        dialogId="edit-income-transaction-modal"
        busyLabel={t('physio.income_statement_page.saving')}
        submitLabel={t('physio.income_statement_page.save_changes')}
        {...edit.modal}
      >
        <Grid>
          <TransactionFieldCells
            idPrefix="edit"
            form={edit.fields}
            errors={edit.errors}
            categories={editCategories.data ?? []}
            currency={currency}
            descriptionFull
            onChange={(patch) => edit.set(patchTransaction(edit.fields, patch))}
          />
        </Grid>
      </FormModal>

      <ConfirmModal writes
        title={t('physio.income_statement_page.delete_transaction')}
        dialogId="delete-income-transaction-modal"
        open={deleting !== null}
        locked={remove.isPending}
        onClose={() => { if (!remove.isPending) setDeleting(null); }}
        onConfirm={() => deleting && remove.mutate(deleting.id, { onSuccess: () => { setDeleting(null); onChanged(); } })}
        confirmLabel={t('physio.income_statement_page.delete')}
        busy={remove.isPending}
        busyLabel={t('physio.income_statement_page.deleting')}
        confirmDisabled={remove.isPending}
        variant="alert"
      >
        <Text>
          {t('physio.income_statement_page.delete_confirm_prefix')}
          <Text as="strong" weight="semibold">{deleting?.description}</Text>
          {t('physio.income_statement_page.delete_confirm_suffix')}
        </Text>
      </ConfirmModal>
    </>
  );
}
