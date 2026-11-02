import { useState } from 'react';
import { useMutation } from '@tanstack/react-query';
import { Input } from '../../../components/form/Input';
import { Button } from '../../../components/ui/Button';
import { SettingsSection } from '../../../components/ui/SettingsSection';
import { api } from '../../../lib/api/client';
import { axiosFieldErrors } from '../../../lib/api/errors';
import { toast } from '../../../lib/toast/toast';
import { fieldError, type SettingsPayload } from './types';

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
    <section aria-labelledby="reminder-settings-heading">
      <header><h2 id="reminder-settings-heading">WhatsApp reminders</h2></header>
      <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) save.mutate(); }}>
        <div>
          <span id="reminder-timing-heading">When to send</span>
          <div role="radiogroup" aria-labelledby="reminder-timing-heading">
            <Button variant="secondary" type="button" role="radio" aria-checked={mode === 'relative'} onClick={() => setMode('relative')}>24 hours before</Button>
            <Button variant="secondary" type="button" role="radio" aria-checked={mode === 'fixed_time'} onClick={() => setMode('fixed_time')}>Fixed daily time</Button>
          </div>
          {mode === 'fixed_time' && (
            <label htmlFor="reminder-time">
              <span>Daily send time</span>
              <Input id="reminder-time" type="time" required value={time} onChange={(event) => setTime(event.target.value)} aria-describedby="reminder-time-zone-hint" />
            </label>
          )}
          <span id="reminder-time-zone-hint">In your practice time zone: {reminders.timezone_label}</span>
          {fieldError(errors, 'formReminderTime') && <span role="alert">{fieldError(errors, 'formReminderTime')}</span>}
        </div>
        <div>
          <label htmlFor="reminder-display-name">Name on the message</label>
          <Input id="reminder-display-name" maxLength={255} autoComplete="name" value={name} onChange={(event) => setName(event.target.value)} />
        </div>
        <div>
          <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel="Saving…">Save</Button>
        </div>
      </form>
    </section>
  
  );
}
