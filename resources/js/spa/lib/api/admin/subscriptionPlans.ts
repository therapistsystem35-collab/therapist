import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { Created, Deleted, Option, PageMeta, Updated } from '../types';

/**
 * Admin subscription plans, add-ons and plan discounts: /api/admin/subscription-plans/*
 * (AdminSubscriptionPlanController, AdminPlanDetailsController, Resources in
 * app/Http/Resources/Admin/SubscriptionPlans). Every write refreshes the whole area.
 */

/** The plan's feature levers (SubscriptionPlanFeatureCatalog::normalizeForForm). */
export type PlanFeatures = {
  automation_enabled: boolean;
  analytics_exports_enabled: boolean;
  document_exports_enabled: boolean;
  analytics_metrics: string[];
};

/** What the plan form draws from the server: field limits, the metric list, metric pairs, a new plan's features. */
export type PlanFeatureCatalog = {
  metrics: Array<{ key: string; label: string }>;
  dependency_pairs: Array<[string, string]>;
  defaults: PlanFeatures;
  constraints: {
    name_min: number;
    name_max: number;
    desc_max: number;
    price_min: number;
    price_lt: number;
    max_patients_lt: number;
    max_storage_gb_max: number;
    duration_days_min: number;
    duration_days_max: number;
  };
};

/** The plan form's values (SubscriptionPlanFormMapper::planToRowPayload without the id). */
export type PlanEdit = {
  name: string;
  price: string;
  max_patients: number;
  max_storage_gb: number;
  desc: string;
  is_active: boolean;
  has_1_month: boolean;
  has_12_month: boolean;
  duration_days: number | null;
  features: PlanFeatures;
};

/** A new plan: both billing periods off, the features the server says a new plan starts with. */
export const blankPlan = (features?: PlanFeatures): PlanEdit => ({
  name: '', price: '', max_patients: 100, max_storage_gb: 1, desc: '', is_active: true, has_1_month: false, has_12_month: false, duration_days: null,
  features: features ?? { automation_enabled: false, analytics_exports_enabled: false, document_exports_enabled: true, analytics_metrics: [] },
});

export type PlanCard = {
  id: string;
  name: string;
  desc: string;
  price_label: string;
  storage_label: string;
  max_patients: number;
  is_active: boolean;
  has_1_month: boolean;
  has_12_month: boolean;
  edit: PlanEdit;
};

export type Addon = { id: string; name: string; addon_key: string; is_active: boolean; price: string; price_label: string };

export type PlanList = { data: PlanCard[]; meta: { has_any: boolean; feature_catalog: PlanFeatureCatalog }; addons: Addon[] };

export type PreviewPeriod = {
  /** The billing period in months this pricing is for; its totals and label always travel together. */
  months?: number;
  available: boolean;
  has_discount: boolean;
  base_total_label: string;
  discounted_total_label: string;
  discount?: { label: string; expiry_label: string } | null;
};

export type PreviewPlan = {
  id: string;
  name: string;
  desc: string;
  monthly_price_label: string;
  max_patients: number;
  max_storage_label: string;
  periods: Record<string, PreviewPeriod>;
};

export type PlanPreview = { periods: number[]; plans: PreviewPlan[] };

export type SubscriptionRow = {
  therapist_name: string;
  therapist_email: string;
  plan_name: string;
  total_price: string;
  discount: string;
  created_at: string;
  cancelled_at: string;
  notes: string;
};

export type DiscountRow = {
  id: string;
  type: string;
  type_label: string;
  value: string;
  is_active: boolean;
  status_label: string;
  billing_periods: string;
  expiry_date: string;
  is_expired: boolean;
  created_at: string;
};

export type PlanDetails = {
  id: string;
  name: string;
  price_label: string;
  is_active: boolean;
  max_patients: number;
  storage_label: string;
  billing_periods: string;
  desc: string;
  can_delete: boolean;
  edit: PlanEdit;
  subscriptions: SubscriptionRow[];
  discounts: DiscountRow[];
  meta: {
    feature_catalog: PlanFeatureCatalog;
    discount_constraints: { value_min: number; percentage_max: number; fixed_max: number };
    discount_total: number;
    has_active_discount: boolean;
    discount_types: Option[];
    subscriptions: PageMeta;
  };
};

