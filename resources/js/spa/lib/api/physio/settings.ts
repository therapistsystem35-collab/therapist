import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { t, tChoice } from '../../i18n/t';
import type { PhoneCountryOption } from '../../phone';
import { toast } from '../../toast/toast';
import { api } from '../client';
import { isSessionError } from '../errorPolicy';
import { mutationFailure, useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';

/**
 * Physio settings: /api/physio/settings/* (PhysioSettingsController and one Physio*SettingsController
 * per tab; Resources in app/Http/Resources/Physio/Settings). Every write refreshes the whole area.
 *
 * Location and category writes answer the refreshed list; a location or category that can't be
 * deleted answers 422 on `location` / `category`, a device that can't be signed out 422 on `device`.
 */

export type SettingsTab = { key: string; label: string; hint: string };

export type SettingsProfile = { first_name: string; middle_name: string; last_name: string; email: string; phone: string; gender: string };

export type SettingsLocation = {
  id: string;
  name: string;
  address: string;
  phone: string;
  maps_url: string;
  latitude: string;
  longitude: string;
  is_default: boolean;
  map_url: string | null;
};

export type SettingsDevice = { id: string; label: string; is_current: boolean; is_revocable: boolean };

export type SettingsCategory = { id: string; name: string; isSystem: boolean; transactionCount: number };

export type SettingsCategoryType = 'income' | 'expense';

export type SettingsStorage = { used_label: string; used_percent: number; status: string; used_compact: string; file_count: number; remaining_label: string };

export type SettingsReminders = { mode: string; time: string; display_name: string; timezone_label: string };

/** PhysioSettingsResource. */
export type SettingsPayload = {
  section: string;
  tabs: SettingsTab[];
  profile: SettingsProfile;
  photo_url: string | null;
  initials: string;
  currency: string;
  lbp_rate: string;
  timezone: string;
  timezones: Record<string, string>;
  storage: SettingsStorage | null;
  locations: SettingsLocation[];
  devices: SettingsDevice[];
  library_enabled: boolean;
  reminders_enabled: boolean;
  reminders: SettingsReminders | null;
  booking_enabled: boolean;
  phone_countries: PhoneCountryOption[];
};

export type BookingSettingsForm = {
  enabled: boolean;
  new_duration_min: number;
  returning_duration_min: number;
  buffer_min: number;
  min_notice_hours: number;
  horizon_days: number;
  cancel_cutoff_hours: number;
  max_upcoming_per_phone: number;
  notify_email: boolean;
};

export type BookingLocation = { id: string; name: string; address: string; offered: boolean; capacity: number };

export type BookingHourRange = { start: string; end: string };

/** Ranges per weekday ('0' Sunday … '6' Saturday) per location id. */
export type BookingHours = Record<string, Record<string, BookingHourRange[]>>;

export type BookingBlock = { id: string; label: string; start_date: string | null; end_date: string | null; start_time: string | null; end_time: string | null };

export type BookingLink = { url: string; display: string };

/** BookingSettingsResource. */
export type BookingSettingsPayload = {
  form: BookingSettingsForm;
  link: BookingLink;
  locations: BookingLocation[];
  hours: BookingHours;
  blocks: BookingBlock[];
  page_status: { state: string; tone: 'success' | 'warning' | 'danger'; text: string; link_label: string | null; month_line: string };
};

/** A time-off block; also the body of its preview and of "Reject all". */
export type BookingBlockFields = { kind: string; start_date: string; end_date: string; start_time: string; end_time: string; location_id: string; label: string };

/** BookingBlockImpactResource. */
export type BookingBlockPreview = {
  appointments: { date: string; time: string; patient: string }[];
  requests: { id: string; date: string; time: string; patient: string }[];
};

/** The location modal; the field names are the 422 keys. */
export type LocationFields = { name: string; address: string; phone: string; maps_url: string; latitude: string; longitude: string; is_default: boolean };

export type LocationPin = { latitude: string; longitude: string };

/** The reminders form; the field names are the 422 keys. */
export type ReminderFields = { formReminderMode: string; formReminderTime: string | null; formReminderDisplayName: string };

export type PasswordFields = { current_password: string; password: string; password_confirmation: string };

type Saved = { data: { saved: true } };

const SETTINGS = '/physio/settings';
const BOOKING = `${SETTINGS}/booking`;
const itemUrl = (base: string, id: string) => `${base}/${encodeURIComponent(id)}`;
const refreshArea = [queryKeys.physio.settingsRoot] as const;

/** The booking link QR code as a PNG download (a plain link, not an API call). */
export const BOOKING_QR_PNG_URL = '/api/physio/settings/booking/qr?format=png';

export function useSettings() {
  return useQuery({
    queryKey: queryKeys.physio.settings,
    queryFn: async () => (await api.get<{ data: SettingsPayload }>(SETTINGS)).data.data,
  });
}

export function useSettingsCategories(type: SettingsCategoryType) {
  return useQuery({
    queryKey: queryKeys.physio.settingsCategories(type),
    queryFn: async () => (await api.get<{ data: { type: string; rows: SettingsCategory[] } }>(`${SETTINGS}/categories`, { params: { type } })).data.data.rows,
  });
}

export function useBookingSettings() {
  return useQuery({
    queryKey: queryKeys.physio.settingsBooking,
    queryFn: async () => (await api.get<{ data: BookingSettingsPayload }>(BOOKING)).data.data,
  });
}

export function useSaveProfile() {
  return useApiMutation({
    mutationFn: async (fields: SettingsProfile) => (await api.put<Saved>(`${SETTINGS}/profile`, fields)).data,
    invalidates: refreshArea,
    success: t('physio.settings_profile_tab.profile_saved_successfully'),
    failure: t('physio.settings_profile_tab.could_not_save_the_profile'),
    form: true,
  });
}

/** A bad file answers 422 on `photo`; the failure toast shows that message. */
export function useUploadPhoto() {
  return useApiMutation({
    mutationFn: async (file: File) => {
      const body = new FormData();
      body.append('photo', file);
      return (await api.post<{ data: { photo_url: string } }>(`${SETTINGS}/photo`, body)).data;
    },
    invalidates: refreshArea,
    success: t('physio.settings_profile_tab.photo_saved'),
    failure: t('physio.settings_profile_tab.photo_save_failed'),
  });
}

export function useRemovePhoto() {
  return useApiMutation({
    mutationFn: async () => (await api.delete<{ data: { photo_url: null } }>(`${SETTINGS}/photo`)).data,
    invalidates: refreshArea,
    success: t('physio.settings_profile_tab.photo_removed'),
    failure: t('physio.settings_profile_tab.could_not_remove_the_photo'),
  });
}

/** The rate may carry separators ("89,500"); anything but a whole number ≥ 1 is a 422 on `lbp_rate`. */
export function useSaveCurrency() {
  return useApiMutation({
    mutationFn: async (lbpRate: string) => (await api.put<{ data: { lbp_rate: string } }>(`${SETTINGS}/currency`, { lbp_rate: lbpRate })).data,
    invalidates: refreshArea,
    success: t('physio.settings_practice_tab.currency_saved'),
    failure: t('physio.settings_practice_tab.could_not_save_the_currency'),
    form: true,
  });
}

export function useSaveTimezone() {
  return useApiMutation({
    mutationFn: async (timezone: string) =>
      (await api.put<{ data: { timezone: string; reminders_rearmed: number } }>(`${SETTINGS}/timezone`, { timezone })).data,
    invalidates: refreshArea,
    success: t('physio.settings_practice_tab.practice_time_zone_saved'),
    failure: t('physio.settings_practice_tab.could_not_save_the_time_zone'),
    form: true,
  });
}

/** Too many attempts answer 422 on `current_password`. */
export function useChangePassword() {
  return useApiMutation({
    mutationFn: async (fields: PasswordFields) => (await api.put<Saved>(`${SETTINGS}/password`, fields)).data,
    invalidates: refreshArea,
    success: t('physio.settings_security_tab.password_changed_successfully'),
    failure: t('physio.settings_security_tab.could_not_change_the_password'),
    form: true,
  });
}

export function useRevokeDevice() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.post<{ data: { devices: SettingsDevice[] } }>(`${itemUrl(`${SETTINGS}/devices`, id)}/revoke`)).data,
    invalidates: refreshArea,
    success: t('physio.settings_security_tab.device_signed_out'),
    failure: t('physio.settings_security_tab.something_went_wrong'),
  });
}

