import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { api } from '../client';
import { queryKeys } from '../queryKeys';
import type { ReminderFilterData, ReminderRowData, RemindersLockedData, RemindersPageData, ReminderStepData } from '../generated/api';

/**
 * The therapist's WhatsApp reminders log (/api/physio/reminders; PhysioRemindersController, props from
 * TherapistReminderPagePresenter). Read only. A plan without reminders answers `locked: true` and no rows.
 */

export type ReminderLabel = 'scheduled' | 'sent' | 'delivered' | 'read' | 'not_delivered' | 'no_confirmation';

export type ReminderTab = 'upcoming' | 'past';

export type ReminderRange = '7' | '30' | 'all';

/** One step of the four-step tracker (Scheduled, Sent, Delivered, Read). `time` only on a reached step. */
export type ReminderStep = ReminderStepData;

/** One reminder. `patient_id` is an EncryptedId, set only while the patient is still the therapist's own. */
export type ReminderRow = Omit<ReminderRowData, 'label'> & { label: ReminderLabel };

/** A status filter button. `value` '' is All; `count` is null for Upcoming's All. */
export type ReminderFilter = Omit<ReminderFilterData, 'value' | 'tone'> & { value: '' | ReminderLabel; tone: 'danger' | 'warning' | null };

export type RemindersLocked = Omit<RemindersLockedData, 'locked'> & { locked: true };

export type RemindersPage = Omit<RemindersPageData, 'locked' | 'tab' | 'status' | 'range' | 'rows' | 'filters' | 'ranges' | 'empty_state'> & {
  locked: false;
  tab: ReminderTab;
  status: '' | ReminderLabel;
  range: ReminderRange | null;
  rows: ReminderRow[];
  filters: ReminderFilter[];
  ranges: { value: ReminderRange; active: boolean }[];
  empty_state: 'search' | 'filter' | 'range' | ReminderTab;
};

export type RemindersFilters = { tab: ReminderTab; q: string; status: string; range: string; page: number };

export function usePhysioReminders(filters: RemindersFilters) {
  return useQuery({
    queryKey: queryKeys.physio.reminders(filters),
    queryFn: async ({ signal }) =>
      (
        await api.get<{ data: RemindersLocked | RemindersPage }>('/physio/reminders', {
          params: {
            tab: filters.tab,
            q: filters.q || undefined,
            status: filters.status || undefined,
            range: filters.tab === 'past' && filters.range !== '' ? filters.range : undefined,
            page: filters.page > 1 ? filters.page : undefined,
          },
          signal,
        })
      ).data.data,
    placeholderData: keepPreviousData,
  });
}