export type DiscountForm = {
  discount_type: string;
  discount_value: string;
  is_active: boolean;
  expiry_date: string;
  has_1_month: boolean;
  has_12_month: boolean;
};

const BASE = '/admin/subscription-plans';
const planUrl = (planId: string) => apiUrl(BASE, planId);
const refreshArea = [queryKeys.admin.subscriptionPlansRoot] as const;

export function useSubscriptionPlans(filters: { status: string; billing: string }) {
  return useQuery({
    queryKey: queryKeys.admin.subscriptionPlans(filters.status, filters.billing),
    queryFn: async () => (await api.get<PlanList>(BASE, { params: filters })).data,
    placeholderData: keepPreviousData,
  });
}

export function useSubscriptionPlanPreview() {
  return useQuery({
    queryKey: queryKeys.admin.subscriptionPlanPreview,
    queryFn: async () => (await api.get<{ data: PlanPreview }>(`${BASE}/preview`)).data.data,
  });
}

export function usePlanDetails(planId: string, filters: { type: string; status: string; subscriptionsPage: number }) {
  return useQuery({
    queryKey: queryKeys.admin.planDetails(planId, filters.type, filters.status, filters.subscriptionsPage),
    enabled: planId !== '',
    queryFn: async () => (await api.get<{ data: PlanDetails }>(`${planUrl(planId)}/details`, {
      params: { type: filters.type, status: filters.status, subscriptions_page: filters.subscriptionsPage },
    })).data.data,
    // Keep the rows while a filter or page loads, but never another plan's.
    placeholderData: (previous, previousQuery) => (previousQuery?.queryKey.includes(planId) ? previous : undefined),
  });
}

/** Creates a plan, or updates the plan `id` when there is one. */
export function useSavePlan() {
  return useApiMutation({
    mutationFn: async ({ id, ...fields }: PlanEdit & { id?: string }) => (id
      ? (await api.put<Updated>(planUrl(id), fields)).data
      : (await api.post<Created>(BASE, fields)).data),
    invalidates: refreshArea,
    success: ({ id }) => (id ? t('admin.subscription_plans.toasts.plan_updated') : t('admin.subscription_plans.toasts.plan_created')),
    failure: t('admin.subscription_plans.toasts.plan_save_failed'),
    form: true,
  });
}

export function useDeletePlan(planId: string) {
  return useApiMutation({
    mutationFn: async () => (await api.delete<Deleted>(planUrl(planId))).data,
    invalidates: refreshArea,
    success: t('admin.subscription_plans.toasts.plan_deleted'),
    failure: t('admin.subscription_plans.toasts.plan_delete_failed'),
  });
}

export type AddonForm = { price: string; is_active: boolean };

export function useUpdateAddon() {
  return useApiMutation({
    mutationFn: async ({ id, ...fields }: AddonForm & { id: string }) =>
      (await api.put<Updated>(apiUrl(`${BASE}/addons`, id), fields)).data,
    invalidates: refreshArea,
    success: t('admin.subscription_plans.toasts.addon_updated'),
    failure: t('admin.subscription_plans.toasts.addon_update_failed'),
    form: true,
  });
}

export function useCreateDiscount(planId: string) {
  return useApiMutation({
    mutationFn: async (fields: DiscountForm) => (await api.post<Created>(`${planUrl(planId)}/discounts`, fields)).data,
    invalidates: refreshArea,
    success: t('admin.subscription_plans.toasts.discount_created'),
    failure: t('admin.subscription_plans.toasts.discount_create_failed'),
    form: true,
  });
}

/** Flips one discount on or off. */
export function useToggleDiscount(planId: string) {
  return useApiMutation({
    mutationFn: async (row: DiscountRow) =>
      (await api.patch<Updated>(apiUrl(planUrl(planId), 'discounts', row.id), { is_active: !row.is_active })).data,
    invalidates: refreshArea,
    success: (row) => (row.is_active
      ? t('admin.subscription_plans.toasts.discount_deactivated')
      : t('admin.subscription_plans.toasts.discount_activated')),
    failure: t('admin.subscription_plans.toasts.discount_update_failed'),
  });
}
