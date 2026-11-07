import { useState, type FormEvent } from 'react';
import { Avatar } from '@/components/common/Avatar';
import { FileField } from '@/components/common/FileField';
import { FormSection } from '@/components/common/FormSection';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { Button } from '@/components/common/Button';
import { SettingsSection } from '@/components/common/SettingsSection';
import { Cluster, Stack } from '@/components/common/layout/layout';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { useRemovePhoto, useSaveProfile, useUploadPhoto, type SettingsPayload } from '../../../lib/api/physio/settings';
import { Field } from './fields';
import { t } from '@/lib/i18n/t';

export function ProfileForm({ payload }: { payload: SettingsPayload }) {
  const [profile, setProfile] = useState(payload.profile);
  const [removeOpen, setRemoveOpen] = useState(false);
  const save = useSaveProfile();
  const photo = useUploadPhoto();
  const removePhoto = useRemovePhoto();
  const errors = save.fieldErrors;

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!event.currentTarget.reportValidity()) return;
    save.mutate(profile);
  }

  return (
    <SettingsSection title={t('physio.settings_profile_tab.profile')} description={t('physio.settings_profile_tab.name_and_contact_details_used_on_patient')}>
      <Stack gap="6">
        <FormSection title={t('physio.settings_profile_tab.photo')}>
          <div className="flex items-center gap-4">
            <Avatar src={payload.photo_url} fallback={payload.initials} size="md" tone="primary" />
            <Stack gap="2">
              <Field
                id="pph-input"
                label={photo.isPending ? t('physio.settings_profile_tab.saving') : payload.photo_url ? t('physio.settings_profile_tab.change_photo') : t('physio.settings_profile_tab.upload_photo')}
                hint={t('physio.settings_profile_tab.jpeg_png_or_webp_up_to_10_mb_saved')}
              >
                <FileField id="pph-input" accept="image/jpeg,image/png,image/webp" resetAfterSelect disabled={photo.isPending} onChange={(files) => { if (files[0]) photo.mutate(files[0]); }} />
              </Field>
              {payload.photo_url && (
                <Cluster>
                  <Button variant="secondary" type="button" onClick={() => setRemoveOpen(true)} disabled={removePhoto.isPending}>{t('physio.settings_profile_tab.remove')}</Button>
                </Cluster>
              )}
            </Stack>
          </div>
        </FormSection>
        <form className="flex flex-col gap-6" onSubmit={submit}>
          <FormSection title={t('physio.settings_profile_tab.personal_details')} columns={2}>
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
          </FormSection>
          <FormSection title={t('physio.settings_profile_tab.contact_information')} columns={2}>
            <Field id="profile-email" label={t('physio.settings_profile_tab.email')} required error={errors.email}>
              <Input id="profile-email" type="email" required maxLength={255} autoComplete="email" value={profile.email} onChange={(event) => setProfile({ ...profile, email: event.target.value })} />
            </Field>
            <Field id="profile-phone" label={t('physio.settings_profile_tab.phone')} required error={errors.phone}>
              <PhoneCountryInput id="profile-phone" name="phone" options={payload.phone_countries} value={profile.phone} blurSync errorKey="phone" error={errors.phone} onChange={(phone) => setProfile({ ...profile, phone })} />
            </Field>
          </FormSection>
          <Cluster>
            <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel={t('physio.settings_profile_tab.saving')}>{t('physio.settings_profile_tab.save_changes')}</Button>
          </Cluster>
        </form>
      </Stack>
      <ConfirmModal
        title={t('physio.settings_profile_tab.remove_photo')}
        dialogId="profile-photo-remove"
        open={removeOpen}
        locked={removePhoto.isPending}
        onClose={() => setRemoveOpen(false)}
        onConfirm={() => removePhoto.mutate(undefined, { onSuccess: () => setRemoveOpen(false) })}
        confirmLabel={t('physio.settings_profile_tab.remove')}
        busy={removePhoto.isPending}
        busyLabel={t('physio.settings_profile_tab.removing')}
        variant="danger"
      >
        <p>{t('physio.settings_profile_tab.remove_photo_body')}</p>
      </ConfirmModal>
    </SettingsSection>
  );
}
