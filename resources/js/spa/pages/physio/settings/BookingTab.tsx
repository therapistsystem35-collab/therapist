import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Checkbox } from '@/components/common/Checkbox';
import { Input } from '@/components/common/Input';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Button } from '@/components/common/Button';
import { ErrorState } from '@/components/common/ErrorState';
import { SettingsSection } from '@/components/common/SettingsSection';
import { api } from '../../../lib/api/client';
import { axiosMessage } from '../../../lib/api/errors';
import { queryKeys } from '../../../lib/api/queryKeys';
import { toast } from '../../../lib/toast/toast';
import { Field } from './fields';
import { WEEKDAYS, type BookingPayload } from './types';
import { DatePicker } from '@/components/common/DatePicker';
import { t, tChoice } from '@/lib/i18n/t';
import { Alert } from '@/components/common/Alert';
import { InlineLink } from '@/components/common/InlineLink';
import { Cluster } from '@/components/common/layout/layout';
import { Select } from '@/components/common/Select';
import { Text } from '@/components/common/Text';

type BlockForm = { kind: string; start_date: string; end_date: string; start_time: string; end_time: string; location_id: string; label: string };
type BlockPreview = {
  appointments: { date: string; time: string; patient: string }[];
  requests: { id: string; date: string; time: string; patient: string }[];
};

const BLANK_BLOCK: BlockForm = { kind: 'full_day', start_date: '', end_date: '', start_time: '', end_time: '', location_id: '', label: '' };
const WORKDAYS = new Set(['1', '2', '3', '4', '5']);
const STATUS_LINKS: Record<string, string> = {
  switched_off: '#booking-enabled',
  subscription_ended: '/physio-dashboard/subscription',
};

function blockStartKey(kind: string): string {
  if (kind === 'range') return 'physio.booking_block.block_first_day';
  if (kind === 'partial') return 'physio.booking_block.blocks_start_date';

  return 'physio.booking_block.block_date';
}

