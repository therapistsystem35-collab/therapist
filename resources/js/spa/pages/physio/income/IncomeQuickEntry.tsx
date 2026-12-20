import { useState, type FormEvent } from 'react';
import { useNavigate } from 'react-router-dom';
import { Icon, PlusIcon, SettingsIcon } from '@/components/common/icons';
import { InlineFormRow } from '@/components/common/InlineFormRow';
import { InsightCard } from '@/components/common/insights/InsightCard';
import { Grid } from '@/components/common/layout/layout';
import { Viewport } from '@/components/common/layout/Viewport';
import { FormModal } from '@/components/common/modal/FormModal';
import { SoftButton } from '@/components/common/SoftButton';
import { useCreateTransaction, type TransactionFields } from '@/lib/api/physio/income';
import { useSettingsCategories } from '@/lib/api/physio/settings';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { t } from '@/lib/i18n/t';
import { blankTransaction, patchTransaction, submittable, TransactionFieldCells } from './TransactionFieldCells';

const CATEGORIES_PATH = '/physio-dashboard/settings?section=categories';

/**
 * Accounting: the Quick Entry card only. From 1024px the form is one row of six cells; below it the form is replaced by
 * an "Add transaction" button that opens the same fields in a modal.
 */
export function IncomeQuickEntry({ currency, onSaved }: { currency: string; onSaved: () => void }) {
  const navigate = useNavigate();
  const [quick, setQuick] = useState<TransactionFields>(blankTransaction);
  const quickSave = useCreateTransaction();
  const create = useFormModal(useCreateTransaction(), {
    empty: blankTransaction,
    variables: (fields) => submittable(fields),
    onSaved,
  });
  const quickCategories = useSettingsCategories(quick.type);
  const createCategories = useSettingsCategories(create.fields.type);

  const saveQuick = (event: FormEvent) => {
    event.preventDefault();
    quickSave.mutate(submittable(quick), {
      onSuccess: () => {
        setQuick(blankTransaction());
        quickSave.reset();
        onSaved();
      },
    });
  };

  return (
    <>
      <InsightCard
        density="roomy"
        stackHeaderEnd
        title={t('physio.income_statement_page.quick_entry')}
        headerEnd={(
          <>
            <SoftButton tone="info" size="compact" touch icon={<Icon icon={SettingsIcon} />} onClick={() => navigate(CATEGORIES_PATH)}>
              {t('physio.income_statement_page.categories')}
            </SoftButton>
            <Viewport only="narrow">
              <SoftButton writes tone="info" size="section" touch icon={<Icon icon={PlusIcon} />} onClick={() => create.openWith()}>
                {t('physio.income_statement_page.add_transaction')}
              </SoftButton>
            </Viewport>
          </>
        )}
      >
        <Viewport only="wide">
          <form onSubmit={saveQuick}>
              <InlineFormRow
                action={(
                  <SoftButton writes tone="info" type="submit" busy={quickSave.isPending} busyLabel={t('physio.income_statement_page.saving')}>
                    {t('physio.income_statement_page.save')}
                  </SoftButton>
                )}
              >
                <TransactionFieldCells
                  idPrefix="quick"
                  form={quick}
                  errors={quickSave.fieldErrors}
                  categories={quickCategories.data ?? []}
                  currency={currency}
                  onChange={(patch) => setQuick((current) => patchTransaction(current, patch))}
                />
              </InlineFormRow>
          </form>
        </Viewport>
      </InsightCard>

      <FormModal
        title={t('physio.income_statement_page.add_transaction_title')}
        subtitle={t('physio.income_statement_page.add_transaction_subtitle')}
        dialogId="create-income-transaction-modal"
        busyLabel={t('physio.income_statement_page.saving')}
        submitLabel={t('physio.income_statement_page.save')}
        {...create.modal}
      >
        <Grid>
          <TransactionFieldCells
            idPrefix="create"
            form={create.fields}
            errors={create.errors}
            categories={createCategories.data ?? []}
            currency={currency}
            descriptionFull
            onChange={(patch) => create.set(patchTransaction(create.fields, patch))}
          />
        </Grid>
      </FormModal>
    </>
  );
}
