import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { Field as KitField } from '@/components/common/Field';
import { InfoTip } from '@/components/common/InfoTip';
import { Input } from '@/components/common/Input';
import { Label } from '@/components/common/Label';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { SettingsSaveConfirmModal } from '@/components/common/modal/SettingsSaveConfirmModal';
import { SettingsCard } from '@/components/common/SettingsCard';
import { SettingsRadioPills } from '@/components/common/settings/SettingsRadioPills';
import { Text } from '@/components/common/Text';
import { Cluster, Stack } from '@/components/common/layout/layout';
import { useSaveReminders, type SettingsReminders } from '../../../lib/api/physio/settings';
import { t } from '@/lib/i18n/t';
import { SettingsLeavePrompt } from './SettingsLeavePrompt';
import { RemindersPreview } from './RemindersPreview';

type Mode = 'relative' | 'fixed_time';

/** `therapistName` is the profile name: what the message shows while the name field is left empty. */
export function RemindersForm({ reminders, therapistName }: { reminders: SettingsReminders; therapistName: string }) {
  const [mode, setMode] = useState(reminders.mode);
  const [time, setTime] = useState(reminders.time);
  const [name, setName] = useState(reminders.display_name);
  const [saved, setSaved] = useState({ mode, time, name });
  const dirty = mode !== saved.mode || name !== saved.name || (mode === 'fixed_time' && time !== saved.time);
  const [requestedMode, setRequestedMode] = useState<Mode | null>(null);
  const [confirmSave, setConfirmSave] = useState(false);
  const save = useSaveReminders();
  const submit = () => save.mutate(
    { reminder_mode: mode, reminder_time: mode === 'fixed_time' ? time : null, reminder_display_name: name },
    { onSuccess: () => setSaved({ mode, time, name }), onSettled: () => setConfirmSave(false) },
  );
  const applyMode = () => {
    if (requestedMode !== null) setMode(requestedMode);
    setRequestedMode(null);
  };

  return (
    <>
      <div className="grid items-start gap-6 min-[1500px]:grid-cols-[minmax(0,1fr)_minmax(24rem,30rem)]">
      <form className="min-w-0 min-[1500px]:sticky min-[1500px]:top-4" onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) setConfirmSave(true); }}>
        <SettingsCard layout="stacked" title={t('physio.settings_reminders_tab.whatsapp_reminders')}>
          <div className="grid gap-6">
          <Stack gap="2">
            <span className="text-sm leading-normal font-semibold text-foreground">{t('physio.settings_reminders_tab.when_to_send')}</span>
            <SettingsRadioPills
              label={t('physio.settings_reminders_tab.when_to_send')}
              value={mode}
              onChange={(value) => setRequestedMode(value === 'fixed_time' ? 'fixed_time' : 'relative')}
              options={[
                { value: 'relative', label: t('physio.settings_reminders_tab.n24_hours_before') },
                { value: 'fixed_time', label: t('physio.settings_reminders_tab.fixed_daily_time') },
              ]}
            />
            {save.fieldErrors.reminder_mode && <p role="alert" className="text-error text-destructive">{save.fieldErrors.reminder_mode}</p>}
          </Stack>
          {mode === 'fixed_time' ? (
            <KitField
              id="reminder-time"
              label={<span className="text-sm font-semibold">{t('physio.settings_reminders_tab.daily_send_time')}</span>}
              required
              hint={t('physio.settings_reminders_tab.time_zone_hint', { zone: reminders.timezone_label })}
              error={save.fieldErrors.reminder_time || null}
            >
              <Input id="reminder-time" type="time" dir="ltr" required value={time} onChange={(event) => setTime(event.target.value)} />
            </KitField>
          ) : null}
          <Stack gap="2">
            <Cluster>
              <Label htmlFor="reminder-display-name"><span className="text-sm leading-normal font-semibold text-foreground">{t('physio.settings_reminders_tab.name_on_the_message')}</span></Label>
              <InfoTip label={t('physio.settings_reminders_tab.name_tip_label')} appearance="card">{t('physio.settings_reminders_tab.name_tip')}</InfoTip>
            </Cluster>
            <KitField id="reminder-display-name" error={save.fieldErrors.reminder_display_name || null}>
              <Input id="reminder-display-name" maxLength={255} placeholder={therapistName} autoComplete="name" value={name} onChange={(event) => setName(event.target.value)} />
            </KitField>
          </Stack>
          <div className="flex w-full max-sm:[&>button]:w-full">
            <Button variant="primary" type="submit">{t('physio.settings_reminders_tab.save')}</Button>
          </div>
          </div>
        </SettingsCard>
      </form>
      <div className="min-w-0 min-[1500px]:sticky min-[1500px]:top-4">
        <RemindersPreview preview={reminders.preview} draftName={name} />
      </div>
      </div>
      <SettingsLeavePrompt dirty={dirty} />
      <SettingsSaveConfirmModal
        dialogId="reminders-save-confirm"
        open={confirmSave}
        submitting={save.isPending}
        pendingSectionLabel={t('physio.settings_reminders_tab.whatsapp_reminders')}
        onCancel={() => setConfirmSave(false)}
        onConfirm={submit}
      />
      <ConfirmModal
        title={t('physio.settings_reminders_tab.timing_confirm_title')}
        subtitle={t('physio.settings_reminders_tab.timing_confirm_subtitle')}
        dialogId="reminder-mode-confirm"
        open={requestedMode !== null}
        onClose={() => setRequestedMode(null)}
        onConfirm={applyMode}
        confirmLabel={t('physio.settings_reminders_tab.change_timing')}
      >
        <Stack gap="2">
          <Text><Text as="strong" weight="semibold">{t('physio.settings_reminders_tab.n24_hours_before')}</Text> {t('physio.settings_reminders_tab.timing_relative_body')}</Text>
          <Text><Text as="strong" weight="semibold">{t('physio.settings_reminders_tab.fixed_daily_time')}</Text> {t('physio.settings_reminders_tab.timing_fixed_body')}</Text>
          <Text tone="muted" size="label">{t('physio.settings_reminders_tab.timing_confirm_hint')}</Text>
        </Stack>
      </ConfirmModal>
    </>
  );
}
