import { useEffect, useId, useRef, useState, type FormEvent } from 'react';
import { ErrorState } from '@/components/common/ErrorState';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import {
  useChangeMyPassword,
  usePatientProfile,
  useSavePatientProfile,
  useSetAppointmentReminders,
  useTransferPortalAccess,
  type PhoneTransfer,
  type ProfileForm,
} from '@/lib/api/patient/profile';
import type { PhoneCountryOption } from '@/lib/phone';
import { t } from '@/lib/i18n/t';
import { NationalityField, PhoneField } from './FlagSelect';
import { PhoneTransferModal } from './PhoneTransferModal';
import { ProfileCard, ProfileField, SubmitButton } from './ProfileCard';
import { CheckGlyph, EyeGlyph, EyeSlashGlyph, LockGlyph, UserGlyph } from '@/components/common/icons/custom/PatientProfileIcons';
import { ProfileThemeSelect } from './ProfileThemeSelect';
import { withNodes } from './withNodes';
import { cn } from '@/lib/cn';
import {
  profileActionsClass,
  profileAppearanceCardClass,
  profileDateClass,
  profileFormClass,
  profileGridClass,
  profileHeaderClass,
  profileInputClass,
  profileInputErrorClass,
  profileLabelNoteClass,
  profilePageClass,
  profileRemindersCardClass,
  profileSectionTitleClass,
  profileSelectClass,
  profileSelectEmptyClass,
  profileSubtitleClass,
  profileSwitchClass,
  profileSwitchKnobClass,
  profileTextareaClass,
  profileTitleClass,
} from './profileClasses';

/**
 * Patient profile, at production parity with the Filament page (Patient/Pages/Profile.php, profile.blade.php,
 * styles/patient/profile.css). The markup and class names follow the production blade; the theme and the phone,
 * nationality and confirm pieces are patient-scoped components under ./profile.
 */

const LEBANON_PHONE = /^\+961[0-9]{6,10}$/;

