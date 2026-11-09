import { Checkbox } from '@/components/common/Checkbox';
import { ErrorState } from '@/components/common/ErrorState';
import { Field } from '@/components/common/Field';
import { FormFieldError } from '@/components/common/FormFieldError';
import { Input } from '@/components/common/Input';
import { FormModal } from '@/components/common/modal/FormModal';
import { Select } from '@/components/common/Select';
import { Grid, Stack } from '@/components/common/layout/layout';
import { useCreateTherapist, useTherapistFormOptions } from '../../lib/api/admin/therapists';
import { useFormModal, type FormModalState } from '@/lib/hooks/useFormModal';
import type { PhoneCountryOption } from '../../lib/phone';
import { t } from '@/lib/i18n/t';
import { TherapistAccountFields } from './TherapistAccountFields';

type Fields = {
  first_name: string;
  middle_name: string;
  last_name: string;
  phone: string;
  date_of_birth: string;
  type: string;
  license_nb: string;
  email: string;
  clinic_address: string;
  password: string;
  password_confirmation: string;
  plan_id: string;
  duration_months: string;
  custom_discount_percent: string;
  include_discount: string;
};

const blank = (): Fields => ({
  first_name: '',
  middle_name: '',
  last_name: '',
  phone: '',
  date_of_birth: '',
  type: 'Physical Therapist',
  license_nb: '',
  email: '',
  clinic_address: '',
  password: '',
  password_confirmation: '',
  plan_id: '',
  duration_months: '',
  custom_discount_percent: '',
  include_discount: '0',
});

export type TherapistCreateForm = FormModalState<Fields, never>;

/** The add-therapist form; the page opens it with `openWith()`. A custom discount is sent only with a custom duration. */
export function useTherapistCreateForm(onCreated: () => void): TherapistCreateForm {
  return useFormModal(useCreateTherapist(), {
    empty: blank,
    variables: (fields) => ({ ...fields, custom_discount_percent: fields.duration_months.startsWith('c:') ? fields.custom_discount_percent : null }),
    onSaved: onCreated,
  });
}

export function TherapistCreateModal({ form, countries }: { form: TherapistCreateForm; countries: PhoneCountryOption[] }) {
  const { fields, errors } = form;
  const options = useTherapistFormOptions(form.open);

  const plans = options.data?.plans ?? [];
  const plan = plans.find((item) => item.id === fields.plan_id) ?? null;
  const phoneCountries = countries.length > 0 ? countries : (options.data?.phone_countries ?? []);
  const optionsFailed = options.isError && options.data === undefined;

  const set = (key: keyof Fields, value: string) => form.set({ [key]: value });

  return (
    <FormModal
      title={t('admin.therapist_create_modal.add_therapist')}
      subtitle={t('admin.therapist_create_modal.create_a_therapist_account_and_starting_subscription')}
      dialogId="at"
      submitLabel={t('admin.therapist_create_modal.create_therapist')}
      busyLabel={t('admin.therapist_create_modal.saving')}
      {...form.modal}
      onSubmit={() => {
        if (optionsFailed) return;
        form.submit();
      }}
    >
      <Stack gap="3">
        <TherapistAccountFields mode="create" idPrefix="at" fields={fields} errors={errors} set={form.set} phoneCountries={phoneCountries} />
        {optionsFailed ? (
          <ErrorState size="compact" onRetry={() => void options.refetch()} retrying={options.isFetching} />
        ) : (
          <Field id="at-plan" label={t('admin.therapist_create_modal.subscription_plan')} required error={errors.plan_id}>
            <Select
              required
              invalid={errors.plan_id !== undefined}
              value={fields.plan_id}
              onChange={(event) => form.set({ plan_id: event.target.value, duration_months: '' })}
            >
              <option value="">{t('admin.therapist_create_modal.select_a_plan')}</option>
              {plans.map((item) => (
                <option key={item.id} value={item.id}>
                  {item.name}
                </option>
              ))}
            </Select>
          </Field>
        )}
        <Field id="at-duration" label={t('admin.therapist_create_modal.duration')} required error={errors.duration_months}>
          <Select
            required
            invalid={errors.duration_months !== undefined}
            value={fields.duration_months.startsWith('c:') ? 'c:custom' : fields.duration_months}
            onChange={(event) => set('duration_months', event.target.value === 'c:custom' ? 'c:1' : event.target.value)}
          >
            <option value="">{t('admin.therapist_create_modal.select_a_duration')}</option>
            {(plan?.durations ?? []).map((months) => (
              <option key={months} value={String(months)}>
                {months === 1 ? t('admin.therapist_create_modal.1_month') : `${months} months`}
              </option>
            ))}
            {plan?.duration_days !== null && plan?.duration_days !== undefined ? <option value={`d:${plan.duration_days}`}>{plan.duration_days}{t('admin.therapist_create_modal.days')}</option> : null}
            {plan?.allows_custom ? <option value="c:custom">{t('admin.therapist_create_modal.custom')}</option> : null}
          </Select>
        </Field>
        {fields.duration_months.startsWith('c:') ? (
          <Grid>
            <Field id="at-custom-months" label={t('admin.therapist_create_modal.custom_months')}>
              <Input type="number" min={1} max={12} placeholder={t('admin.therapist_create_modal.custom_months_placeholder')} value={fields.duration_months.slice(2)} onChange={(event) => set('duration_months', `c:${event.target.value}`)} />
            </Field>
            <Field id="at-custom-percent" label={t('admin.therapist_create_modal.custom_discount')} error={errors.custom_discount_percent}>
              <Input
                placeholder={t('admin.therapist_create_modal.custom_discount_placeholder')}
                type="number"
                min={0}
                max={100}
                invalid={errors.custom_discount_percent !== undefined}
                value={fields.custom_discount_percent}
                onChange={(event) => set('custom_discount_percent', event.target.value)}
              />
            </Field>
          </Grid>
        ) : null}
        {plan?.discount && !fields.duration_months.startsWith('d:') && !fields.duration_months.startsWith('c:') ? (
          <Checkbox checked={fields.include_discount === '1'} label={t('admin.therapist_create_modal.apply_discount_label', { label: plan.discount.label })} onCheckedChange={(checked) => set('include_discount', checked ? '1' : '0')} />
        ) : null}
        <FormFieldError field="include_discount" error={errors.include_discount} />
      </Stack>
    </FormModal>
  );
}
