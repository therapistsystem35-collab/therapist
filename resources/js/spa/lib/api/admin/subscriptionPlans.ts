import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { Created, Deleted, Updated } from '../types';
import type {
  AddonCatalogData,
  PlanDiscountRowData,
  PlanEditData,
  PlanEditFeaturesData,
  PlanFeatureCatalogData,
  PlanPeriodData,
  PlanPreviewCardData,
  PlanSubscriptionRowData,
  AdminPlanCardData,
  SubscriptionPlanDetailsData,
  SubscriptionPlanListMetaData,
  SubscriptionPlanPreviewData,
} from '../generated/api';

/**
 * Admin subscription plans, add-ons and plan discounts: /api/admin/subscription-plans/*
 * (AdminSubscriptionPlanController, AdminPlanDetailsController, Resources in
 * app/Http/Resources/Admin/SubscriptionPlans). Every write refreshes the whole area.
 */

/** The plan's feature levers (SubscriptionPlanFeatureCatalog::normalizeForForm). */
export type PlanFeatures = PlanEditFeaturesData;

/** What the plan form draws from the server: field limits, the metric list, metric pairs, a new plan's features. */
export type PlanFeatureCatalog = Omit<PlanFeatureCatalogData, 'dependency_pairs' | 'constraints'> & {
  dependency_pairs: Array<[string, string]>;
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
export type PlanEdit = PlanEditData;

/** A new plan: both billing periods off, the features the server says a new plan starts with. */
export const blankPlan = (features?: PlanFeatures): PlanEdit => ({
  name: '', price: '', max_patients: 100, max_storage_gb: 1, desc: '', is_active: true, has_1_month: false, has_12_month: false, duration_days: null, is_free_trial: false,
  features: features ?? { automation_enabled: false, analytics_exports_enabled: false, document_exports_enabled: true, online_booking_enabled: false, analytics_metrics: [] },
});

export type PlanCard = AdminPlanCardData;

export type Addon = AddonCatalogData;

export type PlanList = { data: PlanCard[]; meta: Omit<SubscriptionPlanListMetaData, 'feature_catalog'> & { feature_catalog: PlanFeatureCatalog }; addons: Addon[] };

/** A plan's price for one billing period. */
export type PreviewPeriod = PlanPeriodData;

/** `periods` is keyed by billing period in months ("1", "12"). */
export type PreviewPlan = PlanPreviewCardData;

export type PlanPreview = SubscriptionPlanPreviewData;

export type SubscriptionRow = PlanSubscriptionRowData;

export type DiscountRow = PlanDiscountRowData;

export type PlanDetails = Omit<SubscriptionPlanDetailsData, 'meta'> & {
  meta: Omit<SubscriptionPlanDetailsData['meta'], 'feature_catalog' | 'discount_constraints'> & {
    feature_catalog: PlanFeatureCatalog;
    discount_constraints: { value_min: number; percentage_max: number; fixed_max: number };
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
    queryFn: async ({ signal }) => (await api.get<PlanList>(BASE, { params: filters, signal })).data,
    placeholderData: keepPreviousData,
  });
}

export function useSubscriptionPlanPreview() {
  return useQuery({
    queryKey: queryKeys.admin.subscriptionPlanPreview,
    queryFn: async ({ signal }) => (await api.get<{ data: PlanPreview }>(`${BASE}/preview`, { signal })).data.data,
  });
}

export function usePlanDetails(planId: string, filters: { type: string; status: string; subscriptionsPage: number }) {
  return useQuery({
    queryKey: queryKeys.admin.planDetails(planId, filters.type, filters.status, filters.subscriptionsPage),
    enabled: planId !== '',
    queryFn: async ({ signal }) => (await api.get<{ data: PlanDetails }>(`${planUrl(planId)}/details`, {
      params: { type: filters.type, status: filters.status, subscriptions_page: filters.subscriptionsPage },
      signal,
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