/** Creates a location, or updates the location `id` when there is one. */
export function useSaveLocation() {
  return useApiMutation({
    mutationFn: async ({ id, ...fields }: LocationFields & { id: string }) => {
      const url = `${SETTINGS}/locations`;
      return id
        ? (await api.put<{ data: { locations: SettingsLocation[] } }>(itemUrl(url, id), fields)).data
        : (await api.post<{ data: { locations: SettingsLocation[] } }>(url, fields)).data;
    },
    invalidates: refreshArea,
    success: ({ id }) => (id ? t('physio.settings_locations_panel.location_updated') : t('physio.settings_locations_panel.location_added')),
    failure: t('physio.settings_locations_panel.could_not_save_the_location'),
    form: true,
  });
}

export function useDeleteLocation() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.delete<{ data: { locations: SettingsLocation[] } }>(itemUrl(`${SETTINGS}/locations`, id))).data,
    invalidates: refreshArea,
    success: t('physio.settings_locations_panel.location_deleted'),
    failure: t('physio.settings_locations_panel.location_delete_failed'),
  });
}

export function useSetDefaultLocation() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.post<{ data: { locations: SettingsLocation[] } }>(`${itemUrl(`${SETTINGS}/locations`, id)}/default`)).data,
    invalidates: refreshArea,
    success: t('physio.settings_locations_panel.default_location_updated'),
    failure: t('physio.settings_locations_panel.could_not_update_the_default_location'),
  });
}

