import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { FormModal } from '@/components/common/modal/FormModal';
import { ErrorState } from '@/components/common/ErrorState';
import { useTherapistFormOptions, type UpdateTherapistFields } from '../../../lib/api/admin/therapists';
import { FormSection } from '@/components/common/FormSection';
import { PasswordInput } from '@/components/common/PasswordInput';
import { t } from '@/lib/i18n/t';
import { type FormParts } from './shared';

export function EditModal({ form }: { form: FormParts<UpdateTherapistFields> }) {
  const { fields, set, errors } = form;
  const options = useTherapistFormOptions(form.open);

  return (
    <FormModal
      title={t('admin.therapist_details.edit_therapist')}
      dialogId="edit-clinician-modal"
      busyLabel={t('admin.therapist_details.saving')}
      submitLabel={t('admin.therapist_details.save_changes')}
      {...form.modal}
    >
      <FormSection title={t('admin.therapist_details.section_identity')} columns={2}>
        <Field id="et-first-name" label={t('admin.therapist_details.first_name')} required error={errors.first_name}>
          <Input id="et-first-name" required placeholder={t('admin.therapist_details.first_name_placeholder')} value={fields.first_name} onChange={(event) => set({ first_name: event.target.value })} />
        </Field>
        <Field id="et-last-name" label={t('admin.therapist_details.last_name')} required error={errors.last_name}>
          <Input id="et-last-name" required placeholder={t('admin.therapist_details.last_name_placeholder')} value={fields.last_name} onChange={(event) => set({ last_name: event.target.value })} />
        </Field>
      </FormSection>
      <FormSection title={t('admin.therapist_details.section_contact')} columns={2}>
        <Field id="et-email" label={t('admin.therapist_details.email')} error={errors.email}>
          <Input id="et-email" type="email" placeholder={t('admin.therapist_details.email_placeholder')} value={fields.email} onChange={(event) => set({ email: event.target.value })} />
        </Field>
        {options.isError && options.data === undefined ? (
          <ErrorState size="compact" onRetry={() => void options.refetch()} retrying={options.isFetching} />
        ) : (
          <Field id="et-phone" label={t('admin.therapist_details.phone')} required error={errors.phone}>
            <PhoneCountryInput id="et-phone" options={options.data?.phone_countries ?? []} value={fields.phone} onChange={(phone) => set({ phone })} blurSync error={errors.phone} />
          </Field>
        )}
        <Field id="et-license" label={t('admin.therapist_details.license_number')} error={errors.license_nb}>
          <Input id="et-license" placeholder={t('admin.therapist_details.license_number_placeholder')} value={fields.license_nb} onChange={(event) => set({ license_nb: event.target.value })} />
        </Field>
        <Field id="et-clinic" label={t('admin.therapist_details.clinic_address')} error={errors.clinic_address}>
          <Input id="et-clinic" placeholder={t('admin.therapist_details.clinic_address_placeholder')} value={fields.clinic_address} onChange={(event) => set({ clinic_address: event.target.value })} />
        </Field>
      </FormSection>
      <FormSection title={t('admin.therapist_details.section_password')} columns={2}>
        <Field id="et-password" label={t('admin.therapist_details.new_password')} error={errors.password}>
          <PasswordInput id="et-password" value={fields.password} onChange={(event) => set({ password: event.target.value })} />
        </Field>
        <Field id="et-password-confirmation" label={t('admin.therapist_details.confirm_password')} error={errors.password_confirmation}>
          <PasswordInput id="et-password-confirmation" value={fields.password_confirmation} onChange={(event) => set({ password_confirmation: event.target.value })} />
        </Field>
      </FormSection>
    </FormModal>
  );
}
