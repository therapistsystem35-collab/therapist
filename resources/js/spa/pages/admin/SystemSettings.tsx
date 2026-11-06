import { ErrorState } from '@/components/common/ErrorState';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { isAxiosError } from 'axios';
import { EyeIcon, EyeOffIcon, Icon } from '@/components/common/icons';
import { useMutation, useQuery } from '@tanstack/react-query';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { Switch } from '@/components/common/Switch';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { SettingsSaveConfirmModal } from '@/components/common/modal/SettingsSaveConfirmModal';
import { SectionOverlay } from '@/components/common/loading/SectionOverlay';
import { Button } from '@/components/common/Button';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { SettingsSection } from '@/components/common/SettingsSection';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import type { PhoneCountryOption } from '../../lib/phone';
import { t } from '@/lib/i18n/t';

type GeneralForm = {
  maintenance_mode: boolean;
  plans_purchase_enabled: boolean;
  waiting_list_enabled: boolean;
  whatsapp_reminders_enabled: boolean;
};

type NotificationsForm = { payment_reminder: boolean; expiry_reminders: boolean };

type SettingsPayload = {
  data: {
    formGeneral: GeneralForm;
    formNotifications: NotificationsForm;
    formActivationLimits: { activation_sends_per_therapist_per_hour: number; activation_sends_per_patient_per_15min: number };
    formProfile: { email: string; phone: string };
    phone_countries: PhoneCountryOption[];
  };
};

type SaveTarget = 'general' | 'notifications' | 'profile' | 'activation';

const SECTION_LABEL: Record<SaveTarget, string> = {
  general: 'General Settings',
  notifications: 'Notifications',
  profile: 'Profile',
  activation: 'Activation limits',
};

/**
 * System settings. Only expiry reminders have a sender, so the other notification toggles stay disabled. Backup streams the existing dump.
 */