/** Reads a map pin from a Google Maps link; `null` when it has none. A lookup, not an edit: silent either way. */
export function useLocationPin() {
  return useMutation({
    mutationFn: async (mapsUrl: string) => (await api.post<{ data: { pin: LocationPin | null } }>(`${SETTINGS}/locations/pin`, { maps_url: mapsUrl })).data.data.pin,
    onError: () => undefined,
  });
}

export function useSetDefaultLibrary() {
  return useApiMutation({
    mutationFn: async (enabled: boolean) => (await api.put<{ data: { library_enabled: boolean } }>(`${SETTINGS}/library`, { enabled })).data,
    invalidates: refreshArea,
    success: (enabled) => (enabled
      ? t('physio.settings_exercises_tab.default_exercise_library_turned_on')
      : t('physio.settings_exercises_tab.default_exercise_library_turned_off')),
    failure: t('physio.settings_exercises_tab.could_not_update_the_library'),
  });
}

/** Creates a category of `type`, or renames the category `id` when there is one. */
export function useSaveCategory(type: SettingsCategoryType) {
  return useApiMutation({
    mutationFn: async ({ id, name }: { id: string; name: string }) => {
      const url = `${SETTINGS}/categories`;
      return id
        ? (await api.put<{ data: { rows: SettingsCategory[] } }>(itemUrl(url, id), { name })).data
        : (await api.post<{ data: { rows: SettingsCategory[] } }>(url, { name, type })).data;
    },
    invalidates: refreshArea,
    success: ({ id }) => (id ? t('physio.settings_categories_tab.category_updated') : t('physio.settings_categories_tab.category_added')),
    failure: t('physio.settings_categories_tab.could_not_save_the_category'),
    form: true,
  });
}

