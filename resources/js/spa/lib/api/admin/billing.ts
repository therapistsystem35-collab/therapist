import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { NamedOption, PageMeta, Updated } from '../types';
import type { PaymentRowData, PaymentStatsData, WhishIntentData, WhishIntentDetailData, WhishPayPageData } from '../generated/api';

/**
 * Admin billing and the Whish Pay test page: /api/admin/billing, /api/admin/whish-pay (AdminBillingController,
 * AdminWhishPayController; Resources in app/Http/Resources/Admin/Billing). Every write refreshes the whole area.
 */

/** PaymentTableRowFormatter::formatAdminRow; `*_title` is the full text when the shown one is cut. */
/** `*_title` is the full text when the shown text was shortened, else ''. */
export type Payment = PaymentRowData;

export type PaymentList = {
  data: Payment[];
  stats: PaymentStatsData;
  meta: PageMeta & { unfiltered: number };
  plans: NamedOption[];
};

export type PaymentFilters = { search: string; status: string; plan: string; order: string; page: number };

export type WhishIntent = WhishIntentData;

export type WhishIntentDetail = WhishIntentDetailData;

/** `review`: payments that still need a person. */
export type WhishPayPage = WhishPayPageData;

const refreshArea = [queryKeys.admin.billingRoot] as const;

export function usePayments(filters: PaymentFilters) {
  return useQuery({
    queryKey: queryKeys.admin.billing(filters),
    queryFn: async ({ signal }) => (await api.get<PaymentList>('/admin/billing', { params: filters, signal })).data,
    placeholderData: keepPreviousData,
  });
}

export function useUpdatePaymentAmount() {
  return useApiMutation({
    mutationFn: async ({ id, amount }: { id: string; amount: string }) =>
      (await api.put<Updated>(apiUrl('/admin/billing/payments', id), { amount })).data,
    invalidates: refreshArea,
    success: t('admin.billing.payment_amount_updated'),
    failure: t('admin.billing.could_not_update_the_amount'),
    form: true,
  });
}

/** With no `externalId` the server selects the newest intent (or the one the Whish return flash names). */
export function useWhishPay(externalId: string) {
  return useQuery({
    queryKey: queryKeys.admin.whishPay(externalId),
    queryFn: async ({ signal }) => (await api.get<{ data: WhishPayPage }>('/admin/whish-pay', {
      params: externalId !== '' ? { external_id: externalId } : {},
      signal,
    })).data.data,
  });
}

/** Starts the $1 test charge. A failure (422 on `checkout`) has still recorded an intent: the newest one. */
export function useStartWhishTestCheckout() {
  return useApiMutation({
    mutationFn: async () =>
      (await api.post<{ data: { external_id: string; collect_url: string } }>('/admin/whish-pay/test-checkout')).data.data,
    invalidates: refreshArea,
    success: (_variables, result) => (result.collect_url !== ''
      ? t('admin.whish_pay.redirecting_to_whish')
      : { title: t('admin.whish_pay.whish_checkout_failed'), body: t('admin.whish_pay.whish_did_not_return_a_collect_url'), status: 'danger' }),
    failure: t('admin.whish_pay.whish_checkout_failed'),
  });
}

export function useRefreshWhishIntent() {
  return useApiMutation({
    mutationFn: async (externalId: string) =>
      (await api.post<{ data: { external_id: string; status: string } }>(apiUrl('/admin/whish-pay/intents', externalId, 'refresh'))).data.data,
    invalidates: refreshArea,
    success: (_externalId, result) => ({ title: t('admin.whish_pay.status_refreshed'), body: t('admin.whish_pay.intent_value_is_now_value_2', { value: result.external_id, value_2: result.status }), status: 'success' }),
    failure: t('admin.whish_pay.status_refresh_failed'),
  });
}

export function useApplyWhishIntent() {
  return useApiMutation({
    mutationFn: async (externalId: string) =>
      (await api.post<{ data: { external_id: string; status: string } }>(apiUrl('/admin/whish-pay/intents', externalId, 'apply'))).data.data,
    invalidates: refreshArea,
    success: t('admin.whish_pay.payment_applied'),
    failure: t('admin.whish_pay.could_not_apply_the_payment'),
  });
}
