import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import type { ShellData } from '../../shell/types';
import type { Panel } from '../../spaConfig';
import type { PanelTheme } from '../../theme/useTheme';
import { toast } from '../../toast/toast';
import { api } from '../client';
import { isSessionError } from '../errorPolicy';
import { queryKeys } from '../queryKeys';
import type { Updated } from '../types';
import type { BriefUsageData, DailyBriefingViewData, PhysioPopupsData } from '../generated/api';

/**
 * Shell widgets: the shell payload /api/{panel}/shell (ShellController, ShellResource), the theme selectors
 * (/api/physio/panel-theme, /api/admin/settings/theme, /api/patient/theme), the contact-submission badge, and the Physio sidebar meter,
 * global popups and daily briefing (shapes in app/Http/Data/Physio/Shell, types generated).
 *
 * Theme saves, popup dismissals and the briefing are not edits the user asked to confirm: they have no success
 * toast. A failed theme save toasts and the caller restores the previous theme in its own `onError`. */

export type BriefUsage = BriefUsageData;

export type PhysioPopups = PhysioPopupsData;

export type DailyBriefing = DailyBriefingViewData;

export type PatientThemePreference = 'system' | 'light' | 'dark' | 'colored';

/** Sidebar / header / search data of the current panel (one request per page load; navigation is static). */
export function useShell(panel: Panel) {
  return useQuery({
    queryKey: queryKeys.shell(panel),
    queryFn: async ({ signal }) => (await api.get<{ data: ShellData }>(`/${panel}/shell`, { signal })).data.data,
    staleTime: Infinity,
  });
}

/** The admin Contact Submissions badge: starts from the shell payload count, polls every 45 s. */
export function useContactSubmissionUnviewedCount(initial: number | null) {
  return useQuery({
    queryKey: queryKeys.admin.contactSubmissionsUnviewed,
    queryFn: async ({ signal }) =>
      (await api.get<{ data: { unviewed_count: number } }>('/admin/contact-submissions/unviewed-count', { signal })).data.data.unviewed_count,
    initialData: initial ?? undefined,
    staleTime: 45_000,
    refetchInterval: 45_000,
    refetchIntervalInBackground: false,
  });
}

/** Case-brief usage of the signed-in therapist; pages that create a brief invalidate queryKeys.physio.briefUsage. */
export function useBriefUsage() {
  return useQuery({
    queryKey: queryKeys.physio.briefUsage,
    queryFn: async ({ signal }) => (await api.get<{ data: BriefUsage }>('/physio/brief-usage', { signal })).data.data,
    staleTime: 60_000,
  });
}

export function usePhysioPopups() {
  return useQuery({
    queryKey: queryKeys.physio.popups,
    queryFn: async ({ signal }) => (await api.get<{ data: PhysioPopups }>('/physio/popups', { signal })).data.data,
    staleTime: Infinity,
  });
}

/** Dismisses a popup; the popup state refreshes either way. A failure gets the global mutation toast. */
function useDismissPopup(path: string) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async () => (await api.post<Updated>(path)).data,
    onSettled: () => void queryClient.invalidateQueries({ queryKey: queryKeys.physio.popups }),
  });
}

export function useDismissReferralGift() {
  return useDismissPopup('/physio/popups/referral-gift/dismiss');
}

export function useDismissExpiryNotice() {
  return useDismissPopup('/physio/popups/expiry-notice/dismiss');
}

/** Opens the daily briefing (POST: it records "seen today"). A failure shows the sheet's empty state. */
export function useDailyBriefing() {
  return useMutation({
    mutationFn: async () => (await api.post<{ data: DailyBriefing }>('/physio/daily-briefing')).data.data,
    onError: () => undefined,
  });
}

export function useSavePhysioPanelTheme() {
  return useMutation({
    mutationFn: async (theme: PanelTheme) => (await api.put<{ data: { theme: PanelTheme } }>('/physio/panel-theme', { theme })).data,
    onError: themeSaveFailed,
  });
}

export function useSaveAdminTheme() {
  return useMutation({
    mutationFn: async (theme: PanelTheme) => (await api.put<{ data: { theme: PanelTheme } }>('/admin/settings/theme', { theme })).data,
    onError: themeSaveFailed,
  });
}

export function useSavePatientTheme() {
  return useMutation({
    mutationFn: async (theme: PatientThemePreference) => (await api.put<{ data: { theme: string } }>('/patient/theme', { theme })).data,
    onError: themeSaveFailed,
  });
}

function themeSaveFailed(error: unknown): void {
  if (isSessionError(error)) return;
  toast({
    title: t('portal.shared_theme_selector.theme_save_failed'),
    body: t('portal.shared_theme_selector.something_went_wrong_while_saving_your_theme_please'),
    status: 'danger',
  });
}
