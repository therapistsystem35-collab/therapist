import { useEffect, useRef, useState } from 'react';
import { DefaultLocationToggle } from '@/components/common/location/DefaultLocationToggle';
import { LocationPin, type LinkPinStatus, type LocationPinLabels } from '@/components/common/location/LocationPin';
import { pinMapsUrl } from '@/components/common/location/pin';
import { usePinCapture } from '@/components/common/location/usePinCapture';
import { Input } from '@/components/common/Input';
import { FormModal } from '@/components/common/modal/FormModal';
import { ModalFieldGrid, PhysioModalForm } from '@/components/common/modal/PhysioModalForm';
import { ModalSection } from '@/components/common/SectionLabel';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { Textarea } from '@/components/common/Textarea';
import { useLocationPin, type LocationFields, type SettingsLocation } from '../../../lib/api/physio/settings';
import type { FormModalState } from '@/lib/hooks/useFormModal';
import type { PhoneCountryOption } from '../../../lib/phone';
import { Field } from '@/components/common/Field';
import { t } from '@/lib/i18n/t';

type LocationForm = FormModalState<LocationFields, SettingsLocation>;

const FORM_ID = 'location-form-body';
const LOOKUP_DELAY_MS = 600;

const text = (key: string, replace?: Record<string, string | number>) => t(`physio.settings_locations_panel.${key}`, replace);

const pinLabels = (): LocationPinLabels => ({
  title: text('pin_title'),
  optional: text('pin_optional'),
  currentLocation: text('pin_current_location'),
  useCurrent: text('pin_use_current'),
  locating: text('pin_locating'),
  checkGroup: text('pin_check_group'),
  checkTitle: text('pin_check_title'),
  accuracy: (meters) => text('pin_accuracy', { meters }),
  usePin: text('pin_use_pin'),
  preview: text('pin_preview'),
  tryAgain: text('pin_try_again'),
  discard: text('pin_discard'),
  pinSet: text('pin_set'),
  change: text('pin_change'),
  changing: text('pin_changing'),
  removePin: text('pin_remove'),
  or: text('pin_or'),
  linkLabel: text('google_maps_link'),
  linkPlaceholder: text('maps_url_placeholder'),
  resolving: text('pin_resolving'),
  linkFailed: text('pin_link_failed'),
});

const FAILURE: Record<string, string> = {
  denied: 'pin_failed_denied',
  timeout: 'pin_failed_timeout',
  insecure: 'pin_failed_unsupported',
  unsupported: 'pin_failed_unsupported',
};

/** A link that only restates the pin ("the link written from a pin") is not a link the user pasted. */
const writtenFromPin = (fields: LocationFields) =>
  fields.latitude !== '' && fields.longitude !== '' && fields.maps_url === pinMapsUrl(fields.latitude, fields.longitude) ? fields.maps_url : '';

