import { ErrorState } from '@/components/common/ErrorState';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { isAxiosError } from 'axios';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { NationalitySelect } from '@/components/common/NationalitySelect';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { Select } from '@/components/common/Select';
import { Switch } from '@/components/common/Switch';
import { Textarea } from '@/components/common/Textarea';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Alert } from '@/components/common/Alert';
import { Avatar } from '@/components/common/Avatar';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { SettingsSection } from '@/components/common/SettingsSection';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import type { PhoneCountryOption } from '../../lib/phone';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { ThemeSelector } from '../../shells/shared/ThemeSelector';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';

/**
 * Patient profile, including the theme selector. Kit components own the look.
 */

type ProfileForm = {
  firstName: string;
  lastName: string;
  middleName: string;
  dateOfBirth: string;
  gender: string;
  phone: string;
  email: string;
  nationality: string | null;
  bloodType: string;
  address: string;
};

type Identity = {
  patientId: string;
  userId: string;
  name: string;
  initials: string;
  isSelf: boolean;
};

type NationalityOption = { iso: string; name: string; label?: string; flag: string; pinned?: boolean };

type ProfilePayload = {
  identities: Identity[];
  selectedPatientId: string | null;
  selectedUserId: string | null;
  form: ProfileForm;
  isGuardian: boolean;
  guardedName: string | null;
  showPassword: boolean;
  guardianLink: boolean;
  remindersEnabled: boolean;
  actorPhone: string;
  phoneCountries: PhoneCountryOption[];
  nationalities: NationalityOption[];
  bloodTypes: string[];
};

type SaveResponse = {
  status: 'saved' | 'no_changes' | 'needs_phone_transfer';
  otherFieldsSaved: boolean;
  phoneTransfer: { old: string; new: string } | null;
  data: ProfilePayload;
};

type FieldErrors = Record<string, string>;

const LEBANON_PHONE = /^\+961[0-9]{6,10}$/;

