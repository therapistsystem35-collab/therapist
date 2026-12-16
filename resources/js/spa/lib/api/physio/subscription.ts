import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import type { NumberedPageMeta, Option } from '../types';

/**
 * Physio subscription page: the account, usage and plans, the history, checkout and cancel
 * (/api/physio/subscription*; PhysioSubscriptionController). Resources in
 * app/Http/Resources/Physio/Subscription. Checkout and cancel refresh the whole area.
 *
 * A refused checkout or cancel (purchases off, renewal locked, …) fails with the reason. A checkout
 * refused because another payment is open also carries the link to continue it.
 */

/** A discount as the plan period and the plan card carry it (SubscriptionPlanPreviewService). */
export type PlanPeriodDiscount = { label: string; expiry_date: string | null; expiry_label: string };

export type PlanPeriod = {
  available: boolean;
  months: number;
  period_label: string;
  has_discount: boolean;
  discount: PlanPeriodDiscount | null;
  base_total: number;
  base_total_label: string;
  discounted_total: number;
  discounted_total_label: string;
  base_display_total: number;
  base_display_label: string;
  discounted_display_total: number;
  discounted_display_label: string;
  supporting_price_label: string;
};

export type SubscriptionPlan = {
  id: string;
  name: string;
  desc: string;
  tier: 'starter' | 'basic' | 'other';
  monthly_price: number;
  monthly_price_label: string;
  max_patients: number;
  max_storage_mb: number;
  max_storage_label: string;
  is_active: boolean;
  /** The therapist's own plan. Ids are encrypted afresh on every read, so they cannot be compared. */
  is_current: boolean;
  /** The exact end date a payment confirmed now would give, keyed by billing period in months. */
  new_ends_at: Record<string, string>;
  /** The period is added to the old end date (before it, or in the grace). */
  adds_to_current_end: boolean;
  periods: Record<string, PlanPeriod>;
  active_discount: (PlanPeriodDiscount & { periods: number[]; periods_label: string }) | null;
  features: { text: string; tone: 'ok' | 'unavailable' | 'highlight' }[];
};

export type SubscriptionCurrentPlan = {
  plan_name: string;
  duration_months: number | null;
  duration_label: string;
  total_price_label: string;
  display_price_label: string;
  supporting_price_label: string;
  status_label: string;
  registered_at_label: string;
  max_patients: number | null;
  max_storage_label: string | null;
};

export type SubscriptionAccount = {
  has_active_subscription: boolean;
  /** ISO 8601 with offset, null when the account never had a term. */
  subscription_ends_at: string | null;
  subscription_ends_at_label: string | null;
  days_remaining: number | null;
  can_cancel_subscription: boolean;
  is_cancelled_grace_period: boolean;
  cancellation_grace_ends_at_label: string;
  /** "Jul 17, 2026" while the running plan locks renewal, else null. */
  renewal_opens_at_label: string | null;
  /** "6:00 PM": renewal opens to the minute. */
  renewal_opens_at_time_label: string | null;
  /** Days from an admin with no plan record: show the end date, not "no plan". */
  admin_granted: boolean;
  current_plan_id: string | null;
  current_plan_name: string | null;
  current_plan: SubscriptionCurrentPlan | null;
};

type UsageSide = { is_unlimited: boolean; used_label: string; max_label: string; summary_label: string; percent: number | null };

export type PatientsUsage = UsageSide & { used: number; max: number | null };

export type StorageUsage = UsageSide & { used_bytes: number; max_mb: number | null };

export type UsageTrend = { labels: string[]; values: number[]; has_data: boolean };

/** PhysioSubscriptionResource. */
export type SubscriptionOverview = {
  plans_purchase_enabled: boolean;
  subscribe_locked: boolean;
  subscribe_locked_message: string;
  account: SubscriptionAccount;
  usage: { patients: PatientsUsage; storage: StorageUsage };
  trends: { from: string; to: string; patients: UsageTrend; storage: UsageTrend };
  patient_capacity: { base: number | null; extra: number; effective: number | null; label: string };
  periods: number[];
  plans: SubscriptionPlan[];
  maximum_yearly_saving: number;
  contact_url: string;
  /** The result of a Whish payment, sent once. */
  whish_flash: { type: string; message: string } | null;
  /** `contact`: online payment is not available, so nothing may start a checkout. */
  checkout_mode: 'whish' | 'demo' | 'contact';
};

export type SubscriptionHistoryRow = {
  id: string;
  record_type: 'subscription' | 'validity_days';
  plan_name: { text: string; title: string };
  duration: string;
  total_price: string;
  discount: { text: string; title: string };
  /** `Y-m-d H:i`, or `—` (subscription rows only). */
  cancelled_at?: string;
  status_label: string;
  status_variant: 'success' | 'info' | 'gray' | 'danger';
  has_notes: boolean;
  notes_full: string;
  /** `Y-m-d` and `H:i` joined by a no-break space, or `—` when the record has no timestamp. */
  created_at: string;
  date_label: string | null;
  time_label: string | null;
  /** The PDF receipt of a confirmed payment. */
  receipt_url?: string | null;
};

/** SubscriptionHistoryResource. */
export type SubscriptionHistory = { rows: SubscriptionHistoryRow[]; total: number; history_total: number; dates: Option[]; meta: NumberedPageMeta };

export type SubscriptionHistoryFilters = { page: number; order: string; date: string; recordType: string };

export type ThankYou = { planName: string; periodLabel: string; totalLabel: string; endsAtLabel: string };

const BASE = '/physio/subscription';
// `me` carries the read-only flag, so a renewal gives full access back at once.
const refreshArea = [queryKeys.physio.subscriptionRoot, queryKeys.me] as const;

export function useSubscriptionOverview() {
  return useQuery({
    queryKey: queryKeys.physio.subscription,
    queryFn: async () => (await api.get<{ data: SubscriptionOverview }>(BASE)).data.data,
  });
}

export function useSubscriptionHistory({ page, order, date, recordType }: SubscriptionHistoryFilters, enabled: boolean) {
  return useQuery({
    queryKey: queryKeys.physio.subscriptionHistory(page, order, date, recordType),
    enabled,
    queryFn: async () => (await api.get<{ data: SubscriptionHistory }>(`${BASE}/history`, { params: { page, order, date, record_type: recordType } })).data.data,
    placeholderData: keepPreviousData,
  });
}

export type PaymentInProgress = { message: string; collectUrl: string };

/** True when the server refused the checkout itself (422), as opposed to a failed request. */
export function isRefusal(error: unknown): boolean {
  return isAxiosError(error) && error.response?.status === 422;
}

/** The open payment a refused checkout points to (PaymentInProgressResource), null for any other failure. */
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
