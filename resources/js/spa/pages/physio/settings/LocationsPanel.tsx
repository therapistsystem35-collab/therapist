import { useState } from 'react';
import { Icon, MapPinIcon } from '@/components/common/icons';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Badge } from '@/components/common/Badge';
import { Card } from '@/components/common/Card';
import { Checkbox } from '@/components/common/Checkbox';
import { DescriptionList } from '@/components/common/DescriptionList';
import { Cluster, Stack } from '@/components/common/layout/layout';
import { Input } from '@/components/common/Input';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Button, ButtonAnchor } from '@/components/common/Button';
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
      toast({ title: draft.id ? t('physio.settings_locations_panel.location_updated') : t('physio.settings_locations_panel.location_added'), status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => setErrors(axiosFieldErrors(error)),
  });
  const remove = useMutation({
    mutationFn: async (location: Location) => api.delete(`/physio/settings/locations/${location.id}`),
    onSuccess: async () => {
      setPendingDelete(null);
      toast({ title: t('physio.settings_locations_panel.location_deleted'), status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => toast({ title: axiosMessage(error) || t('physio.settings_locations_panel.location_delete_failed'), status: 'danger' }),
  });
  const makeDefault = useMutation({
    mutationFn: async (location: Location) => api.post(`/physio/settings/locations/${location.id}/default`),
    onSuccess: async () => {
      toast({ title: t('physio.settings_locations_panel.default_location_updated'), status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
  });

  return (
    <SettingsSection title={t('physio.settings_locations_panel.clinic_locations')} description={reminders ? t('physio.settings_locations_panel.the_default_location_s_address_phone_and_map') : undefined}>
      <div className="flex flex-col gap-4">
        <Cluster>
          <Button variant="primary" type="button" onClick={() => { setDraft(empty); setErrors({}); setOpen(true); }}>
            {t('physio.settings_locations_panel.add_location')}
          </Button>
        </Cluster>
        {locations.length === 0 ? (
          <EmptyState title={t('physio.settings_locations_panel.no_clinic_locations_yet')} icon={MapPinIcon} actions={<Button variant="secondary" type="button" onClick={() => { setDraft(empty); setOpen(true); }}>{t('physio.settings_locations_panel.add_location')}</Button>} />
        ) : (
          <Stack gap="3">
            {locations.map((location) => (
              <Card
                key={location.id}
                title={
                  <Cluster>
                    {location.name}
                    {location.is_default && <Badge tone="success">{t('physio.settings_locations_panel.default')}</Badge>}
                  </Cluster>
                }
                actions={
                  <>
                    {!location.is_default && <Button variant="secondary" size="sm" type="button" disabled={makeDefault.isPending} onClick={() => makeDefault.mutate(location)}>{t('physio.settings_locations_panel.set_default')}</Button>}
                    <Button variant="secondary" size="sm" type="button" onClick={() => { setDraft(location); setErrors({}); setOpen(true); }}>{t('physio.settings_locations_panel.edit')}</Button>
                    <Button variant="danger" size="sm" type="button" onClick={() => setPendingDelete(location)}>{t('physio.settings_locations_panel.delete')}</Button>
                  </>
                }
              >
                <DescriptionList
                  columns={3}
                  items={[
                    { label: t('physio.settings_locations_panel.address'), value: location.address || 'Not set' },
                    { label: t('physio.settings_locations_panel.phone'), value: location.phone || 'Not set' },
                    ...(location.map_url
                      ? [{
                          label: t('physio.settings_locations_panel.map'),
                          value: (
                            <ButtonAnchor href={location.map_url} target="_blank" rel="noopener noreferrer" variant="ghost" size="sm" icon={<Icon icon={MapPinIcon} size="sm" />}>
                              {t('physio.settings_locations_panel.view_on_map')}
                            </ButtonAnchor>
                          ),
                        }]
                      : []),
                  ]}
                />
              </Card>
            ))}
          </Stack>
        )}
      <FormModal title={draft.id ? t('physio.settings_locations_panel.edit_location') : t('physio.settings_locations_panel.add_location')} subtitle={t('physio.settings_locations_panel.used_for_clinic_appointments')} dialogId="location-form" open={open} locked={save.isPending} onClose={() => { if (!save.isPending) setOpen(false); }}>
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
          <Checkbox id="location-default" checked={draft.is_default} onCheckedChange={(checked) => setDraft({ ...draft, is_default: checked })} label={t('physio.settings_locations_panel.default_location')} />
          <Cluster>
            <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel={t('physio.settings_locations_panel.saving')}>{t('physio.settings_locations_panel.save_location')}</Button>
          </Cluster>
        </form>
      </FormModal>
      <ConfirmModal title={t('physio.settings_locations_panel.delete_location')} subtitle={t('physio.settings_locations_panel.this_only_works_when_the_location_is_safe')} variant="alert" dialogId="location-delete" open={pendingDelete !== null} onClose={() => { if (!remove.isPending) setPendingDelete(null); }}  onConfirm={() => pendingDelete && remove.mutate(pendingDelete)} confirmLabel={t('physio.settings_locations_panel.delete_location_2')} busy={remove.isPending} busyLabel={t('physio.settings_locations_panel.deleting')} confirmDisabled={remove.isPending}>
        <p>{t('physio.settings_locations_panel.delete_2')}<strong>{pendingDelete?.name}</strong>{t('physio.settings_locations_panel.existing_guard_rails_will_block_deletion_if')}</p>
      </ConfirmModal>
    </div>
    </SettingsSection>
  );
}
