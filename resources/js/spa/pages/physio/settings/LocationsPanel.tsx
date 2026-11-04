import { useState } from 'react';
import { MapPinIcon } from '@/components/common/icons';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Checkbox } from '@/components/common/Checkbox';
import { Input } from '@/components/common/Input';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Button } from '@/components/common/Button';
import { EmptyState } from '@/components/common/EmptyState';
import { SettingsSection } from '@/components/common/SettingsSection';
import { api } from '../../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../../lib/api/errors';
import { queryKeys } from '../../../lib/api/queryKeys';
import type { PhoneCountryOption } from '../../../lib/phone';
import { toast } from '../../../lib/toast/toast';
import { Field } from './fields';
import { fieldError, type Location } from './types';
import { t } from '@/lib/i18n/t';

export function LocationsPanel({ locations, reminders, countries }: { locations: Location[]; reminders: boolean; countries: PhoneCountryOption[] }) {
  const client = useQueryClient();
  const empty = { id: '', name: '', address: '', phone: '', maps_url: '', latitude: '', longitude: '', is_default: locations.length === 0 };
  const [draft, setDraft] = useState(empty);
  const [open, setOpen] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [pendingDelete, setPendingDelete] = useState<Location | null>(null);
  const save = useMutation({
    mutationFn: async () => {
      const body = { name: draft.name, address: draft.address, phone: draft.phone, maps_url: draft.maps_url, latitude: draft.latitude, longitude: draft.longitude, is_default: draft.is_default };
      return draft.id ? api.put(`/physio/settings/locations/${draft.id}`, body) : api.post('/physio/settings/locations', body);
    },
    onSuccess: async () => {
      setOpen(false);
      setErrors({});
      toast({ title: draft.id ? 'Location updated' : 'Location added', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => setErrors(axiosFieldErrors(error)),
  });
  const remove = useMutation({
    mutationFn: async (location: Location) => api.delete(`/physio/settings/locations/${location.id}`),
    onSuccess: async () => {
      setPendingDelete(null);
      toast({ title: 'Location deleted', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => toast({ title: axiosMessage(error) || 'Location delete failed', status: 'danger' }),
  });
  const makeDefault = useMutation({
    mutationFn: async (location: Location) => api.post(`/physio/settings/locations/${location.id}/default`),
    onSuccess: async () => {
      toast({ title: 'Default location updated', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
  });

  return (
    <SettingsSection title={t('physio.settings_locations_panel.clinic_locations')} description={reminders ? "The default location's address, phone and map link are included in patient reminders." : undefined}>
      <div className="flex flex-col gap-4">
        <div>
          <Button variant="primary" type="button" onClick={() => { setDraft(empty); setErrors({}); setOpen(true); }}>
            <span>{t('physio.settings_locations_panel.add_location')}</span>
          </Button>
        </div>
        {locations.length === 0 ? (
          <EmptyState title={t('physio.settings_locations_panel.no_clinic_locations_yet')} icon={MapPinIcon} actions={<Button variant="secondary" type="button" onClick={() => { setDraft(empty); setOpen(true); }}><span>{t('physio.settings_locations_panel.add_location')}</span></Button>} />
        ) : (
          <ul>
            {locations.map((location) => (
              <li key={location.id}>
                <div>
                  <div>
                    <h3>{location.name}</h3>
                    {location.is_default && <span>{t('physio.settings_locations_panel.default')}</span>}
                  </div>
                  <dl>
                    <div><dt>{t('physio.settings_locations_panel.address')}</dt><dd>{location.address || 'Not set'}</dd></div>
                    <div><dt>{t('physio.settings_locations_panel.phone')}</dt><dd>{location.phone || 'Not set'}</dd></div>
                    {location.map_url && <div><dt>{t('physio.settings_locations_panel.map')}</dt><dd><a href={location.map_url} target="_blank" rel="noopener noreferrer"><MapPinIcon aria-hidden="true" />{t('physio.settings_locations_panel.view_on_map')}</a></dd></div>}
                  </dl>
                </div>
                <div>
                  {!location.is_default && <Button variant="secondary" type="button" onClick={() => makeDefault.mutate(location)}><span>{t('physio.settings_locations_panel.set_default')}</span></Button>}
                  <Button variant="secondary" type="button" onClick={() => { setDraft(location); setErrors({}); setOpen(true); }}><span>{t('physio.settings_locations_panel.edit')}</span></Button>
                  <Button variant="danger" type="button" onClick={() => setPendingDelete(location)}><span>{t('physio.settings_locations_panel.delete')}</span></Button>
                </div>
              </li>
            ))}
          </ul>
        )}
      <FormModal title={draft.id ? 'Edit location' : 'Add location'} subtitle="Used for clinic appointments." dialogId="location-form" open={open} locked={save.isPending} onClose={() => { if (!save.isPending) setOpen(false); }}>
        <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) save.mutate(); }}>
          <Field id="location-name" label={t('physio.settings_locations_panel.location_name')} required error={fieldError(errors, 'name')}>
            <Input id="location-name" required minLength={2} maxLength={120} value={draft.name} onChange={(event) => setDraft({ ...draft, name: event.target.value })} />
          </Field>
          <Field id="location-address" label={t('physio.settings_locations_panel.address')} error={fieldError(errors, 'address')}>
            <Input id="location-address" maxLength={500} value={draft.address} onChange={(event) => setDraft({ ...draft, address: event.target.value })} />
          </Field>
          <Field id="location-phone" label={t('physio.settings_locations_panel.phone')} error={fieldError(errors, 'phone')}>
            <PhoneCountryInput id="location-phone" options={countries} value={draft.phone} error={fieldError(errors, 'phone')} onChange={(phone) => setDraft({ ...draft, phone })} />
          </Field>
          <Field id="location-maps" label={t('physio.settings_locations_panel.google_maps_link')} error={fieldError(errors, 'maps_url')}>
            <Input id="location-maps" type="url" maxLength={2048} value={draft.maps_url} onChange={(event) => setDraft({ ...draft, maps_url: event.target.value })} onBlur={async () => {
              if (!draft.maps_url) return;
              const response = await api.post<{ data: { pin: { latitude: string; longitude: string } | null } }>('/physio/settings/locations/pin', { maps_url: draft.maps_url });
              const pin = response.data.data.pin;
              if (pin) setDraft((current) => ({ ...current, latitude: pin.latitude, longitude: pin.longitude }));
            }} />
          </Field>
          <label><Checkbox checked={draft.is_default} onCheckedChange={(checked) => setDraft({ ...draft, is_default: checked })} />{t('physio.settings_locations_panel.default_location')}</label>
          <div>
            <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel="Saving…">{t('physio.settings_locations_panel.save_location')}</Button>
          </div>
        </form>
      </FormModal>
      <ConfirmModal title={t('physio.settings_locations_panel.delete_location')} subtitle="This only works when the location is safe to remove." variant="alert" dialogId="location-delete" open={pendingDelete !== null} onClose={() => { if (!remove.isPending) setPendingDelete(null); }}  onConfirm={() => pendingDelete && remove.mutate(pendingDelete)} confirmLabel="Delete location" busy={remove.isPending} busyLabel="Deleting…" confirmDisabled={remove.isPending}>
        <p>{t('physio.settings_locations_panel.delete_2')}<strong>{pendingDelete?.name}</strong>{t('physio.settings_locations_panel.existing_guard_rails_will_block_deletion_if')}</p>
      </ConfirmModal>
    </div>
    </SettingsSection>
  );
}
