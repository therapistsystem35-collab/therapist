import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { t, tChoice } from '../../i18n/t';
import type { PhoneCountryOption } from '../../phone';
import type { ShellData } from '../../shell/types';
import { toast } from '../../toast/toast';
import { api } from '../client';
import { isSessionError } from '../errorPolicy';
import { useApiMutation } from '../mutation';
import { toFormData } from '../formData';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { PasswordFields, Saved } from '../types';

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

/** The phone preview: the sample appointment, the saved therapist name and, per location, the address and phone lines the message prints. */
export type SettingsReminderPreview = {
  sample_date: string;
  sample_time: string;
  sample_date_ar: string;
  sample_time_ar: string;
  therapist_name: string;
  locations: { id: string; name: string; location_line: string; phone_line: string }[];
};

export type SettingsReminders = { mode: string; time: string; display_name: string; timezone_label: string; preview: SettingsReminderPreview };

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

/** `location_id` is null for a block on all locations. */
export type BookingBlock = { id: string; label: string; start_date: string | null; end_date: string | null; start_time: string | null; end_time: string | null; location_id?: string | null };

export type BookingLink = { url: string; display: string };

/** BookingSettingsResource. */
export type BookingSettingsPayload = {
  form: BookingSettingsForm;
  link: BookingLink;
  locations: BookingLocation[];
  hours: BookingHours;
  blocks: BookingBlock[];
  blocked_numbers: BookingBlockedNumber[];
  page_status: BookingPageStatus;
};

/** The month's link numbers: `visits` are unique people, `waiting` pending requests, `declined` rejected or expired; `conversion` is a whole percent, null below 20 visitors. `sources` keys: instagram, facebook, direct (direct includes WhatsApp and QR). */
export type BookingMonthStats = { visits: number; bookings: number; waiting: number; declined: number; conversion: number | null; sources: { key: 'instagram' | 'facebook' | 'direct'; visits: number }[] };

/** BookingPageStatusData. `paused`: the link takes no new requests while many are waiting. */
export type BookingPageStatus = { state: string; tone: 'success' | 'warning' | 'danger'; text: string; link_label: string | null; month_line: string; month: BookingMonthStats; paused: boolean };

/** A number the therapist blocked from online booking: the last three digits and the day it was blocked. Never the number. */
export type BookingBlockedNumber = { id: string; hint: string; blocked_on: string };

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

const SETTINGS = '/physio/settings';
const BOOKING = `${SETTINGS}/booking`;
const refreshArea = [queryKeys.physio.settingsRoot] as const;

/** The booking link QR code as a PNG download (a plain link, not an API call). */
export const BOOKING_QR_PNG_URL = '/api/physio/settings/booking/qr?format=png';

/** The same code as an SVG download. */
export const BOOKING_QR_SVG_URL = '/api/physio/settings/booking/qr?format=svg';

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
    // Save/delete mutations invalidate queryKeys.physio.settingsRoot, which keeps this cache fresh.
    staleTime: Infinity,
    gcTime: Infinity,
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

/** Puts the new photo into the shell payload at once, so the header and sidebar avatars change without a reload. */
function useShellPhoto() {
  const queryClient = useQueryClient();
  return (photoUrl: string | null) =>
    queryClient.setQueryData<ShellData>(queryKeys.shell('physio'), (shell) =>
      shell ? { ...shell, user: { ...shell.user, avatar_url: photoUrl } } : shell,
    );
}

/** A bad file answers 422 on `photo`; the failure toast shows that message. */
export function useUploadPhoto() {
  const showPhoto = useShellPhoto();
  return useApiMutation({
    mutationFn: async (file: File) => {
      const answer = (await api.post<{ data: { photo_url: string } }>(`${SETTINGS}/photo`, toFormData({ photo: file }))).data;
      showPhoto(answer.data.photo_url);
      return answer;
    },
    invalidates: [...refreshArea, queryKeys.shell('physio')],
    success: t('physio.settings_profile_tab.photo_saved'),
    failure: t('physio.settings_profile_tab.photo_save_failed'),
  });
}

export function useRemovePhoto() {
  const showPhoto = useShellPhoto();
  return useApiMutation({
    mutationFn: async () => {
      const answer = (await api.delete<{ data: { photo_url: null } }>(`${SETTINGS}/photo`)).data;
      showPhoto(null);
      return answer;
    },
    invalidates: [...refreshArea, queryKeys.shell('physio')],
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
    success: () => ({ title: t('physio.settings_practice_tab.practice_time_zone_saved'), body: t('physio.settings_practice_tab.practice_time_zone_saved_body'), status: 'success' }),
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
    mutationFn: async (id: string) => (await api.post<{ data: { devices: SettingsDevice[] } }>(`${apiUrl(`${SETTINGS}/devices`, id)}/revoke`)).data,
    invalidates: refreshArea,
    success: t('physio.settings_security_tab.device_signed_out'),
    failure: t('physio.settings_security_tab.something_went_wrong'),
  });
}

