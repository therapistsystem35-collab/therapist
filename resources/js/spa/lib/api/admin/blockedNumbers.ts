import { useQuery } from '@tanstack/react-query';
import { api } from '../client';
import { apiUrl } from '../url';
import { useApiMutation } from '../mutation';
import { t } from '../../i18n/t';
import type { BlockedNumberData, BlockedNumbersData } from '../generated/api';

/** Admin blocklist of online booking (AdminBookingBlockedNumbersController). Ids are EncryptedId strings. */
export type BlockedNumberRow = BlockedNumberData;
export type BlockedNumbersPayload = { data: BlockedNumbersData };
export type BlockNumberFields = { phone: string; therapist_id: string; reason: string };

const PATH = '/admin/blocked-numbers';
const KEY = ['admin', 'blocked-numbers'] as const;

export function useBlockedNumbers() {
  return useQuery({ queryKey: KEY, queryFn: async ({ signal }) => (await api.get<BlockedNumbersPayload>(PATH, { signal })).data.data });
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