function capitalizeName(value: string): string {
  if (!/[A-Za-z]/.test(value)) {
    return value;
  }
  return value.replace(/(^|[\s-'])([a-z])/g, (_match, boundary: string, letter: string) => boundary + letter.toUpperCase());
}

function fieldErrors(error: unknown): FieldErrors | null {
  if (!isAxiosError(error) || error.response?.status !== 422) {
    return null;
  }
  const errors = (error.response.data as { errors?: Record<string, unknown> } | undefined)?.errors;
  if (!errors) {
    return null;
  }
  const out: FieldErrors = {};
  for (const [key, messages] of Object.entries(errors)) {
    if (Array.isArray(messages) && typeof messages[0] === 'string') {
      out[key] = messages[0];
    }
  }
  return out;
}

function canEndGuardianAccess(isGuardian: boolean, guardianLink: boolean, phone: string): boolean {
  return isGuardian && guardianLink && LEBANON_PHONE.test(phone.trim());
}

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
  const [show, setShow] = useState(false);

  return (
    <Field id={id} label={label} error={error}>
      <div className="flex gap-2">
        <Input
          type={show ? 'text' : 'password'}
          id={id}
          value={value}
          onChange={(event) => onChange(event.target.value)}
          autoComplete={autoComplete}
          placeholder={placeholder}
        />
        <Button variant="secondary" type="button" onClick={() => setShow((current) => !current)} aria-label={t('patient.profile_page.toggle_visibility')}>
          {show ? t('patient.profile_page.hide') : t('patient.profile_page.show')}
        </Button>
      </div>
    </Field>
  );
}

export function ProfilePage() {
  usePageMeta({ title: t('patient.profile_page.profile') });
  const queryClient = useQueryClient();
  const [selectedId, setSelectedId] = useState<string | null>(null);
  const profileQuery = useQuery({
    queryKey: queryKeys.patient.profile(selectedId),
    queryFn: async () => {
      const response = await api.get<{ data: ProfilePayload }>('/patient/profile', {
        params: selectedId ? { patientId: selectedId } : undefined,
      });
      return response.data.data;
    },
  });
  const profile = profileQuery.data;

  const [form, setForm] = useState<ProfileForm | null>(null);
  const [errors, setErrors] = useState<FieldErrors>({});
  const [identityOpen, setIdentityOpen] = useState(true);
  const [passwordOpen, setPasswordOpen] = useState(false);
  const [currentPassword, setCurrentPassword] = useState('');
  const [newPassword, setNewPassword] = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');
  const [passwordErrors, setPasswordErrors] = useState<FieldErrors>({});
  const [transfer, setTransfer] = useState<{ old: string; new: string } | null>(null);
  const appliedSelection = useRef<string | null>(null);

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
    setErrors({});
  }, [profile]);

  const saveProfile = useMutation({
    mutationFn: async (body: ProfileForm) => {
      const id = profile?.selectedPatientId;
      if (!id) {
        throw new Error('No profile selected');
      }
      const response = await api.put<SaveResponse>(`/patient/profile/${encodeURIComponent(id)}`, body);
      return response.data;
    },
    onSuccess: (result) => {
      queryClient.setQueryData(queryKeys.patient.profile(selectedId), result.data);
      setForm(result.data.form);
      setErrors({});
      if (result.status === 'no_changes') {
        toast({ title: t('patient.profile_page.no_changes_to_save'), status: 'info' });
        return;
      }
      if (result.status === 'needs_phone_transfer' && result.phoneTransfer) {
        setTransfer(result.phoneTransfer);
        if (result.otherFieldsSaved) {
          toast({
            title: t('patient.profile_page.profile_updated'),
            body: t('patient.profile_page.confirm_the_phone_transfer_to_finish_moving_portal'),
            status: 'info',
          });
        }
        return;
      }
      toast({ title: t('patient.profile_page.profile_updated_successfully'), status: 'success' });
    },
    onError: (error: unknown) => {
      const fields = fieldErrors(error);
      if (fields) {
        setErrors(fields);
        return;
      }
      toast({ title: t('patient.profile_page.profile_could_not_be_saved'), status: 'danger' });
    },
  });

  const savePassword = useMutation({
    mutationFn: async () => {
      await api.put('/me/password', {
        current_password: currentPassword,
        password: newPassword,
        password_confirmation: confirmPassword,
      });
    },
    onSuccess: () => {
      setCurrentPassword('');
      setNewPassword('');
      setConfirmPassword('');
      setPasswordErrors({});
      toast({ title: t('patient.profile_page.password_updated_successfully'), status: 'success' });
    },
    onError: (error: unknown) => {
      const fields = fieldErrors(error);
      if (fields) {
        setPasswordErrors(fields);
        return;
      }
      toast({ title: t('patient.profile_page.password_could_not_be_updated'), status: 'danger' });
    },
  });

  const saveReminders = useMutation({
    mutationFn: async (enabled: boolean) => {
      const id = profile?.selectedPatientId;
      if (!id) {
        throw new Error('No profile selected');
      }
      await api.put(`/patient/profile/${encodeURIComponent(id)}/reminders`, { enabled });
      return enabled;
    },
    onSuccess: (enabled) => {
      queryClient.setQueryData(queryKeys.patient.profile(selectedId), (current: ProfilePayload | undefined) =>
        current ? { ...current, remindersEnabled: enabled } : current,
      );
      toast({
        title: enabled ? t('patient.profile_page.appointment_reminders_are_on') : t('patient.profile_page.appointment_reminders_are_off'),
        status: 'success',
      });
    },
    onError: () => {
      toast({ title: t('patient.profile_page.reminders_could_not_be_updated'), status: 'danger' });
    },
  });

  const confirmTransfer = useMutation({
    mutationFn: async () => {
      const id = profile?.selectedPatientId;
      if (!id || !transfer) {
        throw new Error('No transfer');
      }
      await api.post(`/patient/profile/${encodeURIComponent(id)}/transfer-access`, { phone: transfer.new });
    },
    onSuccess: async () => {
      setTransfer(null);
      appliedSelection.current = null;
      setSelectedId(null);
      await queryClient.invalidateQueries({ queryKey: ['patient', 'profile'] });
      toast({
        title: t('patient.profile_page.access_transferred'),
        body: t('patient.profile_page.portal_access_has_moved_to_the_patient_s'),
        status: 'success',
      });
    },
    onError: () => {
      toast({ title: t('patient.profile_page.access_could_not_be_transferred'), status: 'danger' });
    },
  });

  const patch = (partial: Partial<ProfileForm>) => {
    setForm((current) => (current ? { ...current, ...partial } : current));
  };

  const onSaveProfile = (event: FormEvent) => {
    event.preventDefault();
    if (!form) {
      return;
    }
    setErrors({});
    saveProfile.mutate(form);
  };

  const onSavePassword = (event: FormEvent) => {
    event.preventDefault();
    setPasswordErrors({});
    savePassword.mutate();
  };

  const endAccess = profile && form ? canEndGuardianAccess(profile.isGuardian, profile.guardianLink, form.phone) : false;
  const nationalities: PhoneCountryOption[] = (profile?.nationalities ?? []).map((option) => ({ ...option, dial: '' }));

  if (profileQuery.isError && profileQuery.data === undefined) {
    return <Page><ErrorState onRetry={() => void profileQuery.refetch()} retrying={profileQuery.isFetching} /></Page>;
  }

  return (
    <Page>
      {profile?.isGuardian && profile.guardedName ? (
        <Alert tone="neutral" title={t('patient.profile_page.editing')}>
          {profile.guardedName}{t('patient.profile_page.s_profile')}</Alert>
      ) : null}

      <PageHeader title={t('patient.profile_page.profile')} subtitle={t('patient.profile_page.manage_your_identity_contact_details_and_account_password')} />

      {profile && profile.identities.length > 1 ? (
        <SettingsSection title={t('patient.profile_page.whose_profile_are_you_editing')}>
          <div className="grid gap-3 md:grid-cols-2">
            {profile.identities.map((identity) => {
              const active = identity.patientId === profile.selectedPatientId || identity.userId === profile.selectedUserId;
              return (
                <Button key={identity.patientId} variant={active ? 'primary' : 'secondary'} type="button" onClick={() => setSelectedId(identity.patientId)}>
                  <Avatar fallback={identity.initials || '?'} />
                  <span>
                    {identity.name}
                    <span className="sr-only">. </span>
                    {identity.isSelf ? t('patient.profile_page.your_account') : t('patient.profile_page.managed_profile')}
                    {active ? t('patient.profile_page.selected') : ''}
                  </span>
                </Button>
              );
            })}
          </div>
        </SettingsSection>
      ) : null}

      {form && profile ? (
        <>
          <Card
            title={t('patient.profile_page.identity_contact')}
            subtitle={identityOpen ? t('patient.profile_page.update_your_name_contact_details_nationality_and_address') : t('patient.profile_page.tap_to_expand')}
            actions={
              <Button variant="ghost" type="button" aria-expanded={identityOpen} aria-controls="profile-identity-body" onClick={() => setIdentityOpen((open) => !open)}>
                {identityOpen ? t('patient.profile_page.collapse') : t('patient.profile_page.expand')}
              </Button>
            }
          >
            <div id="profile-identity-body" hidden={!identityOpen}>
              <form onSubmit={onSaveProfile}>
                <div className="grid gap-4 md:grid-cols-2">
                  <Field id="profile-first-name" label={t('patient.profile_page.first_name')} error={errors.firstName}>
                    <Input
                      id="profile-first-name"
                      type="text"
                      value={form.firstName}
                      autoComplete="given-name"
                      onChange={(event) => patch({ firstName: event.target.value })}
                      onBlur={(event) => patch({ firstName: capitalizeName(event.target.value) })}
                    />
                  </Field>
                  <Field id="profile-last-name" label={t('patient.profile_page.last_name')} error={errors.lastName}>
                    <Input
                      id="profile-last-name"
                      type="text"
                      value={form.lastName}
                      autoComplete="family-name"
                      onChange={(event) => patch({ lastName: event.target.value })}
                      onBlur={(event) => patch({ lastName: capitalizeName(event.target.value) })}
                    />
                  </Field>
                  <Field id="profile-middle-name" label={t('patient.profile_page.middle_name')} error={errors.middleName}>
                    <Input
                      id="profile-middle-name"
                      type="text"
                      value={form.middleName}
                      autoComplete="additional-name"
                      onChange={(event) => patch({ middleName: event.target.value })}
                      onBlur={(event) => patch({ middleName: capitalizeName(event.target.value) })}
                    />
                  </Field>
                  <Field id="profile-dob" label={t('patient.profile_page.date_of_birth')} error={errors.dateOfBirth}>
                    <DatePicker id="profile-dob" value={form.dateOfBirth} onChange={(value) => patch({ dateOfBirth: value })} />
                  </Field>
                  <Field id="profile-gender" label={t('patient.profile_page.gender')} error={errors.gender}>
                    <Select id="profile-gender" value={form.gender} onChange={(event) => patch({ gender: event.target.value })}>
                      <option value="">{t('patient.profile_page.select')}</option>
                      <option value="male">{t('patient.profile_page.male')}</option>
                      <option value="female">{t('patient.profile_page.female')}</option>
                    </Select>
                  </Field>
                  <Field id="profile-phone" label={profile.isGuardian ? t('patient.profile_page.phone_optional') : t('patient.profile_page.phone')} error={errors.phone}>
                    <PhoneCountryInput
                      id="profile-phone"
                      options={profile.phoneCountries}
                      value={form.phone}
                      onChange={(phone) => patch({ phone })}
                      blurSync
                      errorKey="phone"
                      error={errors.phone}
                    />
                  </Field>
                  <Field id="profile-email" label={t('patient.profile_page.email')} error={errors.email}>
                    <Input id="profile-email" type="email" value={form.email} autoComplete="email" placeholder={t('patient.profile_page.you_example_com')} onChange={(event) => patch({ email: event.target.value })} />
                  </Field>
                  <Field id="profile-nationality" label={t('patient.profile_page.nationality')} error={errors.nationality}>
                    <NationalitySelect id="profile-nationality" options={nationalities} value={form.nationality} onChange={(nationality) => patch({ nationality })} />
                  </Field>
                  <Field id="profile-blood-type" label={t('patient.profile_page.blood_type')} error={errors.bloodType}>
                    <Select id="profile-blood-type" value={form.bloodType} onChange={(event) => patch({ bloodType: event.target.value })}>
                      <option value="">{t('patient.profile_page.select')}</option>
                      {profile.bloodTypes.map((type) => (
                        <option key={type} value={type}>
                          {type}
                        </option>
                      ))}
                    </Select>
                  </Field>
                  <Field id="profile-address" label={t('patient.profile_page.address')} hint={t('patient.profile_page.town_district_caza_street_building_floor')} error={errors.address} full>
                    <Textarea id="profile-address" rows={3} value={form.address} placeholder={t('patient.profile_page.e_g_tripoli_mina_district_corniche_st')} onChange={(event) => patch({ address: event.target.value })} />
                  </Field>
                </div>
                <div className="flex flex-wrap gap-2">
                  <Button variant="primary" type="submit" busy={saveProfile.isPending} busyLabel={t('patient.profile_page.saving')}>{t('patient.profile_page.save_changes')}</Button>
                </div>
              </form>
            </div>
          </Card>

          {profile.showPassword ? (
            <Card
              title={t('patient.profile_page.change_password')}
              subtitle={passwordOpen ? t('patient.profile_page.update_your_account_password') : t('patient.profile_page.tap_to_expand')}
              actions={
                <Button variant="ghost" type="button" aria-expanded={passwordOpen} aria-controls="profile-password-body" onClick={() => setPasswordOpen((open) => !open)}>
                  {passwordOpen ? t('patient.profile_page.collapse') : t('patient.profile_page.expand')}
                </Button>
              }
            >
              <div id="profile-password-body" hidden={!passwordOpen}>
                <form onSubmit={onSavePassword}>
                  <div className="grid gap-4 md:grid-cols-2">
                    <PasswordField id="current_password" label={t('patient.profile_page.current_password')} value={currentPassword} onChange={setCurrentPassword} error={passwordErrors.current_password} placeholder={t('patient.profile_page.enter_current_password')} autoComplete="current-password" />
                    <PasswordField id="new_password" label={t('patient.profile_page.new_password')} value={newPassword} onChange={setNewPassword} error={passwordErrors.password} placeholder={t('patient.profile_page.enter_new_password')} autoComplete="new-password" />
                    <PasswordField id="new_password_confirmation" label={t('patient.profile_page.confirm_new_password')} value={confirmPassword} onChange={setConfirmPassword} error={passwordErrors.password_confirmation} placeholder={t('patient.profile_page.repeat_new_password')} autoComplete="new-password" />
                  </div>
                  <div className="flex flex-wrap gap-2">
                    <Button variant="primary" type="submit" busy={savePassword.isPending} busyLabel={t('patient.profile_page.updating')}>{t('patient.profile_page.update_password')}</Button>
                  </div>
                </form>
              </div>
            </Card>
          ) : null}
        </>
      ) : null}

      <SettingsSection title={t('patient.profile_page.appointment_reminders')} description={t('patient.profile_page.get_a_whatsapp_message_before_each')}>
        <Switch
          id="profile-reminders"
          checked={profile?.remindersEnabled ?? true}
          disabled={saveReminders.isPending || !profile?.selectedPatientId}
          onChange={(enabled) => saveReminders.mutate(enabled)}
          label={t('patient.profile_page.reminders')}
        />
      </SettingsSection>

      <SettingsSection title={t('patient.profile_page.appearance')} description={t('patient.profile_page.choose_a_comfortable_theme_for_your_account')}>
        <ThemeSelector panel="patient" />
      </SettingsSection>

      {profile?.isGuardian && profile.guardianLink ? (
        <Card
          title={t('patient.profile_page.guardian_access')}
          subtitle={t('patient.profile_page.to_end_your_access_to_value_s_account', { value: profile.guardedName ?? 'this profile' })}
          actions={
            <Button
              variant="danger"
              type="button"
              disabled={!endAccess}
              onClick={() => {
                if (!form || !endAccess) {
                  return;
                }
                setTransfer({ old: profile.actorPhone, new: form.phone.trim() });
              }}
            >{t('patient.profile_page.end_my_access_to_this_profile')}</Button>
          }
        >
          {!endAccess ? <Badge tone="warning">{t('patient.profile_page.add_a_complete_patient_phone_number_e_g')}</Badge> : null}
        </Card>
      ) : null}

      <ConfirmModal
        title={t('patient.profile_page.transfer_portal_login')}
        dialogId="phone-transfer-modal"
        open={transfer !== null}
        locked={confirmTransfer.isPending}
        onClose={() => {
          if (!confirmTransfer.isPending) {
            setTransfer(null);
          }
        }}
        onConfirm={() => confirmTransfer.mutate()}
        confirmLabel={t('patient.profile_page.confirm_transfer')}
        busy={confirmTransfer.isPending}
        busyLabel={t('patient.profile_page.transferring')}
        confirmDisabled={confirmTransfer.isPending}
        variant="danger"
      >
        <p>{t('patient.profile_page.are_you_sure_you_want_to_add_this_phone')}<strong>{transfer?.new}</strong>{t('patient.profile_page.and_you_will_no_longer_be_able_to_log_in')}{' '}
          <strong>{transfer?.old}</strong>.
        </p>
      </ConfirmModal>
    </Page>
  );
}
