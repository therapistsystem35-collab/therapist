import { useState } from 'react';
import { useMutation } from '@tanstack/react-query';
import { Input } from '@/components/common/Input';
import { Button } from '@/components/common/Button';
import { SettingsSection } from '@/components/common/SettingsSection';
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
      toast({ title: 'Reminder settings saved', status: 'success' });
    },
    onError: (error) => setErrors(axiosFieldErrors(error)),
  });

  return (
    <SettingsSection title={t('physio.settings_reminders_tab.whatsapp_reminders')}>
      <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) save.mutate(); }}>
        <div>
          <span id="reminder-timing-heading">{t('physio.settings_reminders_tab.when_to_send')}</span>
          <div role="radiogroup" aria-labelledby="reminder-timing-heading">
            <Button variant="secondary" type="button" role="radio" aria-checked={mode === 'relative'} onClick={() => setMode('relative')}>{t('physio.settings_reminders_tab.n24_hours_before')}</Button>
            <Button variant="secondary" type="button" role="radio" aria-checked={mode === 'fixed_time'} onClick={() => setMode('fixed_time')}>{t('physio.settings_reminders_tab.fixed_daily_time')}</Button>
          </div>
          {mode === 'fixed_time' && (
            <label htmlFor="reminder-time">
              <span>{t('physio.settings_reminders_tab.daily_send_time')}</span>
              <Input id="reminder-time" type="time" required value={time} onChange={(event) => setTime(event.target.value)} aria-describedby="reminder-time-zone-hint" />
            </label>
          )}
          <span id="reminder-time-zone-hint">{t('physio.settings_reminders_tab.in_your_practice_time_zone')}{reminders.timezone_label}</span>
          {fieldError(errors, 'formReminderTime') && <span role="alert">{fieldError(errors, 'formReminderTime')}</span>}
        </div>
        <div>
          <label htmlFor="reminder-display-name">{t('physio.settings_reminders_tab.name_on_the_message')}</label>
          <Input id="reminder-display-name" maxLength={255} autoComplete="name" value={name} onChange={(event) => setName(event.target.value)} />
        </div>
        <div>
          <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel="Saving…">{t('physio.settings_reminders_tab.save')}</Button>
        </div>
      </form>
    </SettingsSection>
  );
}
