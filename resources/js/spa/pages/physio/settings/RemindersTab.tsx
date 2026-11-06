import { useState } from 'react';
import { useMutation } from '@tanstack/react-query';
import { Input } from '@/components/common/Input';
import { Button } from '@/components/common/Button';
import { Field as KitField } from '@/components/common/Field';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { SettingsSection } from '@/components/common/SettingsSection';
import { Text } from '@/components/common/Text';
import { Cluster, Stack } from '@/components/common/layout/layout';
import { api } from '../../../lib/api/client';
import { axiosFieldErrors } from '../../../lib/api/errors';
import { toast } from '../../../lib/toast/toast';
import { fieldError, type SettingsPayload } from './types';
import { t } from '@/lib/i18n/t';

export function RemindersForm({ reminders }: { reminders: NonNullable<SettingsPayload['reminders']> }) {
  const [mode, setMode] = useState(reminders.mode);
  const [time, setTime] = useState(reminders.time);
  const [name, setName] = useState(reminders.display_name);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const save = useMutation({
    mutationFn: async () => api.put('/physio/settings/reminders', { formReminderMode: mode, formReminderTime: mode === 'fixed_time' ? time : null, formReminderDisplayName: name }),
    onSuccess: () => {
      setErrors({});
      toast({ title: t('physio.settings_reminders_tab.reminder_settings_saved'), status: 'success' });
    },
    onError: (error) => setErrors(axiosFieldErrors(error)),
  });

  return (
    <SettingsSection title={t('physio.settings_reminders_tab.whatsapp_reminders')}>
      <form className="flex flex-col gap-4" onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) save.mutate(); }}>
        <Stack gap="2">
          <Text weight="medium">{t('physio.settings_reminders_tab.when_to_send')}</Text>
          <SegmentedControl
            label={t('physio.settings_reminders_tab.when_to_send')}
            value={mode}
            onChange={(value) => setMode(value as typeof mode)}
            options={[
              { value: 'relative', label: t('physio.settings_reminders_tab.n24_hours_before') },
              { value: 'fixed_time', label: t('physio.settings_reminders_tab.fixed_daily_time') },
            ]}
          />
        </Stack>
        {mode === 'fixed_time' ? (
          <KitField
            id="reminder-time"
            label={t('physio.settings_reminders_tab.daily_send_time')}
            required
            hint={`${t('physio.settings_reminders_tab.in_your_practice_time_zone')}${reminders.timezone_label}`}
            error={fieldError(errors, 'formReminderTime') || null}
          >
            <Input id="reminder-time" type="time" required value={time} onChange={(event) => setTime(event.target.value)} />
          </KitField>
        ) : (
          <Text tone="muted">{t('physio.settings_reminders_tab.in_your_practice_time_zone')}{reminders.timezone_label}</Text>
        )}
        <KitField id="reminder-display-name" label={t('physio.settings_reminders_tab.name_on_the_message')} error={fieldError(errors, 'formReminderDisplayName') || null}>
          <Input id="reminder-display-name" maxLength={255} autoComplete="name" value={name} onChange={(event) => setName(event.target.value)} />
        </KitField>
        <Cluster>
          <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel={t('physio.settings_reminders_tab.saving')}>{t('physio.settings_reminders_tab.save')}</Button>
        </Cluster>
      </form>
    </SettingsSection>
  );
}
