import { ErrorState } from '@/components/common/ErrorState';
import { Text } from '@/components/common/Text';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { useSearchParams } from 'react-router-dom';
import { BellIcon, CircleUserIcon, DatabaseIcon, Icon, LockIcon, SendIcon, SettingsIcon, SlidersHorizontalIcon } from '@/components/common/icons';
import { SectionNav } from '@/components/common/SectionNav';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { Switch } from '@/components/common/Switch';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { SettingsSaveConfirmModal } from '@/components/common/modal/SettingsSaveConfirmModal';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { PasswordInput } from '@/components/common/PasswordInput';
import { Grid, Stack } from '@/components/common/layout/layout';
import { Button } from '@/components/common/Button';
import { Page } from '@/components/common/layout/Page';
import { SettingsSection } from '@/components/common/SettingsSection';
import {
  useChangeAdminPassword,
  useDownloadDatabaseBackup,
  useSaveActivationLimits,
  useSaveAdminProfile,
  useSaveGeneralSettings,
  useSaveNotificationSettings,
  useSystemSettings,
  type GeneralSettings,
  type NotificationSettings,
} from '../../lib/api/admin/systemSettings';
import { useSaveAdminTheme } from '../../lib/api/shared/shell';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { PANEL_THEMES, useTheme, type PanelTheme } from '../../lib/theme/useTheme';
import { t } from '@/lib/i18n/t';

type GeneralForm = GeneralSettings;
type NotificationsForm = NotificationSettings;

type SaveTarget = 'general' | 'notifications' | 'profile' | 'activation';

type SectionId = 'general' | 'appearance' | 'notifications' | 'activation' | 'profile' | 'password' | 'data';

const SECTIONS: { id: SectionId; icon: typeof SettingsIcon; label: () => string }[] = [
  { id: 'general', icon: SettingsIcon, label: () => t('admin.system_settings.general_settings') },
  { id: 'appearance', icon: SlidersHorizontalIcon, label: () => t('admin.system_settings.appearance') },
  { id: 'notifications', icon: BellIcon, label: () => t('admin.system_settings.notifications') },
  { id: 'activation', icon: SendIcon, label: () => t('admin.system_settings.activation_limits') },
  { id: 'profile', icon: CircleUserIcon, label: () => t('admin.system_settings.profile') },
  { id: 'password', icon: LockIcon, label: () => t('admin.system_settings.password') },
  { id: 'data', icon: DatabaseIcon, label: () => t('admin.system_settings.data_export') },
];

const SECTION_LABEL: Record<SaveTarget, () => string> = {
  general: () => t('admin.system_settings.general_settings'),
  notifications: () => t('admin.system_settings.notifications'),
  profile: () => t('admin.system_settings.profile'),
  activation: () => t('admin.system_settings.activation_limits'),
};

/**
 * System settings. Only expiry reminders have a sender, so the other notification toggles stay disabled. Backup streams the existing dump.
 */
