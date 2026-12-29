import type { BookingSettingsPayload, SettingsLocation, SettingsPayload } from '../../../lib/api/physio/settings';

/*
 * Settings tests only: the payloads of GET /api/physio/settings (PhysioSettingsResource) and
 * GET /api/physio/settings/booking (BookingSettingsResource).
 */

export const SETTINGS_TABS = [
  { key: 'profile', label: 'Profile', hint: 'Name and contact' },
  { key: 'practice', label: 'Practice', hint: 'Locations and billing' },
  { key: 'booking', label: 'Booking', hint: 'Online appointments' },
  { key: 'reminders', label: 'Reminders', hint: 'WhatsApp messages' },
  { key: 'exercises', label: 'Exercises', hint: 'Default library' },
  { key: 'categories', label: 'Categories', hint: 'Income and expenses' },
  { key: 'security', label: 'Security', hint: 'Password and devices' },
];

export const PHONE_COUNTRIES = [{ iso: 'LB', name: 'Lebanon', dial: '961', label: 'Lebanon +961', example: '+961 12 345 678', flag: '' }];

export function settingsLocation(id: string, name: string, extra: Partial<SettingsLocation> = {}): SettingsLocation {
  return { id, name, address: 'Hamra Street, Beirut', phone: '+9611234567', maps_url: '', latitude: '', longitude: '', is_default: false, map_url: null, ...extra };
}

export function settingsPayload(extra: Partial<SettingsPayload> = {}): SettingsPayload {
  return {
    section: 'profile',
    tabs: SETTINGS_TABS,
    profile: { first_name: 'Maya', middle_name: '', last_name: 'Saab', email: 'maya@example.test', phone: '+96170123456', gender: 'female' },
    photo_url: null,
    initials: 'MS',
    currency: 'USD',
    lbp_rate: '89,500',
    timezone: 'Asia/Beirut',
    timezones: { 'Asia/Beirut': 'Beirut (UTC+2)', 'Asia/Dubai': 'Dubai (UTC+4)' },
    storage: null,
    locations: [],
    devices: [],
    library_enabled: true,
    reminders_enabled: true,
    reminders: { mode: 'relative', time: '18:00', display_name: 'Dr. Maya', timezone_label: 'Beirut (UTC+2)', preview: { sample_date: 'Nov 22, 2026', sample_time: '2:30 PM', sample_date_ar: '22 تشرين الثاني 2026', sample_time_ar: '2:30 م', therapist_name: 'Dr. Maya', locations: [] } },
    booking_enabled: true,
    booking_paused: false,
    phone_countries: PHONE_COUNTRIES,
    ...extra,
  };
}

export function bookingSettings(extra: Partial<BookingSettingsPayload> = {}): BookingSettingsPayload {
  return {
    form: { enabled: true, new_duration_min: 60, returning_duration_min: 45, buffer_min: 10, min_notice_hours: 12, horizon_days: 30, cancel_cutoff_hours: 24, max_upcoming_per_phone: 2, notify_email: true, max_patient_changes: 2 },
    link: { url: 'https://theralink.test/book/maya', display: 'theralink.test/book/maya' },
    locations: [{ id: 'loc1', name: 'Hamra Clinic', address: 'Hamra Street', offered: true, capacity: 1, new_duration_min: null, returning_duration_min: null, min_notice_hours: null, daily_cap: null }],
    hours: { loc1: { '1': [{ start: '10:00', end: '14:00' }] } },
    blocks: [],
    blocked_numbers: [],
    page_status: { state: 'live', tone: 'success', text: 'Patients can book you online.', link_label: 'Open page', month_line: '12 bookings this month', month: { visits: 38, bookings: 12, waiting: 2, declined: 1, conversion: 32, sources: [{ key: 'instagram', visits: 20 }, { key: 'facebook', visits: 3 }, { key: 'direct', visits: 12 }] }, paused: false, next_available: null },
    ...extra,
  };
}