export function BookingPanel() {
  const booking = useQuery({
    queryKey: queryKeys.physio.settingsBooking,
    queryFn: async () => (await api.get<{ data: BookingPayload }>('/physio/settings/booking')).data.data,
  });
  const client = useQueryClient();
  const [form, setForm] = useState<BookingPayload | null>(null);
  const [blockOpen, setBlockOpen] = useState(false);
  const [resetOpen, setResetOpen] = useState(false);
  const [removingBlock, setRemovingBlock] = useState<BookingPayload['blocks'][number] | null>(null);
  const [copied, setCopied] = useState(false);
  const [blockForm, setBlockForm] = useState<BlockForm>(BLANK_BLOCK);
  const [blockPreview, setBlockPreview] = useState<BlockPreview | null>(null);
  const [formSource, setFormSource] = useState<BookingPayload | undefined>(undefined);
  if (booking.data !== formSource) {
    setFormSource(booking.data);
    if (booking.data) setForm(booking.data);
  }
  const save = useMutation({
    mutationFn: async () => api.put('/physio/settings/booking', { form: form?.form, locations: form?.locations, hours: form?.hours }),
    onSuccess: async () => {
      toast({ title: t('physio.settings_booking_tab.booking_settings_saved'), status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settingsBooking });
    },
    onError: (error) => toast({ title: axiosMessage(error) || t('physio.settings_booking_tab.could_not_save_booking_settings'), status: 'danger' }),
  });
  const reset = useMutation({
    mutationFn: async () => api.post<{ data: { url: string; display: string } }>('/physio/settings/booking/link/reset'),
    onSuccess: async (response) => {
      setResetOpen(false);
      setForm((current) => current ? { ...current, link: response.data.data } : current);
      toast({ title: t('physio.settings_booking_tab.booking_link_reset'), status: 'success' });
    },
  });
  const closeBlock = () => {
    setBlockOpen(false);
    setBlockPreview(null);
    setBlockForm(BLANK_BLOCK);
  };
  const addBlock = useMutation({
    mutationFn: async () => api.post('/physio/settings/booking/blocks', blockForm),
    onSuccess: async () => {
      closeBlock();
      toast({ title: t('physio.booking_block.block_added'), status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settingsBooking });
    },
    onError: (error) => toast({ title: axiosMessage(error) || t('physio.settings_booking_tab.could_not_add_time_off'), status: 'danger' }),
  });
  const previewBlock = useMutation({
    mutationFn: async () => (await api.post<{ data: BlockPreview }>('/physio/settings/booking/blocks/preview', blockForm)).data.data,
    onSuccess: (preview) => {
      if (preview.appointments.length === 0 && preview.requests.length === 0) {
        addBlock.mutate();
        return;
      }
      setBlockPreview(preview);
    },
    onError: (error) => toast({ title: axiosMessage(error) || t('physio.settings_booking_tab.could_not_add_time_off'), status: 'danger' }),
  });
  const rejectAll = useMutation({
    mutationFn: async () => (await api.post<{ rejected: number }>('/physio/settings/booking/blocks/reject-all', blockForm)).data,
    onSuccess: async (result) => {
      closeBlock();
      toast({ title: tChoice('physio.booking_block.block_added_rejected', result.rejected, { count: result.rejected }), status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settingsBooking });
      await client.invalidateQueries({ queryKey: queryKeys.physio.bookingRequests });
    },
    onError: () => toast({ title: t('physio.booking_block.nothing_saved'), body: t('physio.booking_block.nothing_saved_body'), status: 'danger' }),
  });
  const removeBlock = useMutation({
    mutationFn: async (id: string) => api.delete(`/physio/settings/booking/blocks/${id}`),
    onSuccess: async () => {
      setRemovingBlock(null);
      toast({ title: t('physio.settings_booking_tab.time_off_removed'), status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settingsBooking });
    },
    onError: (error) => toast({ title: axiosMessage(error) || t('physio.settings_booking_tab.could_not_remove_time_off'), status: 'danger' }),
  });

  if (!form) return booking.isError ? <ErrorState size="compact" onRetry={() => void booking.refetch()} retrying={booking.isFetching} /> : null;

  const dirty = JSON.stringify({ form: form.form, locations: form.locations, hours: form.hours })
    !== JSON.stringify({ form: booking.data?.form, locations: booking.data?.locations, hours: booking.data?.hours });
  const blockBusy = previewBlock.isPending || addBlock.isPending || rejectAll.isPending;
  const statusLink = form.page_status.state === 'live' ? form.link.url : STATUS_LINKS[form.page_status.state] ?? null;

  return (
    <SettingsSection title={t('physio.settings_booking_tab.online_appointments')}>
      <div className="flex flex-col gap-6">
      {dirty ? (
        <Alert tone="warning" title={t('physio.booking_block.page_label')}>
          {t('physio.booking_block.status_unsaved')} <InlineLink href="#booking-savebar">{t('physio.booking_block.status_unsaved_link')}</InlineLink>
        </Alert>
      ) : (
        <Alert tone={form.page_status.tone} title={t('physio.booking_block.page_label')}>
          {form.page_status.text}{' '}
          {form.page_status.link_label !== null && statusLink !== null ? <InlineLink href={statusLink}>{form.page_status.link_label}</InlineLink> : null}
        </Alert>
      )}
      <Text tone="muted">{form.page_status.month_line}</Text>
      <div className="flex items-center justify-between gap-4">
        <label id="booking-enabled-label" htmlFor="booking-enabled">{t('physio.settings_booking_tab.accept_bookings')}</label>
        <Checkbox id="booking-enabled" role="switch" checked={form.form.enabled} onCheckedChange={(checked) => setForm({ ...form, form: { ...form.form, enabled: checked } })} />
      </div>
      <div>
        <div>
          <span dir="ltr"><span>{form.link.display}</span></span>
          <div>
            <Button variant="secondary" type="button" onClick={() => { void navigator.clipboard.writeText(form.link.url); setCopied(true); window.setTimeout(() => setCopied(false), 2000); }}>{copied ? t('physio.settings_booking_tab.copied') : t('physio.settings_booking_tab.copy')}</Button>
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
            <Cluster>
              <Button variant="secondary" size="sm" type="button" onClick={() => copyToAllDays(location.id)}>{t('physio.booking_block.copy_all_days')}</Button>
              <Button variant="secondary" size="sm" type="button" onClick={() => applyWeekdayPreset(location.id)}>{t('physio.booking_block.weekday_preset')}</Button>
            </Cluster>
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
                  <Button variant="secondary" size="sm" type="button" onClick={() => updateHours(location.id, day, (form.hours[location.id]?.[day] ?? []).filter((_, row) => row !== index))}>{t('physio.settings_booking_tab.remove')}</Button>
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
              <span>{[[block.start_date, block.start_time].filter(Boolean).join(' '), [block.end_date, block.end_time].filter(Boolean).join(' ')].filter(Boolean).join(' – ')} {block.label}</span>
              <Button variant="secondary" type="button" disabled={removeBlock.isPending} onClick={() => setRemovingBlock(block)}>{t('physio.settings_booking_tab.remove')}</Button>
            </li>
          ))}
        </ul>
      </div>
      <div id="booking-savebar">
        <Button variant="primary" type="button" disabled={save.isPending} onClick={() => save.mutate()} busy={save.isPending} busyLabel={t('physio.settings_booking_tab.saving')}>{t('physio.settings_booking_tab.save_changes')}</Button>
      </div>
      <ConfirmModal title={t('physio.settings_booking_tab.reset_booking_link')} subtitle={t('physio.settings_booking_tab.the_current_link_will_stop_working')} variant="alert" dialogId="booking-reset" open={resetOpen} onClose={() => setResetOpen(false)}  onConfirm={() => reset.mutate()} confirmLabel={t('physio.settings_booking_tab.reset_link')} busy={reset.isPending} busyLabel={t('physio.settings_booking_tab.resetting')} confirmDisabled={reset.isPending} />
      <ConfirmModal
        title={t('physio.settings_booking_tab.remove_time_off')}
        dialogId="booking-block-remove"
        open={removingBlock !== null}
        locked={removeBlock.isPending}
        onClose={() => setRemovingBlock(null)}
        onConfirm={() => { if (removingBlock) removeBlock.mutate(removingBlock.id); }}
        confirmLabel={t('physio.settings_booking_tab.remove')}
        busy={removeBlock.isPending}
        busyLabel={t('physio.settings_booking_tab.removing')}
        variant="danger"
      >
        <p>{t('physio.settings_booking_tab.remove_time_off_body', { period: removingBlock ? [removingBlock.start_date, removingBlock.end_date].filter(Boolean).join(' – ') : '' })}</p>
      </ConfirmModal>
      <FormModal title={t('physio.settings_booking_tab.add_time_off')} subtitle={t('physio.booking_block.block_subtitle')} dialogId="booking-block" open={blockOpen} locked={blockBusy} onClose={() => { if (!blockBusy) closeBlock(); }}>
        <form onSubmit={(event) => {
          event.preventDefault();
          if (!event.currentTarget.reportValidity()) return;
          setBlockPreview(null);
          previewBlock.mutate();
        }}>
          <fieldset disabled={blockBusy}>
            <Field id="block-kind" label={t('physio.booking_block.block_type')}>
              <Select id="block-kind" value={blockForm.kind} onChange={(event) => setBlockForm({ ...blockForm, kind: event.target.value, end_date: '', start_time: '', end_time: '' })}>
                <option value="full_day">{t('physio.booking_block.kind_full_day')}</option>
                <option value="range">{t('physio.booking_block.kind_range')}</option>
                <option value="partial">{t('physio.booking_block.blocks_kind_timed')}</option>
              </Select>
            </Field>
            <Field id="block-location" label={t('physio.booking_block.block_where')}>
              <Select id="block-location" value={blockForm.location_id} onChange={(event) => setBlockForm({ ...blockForm, location_id: event.target.value })}>
                <option value="">{t('physio.booking_block.all_locations')}</option>
                {form.locations.map((location) => <option key={location.id} value={location.id}>{location.name}</option>)}
              </Select>
            </Field>
            <Field id="block-start" label={t(blockStartKey(blockForm.kind))} required>
              <DatePicker id="block-start" required value={blockForm.start_date} onChange={(value) => setBlockForm({ ...blockForm, start_date: value })} />
            </Field>
            {blockForm.kind === 'partial' ? (
              <Field id="block-from" label={t('physio.booking_block.block_from')} required>
                <Input id="block-from" type="time" required value={blockForm.start_time} onChange={(event) => setBlockForm({ ...blockForm, start_time: event.target.value })} />
              </Field>
            ) : null}
            {blockForm.kind !== 'full_day' ? (
              <Field id="block-end" label={t(blockForm.kind === 'range' ? 'physio.booking_block.block_last_day' : 'physio.booking_block.blocks_end_date')} hint={blockForm.kind === 'partial' ? t('physio.booking_block.blocks_end_date_hint') : undefined}>
                <DatePicker id="block-end" value={blockForm.end_date} onChange={(value) => setBlockForm({ ...blockForm, end_date: value })} />
              </Field>
            ) : null}
            {blockForm.kind === 'partial' ? (
              <Field id="block-until" label={t('physio.booking_block.block_until')} required>
                <Input id="block-until" type="time" required value={blockForm.end_time} onChange={(event) => setBlockForm({ ...blockForm, end_time: event.target.value })} />
              </Field>
            ) : null}
            <Field id="block-label" label={t('physio.booking_block.block_note')}>
              <Input id="block-label" maxLength={100} placeholder={t('physio.booking_block.block_note_placeholder')} value={blockForm.label} onChange={(event) => setBlockForm({ ...blockForm, label: event.target.value })} />
            </Field>
          </fieldset>
          {blockPreview !== null ? (
            <div className="flex flex-col gap-2">
              {blockPreview.appointments.length > 0 ? (
                <Alert tone="warning" title={t('physio.booking_block.preview_appointments')}>
                  {t('physio.booking_block.preview_appointments_hint')}
                  <ul>{blockPreview.appointments.map((row) => <li key={`${row.date}-${row.time}-${row.patient}`}>{t('physio.booking_block.preview_item', { patient: row.patient, date: row.date, time: row.time })}</li>)}</ul>
                </Alert>
              ) : null}
              {blockPreview.requests.length > 0 ? (
                <Alert tone="warning" title={t('physio.booking_block.preview_requests')}>
                  {t('physio.booking_block.preview_requests_hint')}
                  <ul>{blockPreview.requests.map((row) => <li key={row.id}>{t('physio.booking_block.preview_item', { patient: row.patient, date: row.date, time: row.time })}</li>)}</ul>
                </Alert>
              ) : null}
              <div className="flex flex-wrap items-center gap-2">
                <Button variant="secondary" type="button" disabled={blockBusy} onClick={() => setBlockPreview(null)}>{t('physio.booking_block.go_back')}</Button>
                {blockPreview.requests.length > 0 ? (
                  <Button variant="danger" type="button" disabled={blockBusy} busy={rejectAll.isPending} onClick={() => rejectAll.mutate()}>{t('physio.booking_block.reject_all')}</Button>
                ) : null}
                <Button variant="primary" type="button" disabled={blockBusy} busy={addBlock.isPending} onClick={() => addBlock.mutate()}>{t(blockPreview.requests.length > 0 ? 'physio.booking_block.keep_and_add' : 'physio.booking_block.add_anyway')}</Button>
              </div>
            </div>
          ) : (
            <div><Button variant="primary" type="submit" disabled={blockBusy} busy={blockBusy} busyLabel={t('physio.settings_booking_tab.saving')}>{t('physio.settings_booking_tab.add_time_off')}</Button></div>
          )}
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

  /** Gives every day the hours of Monday, or of the first open day when Monday is closed. Form only. */
  function copyToAllDays(locationId: string) {
    const source = WEEKDAYS.map(([day]) => form?.hours[locationId]?.[day] ?? []).find((ranges) => ranges.length > 0);
    if (!source) return;
    setForm((current) => current && ({ ...current, hours: { ...current.hours, [locationId]: Object.fromEntries(WEEKDAYS.map(([day]) => [day, source.map((range) => ({ ...range }))])) } }));
  }

  /** Monday to Friday 9:00 to 17:00, Saturday and Sunday closed. Form only. */
  function applyWeekdayPreset(locationId: string) {
    setForm((current) => current && ({
      ...current,
      hours: { ...current.hours, [locationId]: Object.fromEntries(WEEKDAYS.map(([day]) => [day, WORKDAYS.has(day) ? [{ start: '09:00', end: '17:00' }] : []])) },
    }));
  }

  function updateRange(locationId: string, day: string, index: number, edge: 'start' | 'end', value: string) {
    if (!form) return;
    const ranges = [...(form.hours[locationId]?.[day] ?? [])];
    ranges[index] = { ...ranges[index], [edge]: value };
    updateHours(locationId, day, ranges);
  }
}
