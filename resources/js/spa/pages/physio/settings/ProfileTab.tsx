import { useState, type FormEvent } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Input } from '../../../components/form/Input';
import { Select } from '../../../components/form/Select';
import { PhoneCountryInput } from '../../../components/form/PhoneCountryInput';
import { Button } from '../../../components/ui/Button';
import { SettingsSection } from '../../../components/ui/SettingsSection';
import { api } from '../../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../../lib/api/errors';
import { queryKeys } from '../../../lib/api/queryKeys';
import { toast } from '../../../lib/toast/toast';
import { Field } from './fields';
import { fieldError, type SettingsPayload } from './types';

export function ProfileForm({ payload }: { payload: SettingsPayload }) {
  const client = useQueryClient();
  const [profile, setProfile] = useState(payload.profile);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const save = useMutation({
    mutationFn: async () => api.put('/physio/settings/profile', profile),
    onSuccess: async () => {
      setErrors({});
      toast({ title: 'Profile saved successfully', status: 'success' });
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
      toast({ title: 'Photo saved', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => toast({ title: axiosMessage(error) || 'Photo save failed', status: 'danger' }),
  });
  const removePhoto = useMutation({
    mutationFn: async () => api.delete('/physio/settings/photo'),
    onSuccess: async () => {
      toast({ title: 'Photo removed', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
  });

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!event.currentTarget.reportValidity()) return;
    save.mutate();
  }

  return (
    <section aria-labelledby="settings-profile-heading">
      <header>
        <h2 id="settings-profile-heading">Profile</h2>
        <p>Name and contact details used on patient records and reminders.</p>
      </header>
      <div>
        <div>
          <span><span>Photo</span></span>
          <div>
            {payload.photo_url ? (
              <span><img src={payload.photo_url} alt="" width={80} height={80} /></span>
            ) : (
              <label htmlFor="pph-input"><span>{payload.initials}</span></label>
            )}
            <div>
              <div>
                <label>
                  <span>{photo.isPending ? 'Saving…' : payload.photo_url ? 'Change photo' : 'Upload photo'}</span>
                  <Input id="pph-input" type="file" accept="image/jpeg,image/png,image/webp" onChange={(event) => { const file = event.target.files?.[0]; if (file) photo.mutate(file); event.target.value = ''; }} />
                </label>
                {payload.photo_url && (
                  <Button variant="secondary" type="button" onClick={() => removePhoto.mutate()} disabled={removePhoto.isPending}>Remove</Button>
                )}
              </div>
              <span>JPEG, PNG or WebP, up to 10 MB. Saved automatically.</span>
            </div>
          </div>
        </div>
      </div>
      <form onSubmit={submit}>
        <div>
          <p>Personal details</p>
          <div>
            <Field id="profile-first-name" label="First name" required error={fieldError(errors, 'first_name')}>
              <Input id="profile-first-name" required maxLength={100} autoComplete="given-name" value={profile.first_name} onChange={(event) => setProfile({ ...profile, first_name: event.target.value })} />
            </Field>
            <Field id="profile-middle-name" label="Middle name" error={fieldError(errors, 'middle_name')}>
              <Input id="profile-middle-name" maxLength={100} autoComplete="additional-name" value={profile.middle_name} onChange={(event) => setProfile({ ...profile, middle_name: event.target.value })} />
            </Field>
            <Field id="profile-last-name" label="Last name" required error={fieldError(errors, 'last_name')}>
              <Input id="profile-last-name" required maxLength={100} autoComplete="family-name" value={profile.last_name} onChange={(event) => setProfile({ ...profile, last_name: event.target.value })} />
            </Field>
            <Field id="profile-gender" label="Gender" required error={fieldError(errors, 'gender')}>
              <Select id="profile-gender" required value={profile.gender} onChange={(event) => setProfile({ ...profile, gender: event.target.value })}>
                <option value="">Select gender</option>
                <option value="male">Male</option>
                <option value="female">Female</option>
              </Select>
            </Field>
          </div>
        </div>
        <div>
          <p>Contact information</p>
          <div>
            <Field id="profile-email" label="Email" required error={fieldError(errors, 'email')}>
              <Input id="profile-email" type="email" required maxLength={255} autoComplete="email" value={profile.email} onChange={(event) => setProfile({ ...profile, email: event.target.value })} />
            </Field>
            <Field id="profile-phone" label="Phone" required error={fieldError(errors, 'phone')}>
              <PhoneCountryInput id="profile-phone" name="phone" options={payload.phone_countries} value={profile.phone} blurSync errorKey="phone" error={fieldError(errors, 'phone')} onChange={(phone) => setProfile({ ...profile, phone })} />
            </Field>
          </div>
        </div>
        <div>
          <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel="Saving…">Save changes</Button>
        </div>
      </form>
    </section>
  
  );
}
