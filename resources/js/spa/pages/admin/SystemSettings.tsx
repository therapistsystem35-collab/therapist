import { useEffect, useRef, useState, type FormEvent } from 'react';
import { isAxiosError } from 'axios';
import { EyeIcon, EyeSlashIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery } from '@tanstack/react-query';
import { PageFrame } from '../../components/ui/PageFrame';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { SettingsSaveConfirmModal } from '../../components/modal/SettingsSaveConfirmModal';
import { BusyButton } from '../../components/loading/BusyButton';
import { SectionOverlay } from '../../components/loading/SectionOverlay';
import { PhoneCountryInput } from '../../components/form/PhoneCountryInput';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';
import type { PhoneCountryOption } from '../../lib/phone';

type GeneralForm = {
  maintenance_mode: boolean;
  plans_purchase_enabled: boolean;
  waiting_list_enabled: boolean;
  whatsapp_reminders_enabled: boolean;
};

type SettingsPayload = {
  data: {
    formGeneral: GeneralForm;
    formNotifications: { payment_reminder: boolean; expiry_reminders: boolean };
    formActivationLimits: { activation_sends_per_therapist_per_hour: number; activation_sends_per_patient_per_15min: number };
    formProfile: { email: string; phone: string };
    phone_countries: PhoneCountryOption[];
  };
};

type SaveTarget = 'general' | 'profile' | 'activation';

const SECTION_LABEL: Record<SaveTarget, string> = {
  general: 'General Settings',
  profile: 'Profile',
  activation: 'Activation limits',
};

/**
 * System settings. Markup matches settings.blade.php.
 * Notification toggles and their Save button stay disabled. Backup streams the existing dump.
 */
