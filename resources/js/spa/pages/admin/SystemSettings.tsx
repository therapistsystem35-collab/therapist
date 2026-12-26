import { UnsavedChanges } from './UnsavedChanges';
import { ErrorState } from '@/components/common/ErrorState';
import { Text } from '@/components/common/Text';
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { useSearchParams } from 'react-router-dom';
import { BellIcon, CalendarDaysIcon, CircleUserIcon, DatabaseIcon, Icon, LockIcon, SendIcon, SettingsIcon, SlidersHorizontalIcon } from '@/components/common/icons';
import { SectionNav } from '@/components/common/SectionNav';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { AdminSwitch } from '@/components/common/admin/AdminControls';
import { Card } from '@/components/common/Card';
import { Select } from '@/components/common/Select';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { SettingsSaveConfirmModal } from '@/components/common/modal/SettingsSaveConfirmModal';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { PasswordInput } from '@/components/common/PasswordInput';
import { Grid, Stack } from '@/components/common/layout/layout';
import { Button } from '@/components/common/Button';
import { Page } from '@/components/common/layout/Page';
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
import { AdminStickyColumn } from '@/components/common/admin/AdminLayout';

type GeneralForm = GeneralSettings;
type NotificationsForm = NotificationSettings;

type SaveTarget = 'maintenance' | 'booking' | 'general' | 'notifications' | 'profile' | 'activation';

type SectionId = 'general' | 'booking' | 'appearance' | 'notifications' | 'activation' | 'profile' | 'password' | 'data';

const SECTIONS: { id: SectionId; icon: typeof SettingsIcon; label: () => string }[] = [
  { id: 'general', icon: SettingsIcon, label: () => t('admin.system_settings.general_settings') },
  { id: 'booking', icon: CalendarDaysIcon, label: () => t('admin.system_settings.online_booking') },
  { id: 'appearance', icon: SlidersHorizontalIcon, label: () => t('admin.system_settings.appearance') },
  { id: 'notifications', icon: BellIcon, label: () => t('admin.system_settings.notifications') },
  { id: 'activation', icon: SendIcon, label: () => t('admin.system_settings.activation_limits') },
  { id: 'profile', icon: CircleUserIcon, label: () => t('admin.system_settings.profile') },
  { id: 'password', icon: LockIcon, label: () => t('admin.system_settings.password') },
  { id: 'data', icon: DatabaseIcon, label: () => t('admin.system_settings.data_export') },
];

const SECTION_LABEL: Record<SaveTarget, () => string> = {
  maintenance: () => t('admin.system_settings.maintenance_mode'),
  booking: () => t('admin.system_settings.online_booking'),
  general: () => t('admin.system_settings.general_settings'),
  notifications: () => t('admin.system_settings.notifications'),
  profile: () => t('admin.system_settings.profile'),
  activation: () => t('admin.system_settings.activation_limits'),
};

const same = (a: unknown, b: unknown) => JSON.stringify(a) === JSON.stringify(b);

/** The General request's fields that have a card of their own; the General card saves the rest. */
const OWN_CARD = { maintenance: 'maintenance_mode', booking: 'online_booking_enabled' } as const satisfies Partial<Record<SaveTarget, keyof GeneralSettings>>;
const OWN_CARD_FIELDS = Object.values(OWN_CARD);

/** A General form without the fields other cards own, to compare or send. */
function generalOnly(form: GeneralSettings, from: GeneralSettings): GeneralSettings {
  const next = { ...form };
  for (const field of OWN_CARD_FIELDS) {
    (next as Record<string, boolean>)[field] = from[field];
  }
  return next;
}

/**
 * One settings card: its own title and help, its own form, and a Save in the footer that stays off until the
 * section has an unsaved change. `onSave` is null for a card with no form (the theme saves itself).
 */
function SettingsCard({ title, description, saveLabel, changed = false, onSave, children }: { title: string; description?: string; saveLabel?: string; changed?: boolean; onSave?: (event: FormEvent<HTMLFormElement>) => void; children: ReactNode }) {
  const save = saveLabel ?? t('admin.system_settings.save');

  return (
    <section>
      <form onSubmit={onSave}>
        <Card title={title} subtitle={description} actions={onSave ? <Button type="submit" variant="primary" disabled={!changed}>{save}</Button> : undefined}>
          {children}
        </Card>
      </form>
    </section>
  );
}

