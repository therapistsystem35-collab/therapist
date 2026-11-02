import { useEffect, useRef, useState, type FormEvent } from 'react';
import { isAxiosError } from 'axios';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Field } from '../../components/form/Field';
import { Input } from '../../components/form/Input';
import { NationalitySelect } from '../../components/form/NationalitySelect';
import { PhoneCountryInput } from '../../components/form/PhoneCountryInput';
import { Select } from '../../components/form/Select';
import { Switch } from '../../components/form/Switch';
import { Textarea } from '../../components/form/Textarea';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { Alert } from '../../components/ui/Alert';
import { Avatar } from '../../components/ui/Avatar';
import { Badge } from '../../components/ui/Badge';
import { Button } from '../../components/ui/Button';
import { Card } from '../../components/ui/Card';
import { Page } from '../../components/ui/Page';
import { PageHeader } from '../../components/ui/PageHeader';
import { SettingsSection } from '../../components/ui/SettingsSection';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import type { PhoneCountryOption } from '../../lib/phone';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { ThemeSelector } from '../../shells/shared/ThemeSelector';

/**
 * Patient profile — resources/views/filament/patient/pages/profile.blade.php
 * and App\Livewire\PatientThemeSelector. Kit components own the look.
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
        <Button variant="secondary" type="button" onClick={() => setShow((current) => !current)} aria-label="Toggle visibility">
          {show ? 'Hide' : 'Show'}
        </Button>
      </div>
    </Field>
  );
}

export function ProfilePage() {
  usePageMeta({ title: 'Profile' });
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
        toast({ title: 'No changes to save.', status: 'info' });
        return;
      }
      if (result.status === 'needs_phone_transfer' && result.phoneTransfer) {
        setTransfer(result.phoneTransfer);
        if (result.otherFieldsSaved) {
          toast({
            title: 'Profile updated',
            body: 'Confirm the phone transfer to finish moving portal login to the patient.',
            status: 'info',
          });
        }
        return;
      }
      toast({ title: 'Profile updated successfully.', status: 'success' });
    },
    onError: (error: unknown) => {
      const fields = fieldErrors(error);
      if (fields) {
        setErrors(fields);
        return;
      }
      toast({ title: 'Profile could not be saved.', status: 'danger' });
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
      toast({ title: 'Password updated successfully.', status: 'success' });
    },
    onError: (error: unknown) => {
      const fields = fieldErrors(error);
      if (fields) {
        setPasswordErrors(fields);
        return;
      }
      toast({ title: 'Password could not be updated.', status: 'danger' });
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
        title: enabled ? 'Appointment reminders are on.' : 'Appointment reminders are off.',
        status: 'success',
      });
    },
    onError: () => {
      toast({ title: 'Reminders could not be updated.', status: 'danger' });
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
        title: 'Access transferred',
        body: "Portal access has moved to the patient's phone number. They will receive a WhatsApp activation link.",
        status: 'success',
      });
    },
    onError: () => {
      toast({ title: 'Access could not be transferred.', status: 'danger' });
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

  return (
    <Page>
      {profile?.isGuardian && profile.guardedName ? (
        <Alert tone="neutral" title="Editing:">
          {profile.guardedName}&rsquo;s profile
        </Alert>
      ) : null}

      <PageHeader title="Profile" subtitle="Manage your identity, contact details, and account password." />

      {profile && profile.identities.length > 1 ? (
        <SettingsSection title="Whose profile are you editing?">
          <div className="grid gap-3 md:grid-cols-2">
            {profile.identities.map((identity) => {
              const active = identity.patientId === profile.selectedPatientId || identity.userId === profile.selectedUserId;
              return (
                <Button key={identity.patientId} variant={active ? 'primary' : 'secondary'} type="button" onClick={() => setSelectedId(identity.patientId)}>
                  <Avatar fallback={identity.initials || '?'} />
                  <span>
                    {identity.name}
                    <span className="sr-only">. </span>
                    {identity.isSelf ? ' Your account' : ' Managed profile'}
                    {active ? ' (selected)' : ''}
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
            title="Identity & Contact"
            subtitle={identityOpen ? 'Update your name, contact details, nationality, and address' : 'Tap to expand'}
            actions={
              <Button variant="ghost" type="button" aria-expanded={identityOpen} aria-controls="profile-identity-body" onClick={() => setIdentityOpen((open) => !open)}>
                {identityOpen ? 'Collapse' : 'Expand'}
              </Button>
            }
          >
            <div id="profile-identity-body" hidden={!identityOpen}>
              <form onSubmit={onSaveProfile}>
                <div className="grid gap-4 md:grid-cols-2">
                  <Field id="profile-first-name" label="First name" error={errors.firstName}>
                    <Input
                      id="profile-first-name"
                      type="text"
                      value={form.firstName}
                      autoComplete="given-name"
                      onChange={(event) => patch({ firstName: event.target.value })}
                      onBlur={(event) => patch({ firstName: capitalizeName(event.target.value) })}
                    />
                  </Field>
                  <Field id="profile-last-name" label="Last name" error={errors.lastName}>
                    <Input
                      id="profile-last-name"
                      type="text"
                      value={form.lastName}
                      autoComplete="family-name"
                      onChange={(event) => patch({ lastName: event.target.value })}
                      onBlur={(event) => patch({ lastName: capitalizeName(event.target.value) })}
                    />
                  </Field>
                  <Field id="profile-middle-name" label="Middle name" error={errors.middleName}>
                    <Input
                      id="profile-middle-name"
                      type="text"
                      value={form.middleName}
                      autoComplete="additional-name"
                      onChange={(event) => patch({ middleName: event.target.value })}
                      onBlur={(event) => patch({ middleName: capitalizeName(event.target.value) })}
                    />
                  </Field>
                  <Field id="profile-dob" label="Date of birth" error={errors.dateOfBirth}>
                    <Input id="profile-dob" type="date" value={form.dateOfBirth} autoComplete="bday" onChange={(event) => patch({ dateOfBirth: event.target.value })} />
                  </Field>
                  <Field id="profile-gender" label="Gender" error={errors.gender}>
                    <Select id="profile-gender" value={form.gender} onChange={(event) => patch({ gender: event.target.value })}>
                      <option value="">— Select —</option>
                      <option value="male">Male</option>
                      <option value="female">Female</option>
                    </Select>
                  </Field>
                  <Field id="profile-phone" label={profile.isGuardian ? 'Phone (optional)' : 'Phone'} error={errors.phone}>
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
                  <Field id="profile-email" label="Email" error={errors.email}>
                    <Input id="profile-email" type="email" value={form.email} autoComplete="email" placeholder="you@example.com" onChange={(event) => patch({ email: event.target.value })} />
                  </Field>
                  <Field id="profile-nationality" label="Nationality" error={errors.nationality}>
                    <NationalitySelect id="profile-nationality" options={nationalities} value={form.nationality} onChange={(nationality) => patch({ nationality })} />
                  </Field>
                  <Field id="profile-blood-type" label="Blood type" error={errors.bloodType}>
                    <Select id="profile-blood-type" value={form.bloodType} onChange={(event) => patch({ bloodType: event.target.value })}>
                      <option value="">— Select —</option>
                      {profile.bloodTypes.map((type) => (
                        <option key={type} value={type}>
                          {type}
                        </option>
                      ))}
                    </Select>
                  </Field>
                  <Field id="profile-address" label="Address" hint="Town · District / Caza · Street · Building · Floor" error={errors.address} full>
                    <Textarea id="profile-address" rows={3} value={form.address} placeholder="e.g. Tripoli, Mina District, Corniche St, Building Nour, Floor 2" onChange={(event) => patch({ address: event.target.value })} />
                  </Field>
                </div>
                <div className="flex flex-wrap gap-2">
                  <Button variant="primary" type="submit" busy={saveProfile.isPending} busyLabel="Saving…">
                    Save changes
                  </Button>
                </div>
              </form>
            </div>
          </Card>

          {profile.showPassword ? (
            <Card
              title="Change Password"
              subtitle={passwordOpen ? 'Update your account password' : 'Tap to expand'}
              actions={
                <Button variant="ghost" type="button" aria-expanded={passwordOpen} aria-controls="profile-password-body" onClick={() => setPasswordOpen((open) => !open)}>
                  {passwordOpen ? 'Collapse' : 'Expand'}
                </Button>
              }
            >
              <div id="profile-password-body" hidden={!passwordOpen}>
                <form onSubmit={onSavePassword}>
                  <div className="grid gap-4 md:grid-cols-2">
                    <PasswordField id="current_password" label="Current password" value={currentPassword} onChange={setCurrentPassword} error={passwordErrors.current_password} placeholder="Enter current password" autoComplete="current-password" />
                    <PasswordField id="new_password" label="New password" value={newPassword} onChange={setNewPassword} error={passwordErrors.password} placeholder="Enter new password" autoComplete="new-password" />
                    <PasswordField id="new_password_confirmation" label="Confirm new password" value={confirmPassword} onChange={setConfirmPassword} error={passwordErrors.password_confirmation} placeholder="Repeat new password" autoComplete="new-password" />
                  </div>
                  <div className="flex flex-wrap gap-2">
                    <Button variant="primary" type="submit" busy={savePassword.isPending} busyLabel="Updating…">
                      Update password
                    </Button>
                  </div>
                </form>
              </div>
            </Card>
          ) : null}
        </>
      ) : null}

      <SettingsSection title="Appointment reminders" description="Get a WhatsApp message before each appointment.">
        <Switch
          id="profile-reminders"
          checked={profile?.remindersEnabled ?? true}
          disabled={saveReminders.isPending || !profile?.selectedPatientId}
          onChange={(enabled) => saveReminders.mutate(enabled)}
          label="Reminders"
        />
      </SettingsSection>

      <SettingsSection title="Appearance" description="Choose a comfortable theme for your account.">
        <ThemeSelector panel="patient" />
      </SettingsSection>

      {profile?.isGuardian && profile.guardianLink ? (
        <Card
          title="Guardian access"
          subtitle={`To end your access to ${profile.guardedName ?? 'this profile'}'s account, first enter their phone number in the form above. Portal login will move to that number and they will receive a WhatsApp activation link.`}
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
            >
              End my access to this profile
            </Button>
          }
        >
          {!endAccess ? <Badge tone="warning">Add a complete patient phone number (e.g. +96170123456) above to enable this action.</Badge> : null}
        </Card>
      ) : null}

      <ConfirmModal
        title="Transfer portal login?"
        dialogId="phone-transfer-modal"
        open={transfer !== null}
        locked={confirmTransfer.isPending}
        onClose={() => {
          if (!confirmTransfer.isPending) {
            setTransfer(null);
          }
        }}
        onConfirm={() => confirmTransfer.mutate()}
        confirmLabel="Confirm transfer"
        busy={confirmTransfer.isPending}
        busyLabel="Transferring…"
        confirmDisabled={confirmTransfer.isPending}
        variant="danger"
      >
        <p>
          Are you sure you want to add this phone number? This will move portal login to <strong>{transfer?.new}</strong> and you will no longer be able to log in with{' '}
          <strong>{transfer?.old}</strong>.
        </p>
      </ConfirmModal>
    </Page>
  );
}
