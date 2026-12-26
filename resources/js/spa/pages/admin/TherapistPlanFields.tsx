import { ErrorState } from '@/components/common/ErrorState';
import { Field } from '@/components/common/Field';
import { Text } from '@/components/common/Text';
import { FormFieldError } from '@/components/common/FormFieldError';
import { FormSection } from '@/components/common/FormSection';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { Switch } from '@/components/common/Switch';
import type { PlanOption } from '../../lib/api/admin/therapists';
import { t } from '@/lib/i18n/t';

export type PlanTermsValues = {
  plan_id: string;
  /** A number of months, `d:N` for the plan's days duration or `c:N` for custom months. */
  duration_months: string;
  custom_discount_percent: string;
  include_discount: string;
};

type Props = {
  idPrefix: string;
  title: string;
  fields: PlanTermsValues;
  errors: Partial<Record<string, string>>;
  set: (patch: Partial<PlanTermsValues>) => void;
  plans: PlanOption[];
  /** The plans could not be loaded: an error with a retry replaces the plan picker. */
  failed: boolean;
  onRetry: () => void;
  retrying: boolean;
};

const CUSTOM_MONTHS = Array.from({ length: 12 }, (_value, index) => index + 1);

const monthsLabel = (months: number) => (months === 1 ? t('admin.therapist_create_modal.1_month') : t('admin.therapist_create_modal.n_months', { count: months }));

/** The label of a duration value, for the "access will last" line. */
function durationLabel(value: string): string {
  if (value.startsWith('d:')) return t('admin.therapist_create_modal.n_days', { count: Number(value.slice(2)) });
  return monthsLabel(Number(value.startsWith('c:') ? value.slice(2) : value));
}

/** A catalog discount is offered only when it covers the chosen number of months. */
export function catalogDiscountApplies(plan: PlanOption | null, duration: string): boolean {
  if (plan?.discount == null || duration === '' || duration.startsWith('d:') || duration.startsWith('c:')) return false;
  return plan.discount.durations.includes(Number(duration));
}

/** What the server gets for the discount fields: a custom percent only with a custom duration. The catalog switch resets whenever the plan or duration changes, so `1` means it applies. */
export function planTermsPayload(fields: PlanTermsValues) {
  return { custom_discount_percent: fields.duration_months.startsWith('c:') ? fields.custom_discount_percent : null, include_discount: fields.include_discount };
}

/** The plan, duration, custom terms and discount fields the add-therapist and assign-plan modals share. */
export function TherapistPlanFields({ idPrefix, title, fields, errors, set, plans, failed, onRetry, retrying }: Props) {
  const plan = plans.find((item) => item.id === fields.plan_id) ?? null;
  const custom = fields.duration_months.startsWith('c:');
  const discount = catalogDiscountApplies(plan, fields.duration_months) ? plan?.discount ?? null : null;
  const id = (name: string) => `${idPrefix}-${name}`;
  const chooseDuration = (duration_months: string) => set({ duration_months, include_discount: '0' });

  return (
    <FormSection title={title} columns={2}>
      {failed ? (
        <ErrorState size="compact" onRetry={onRetry} retrying={retrying} />
      ) : (
        <Field id={id('plan')} label={t('admin.therapist_create_modal.plan')} required error={errors.plan_id}>
          <Select required invalid={errors.plan_id !== undefined} value={fields.plan_id} onChange={(event) => set({ plan_id: event.target.value, duration_months: '', include_discount: '0' })}>
            <option value="">{t('admin.therapist_create_modal.select_plan')}</option>
            {plans.map((item) => (
              <option key={item.id} value={item.id}>
                {t('admin.therapist_create_modal.plan_option', { name: item.name, price: item.price.toLocaleString('en-US', { maximumFractionDigits: 0 }) })}
              </option>
            ))}
          </Select>
        </Field>
      )}
      <Field id={id('duration')} label={t('admin.therapist_create_modal.duration')} required error={errors.duration_months}>
        <Select
          required
          disabled={plan === null}
          invalid={errors.duration_months !== undefined}
          value={custom ? 'c:custom' : fields.duration_months}
          onChange={(event) => chooseDuration(event.target.value === 'c:custom' ? 'c:1' : event.target.value)}
        >
          <option value="">{plan === null ? t('admin.therapist_create_modal.choose_a_plan_first') : t('admin.therapist_create_modal.select_duration')}</option>
          {(plan?.durations ?? []).map((months) => (
            <option key={months} value={String(months)}>
              {monthsLabel(months)}
            </option>
          ))}
          {plan?.duration_days != null ? <option value={`d:${plan.duration_days}`}>{t('admin.therapist_create_modal.n_days', { count: plan.duration_days })}</option> : null}
          {plan?.allows_custom ? <option value="c:custom">{t('admin.therapist_create_modal.custom')}</option> : null}
        </Select>
      </Field>
      {custom ? (
        <>
          <Field id={id('custom-months')} label={t('admin.therapist_create_modal.custom_duration')} required hint={t('admin.therapist_create_modal.any_length_from_1_to_12_months_regardless')}>
            <Select value={fields.duration_months.slice(2)} onChange={(event) => set({ duration_months: `c:${event.target.value}` })}>
              {CUSTOM_MONTHS.map((months) => (
                <option key={months} value={String(months)}>
                  {monthsLabel(months)}
                </option>
              ))}
            </Select>
          </Field>
          <Field id={id('custom-percent')} label={t('admin.therapist_create_modal.custom_discount')} hint={t('admin.therapist_create_modal.applies_to_this_therapist_only_leave_at_0')} error={errors.custom_discount_percent}>
            <Input type="number" min={0} max={100} step={1} invalid={errors.custom_discount_percent !== undefined} value={fields.custom_discount_percent} onChange={(event) => set({ custom_discount_percent: event.target.value })} />
          </Field>
        </>
      ) : null}
      {discount ? (
        <Field label={t('admin.therapist_create_modal.discount')} hint={t('admin.therapist_create_modal.toggle_to_include_this_discount_in_the_subscription_price')} full>
          <span className="flex flex-wrap items-center justify-between gap-3">
            <span className="flex flex-col">
              <Text as="span" weight="medium">{discount.desc}</Text>
              <Text as="span" size="label" tone="muted">{t('admin.therapist_create_modal.applies_to', { durations: discount.durations_label })}</Text>
            </span>
            <Switch id={id('discount')} checked={fields.include_discount === '1'} onChange={(checked) => set({ include_discount: checked ? '1' : '0' })} label={fields.include_discount === '1' ? t('admin.therapist_create_modal.included') : t('admin.therapist_create_modal.not_included')} />
          </span>
          <FormFieldError field={id('discount')} error={errors.include_discount} />
        </Field>
      ) : null}
      {plan !== null && fields.duration_months !== '' ? (
        <Field full><Text size="label" tone="muted">{t('admin.therapist_create_modal.subscription_access_will_last_from_now', { duration: durationLabel(fields.duration_months) })}</Text></Field>
      ) : null}
    </FormSection>
  );
}
