import { useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { physioPatientUrl } from '../url';

/** A patient's active guardians (PhysioPatientGuardiansController). */
export type PatientGuardian = { id: string; name: string; phone: string; relationship: string };

/** The add modal; the field names are the 422 keys. */
export type GuardianFields = { first_name: string; last_name: string; phone: string; relationship: string; confirmed: boolean };

const guardiansUrl = (patientId: string) => `${physioPatientUrl(patientId)}/guardians`;

export function usePatientGuardians(patientId: string) {
  return useQuery({
    queryKey: [...queryKeys.physio.patientRoot(patientId), 'guardians'],
    enabled: patientId !== '',
    queryFn: async () => (await api.get<{ data: PatientGuardian[] }>(guardiansUrl(patientId))).data.data,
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

export function useRemoveGuardian(patientId: string) {
  return useApiMutation({
    mutationFn: async (guardianId: string) => (await api.delete(`${guardiansUrl(patientId)}/${encodeURIComponent(guardianId)}`)).data,
    invalidates: [queryKeys.physio.patientRoot(patientId)],
    success: t('physio.guardians.removed'),
    failure: t('physio.guardians.could_not_save'),
  });
}