export function SystemSettingsPage() {
  usePageMeta({ title: t('admin.system_settings.settings'), breadcrumbs: [{ url: null, label: t('admin.system_settings.settings') }] });

  const settings = useQuery({
    queryKey: queryKeys.admin.settings,
    queryFn: async () => (await api.get<SettingsPayload>('/admin/settings')).data,
  });

  const loaded = useRef(false);
  const [general, setGeneral] = useState<GeneralForm | null>(null);
  const [notifications, setNotifications] = useState<NotificationsForm | null>(null);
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
    setNotifications(settings.data.data.formNotifications);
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

  const saveNotifications = useMutation({
    mutationFn: async () => (await api.put('/admin/settings/notifications', { formNotifications: notifications })).data as { title: string; data: NotificationsForm },
    onSuccess: (payload) => {
      setNotifications(payload.data);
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
          toast({ title: payload.title || t('admin.system_settings.database_backup_failed'), body: payload.body, status: 'danger' });
          return;
        } catch {
          // Fall through to the generic toast.
        }
      }
      toast({ title: t('admin.system_settings.database_backup_failed'), body: t('admin.system_settings.something_went_wrong_while_generating_the_backup_please'), status: 'danger' });
    },
  });

  const saving = saveGeneral.isPending || saveNotifications.isPending || saveProfile.isPending || saveLimits.isPending;
  const loading = settings.isPending || general === null || notifications === null;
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
    } else if (pending === 'notifications') {
      saveNotifications.mutate();
    } else if (pending === 'profile') {
      saveProfile.mutate();
    } else if (pending === 'activation') {
      saveLimits.mutate();
    }
  };

  if (settings.isError && settings.data === undefined) {
    return <Page><ErrorState onRetry={() => void settings.refetch()} retrying={settings.isFetching} /></Page>;
  }

  return (
    <Page>
      <PageHeader title={t('admin.system_settings.settings')} subtitle={t('admin.system_settings.system_level_configuration_notifications_and_account_security_for')} />

      {loading ? (
        <SectionOverlay show message={t('admin.system_settings.loading_settings')} />
      ) : (
        <div className="grid gap-4 lg:grid-cols-2">
          <div className="flex flex-col gap-4">
            <SettingsSection title={t('admin.system_settings.general_settings')}>
              <form className="flex flex-col gap-4" onSubmit={(event) => requestSave(event, 'general')}>
                <div className="grid gap-3">
                  <Field id="maintenance-mode" label={t('admin.system_settings.maintenance_mode')}>
                    <Switch id="maintenance-mode" checked={general.maintenance_mode} label={onOff(general.maintenance_mode)} onChange={(checked) => setGeneral({ ...general, maintenance_mode: checked })} />
                  </Field>
                  <Field id="tier-purchase-enabled" label={t('admin.system_settings.plans_purchasing')}>
                    <Switch id="tier-purchase-enabled" checked={general.plans_purchase_enabled} label={onOff(general.plans_purchase_enabled)} onChange={(checked) => setGeneral({ ...general, plans_purchase_enabled: checked })} />
                  </Field>
                  <Field id="waiting-list-enabled" label={t('admin.system_settings.show_waiting_list_on_homepage')}>
                    <Switch id="waiting-list-enabled" checked={general.waiting_list_enabled} label={onOff(general.waiting_list_enabled)} onChange={(checked) => setGeneral({ ...general, waiting_list_enabled: checked })} />
                  </Field>
                  <Field id="whatsapp-reminders-enabled" label={t('admin.system_settings.whatsapp_reminders_activation_messages')}>
                    <Switch id="whatsapp-reminders-enabled" checked={general.whatsapp_reminders_enabled} label={onOff(general.whatsapp_reminders_enabled)} onChange={(checked) => setGeneral({ ...general, whatsapp_reminders_enabled: checked })} />
                  </Field>
                </div>
                <Button type="submit" variant="primary">{t('admin.system_settings.save')}</Button>
              </form>
            </SettingsSection>

            <SettingsSection title={t('admin.system_settings.profile')}>
              <form className="flex flex-col gap-4" onSubmit={(event) => requestSave(event, 'profile')}>
                <div className="grid gap-3 md:grid-cols-2">
                  <Field id="ops-profile-email" label={t('admin.system_settings.email')} required error={errors['formProfile.email']}>
                    <Input id="ops-profile-email" type="email" required maxLength={255} autoComplete="email" invalid={Boolean(errors['formProfile.email'])} value={profile.email} onChange={(event) => setProfile({ ...profile, email: event.target.value })} />
                  </Field>
                  <Field id="ops-profile-phone" label={t('admin.system_settings.phone_number')} required error={errors['formProfile.phone']}>
                    <PhoneCountryInput id="ops-profile-phone" name="phone" options={countries} value={profile.phone} blurSync errorKey="formProfile.phone" error={errors['formProfile.phone']} onChange={(phone) => setProfile((current) => ({ ...current, phone }))} />
                  </Field>
                </div>
                <Button type="submit" variant="primary">{t('admin.system_settings.save')}</Button>
              </form>

              <form className="flex flex-col gap-4" onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) setPasswordOpen(true); }}>
                <div className="grid gap-3 md:grid-cols-2">
                  <PasswordField id="ops-new-password" label={t('admin.system_settings.new_password')} value={password} shown={showPassword} error={errors['formPassword.password']} onChange={setPassword} onToggle={() => setShowPassword((current) => !current)} />
                  <PasswordField id="ops-confirm-password" label={t('admin.system_settings.confirm_password')} value={confirmPassword} shown={showConfirm} error={errors['formPassword.confirm_password']} onChange={setConfirmPassword} onToggle={() => setShowConfirm((current) => !current)} />
                </div>
                <Button type="submit" variant="primary">{t('admin.system_settings.change_password')}</Button>
              </form>
            </SettingsSection>

            <SettingsSection title={t('admin.system_settings.data_export')} description={t('admin.system_settings.download_an_encrypted_postgresql_backup_to')}>
              <Button type="button" variant="primary" disabled={backup.isPending} onClick={() => setBackupOpen(true)}>{t('admin.system_settings.download_database_backup')}</Button>
            </SettingsSection>
          </div>

          <div className="flex flex-col gap-4">
            <SettingsSection title={t('admin.system_settings.notifications')}>
              <form className="flex flex-col gap-4" onSubmit={(event) => requestSave(event, 'notifications')}>
                <div className="grid gap-3">
                  <Field id="notice-payment" label={t('admin.system_settings.payment_reminders')}>
                    <Switch id="notice-payment" checked={notifications.payment_reminder} disabled label={t('admin.system_settings.coming_soon')} onChange={() => undefined} />
                  </Field>
                  <Field id="notice-expiry" label={t('admin.system_settings.expiry_reminders')} error={errors['formNotifications.expiry_reminders']}>
                    <Switch id="notice-expiry" checked={notifications.expiry_reminders} label={onOff(notifications.expiry_reminders)} onChange={(checked) => setNotifications({ ...notifications, expiry_reminders: checked })} />
                  </Field>
                  <Field id="notice-verification" label={t('admin.system_settings.verification_updates')}>
                    <Switch id="notice-verification" checked={false} disabled label={t('admin.system_settings.coming_soon')} onChange={() => undefined} />
                  </Field>
                </div>
                <Button type="submit" variant="primary">{t('admin.system_settings.save')}</Button>
              </form>
            </SettingsSection>

            <SettingsSection title={t('admin.system_settings.activation_limits')}>
              <form className="flex flex-col gap-4" onSubmit={(event) => requestSave(event, 'activation')}>
                <div className="grid gap-3 md:grid-cols-2">
                  <Field id="activation-sender-limit" label={t('admin.system_settings.per_therapist_per_hour')} required error={errors['formActivationLimits.activation_sends_per_therapist_per_hour']}>
                    <Input id="activation-sender-limit" type="number" min={1} step={1} required inputMode="numeric" invalid={Boolean(errors['formActivationLimits.activation_sends_per_therapist_per_hour'])} value={limits.activation_sends_per_therapist_per_hour} onChange={(event) => setLimits({ ...limits, activation_sends_per_therapist_per_hour: Number(event.target.value) })} />
                  </Field>
                  <Field id="activation-patient-limit" label={t('admin.system_settings.per_patient_per_15_minutes')} required error={errors['formActivationLimits.activation_sends_per_patient_per_15min']}>
                    <Input id="activation-patient-limit" type="number" min={1} step={1} required inputMode="numeric" invalid={Boolean(errors['formActivationLimits.activation_sends_per_patient_per_15min'])} value={limits.activation_sends_per_patient_per_15min} onChange={(event) => setLimits({ ...limits, activation_sends_per_patient_per_15min: Number(event.target.value) })} />
                  </Field>
                </div>
                <Button type="submit" variant="primary">{t('admin.system_settings.save')}</Button>
              </form>
            </SettingsSection>
          </div>
        </div>
      )}

      <SettingsSaveConfirmModal
        dialogId="ops-settings-save-confirm"
        hint={t('admin.system_settings.these_values_will_be_persisted_to_the_admin')}
        open={pending !== null}
        submitting={saving}
        pendingSectionLabel={pending ? SECTION_LABEL[pending] : null}
        onCancel={() => { if (!saving) setPending(null); }}
        onConfirm={confirmSave}
      />

      <ConfirmModal
        title={t('admin.system_settings.change_password_2')}
        subtitle={t('admin.system_settings.confirm_before_updating_your_account_password')}
        dialogId="ops-settings-password-confirm"
        open={passwordOpen}
        locked={savePassword.isPending}
        onClose={() => { if (!savePassword.isPending) setPasswordOpen(false); }}
        onConfirm={() => savePassword.mutate()}
        confirmLabel={t('admin.system_settings.confirm_change')}
        busy={savePassword.isPending}
        busyLabel={t('admin.system_settings.changing')}
        confirmDisabled={savePassword.isPending}
      >
        <p>{t('admin.system_settings.your_new_password_will_replace_the_current')}</p>
        <p>{t('admin.system_settings.you_will_need_to_use_the_new_password_the')}</p>
      </ConfirmModal>

      <ConfirmModal
        title={t('admin.system_settings.download_database_backup_2')}
        dialogId="ops-settings-backup-confirm"
        open={backupOpen}
        locked={backup.isPending}
        onClose={() => { if (!backup.isPending) setBackupOpen(false); }}
        onConfirm={() => backup.mutate()}
        confirmLabel={t('admin.system_settings.download_backup')}
        busy={backup.isPending}
        busyLabel={t('admin.system_settings.preparing')}
        confirmDisabled={backup.isPending}
      >
        <p>{t('admin.system_settings.generate_an_encrypted_database_backup_and')}</p>
        <p>{t('admin.system_settings.the_file_is_not_stored_on_the_server_or')}</p>
      </ConfirmModal>
    </Page>
  );
}

