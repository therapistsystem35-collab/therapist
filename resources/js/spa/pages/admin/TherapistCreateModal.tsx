import { FormModal } from '@/components/common/modal/FormModal';
import { Stack } from '@/components/common/layout/layout';
import { useCreateTherapist, useTherapistFormOptions } from '../../lib/api/admin/therapists';
import { useFormModal, type FormModalState } from '@/lib/hooks/useFormModal';
import type { PhoneCountryOption } from '../../lib/phone';
import { t } from '@/lib/i18n/t';
import { TherapistAccountFields } from './TherapistAccountFields';
import { TherapistPlanFields, planTermsPayload } from './TherapistPlanFields';

type Fields = {
  first_name: string;
  middle_name: string;
  last_name: string;
  phone: string;
  date_of_birth: string;
  type: string;
  license_nb: string;
  email: string;
  clinic_address: string;
  password: string;
  password_confirmation: string;
  plan_id: string;
  duration_months: string;
  custom_discount_percent: string;
  include_discount: string;
};

const blank = (): Fields => ({
  first_name: '',
  middle_name: '',
  last_name: '',
  phone: '',
  date_of_birth: '',
  type: '',
  license_nb: '',
  email: '',
  clinic_address: '',
  password: '',
  password_confirmation: '',
  plan_id: '',
  duration_months: '',
  custom_discount_percent: '0',
  include_discount: '0',
});

export type TherapistCreateForm = FormModalState<Fields, never>;

/** The add-therapist form; the page opens it with `openWith()`. A custom discount is sent only with a custom duration. */
export function useTherapistCreateForm(onCreated: () => void): TherapistCreateForm {
  return useFormModal(useCreateTherapist(), {
    empty: blank,
    variables: (fields) => ({ ...fields, ...planTermsPayload(fields) }),
    onSaved: onCreated,
  });
}

export function TherapistCreateModal({ form, countries }: { form: TherapistCreateForm; countries: PhoneCountryOption[] }) {
  const { fields, errors } = form;
  const options = useTherapistFormOptions(form.open);

  const phoneCountries = countries.length > 0 ? countries : (options.data?.phone_countries ?? []);
  const optionsFailed = options.isError && options.data === undefined;

  return (
    <FormModal
      title={t('admin.therapist_create_modal.add_new_therapist')}
      subtitle={t('admin.therapist_create_modal.required_first_name_last_name_phone_plan_and_duration')}
      dialogId="at"
      submitLabel={t('admin.therapist_create_modal.create_therapist')}
      busyLabel={t('admin.therapist_create_modal.creating')}
      {...form.modal}
      onSubmit={() => {
        if (optionsFailed) return;
        form.submit();
      }}
    >
      <Stack gap="4">
        <TherapistAccountFields mode="create" idPrefix="at" fields={fields} errors={errors} set={form.set} phoneCountries={phoneCountries} />
        <TherapistPlanFields
          idPrefix="at"
          title={t('admin.therapist_create_modal.subscription')}
          fields={fields}
          errors={errors}
          set={form.set}
          plans={options.data?.plans ?? []}
          failed={optionsFailed}
          onRetry={() => void options.refetch()}
          retrying={options.isFetching}
        />
      </Stack>
    </FormModal>
  );
}
