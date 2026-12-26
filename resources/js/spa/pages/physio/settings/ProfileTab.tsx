import { SettingsLeavePrompt } from './SettingsLeavePrompt';
import { useState, type FormEvent } from 'react';
import { Input } from '@/components/common/Input';
import { InfoTip } from '@/components/common/InfoTip';
import { Select } from '@/components/common/Select';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { Button } from '@/components/common/Button';
import { SettingsCard } from '@/components/common/SettingsCard';
import { Subsection } from '@/components/common/Subsection';
import { Grid } from '@/components/common/layout/layout';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { SettingsSaveConfirmModal } from '@/components/common/modal/SettingsSaveConfirmModal';
import { PhotoCropModal } from '@/components/common/photo/PhotoCropModal';
import { ProfilePhotoField } from '@/components/common/photo/ProfilePhotoField';
import { useRemovePhoto, useSaveProfile, useUploadPhoto, type SettingsPayload } from '../../../lib/api/physio/settings';
import { Field } from './fields';
import { t } from '@/lib/i18n/t';

const FORM_ID = 'settings-profile-form';

export function ProfileForm({ payload }: { payload: SettingsPayload }) {
  const [profile, setProfile] = useState(payload.profile);
  const [saved, setSaved] = useState(payload.profile);
  const dirty = (Object.keys(profile) as Array<keyof typeof profile>).some((key) => profile[key] !== saved[key]);
  const [removeOpen, setRemoveOpen] = useState(false);
  const [confirmOpen, setConfirmOpen] = useState(false);
  const [cropFile, setCropFile] = useState<File | null>(null);
  const save = useSaveProfile();
  const photo = useUploadPhoto();
  const removePhoto = useRemovePhoto();
  const errors = save.fieldErrors;

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!event.currentTarget.reportValidity()) return;
    setConfirmOpen(true);
  }

  return (
    <>
      <SettingsCard
        kind="sheet"
        layout="stacked"
        actions={<Button variant="primary" type="submit" form={FORM_ID} disabled={save.isPending}>{t('physio.settings_profile_tab.save_changes')}</Button>}
      >
        <ProfilePhotoField
          photoUrl={payload.photo_url}
          initials={payload.initials}
          busy={photo.isPending || removePhoto.isPending}
          labels={{
            title: t('physio.settings_profile_tab.photo'),
            tip: <InfoTip label={t('physio.settings_profile_tab.photo_tip_label')} appearance="card">{t('physio.settings_profile_tab.photo_tip')}</InfoTip>,
            upload: t('physio.settings_profile_tab.upload_photo'),
            change: t('physio.settings_profile_tab.change_photo'),
            saving: t('physio.settings_profile_tab.saving'),
            remove: t('physio.settings_profile_tab.remove'),
            hint: t('physio.settings_profile_tab.jpeg_png_or_webp_up_to_10_mb_saved'),
            viewLarger: t('physio.settings_profile_tab.photo_view_larger'),
            pick: t('physio.settings_profile_tab.upload_photo'),
            viewTitle: t('physio.settings_profile_tab.photo_view_title'),
            zoomIn: t('physio.settings_profile_tab.photo_zoom_in'),
            zoomOut: t('physio.settings_profile_tab.photo_zoom_out'),
            zoomReset: t('physio.settings_profile_tab.photo_zoom_reset'),
            close: t('physio.settings_profile_tab.photo_close'),
            typeError: t('physio.settings_profile_tab.photo_type_error'),
            sizeError: t('physio.settings_profile_tab.photo_size_error'),
          }}
          onPick={setCropFile}
          onRemove={() => setRemoveOpen(true)}
        />
        <form id={FORM_ID} className="flex flex-col gap-4" onSubmit={submit}>
          <Subsection title={t('physio.settings_profile_tab.personal_details')} divided>
            <Grid>
              <Field id="profile-first-name" label={t('physio.settings_profile_tab.first_name')} required error={errors.first_name}>
                <Input id="profile-first-name" required maxLength={100} autoComplete="given-name" value={profile.first_name} onChange={(event) => setProfile({ ...profile, first_name: event.target.value })} />
              </Field>
              <Field id="profile-middle-name" label={t('physio.settings_profile_tab.middle_name')} error={errors.middle_name}>
                <Input id="profile-middle-name" maxLength={100} autoComplete="additional-name" value={profile.middle_name} onChange={(event) => setProfile({ ...profile, middle_name: event.target.value })} />
              </Field>
              <Field id="profile-last-name" label={t('physio.settings_profile_tab.last_name')} required error={errors.last_name}>
                <Input id="profile-last-name" required maxLength={100} autoComplete="family-name" value={profile.last_name} onChange={(event) => setProfile({ ...profile, last_name: event.target.value })} />
              </Field>
              <Field id="profile-gender" label={t('physio.settings_profile_tab.gender')} required error={errors.gender}>
                <Select id="profile-gender" required value={profile.gender} onChange={(event) => setProfile({ ...profile, gender: event.target.value })}>
                  <option value="">{t('physio.settings_profile_tab.select_gender')}</option>
                  <option value="male">{t('physio.settings_profile_tab.male')}</option>
                  <option value="female">{t('physio.settings_profile_tab.female')}</option>
                </Select>
              </Field>
            </Grid>
          </Subsection>
          <Subsection title={t('physio.settings_profile_tab.contact_information')} divided>
            <Grid>
              <Field id="profile-email" label={t('physio.settings_profile_tab.email')} required error={errors.email}>
                <Input id="profile-email" dir="ltr" type="email" required maxLength={255} autoComplete="email" value={profile.email} onChange={(event) => setProfile({ ...profile, email: event.target.value })} />
              </Field>
              <Field id="profile-phone-local" label={t('physio.settings_profile_tab.phone')} required error={errors.phone}>
                <PhoneCountryInput id="profile-phone" ltr name="phone" options={payload.phone_countries} value={profile.phone} required countryCodeLabel={t('physio.settings_profile_tab.country_code')} errorKey="profile-phone-local" error={errors.phone} placeholder={t('physio.settings_profile_tab.phone_placeholder')} onChange={(phone) => setProfile({ ...profile, phone })} />
              </Field>
            </Grid>
          </Subsection>
        </form>
      </SettingsCard>
      <SettingsLeavePrompt dirty={dirty} />
      <SettingsSaveConfirmModal
        open={confirmOpen}
        submitting={save.isPending}
        pendingSectionLabel={t('physio.settings_profile_tab.profile')}
        onCancel={() => setConfirmOpen(false)}
        onConfirm={() => save.mutate(profile, { onSuccess: () => setSaved(profile), onSettled: () => setConfirmOpen(false) })}
      />
      <PhotoCropModal
        file={cropFile}
        busy={photo.isPending}
        labels={{
          title: t('physio.settings_profile_tab.crop_title'),
          subtitle: t('physio.settings_profile_tab.crop_subtitle'),
          stage: t('physio.settings_profile_tab.crop_stage'),
          zoom: t('physio.settings_profile_tab.crop_zoom'),
          reset: t('physio.settings_profile_tab.crop_reset'),
          cancel: t('physio.settings_profile_tab.crop_cancel'),
          save: t('physio.settings_profile_tab.crop_save'),
          saving: t('physio.settings_profile_tab.saving'),
          openError: t('physio.settings_profile_tab.crop_open_error'),
          prepareError: t('physio.settings_profile_tab.crop_prepare_error'),
        }}
        onCancel={() => setCropFile(null)}
        onSave={(file) => photo.mutate(file, { onSuccess: () => setCropFile(null) })}
      />
      <ConfirmModal
        title={t('physio.settings_profile_tab.remove_photo')}
        subtitle={t('physio.settings_profile_tab.remove_photo_body')}
        dialogId="profile-photo-remove"
        open={removeOpen}
        locked={removePhoto.isPending}
        onClose={() => setRemoveOpen(false)}
        onConfirm={() => removePhoto.mutate(undefined, { onSuccess: () => setRemoveOpen(false) })}
        confirmLabel={t('physio.settings_profile_tab.remove_photo_confirm')}
        cancelLabel={t('physio.settings_profile_tab.keep_photo')}
        busy={removePhoto.isPending}
        busyLabel={t('physio.settings_profile_tab.removing')}
        variant="danger"
      >
        <p>{t('physio.settings_profile_tab.remove_photo_note')}</p>
      </ConfirmModal>
    </>
  );
}
