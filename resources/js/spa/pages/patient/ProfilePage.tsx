import { useEffect, useRef, useState, type FormEvent } from 'react';
import { isAxiosError } from 'axios';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { PageFrame } from '../../components/ui/PageFrame';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { PhoneCountryInput } from '../../components/form/PhoneCountryInput';
import { NationalitySelect } from '../../components/form/NationalitySelect';
import { BusyButton } from '../../components/loading/BusyButton';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { PatientThemeSelector } from '../../shells/patient/ThemeSelector';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';
import { cn } from '../../lib/cn';
import type { PhoneCountryOption } from '../../lib/phone';

/**
 * Patient profile — resources/views/filament/patient/pages/profile.blade.php
 * and App\Livewire\PatientThemeSelector. CSS: Patient/Pages/profile.css + dark-overrides.css.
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

function Chevron({ open }: { open: boolean }) {
  return (
    <span className={cn('pt-prof-chevron', open && 'pt-prof-chevron--open')} aria-hidden="true">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
        <path strokeLinecap="round" strokeLinejoin="round" d="m9 18 6-6-6-6" />
      </svg>
    </span>
  );
}

function FieldError({ message }: { message?: string }) {
  if (!message) {
    return null;
  }
  return <p className="pt-field-error">{message}</p>;
}

function EyeIcon() {
  return (
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" aria-hidden="true">
      <path strokeLinecap="round" strokeLinejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
      <path strokeLinecap="round" strokeLinejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
    </svg>
  );
}

function EyeOffIcon() {
  return (
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" aria-hidden="true">
      <path strokeLinecap="round" strokeLinejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88" />
    </svg>
  );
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
    <div className="pt-field">
      <label htmlFor={id} className="pt-label">{label}</label>
      <div className="pt-input-wrap">
        <input
          type={show ? 'text' : 'password'}
          id={id}
          value={value}
          onChange={(event) => onChange(event.target.value)}
          autoComplete={autoComplete}
          placeholder={placeholder}
          className={cn('pt-input pt-input--password', error && 'pt-input--error')}
        />
        <button type="button" className="pt-eye-btn" onClick={() => setShow((current) => !current)} aria-label="Toggle visibility">
          <span hidden={show}><EyeIcon /></span>
          <span hidden={!show}><EyeOffIcon /></span>
        </button>
      </div>
      <FieldError message={error} />
    </div>
  );
}

export function ProfilePage() {
  usePageMeta({ title: 'Profile' });
  usePageStyles({
    page: ['css/filament/Patient/Pages/profile.css', 'css/filament/Patient/Pages/dark-overrides.css'],
  });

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
    <PageFrame>
      {profile?.isGuardian && profile.guardedName && (
        <div className="pt-prof-guardian-banner">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" aria-hidden="true">
            <path strokeLinecap="round" strokeLinejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
          </svg>
          Editing: {profile.guardedName}&rsquo;s profile
        </div>
      )}

      <div className="pt-page">
        <AdminPageHeader title="Profile" subtitle="Manage your identity, contact details, and account password." />

        {profile && profile.identities.length > 1 && (
          <div className="pt-prof-selector-section">
            <p className="pt-prof-selector-label">Whose profile are you editing?</p>
            <div className="pt-prof-selector-grid">
              {profile.identities.map((identity) => {
                const active = identity.patientId === profile.selectedPatientId || identity.userId === profile.selectedUserId;
                return (
                  <button
                    key={identity.patientId}
                    type="button"
                    className={cn('pt-prof-selector-card', active && 'pt-prof-selector-card--active')}
                    onClick={() => setSelectedId(identity.patientId)}
                  >
                    <span className="pt-prof-selector-avatar" aria-hidden="true">{identity.initials || '?'}</span>
                    <span className="pt-prof-selector-body">
                      <span className="pt-prof-selector-name">{identity.name}</span>
                      <span className="pt-prof-selector-meta">{identity.isSelf ? 'Your account' : 'Managed profile'}</span>
                    </span>
                    {active && (
                      <svg className="pt-prof-selector-check" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" aria-hidden="true">
                        <path strokeLinecap="round" strokeLinejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                      </svg>
                    )}
                  </button>
                );
              })}
            </div>
          </div>
        )}

        {form && profile && (
          <div className="pt-prof-layout">
            <div className="pt-prof-main">
              <button
                type="button"
                className="pt-prof-card-header pt-prof-card-header--toggle"
                onClick={() => setIdentityOpen((open) => !open)}
                aria-expanded={identityOpen ? 'true' : 'false'}
                aria-controls="pt-prof-identity-body"
              >
                <div className="pt-prof-header-icon">
                  <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" aria-hidden="true">
                    <path strokeLinecap="round" strokeLinejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                  </svg>
                </div>
                <div className="pt-prof-header-copy">
                  <h2 className="pt-prof-title">Identity &amp; Contact</h2>
                  <p className="pt-prof-subtitle">
                    {identityOpen ? 'Update your name, contact details, nationality, and address' : 'Tap to expand'}
                  </p>
                </div>
                <Chevron open={identityOpen} />
              </button>

              <div id="pt-prof-identity-body" className={cn('pt-prof-collapse', identityOpen && 'pt-prof-collapse--open')} inert={!identityOpen ? true : undefined}>
                <div className="pt-prof-collapse__inner">
                  <form onSubmit={onSaveProfile} className="pt-prof-form">
                    <div className="pt-prof-grid">
                      <NameField id="profile-first-name" label="First name" autoComplete="given-name" value={form.firstName} error={errors.firstName} onChange={(value) => patch({ firstName: value })} />
                      <NameField id="profile-last-name" label="Last name" autoComplete="family-name" value={form.lastName} error={errors.lastName} onChange={(value) => patch({ lastName: value })} />
                      <NameField id="profile-middle-name" label="Middle name" autoComplete="additional-name" value={form.middleName} error={errors.middleName} onChange={(value) => patch({ middleName: value })} />

                      <div className="pt-field">
                        <label htmlFor="profile-dob" className="pt-label">Date of birth</label>
                        <input id="profile-dob" type="date" value={form.dateOfBirth} autoComplete="bday" onChange={(event) => patch({ dateOfBirth: event.target.value })} className={cn('pt-input pt-input--plain', errors.dateOfBirth && 'pt-input--error')} />
                        <FieldError message={errors.dateOfBirth} />
                      </div>

                      <div className="pt-field">
                        <label htmlFor="profile-gender" className="pt-label">Gender</label>
                        <select id="profile-gender" value={form.gender} onChange={(event) => patch({ gender: event.target.value })} className={cn('pt-input pt-input--plain', errors.gender && 'pt-input--error')}>
                          <option value="">— Select —</option>
                          <option value="male">Male</option>
                          <option value="female">Female</option>
                        </select>
                        <FieldError message={errors.gender} />
                      </div>

                      <div className="pt-field">
                        <label htmlFor="profile-phone-local" className="pt-label">
                          Phone
                          {profile.isGuardian && <span className="pt-label-optional">(optional)</span>}
                        </label>
                        <PhoneCountryInput
                          id="profile-phone"
                          options={profile.phoneCountries}
                          value={form.phone}
                          onChange={(phone) => patch({ phone })}
                          blurSync
                          className={cn('pt-input pt-input--plain', errors.phone && 'pt-input--error')}
                          errorKey="phone"
                          error={errors.phone}
                        />
                        <FieldError message={errors.phone} />
                      </div>

                      <div className="pt-field">
                        <label htmlFor="profile-email" className="pt-label">Email</label>
                        <input id="profile-email" type="email" value={form.email} autoComplete="email" placeholder="you@example.com" onChange={(event) => patch({ email: event.target.value })} className={cn('pt-input pt-input--plain', errors.email && 'pt-input--error')} />
                        <FieldError message={errors.email} />
                      </div>

                      <div className="pt-field">
                        <label htmlFor="profile-nationality" className="pt-label">Nationality</label>
                        <NationalitySelect
                          id="profile-nationality"
                          options={nationalities}
                          value={form.nationality}
                          onChange={(nationality) => patch({ nationality })}
                          buttonClass={cn('pt-input pt-input--plain', errors.nationality && 'pt-input--error')}
                        />
                        <FieldError message={errors.nationality} />
                      </div>

                      <div className="pt-field">
                        <label htmlFor="profile-blood-type" className="pt-label">Blood type</label>
                        <select id="profile-blood-type" value={form.bloodType} onChange={(event) => patch({ bloodType: event.target.value })} className={cn('pt-input pt-input--plain', errors.bloodType && 'pt-input--error')}>
                          <option value="">— Select —</option>
                          {profile.bloodTypes.map((type) => (
                            <option key={type} value={type}>{type}</option>
                          ))}
                        </select>
                        <FieldError message={errors.bloodType} />
                      </div>

                      <div className="pt-field pt-field--full">
                        <label htmlFor="profile-address" className="pt-label">
                          Address
                          <span className="pt-label-hint">Town · District / Caza · Street · Building · Floor</span>
                        </label>
                        <textarea id="profile-address" rows={3} value={form.address} placeholder="e.g. Tripoli, Mina District, Corniche St, Building Nour, Floor 2" onChange={(event) => patch({ address: event.target.value })} className={cn('pt-input pt-input--plain pt-input--textarea', errors.address && 'pt-input--error')} />
                        <FieldError message={errors.address} />
                      </div>
                    </div>

                    <div className="pt-prof-actions">
                      <button type="submit" className="tm-btn tm-btn--primary" disabled={saveProfile.isPending}>
                        <BusyButton busy={saveProfile.isPending} idleLabel="Save changes" busyLabel="Saving…" />
                      </button>
                    </div>
                  </form>
                </div>
              </div>
            </div>

            {profile.showPassword && (
              <div className="pt-prof-password-section" id="change-password">
                <div className="pt-prof-main">
                  <button
                    type="button"
                    className="pt-prof-card-header pt-prof-card-header--toggle"
                    onClick={() => setPasswordOpen((open) => !open)}
                    aria-expanded={passwordOpen ? 'true' : 'false'}
                    aria-controls="pt-prof-password-body"
                  >
                    <div className="pt-prof-header-icon pt-prof-header-icon--password">
                      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" aria-hidden="true">
                        <path strokeLinecap="round" strokeLinejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
                      </svg>
                    </div>
                    <div className="pt-prof-header-copy">
                      <h2 className="pt-prof-title">Change Password</h2>
                      <p className="pt-prof-subtitle">{passwordOpen ? 'Update your account password' : 'Tap to expand'}</p>
                    </div>
                    <Chevron open={passwordOpen} />
                  </button>

                  <div id="pt-prof-password-body" className={cn('pt-prof-collapse', passwordOpen && 'pt-prof-collapse--open')} inert={!passwordOpen ? true : undefined}>
                    <div className="pt-prof-collapse__inner">
                      <form onSubmit={onSavePassword} className="pt-prof-form">
                        <div className="pt-prof-password-grid">
                          <PasswordField id="current_password" label="Current password" value={currentPassword} onChange={setCurrentPassword} error={passwordErrors.current_password} placeholder="Enter current password" autoComplete="current-password" />
                          <PasswordField id="new_password" label="New password" value={newPassword} onChange={setNewPassword} error={passwordErrors.password} placeholder="Enter new password" autoComplete="new-password" />
                          <PasswordField id="new_password_confirmation" label="Confirm new password" value={confirmPassword} onChange={setConfirmPassword} error={passwordErrors.password_confirmation} placeholder="Repeat new password" autoComplete="new-password" />
                        </div>
                        <div className="pt-prof-actions">
                          <button type="submit" className="tm-btn tm-btn--primary" disabled={savePassword.isPending}>
                            <BusyButton busy={savePassword.isPending} idleLabel="Update password" busyLabel="Updating…" />
                          </button>
                        </div>
                      </form>
                    </div>
                  </div>
                </div>
              </div>
            )}
          </div>
        )}

        <section className="pt-prof-reminders-card" aria-labelledby="pt-prof-reminders-title">
          <div className="pt-prof-reminders-text">
            <h2 id="pt-prof-reminders-title" className="pt-section-title">Appointment reminders</h2>
            <p className="pt-section-hint">Get a WhatsApp message before each appointment.</p>
          </div>
          <button
            type="button"
            role="switch"
            className="pt-prof-reminders-switch"
            aria-checked={(profile?.remindersEnabled ?? true) ? 'true' : 'false'}
            aria-labelledby="pt-prof-reminders-title"
            disabled={saveReminders.isPending || !profile?.selectedPatientId}
            onClick={() => saveReminders.mutate(!profile?.remindersEnabled)}
          >
            <span className="pt-prof-reminders-switch__knob" aria-hidden="true" />
          </button>
        </section>

        <section className="pt-appearance-card" aria-labelledby="pt-appearance-title">
          <div>
            <h2 id="pt-appearance-title" className="pt-section-title">Appearance</h2>
            <p className="pt-section-hint">Choose a comfortable theme for your account.</p>
          </div>
          <PatientThemeSelector />
        </section>

        {profile?.isGuardian && profile.guardianLink && (
          <div className="pt-prof-card pt-prof-card--danger-zone">
            <h3 className="pt-prof-danger-title">Guardian access</h3>
            <p className="pt-prof-danger-desc">
              To end your access to {profile.guardedName ?? 'this profile'}&rsquo;s account, first enter their phone number in the form above. Portal login will move to that number and they will receive a WhatsApp activation link.
            </p>
            {!endAccess && (
              <p className="pt-prof-danger-hint">Add a complete patient phone number (e.g. +96170123456) above to enable this action.</p>
            )}
            <button
              type="button"
              className="tm-btn tm-btn--danger"
              disabled={!endAccess}
              onClick={() => {
                if (!form || !endAccess) {
                  return;
                }
                setTransfer({ old: profile.actorPhone, new: form.phone.trim() });
              }}
            >
              End my access to this profile
            </button>
          </div>
        )}
      </div>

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
        footer={
          <>
            <button type="button" className="tm-btn tm-btn--cancel" disabled={confirmTransfer.isPending} onClick={() => setTransfer(null)}>
              Cancel
            </button>
            <button type="button" className="tm-btn tm-btn--danger" disabled={confirmTransfer.isPending} onClick={() => confirmTransfer.mutate()}>
              <BusyButton busy={confirmTransfer.isPending} idleLabel="Confirm transfer" busyLabel="Transferring…" />
            </button>
          </>
        }
      >
        <p className="tm-confirm-text">
          Are you sure you want to add this phone number? This will move portal login to{' '}
          <strong className="tm-confirm-name">{transfer?.new}</strong> and you will no longer be able to log in with{' '}
          <strong className="tm-confirm-name">{transfer?.old}</strong>.
        </p>
      </ConfirmModal>
    </PageFrame>
  );
}

function NameField({
  id,
  label,
  value,
  onChange,
  error,
  autoComplete,
}: {
  id: string;
  label: string;
  value: string;
  onChange: (value: string) => void;
  error?: string;
  autoComplete: string;
}) {
  return (
    <div className="pt-field">
      <label htmlFor={id} className="pt-label">{label}</label>
      <input
        id={id}
        type="text"
        value={value}
        autoComplete={autoComplete}
        onChange={(event) => onChange(event.target.value)}
        onBlur={(event) => onChange(capitalizeName(event.target.value))}
        className={cn('pt-input pt-input--plain', error && 'pt-input--error')}
      />
      <FieldError message={error} />
    </div>
  );
}
