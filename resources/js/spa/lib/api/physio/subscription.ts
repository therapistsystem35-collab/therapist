import { keepPreviousData, useQuery } from '@tanstack/react-query';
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
 * A refused checkout or cancel (purchases off, renewal locked, …) fails with the reason.
 */

export type PlanPeriod = {
  available?: boolean;
  has_discount?: boolean;
  discount?: { label?: string; expiry_label?: string } | null;
  base_total_label?: string;
  discounted_total_label?: string;
  base_display_label?: string;
  discounted_display_label?: string;
  base_display_total?: number;
  discounted_display_total?: number;
  base_total?: number;
  discounted_total?: number;
  supporting_price_label?: string;
};

export type SubscriptionPlan = {
  id: string;
  name: string;
  desc?: string | null;
  tier: 'starter' | 'basic' | 'other';
  max_patients: number;
  max_storage_label: string;
  periods: Record<string, PlanPeriod>;
  active_discount?: { label?: string; periods_label?: string } | null;
  features: { text: string; tone: 'ok' | 'unavailable' | 'highlight' }[];
};

export type SubscriptionAccount = {
  has_active_subscription: boolean;
  subscription_ends_at_label: string | null;
  days_remaining: number | null;
  can_cancel_subscription: boolean;
  is_cancelled_grace_period: boolean;
  cancellation_grace_ends_at_label: string;
  current_plan_id: string | null;
  current_plan_name: string | null;
  current_plan: {
    plan_name: string;
    duration_months: number | null;
    display_price_label: string;
    supporting_price_label: string;
  } | null;
};

export type UsageSide = { summary_label: string; percent: number | null; is_unlimited: boolean; used_label: string; used?: number; used_bytes?: number };

/** PhysioSubscriptionResource. */
export type SubscriptionOverview = {
  plans_purchase_enabled: boolean;
  subscribe_locked: boolean;
  subscribe_locked_message: string;
  account: SubscriptionAccount;
  usage: { patients: UsageSide; storage: UsageSide };
  trends: { patients: { values: number[] } };
  patient_capacity: { base: number | null; extra: number };
  periods: number[];
  plans: SubscriptionPlan[];
  maximum_yearly_saving: number;
  contact_url: string;
  whish_flash: { type: string; message: string } | null;
};

export type SubscriptionHistoryRow = {
  id: string;
  record_type: string;
  plan_name: { text: string; title: string };
  duration: string;
  total_price: string;
  discount: { text: string; title: string };
  status_label: string;
  status_variant: string;
  has_notes: boolean;
  notes_full: string;
  date_label: string | null;
  time_label: string | null;
};

/** SubscriptionHistoryResource. */
export type SubscriptionHistory = { rows: SubscriptionHistoryRow[]; total: number; history_total: number; dates: Option[]; meta: NumberedPageMeta };

export type SubscriptionHistoryFilters = { page: number; order: string; date: string; recordType: string };

export type ThankYou = { planName: string; periodLabel: string; totalLabel: string; endsAtLabel: string };

const BASE = '/physio/subscription';
const refreshArea = [queryKeys.physio.subscriptionRoot] as const;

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
