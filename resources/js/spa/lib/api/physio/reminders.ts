import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { api } from '../client';
import { queryKeys } from '../queryKeys';
import type { RangePageMeta } from '../types';

/**
 * The therapist's WhatsApp reminders log (/api/physio/reminders; PhysioRemindersController, props from
 * TherapistReminderPagePresenter). Read only. A plan without reminders answers `locked: true` and no rows.
 */

export type ReminderLabel = 'scheduled' | 'sent' | 'delivered' | 'read' | 'not_delivered' | 'no_confirmation';

export type ReminderTab = 'upcoming' | 'past';

export type ReminderRange = '7' | '30' | 'all';

/** One step of the four-step tracker (Scheduled, Sent, Delivered, Read). `time` only on a reached step. */
export type ReminderStep = {
  key: string;
  label: string;
  reached: boolean;
  time: string | null;
  problem: boolean;
  waiting: boolean;
};

/** One reminder. `patient_id` is an EncryptedId, set only while the patient is still the therapist's own. */
export type ReminderRow = {
  key: string;
  patient_name: string;
  patient_id: string | null;
  appointment: string;
  appointment_time: string;
  location: string;
  label: ReminderLabel;
  hint: string | null;
  steps: ReminderStep[];
  progress: number;
  latest_event: string | null;
  /** Upcoming only: the appointment day the row is grouped under, and its heading. */
  day_key: string | null;
  day_label: string | null;
  /** Upcoming Scheduled only: when the reminder goes out. */
  sends_at: string | null;
};

/** A status filter button. `value` '' is All; `count` is null for Upcoming's All. */
export type ReminderFilter = { value: '' | ReminderLabel; count: number | null; active: boolean; tone: 'danger' | 'warning' | null };

export type RemindersLocked = { locked: true; upgrade_plan: string | null };

export type RemindersPage = {
  locked: false;
  paused: boolean;
  tab: ReminderTab;
  status: '' | ReminderLabel;
  range: ReminderRange | null;
  rows: ReminderRow[];
  meta: RangePageMeta;
  filters: ReminderFilter[];
  ranges: { value: ReminderRange; active: boolean }[];
  range_limited: boolean;
  empty_state: 'search' | 'filter' | 'range' | ReminderTab;
};

export type RemindersFilters = { tab: ReminderTab; q: string; status: string; range: string; page: number };

export function usePhysioReminders(filters: RemindersFilters) {
  return useQuery({
    queryKey: queryKeys.physio.reminders(filters),
    queryFn: async () =>
      (
        await api.get<{ data: RemindersLocked | RemindersPage }>('/physio/reminders', {
          params: {
            tab: filters.tab,
            q: filters.q || undefined,
            status: filters.status || undefined,
            range: filters.tab === 'past' && filters.range !== '' ? filters.range : undefined,
            page: filters.page > 1 ? filters.page : undefined,
          },
        })
      ).data.data,
    placeholderData: keepPreviousData,
  });
}