export function SystemSettingsPage() {
  usePageMeta({ title: t('admin.system_settings.settings'), breadcrumbs: [{ url: null, label: t('admin.system_settings.settings') }] });

  const settings = useSystemSettings();
  const [params, setParams] = useSearchParams();
  const requested = params.get('section');
  const section: SectionId = SECTIONS.some((item) => item.id === requested) ? (requested as SectionId) : 'general';
  const openSection = (id: string) => {
    const next = new URLSearchParams(params);
    next.set('section', id);
    setParams(next, { replace: true });
  };

  const loaded = useRef(false);
  const [general, setGeneral] = useState<GeneralForm | null>(null);
  const [notifications, setNotifications] = useState<NotificationsForm | null>(null);
  const [profile, setProfile] = useState({ email: '', phone: '' });
  const [limits, setLimits] = useState({ activation_sends_per_therapist_per_hour: 30, activation_sends_per_patient_per_15min: 3 });
  const [password, setPassword] = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');
  const [pending, setPending] = useState<SaveTarget | null>(null);
  const [passwordOpen, setPasswordOpen] = useState(false);
  const [backupOpen, setBackupOpen] = useState(false);

  useEffect(() => {
    if (!settings.data || loaded.current) {
      return;
    }
    loaded.current = true;
    setGeneral(settings.data.formGeneral);
    setNotifications(settings.data.formNotifications);
    setProfile(settings.data.formProfile);
    setLimits(settings.data.formActivationLimits);
  }, [settings.data]);

  const saveGeneral = useSaveGeneralSettings();
  const saveNotifications = useSaveNotificationSettings();
  const saveProfile = useSaveAdminProfile();
  const saveLimits = useSaveActivationLimits();
  const savePassword = useChangeAdminPassword();
  const backup = useDownloadDatabaseBackup();
  const errors = {
    ...saveGeneral.fieldErrors,
    ...saveNotifications.fieldErrors,
    ...saveProfile.fieldErrors,
    ...saveLimits.fieldErrors,
    ...savePassword.fieldErrors,
  };
  const done = { onSettled: () => setPending(null) };

  const saving = saveGeneral.isPending || saveNotifications.isPending || saveProfile.isPending || saveLimits.isPending;
  const loading = settings.isPending || general === null || notifications === null;
  const countries = settings.data?.phone_countries ?? [];

  const requestSave = (event: FormEvent<HTMLFormElement>, target: SaveTarget) => {
    event.preventDefault();
    if (!event.currentTarget.reportValidity()) {
      return;
    }
    setPending(target);
  };

  const confirmSave = () => {
    if (pending === 'general' && general !== null) {
      saveGeneral.mutate(general, { ...done, onSuccess: setGeneral });
    } else if (pending === 'notifications' && notifications !== null) {
      saveNotifications.mutate(notifications, { ...done, onSuccess: setNotifications });
    } else if (pending === 'profile') {
      saveProfile.mutate(profile, { ...done, onSuccess: setProfile });
    } else if (pending === 'activation') {
      saveLimits.mutate(limits, { ...done, onSuccess: setLimits });
    }
  };

  if (settings.isError && settings.data === undefined) {
    return <Page><ErrorState onRetry={() => void settings.refetch()} retrying={settings.isFetching} /></Page>;
  }

  return (
    <Page srTitle={t('admin.system_settings.settings')}>
      {loading ? (
        <PageSkeleton variant="form" />
      ) : (
        <div className="grid items-start gap-6 md:grid-cols-[16rem_minmax(0,42rem)]">
          <SectionNav
            label={t('admin.system_settings.settings_sections')}
            value={section}
            onChange={openSection}
            items={SECTIONS.map((item) => ({ id: item.id, label: item.label(), icon: <Icon icon={item.icon} size="md" /> }))}
          />
          <div className="min-w-0 w-full">
            {section === 'general' ? (
  <SettingsSection stacked title={t('admin.system_settings.general_settings')} description={t('admin.system_settings.general_help')}>
              <form className="flex flex-col gap-4" onSubmit={(event) => requestSave(event, 'general')}>
                <Stack gap="3">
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
                </Stack>
                <Button type="submit" variant="primary">{t('admin.system_settings.save')}</Button>
              </form>
            </SettingsSection>
            ) : null}

            {section === 'appearance' ? (
  <SettingsSection stacked title={t('admin.system_settings.appearance')} description={t('admin.system_settings.appearance_help')}>
              <Field id="ops-theme" label={t('admin.system_settings.theme')}>
                <ThemeToggle />
              </Field>
            </SettingsSection>
            ) : null}

            {section === 'notifications' ? (
  <SettingsSection stacked title={t('admin.system_settings.notifications')} description={t('admin.system_settings.notifications_help')}>
              <form className="flex flex-col gap-4" onSubmit={(event) => requestSave(event, 'notifications')}>
                <Stack gap="3">
                  <Field id="notice-payment" label={t('admin.system_settings.payment_reminders')}>
                    <Switch id="notice-payment" checked={notifications.payment_reminder} disabled label={t('admin.system_settings.coming_soon')} onChange={() => undefined} />
                  </Field>
                  <Field id="notice-expiry" label={t('admin.system_settings.expiry_reminders')} error={errors['formNotifications.expiry_reminders']}>
                    <Switch id="notice-expiry" checked={notifications.expiry_reminders} label={onOff(notifications.expiry_reminders)} onChange={(checked) => setNotifications({ ...notifications, expiry_reminders: checked })} />
                  </Field>
                  <Field id="notice-verification" label={t('admin.system_settings.verification_updates')}>
                    <Switch id="notice-verification" checked={false} disabled label={t('admin.system_settings.coming_soon')} onChange={() => undefined} />
                  </Field>
                </Stack>
                <Button type="submit" variant="primary">{t('admin.system_settings.save')}</Button>
              </form>
            </SettingsSection>
            ) : null}

            {section === 'activation' ? (
  <SettingsSection stacked title={t('admin.system_settings.activation_limits')} description={t('admin.system_settings.activation_limits_help')}>
              <form className="flex flex-col gap-4" onSubmit={(event) => requestSave(event, 'activation')}>
                <Grid>
                  <Field id="activation-sender-limit" label={t('admin.system_settings.per_therapist_per_hour')} required error={errors['formActivationLimits.activation_sends_per_therapist_per_hour']}>
                    <Input id="activation-sender-limit" type="number" min={1} step={1} required inputMode="numeric" invalid={Boolean(errors['formActivationLimits.activation_sends_per_therapist_per_hour'])} value={limits.activation_sends_per_therapist_per_hour} onChange={(event) => setLimits({ ...limits, activation_sends_per_therapist_per_hour: Number(event.target.value) })} />
                  </Field>
                  <Field id="activation-patient-limit" label={t('admin.system_settings.per_patient_per_15_minutes')} required error={errors['formActivationLimits.activation_sends_per_patient_per_15min']}>
                    <Input id="activation-patient-limit" type="number" min={1} step={1} required inputMode="numeric" invalid={Boolean(errors['formActivationLimits.activation_sends_per_patient_per_15min'])} value={limits.activation_sends_per_patient_per_15min} onChange={(event) => setLimits({ ...limits, activation_sends_per_patient_per_15min: Number(event.target.value) })} />
                  </Field>
                </Grid>
                <Button type="submit" variant="primary">{t('admin.system_settings.save')}</Button>
              </form>
            </SettingsSection>
            ) : null}

            {section === 'profile' ? (
  <SettingsSection stacked title={t('admin.system_settings.profile')} description={t('admin.system_settings.profile_help')}>
              <form className="flex flex-col gap-4" onSubmit={(event) => requestSave(event, 'profile')}>
                <Grid>
                  <Field id="ops-profile-email" label={t('admin.system_settings.email')} required error={errors['formProfile.email']}>
                    <Input id="ops-profile-email" type="email" required maxLength={255} autoComplete="email" invalid={Boolean(errors['formProfile.email'])} value={profile.email} onChange={(event) => setProfile({ ...profile, email: event.target.value })} />
                  </Field>
                  <Field id="ops-profile-phone" label={t('admin.system_settings.phone_number')} required error={errors['formProfile.phone']}>
                    <PhoneCountryInput id="ops-profile-phone" name="phone" options={countries} value={profile.phone} blurSync errorKey="formProfile.phone" error={errors['formProfile.phone']} onChange={(phone) => setProfile((current) => ({ ...current, phone }))} />
                  </Field>
                </Grid>
                <Button type="submit" variant="primary">{t('admin.system_settings.save')}</Button>
              </form>
            </SettingsSection>
            ) : null}

            {section === 'password' ? (
  <SettingsSection stacked title={t('admin.system_settings.password')} description={t('admin.system_settings.password_help')}>
              <form className="flex flex-col gap-4" onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) setPasswordOpen(true); }}>
                <Grid>
                  <Field id="ops-new-password" label={t('admin.system_settings.new_password')} required error={errors['formPassword.password']}>
                    <PasswordInput id="ops-new-password" required minLength={8} autoComplete="new-password" invalid={Boolean(errors['formPassword.password'])} value={password} onChange={(event) => setPassword(event.target.value)} />
                  </Field>
                  <Field id="ops-confirm-password" label={t('admin.system_settings.confirm_password')} required error={errors['formPassword.confirm_password']}>
                    <PasswordInput id="ops-confirm-password" required minLength={8} autoComplete="new-password" invalid={Boolean(errors['formPassword.confirm_password'])} value={confirmPassword} onChange={(event) => setConfirmPassword(event.target.value)} />
                  </Field>
                </Grid>
                <Button type="submit" variant="primary">{t('admin.system_settings.change_password')}</Button>
              </form>
            </SettingsSection>
            ) : null}

            {section === 'data' ? (
  <SettingsSection stacked title={t('admin.system_settings.data_export')} description={t('admin.system_settings.download_an_encrypted_postgresql_backup_to')}>
              <Button type="button" variant="primary" disabled={backup.isPending} onClick={() => setBackupOpen(true)}>{t('admin.system_settings.download_database_backup')}</Button>
            </SettingsSection>
            ) : null}
          </div>
        </div>
      )}

      <SettingsSaveConfirmModal
        dialogId="ops-settings-save-confirm"
        hint={t('admin.system_settings.these_values_will_be_persisted_to_the_admin')}
        open={pending !== null}
        submitting={saving}
        pendingSectionLabel={pending ? SECTION_LABEL[pending]() : null}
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
        onConfirm={() => savePassword.mutate({ password, confirm_password: confirmPassword }, {
          onSuccess: () => { setPassword(''); setConfirmPassword(''); },
          onSettled: () => setPasswordOpen(false),
        })}
        confirmLabel={t('admin.system_settings.confirm_change')}
        busy={savePassword.isPending}
        busyLabel={t('admin.system_settings.changing')}
        confirmDisabled={savePassword.isPending}
      >
        <Text>{t('admin.system_settings.your_new_password_will_replace_the_current')}</Text>
        <Text>{t('admin.system_settings.you_will_need_to_use_the_new_password_the')}</Text>
      </ConfirmModal>

      <ConfirmModal
        title={t('admin.system_settings.download_database_backup_2')}
        dialogId="ops-settings-backup-confirm"
        open={backupOpen}
        locked={backup.isPending}
        onClose={() => { if (!backup.isPending) setBackupOpen(false); }}
        onConfirm={() => backup.mutate(undefined, { onSettled: () => setBackupOpen(false) })}
        confirmLabel={t('admin.system_settings.download_backup')}
        busy={backup.isPending}
        busyLabel={t('admin.system_settings.preparing')}
        confirmDisabled={backup.isPending}
      >
        <Text>{t('admin.system_settings.generate_an_encrypted_database_backup_and')}</Text>
        <Text>{t('admin.system_settings.the_file_is_not_stored_on_the_server_or')}</Text>
      </ConfirmModal>
    </Page>
  );
}

const THEME_LABEL: Record<PanelTheme, () => string> = {
  colored: () => t('admin.system_settings.theme_colored'),
  white: () => t('admin.system_settings.theme_white'),
  dark: () => t('admin.system_settings.theme_dark'),
};

/** Colored / White / Dark for the admin shell: paints at once, saves in the background, reverts if the save fails. */
function ThemeToggle() {
  const { theme, setTheme } = useTheme('admin');
  const save = useSaveAdminTheme();

  const apply = (value: string) => {
    const next = value as PanelTheme;
    const previous = theme;
    if (next === previous) {
      return;
    }
    setTheme(next);
    save.mutate(next, { onError: () => setTheme(previous) });
  };

  return (
    <SegmentedControl
      label={t('admin.system_settings.theme')}
      value={theme}
      onChange={apply}
      options={PANEL_THEMES.map((value) => ({ value, label: THEME_LABEL[value]() }))}
    />
  );
}

function onOff(checked: boolean): string {
  return checked ? t('admin.system_settings.on') : t('admin.system_settings.off');
}
