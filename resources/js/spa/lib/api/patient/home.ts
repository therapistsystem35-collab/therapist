import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { toast } from '../../toast/toast';
import { api } from '../client';
import { mutationFailure, useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { Updated } from '../types';

/**
 * Patient home and therapist relationships: /api/patient/home, /api/patient/relationships/{patient}
 * (PatientHomeController, PatientTherapistController; Resources in app/Http/Resources/Patient/Home).
 * The signed-in patient sees only their own rows and those of patients they are an active guardian of.
 * Every write refreshes the area.
 */

export type ReportsAccessStatus = 'approved' | 'pending' | 'declined' | 'not_applicable';

export type HomeRelationship = {
  encryptedId: string;
  status: ReportsAccessStatus;
  therapist: { name: string; type: string | null; phone: string | null; phoneDisplay: string; email: string | null };
  isActive: boolean;
  caseCount: number;
  countdown: string | null;
  expired: boolean;
};

export type HomeNotice = { patientId: string; title: string; message: string };

/** PatientHomeResource. */
export type PatientHome = {
  guardian: { firstName: string } | null;
  notices: HomeNotice[];
  canBook: boolean;
  stats: { therapists: number; active: number; files: number };
  relationships: HomeRelationship[];
};

export type TherapistCase = {
  encryptedId: string;
  title: string;
  status: 'active' | 'closed';
  injuryDate: string | null;
  endDate: string | null;
  sessionCount: number;
  latestSessionDate: string | null;
};

/** PatientTherapistDetailResource. */
export type TherapistDetail = {
  pageTitle: string;
  therapist: { name: string; type: string; phone: string | null; phoneDisplay: string | null; email: string | null };
  fileNo: string | null;
  isActive: boolean;
  cases: TherapistCase[];
};

const relationshipUrl = (patientId: string) => apiUrl('/patient/relationships', patientId);
const refreshArea = [queryKeys.patient.homeRoot] as const;

export function usePatientHome() {
  return useQuery({
    queryKey: queryKeys.patient.home,
    queryFn: async () => (await api.get<{ data: PatientHome }>('/patient/home')).data.data,
  });
}

export function useTherapistDetail(patientId: string) {
  return useQuery({
    queryKey: queryKeys.patient.therapist(patientId),
    enabled: patientId !== '',
    queryFn: async () => (await api.get<{ data: TherapistDetail }>(relationshipUrl(patientId))).data.data,
  });
}

/** Answers the refreshed home, which replaces the cached one at once. */
export function useApproveReportsAccess() {
  const queryClient = useQueryClient();
  return useApiMutation({
    mutationFn: async (patientId: string) => {
      const home = (await api.post<{ data: PatientHome }>(`${relationshipUrl(patientId)}/approve`)).data.data;
      queryClient.setQueryData(queryKeys.patient.home, home);
      return home;
    },
    invalidates: refreshArea,
    success: t('patient.home_page.reports_access_approved'),
    failure: t('patient.home_page.could_not_approve'),
  });
}

/** Not `useApiMutation`: the success toast is a warning with an explanation. */
export function useDeclineReportsAccess() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (patientId: string) => (await api.post<Updated>(`${relationshipUrl(patientId)}/decline`)).data,
    onSuccess: () => {
      toast({
        title: t('patient.home_page.reports_access_declined'),
        body: t('patient.home_page.reports_from_this_therapist_will_not_appear_in'),
        status: 'warning',
      });
      void queryClient.invalidateQueries({ queryKey: queryKeys.patient.homeRoot });
    },
    onError: (error) => {
      const shown = mutationFailure(error, t('patient.home_page.could_not_decline'), false);
      if (shown !== null) toast({ ...shown, status: 'danger' });
    },
  });
}

/** "Got it" on a care team notice: the notice just leaves, no success toast. */
export function useDismissCareTeamNotice() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (patientId: string) => (await api.post<Updated>(`${relationshipUrl(patientId)}/dismiss-notice`)).data,
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: queryKeys.patient.homeRoot }),
    onError: (error) => {
      const shown = mutationFailure(error, t('patient.home_page.could_not_dismiss'), false);
      if (shown !== null) toast({ ...shown, status: 'danger' });
    },
  });
}
