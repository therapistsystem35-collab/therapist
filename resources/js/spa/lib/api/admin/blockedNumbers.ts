import { useQuery } from '@tanstack/react-query';
import { api } from '../client';
import { apiUrl } from '../url';
import { useApiMutation } from '../mutation';
import { t } from '../../i18n/t';

/** Admin blocklist of online booking (AdminBookingBlockedNumbersController). Ids are EncryptedId strings. */
export type BlockedNumberRow = { id: string; number: string; reason: string; therapist: string | null; blocked_by: string; blocked_at: string };
export type BlockedNumbersPayload = { data: { numbers: BlockedNumberRow[]; therapists: { id: string; name: string }[] } };
export type BlockNumberFields = { phone: string; therapist_id: string; reason: string };

const PATH = '/admin/blocked-numbers';
const KEY = ['admin', 'blocked-numbers'] as const;

export function useBlockedNumbers() {
  return useQuery({ queryKey: KEY, queryFn: async () => (await api.get<BlockedNumbersPayload>(PATH)).data.data });
}

export function useBlockNumber() {
  return useApiMutation({
    mutationFn: async (fields: BlockNumberFields) => (await api.post<{ data: { added: boolean } }>(PATH, fields)).data.data,
    invalidates: [KEY],
    success: (_fields, data: { added: boolean }) => ({ title: t(data.added ? 'admin.blocked_numbers.added' : 'admin.blocked_numbers.already'), status: data.added ? 'success' : 'info' }),
    failure: t('admin.blocked_numbers.could_not_block'),
    form: true,
  });
}

export function useUnblockNumber() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.delete<{ data: { removed: boolean } }>(apiUrl(PATH, id))).data.data,
    invalidates: [KEY],
    success: t('admin.blocked_numbers.removed'),
    failure: t('admin.blocked_numbers.could_not_unblock'),
  });
}
