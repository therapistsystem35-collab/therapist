import { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Checkbox } from '@/components/common/Checkbox';
import { Input } from '@/components/common/Input';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Button } from '@/components/common/Button';
import { SettingsSection } from '@/components/common/SettingsSection';
import { api } from '../../../lib/api/client';
import { axiosMessage } from '../../../lib/api/errors';
import { queryKeys } from '../../../lib/api/queryKeys';
import { toast } from '../../../lib/toast/toast';
import { Field } from './fields';
import { WEEKDAYS, type BookingPayload } from './types';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';

export function BookingPanel() {
  const booking = useQuery({
    queryKey: queryKeys.physio.settingsBooking,
    queryFn: async () => (await api.get<{ data: BookingPayload }>('/physio/settings/booking')).data.data,
  });
  const client = useQueryClient();
  const [form, setForm] = useState<BookingPayload | null>(null);
  const [blockOpen, setBlockOpen] = useState(false);
  const [resetOpen, setResetOpen] = useState(false);
  const [copied, setCopied] = useState(false);
  useEffect(() => { if (booking.data) setForm(booking.data); }, [booking.data]);
  const save = useMutation({
    mutationFn: async () => api.put('/physio/settings/booking', { form: form?.form, locations: form?.locations, hours: form?.hours }),
    onSuccess: async () => {
      toast({ title: 'Booking settings saved', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settingsBooking });
    },
    onError: (error) => toast({ title: axiosMessage(error) || 'Could not save booking settings', status: 'danger' }),
  });
  const reset = useMutation({
    mutationFn: async () => api.post<{ data: { url: string; display: string } }>('/physio/settings/booking/link/reset'),
    onSuccess: async (response) => {
      setResetOpen(false);
      setForm((current) => current ? { ...current, link: response.data.data } : current);
      toast({ title: 'Booking link reset', status: 'success' });
    },
  });
  const addBlock = useMutation({
    mutationFn: async (body: { kind: string; start_date: string; end_date: string; label: string }) => api.post('/physio/settings/booking/blocks', body),
    onSuccess: async () => {
      setBlockOpen(false);
      toast({ title: 'Time off added', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settingsBooking });
    },
    onError: (error) => toast({ title: axiosMessage(error) || 'Could not add time off', status: 'danger' }),
  });
  const removeBlock = useMutation({
    mutationFn: async (id: string) => api.delete(`/physio/settings/booking/blocks/${id}`),
    onSuccess: async () => {
      toast({ title: 'Time off removed', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settingsBooking });
    },
  });

  if (!form) return null;

  return (
    <SettingsSection title={t('physio.settings_booking_tab.online_appointments')}>
      <div className="flex flex-col gap-6">
      <div className="flex items-center justify-between gap-4">
        <label id="booking-enabled-label" htmlFor="booking-enabled">{t('physio.settings_booking_tab.accept_bookings')}</label>
        <Checkbox id="booking-enabled" role="switch" checked={form.form.enabled} onCheckedChange={(checked) => setForm({ ...form, form: { ...form.form, enabled: checked } })} />
      </div>
      <div>
        <div>
          <span dir="ltr"><span>{form.link.display}</span></span>
          <div>
            <Button variant="secondary" type="button" onClick={() => { void navigator.clipboard.writeText(form.link.url); setCopied(true); window.setTimeout(() => setCopied(false), 2000); }}>{copied ? 'Copied' : 'Copy'}</Button>
            <a href={form.link.url} target="_blank" rel="noopener noreferrer">{t('physio.settings_booking_tab.open')}</a>
            <Button variant="secondary" type="button" onClick={() => setResetOpen(true)}>{t('physio.settings_booking_tab.reset_link')}</Button>
            <a href="/api/physio/settings/booking/qr?format=png">{t('physio.settings_booking_tab.png')}</a>
          </div>
        </div>
      </div>
      <div>
        {([
          ['new_duration_min', 'New patient (minutes)'],
          ['returning_duration_min', 'Returning patient (minutes)'],
          ['buffer_min', 'Buffer (minutes)'],
          ['min_notice_hours', 'Minimum notice (hours)'],
          ['horizon_days', 'Booking window (days)'],
          ['cancel_cutoff_hours', 'Cancel cutoff (hours)'],
          ['max_upcoming_per_phone', 'Upcoming bookings per patient'],
        ] as const).map(([key, label]) => (
          <label key={key}>
            <span>{label}</span>
            <Input type="number" required value={form.form[key]} onChange={(event) => setForm({ ...form, form: { ...form.form, [key]: Number(event.target.value) } })} />
          </label>
        ))}
        <label><Checkbox checked={form.form.notify_email} onCheckedChange={(checked) => setForm({ ...form, form: { ...form.form, notify_email: checked } })} />{t('physio.settings_booking_tab.email_me_when_a_patient_books')}</label>
      </div>
      {form.locations.map((location) => (
        <section key={location.id}>
          <header>
            <h3>{location.name}</h3>
            <label><Checkbox checked={location.offered} onCheckedChange={(checked) => setForm({ ...form, locations: form.locations.map((row) => row.id === location.id ? { ...row, offered: checked } : row) })} />{t('physio.settings_booking_tab.offered')}</label>
          </header>
          <label>
            <span>{t('physio.settings_booking_tab.capacity')}</span>
            <Input type="number" min={1} value={location.capacity} onChange={(event) => setForm({ ...form, locations: form.locations.map((row) => row.id === location.id ? { ...row, capacity: Number(event.target.value) } : row) })} />
          </label>
          {WEEKDAYS.map(([day, label]) => (
            <div key={day}>
              <span>{label}</span>
              {(form.hours[location.id]?.[day] ?? []).map((range, index) => (
                <span key={`${day}-${index}`}>
                  <Input type="time" value={range.start} onChange={(event) => updateRange(location.id, day, index, 'start', event.target.value)} />
                  <Input type="time" value={range.end} onChange={(event) => updateRange(location.id, day, index, 'end', event.target.value)} />
                </span>
              ))}
              <Button variant="secondary" type="button" onClick={() => updateHours(location.id, day, [...(form.hours[location.id]?.[day] ?? []), { start: '09:00', end: '17:00' }])}>{t('physio.settings_booking_tab.add_hours')}</Button>
            </div>
          ))}
        </section>
      ))}
      <div>
        <Button variant="secondary" type="button" onClick={() => setBlockOpen(true)}><span>{t('physio.settings_booking_tab.add_time_off')}</span></Button>
        <ul>
          {form.blocks.map((block) => (
            <li key={block.id}>
              <span>{[block.start_date, block.end_date].filter(Boolean).join(' – ')} {block.label}</span>
              <Button variant="secondary" type="button" onClick={() => removeBlock.mutate(block.id)}>{t('physio.settings_booking_tab.remove')}</Button>
            </li>
          ))}
        </ul>
      </div>
      <div id="booking-savebar">
        <Button variant="primary" type="button" disabled={save.isPending} onClick={() => save.mutate()} busy={save.isPending} busyLabel="Saving…">{t('physio.settings_booking_tab.save_changes')}</Button>
      </div>
      <ConfirmModal title={t('physio.settings_booking_tab.reset_booking_link')} subtitle="The current link will stop working." variant="alert" dialogId="booking-reset" open={resetOpen} onClose={() => setResetOpen(false)}  onConfirm={() => reset.mutate()} confirmLabel="Reset link" busy={reset.isPending} busyLabel="Resetting…" confirmDisabled={reset.isPending} />
      <FormModal title={t('physio.settings_booking_tab.add_time_off')} dialogId="booking-block" open={blockOpen} locked={addBlock.isPending} onClose={() => { if (!addBlock.isPending) setBlockOpen(false); }}>
        <form onSubmit={(event) => {
          event.preventDefault();
          if (!event.currentTarget.reportValidity()) return;
          const data = new FormData(event.currentTarget);
          addBlock.mutate({ kind: 'full_day', start_date: String(data.get('start_date') ?? ''), end_date: String(data.get('end_date') ?? ''), label: String(data.get('label') ?? '') });
        }}>
          <Field id="block-start" label={t('physio.settings_booking_tab.start_date')} required><DatePicker id="block-start" name="start_date" required /></Field>
          <Field id="block-end" label={t('physio.settings_booking_tab.end_date')}><DatePicker id="block-end" name="end_date" /></Field>
          <Field id="block-label" label={t('physio.settings_booking_tab.label')}><Input id="block-label" name="label" maxLength={120} /></Field>
          <div><Button variant="primary" type="submit" disabled={addBlock.isPending} busy={addBlock.isPending} busyLabel="Saving…">{t('physio.settings_booking_tab.add_time_off')}</Button></div>
        </form>
      </FormModal>
    </div>
    </SettingsSection>
  );

  function updateHours(locationId: string, day: string, ranges: { start: string; end: string }[]) {
    setForm((current) => {
      if (!current) return current;
      return { ...current, hours: { ...current.hours, [locationId]: { ...current.hours[locationId], [day]: ranges } } };
    });
  }

  function updateRange(locationId: string, day: string, index: number, edge: 'start' | 'end', value: string) {
    if (!form) return;
    const ranges = [...(form.hours[locationId]?.[day] ?? [])];
    ranges[index] = { ...ranges[index], [edge]: value };
    updateHours(locationId, day, ranges);
  }
}