/** Creates a location, or updates the location `id` when there is one; `reminders` picks the toast body. */
export function useSaveLocation(reminders: boolean) {
  return useApiMutation({
    mutationFn: async ({ id, ...fields }: LocationFields & { id: string }) => {
      const url = `${SETTINGS}/locations`;
      return id
        ? (await api.put<{ data: { locations: SettingsLocation[] } }>(apiUrl(url, id), fields)).data
        : (await api.post<{ data: { locations: SettingsLocation[] } }>(url, fields)).data;
    },
    invalidates: refreshArea,
    success: ({ id }) => ({
      title: id ? t('physio.settings_locations_panel.location_updated') : t('physio.settings_locations_panel.location_added'),
      body: reminders ? t('physio.settings_locations_panel.location_saved_body_reminders') : t('physio.settings_locations_panel.location_saved_body'),
      status: 'success',
    }),
    failure: t('physio.settings_locations_panel.could_not_save_the_location'),
    form: true,
  });
}

export function useDeleteLocation() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.delete<{ data: { locations: SettingsLocation[] } }>(apiUrl(`${SETTINGS}/locations`, id))).data,
    invalidates: refreshArea,
    success: t('physio.settings_locations_panel.location_deleted'),
    failure: t('physio.settings_locations_panel.location_delete_failed'),
  });
}

export function useSetDefaultLocation(reminders: boolean) {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.post<{ data: { locations: SettingsLocation[] } }>(`${apiUrl(`${SETTINGS}/locations`, id)}/default`)).data,
    invalidates: refreshArea,
    success: () => ({
      title: t('physio.settings_locations_panel.default_location_updated'),
      body: reminders ? t('physio.settings_locations_panel.default_location_updated_body_reminders') : t('physio.settings_locations_panel.default_location_updated_body'),
      status: 'success',
    }),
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
    mutationFn: async (enabled: boolean) => {
      try {
        return (await api.put<{ data: { library_enabled: boolean } }>(`${SETTINGS}/library`, { enabled })).data;
      } catch (error) {
        // Throttled: the failure toast shows this message instead of the server's.
        if (isAxiosError(error) && error.response?.status === 429) error.response.data = { message: t('physio.settings_exercises_tab.too_many_requests') };
        throw error;
      }
    },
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
        ? (await api.put<{ data: { rows: SettingsCategory[] } }>(apiUrl(url, id), { name })).data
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
    mutationFn: async (id: string) => (await api.delete<{ data: { rows: SettingsCategory[] } }>(apiUrl(`${SETTINGS}/categories`, id))).data,
    invalidates: refreshArea,
    success: t('physio.settings_categories_tab.category_deleted'),
    failure: t('physio.settings_categories_tab.could_not_delete_the_category'),
  });
}

export function useSaveReminders() {
  return useApiMutation({
    mutationFn: async (fields: ReminderFields) => (await api.put<Saved>(`${SETTINGS}/reminders`, fields)).data,
    invalidates: refreshArea,
    success: () => ({ title: t('physio.settings_reminders_tab.reminder_settings_saved'), body: t('physio.settings_reminders_tab.reminder_settings_saved_body'), status: 'success' }),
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
    success: () => ({ title: t('physio.settings_booking_tab.booking_link_reset'), body: t('physio.settings_booking_tab.booking_link_reset_body'), status: 'success' }),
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
  return useApiMutation({
    mutationFn: async (fields: BookingBlockFields) => (await api.post<{ data: BookingBlockPreview }>(`${BOOKING}/blocks/preview`, fields)).data.data,
    success: null,
    failure: t('physio.settings_booking_tab.could_not_add_time_off'),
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

/** "Unblock" on the blocked numbers list (PhysioBookingSettingsController::unblockNumber). */
export function useUnblockBookingNumber() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.delete<{ data: { blocked_numbers: BookingBlockedNumber[] } }>(apiUrl(`${BOOKING}/blocked-numbers`, id))).data,
    invalidates: refreshArea,
    success: t('physio.settings_booking_tab.number_unblocked'),
    failure: t('physio.settings_booking_tab.could_not_unblock_number'),
  });
}

export function useRemoveBookingBlock() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.delete<{ data: { blocks: BookingBlock[] } }>(apiUrl(`${BOOKING}/blocks`, id))).data,
    invalidates: refreshArea,
    success: t('physio.settings_booking_tab.time_off_removed'),
    failure: t('physio.settings_booking_tab.could_not_remove_time_off'),
  });
}
