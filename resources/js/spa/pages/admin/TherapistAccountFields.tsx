import { DatePicker } from '@/components/common/DatePicker';
import { Field } from '@/components/common/Field';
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
  /** `edit` names the password fields "new" and says a blank password keeps the current one. */
  mode: 'create' | 'edit';
  /** Prefix for the field ids, so both modals can be in the page at once. */
  idPrefix: string;
  fields: TherapistAccountValues;
  errors: Partial<Record<string, string>>;
  set: (patch: Partial<TherapistAccountValues>) => void;
  phoneCountries: PhoneCountryOption[];
};

/** The account fields the add and edit therapist modals share, in the same order and layout. */
export function TherapistAccountFields({ mode, idPrefix, fields, errors, set, phoneCountries }: Props) {
  const id = (name: string) => `${idPrefix}-${name}`;
  const generate = (password: string) => set({ password, password_confirmation: password });

  return (
    <>
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <Field id={id('first-name')} label={t('admin.therapist_create_modal.first_name')} required error={errors.first_name}>
          <Input invalid={errors.first_name !== undefined} required placeholder={t('admin.therapist_create_modal.first_name_placeholder')} value={fields.first_name} onChange={(event) => set({ first_name: event.target.value })} />
        </Field>
        <Field id={id('middle-name')} label={t('admin.therapist_create_modal.middle_name')} error={errors.middle_name}>
          <Input invalid={errors.middle_name !== undefined} placeholder={t('admin.therapist_create_modal.middle_name_placeholder')} value={fields.middle_name} onChange={(event) => set({ middle_name: event.target.value })} />
        </Field>
        <Field id={id('last-name')} label={t('admin.therapist_create_modal.last_name')} required error={errors.last_name}>
          <Input invalid={errors.last_name !== undefined} required placeholder={t('admin.therapist_create_modal.last_name_placeholder')} value={fields.last_name} onChange={(event) => set({ last_name: event.target.value })} />
        </Field>
      </div>
      <Field id={id('phone')} label={t('admin.therapist_create_modal.phone_number')} required error={errors.phone}>
        <PhoneCountryInput id={id('phone')} options={phoneCountries} value={fields.phone} onChange={(phone) => set({ phone })} blurSync={mode === 'edit'} error={errors.phone} />
      </Field>
      <Field id={id('date-of-birth')} label={t('admin.therapist_create_modal.date_of_birth')} error={errors.date_of_birth}>
        <DatePicker invalid={errors.date_of_birth !== undefined} value={fields.date_of_birth} onChange={(date_of_birth) => set({ date_of_birth })} />
      </Field>
      <Field id={id('type')} label={t('admin.therapist_create_modal.type')} error={errors.type}>
        <Select invalid={errors.type !== undefined} value={fields.type} onChange={(event) => set({ type: event.target.value })}>
          <option value="Physical Therapist">{t('admin.therapist_create_modal.physical_therapist')}</option>
        </Select>
      </Field>
      <Field id={id('license-nb')} label={t('admin.therapist_create_modal.license_number')} error={errors.license_nb}>
        <Input invalid={errors.license_nb !== undefined} placeholder={t('admin.therapist_create_modal.license_number_placeholder')} value={fields.license_nb} onChange={(event) => set({ license_nb: event.target.value })} />
      </Field>
      <Field id={id('email')} label={t('admin.therapist_create_modal.email')} error={errors.email}>
        <Input type="email" invalid={errors.email !== undefined} placeholder={t('admin.therapist_create_modal.email_placeholder')} value={fields.email} onChange={(event) => set({ email: event.target.value })} />
      </Field>
      <Field id={id('clinic-address')} label={t('admin.therapist_create_modal.clinic_address')} error={errors.clinic_address}>
        <Input invalid={errors.clinic_address !== undefined} placeholder={t('admin.therapist_create_modal.clinic_address_placeholder')} value={fields.clinic_address} onChange={(event) => set({ clinic_address: event.target.value })} />
      </Field>
      <Field id={id('password')} label={mode === 'edit' ? t('admin.therapist_details.new_password') : t('admin.therapist_create_modal.password')} error={errors.password}>
        <PasswordInput
          autoComplete="new-password"
          invalid={errors.password !== undefined}
          placeholder={mode === 'edit' ? t('admin.therapist_create_modal.keep_password_placeholder') : t('admin.therapist_create_modal.password_placeholder')}
          value={fields.password}
          onChange={(event) => set({ password: event.target.value })}
          onGenerate={generate}
        />
      </Field>
      <Field id={id('password-confirmation')} label={t('admin.therapist_create_modal.confirm_password')} error={errors.password_confirmation}>
        <PasswordInput
          autoComplete="new-password"
          invalid={errors.password_confirmation !== undefined}
          placeholder={t('admin.therapist_create_modal.confirm_password_placeholder')}
          value={fields.password_confirmation}
          onChange={(event) => set({ password_confirmation: event.target.value })}
          onGenerate={generate}
        />
      </Field>
    </>
  );
}
