import { useState } from 'react';
import { format, subDays } from 'date-fns';
import { DatePicker } from '@/components/common/DatePicker';
import { Field } from '@/components/common/Field';
import { Grid } from '@/components/common/layout/layout';
import { FormSection } from '@/components/common/FormSection';
import { Input } from '@/components/common/Input';
import { PasswordInput } from '@/components/common/PasswordInput';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { Select } from '@/components/common/Select';
import type { PhoneCountryOption } from '../../lib/phone';
import { t } from '@/lib/i18n/t';

export type TherapistAccountValues = {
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
};

type Props = {
  /** `edit` groups the fields as Filament's edit modal does: the type is required, the password section says a blank password keeps the current one. */
  mode: 'create' | 'edit';
  /** Prefix for the field ids, so both modals can be in the page at once. */
  idPrefix: string;
  fields: TherapistAccountValues;
  errors: Partial<Record<string, string>>;
  set: (patch: Partial<TherapistAccountValues>) => void;
  phoneCountries: PhoneCountryOption[];
};

/** The account fields the add and edit therapist modals share, in Filament's order and sections for each. */
export function TherapistAccountFields({ mode, idPrefix, fields, errors, set, phoneCountries }: Props) {
  const id = (name: string) => `${idPrefix}-${name}`;
  const generate = (password: string) => set({ password, password_confirmation: password });
  const create = mode === 'create';
  // Filament's date inputs: from 1900, to today when adding and to yesterday when editing.
  const dobMin = create ? '1900-01-01' : '1900-01-02';
  const [today] = useState(() => new Date());
  const dobMax = format(create ? today : subDays(today, 1), 'yyyy-MM-dd');

  const firstName = (
    <Field id={id('first-name')} label={t('admin.therapist_create_modal.first_name')} required error={errors.first_name}>
      <Input invalid={errors.first_name !== undefined} required placeholder={t('admin.therapist_create_modal.first_name_placeholder')} value={fields.first_name} onChange={(event) => set({ first_name: event.target.value })} />
    </Field>
  );
  const middleName = (
    <Field id={id('middle-name')} label={t('admin.therapist_create_modal.middle_name')} optional error={errors.middle_name}>
      <Input invalid={errors.middle_name !== undefined} placeholder={t('admin.therapist_create_modal.middle_name_placeholder')} value={fields.middle_name} onChange={(event) => set({ middle_name: event.target.value })} />
    </Field>
  );
  const lastName = (
    <Field id={id('last-name')} label={t('admin.therapist_create_modal.last_name')} required error={errors.last_name}>
      <Input invalid={errors.last_name !== undefined} required placeholder={t('admin.therapist_create_modal.last_name_placeholder')} value={fields.last_name} onChange={(event) => set({ last_name: event.target.value })} />
    </Field>
  );
  const email = (
    <Field id={id('email')} label={t('admin.therapist_create_modal.email_address')} optional error={errors.email}>
      <Input type="email" invalid={errors.email !== undefined} placeholder={t('admin.therapist_create_modal.email_placeholder')} value={fields.email} onChange={(event) => set({ email: event.target.value })} />
    </Field>
  );
  const phone = (
    <Field id={id('phone')} label={t('admin.therapist_create_modal.phone_number')} required error={errors.phone}>
      <PhoneCountryInput countryCodeLabel={t('admin.ui.country_code')} id={id('phone')} options={phoneCountries} value={fields.phone} onChange={(phone) => set({ phone })} blurSync={mode === 'edit'} error={errors.phone} />
    </Field>
  );
  const dateOfBirth = (
    <Field id={id('date-of-birth')} label={t('admin.therapist_create_modal.date_of_birth')} optional error={errors.date_of_birth}>
      <DatePicker invalid={errors.date_of_birth !== undefined} value={fields.date_of_birth} min={dobMin} max={dobMax} onChange={(date_of_birth) => set({ date_of_birth })} />
    </Field>
  );
  const type = (
    <Field id={id('type')} label={t('admin.therapist_create_modal.therapist_type')} required={!create} optional={create} error={errors.type}>
      <Select invalid={errors.type !== undefined} value={fields.type} onChange={(event) => set({ type: event.target.value })}>
        <option value="">{t('admin.therapist_create_modal.select_type')}</option>
        <option value="Physical Therapist">{t('admin.therapist_create_modal.physical_therapist')}</option>
      </Select>
    </Field>
  );
  const licenseNumber = (
    <Field id={id('license-nb')} label={t('admin.therapist_create_modal.license_number')} error={errors.license_nb}>
      <Input invalid={errors.license_nb !== undefined} placeholder={t('admin.therapist_create_modal.license_number_placeholder')} value={fields.license_nb} onChange={(event) => set({ license_nb: event.target.value })} />
    </Field>
  );
  const clinicAddress = (
    <Field id={id('clinic-address')} label={t('admin.therapist_create_modal.clinic_address')} error={errors.clinic_address}>
      <Input invalid={errors.clinic_address !== undefined} placeholder={t('admin.therapist_create_modal.clinic_address_placeholder')} value={fields.clinic_address} onChange={(event) => set({ clinic_address: event.target.value })} />
    </Field>
  );
  const password = (
    <Field id={id('password')} label={create ? t('admin.therapist_create_modal.password') : t('admin.therapist_details.new_password')} error={errors.password}>
      <PasswordInput autoComplete="new-password" invalid={errors.password !== undefined} value={fields.password} onChange={(event) => set({ password: event.target.value })} onGenerate={create ? generate : undefined} />
    </Field>
  );
  const passwordConfirmation = (
    <Field id={id('password-confirmation')} label={t('admin.therapist_create_modal.confirm_password')} error={errors.password_confirmation}>
      <PasswordInput autoComplete="new-password" invalid={errors.password_confirmation !== undefined} value={fields.password_confirmation} onChange={(event) => set({ password_confirmation: event.target.value })} />
    </Field>
  );

  if (!create) {
    return (
      <>
        <FormSection title={t('admin.therapist_details.account')} columns={2}>
          {firstName}
          {lastName}
          {middleName}
          {email}
        </FormSection>
        <FormSection title={t('admin.therapist_create_modal.personal_information')} columns={2}>
          {phone}
          {dateOfBirth}
        </FormSection>
        <FormSection title={t('admin.therapist_create_modal.professional_details')} columns={2}>
          {type}
          {licenseNumber}
          {clinicAddress}
        </FormSection>
        <FormSection title={t('admin.therapist_details.password')} description={t('admin.therapist_details.leave_blank_to_keep_the_current_password_the_new')} columns={2}>
          {password}
          {passwordConfirmation}
        </FormSection>
      </>
    );
  }

  return (
    <>
      <FormSection title={t('admin.therapist_create_modal.personal_information')}>
        <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
          {firstName}
          {middleName}
          {lastName}
        </div>
        <Grid>
          {phone}
          {dateOfBirth}
        </Grid>
      </FormSection>
      <FormSection title={t('admin.therapist_create_modal.professional_details')} description={t('admin.therapist_create_modal.a_whats_app_activation_link_will_be_sent_so')} columns={2}>
        {type}
        {licenseNumber}
        {email}
        {clinicAddress}
      </FormSection>
      <FormSection title={t('admin.therapist_create_modal.account_access')} columns={2}>
        {password}
        {passwordConfirmation}
      </FormSection>
    </>
  );
}
