import { DatePicker } from '@/components/common/DatePicker';
import { ErrorState } from '@/components/common/ErrorState';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { Text } from '@/components/common/Text';
import { Textarea } from '@/components/common/Textarea';
import { Grid } from '@/components/common/layout/layout';
import { FormModal } from '@/components/common/modal/FormModal';
import { useSessionExerciseOptions, type CaseDetail } from '../../../../lib/api/physio/cases';
import { t } from '@/lib/i18n/t';
import type { CaseForms } from './caseForms';

/** The selected session's dialogs (treatment, exercise, payment), template assigning, and closing the case. */
export function SessionModals({ data, forms }: {
  data: CaseDetail;
  forms: Pick<CaseForms, 'treatment' | 'exercise' | 'payment' | 'template' | 'closeCase'>;
}) {
  const { treatment, exercise, payment, template, closeCase } = forms;
  const exercises = useSessionExerciseOptions(exercise.open);

  return (
    <>
      <FormModal title={t('physio.patients_case_detail_page.treatment')} dialogId="treatment" submitLabel={t('physio.patients_case_detail_page.save_treatment')} busyLabel={t('physio.patients_case_detail_page.saving')} {...treatment.modal}>
        <Field id="session-treatment" label={t('physio.patients_case_detail_page.treatment_notes')} error={treatment.errors.sessionTreatmentDraft}>
          <Textarea id="session-treatment" placeholder={t('physio.patients_case_detail_page.treatment_notes_placeholder')} value={treatment.fields.sessionTreatmentDraft} onChange={(event) => treatment.set({ sessionTreatmentDraft: event.target.value })} />
        </Field>
      </FormModal>

      <FormModal title={t('physio.patients_case_detail_page.add_exercise')} dialogId="add-exercise" submitLabel={t('physio.patients_case_detail_page.add_exercise')} busyLabel={t('physio.patients_case_detail_page.adding')} {...exercise.modal}>
        {exercises.data?.length ? (
          <Field id="select-exercise" label={t('physio.patients_case_detail_page.exercise')} error={exercise.errors.exerciseForm_exercise_id}>
            <Select id="select-exercise" value={exercise.fields.exerciseForm_exercise_id} onChange={(event) => exercise.set({ exerciseForm_exercise_id: event.target.value })}>
              <option value="">{t('physio.patients_case_detail_page.select_an_exercise')}</option>
              {exercises.data.map((row) => <option key={row.id} value={row.id}>{row.name}</option>)}
            </Select>
          </Field>
        ) : exercises.isError ? (
          <ErrorState size="compact" onRetry={() => void exercises.refetch()} retrying={exercises.isFetching} />
        ) : exercises.isPending ? (
          <PageSkeleton variant="form" />
        ) : <Text tone="muted">{t('physio.patients_case_detail_page.no_active_exercises')}</Text>}
      </FormModal>

      <FormModal title={t('physio.patients_case_detail_page.record_payment')} dialogId="session-payment" submitLabel={t('physio.patients_case_detail_page.record_payment')} busyLabel={t('physio.patients_case_detail_page.recording')} {...payment.modal}>
        <Grid>
          <Field id="payment-amount" label={t('physio.patients_case_detail_page.amount')} error={payment.errors['paymentForm.amount']}>
            <Input id="payment-amount" placeholder={t('physio.patients_case_detail_page.amount_placeholder')} value={payment.fields.amount} onChange={(event) => payment.set({ amount: event.target.value })} />
          </Field>
          <Field id="payment-date" label={t('physio.patients_case_detail_page.payment_date')} error={payment.errors['paymentForm.transactionDate']}>
            <DatePicker id="payment-date" value={payment.fields.transactionDate} onChange={(value) => payment.set({ transactionDate: value })} />
          </Field>
        </Grid>
      </FormModal>

      <FormModal title={t('physio.patients_case_detail_page.assign_template')} dialogId="assign-template" submitLabel={t('physio.patients_case_detail_page.assign')} busyLabel={t('physio.patients_case_detail_page.assigning')} {...template.modal}>
        <Field id="select-template" label={t('physio.patients_case_detail_page.template')} error={template.errors.template_id}>
          <Select id="select-template" value={template.fields.template_id} onChange={(event) => template.set({ template_id: event.target.value })}>
            <option value="">{t('physio.patients_case_detail_page.select_a_template')}</option>
            {data.assignable_templates.map((row) => <option key={row.id} value={row.id}>{row.name}</option>)}
          </Select>
        </Field>
      </FormModal>

      <FormModal title={t('physio.patients_case_detail_page.close_case')} dialogId="close-case" submitLabel={t('physio.patients_case_detail_page.close_case')} busyLabel={t('physio.patients_case_detail_page.closing')} {...closeCase.modal}>
        <Field id="close-end-date" label={t('physio.patients_case_detail_page.end_date')} error={closeCase.errors.closeCaseForm_end_date}>
          <DatePicker id="close-end-date" value={closeCase.fields.closeCaseForm_end_date} onChange={(value) => closeCase.set({ closeCaseForm_end_date: value })} />
        </Field>
      </FormModal>
    </>
  );
}
