import type { SettingsTab } from '../../../lib/api/physio/settings';

export const WEEKDAYS = [
  ['1', 'Monday'],
  ['2', 'Tuesday'],
  ['3', 'Wednesday'],
  ['4', 'Thursday'],
  ['5', 'Friday'],
  ['6', 'Saturday'],
  ['0', 'Sunday'],
] as const;

export function resolveTab(section: string | null, tabs: SettingsTab[]): string {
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
