import { Checkbox } from '@/components/common/Checkbox';
import { Field } from '@/components/common/Field';
import { Text } from '@/components/common/Text';
import { Grid } from '@/components/common/layout/layout';
import { FormSection } from '@/components/common/FormSection';
import { Input } from '@/components/common/Input';
import { Switch } from '@/components/common/Switch';
import { Textarea } from '@/components/common/Textarea';
import type { PlanEdit, PlanFeatureCatalog, PlanFeatures } from '@/lib/api/admin/subscriptionPlans';
import { t } from '@/lib/i18n/t';
import { formatCount } from './analyticsFormat';

const FEATURE_TOGGLES = ['automation_enabled', 'analytics_exports_enabled', 'document_exports_enabled', 'online_booking_enabled'] as const;

/** Combinations that save fine but leave the therapist with something broken-looking (SubscriptionPlanFeatureCatalog::coherenceWarnings). */
function featureWarnings(features: PlanFeatures, catalog: PlanFeatureCatalog): string[] {
  const metrics = features.analytics_metrics;
  const label = (key: string) => catalog.metrics.find((metric) => metric.key === key)?.label ?? key;
  const warnings: string[] = [];
  if (metrics.includes('reminders_sent') && !features.automation_enabled) {
    warnings.push(t('admin.subscription_plans.warning_reminders_without_automation'));
  }
  for (const [first, second] of catalog.dependency_pairs) {
    if (metrics.includes(first) !== metrics.includes(second)) {
      warnings.push(t('admin.subscription_plans.warning_key_insight_pair', { first: label(first), second: label(second) }));
    }
  }

  return warnings;
}