export function SystemSettingsPage() {
  const stylesReady = usePageStyles({
    page: [],
    bundles: adminBundleStyles('SystemSettings'),
  });
  usePageMeta({ title: 'Settings', breadcrumbs: [{ url: null, label: 'Settings' }] });

  const settings = useQuery({
    queryKey: queryKeys.admin.settings,
    queryFn: async () => (await api.get<SettingsPayload>('/admin/settings')).data,
  });

  const loaded = useRef(false);
  const [general, setGeneral] = useState<GeneralForm | null>(null);
  const [profile, setProfile] = useState({ email: '', phone: '' });
  const [limits, setLimits] = useState({ activation_sends_per_therapist_per_hour: 30, activation_sends_per_patient_per_15min: 3 });
  const [password, setPassword] = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [showConfirm, setShowConfirm] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [pending, setPending] = useState<SaveTarget | null>(null);
  const [passwordOpen, setPasswordOpen] = useState(false);
  const [backupOpen, setBackupOpen] = useState(false);

  useEffect(() => {
    if (!settings.data || loaded.current) {
      return;
    }
    loaded.current = true;
    setGeneral(settings.data.data.formGeneral);
    setProfile(settings.data.data.formProfile);
    setLimits(settings.data.data.formActivationLimits);
  }, [settings.data]);

  const saveGeneral = useMutation({
    mutationFn: async () => (await api.put('/admin/settings/general', { formGeneral: general })).data as { title: string; data: { formGeneral: GeneralForm } },
    onSuccess: (payload) => {
      setGeneral(payload.data.formGeneral);
      setErrors({});
      setPending(null);
      toast({ title: payload.title, status: 'success' });
    },
    onError: (error) => {
      setErrors(fieldErrors(error));
      failureToast(error);
      setPending(null);
    },
  });

  const saveProfile = useMutation({
    mutationFn: async () => (await api.put('/admin/settings/profile', { formProfile: profile })).data as { title: string; data: { formProfile: { email: string; phone: string } } },
    onSuccess: (payload) => {
      setProfile(payload.data.formProfile);
      setErrors({});
      setPending(null);
      toast({ title: payload.title, status: 'success' });
    },
    onError: (error) => {
      setErrors(fieldErrors(error));
      failureToast(error);
      setPending(null);
    },
  });

  const saveLimits = useMutation({
    mutationFn: async () => (await api.put('/admin/settings/activation-limits', { formActivationLimits: limits })).data as { title: string; data: { formActivationLimits: typeof limits } },
    onSuccess: (payload) => {
      setLimits(payload.data.formActivationLimits);
      setErrors({});
      setPending(null);
      toast({ title: payload.title, status: 'success' });
    },
    onError: (error) => {
      setErrors(fieldErrors(error));
      failureToast(error);
      setPending(null);
    },
  });

  const savePassword = useMutation({
    mutationFn: async () => (await api.put('/admin/settings/password', { formPassword: { password, confirm_password: confirmPassword } })).data as { title: string; body?: string },
    onSuccess: (payload) => {
      setPassword('');
      setConfirmPassword('');
      setErrors({});
      setPasswordOpen(false);
      toast({ title: payload.title, body: payload.body, status: 'success' });
    },
    onError: (error) => {
      setErrors(fieldErrors(error));
      failureToast(error);
      setPasswordOpen(false);
    },
  });

  const backup = useMutation({
    mutationFn: async () => api.post('/admin/settings/database-backup', {}, { responseType: 'blob' }),
    onSuccess: (response) => {
      const header = response.headers['content-disposition'] as string | undefined;
      const match = header?.match(/filename="?([^"]+)"?/);
      const filename = match?.[1] ?? 'theralink-backup-manual.sql.gz.gpg';
      const url = URL.createObjectURL(response.data as Blob);
      const link = document.createElement('a');
      link.href = url;
      link.download = filename;
      link.click();
      URL.revokeObjectURL(url);
      setBackupOpen(false);
    },
    onError: async (error) => {
      setBackupOpen(false);
      if (isAxiosError(error) && error.response?.data instanceof Blob) {
        try {
          const payload = JSON.parse(await error.response.data.text()) as { title?: string; body?: string };
          toast({ title: payload.title || 'Database backup failed', body: payload.body, status: 'danger' });
          return;
        } catch {
          // Fall through to the generic toast.
        }
      }
      toast({ title: 'Database backup failed', body: 'Something went wrong while generating the backup. Please try again.', status: 'danger' });
    },
  });

  const saving = saveGeneral.isPending || saveProfile.isPending || saveLimits.isPending;
  const loading = !stylesReady || settings.isPending || general === null;
  const notifications = settings.data?.data.formNotifications;
  const countries = settings.data?.data.phone_countries ?? [];

  const requestSave = (event: FormEvent<HTMLFormElement>, target: SaveTarget) => {
    event.preventDefault();
    if (!event.currentTarget.reportValidity()) {
      return;
    }
    setPending(target);
  };

  const confirmSave = () => {
    if (pending === 'general') {
      saveGeneral.mutate();
    } else if (pending === 'profile') {
      saveProfile.mutate();
    } else if (pending === 'activation') {
      saveLimits.mutate();
    }
  };

  return (
    <PageFrame>
      <div className="tm-settings-page">
        <AdminPageHeader title="Settings" subtitle="System-level configuration, notifications, and account security for your admin profile." />

        {loading ? (
          <SectionOverlay show message="Loading settings…" />
        ) : (
          <section className="tm-settings-grid" aria-label="Settings sections">
            <div className="tm-settings-column">
              <article className="tm-settings-card">
                <header className="tm-settings-card__head">
                  <h2 className="tm-settings-card__title">General Settings</h2>
                </header>
                <form className="tm-settings-card__body" onSubmit={(event) => requestSave(event, 'general')}>
                  <div className="tm-grid">
                    <Toggle id="maintenance-mode" label="Maintenance mode" text={general.maintenance_mode ? 'On' : 'Off'} checked={general.maintenance_mode} onChange={(checked) => setGeneral({ ...general, maintenance_mode: checked })} />
                    <Toggle id="plans-purchase-enabled" label="Plans purchasing" text={general.plans_purchase_enabled ? 'On' : 'Off'} checked={general.plans_purchase_enabled} onChange={(checked) => setGeneral({ ...general, plans_purchase_enabled: checked })} />
                    <Toggle id="waiting-list-enabled" label="Show waiting list on homepage" text={general.waiting_list_enabled ? 'On' : 'Off'} checked={general.waiting_list_enabled} onChange={(checked) => setGeneral({ ...general, waiting_list_enabled: checked })} />
                    <Toggle id="whatsapp-reminders-enabled" label="WhatsApp Reminders & Activation Messages" text={general.whatsapp_reminders_enabled ? 'On' : 'Off'} checked={general.whatsapp_reminders_enabled} onChange={(checked) => setGeneral({ ...general, whatsapp_reminders_enabled: checked })} />
                  </div>
                  <div className="tm-settings-card__actions">
                    <button type="submit" className="pcd-btn pcd-btn--primary pcd-btn--section-edit"><span className="pcd-btn__label">Save</span></button>
                  </div>
                </form>
              </article>

              <article className="tm-settings-card">
                <header className="tm-settings-card__head">
                  <h2 className="tm-settings-card__title">Profile</h2>
                </header>
                <form className="tm-settings-card__body" onSubmit={(event) => requestSave(event, 'profile')}>
                  <div className="tm-grid">
                    <div className="tm-field">
                      <label htmlFor="admin-profile-email" className="tm-label">Email <span className="tm-required">*</span></label>
                      <input id="admin-profile-email" type="email" required maxLength={255} autoComplete="email" className={errors['formProfile.email'] ? 'tm-input is-invalid' : 'tm-input'} value={profile.email} onChange={(event) => setProfile({ ...profile, email: event.target.value })} />
                      {errors['formProfile.email'] && <span className="tm-error">{errors['formProfile.email']}</span>}
                    </div>
                    <div className="tm-field">
                      <label htmlFor="admin-profile-phone" className="tm-label">Phone Number <span className="tm-required">*</span></label>
                      <PhoneCountryInput id="admin-profile-phone" name="phone" options={countries} value={profile.phone} blurSync className={errors['formProfile.phone'] ? 'tm-input is-invalid' : 'tm-input'} errorKey="formProfile.phone" error={errors['formProfile.phone']} onChange={(phone) => setProfile((current) => ({ ...current, phone }))} />
                      {errors['formProfile.phone'] && <span className="tm-error">{errors['formProfile.phone']}</span>}
                    </div>
                  </div>
                  <div className="tm-settings-card__actions">
                    <button type="submit" className="pcd-btn pcd-btn--primary pcd-btn--section-edit"><span className="pcd-btn__label">Save</span></button>
                  </div>
                </form>

                <form className="tm-settings-card__body" onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) setPasswordOpen(true); }}>
                  <div className="tm-grid">
                    <PasswordField id="admin-new-password" label="New password" value={password} shown={showPassword} error={errors['formPassword.password']} onChange={setPassword} onToggle={() => setShowPassword((current) => !current)} />
                    <PasswordField id="admin-confirm-password" label="Confirm password" value={confirmPassword} shown={showConfirm} error={errors['formPassword.confirm_password']} onChange={setConfirmPassword} onToggle={() => setShowConfirm((current) => !current)} />
                  </div>
                  <div className="tm-settings-card__actions">
                    <button type="submit" className="pcd-btn pcd-btn--primary pcd-btn--section-edit"><span className="pcd-btn__label">Change password</span></button>
                  </div>
                </form>
              </article>

              <article className="tm-settings-card">
                <header className="tm-settings-card__head">
                  <h2 className="tm-settings-card__title">Data export</h2>
                </header>
                <div className="tm-settings-card__body">
                  <p className="tm-settings-card__subtitle">
                    Download an encrypted PostgreSQL backup to your computer. The file is generated on demand and is not stored on the server or uploaded to R2. You will need the backup encryption passphrase to decrypt it.
                  </p>
                  <div className="tm-settings-card__actions">
                    <button type="button" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" disabled={backup.isPending} onClick={() => setBackupOpen(true)}>
                      <span className="pcd-btn__label">Download database backup</span>
                    </button>
                  </div>
                </div>
              </article>
            </div>

            <div className="tm-settings-column">
              <article className="tm-settings-card">
                <header className="tm-settings-card__head">
                  <h2 className="tm-settings-card__title">Notifications</h2>
                </header>
                <form className="tm-settings-card__body" onSubmit={(event) => event.preventDefault()}>
                  <div className="tm-grid">
                    <Toggle id="notif-payment" label="Payment reminders" text="Coming soon" checked={notifications?.payment_reminder ?? true} disabled onChange={() => undefined} />
                    <Toggle id="notif-expiry" label="Expiry reminders" text="Coming soon" checked={notifications?.expiry_reminders ?? true} disabled onChange={() => undefined} />
                    <div className="tm-field tm-field--full">
                      <span className="tm-label">Verification updates</span>
                      <label className="tm-toggle" htmlFor="notif-verification">
                        <input id="notif-verification" type="checkbox" disabled />
                        <span className="tm-toggle__track" aria-hidden="true" />
                        <span className="tm-toggle__text">Coming soon</span>
                      </label>
                    </div>
                  </div>
                  <div className="tm-settings-card__actions">
                    <button type="button" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" disabled><span className="pcd-btn__label">Save</span></button>
                  </div>
                </form>
              </article>

              <article className="tm-settings-card">
                <header className="tm-settings-card__head">
                  <h2 className="tm-settings-card__title">Activation limits</h2>
                </header>
                <form className="tm-settings-card__body" onSubmit={(event) => requestSave(event, 'activation')}>
                  <div className="tm-grid">
                    <div className="tm-field">
                      <label htmlFor="activation-sender-limit" className="tm-label">Per therapist per hour <span className="tm-required">*</span></label>
                      <input id="activation-sender-limit" type="number" min={1} step={1} required inputMode="numeric" className={errors['formActivationLimits.activation_sends_per_therapist_per_hour'] ? 'tm-input is-invalid' : 'tm-input'} value={limits.activation_sends_per_therapist_per_hour} onChange={(event) => setLimits({ ...limits, activation_sends_per_therapist_per_hour: Number(event.target.value) })} />
                      {errors['formActivationLimits.activation_sends_per_therapist_per_hour'] && <span className="tm-error">{errors['formActivationLimits.activation_sends_per_therapist_per_hour']}</span>}
                    </div>
                    <div className="tm-field">
                      <label htmlFor="activation-patient-limit" className="tm-label">Per patient per 15 minutes <span className="tm-required">*</span></label>
                      <input id="activation-patient-limit" type="number" min={1} step={1} required inputMode="numeric" className={errors['formActivationLimits.activation_sends_per_patient_per_15min'] ? 'tm-input is-invalid' : 'tm-input'} value={limits.activation_sends_per_patient_per_15min} onChange={(event) => setLimits({ ...limits, activation_sends_per_patient_per_15min: Number(event.target.value) })} />
                      {errors['formActivationLimits.activation_sends_per_patient_per_15min'] && <span className="tm-error">{errors['formActivationLimits.activation_sends_per_patient_per_15min']}</span>}
                    </div>
                  </div>
                  <div className="tm-settings-card__actions">
                    <button type="submit" className="pcd-btn pcd-btn--primary pcd-btn--section-edit"><span className="pcd-btn__label">Save</span></button>
                  </div>
                </form>
              </article>
            </div>
          </section>
        )}

        <SettingsSaveConfirmModal
          dialogId="admin-settings-save-confirm"
          hint="These values will be persisted to the admin settings record. You can change them again at any time."
          open={pending !== null}
          submitting={saving}
          pendingSectionLabel={pending ? SECTION_LABEL[pending] : null}
          onCancel={() => { if (!saving) setPending(null); }}
          onConfirm={confirmSave}
        />

        <ConfirmModal
          title="Change password?"
          subtitle="Confirm before updating your account password."
          dialogId="admin-settings-password-confirm"
          open={passwordOpen}
          locked={savePassword.isPending}
          onClose={() => { if (!savePassword.isPending) setPasswordOpen(false); }}
          footer={
            <>
              <button type="button" className="tm-btn tm-btn--cancel" disabled={savePassword.isPending} onClick={() => setPasswordOpen(false)}>Cancel</button>
              <button type="button" className="tm-btn tm-btn--primary" disabled={savePassword.isPending} onClick={() => savePassword.mutate()}>
                <BusyButton busy={savePassword.isPending} idleLabel="Confirm change" busyLabel="Changing…" />
              </button>
            </>
          }
        >
          <p className="tm-confirm-text">Your new password will replace the current one for this account.</p>
          <p className="tm-confirm-hint">You will need to use the new password the next time you sign in.</p>
        </ConfirmModal>

        <ConfirmModal
          title="Download database backup?"
          dialogId="admin-settings-backup-confirm"
          open={backupOpen}
          locked={backup.isPending}
          onClose={() => { if (!backup.isPending) setBackupOpen(false); }}
          footer={
            <>
              <button type="button" className="tm-btn tm-btn--cancel" disabled={backup.isPending} onClick={() => setBackupOpen(false)}>Cancel</button>
              <button type="button" className="tm-btn tm-btn--primary" disabled={backup.isPending} onClick={() => backup.mutate()}>
                <BusyButton busy={backup.isPending} idleLabel="Download backup" busyLabel="Preparing…" />
              </button>
            </>
          }
        >
          <p className="tm-confirm-text">Generate an encrypted database backup and download it to your computer?</p>
          <p className="tm-confirm-hint">The file is not stored on the server or uploaded to R2. You will need the backup encryption passphrase to open it.</p>
        </ConfirmModal>
      </div>
    </PageFrame>
  );
}

