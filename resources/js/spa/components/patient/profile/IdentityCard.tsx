import type { FormEvent } from 'react';
import { UserGlyph } from '@/components/common/icons/custom/PatientProfileIcons';
import type { PatientProfile, ProfileForm } from '@/lib/api/patient/profile';
import { cn } from '@/lib/cn';
import type { PhoneCountryOption } from '@/lib/phone';
import { t } from '@/lib/i18n/t';
import { NationalityField, PhoneField } from './FlagSelect';
import { ProfileCard, ProfileField, SubmitButton } from './ProfileCard';
import {
  profileActionsClass,
  profileDateClass,
  profileFormClass,
  profileGridClass,
  profileInputClass,
  profileInputErrorClass,
  profileLabelNoteClass,
  profileSelectClass,
  profileSelectEmptyClass,
  profileTextareaClass,
} from './profileClasses';
import { capitalizeName } from './profileLogic';

type FieldErrors = Partial<Record<keyof ProfileForm, string>>;

type NameKey = 'firstName' | 'lastName' | 'middleName';

/** The collapsible "Identity and contact" card: name, birth date, gender, phone, email, nationality, blood type, address. */
export function IdentityCard({
  profile,
  form,
  errors,
  saving,
  changed,
  open,
  onToggle,
  onPatch,
  onSubmit,
}: {
  profile: PatientProfile;
  form: ProfileForm;
  errors: FieldErrors;
  saving: boolean;
  changed: boolean;
  open: boolean;
  onToggle: () => void;
  onPatch: (partial: Partial<ProfileForm>) => void;
  onSubmit: (event: FormEvent) => void;
}) {
  const nationalities: PhoneCountryOption[] = profile.nationalities.map((option) => ({ ...option, dial: '' }));
  const inputClass = (key: keyof ProfileForm, ...extra: string[]) => cn(profileInputClass, ...extra, errors[key] && profileInputErrorClass);
  const selectClass = (key: 'gender' | 'bloodType') => inputClass(key, profileSelectClass, form[key] === '' ? profileSelectEmptyClass : '');
  const a11y = (key: keyof ProfileForm) => ({ 'aria-required': ['firstName','lastName','dateOfBirth','gender'].includes(key), ...errors[key] ? { 'aria-invalid': true as const, 'aria-describedby': `profile-${key}-error` } : {} });

  const nameField = (key: NameKey, id: string, label: string, placeholder: string, autoComplete: string) => (
    <ProfileField htmlFor={id} label={label} error={errors[key]} errorId={`profile-${key}-error`}>
      <input
        id={id}
        placeholder={placeholder}
        type="text"
        value={form[key]}
        autoComplete={autoComplete}
        className={inputClass(key)}
        data-pt="input"
        {...a11y(key)}
        onChange={(event) => onPatch({ [key]: event.target.value })}
        onBlur={(event) => onPatch({ [key]: capitalizeName(event.target.value) })}
      />
    </ProfileField>
  );

  return (
    <ProfileCard
      bodyId="pt-prof-identity-body"
      icon={<UserGlyph size={22} />}
      title={t('patient.settings.details')}
      subtitle={t(changed && !open ? 'patient.settings.unsaved' : 'patient.settings.contact')}
      open={open}
      onToggle={onToggle}
    >
      <form id="patient-identity" className={profileFormClass} onSubmit={onSubmit}>
        <p>* {t('patient.mobile.required')}</p>
        {Object.keys(errors).length > 0 && <div role="alert" className="pt-review">
          <strong>{t('patient.mobile.errors')}</strong>
          {Object.entries(errors).map(([key,message]) => <button key={key} type="button" className="text-start underline" onClick={() => document.querySelector<HTMLElement>(`[aria-describedby="profile-${key}-error"]`)?.focus()}>{message}</button>)}
        </div>}
        <div className={profileGridClass}>
          {nameField('firstName', 'profile-first-name', t('patient.profile_page.first_name'), t('patient.profile_page.enter_first_name'), 'given-name')}
          {nameField('lastName', 'profile-last-name', t('patient.profile_page.last_name'), t('patient.profile_page.enter_last_name'), 'family-name')}
          {nameField('middleName', 'profile-middle-name', t('patient.profile_page.middle_name'), t('patient.profile_page.enter_middle_name'), 'additional-name')}
          <ProfileField htmlFor="profile-dob" label={t('patient.profile_page.date_of_birth')} error={errors.dateOfBirth} errorId="profile-dateOfBirth-error">
            <input
              id="profile-dob"
              type="date"
              value={form.dateOfBirth}
              autoComplete="bday"
              className={inputClass('dateOfBirth', profileDateClass)}
              data-pt="input"
              {...a11y('dateOfBirth')}
              onChange={(event) => onPatch({ dateOfBirth: event.target.value })}
            />
          </ProfileField>
          <ProfileField htmlFor="profile-gender" label={t('patient.profile_page.gender')} error={errors.gender} errorId="profile-gender-error">
            <select id="profile-gender" value={form.gender} className={selectClass('gender')} {...a11y('gender')} onChange={(event) => onPatch({ gender: event.target.value })}>
              <option value="" disabled>{t('patient.profile_page.select_gender')}</option>
              <option value="male">{t('patient.profile_page.male')}</option>
              <option value="female">{t('patient.profile_page.female')}</option>
            </select>
          </ProfileField>
          <ProfileField
            htmlFor="profile-phone-local"
            label={t('patient.profile_page.phone')}
            extra={profile.isGuardian ? <span className={cn(profileLabelNoteClass, 'ms-1')}>{t('patient.profile_page.optional')}</span> : null}
            error={errors.phone}
            errorId="profile-phone-error"
          >
            <PhoneField required={!profile.isGuardian} id="profile-phone" options={profile.phoneCountries} value={form.phone} invalid={Boolean(errors.phone)} describedBy="profile-phone-error" onChange={(phone) => onPatch({ phone })} />
          </ProfileField>
          <ProfileField htmlFor="profile-email" label={t('patient.profile_page.email')} error={errors.email} errorId="profile-email-error">
            <input
              id="profile-email"
              type="email"
              dir="ltr"
              value={form.email}
              autoComplete="email"
              placeholder={t('patient.profile_page.you_example_com')}
              className={inputClass('email')}
              data-pt="input"
              {...a11y('email')}
              onChange={(event) => onPatch({ email: event.target.value })}
            />
          </ProfileField>
          <ProfileField htmlFor="profile-nationality" label={t('patient.profile_page.nationality')} error={errors.nationality} errorId="profile-nationality-error">
            <NationalityField id="profile-nationality" options={nationalities} value={form.nationality} invalid={Boolean(errors.nationality)} onChange={(nationality) => onPatch({ nationality })} />
          </ProfileField>
          <ProfileField htmlFor="profile-blood-type" label={t('patient.profile_page.blood_type')} error={errors.bloodType} errorId="profile-bloodType-error">
            <select id="profile-blood-type" value={form.bloodType} className={selectClass('bloodType')} {...a11y('bloodType')} onChange={(event) => onPatch({ bloodType: event.target.value })}>
              <option value="" disabled>{t('patient.profile_page.select_blood_type')}</option>
              {profile.bloodTypes.map((type) => (
                <option key={type} value={type}>
                  {`⁦${type}⁩`}
                </option>
              ))}
            </select>
          </ProfileField>
          <ProfileField
            htmlFor="profile-address"
            label={t('patient.profile_page.address')}
            extra={<span className={cn(profileLabelNoteClass, 'block mt-0.5')}>{t('patient.profile_page.town_district_caza_street_building_floor')}</span>}
            error={errors.address}
            errorId="profile-address-error"
            full
          >
            <textarea
              id="profile-address"
              rows={3}
              value={form.address}
              placeholder={t('patient.profile_page.e_g_tripoli_mina_district_corniche_st')}
              className={inputClass('address', profileTextareaClass)}
              dir="auto"
              {...a11y('address')}
              onChange={(event) => onPatch({ address: event.target.value })}
            />
          </ProfileField>
        </div>
        <div className={profileActionsClass} data-dirty={changed || undefined}>
          <SubmitButton busy={saving} label={t('patient.profile_page.save_changes')} busyLabel={t('patient.profile_page.saving')} dataPt="save-btn" />
        </div>
      </form>
    </ProfileCard>
  );
}
