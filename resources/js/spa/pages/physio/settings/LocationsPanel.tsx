import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { EmptyState } from '@/components/common/EmptyState';
import { InfoTip } from '@/components/common/InfoTip';
import { MapPinIcon } from '@/components/common/icons';
import { LocationCard, LocationList } from '@/components/common/location/LocationCard';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { SettingsCard } from '@/components/common/SettingsCard';
import { SoftButton } from '@/components/common/SoftButton';
import {
  useDeleteLocation,
  useSaveLocation,
  useSetDefaultLocation,
  type LocationFields,
  type SettingsLocation,
} from '../../../lib/api/physio/settings';
import { useFormModal } from '@/lib/hooks/useFormModal';
import type { PhoneCountryOption } from '../../../lib/phone';
import { LocationFormModal } from './LocationFormModal';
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

const text = (key: string) => t(`physio.settings_locations_panel.${key}`);

/** Clinic locations: one card each, the default first, with Set default, Edit and Delete in view. */
export function LocationsPanel({ locations, reminders, countries }: { locations: SettingsLocation[]; reminders: boolean; countries: PhoneCountryOption[] }) {
  const [pendingDelete, setPendingDelete] = useState<SettingsLocation | null>(null);
  const form = useFormModal(useSaveLocation(reminders), {
    empty: (): LocationFields => ({ name: '', address: '', phone: '', maps_url: '', latitude: '', longitude: '', is_default: locations.length === 0 }),
    variables: (fields, location: SettingsLocation | null) => ({ ...fields, id: location?.id ?? '' }),
  });
  const remove = useDeleteLocation();
  const makeDefault = useSetDefaultLocation(reminders);
  const ordered = [...locations].sort((a, b) => Number(b.is_default) - Number(a.is_default));
  const labels = { address: text('address'), phone: text('phone'), map: text('map'), viewOnMap: text('view_on_map'), notSet: text('not_set') };
  const add = (
    <Button variant="primary" type="button" touch onClick={() => form.openWith()}>
      {text('add_location')}
    </Button>
  );

  return (
    <SettingsCard
      layout="stacked"
      title={text('clinic_locations')}
      tip={reminders ? <InfoTip label={text('where_this_appears')} appearance="card">{text('the_default_location_s_address_phone_and_map')}</InfoTip> : undefined}
      headerActions={ordered.length > 0 ? add : undefined}
    >
      {ordered.length === 0 ? (
        <EmptyState title={text('no_clinic_locations_yet')} icon={MapPinIcon} action={add} />
      ) : (
        <LocationList>
          {ordered.map((location) => (
            <LocationCard
              key={location.id}
              name={location.name}
              defaultLabel={location.is_default ? text('default') : undefined}
              address={location.address}
              phone={location.phone}
              mapUrl={location.map_url}
              labels={labels}
              actions={(
                <>
                  {!location.is_default && (
                    <SoftButton tone="info" disabled={makeDefault.isPending} onClick={() => makeDefault.mutate(location.id)}>{text('set_default')}</SoftButton>
                  )}
                  <SoftButton tone="neutral" onClick={() => form.openWith(toFields(location), location)}>{text('edit')}</SoftButton>
                  <SoftButton tone="danger" onClick={() => setPendingDelete(location)}>{text('delete')}</SoftButton>
                </>
              )}
            />
          ))}
        </LocationList>
      )}

      <LocationFormModal form={form} reminders={reminders} countries={countries} />
      <ConfirmModal
        title={text('delete_location')}
        subtitle={text('this_only_works_when_the_location_is_safe')}
        variant="alert"
        dialogId="location-delete"
        open={pendingDelete !== null}
        onClose={() => { if (!remove.isPending) setPendingDelete(null); }}
        onConfirm={() => pendingDelete && remove.mutate(pendingDelete.id, { onSuccess: () => setPendingDelete(null), onError: () => setPendingDelete(null) })}
        confirmLabel={text('delete_location_2')}
        busy={remove.isPending}
        busyLabel={text('deleting')}
        confirmDisabled={remove.isPending}
      >
        <p>{text('delete_2')}<strong>{pendingDelete?.name}</strong>{text('existing_guard_rails_will_block_deletion_if')}</p>
      </ConfirmModal>
    </SettingsCard>
  );
}