function Toggle({ id, label, text, checked, disabled = false, onChange }: { id: string; label: string; text: string; checked: boolean; disabled?: boolean; onChange: (checked: boolean) => void }) {
  return (
    <div className="tm-field">
      <span className="tm-label">{label}</span>
      <label className="tm-toggle" htmlFor={id}>
        <input id={id} type="checkbox" checked={checked} disabled={disabled} onChange={(event) => onChange(event.target.checked)} />
        <span className="tm-toggle__track" aria-hidden="true" />
        <span className="tm-toggle__text">{text}</span>
      </label>
    </div>
  );
}

function PasswordField({ id, label, value, shown, error, onChange, onToggle }: { id: string; label: string; value: string; shown: boolean; error?: string; onChange: (value: string) => void; onToggle: () => void }) {
  return (
    <div className="tm-field">
      <label htmlFor={id} className="tm-label">{label} <span className="tm-required">*</span></label>
      <div className="tm-input-wrap">
        <input id={id} type={shown ? 'text' : 'password'} required minLength={8} autoComplete="new-password" className={error ? 'tm-input tm-input--password is-invalid' : 'tm-input tm-input--password'} value={value} onChange={(event) => onChange(event.target.value)} />
        <button type="button" className="tm-input-toggle" aria-label={shown ? 'Hide password' : 'Show password'} aria-pressed={shown} tabIndex={-1} onClick={onToggle}>
          {shown ? <EyeSlashIcon width={18} height={18} aria-hidden="true" /> : <EyeIcon width={18} height={18} aria-hidden="true" />}
        </button>
      </div>
      {error && <span className="tm-error">{error}</span>}
    </div>
  );
}

function fieldErrors(error: unknown): Record<string, string> {
  if (!isAxiosError(error) || error.response?.status !== 422) {
    return {};
  }
  const errors = error.response.data?.errors;
  if (!errors || typeof errors !== 'object') {
    return {};
  }
  const mapped: Record<string, string> = {};
  for (const [key, messages] of Object.entries(errors as Record<string, unknown>)) {
    if (Array.isArray(messages) && typeof messages[0] === 'string') {
      mapped[key] = messages[0];
    }
  }
  return mapped;
}

function failureToast(error: unknown): void {
  if (!isAxiosError(error)) {
    toast({ title: 'Save failed', body: 'Something went wrong while saving. Please try again.', status: 'danger' });
    return;
  }
  if (error.response?.status === 422) {
    const messages = Object.values(fieldErrors(error)).slice(0, 4);
    toast({ title: 'Please fix the invalid fields', body: messages.join('\n') || null, status: 'danger' });
    return;
  }
  const data = error.response?.data as { title?: string; body?: string } | undefined;
  toast({
    title: data?.title || 'Save failed',
    body: data?.body || 'Something went wrong while saving. Please try again.',
    status: 'danger',
  });
}
