import { useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { physioPatientUrl } from '../url';
import type { PhoneCountryOption } from '../../phone';

/** A patient's active guardians (PhysioPatientGuardiansController). `phone_display` is the phone grouped for reading. */
export type PatientGuardian = { id: string; name: string; first_name: string; last_name: string; phone: string; phone_display: string; relationship: string };

/** The guardians and the dial codes for the add form's phone picker. */
export type PatientGuardianList = { guardians: PatientGuardian[]; phoneCountries: PhoneCountryOption[] };

/** The add and edit modals; the field names are the 422 keys. */
export type GuardianFields = { first_name: string; last_name: string; phone: string; relationship: string; confirmed: boolean };

/** An edit: which guardian link, and its new fields (`confirmed` is ignored). */
export type GuardianUpdate = { guardianId: string; fields: GuardianFields };

const guardiansUrl = (patientId: string) => `${physioPatientUrl(patientId)}/guardians`;

export function usePatientGuardians(patientId: string) {
  return useQuery({
    queryKey: [...queryKeys.physio.patientRoot(patientId), 'guardians'],
    enabled: patientId !== '',
    queryFn: async (): Promise<PatientGuardianList> => {
      const body = (await api.get<{ data: PatientGuardian[]; phone_countries: PhoneCountryOption[] }>(guardiansUrl(patientId))).data;

      return { guardians: body.data, phoneCountries: body.phone_countries ?? [] };
    },
  });
}

export function useAddGuardian(patientId: string) {
  return useApiMutation({
    mutationFn: async (fields: GuardianFields) => (await api.post(guardiansUrl(patientId), fields)).data,
    invalidates: [queryKeys.physio.patientRoot(patientId)],
    success: t('physio.guardians.added'),
    failure: t('physio.guardians.could_not_save'),
    form: true,
  });
}

export function useUpdateGuardian(patientId: string) {
  return useApiMutation({
    mutationFn: async ({ guardianId, fields }: GuardianUpdate) => (await api.put(`${guardiansUrl(patientId)}/${encodeURIComponent(guardianId)}`, fields)).data,
    invalidates: [queryKeys.physio.patientRoot(patientId)],
    success: t('physio.guardians.updated'),
    failure: t('physio.guardians.could_not_save'),
    form: true,
  });
}

export function useRemoveGuardian(patientId: string) {
  return useApiMutation({
    mutationFn: async (guardianId: string) => (await api.delete(`${guardiansUrl(patientId)}/${encodeURIComponent(guardianId)}`)).data,
    invalidates: [queryKeys.physio.patientRoot(patientId)],
    success: t('physio.guardians.removed'),
    failure: t('physio.guardians.could_not_save'),
  });
}
