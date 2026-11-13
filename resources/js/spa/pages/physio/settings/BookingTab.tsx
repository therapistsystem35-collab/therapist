import { useState } from 'react';
import { Checkbox } from '@/components/common/Checkbox';
import { FormSection } from '@/components/common/FormSection';
import { Input } from '@/components/common/Input';
import { List, ListRow } from '@/components/common/List';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Button, ButtonAnchor } from '@/components/common/Button';
import { ErrorState } from '@/components/common/ErrorState';
import { SettingsSection } from '@/components/common/SettingsSection';
import { StickySaveBar } from '@/components/common/StickySaveBar';
import { Switch } from '@/components/common/Switch';
import {
  BOOKING_QR_PNG_URL,
  useAddBlockAndRejectRequests,
  useAddBookingBlock,
  useBookingSettings,
  usePreviewBookingBlock,
  useRemoveBookingBlock,
  useResetBookingLink,
  useSaveBookingSettings,
  type BookingBlock,
  type BookingBlockFields,
  type BookingBlockPreview,
  type BookingSettingsPayload,
} from '../../../lib/api/physio/settings';
import { Field } from './fields';
import { WEEKDAYS } from './types';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { Alert } from '@/components/common/Alert';
import { InlineLink } from '@/components/common/InlineLink';
import { Cluster, Stack } from '@/components/common/layout/layout';
import { Select } from '@/components/common/Select';
import { Text } from '@/components/common/Text';

const BLANK_BLOCK: BookingBlockFields = { kind: 'full_day', start_date: '', end_date: '', start_time: '', end_time: '', location_id: '', label: '' };
const WORKDAYS = new Set(['1', '2', '3', '4', '5']);
const STATUS_LINKS: Record<string, string> = {
  switched_off: '#booking-enabled',
  subscription_ended: '/physio-dashboard/subscription',
};

type RuleKey = 'new_duration_min' | 'returning_duration_min' | 'buffer_min' | 'min_notice_hours' | 'horizon_days' | 'cancel_cutoff_hours' | 'max_upcoming_per_phone';

const RULES: Array<[RuleKey, string]> = [
  ['new_duration_min', 'physio.settings_booking_tab.new_patient_minutes'],
  ['returning_duration_min', 'physio.settings_booking_tab.returning_patient_minutes'],
  ['buffer_min', 'physio.settings_booking_tab.buffer_minutes'],
  ['min_notice_hours', 'physio.settings_booking_tab.minimum_notice_hours'],
  ['horizon_days', 'physio.settings_booking_tab.booking_window_days'],
  ['cancel_cutoff_hours', 'physio.settings_booking_tab.cancel_cutoff_hours'],
  ['max_upcoming_per_phone', 'physio.settings_booking_tab.upcoming_per_patient'],
];

function blockStartKey(kind: string): string {
  if (kind === 'range') return 'physio.booking_block.block_first_day';
  if (kind === 'partial') return 'physio.booking_block.blocks_start_date';

  return 'physio.booking_block.block_date';
}

function blockPeriod(block: BookingBlock): string {
  return [[block.start_date, block.start_time].filter(Boolean).join(' '), [block.end_date, block.end_time].filter(Boolean).join(' ')].filter(Boolean).join(' – ');
}