function onOff(checked: boolean): string {
  return checked ? t('admin.system_settings.on') : t('admin.system_settings.off');
}

function PasswordField({ id, label, value, shown, error, onChange, onToggle }: { id: string; label: string; value: string; shown: boolean; error?: string; onChange: (value: string) => void; onToggle: () => void }) {
  return (
    <Field id={id} label={label} required error={error}>
      <span className="flex items-center gap-2">
        <Input id={id} type={shown ? 'text' : 'password'} required minLength={8} autoComplete="new-password" invalid={Boolean(error)} value={value} onChange={(event) => onChange(event.target.value)} />
        <Button type="button" variant="ghost" tabIndex={-1} aria-pressed={shown} aria-label={shown ? t('admin.system_settings.hide_password') : t('admin.system_settings.show_password')} icon={shown ? <Icon icon={EyeOffIcon} size="md" /> : <Icon icon={EyeIcon} size="md" />} onClick={onToggle} />
      </span>
    </Field>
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
    toast({ title: t('admin.system_settings.save_failed'), body: t('admin.system_settings.something_went_wrong_while_saving_please_try_again'), status: 'danger' });
    return;
  }
  if (error.response?.status === 422) {
    const messages = Object.values(fieldErrors(error)).slice(0, 4);
    toast({ title: t('admin.system_settings.please_fix_the_invalid_fields'), body: messages.join('\n') || null, status: 'danger' });
    return;
  }
  const data = error.response?.data as { title?: string; body?: string } | undefined;
  toast({
    title: data?.title || t('admin.system_settings.save_failed'),
    body: data?.body || t('admin.system_settings.something_went_wrong_while_saving_please_try_again'),
    status: 'danger',
  });
}
