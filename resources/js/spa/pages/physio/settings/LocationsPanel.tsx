import { useState } from 'react';
import { Icon, MapPinIcon, Trash2Icon } from '@/components/common/icons';
import { RowActions } from '@/components/common/RowActions';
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
import {
  useDeleteLocation,
  useLocationPin,
  useSaveLocation,
  useSetDefaultLocation,
  type LocationFields,
  type SettingsLocation,
} from '../../../lib/api/physio/settings';
import { useFormModal } from '@/lib/hooks/useFormModal';
import type { PhoneCountryOption } from '../../../lib/phone';
import { Field } from './fields';
import { t } from '@/lib/i18n/t';

function toFields(location: SettingsLocation): LocationFields {
  return {
    name: location.name,
    address: location.address,
    phone: location.phone,
    maps_url: location.maps_url,
    latitude: location.latitude,
    longitude: location.longitude,
    is_default: location.is_default,
  };
}

export function LocationsPanel({ locations, reminders, countries }: { locations: SettingsLocation[]; reminders: boolean; countries: PhoneCountryOption[] }) {
  const [pendingDelete, setPendingDelete] = useState<SettingsLocation | null>(null);
  const form = useFormModal(useSaveLocation(), {
    empty: (): LocationFields => ({ name: '', address: '', phone: '', maps_url: '', latitude: '', longitude: '', is_default: locations.length === 0 }),
    variables: (fields, location: SettingsLocation | null) => ({ ...fields, id: location?.id ?? '' }),
  });
  const remove = useDeleteLocation();
  const makeDefault = useSetDefaultLocation();
  const pin = useLocationPin();
  const readPin = () => {
    if (!form.fields.maps_url) return;
    pin.mutate(form.fields.maps_url, {
      onSuccess: (found) => {
        if (found) form.set({ latitude: found.latitude, longitude: found.longitude });
      },
    });
  };

  return (
    <SettingsSection stacked title={t('physio.settings_locations_panel.clinic_locations')} description={reminders ? t('physio.settings_locations_panel.the_default_location_s_address_phone_and_map') : undefined}>
      <Stack gap="4">
        {locations.length === 0 ? (
          <EmptyState title={t('physio.settings_locations_panel.no_clinic_locations_yet')} icon={MapPinIcon} action={<Button variant="primary" type="button" onClick={() => form.openWith()}>{t('physio.settings_locations_panel.add_location')}</Button>} />
        ) : (
          <>
          <div className="flex w-full justify-end">
            <Button variant="primary" type="button" onClick={() => form.openWith()}>
              {t('physio.settings_locations_panel.add_location')}
            </Button>
          </div>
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
                headerActions={
                  <RowActions
                    label={location.name}
                    primary={{ label: t('physio.settings_locations_panel.edit'), onSelect: () => form.openWith(toFields(location), location) }}
                    items={[
                      ...(!location.is_default ? [{ label: t('physio.settings_locations_panel.set_default'), disabled: makeDefault.isPending, onSelect: () => makeDefault.mutate(location.id) }] : []),
                      { label: t('physio.settings_locations_panel.delete'), icon: <Icon icon={Trash2Icon} />, tone: 'danger' as const, onSelect: () => setPendingDelete(location) },
                    ]}
                  />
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
          </>
        )}
      <FormModal
        title={form.target ? t('physio.settings_locations_panel.edit_location') : t('physio.settings_locations_panel.add_location')}
        subtitle={t('physio.settings_locations_panel.used_for_clinic_appointments')}
        dialogId="location-form"
        submitLabel={t('physio.settings_locations_panel.save_location')}
        busyLabel={t('physio.settings_locations_panel.saving')}
        {...form.modal}
      >
        <Field id="location-name" label={t('physio.settings_locations_panel.location_name')} required error={form.errors.name}>
          <Input id="location-name" required minLength={2} maxLength={120} placeholder={t('physio.settings_locations_panel.name_placeholder')} value={form.fields.name} onChange={(event) => form.set({ name: event.target.value })} />
        </Field>
        <Field id="location-address" label={t('physio.settings_locations_panel.address')} error={form.errors.address}>
          <Input id="location-address" maxLength={500} placeholder={t('physio.settings_locations_panel.address_placeholder')} value={form.fields.address} onChange={(event) => form.set({ address: event.target.value })} />
        </Field>
        <Field id="location-phone" label={t('physio.settings_locations_panel.phone')} error={form.errors.phone}>
          <PhoneCountryInput id="location-phone" options={countries} value={form.fields.phone} error={form.errors.phone} onChange={(phone) => form.set({ phone })} />
        </Field>
        <Field id="location-maps" label={t('physio.settings_locations_panel.google_maps_link')} error={form.errors.maps_url}>
          <Input id="location-maps" type="url" maxLength={2048} placeholder={t('physio.settings_locations_panel.maps_url_placeholder')} value={form.fields.maps_url} onChange={(event) => form.set({ maps_url: event.target.value })} onBlur={readPin} />
        </Field>
        <Checkbox id="location-default" checked={form.fields.is_default} onCheckedChange={(checked) => form.set({ is_default: checked })} label={t('physio.settings_locations_panel.default_location')} />
      </FormModal>
      <ConfirmModal title={t('physio.settings_locations_panel.delete_location')} subtitle={t('physio.settings_locations_panel.this_only_works_when_the_location_is_safe')} variant="alert" dialogId="location-delete" open={pendingDelete !== null} onClose={() => { if (!remove.isPending) setPendingDelete(null); }}  onConfirm={() => pendingDelete && remove.mutate(pendingDelete.id, { onSuccess: () => setPendingDelete(null) })} confirmLabel={t('physio.settings_locations_panel.delete_location_2')} busy={remove.isPending} busyLabel={t('physio.settings_locations_panel.deleting')} confirmDisabled={remove.isPending}>
        <p>{t('physio.settings_locations_panel.delete_2')}<strong>{pendingDelete?.name}</strong>{t('physio.settings_locations_panel.existing_guard_rails_will_block_deletion_if')}</p>
      </ConfirmModal>
      </Stack>
    </SettingsSection>
  );
}
