import type { ComponentType, SVGProps } from 'react';
import {
  BuildingOffice2Icon,
  CalendarDaysIcon,
  ChatBubbleLeftRightIcon,
  PlayCircleIcon,
  ShieldCheckIcon,
  TagIcon,
  UserCircleIcon,
} from '@heroicons/react/24/outline';
import type { PhoneCountryOption } from '../../../lib/phone';

export type Tab = { key: string; label: string; hint: string };
export type Profile = { first_name: string; middle_name: string; last_name: string; email: string; phone: string; gender: string };
export type Location = {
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
export type Device = { id: string; label: string; is_current: boolean; is_revocable: boolean };
export type Category = { id: string; name: string; isSystem: boolean; transactionCount: number };
export type SettingsPayload = {
  section: string;
  tabs: Tab[];
  profile: Profile;
  photo_url: string | null;
  initials: string;
  currency: string;
  lbp_rate: string;
  timezone: string;
  timezones: Record<string, string>;
  storage: { used_label: string; used_percent: number; status: string; used_compact: string; file_count: number; remaining_label: string } | null;
  locations: Location[];
  devices: Device[];
  library_enabled: boolean;
  reminders_enabled: boolean;
  reminders: { mode: string; time: string; display_name: string; timezone_label: string } | null;
  booking_enabled: boolean;
  phone_countries: PhoneCountryOption[];
};
export type BookingPayload = {
  form: {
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
  link: { url: string; display: string };
  locations: { id: string; name: string; address: string; offered: boolean; capacity: number }[];
  hours: Record<string, Record<string, { start: string; end: string }[]>>;
  blocks: { id: string; label: string; start_date: string | null; end_date: string | null; start_time: string | null; end_time: string | null }[];
};

export const SETTINGS_ICONS: Record<string, ComponentType<SVGProps<SVGSVGElement>>> = {
  profile: UserCircleIcon,
  practice: BuildingOffice2Icon,
  booking: CalendarDaysIcon,
  reminders: ChatBubbleLeftRightIcon,
  exercises: PlayCircleIcon,
  categories: TagIcon,
  security: ShieldCheckIcon,
};

export const WEEKDAYS = [
  ['1', 'Monday'],
  ['2', 'Tuesday'],
  ['3', 'Wednesday'],
  ['4', 'Thursday'],
  ['5', 'Friday'],
  ['6', 'Saturday'],
  ['0', 'Sunday'],
] as const;

export function resolveTab(section: string | null, tabs: Tab[]): string {
  const keys = new Set(tabs.map((tab) => tab.key));
  const mapped = ({
    account: 'profile',
    profile: 'profile',
    security: 'security',
    reminders: 'reminders',
    appointment: 'practice',
    practice: 'practice',
    locations: 'practice',
    exercises: 'exercises',
    categories: 'categories',
    booking: 'booking',
  } as Record<string, string>)[section ?? ''] ?? 'profile';
  if (keys.has(mapped)) return mapped;
  if (mapped === 'reminders') return 'practice';
  if (mapped === 'booking') return 'profile';
  return 'profile';
}

export function fieldError(errors: Record<string, string>, key: string): string {
  return errors[key] ?? '';
}
