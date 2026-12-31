import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import type { NumberedPageMeta } from '../types';
import type {
  PatientsUsageData,
  PhysioSubscriptionData,
  PlanPeriodData,
  PlanPeriodDiscountData,
  StorageUsageData,
  SubscriptionAccountData,
  SubscriptionCurrentPlanData,
  SubscriptionHistoryData,
  SubscriptionHistoryRowData,
  SubscriptionPlanCardData,
  SubscriptionThankYouData,
  UsageTrendData,
} from '../generated/api';

/**
 * Physio subscription page: the account, usage and plans, the history, checkout and cancel
 * (/api/physio/subscription*; PhysioSubscriptionController). Shapes in
 * app/Http/Data/Physio/Subscription (types generated). Checkout and cancel refresh the whole area.
 *
 * A refused checkout or cancel (purchases off, renewal locked, …) fails with the reason. A checkout
 * refused because another payment is open also carries the link to continue it.
 */

/** A discount as the plan period and the plan card carry it (SubscriptionPlanPreviewService). */
export type PlanPeriodDiscount = PlanPeriodDiscountData;

export type PlanPeriod = PlanPeriodData;

/** `periods` and `new_ends_at` are keyed by billing period in months ("1", "12"). */
export type SubscriptionPlan = Omit<SubscriptionPlanCardData, 'tier' | 'features'> & {
  tier: 'starter' | 'basic' | 'other';
  features: { text: string; tone: 'ok' | 'unavailable' | 'highlight' }[];
};

export type SubscriptionCurrentPlan = SubscriptionCurrentPlanData;

export type SubscriptionAccount = SubscriptionAccountData;

export type PatientsUsage = PatientsUsageData;

export type StorageUsage = StorageUsageData;

export type UsageTrend = UsageTrendData;

/** `checkout_mode` `contact`: online payment is not available, so nothing may start a checkout. */
export type SubscriptionOverview = Omit<PhysioSubscriptionData, 'plans' | 'checkout_mode'> & {
  plans: SubscriptionPlan[];
  checkout_mode: 'whish' | 'demo' | 'contact';
};

/** `cancelled_at` only on subscription rows; `receipt_url` is the PDF receipt of a confirmed payment. */
export type SubscriptionHistoryRow = Omit<SubscriptionHistoryRowData, 'record_type' | 'status_variant'> & {
  record_type: 'subscription' | 'validity_days';
  status_variant: 'success' | 'info' | 'gray' | 'danger';
};

export type SubscriptionHistory = Omit<SubscriptionHistoryData, 'rows' | 'meta'> & { rows: SubscriptionHistoryRow[]; meta: NumberedPageMeta };

export type SubscriptionHistoryFilters = { page: number; order: string; date: string; recordType: string };

export type ThankYou = SubscriptionThankYouData;

const BASE = '/physio/subscription';
// `me` carries the read-only flag, so a renewal gives full access back at once.
const refreshArea = [queryKeys.physio.subscriptionRoot, queryKeys.me] as const;

export function useSubscriptionOverview() {
  return useQuery({
    queryKey: queryKeys.physio.subscription,
    queryFn: async ({ signal }) => (await api.get<{ data: SubscriptionOverview }>(BASE, { signal })).data.data,
  });
}

export function useSubscriptionHistory({ page, order, date, recordType }: SubscriptionHistoryFilters, enabled: boolean) {
  return useQuery({
    queryKey: queryKeys.physio.subscriptionHistory(page, order, date, recordType),
    enabled,
    queryFn: async ({ signal }) => (await api.get<{ data: SubscriptionHistory }>(`${BASE}/history`, { params: { page, order, date, record_type: recordType }, signal })).data.data,
    placeholderData: keepPreviousData,
  });
}

export type PaymentInProgress = { message: string; collectUrl: string };

/** True when the server refused the checkout itself (422), as opposed to a failed request. */
export function isRefusal(error: unknown): boolean {
  return isAxiosError(error) && error.response?.status === 422;
}

/** The open payment a refused checkout points to (PaymentInProgressData), null for any other failure. */
export function paymentInProgress(error: unknown): PaymentInProgress | null {
  if (!isAxiosError(error)) return null;
  const body = error.response?.data as { message?: string; data?: { payment_in_progress?: { collect_url?: string } } } | undefined;
  const collectUrl = body?.data?.payment_in_progress?.collect_url;
  return collectUrl ? { message: body?.message ?? '', collectUrl } : null;
}

/**
 * Checks out `plan` for `months`. When Whish takes the payment the browser leaves for its page and
 * the call never settles, so the button stays busy; otherwise it answers the thank-you sheet.
 */
export function useSubscribeToPlan() {
  return useApiMutation({
    mutationFn: async ({ plan, months }: { plan: SubscriptionPlan; months: number }) => {
      const answer = (await api.post<{ data: { redirect?: string; thank_you?: ThankYou } }>(BASE, { plan_id: plan.id, duration_months: months })).data.data;
      if (answer.redirect) {
        window.location.assign(answer.redirect);
        return new Promise<never>(() => undefined);
      }
      return answer.thank_you ?? null;
    },
    invalidates: refreshArea,
    success: ({ plan }) => t('physio.subscription.your_value_plan_is_now_active', { value: plan.name }),
    failure: t('physio.subscription.unable_to_complete_subscription'),
  });
}

export function useCancelSubscription() {
  return useApiMutation({
    mutationFn: async () => (await api.post<{ data: { ends_at_label: string } }>(`${BASE}/cancel`)).data.data,
    invalidates: refreshArea,
    success: t('physio.subscription.subscription_cancelled'),
    failure: t('physio.subscription.unable_to_cancel_subscription'),
  });
}
