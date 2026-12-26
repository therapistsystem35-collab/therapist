import { useMutation, useQuery } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { t } from '../../i18n/t';
import type { PhoneCountryOption } from '../../phone';
import { toast } from '../../toast/toast';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import type { Updated } from '../types';

/**
 * Admin system settings: /api/admin/settings/* (AdminSystemSettingsController; Resources in app/Http/Resources/Admin/Settings).
 * Each save answers the stored values of its form and refreshes the area. 422 keys keep the form prefixes
 * (the field names).
 */

export type GeneralSettings = {
  maintenance_mode: boolean;
  plans_purchase_enabled: boolean;
  whatsapp_reminders_enabled: boolean;
  login_turnstile_enabled: boolean;
  /** Off pauses new online bookings for every therapist; what is already booked keeps working. */
  online_booking_enabled: boolean;
};

export type NotificationSettings = { payment_reminder: boolean; expiry_reminders: boolean };

export type ActivationLimits = { activation_sends_per_therapist_per_hour: number; activation_sends_per_patient_per_15min: number };

export type AdminProfile = { email: string; phone: string };

export type SystemSettings = {
  general: GeneralSettings;
  notifications: NotificationSettings;
  activation_limits: ActivationLimits;
  profile: AdminProfile;
  phone_countries: PhoneCountryOption[];
};

const SETTINGS = '/admin/settings';
const refreshArea = [queryKeys.admin.settingsRoot] as const;

export function useSystemSettings() {
  return useQuery({
    queryKey: queryKeys.admin.settings,
    queryFn: async () => (await api.get<{ data: SystemSettings }>(SETTINGS)).data.data,
  });
}

export function useSaveGeneralSettings() {
  return useApiMutation({
    mutationFn: async (fields: GeneralSettings) =>
      (await api.put<{ data: GeneralSettings }>(`${SETTINGS}/general`, fields)).data.data,
    // The shell carries the maintenance banner.
    invalidates: [...refreshArea, queryKeys.shell('admin')],
    success: t('admin.system_settings.general_settings_saved'),
    failure: t('admin.system_settings.save_failed'),
    form: true,
  });
}

export function useSaveNotificationSettings() {
  return useApiMutation({
    mutationFn: async (fields: NotificationSettings) =>
      (await api.put<{ data: NotificationSettings }>(`${SETTINGS}/notifications`, fields)).data.data,
    invalidates: refreshArea,
    success: t('admin.system_settings.notification_settings_saved'),
    failure: t('admin.system_settings.save_failed'),
    form: true,
  });
}

export function useSaveAdminProfile() {
  return useApiMutation({
    mutationFn: async (fields: AdminProfile) =>
      (await api.put<{ data: AdminProfile }>(`${SETTINGS}/profile`, fields)).data.data,
    invalidates: refreshArea,
    success: t('admin.system_settings.profile_saved'),
    failure: t('admin.system_settings.save_failed'),
    form: true,
  });
}

export function useSaveActivationLimits() {
  return useApiMutation({
    mutationFn: async (fields: ActivationLimits) =>
      (await api.put<{ data: ActivationLimits }>(`${SETTINGS}/activation-limits`, fields)).data.data,
    invalidates: refreshArea,
    success: t('admin.system_settings.activation_limits_saved'),
    failure: t('admin.system_settings.save_failed'),
    form: true,
  });
}

/** Too many attempts answers 429; the failure toast shows the wait. */
export function useChangeAdminPassword() {
  return useApiMutation({
    mutationFn: async (fields: { password: string; confirm_password: string }) =>
      (await api.put<Updated>(`${SETTINGS}/password`, fields)).data,
    invalidates: refreshArea,
    success: () => ({ title: t('admin.system_settings.password_changed'), body: t('admin.system_settings.use_your_new_password_the_next_time_you_sign_in'), status: 'success' }),
    failure: t('admin.system_settings.could_not_change_the_password'),
    form: true,
  });
}

/**
 * Generates the encrypted dump and hands it to the browser as a file. The admin's own password goes with
 * it (a wrong one is a 422). A failure answers JSON inside the blob; its message becomes the toast body.
 */
export function useDownloadDatabaseBackup() {
  return useMutation({
    mutationFn: async (password: string) => {
      const response = await api.post<Blob>(`${SETTINGS}/database-backup`, { password }, { responseType: 'blob' });
      const header = response.headers['content-disposition'] as string | undefined;
      const match = header?.match(/filename="?([^"]+)"?/);
      const url = URL.createObjectURL(response.data);
      const link = document.createElement('a');
      link.href = url;
      link.download = match?.[1] ?? 'theralink-backup-manual.sql.gz.gpg';
      link.click();
      URL.revokeObjectURL(url);
    },
    onError: async (error) => {
      let body = t('admin.system_settings.something_went_wrong_while_generating_the_backup_please');
      if (isAxiosError(error) && error.response?.data instanceof Blob) {
        try {
          const payload = JSON.parse(await error.response.data.text()) as { message?: string };
          body = payload.message || body;
        } catch {
          // Not JSON: keep the generic body.
        }
      }
      toast({ title: t('admin.system_settings.database_backup_failed'), body, status: 'danger' });
    },
  });
}
