import { useQuery, useQueryClient } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { Updated } from '../types';
import type { HomeNoticeData, HomeRelationshipData, PatientHomeViewData, TherapistCaseData, TherapistDetailData } from '../generated/api';
import type { PatientCaseStatus } from './cases';

/**
 * Patient home and therapist relationships: /api/patient/home, /api/patient/relationships/{patient}
 * (PatientHomeController, PatientTherapistController; shapes in app/Http/Data/Patient/Portal, types generated).
 * The signed-in patient sees only their own rows and those of patients they are an active guardian of.
 * Every write refreshes the area.
 */

export type ReportsAccessStatus = 'approved' | 'pending' | 'declined' | 'not_applicable';

/** `countdownValue` / `countdownUnit`: time left to approve, null once expired or not shown. */
export type HomeRelationship = Omit<HomeRelationshipData, 'status' | 'countdownUnit'> & {
  status: ReportsAccessStatus;
  countdownUnit: 'minute' | 'hour' | 'day' | null;
};

export type HomeNotice = HomeNoticeData;

export type PatientHome = Omit<PatientHomeViewData, 'relationships'> & { relationships: HomeRelationship[] };

export type TherapistCase = Omit<TherapistCaseData, 'status'> & { status: PatientCaseStatus };

export type TherapistDetail = Omit<TherapistDetailData, 'cases'> & { cases: TherapistCase[] };

const relationshipUrl = (patientId: string) => apiUrl('/patient/relationships', patientId);
const refreshArea = [queryKeys.patient.homeRoot] as const;

export function usePatientHome() {
  return useQuery({
    queryKey: queryKeys.patient.home,
    queryFn: async ({ signal }) => (await api.get<{ data: PatientHome }>('/patient/home', { signal })).data.data,
  });
}

export function useTherapistDetail(patientId: string) {
  return useQuery({
    queryKey: queryKeys.patient.therapist(patientId),
    enabled: patientId !== '',
    queryFn: async ({ signal }) => (await api.get<{ data: TherapistDetail }>(relationshipUrl(patientId), { signal })).data.data,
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

/** The success toast is a warning with an explanation. */
export function useDeclineReportsAccess() {
  return useApiMutation({
    mutationFn: async (patientId: string) => (await api.post<Updated>(`${relationshipUrl(patientId)}/decline`)).data,
    invalidates: refreshArea,
    success: () => ({
      title: t('patient.home_page.reports_access_declined'),
      body: t('patient.home_page.reports_from_this_therapist_will_not_appear_in'),
      status: 'warning',
    }),
    failure: t('patient.home_page.could_not_decline'),
  });
}

/** "Got it" on a care team notice: the notice just leaves, no success toast. */
export function useDismissCareTeamNotice() {
  return useApiMutation({
    mutationFn: async (patientId: string) => (await api.post<Updated>(`${relationshipUrl(patientId)}/dismiss-notice`)).data,
    invalidates: refreshArea,
    success: null,
    failure: t('patient.home_page.could_not_dismiss'),
  });
}
