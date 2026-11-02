import { useState } from 'react';
import { MapPinIcon } from '@heroicons/react/24/outline';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Checkbox } from '../../../components/form/Checkbox';
import { Input } from '../../../components/form/Input';
import { PhoneCountryInput } from '../../../components/form/PhoneCountryInput';
import { ConfirmModal } from '../../../components/modal/ConfirmModal';
import { FormModal } from '../../../components/modal/FormModal';
import { Button } from '../../../components/ui/Button';
import { EmptyState } from '../../../components/ui/EmptyState';
import { SettingsSection } from '../../../components/ui/SettingsSection';
import { api } from '../../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../../lib/api/errors';
import { queryKeys } from '../../../lib/api/queryKeys';
import type { PhoneCountryOption } from '../../../lib/phone';
import { toast } from '../../../lib/toast/toast';
import { Field } from './fields';
import { fieldError, type Location } from './types';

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
    <SettingsSection title="Clinic locations" description={reminders ? "The default location's address, phone and map link are included in patient reminders." : undefined}>
      <div className="flex flex-col gap-4">
        <div>
          <Button variant="primary" type="button" onClick={() => { setDraft(empty); setErrors({}); setOpen(true); }}>
            <span>Add location</span>
          </Button>
        </div>
        {locations.length === 0 ? (
          <EmptyState title="No clinic locations yet" icon={MapPinIcon} actions={<Button variant="secondary" type="button" onClick={() => { setDraft(empty); setOpen(true); }}><span>Add location</span></Button>} />
        ) : (
          <ul>
            {locations.map((location) => (
              <li key={location.id}>
                <div>
                  <div>
                    <h3>{location.name}</h3>
                    {location.is_default && <span>Default</span>}
                  </div>
                  <dl>
                    <div><dt>Address</dt><dd>{location.address || 'Not set'}</dd></div>
                    <div><dt>Phone</dt><dd>{location.phone || 'Not set'}</dd></div>
                    {location.map_url && <div><dt>Map</dt><dd><a href={location.map_url} target="_blank" rel="noopener noreferrer"><MapPinIcon aria-hidden="true" />View on map</a></dd></div>}
                  </dl>
                </div>
                <div>
                  {!location.is_default && <Button variant="secondary" type="button" onClick={() => makeDefault.mutate(location)}><span>Set default</span></Button>}
                  <Button variant="secondary" type="button" onClick={() => { setDraft(location); setErrors({}); setOpen(true); }}><span>Edit</span></Button>
                  <Button variant="danger" type="button" onClick={() => setPendingDelete(location)}><span>Delete</span></Button>
                </div>
              </li>
            ))}
          </ul>
        )}
      <FormModal title={draft.id ? 'Edit location' : 'Add location'} subtitle="Used for clinic appointments." dialogId="physio-location-form" open={open} locked={save.isPending} onClose={() => { if (!save.isPending) setOpen(false); }}>
        <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) save.mutate(); }}>
          <Field id="location-name" label="Location name" required error={fieldError(errors, 'name')}>
            <Input id="location-name" required minLength={2} maxLength={120} value={draft.name} onChange={(event) => setDraft({ ...draft, name: event.target.value })} />
          </Field>
          <Field id="location-address" label="Address" error={fieldError(errors, 'address')}>
            <Input id="location-address" maxLength={500} value={draft.address} onChange={(event) => setDraft({ ...draft, address: event.target.value })} />
          </Field>
          <Field id="location-phone" label="Phone" error={fieldError(errors, 'phone')}>
            <PhoneCountryInput id="location-phone" options={countries} value={draft.phone} error={fieldError(errors, 'phone')} onChange={(phone) => setDraft({ ...draft, phone })} />
          </Field>
          <Field id="location-maps" label="Google Maps link" error={fieldError(errors, 'maps_url')}>
            <Input id="location-maps" type="url" maxLength={2048} value={draft.maps_url} onChange={(event) => setDraft({ ...draft, maps_url: event.target.value })} onBlur={async () => {
              if (!draft.maps_url) return;
              const response = await api.post<{ data: { pin: { latitude: string; longitude: string } | null } }>('/physio/settings/locations/pin', { maps_url: draft.maps_url });
              const pin = response.data.data.pin;
              if (pin) setDraft((current) => ({ ...current, latitude: pin.latitude, longitude: pin.longitude }));
            }} />
          </Field>
          <label><Checkbox checked={draft.is_default} onChange={(event) => setDraft({ ...draft, is_default: event.target.checked })} /> Default location</label>
          <div>
            <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel="Saving…">Save location</Button>
          </div>
        </form>
      </FormModal>
      <ConfirmModal title="Delete location?" subtitle="This only works when the location is safe to remove." variant="alert" dialogId="physio-location-delete" open={pendingDelete !== null} onClose={() => { if (!remove.isPending) setPendingDelete(null); }}  onConfirm={() => pendingDelete && remove.mutate(pendingDelete)} confirmLabel="Delete location" busy={remove.isPending} busyLabel="Deleting…" confirmDisabled={remove.isPending}>
        <p>Delete <strong>{pendingDelete?.name}</strong>? Existing guard rails will block deletion if it is the last, default, or has future appointments.</p>
      </ConfirmModal>
    </div>
    </SettingsSection>
  );
}