export function useDeleteCategory() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.delete<{ data: { rows: SettingsCategory[] } }>(itemUrl(`${SETTINGS}/categories`, id))).data,
    invalidates: refreshArea,
    success: t('physio.settings_categories_tab.category_deleted'),
    failure: t('physio.settings_categories_tab.could_not_delete_the_category'),
  });
}

export function useSaveReminders() {
  return useApiMutation({
    mutationFn: async (fields: ReminderFields) => (await api.put<Saved>(`${SETTINGS}/reminders`, fields)).data,
    invalidates: refreshArea,
    success: t('physio.settings_reminders_tab.reminder_settings_saved'),
    failure: t('physio.settings_reminders_tab.could_not_save_reminder_settings'),
    form: true,
  });
}

export function useSaveBookingSettings() {
  return useApiMutation({
    mutationFn: async (fields: Pick<BookingSettingsPayload, 'form' | 'locations' | 'hours'>) =>
      (await api.put<{ data: BookingSettingsPayload }>(BOOKING, fields)).data,
    invalidates: refreshArea,
    success: t('physio.settings_booking_tab.booking_settings_saved'),
    failure: t('physio.settings_booking_tab.could_not_save_booking_settings'),
  });
}

/** The old link stops working; answers the new one. */
export function useResetBookingLink() {
  return useApiMutation({
    mutationFn: async () => (await api.post<{ data: BookingLink }>(`${BOOKING}/link/reset`)).data.data,
    invalidates: refreshArea,
    success: t('physio.settings_booking_tab.booking_link_reset'),
    failure: t('physio.settings_booking_tab.could_not_reset_the_booking_link'),
  });
}

export function useAddBookingBlock() {
  return useApiMutation({
    mutationFn: async (fields: BookingBlockFields) => (await api.post<{ data: { blocks: BookingBlock[] } }>(`${BOOKING}/blocks`, fields)).data,
    invalidates: refreshArea,
    success: t('physio.booking_block.block_added'),
    failure: t('physio.settings_booking_tab.could_not_add_time_off'),
  });
}

/** What a block runs into before it is saved; nothing is written, so no success toast. */
export function usePreviewBookingBlock() {
  return useMutation({
    mutationFn: async (fields: BookingBlockFields) => (await api.post<{ data: BookingBlockPreview }>(`${BOOKING}/blocks/preview`, fields)).data.data,
    onError: (error) => {
      const shown = mutationFailure(error, t('physio.settings_booking_tab.could_not_add_time_off'), false);
      if (shown !== null) toast({ ...shown, status: 'danger' });
    },
  });
}

/**
 * Adds the block and rejects its waiting requests in one transaction. Not `useApiMutation`: the
 * success toast counts the rejected requests from the answer, and a failure saved nothing at all.
 */
export function useAddBlockAndRejectRequests() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (fields: BookingBlockFields) => (await api.post<{ data: { rejected: number } }>(`${BOOKING}/blocks/reject-all`, fields)).data.data,
    onSuccess: ({ rejected }) => {
      toast({ title: tChoice('physio.booking_block.block_added_rejected', rejected, { count: rejected }), status: 'success' });
      void queryClient.invalidateQueries({ queryKey: queryKeys.physio.settingsRoot });
      void queryClient.invalidateQueries({ queryKey: queryKeys.physio.bookingRequests });
    },
    onError: (error) => {
      if (!isSessionError(error)) toast({ title: t('physio.booking_block.nothing_saved'), body: t('physio.booking_block.nothing_saved_body'), status: 'danger' });
    },
  });
}

export function useRemoveBookingBlock() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.delete<{ data: { blocks: BookingBlock[] } }>(itemUrl(`${BOOKING}/blocks`, id))).data,
    invalidates: refreshArea,
    success: t('physio.settings_booking_tab.time_off_removed'),
    failure: t('physio.settings_booking_tab.could_not_remove_time_off'),
  });
}