function capitalizeName(value: string): string {
  if (!/[A-Za-z]/.test(value)) {
    return value;
  }
  return value.replace(/(^|[\s-'])([a-z])/g, (_match, boundary: string, letter: string) => boundary + letter.toUpperCase());
}

function canEndGuardianAccess(isGuardian: boolean, guardianLink: boolean, phone: string): boolean {
  return isGuardian && guardianLink && LEBANON_PHONE.test(phone.trim());
}

const mark = (key: string): string => `\u0001${key}\u0001`;

/** A password input with the production eye toggle. */
function PasswordField({
  id,
  label,
  value,
  onChange,
  error,
  placeholder,
  autoComplete,
}: {
  id: string;
  label: string;
  value: string;
  onChange: (value: string) => void;
  error?: string;
  placeholder: string;
  autoComplete: string;
}) {
  const [shown, setShown] = useState(false);
  const errorId = `${id}-error`;
  return (
    <ProfileField htmlFor={id} label={label} error={error} errorId={errorId}>
      <div className="relative">
        <input
          id={id}
          type={shown ? 'text' : 'password'}
          value={value}
          autoComplete={autoComplete}
          placeholder={placeholder}
          className={cn(profileInputClass, 'pe-11', error && profileInputErrorClass)}
          aria-invalid={error ? true : undefined}
          aria-describedby={error ? errorId : undefined}
          data-pt="input"
          onChange={(event) => onChange(event.target.value)}
        />
        <button type="button" className="pt-eye-btn" aria-label={t('patient.profile_page.toggle_visibility')} aria-pressed={shown} onClick={() => setShown((current) => !current)}>
          {shown ? <EyeSlashGlyph /> : <EyeGlyph />}
        </button>
      </div>
    </ProfileField>
  );
}

export function ProfileScreen() {
  const [selectedId, setSelectedId] = useState<string | null>(null);
  const profileQuery = usePatientProfile(selectedId);
  const profile = profileQuery.data;

  const [form, setForm] = useState<ProfileForm | null>(null);
  const [identityOpen, setIdentityOpen] = useState(true);
  const [passwordOpen, setPasswordOpen] = useState(false);
  const [currentPassword, setCurrentPassword] = useState('');
  const [newPassword, setNewPassword] = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');
  const [transfer, setTransfer] = useState<PhoneTransfer | null>(null);
  const appliedSelection = useRef<string | null>(null);

  const saveProfile = useSavePatientProfile(selectedId);
  const savePassword = useChangeMyPassword();
  const saveReminders = useSetAppointmentReminders(selectedId);
  const confirmTransfer = useTransferPortalAccess();
  const errors = saveProfile.fieldErrors;
  const passwordErrors = savePassword.fieldErrors;
  const resetProfileErrors = saveProfile.reset;

  useEffect(() => {
    if (!profile) {
      return;
    }
    const key = profile.selectedPatientId ?? '';
    if (appliedSelection.current === key) {
      return;
    }
    appliedSelection.current = key;
    setForm(profile.form);
    resetProfileErrors();
  }, [profile, resetProfileErrors]);

  const patch = (partial: Partial<ProfileForm>) => {
    setForm((current) => (current ? { ...current, ...partial } : current));
  };

  const onSaveProfile = (event: FormEvent) => {
    event.preventDefault();
    const patientId = profile?.selectedPatientId;
    if (!form || !patientId) {
      return;
    }
    saveProfile.mutate({ patientId, form }, {
      onSuccess: (result) => {
        setForm(result.data.form);
        if (result.status === 'needs_phone_transfer' && result.phoneTransfer) {
          setTransfer(result.phoneTransfer);
        }
      },
    });
  };

  const onSavePassword = (event: FormEvent) => {
    event.preventDefault();
    savePassword.mutate(
      { current_password: currentPassword, password: newPassword, password_confirmation: confirmPassword },
      {
        onSuccess: () => {
          setCurrentPassword('');
          setNewPassword('');
          setConfirmPassword('');
        },
      },
    );
  };

  const onToggleReminders = (enabled: boolean) => {
    const patientId = profile?.selectedPatientId;
    if (patientId) {
      saveReminders.mutate({ patientId, enabled });
    }
  };

  const onConfirmTransfer = () => {
    const patientId = profile?.selectedPatientId;
    if (!patientId || !transfer) {
      return;
    }
    confirmTransfer.mutate({ patientId, phone: transfer.new }, {
      onSuccess: () => {
        setTransfer(null);
        appliedSelection.current = null;
        setSelectedId(null);
      },
    });
  };

  const endAccess = profile && form ? canEndGuardianAccess(profile.isGuardian, profile.guardianLink, form.phone) : false;
  const nationalities: PhoneCountryOption[] = (profile?.nationalities ?? []).map((option) => ({ ...option, dial: '' }));
  const remindersTitleId = useId();

  if (profileQuery.isError && profileQuery.data === undefined) {
    return <ErrorState onRetry={() => void profileQuery.refetch()} retrying={profileQuery.isFetching} />;
  }

  const guardedName = profile?.guardedName ?? null;
  const fieldError = (key: keyof ProfileForm) => errors[key];
  const inputClass = (key: keyof ProfileForm, ...extra: string[]) => cn(profileInputClass, ...extra, fieldError(key) && profileInputErrorClass);
  const selectClass = (key: 'gender' | 'bloodType') => inputClass(key, profileSelectClass, form?.[key] === '' ? profileSelectEmptyClass : '');
  const a11y = (key: keyof ProfileForm) => (fieldError(key) ? { 'aria-invalid': true as const, 'aria-describedby': `profile-${key}-error` } : {});

  return (
    <>
      {profile?.isGuardian && guardedName ? (
        <div className="pt-prof-guardian-banner">
          <UserGlyph size={15} />
          <span>{withNodes(t('patient.profile_page.editing_profile', { name: mark('name') }), { name: <bdi dir="auto">{guardedName}</bdi> })}</span>
        </div>
      ) : null}

      <div className={profilePageClass}>
        <header className={profileHeaderClass}>
          <div className="flex items-start gap-4 min-w-0 flex-1">
            <div className="min-w-0 flex-1">
              <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                <h1 className={profileTitleClass} data-pt="page-title">
                  {t('patient.profile_page.profile')}
                </h1>
              </div>
              <p className={profileSubtitleClass}>{t('patient.profile_page.manage_your_identity_contact_details_and_account_password')}</p>
            </div>
          </div>
        </header>

        {profile && profile.identities.length > 1 ? (
          <div className="pt-prof-selector-section" data-pt="identity-selector">
            <p className="pt-prof-selector-label">{t('patient.profile_page.whose_profile_are_you_editing')}</p>
            <div className="pt-prof-selector-grid">
              {profile.identities.map((identity) => {
                const active = identity.patientId === profile.selectedPatientId || identity.userId === profile.selectedUserId;
                return (
                  <button
                    key={identity.patientId}
                    type="button"
                    className={`pt-prof-selector-card${active ? ' pt-prof-selector-card--active' : ''}`}
                    aria-pressed={active}
                    onClick={() => setSelectedId(identity.patientId)}
                  >
                    <span className="pt-prof-selector-avatar" aria-hidden="true">
                      {identity.initials || '?'}
                    </span>
                    <span className="pt-prof-selector-body">
                      <span className="pt-prof-selector-name" dir="auto">
                        {identity.name ?? t('patient.profile_page.patient')}
                      </span>
                      <span className="pt-prof-selector-meta">{identity.isSelf ? t('patient.profile_page.your_account') : t('patient.profile_page.managed_profile')}</span>
                    </span>
                    {active ? <span className="pt-prof-selector-check"><CheckGlyph /></span> : null}
                  </button>
                );
              })}
            </div>
          </div>
        ) : null}

        {profileQuery.isPending ? <PageSkeleton variant="form" /> : null}

        {form && profile ? (
          <div className="flex flex-col gap-5 w-full">
            <ProfileCard
              bodyId="pt-prof-identity-body"
              icon={<UserGlyph size={22} />}
              title={t('patient.profile_page.identity_contact')}
              subtitle={identityOpen ? t('patient.profile_page.update_your_name_contact_details_nationality_and_address') : t('patient.profile_page.tap_to_expand')}
              open={identityOpen}
              onToggle={() => setIdentityOpen((open) => !open)}
            >
              <form className={profileFormClass} onSubmit={onSaveProfile}>
                <div className={profileGridClass}>
                  <ProfileField htmlFor="profile-first-name" label={t('patient.profile_page.first_name')} error={errors.firstName} errorId="profile-firstName-error">
                    <input
                      id="profile-first-name"
                      placeholder={t('patient.profile_page.enter_first_name')}
                      type="text"
                      value={form.firstName}
                      autoComplete="given-name"
                      className={inputClass('firstName')}
                      data-pt="input"
                      {...a11y('firstName')}
                      onChange={(event) => patch({ firstName: event.target.value })}
                      onBlur={(event) => patch({ firstName: capitalizeName(event.target.value) })}
                    />
                  </ProfileField>
                  <ProfileField htmlFor="profile-last-name" label={t('patient.profile_page.last_name')} error={errors.lastName} errorId="profile-lastName-error">
                    <input
                      id="profile-last-name"
                      placeholder={t('patient.profile_page.enter_last_name')}
                      type="text"
                      value={form.lastName}
                      autoComplete="family-name"
                      className={inputClass('lastName')}
                      data-pt="input"
                      {...a11y('lastName')}
                      onChange={(event) => patch({ lastName: event.target.value })}
                      onBlur={(event) => patch({ lastName: capitalizeName(event.target.value) })}
                    />
                  </ProfileField>
                  <ProfileField htmlFor="profile-middle-name" label={t('patient.profile_page.middle_name')} error={errors.middleName} errorId="profile-middleName-error">
                    <input
                      id="profile-middle-name"
                      placeholder={t('patient.profile_page.enter_middle_name')}
                      type="text"
                      value={form.middleName}
                      autoComplete="additional-name"
                      className={inputClass('middleName')}
                      data-pt="input"
                      {...a11y('middleName')}
                      onChange={(event) => patch({ middleName: event.target.value })}
                      onBlur={(event) => patch({ middleName: capitalizeName(event.target.value) })}
                    />
                  </ProfileField>
                  <ProfileField htmlFor="profile-dob" label={t('patient.profile_page.date_of_birth')} error={errors.dateOfBirth} errorId="profile-dateOfBirth-error">
                    <input
                      id="profile-dob"
                      type="date"
                      value={form.dateOfBirth}
                      autoComplete="bday"
                      className={inputClass('dateOfBirth', profileDateClass)}
                      data-pt="input"
                      {...a11y('dateOfBirth')}
                      onChange={(event) => patch({ dateOfBirth: event.target.value })}
                    />
                  </ProfileField>
                  <ProfileField htmlFor="profile-gender" label={t('patient.profile_page.gender')} error={errors.gender} errorId="profile-gender-error">
                    <select id="profile-gender" value={form.gender} className={selectClass('gender')} {...a11y('gender')} onChange={(event) => patch({ gender: event.target.value })}>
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
                    <PhoneField id="profile-phone" options={profile.phoneCountries} value={form.phone} invalid={Boolean(errors.phone)} describedBy="profile-phone-error" onChange={(phone) => patch({ phone })} />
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
                      onChange={(event) => patch({ email: event.target.value })}
                    />
                  </ProfileField>
                  <ProfileField htmlFor="profile-nationality" label={t('patient.profile_page.nationality')} error={errors.nationality} errorId="profile-nationality-error">
                    <NationalityField id="profile-nationality" options={nationalities} value={form.nationality} invalid={Boolean(errors.nationality)} onChange={(nationality) => patch({ nationality })} />
                  </ProfileField>
                  <ProfileField htmlFor="profile-blood-type" label={t('patient.profile_page.blood_type')} error={errors.bloodType} errorId="profile-bloodType-error">
                    <select id="profile-blood-type" value={form.bloodType} className={selectClass('bloodType')} {...a11y('bloodType')} onChange={(event) => patch({ bloodType: event.target.value })}>
                      <option value="" disabled>{t('patient.profile_page.select_blood_type')}</option>
                      {profile.bloodTypes.map((type) => (
                        <option key={type} value={type}>
                          {`\u2066${type}\u2069`}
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
                      onChange={(event) => patch({ address: event.target.value })}
                    />
                  </ProfileField>
                </div>
                <div className={profileActionsClass}>
                  <SubmitButton busy={saveProfile.isPending} label={t('patient.profile_page.save_changes')} busyLabel={t('patient.profile_page.saving')} dataPt="save-btn" />
                </div>
              </form>
            </ProfileCard>

            {profile.showPassword ? (
              <div className="mt-0" id="change-password" data-pt="password-card">
                <ProfileCard
                  bodyId="pt-prof-password-body"
                  icon={<LockGlyph size={22} />}
                  title={t('patient.profile_page.change_password')}
                  subtitle={passwordOpen ? t('patient.profile_page.update_your_account_password') : t('patient.profile_page.tap_to_expand')}
                  open={passwordOpen}
                  onToggle={() => setPasswordOpen((open) => !open)}
                >
                  <form className={profileFormClass} onSubmit={onSavePassword}>
                    <div className={profileGridClass}>
                      <PasswordField id="current_password" label={t('patient.profile_page.current_password')} value={currentPassword} onChange={setCurrentPassword} error={passwordErrors.current_password} placeholder={t('patient.profile_page.enter_current_password')} autoComplete="current-password" />
                      <PasswordField id="new_password" label={t('patient.profile_page.new_password')} value={newPassword} onChange={setNewPassword} error={passwordErrors.password} placeholder={t('patient.profile_page.enter_new_password')} autoComplete="new-password" />
                      <PasswordField id="new_password_confirmation" label={t('patient.profile_page.confirm_new_password')} value={confirmPassword} onChange={setConfirmPassword} error={passwordErrors.password_confirmation} placeholder={t('patient.profile_page.repeat_new_password')} autoComplete="new-password" />
                    </div>
                    <div className={profileActionsClass}>
                      <SubmitButton busy={savePassword.isPending} label={t('patient.profile_page.update_password')} busyLabel={t('patient.profile_page.updating')} />
                    </div>
                  </form>
                </ProfileCard>
              </div>
            ) : null}
          </div>
        ) : null}

        <section className={profileRemindersCardClass} aria-labelledby={remindersTitleId} data-pt="reminders-card">
          <div className="min-w-0">
            <h2 id={remindersTitleId} className={profileSectionTitleClass} data-pt="section-title">
              {t('patient.profile_page.appointment_reminders')}
            </h2>
            <p className="pt-section-hint">{t('patient.profile_page.get_a_whatsapp_message_before_each')}</p>
          </div>
          <button
            type="button"
            role="switch"
            className={profileSwitchClass}
            aria-checked={profile?.remindersEnabled ?? true}
            aria-labelledby={remindersTitleId}
            disabled={saveReminders.isPending || !profile?.selectedPatientId}
            data-pt="switch"
            onClick={() => onToggleReminders(!(profile?.remindersEnabled ?? true))}
          >
            <span className={profileSwitchKnobClass} aria-hidden="true" />
          </button>
        </section>

        <section className={profileAppearanceCardClass} aria-labelledby="pt-appearance-title">
          <div>
            <h2 id="pt-appearance-title" className={profileSectionTitleClass} data-pt="section-title">
              {t('patient.profile_page.appearance')}
            </h2>
            <p className="pt-section-hint">{t('patient.profile_page.choose_a_comfortable_theme_for_your_account')}</p>
          </div>
          <ProfileThemeSelect />
        </section>

        {profile?.isGuardian && profile.guardianLink ? (
          <div className="pt-prof-card pt-prof-card--danger-zone" data-pt="danger-zone">
            <h3 className="pt-prof-danger-title">{t('patient.profile_page.guardian_access')}</h3>
            <p className="pt-prof-danger-desc">
              {guardedName
                ? withNodes(t('patient.profile_page.to_end_your_access_to_value_s_account', { value: mark('name') }), { name: <bdi dir="auto">{guardedName}</bdi> })
                : t('patient.profile_page.to_end_your_access_to_this_profile_s_account')}
            </p>
            {!endAccess ? <p className="pt-prof-danger-hint">{t('patient.profile_page.add_a_complete_patient_phone_number_e_g')}</p> : null}
            <button
              type="button"
              className="pt-prof-btn pt-prof-btn--danger"
              disabled={!endAccess}
              onClick={() => {
                if (!form || !endAccess) {
                  return;
                }
                setTransfer({ old: profile.actorPhone, new: form.phone.trim() });
              }}
            >
              {t('patient.profile_page.end_my_access_to_this_profile')}
            </button>
          </div>
        ) : null}
      </div>

      <PhoneTransferModal
        open={transfer !== null}
        busy={confirmTransfer.isPending}
        newPhone={transfer?.new ?? ''}
        oldPhone={transfer?.old ?? ''}
        onClose={() => setTransfer(null)}
        onConfirm={onConfirmTransfer}
      />
    </>
  );
}
