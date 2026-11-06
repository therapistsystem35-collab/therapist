import { useState, type FormEvent } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { Button } from '@/components/common/Button';
import { SettingsSection } from '@/components/common/SettingsSection';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { api } from '../../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../../lib/api/errors';
import { queryKeys } from '../../../lib/api/queryKeys';
import { toast } from '../../../lib/toast/toast';
import { Field } from './fields';
import { fieldError, type SettingsPayload } from './types';
import { t } from '@/lib/i18n/t';

export function ProfileForm({ payload }: { payload: SettingsPayload }) {
  const client = useQueryClient();
  const [profile, setProfile] = useState(payload.profile);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [removeOpen, setRemoveOpen] = useState(false);
  const save = useMutation({
    mutationFn: async () => api.put('/physio/settings/profile', profile),
    onSuccess: async () => {
      setErrors({});
      toast({ title: t('physio.settings_profile_tab.profile_saved_successfully'), status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => setErrors(axiosFieldErrors(error)),
  });
  const photo = useMutation({
    mutationFn: async (file: File) => {
      const body = new FormData();
      body.append('photo', file);
      return api.post('/physio/settings/photo', body);
    },
    onSuccess: async () => {
      toast({ title: t('physio.settings_profile_tab.photo_saved'), status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => toast({ title: axiosMessage(error) || t('physio.settings_profile_tab.photo_save_failed'), status: 'danger' }),
  });
  const removePhoto = useMutation({
    mutationFn: async () => api.delete('/physio/settings/photo'),
    onSuccess: async () => {
      setRemoveOpen(false);
      toast({ title: t('physio.settings_profile_tab.photo_removed'), status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => toast({ title: axiosMessage(error) || t('physio.settings_profile_tab.could_not_remove_the_photo'), status: 'danger' }),
  });

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!event.currentTarget.reportValidity()) return;
    save.mutate();
  }

  return (
    <SettingsSection title={t('physio.settings_profile_tab.profile')} description={t('physio.settings_profile_tab.name_and_contact_details_used_on_patient')}>
      <div>
        <div>
          <span><span>{t('physio.settings_profile_tab.photo')}</span></span>
          <div>
            {payload.photo_url ? (
              <span><img src={payload.photo_url} alt="" width={80} height={80} /></span>
            ) : (
              <label htmlFor="pph-input"><span>{payload.initials}</span></label>
            )}
            <div>
              <div>
                <label>
                  <span>{photo.isPending ? t('physio.settings_profile_tab.saving') : payload.photo_url ? t('physio.settings_profile_tab.change_photo') : t('physio.settings_profile_tab.upload_photo')}</span>
                  <Input id="pph-input" type="file" accept="image/jpeg,image/png,image/webp" onChange={(event) => { const file = event.target.files?.[0]; if (file) photo.mutate(file); event.target.value = ''; }} />
                </label>
                {payload.photo_url && (
                  <Button variant="secondary" type="button" onClick={() => setRemoveOpen(true)} disabled={removePhoto.isPending}>{t('physio.settings_profile_tab.remove')}</Button>
                )}
              </div>
              <span>{t('physio.settings_profile_tab.jpeg_png_or_webp_up_to_10_mb_saved')}</span>
            </div>
          </div>
        </div>
      </div>
      <form onSubmit={submit}>
        <div>
          <p>{t('physio.settings_profile_tab.personal_details')}</p>
          <div>
            <Field id="profile-first-name" label={t('physio.settings_profile_tab.first_name')} required error={fieldError(errors, 'first_name')}>
              <Input id="profile-first-name" required maxLength={100} autoComplete="given-name" value={profile.first_name} onChange={(event) => setProfile({ ...profile, first_name: event.target.value })} />
            </Field>
            <Field id="profile-middle-name" label={t('physio.settings_profile_tab.middle_name')} error={fieldError(errors, 'middle_name')}>
              <Input id="profile-middle-name" maxLength={100} autoComplete="additional-name" value={profile.middle_name} onChange={(event) => setProfile({ ...profile, middle_name: event.target.value })} />
            </Field>
            <Field id="profile-last-name" label={t('physio.settings_profile_tab.last_name')} required error={fieldError(errors, 'last_name')}>
              <Input id="profile-last-name" required maxLength={100} autoComplete="family-name" value={profile.last_name} onChange={(event) => setProfile({ ...profile, last_name: event.target.value })} />
            </Field>
            <Field id="profile-gender" label={t('physio.settings_profile_tab.gender')} required error={fieldError(errors, 'gender')}>
              <Select id="profile-gender" required value={profile.gender} onChange={(event) => setProfile({ ...profile, gender: event.target.value })}>
                <option value="">{t('physio.settings_profile_tab.select_gender')}</option>
                <option value="male">{t('physio.settings_profile_tab.male')}</option>
                <option value="female">{t('physio.settings_profile_tab.female')}</option>
              </Select>
            </Field>
          </div>
        </div>
        <div>
          <p>{t('physio.settings_profile_tab.contact_information')}</p>
          <div>
            <Field id="profile-email" label={t('physio.settings_profile_tab.email')} required error={fieldError(errors, 'email')}>
              <Input id="profile-email" type="email" required maxLength={255} autoComplete="email" value={profile.email} onChange={(event) => setProfile({ ...profile, email: event.target.value })} />
            </Field>
            <Field id="profile-phone" label={t('physio.settings_profile_tab.phone')} required error={fieldError(errors, 'phone')}>
              <PhoneCountryInput id="profile-phone" name="phone" options={payload.phone_countries} value={profile.phone} blurSync errorKey="phone" error={fieldError(errors, 'phone')} onChange={(phone) => setProfile({ ...profile, phone })} />
            </Field>
          </div>
        </div>
        <div>
          <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel={t('physio.settings_profile_tab.saving')}>{t('physio.settings_profile_tab.save_changes')}</Button>
        </div>
      </form>
      <ConfirmModal
        title={t('physio.settings_profile_tab.remove_photo')}
        dialogId="profile-photo-remove"
        open={removeOpen}
        locked={removePhoto.isPending}
        onClose={() => setRemoveOpen(false)}
        onConfirm={() => removePhoto.mutate()}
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
