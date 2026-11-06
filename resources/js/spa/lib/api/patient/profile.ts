import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import type { PhoneCountryOption } from '../../phone';
import { toast } from '../../toast/toast';
import { api } from '../client';
import { isSessionError } from '../errorPolicy';
import { axiosFieldErrors } from '../errors';
import { mutationFailure, useApiMutation, type FieldErrors } from '../mutation';
import { queryKeys } from '../queryKeys';
import type { Updated } from '../types';

/**
 * Patient profile: /api/patient/profile/* (PatientProfileController; PatientProfileResource) and the
 * signed-in user's password (/api/me/password). A guardian edits a ward's profile through the same
 * endpoints with the ward's `patientId`. Field names are the 422 keys. Every write refreshes the area.
 */

/** The identity form; the field names are the 422 keys. */
export type ProfileForm = {
  firstName: string;
  lastName: string;
  middleName: string;
  dateOfBirth: string;
  gender: string;
  phone: string;
  email: string;
  nationality: string | null;
  bloodType: string;
  address: string;
};

export type ProfileIdentity = { patientId: string; userId: string; name: string; initials: string; isSelf: boolean };

export type NationalityOption = { iso: string; name: string; label?: string; flag: string; pinned?: boolean };

/** PatientProfileResource. */
export type PatientProfile = {
  identities: ProfileIdentity[];
  selectedPatientId: string | null;
  selectedUserId: string | null;
  form: ProfileForm;
  isGuardian: boolean;
  guardedName: string | null;
  showPassword: boolean;
  guardianLink: boolean;
  remindersEnabled: boolean;
  actorPhone: string;
  phoneCountries: PhoneCountryOption[];
  nationalities: NationalityOption[];
  bloodTypes: string[];
};

export type PhoneTransfer = { old: string; new: string };

/** A save answers the refreshed profile plus what happened. `needs_phone_transfer` saved everything but the phone. */
export type ProfileSaveResult = {
  status: 'saved' | 'no_changes' | 'needs_phone_transfer';
  otherFieldsSaved: boolean;
  phoneTransfer: PhoneTransfer | null;
  data: PatientProfile;
};

export type PasswordFields = { current_password: string; password: string; password_confirmation: string };

const profileUrl = (patientId: string) => `/patient/profile/${encodeURIComponent(patientId)}`;

/** `patientId` null opens the first visible profile (the viewer's own). */
export function usePatientProfile(patientId: string | null) {
  return useQuery({
    queryKey: queryKeys.patient.profile(patientId),
    queryFn: async () =>
      (await api.get<{ data: PatientProfile }>('/patient/profile', { params: patientId ? { patientId } : undefined })).data.data,
  });
}

/**
 * Saves the identity form of `patientId`. Not `useApiMutation`: the toast depends on the answer's
 * `status`. The refreshed profile replaces the cached one under `selectedId` at once.
 */
export function useSavePatientProfile(selectedId: string | null) {
  const queryClient = useQueryClient();
  const mutation = useMutation({
    mutationFn: async ({ patientId, form }: { patientId: string; form: ProfileForm }) =>
      (await api.put<ProfileSaveResult>(profileUrl(patientId), form)).data,
    onSuccess: (result) => {
      queryClient.setQueryData(queryKeys.patient.profile(selectedId), result.data);
      void queryClient.invalidateQueries({ queryKey: queryKeys.patient.profileRoot });
      if (result.status === 'no_changes') {
        toast({ title: t('patient.profile_page.no_changes_to_save'), status: 'info' });
      } else if (result.status === 'needs_phone_transfer') {
        if (result.otherFieldsSaved) {
          toast({ title: t('patient.profile_page.profile_updated'), body: t('patient.profile_page.confirm_the_phone_transfer_to_finish_moving_portal'), status: 'info' });
        }
      } else {
        toast({ title: t('patient.profile_page.profile_updated_successfully'), status: 'success' });
      }
    },
    onError: (error) => {
      const shown = mutationFailure(error, t('patient.profile_page.profile_could_not_be_saved'), true);
      if (shown !== null) toast({ ...shown, status: 'danger' });
    },
  });

  return { ...mutation, fieldErrors: axiosFieldErrors(mutation.error) satisfies FieldErrors };
}

/** The signed-in user's own password; a wrong current password is a 422 on `current_password`. */
export function useChangeMyPassword() {
  return useApiMutation({
    mutationFn: async (fields: PasswordFields) => {
      await api.put('/me/password', fields);
    },
    invalidates: [queryKeys.patient.profileRoot],
    success: t('patient.profile_page.password_updated_successfully'),
    failure: t('patient.profile_page.password_could_not_be_updated'),
    form: true,
  });
}

export function useSetAppointmentReminders(selectedId: string | null) {
  const queryClient = useQueryClient();
  return useApiMutation({
    mutationFn: async ({ patientId, enabled }: { patientId: string; enabled: boolean }) => {
      const answer = (await api.put<{ data: { enabled: boolean } }>(`${profileUrl(patientId)}/reminders`, { enabled })).data.data;
      queryClient.setQueryData(queryKeys.patient.profile(selectedId), (current: PatientProfile | undefined) =>
        current ? { ...current, remindersEnabled: answer.enabled } : current,
      );
      return answer;
    },
    invalidates: [queryKeys.patient.profileRoot],
    success: ({ enabled }) => (enabled ? t('patient.profile_page.appointment_reminders_are_on') : t('patient.profile_page.appointment_reminders_are_off')),
    failure: t('patient.profile_page.reminders_could_not_be_updated'),
  });
}

/**
 * Hands the ward's portal login over to `phone` and ends the guardian's access. Not `useApiMutation`:
 * the success toast explains where access went.
 */
export function useTransferPortalAccess() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({ patientId, phone }: { patientId: string; phone: string }) =>
      (await api.post<Updated>(`${profileUrl(patientId)}/transfer-access`, { phone })).data,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: queryKeys.patient.profileRoot });
      toast({ title: t('patient.profile_page.access_transferred'), body: t('patient.profile_page.portal_access_has_moved_to_the_patient_s'), status: 'success' });
    },
    onError: (error) => {
      if (!isSessionError(error)) toast({ title: t('patient.profile_page.access_could_not_be_transferred'), status: 'danger' });
    },
  });
}
