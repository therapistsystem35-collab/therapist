import { ErrorState } from '@/components/common/ErrorState';
import { FormModal } from '@/components/common/modal/FormModal';
import { Stack } from '@/components/common/layout/layout';
import { useTherapistFormOptions, type UpdateTherapistFields } from '../../../lib/api/admin/therapists';
import { t } from '@/lib/i18n/t';
import { TherapistAccountFields } from '../TherapistAccountFields';
import { type FormParts } from './shared';

/** The same fields and layout as the add therapist modal, without the plan; a blank password keeps the current one. */
export function EditModal({ form }: { form: FormParts<UpdateTherapistFields> }) {
  const { fields, set, errors } = form;
  const options = useTherapistFormOptions(form.open);

  return (
    <FormModal
      title={t('admin.therapist_details.edit_therapist')}
      subtitle={t('admin.therapist_details.update_the_therapist_account_and_profile_details')}
      dialogId="edit-clinician-modal"
      busyLabel={t('admin.therapist_details.saving')}
      submitLabel={t('admin.therapist_details.save_changes')}
      {...form.modal}
    >
      <Stack gap="4">
        {options.isError && options.data === undefined ? (
          <ErrorState size="compact" onRetry={() => void options.refetch()} retrying={options.isFetching} />
        ) : null}
        <TherapistAccountFields mode="edit" idPrefix="et" fields={fields} errors={errors} set={set} phoneCountries={options.data?.phone_countries ?? []} />
      </Stack>
    </FormModal>
  );
}