export function BookingPanel() {
  const booking = useBookingSettings();
  const [form, setForm] = useState<BookingSettingsPayload | null>(null);
  const [resetOpen, setResetOpen] = useState(false);
  const [removingBlock, setRemovingBlock] = useState<BookingBlock | null>(null);
  const [copied, setCopied] = useState(false);
  const [blockPreview, setBlockPreview] = useState<BookingBlockPreview | null>(null);
  const [formSource, setFormSource] = useState<BookingSettingsPayload | undefined>(undefined);
  if (booking.data !== formSource) {
    setFormSource(booking.data);
    if (booking.data) setForm(booking.data);
  }
  const save = useSaveBookingSettings();
  const reset = useResetBookingLink();
  const block = useFormModal(useAddBookingBlock(), { empty: () => BLANK_BLOCK, variables: (fields) => fields });
  const blockForm = block.fields;
  const setBlockForm = block.set;
  const previewBlock = usePreviewBookingBlock();
  const rejectAll = useAddBlockAndRejectRequests();
  const removeBlock = useRemoveBookingBlock();
  const openBlock = () => {
    setBlockPreview(null);
    block.openWith();
  };
  const saveBlock = () => block.submit();
  const checkBlock = () => previewBlock.mutate(blockForm, {
    onSuccess: (preview) => {
      if (preview.appointments.length === 0 && preview.requests.length === 0) {
        saveBlock();
        return;
      }
      setBlockPreview(preview);
    },
  });

  if (!form) return booking.isError ? <ErrorState size="compact" onRetry={() => void booking.refetch()} retrying={booking.isFetching} /> : null;

  const dirty = JSON.stringify({ form: form.form, locations: form.locations, hours: form.hours })
    !== JSON.stringify({ form: booking.data?.form, locations: booking.data?.locations, hours: booking.data?.hours });
  const blockBusy = previewBlock.isPending || block.pending || rejectAll.isPending;
  const statusLink = form.page_status.state === 'live' ? form.link.url : STATUS_LINKS[form.page_status.state] ?? null;

  return (
    <SettingsSection stacked title={t('physio.settings_booking_tab.online_appointments')}>
      <Stack gap="6">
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

        <FormSection title={t('physio.booking_block.page_label')}>
          <Switch id="booking-enabled" label={t('physio.settings_booking_tab.accept_bookings')} checked={form.form.enabled} onChange={(checked) => setForm({ ...form, form: { ...form.form, enabled: checked } })} />
          <Text weight="medium" dir="ltr">{form.link.display}</Text>
          <Cluster>
            <Button variant="secondary" type="button" onClick={() => { void navigator.clipboard.writeText(form.link.url); setCopied(true); window.setTimeout(() => setCopied(false), 2000); }}>{copied ? t('physio.settings_booking_tab.copied') : t('physio.settings_booking_tab.copy')}</Button>
            <ButtonAnchor href={form.link.url} target="_blank" rel="noopener noreferrer" variant="secondary">{t('physio.settings_booking_tab.open')}</ButtonAnchor>
            <ButtonAnchor href={BOOKING_QR_PNG_URL} variant="ghost">{t('physio.settings_booking_tab.png')}</ButtonAnchor>
            <Button variant="ghost" type="button" onClick={() => setResetOpen(true)}>{t('physio.settings_booking_tab.reset_link')}</Button>
          </Cluster>
        </FormSection>

        <FormSection title={t('physio.settings_booking_tab.booking_rules')} columns={2}>
          {RULES.map(([key, label]) => (
            <Field key={key} id={`booking-${key}`} label={t(label)} required>
              <Input id={`booking-${key}`} type="number" required value={form.form[key]} onChange={(event) => setForm({ ...form, form: { ...form.form, [key]: Number(event.target.value) } })} />
            </Field>
          ))}
          <Checkbox id="booking-notify-email" checked={form.form.notify_email} label={t('physio.settings_booking_tab.email_me_when_a_patient_books')} onCheckedChange={(checked) => setForm({ ...form, form: { ...form.form, notify_email: checked } })} />
        </FormSection>

        {form.locations.map((location) => (
          <FormSection key={location.id} title={location.name}>
            <Cluster>
              <Checkbox id={`booking-offered-${location.id}`} checked={location.offered} label={t('physio.settings_booking_tab.offered')} onCheckedChange={(checked) => setForm({ ...form, locations: form.locations.map((row) => row.id === location.id ? { ...row, offered: checked } : row) })} />
              <Button variant="secondary" size="sm" type="button" onClick={() => copyToAllDays(location.id)}>{t('physio.booking_block.copy_all_days')}</Button>
              <Button variant="secondary" size="sm" type="button" onClick={() => applyWeekdayPreset(location.id)}>{t('physio.booking_block.weekday_preset')}</Button>
            </Cluster>
            <Field id={`booking-capacity-${location.id}`} label={t('physio.settings_booking_tab.capacity')}>
              <Input id={`booking-capacity-${location.id}`} type="number" min={1} value={location.capacity} onChange={(event) => setForm({ ...form, locations: form.locations.map((row) => row.id === location.id ? { ...row, capacity: Number(event.target.value) } : row) })} />
            </Field>
            <ul className="flex flex-col gap-3">
              {WEEKDAYS.map(([day, label]) => (
                <li key={day} className="grid gap-2 items-center md:grid-cols-[8rem_minmax(0,1fr)]">
                  <Text weight="medium">{label}</Text>
                  <Cluster>
                    {(form.hours[location.id]?.[day] ?? []).map((range, index) => (
                      <Cluster key={`${day}-${index}`}>
                        <Input type="time" aria-label={t('physio.settings_booking_tab.day_from', { day: label })} value={range.start} onChange={(event) => updateRange(location.id, day, index, 'start', event.target.value)} />
                        <Input type="time" aria-label={t('physio.settings_booking_tab.day_until', { day: label })} value={range.end} onChange={(event) => updateRange(location.id, day, index, 'end', event.target.value)} />
                        <Button variant="ghost" size="sm" type="button" aria-label={t('physio.settings_booking_tab.remove_day_hours', { day: label })} onClick={() => updateHours(location.id, day, (form.hours[location.id]?.[day] ?? []).filter((_, row) => row !== index))}>{t('physio.settings_booking_tab.remove')}</Button>
                      </Cluster>
                    ))}
                    <Button variant="secondary" size="sm" type="button" onClick={() => updateHours(location.id, day, [...(form.hours[location.id]?.[day] ?? []), { start: '09:00', end: '17:00' }])}>{t('physio.settings_booking_tab.add_hours')}</Button>
                  </Cluster>
                </li>
              ))}
            </ul>
          </FormSection>
        ))}

        <FormSection title={t('physio.settings_booking_tab.time_off')}>
          {form.blocks.length === 0 ? (
            <Text tone="muted">{t('physio.settings_booking_tab.no_time_off')}</Text>
          ) : (
            <List label={t('physio.settings_booking_tab.time_off')}>
              {form.blocks.map((row) => (
                <ListRow
                  key={row.id}
                  title={blockPeriod(row)}
                  meta={row.label}
                  actions={<Button variant="ghost" size="sm" type="button" disabled={removeBlock.isPending} onClick={() => setRemovingBlock(row)}>{t('physio.settings_booking_tab.remove')}</Button>}
                />
              ))}
            </List>
          )}
          <div className="flex w-full justify-end">
            <Button variant="secondary" type="button" onClick={openBlock}>{t('physio.settings_booking_tab.add_time_off')}</Button>
          </div>
        </FormSection>

        <StickySaveBar
          id="booking-savebar"
          dirty={dirty ? true : undefined}
          busy={save.isPending}
          busyLabel={t('physio.settings_booking_tab.saving')}
          saveLabel={t('physio.settings_booking_tab.save_changes')}
          onSave={() => save.mutate({ form: form.form, locations: form.locations, hours: form.hours })}
        />
      </Stack>
      <ConfirmModal title={t('physio.settings_booking_tab.reset_booking_link')} subtitle={t('physio.settings_booking_tab.the_current_link_will_stop_working')} variant="alert" dialogId="booking-reset" open={resetOpen} onClose={() => setResetOpen(false)}  onConfirm={() => reset.mutate(undefined, {
        onSuccess: (link) => {
          setResetOpen(false);
          setForm((current) => current ? { ...current, link } : current);
        },
      })} confirmLabel={t('physio.settings_booking_tab.reset_link')} busy={reset.isPending} busyLabel={t('physio.settings_booking_tab.resetting')} confirmDisabled={reset.isPending} />
      <ConfirmModal
        title={t('physio.settings_booking_tab.remove_time_off')}
        dialogId="booking-block-remove"
        open={removingBlock !== null}
        locked={removeBlock.isPending}
        onClose={() => setRemovingBlock(null)}
        onConfirm={() => { if (removingBlock) removeBlock.mutate(removingBlock.id, { onSuccess: () => setRemovingBlock(null) }); }}
        confirmLabel={t('physio.settings_booking_tab.remove')}
        busy={removeBlock.isPending}
        busyLabel={t('physio.settings_booking_tab.removing')}
        variant="danger"
      >
        <p>{t('physio.settings_booking_tab.remove_time_off_body', { period: removingBlock ? [removingBlock.start_date, removingBlock.end_date].filter(Boolean).join(' – ') : '' })}</p>
      </ConfirmModal>
      <FormModal title={t('physio.settings_booking_tab.add_time_off')} subtitle={t('physio.booking_block.block_subtitle')} dialogId="booking-block" {...block.modal} locked={blockBusy}>
        <form onSubmit={(event) => {
          event.preventDefault();
          if (!event.currentTarget.reportValidity()) return;
          setBlockPreview(null);
          checkBlock();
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
            <Stack gap="2">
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
              <Cluster>
                <Button variant="secondary" type="button" disabled={blockBusy} onClick={() => setBlockPreview(null)}>{t('physio.booking_block.go_back')}</Button>
                {blockPreview.requests.length > 0 ? (
                  <Button variant="danger" type="button" disabled={blockBusy} busy={rejectAll.isPending} onClick={() => rejectAll.mutate(blockForm, { onSuccess: block.close })}>{t('physio.booking_block.reject_all')}</Button>
                ) : null}
                <Button variant="primary" type="button" disabled={blockBusy} busy={block.pending} onClick={saveBlock}>{t(blockPreview.requests.length > 0 ? 'physio.booking_block.keep_and_add' : 'physio.booking_block.add_anyway')}</Button>
              </Cluster>
            </Stack>
          ) : (
            <Cluster><Button variant="primary" type="submit" disabled={blockBusy} busy={blockBusy} busyLabel={t('physio.settings_booking_tab.saving')}>{t('physio.settings_booking_tab.add_time_off')}</Button></Cluster>
          )}
        </form>
      </FormModal>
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