/** A toggle with its name and, under it, one line saying what it does. */
function ToggleRow({ id, label, help, checked, disabled = false, onChange }: { id: string; label: string; help: string; checked: boolean; disabled?: boolean; onChange: (checked: boolean) => void }) {
  return (
    <AdminSwitch id={id} label={label} help={help} checked={checked} disabled={disabled} onChange={onChange} />
  );
}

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
  // What each form held when it was last loaded or saved: a section is changed when it differs from this.
  const [base, setBase] = useState<{ general: GeneralForm; notifications: NotificationsForm; profile: { email: string; phone: string }; limits: { activation_sends_per_therapist_per_hour: number; activation_sends_per_patient_per_15min: number } } | null>(null);
  const [password, setPassword] = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');
  const [pending, setPending] = useState<SaveTarget | null>(null);
  const [passwordOpen, setPasswordOpen] = useState(false);
  const [backupOpen, setBackupOpen] = useState(false);
  const [backupPassword, setBackupPassword] = useState('');

  useEffect(() => {
    if (!settings.data || loaded.current) {
      return;
    }
    loaded.current = true;
    setGeneral(settings.data.general);
    setNotifications(settings.data.notifications);
    setProfile(settings.data.profile);
    setLimits(settings.data.activation_limits);
    setBase({ general: settings.data.general, notifications: settings.data.notifications, profile: settings.data.profile, limits: settings.data.activation_limits });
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
    // General, Maintenance and Online booking share one request, so each card sends the other cards' last saved values,
    // not their unsaved ones, and keeps their unsaved edits after the save.
    if ((pending === 'maintenance' || pending === 'booking') && general !== null && base !== null) {
      const field = OWN_CARD[pending];
      saveGeneral.mutate({ ...base.general, [field]: general[field] }, {
        ...done,
        onSuccess: (saved) => {
          setBase((current) => current && { ...current, general: saved });
          setGeneral((current) => current && { ...current, [field]: saved[field] });
        },
      });
    } else if (pending === 'general' && general !== null && base !== null) {
      saveGeneral.mutate(generalOnly(general, base.general), {
        ...done,
        onSuccess: (saved) => {
          setBase((current) => current && { ...current, general: saved });
          setGeneral((current) => current && generalOnly(saved, current));
        },
      });
    } else if (pending === 'notifications' && notifications !== null) {
      saveNotifications.mutate(notifications, { ...done, onSuccess: (saved) => { setNotifications(saved); setBase((current) => current && { ...current, notifications: saved }); } });
    } else if (pending === 'profile') {
      saveProfile.mutate(profile, { ...done, onSuccess: (saved) => { setProfile(saved); setBase((current) => current && { ...current, profile: saved }); } });
    } else if (pending === 'activation') {
      saveLimits.mutate(limits, { ...done, onSuccess: (saved) => { setLimits(saved); setBase((current) => current && { ...current, limits: saved }); } });
    }
  };

  if (settings.isError && settings.data === undefined) {
    return <Page><ErrorState onRetry={() => void settings.refetch()} retrying={settings.isFetching} /></Page>;
  }

  const generalChanged = general !== null && base !== null && !same(generalOnly(general, base.general), base.general);
  const maintenanceChanged = general !== null && base !== null && general.maintenance_mode !== base.general.maintenance_mode;
  const bookingChanged = general !== null && base !== null && general.online_booking_enabled !== base.general.online_booking_enabled;

  return (
    <Page>
      <UnsavedChanges dirty={!!base && (
        !same(general, base.general) || !same(notifications, base.notifications) ||
        !same(profile, base.profile) || !same(limits, base.limits) || password !== '' || confirmPassword !== ''
      )} />
      <PageHeader layout="admin" title={t('admin.system_settings.settings')} subtitle={t('admin.system_settings.system_level_configuration_notifications_and_account_security_for')} />
      {loading || base === null ? (
        <PageSkeleton variant="form" />
      ) : (
        <div className="grid items-start gap-4 md:grid-cols-[13rem_minmax(0,1fr)]">
          <AdminStickyColumn>
            <div className="md:hidden">
              <Select aria-label={t('admin.system_settings.settings_sections')} value={section} onChange={(event) => openSection(event.target.value)}>
                {SECTIONS.map((item) => <option key={item.id} value={item.id}>{item.label()}</option>)}
              </Select>
            </div>
            <div className="hidden md:block">
              <SectionNav
                label={t('admin.system_settings.settings_sections')}
                value={section}
                onChange={openSection}
                items={SECTIONS.map((item) => ({ id: item.id, label: item.label(), icon: <Icon icon={item.icon} size="md" /> }))}
              />
            </div>
          </AdminStickyColumn>
          <div className="flex min-w-0 w-full flex-col gap-3">
            {section === 'general' ? (
              <>
                <SettingsCard title={t('admin.system_settings.general_settings')} description={t('admin.system_settings.general_help')} changed={generalChanged} onSave={(event) => requestSave(event, 'general')}>
                  <Stack gap="4">
                    <ToggleRow id="tier-purchase-enabled" label={t('admin.system_settings.plans_purchasing')} help={t('admin.system_settings.plans_purchasing_help')} checked={general.plans_purchase_enabled} onChange={(checked) => setGeneral({ ...general, plans_purchase_enabled: checked })} />
                    <ToggleRow id="whatsapp-reminders-enabled" label={t('admin.system_settings.whatsapp_reminders_activation_messages')} help={t('admin.system_settings.whatsapp_reminders_help')} checked={general.whatsapp_reminders_enabled} onChange={(checked) => setGeneral({ ...general, whatsapp_reminders_enabled: checked })} />
                    <ToggleRow id="turnstile-on-sign-in" label={t('admin.system_settings.login_turnstile')} help={t('admin.system_settings.login_turnstile_help')} checked={general.login_turnstile_enabled} onChange={(checked) => setGeneral({ ...general, login_turnstile_enabled: checked })} />
                  </Stack>
                </SettingsCard>
                <SettingsCard title={t('admin.system_settings.maintenance_mode')} description={t('admin.system_settings.maintenance_help')} changed={maintenanceChanged} onSave={(event) => requestSave(event, 'maintenance')}>
                  <ToggleRow id="maintenance-mode" label={t('admin.system_settings.maintenance_mode')} help={t('admin.system_settings.maintenance_toggle_help')} checked={general.maintenance_mode} onChange={(checked) => setGeneral({ ...general, maintenance_mode: checked })} />
                </SettingsCard>
              </>
            ) : null}

            {section === 'booking' ? (
              <SettingsCard title={t('admin.system_settings.online_booking')} description={t('admin.system_settings.online_booking_help')} changed={bookingChanged} onSave={(event) => requestSave(event, 'booking')}>
                <ToggleRow id="online-booking-enabled" label={t('admin.system_settings.online_booking_toggle')} help={t('admin.system_settings.online_booking_toggle_help')} checked={general.online_booking_enabled} onChange={(checked) => setGeneral({ ...general, online_booking_enabled: checked })} />
              </SettingsCard>
            ) : null}

            {section === 'appearance' ? (
              <SettingsCard title={t('admin.system_settings.appearance')} description={t('admin.system_settings.appearance_help')}>
                <Field id="ops-theme" label={t('admin.system_settings.theme')}>
                  <ThemeToggle />
                </Field>
              </SettingsCard>
            ) : null}

            {section === 'notifications' ? (
              <SettingsCard title={t('admin.system_settings.notifications')} description={t('admin.system_settings.notifications_help')} changed={!same(notifications, base.notifications)} onSave={(event) => requestSave(event, 'notifications')}>
                <Stack gap="4">
                  <ToggleRow id="notice-payment" label={t('admin.system_settings.payment_reminders')} help={t('admin.system_settings.coming_soon_help')} checked={notifications.payment_reminder} disabled onChange={() => undefined} />
                  <ToggleRow id="notice-expiry" label={t('admin.system_settings.expiry_reminders')} help={errors.expiry_reminders ?? t('admin.system_settings.expiry_reminders_help')} checked={notifications.expiry_reminders} onChange={(checked) => setNotifications({ ...notifications, expiry_reminders: checked })} />
                  <ToggleRow id="notice-verification" label={t('admin.system_settings.verification_updates')} help={t('admin.system_settings.coming_soon_help')} checked={false} disabled onChange={() => undefined} />
                </Stack>
              </SettingsCard>
            ) : null}

            {section === 'activation' ? (
              <SettingsCard title={t('admin.system_settings.activation_limits')} description={t('admin.system_settings.activation_limits_help')} changed={!same(limits, base.limits)} onSave={(event) => requestSave(event, 'activation')}>
                <Grid>
                  <Field id="activation-sender-limit" label={t('admin.system_settings.per_therapist_per_hour')} required error={errors.activation_sends_per_therapist_per_hour}>
                    <Input id="activation-sender-limit" type="number" min={1} step={1} required inputMode="numeric" invalid={Boolean(errors.activation_sends_per_therapist_per_hour)} value={limits.activation_sends_per_therapist_per_hour} onChange={(event) => setLimits({ ...limits, activation_sends_per_therapist_per_hour: Number(event.target.value) })} />
                  </Field>
                  <Field id="activation-patient-limit" label={t('admin.system_settings.per_patient_per_15_minutes')} required error={errors.activation_sends_per_patient_per_15min}>
                    <Input id="activation-patient-limit" type="number" min={1} step={1} required inputMode="numeric" invalid={Boolean(errors.activation_sends_per_patient_per_15min)} value={limits.activation_sends_per_patient_per_15min} onChange={(event) => setLimits({ ...limits, activation_sends_per_patient_per_15min: Number(event.target.value) })} />
                  </Field>
                </Grid>
              </SettingsCard>
            ) : null}

            {section === 'profile' ? (
              <SettingsCard title={t('admin.system_settings.profile')} description={t('admin.system_settings.profile_help')} changed={!same(profile, base.profile)} onSave={(event) => requestSave(event, 'profile')}>
                <Grid>
                  <Field id="ops-profile-email" label={t('admin.system_settings.email')} required error={errors.email}>
                    <Input id="ops-profile-email" type="email" required maxLength={255} autoComplete="email" invalid={Boolean(errors.email)} value={profile.email} onChange={(event) => setProfile({ ...profile, email: event.target.value })} />
                  </Field>
                  {/* The visible label points at the number box (`-local`); the hidden E.164 field keeps the bare id. */}
                  <Field id="ops-profile-phone-local" label={t('admin.system_settings.phone_number')} required error={errors.phone}>
                    <PhoneCountryInput countryCodeLabel={t('admin.ui.country_code')} id="ops-profile-phone" name="phone" options={countries} value={profile.phone} blurSync errorKey="phone" error={errors.phone} onChange={(phone) => setProfile((current) => ({ ...current, phone }))} />
                  </Field>
                </Grid>
              </SettingsCard>
            ) : null}

            {section === 'password' ? (
              <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) setPasswordOpen(true); }}>
                <section>
                  <Card title={t('admin.system_settings.password')} subtitle={t('admin.system_settings.password_help')} actions={<Button type="submit" variant="primary" disabled={password === '' && confirmPassword === ''}>{t('admin.system_settings.change_password')}</Button>}>
                    <Grid>
                      <Field id="ops-new-password" label={t('admin.system_settings.new_password')} required error={errors.password}>
                        <PasswordInput id="ops-new-password" required minLength={8} autoComplete="new-password" invalid={Boolean(errors.password)} value={password} onChange={(event) => setPassword(event.target.value)} />
                      </Field>
                      <Field id="ops-confirm-password" label={t('admin.system_settings.confirm_password')} required error={errors.confirm_password}>
                        <PasswordInput id="ops-confirm-password" required minLength={8} autoComplete="new-password" invalid={Boolean(errors.confirm_password)} value={confirmPassword} onChange={(event) => setConfirmPassword(event.target.value)} />
                      </Field>
                    </Grid>
                  </Card>
                </section>
              </form>
            ) : null}

            {section === 'data' ? (
              <section>
                <Card title={t('admin.system_settings.data_export')} subtitle={t('admin.system_settings.download_an_encrypted_postgresql_backup_to')} actions={<Button type="button" variant="secondary" disabled={backup.isPending} onClick={() => setBackupOpen(true)}>{t('admin.system_settings.download_database_backup')}</Button>} />
              </section>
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
        onClose={() => { if (!backup.isPending) { setBackupOpen(false); setBackupPassword(''); } }}
        onConfirm={() => backup.mutate(backupPassword, { onSettled: () => { setBackupOpen(false); setBackupPassword(''); } })}
        confirmLabel={t('admin.system_settings.download_backup')}
        busy={backup.isPending}
        busyLabel={t('admin.system_settings.preparing')}
        confirmDisabled={backup.isPending || backupPassword === ''}
      >
        <Text>{t('admin.system_settings.generate_an_encrypted_database_backup_and')}</Text>
        <Text>{t('admin.system_settings.the_file_is_not_stored_on_the_server_or')}</Text>
        <Field id="ops-backup-password" label={t('admin.system_settings.password')} required>
          <PasswordInput id="ops-backup-password" required autoComplete="current-password" value={backupPassword} onChange={(event) => setBackupPassword(event.target.value)} />
        </Field>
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