/** The fields of the form. Mounted per opening, so the pin state starts clean every time. */
function LocationFormFields({ form, reminders, countries }: { form: LocationForm; reminders: boolean; countries: PhoneCountryOption[] }) {
  const { fields, errors } = form;
  const capture = usePinCapture();
  const lookup = useLocationPin();
  const [linkStatus, setLinkStatus] = useState<LinkPinStatus>('idle');
  // The pin and the link fill each other: `written` is the link written from a pin, `fromLink` marks a pin read from a pasted link.
  const written = useRef(writtenFromPin(fields));
  const fromLink = useRef(false);
  const timer = useRef<number | undefined>(undefined);
  const token = useRef(0);

  useEffect(() => () => window.clearTimeout(timer.current), []);

  const stopLookup = () => {
    window.clearTimeout(timer.current);
    token.current += 1;
    setLinkStatus('idle');
  };

  const onLinkChange = (value: string) => {
    form.set({ maps_url: value });
    window.clearTimeout(timer.current);
    const mine = ++token.current;
    const link = value.trim();

    if (link === '' || link === written.current) {
      if (link === '' && fromLink.current) {
        form.set({ latitude: '', longitude: '' });
        fromLink.current = false;
      }
      if (link === '') written.current = '';
      setLinkStatus('idle');
      return;
    }

    setLinkStatus('resolving');
    timer.current = window.setTimeout(() => {
      lookup.mutate(link, {
        onSuccess: (pin) => {
          if (mine !== token.current) return;
          if (pin?.latitude && pin?.longitude) {
            written.current = '';
            fromLink.current = true;
            form.set({ latitude: String(pin.latitude), longitude: String(pin.longitude) });
            capture.reset();
            setLinkStatus('idle');
          } else {
            setLinkStatus('failed');
          }
        },
        onError: () => {
          if (mine === token.current) setLinkStatus('failed');
        },
      });
    }, LOOKUP_DELAY_MS);
  };

  const acceptCapture = () => {
    if (capture.state.status !== 'confirm') return;
    fromLink.current = false;
    written.current = pinMapsUrl(capture.state.latitude, capture.state.longitude);
    form.set({ latitude: capture.state.latitude, longitude: capture.state.longitude, maps_url: written.current });
    stopLookup();
    capture.reset();
  };

  // The pin and the link describe one place, so they go together.
  const removePin = () => {
    form.set({ maps_url: '', latitude: '', longitude: '' });
    written.current = '';
    fromLink.current = false;
    stopLookup();
    capture.reset();
  };

  const hasPin = fields.latitude !== '' && fields.longitude !== '';

  return (
    <PhysioModalForm id={FORM_ID} pending={form.pending} textarea="short" onSubmit={form.submit}>
      <ModalSection>
        <ModalFieldGrid>
          <Field id="location-name" label={text('location_name')} required error={errors.name || null}>
            <Input required minLength={2} maxLength={120} placeholder={text('name_placeholder')} value={fields.name} onChange={(event) => form.set({ name: event.target.value })} />
          </Field>
          <Field id="location-phone" label={text('clinic_phone')} error={errors.phone || null}>
            <PhoneCountryInput id="location-phone" ltr options={countries} value={fields.phone} error={errors.phone} placeholder={text('phone_placeholder')} onChange={(phone) => form.set({ phone })} />
          </Field>
          <Field id="location-address" label={text('address')} error={errors.address || null} full>
            <Textarea rows={3} maxLength={500} placeholder={text('address_placeholder')} value={fields.address} onChange={(event) => form.set({ address: event.target.value })} />
          </Field>
        </ModalFieldGrid>
      </ModalSection>

      <ModalSection>
        <LocationPin
          id="location-pin"
          labels={pinLabels()}
          capture={capture.state}
          failureMessage={text(FAILURE[capture.state.reason] ?? 'pin_failed_unavailable')}
          pin={hasPin ? { latitude: fields.latitude, longitude: fields.longitude } : null}
          onCapture={capture.capture}
          onAccept={acceptCapture}
          onDiscard={capture.reset}
          onRemove={removePin}
          link={{ value: fields.maps_url, status: linkStatus, error: errors.maps_url || undefined, onChange: onLinkChange }}
        />
      </ModalSection>

      <ModalSection>
        <DefaultLocationToggle
          id="location-default"
          checked={fields.is_default}
          title={text('default_title')}
          help={text(reminders ? 'default_help_reminders' : 'default_help')}
          onCheckedChange={(is_default) => form.set({ is_default })}
        />
      </ModalSection>
    </PhysioModalForm>
  );
}

/** The one modal of Add and Edit location. */
export function LocationFormModal({ form, reminders, countries }: { form: LocationForm; reminders: boolean; countries: PhoneCountryOption[] }) {
  return (
    <FormModal
      title={text('modal_title')}
      subtitle={text(reminders ? 'modal_subtitle_reminders' : 'modal_subtitle')}
      dialogId="location-form"
      frame="physio"
      size="md"
      mobileFullScreen
      formId={FORM_ID}
      submitLabel={text(form.target ? 'save_location' : 'add_location')}
      busyLabel={text('saving')}
      {...form.modal}
    >
      <LocationFormFields form={form} reminders={reminders} countries={countries} />
    </FormModal>
  );
}
