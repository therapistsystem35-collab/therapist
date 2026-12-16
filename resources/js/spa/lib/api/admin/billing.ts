import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { NamedOption, PageMeta, Updated } from '../types';

/**
 * Admin billing and the Whish Pay test page: /api/admin/billing, /api/admin/whish-pay (AdminBillingController,
 * AdminWhishPayController; Resources in app/Http/Resources/Admin/Billing). Every write refreshes the whole area.
 */

/** PaymentTableRowFormatter::formatAdminRow; `*_title` is the full text when the shown one is cut. */
export type Payment = {
  id: string;
  therapist_id: string | null;
  therapist_name: string;
  therapist_name_title: string;
  therapist_name_full: string;
  therapist_email: string;
  therapist_email_title: string;
  therapist_initials: string;
  plan_name: string;
  plan_name_title: string;
  plan_name_full: string;
  amount: string;
  amount_raw: string;
  currency: string;
  status_label: string;
  status_variant: string;
  billing_date: string;
  invoice_number: string;
  /** Whish payments only: did the status answer state the amount and currency. */
  amount_verified?: boolean | null;
  invoice_number_title: string;
};

export type PaymentList = {
  data: Payment[];
  stats: { total_paid_formatted: string; paid_count: number; failed_count: number; outstanding_count: number };
  meta: PageMeta & { unfiltered: number };
  plans: NamedOption[];
};

export type PaymentFilters = { search: string; status: string; plan: string; order: string; page: number };

export type WhishIntent = { external_id: string; summary: string; last_error: string };

export type WhishIntentDetail = {
  external_id: string;
  status: string;
  purpose: string;
  amount_label: string;
  collect_url: string;
  last_error: string;
  payer_phone: string;
  linked_records: string;
  events: Array<{ at: string; type: string; payload_json: string }>;
  provider_response_json: string;
  /** An open admin task: money reported, no days given. */
  needs_review: boolean;
  can_apply: boolean;
  /** Null until Whish reports the payment as paid. */
  amount_verified: boolean | null;
};

export type WhishPayPage = {
  config: {
    enabled: boolean;
    configured: boolean;
    base_url: string;
    website_url: string;
    public_base_url: string;
    currency: string;
    success_callback_example: string;
  };
  flash: { type: string; message: string } | null;
  intents: WhishIntent[];
  /** Payments that still need a person. */
  review: WhishIntent[];
  selected: WhishIntentDetail | null;
};

const refreshArea = [queryKeys.admin.billingRoot] as const;

export function usePayments(filters: PaymentFilters) {
  return useQuery({
    queryKey: queryKeys.admin.billing(filters),
    queryFn: async () => (await api.get<PaymentList>('/admin/billing', { params: filters })).data,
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
    queryFn: async () => (await api.get<{ data: WhishPayPage }>('/admin/whish-pay', {
      params: externalId !== '' ? { external_id: externalId } : {},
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