/** The plan form shared by the Subscription Plans modals and the Plan Details edit modal (Filament subscription plan form fields). */
export function PlanFormFields({ prefix, fields, errors, set, catalog }: {
  prefix: string;
  fields: PlanEdit;
  errors: Record<string, string | undefined>;
  set: (patch: Partial<PlanEdit>) => void;
  catalog: PlanFeatureCatalog;
}) {
  const limits = catalog.constraints;
  const setFeature = (patch: Partial<PlanFeatures>) => set({ features: { ...fields.features, ...patch } });
  const toggleMetric = (key: string, checked: boolean) => setFeature({
    analytics_metrics: checked ? [...fields.features.analytics_metrics, key] : fields.features.analytics_metrics.filter((metric) => metric !== key),
  });
  const warnings = featureWarnings(fields.features, catalog);
  const onOff = (value: boolean) => (value ? t('admin.subscription_plans.on') : t('admin.subscription_plans.off'));
  // A pilot is free and runs a fixed number of days, so turning it on clears the price and month billing.
  const setFreeTrial = (checked: boolean) => set(checked
    ? { is_free_trial: true, price: '0', has_1_month: false, has_12_month: false, duration_days: fields.duration_days ?? 14 }
    : { is_free_trial: false });
  const toggleLabels = {
    automation_enabled: t('admin.subscription_plans.automation_enabled'),
    analytics_exports_enabled: t('admin.subscription_plans.analytics_exports_enabled'),
    document_exports_enabled: t('admin.subscription_plans.document_exports_enabled'),
    online_booking_enabled: t('admin.subscription_plans.online_booking_enabled'),
  };

  return (
    <>
      <FormSection title={t('admin.subscription_plans.identity_section')} columns={2}>
        <Field id={`${prefix}-name`} label={t('admin.subscription_plans.plan_name')} required hint={t('admin.subscription_plans.name_hint', { min: limits.name_min, max: limits.name_max })} error={errors.name}>
          <Input id={`${prefix}-name`} required minLength={limits.name_min} maxLength={limits.name_max} placeholder={t('admin.subscription_plans.plan_name_placeholder')} value={fields.name} onChange={(event) => set({ name: event.target.value })} />
        </Field>
        <Field id={`${prefix}-price`} label={t('admin.subscription_plans.price')} required hint={t('admin.subscription_plans.price_hint', { max: formatCount(limits.price_lt) })} error={errors.price}>
          <Input id={`${prefix}-price`} required type="number" step="0.01" min={limits.price_min} max={limits.price_lt - 0.01} placeholder={t('admin.subscription_plans.price_placeholder')} value={fields.price} onChange={(event) => set({ price: event.target.value })} />
        </Field>
      </FormSection>
      <FormSection title={t('admin.subscription_plans.limits_section')} columns={2}>
        <Field id={`${prefix}-patients`} label={t('admin.subscription_plans.max_patients')} required hint={t('admin.subscription_plans.max_hint', { max: limits.max_patients_lt - 1 })} error={errors.max_patients}>
          <Input id={`${prefix}-patients`} required type="number" step="1" min={0} max={limits.max_patients_lt - 1} value={fields.max_patients} onChange={(event) => set({ max_patients: Number(event.target.value) })} />
        </Field>
        <Field id={`${prefix}-storage`} label={t('admin.subscription_plans.max_storage_gb')} required hint={t('admin.subscription_plans.max_hint', { max: formatCount(limits.max_storage_gb_max) })} error={errors.max_storage_gb}>
          <Input id={`${prefix}-storage`} required type="number" step="1" min={0} max={limits.max_storage_gb_max} value={fields.max_storage_gb} onChange={(event) => set({ max_storage_gb: Number(event.target.value) })} />
        </Field>
      </FormSection>
      <FormSection title={t('admin.subscription_plans.feature_access_section')} description={t('admin.subscription_plans.feature_access_hint')} columns={2}>
        {FEATURE_TOGGLES.map((name) => (
          <Field key={name} id={`${prefix}-${name}`} label={toggleLabels[name]}>
            <Switch id={`${prefix}-${name}`} checked={fields.features[name]} onChange={(checked) => setFeature({ [name]: checked })} label={onOff(fields.features[name])} />
          </Field>
        ))}
        <Field full label={t('admin.subscription_plans.analytics_metrics')} hint={t('admin.subscription_plans.analytics_metrics_hint')}>
          <Grid>
            {catalog.metrics.map((metric) => (
              <Checkbox key={metric.key} id={`${prefix}-metric-${metric.key}`} checked={fields.features.analytics_metrics.includes(metric.key)} label={metric.label} onCheckedChange={(checked) => toggleMetric(metric.key, checked)} />
            ))}
          </Grid>
        </Field>
        {warnings.length > 0 ? (
          <Field full>
            <output className="grid gap-1">
              {warnings.map((warning) => <Text key={warning}>{warning}</Text>)}
            </output>
          </Field>
        ) : null}
      </FormSection>
      <FormSection title={t('admin.subscription_plans.billing_periods')} description={t('admin.subscription_plans.billing_periods_hint')} columns={2}>
        <Field id={`${prefix}-has_1_month`} label={t('admin.subscription_plans.n1_month')}>
          <Switch id={`${prefix}-has_1_month`} checked={fields.has_1_month} disabled={fields.is_free_trial} onChange={(checked) => set({ has_1_month: checked })} label={onOff(fields.has_1_month)} />
        </Field>
        <Field id={`${prefix}-has_12_month`} label={t('admin.subscription_plans.n12_months')} error={errors.has_12_month}>
          <Switch id={`${prefix}-has_12_month`} checked={fields.has_12_month} disabled={fields.is_free_trial} onChange={(checked) => set({ has_12_month: checked })} label={onOff(fields.has_12_month)} />
        </Field>
      </FormSection>
      <FormSection title={t('admin.subscription_plans.description_section')} columns={2}>
        <Field id={`${prefix}-desc`} full label={t('admin.subscription_plans.description')} hint={t('admin.subscription_plans.description_hint', { max: formatCount(limits.desc_max) })} error={errors.desc}>
          <Textarea id={`${prefix}-desc`} rows={3} maxLength={limits.desc_max} placeholder={t('admin.subscription_plans.description_placeholder')} value={fields.desc} onChange={(event) => set({ desc: event.target.value })} />
        </Field>
        <Checkbox checked={fields.is_active} label={t('admin.subscription_plans.plan_active_label')} onCheckedChange={(checked) => set({ is_active: checked })} />
      </FormSection>
      <FormSection title={t('admin.subscription_plans.duration_in_days')} description={t('admin.subscription_plans.duration_section_hint')} columns={2}>
        <Field id={`${prefix}-days`} label={t('admin.subscription_plans.duration_days')} hint={t('admin.subscription_plans.duration_hint', { min: limits.duration_days_min, max: limits.duration_days_max })} error={errors.duration_days}>
          <Input id={`${prefix}-days`} type="number" step="1" min={limits.duration_days_min} max={limits.duration_days_max} placeholder={t('admin.subscription_plans.duration_days_placeholder')} value={fields.duration_days ?? ''} onChange={(event) => set({ duration_days: event.target.value === '' ? null : Number(event.target.value) })} />
        </Field>
      </FormSection>
      <FormSection title={t('admin.subscription_plans.free_pilot_section')} description={t('admin.subscription_plans.free_pilot_section_hint')} columns={2}>
        <Field id={`${prefix}-is_free_trial`} label={t('admin.subscription_plans.free_pilot_label')}>
          <Switch id={`${prefix}-is_free_trial`} checked={fields.is_free_trial} onChange={setFreeTrial} label={onOff(fields.is_free_trial)} />
        </Field>
      </FormSection>
    </>
  );
}
