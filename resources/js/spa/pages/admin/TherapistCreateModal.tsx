import { useState, type ReactNode } from 'react';
import { isAxiosError } from 'axios';
import { useMutation, useQuery } from '@tanstack/react-query';
import { FormModal } from '../../components/modal/FormModal';
import { PhoneCountryInput } from '../../components/form/PhoneCountryInput';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import type { PhoneCountryOption } from '../../lib/phone';
import { toast } from '../../lib/toast/toast';

type Plan = {
  id: string;
  name: string;
  durations: number[];
  duration_days: number | null;
  allows_custom: boolean;
  discount: { label: string; durations: number[] } | null;
};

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

const BLANK: Fields = {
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
};

export function TherapistCreateModal({
  open,
  countries,
  onClose,
  onCreated,
}: {
  open: boolean;
  countries: PhoneCountryOption[];
  onClose: () => void;
  onCreated: () => void;
}) {
  const [fields, setFields] = useState(BLANK);
  const [errors, setErrors] = useState<Record<string, string>>({});

  const options = useQuery({
    queryKey: queryKeys.admin.therapistOptions,
    enabled: open,
    queryFn: async () => (await api.get<{ data: { plans: Plan[]; phone_countries: PhoneCountryOption[] } }>('/admin/therapists/options')).data.data,
  });

  const plans = options.data?.plans ?? [];
  const plan = plans.find((item) => item.id === fields.plan_id) ?? null;
  const phoneCountries = countries.length > 0 ? countries : (options.data?.phone_countries ?? []);

  const create = useMutation({
    mutationFn: async () => {
      const passwordBlank = fields.password.trim() === '';
      await api.post('/admin/therapists', {
        ...fields,
        custom_discount_percent: fields.duration_months.startsWith('c:') ? fields.custom_discount_percent : null,
        include_discount: fields.include_discount,
      });
      return passwordBlank;
    },
    onSuccess: (passwordBlank) => {
      toast({
        title: 'Therapist created successfully',
        body: passwordBlank ? 'An activation link will be sent by WhatsApp so the therapist can set their password.' : undefined,
        status: 'success',
      });
      setFields(BLANK);
      setErrors({});
      onCreated();
    },
    onError: (error) => {
      const next = fieldErrors(error);
      setErrors(next);
      toast({ title: 'Could not create therapist', body: Object.values(next)[0] ?? 'Please correct the errors and try again.', status: 'danger' });
    },
  });

  const set = (key: keyof Fields, value: string) => setFields((current) => ({ ...current, [key]: value }));

  return (
    <FormModal
      title="Add therapist"
      subtitle="Create a therapist account and starting subscription."
      dialogId="at"
      open={open}
      locked={create.isPending}
      onClose={() => {
        if (create.isPending) return;
        setFields(BLANK);
        setErrors({});
        onClose();
      }}
    >
      <form
        id="at-form"
        className="tm-form-body"
        onSubmit={(event) => {
          event.preventDefault();
          if (!event.currentTarget.reportValidity()) return;
          create.mutate();
        }}
      >
        <div className="tm-grid">
          <Field label="First name" id="at-first-name" required error={errors.first_name}>
            <input id="at-first-name" className={inputClass(errors.first_name)} required value={fields.first_name} onChange={(event) => set('first_name', event.target.value)} />
          </Field>
          <Field label="Middle name" id="at-middle-name" error={errors.middle_name}>
            <input id="at-middle-name" className={inputClass(errors.middle_name)} value={fields.middle_name} onChange={(event) => set('middle_name', event.target.value)} />
          </Field>
          <Field label="Last name" id="at-last-name" required error={errors.last_name}>
            <input id="at-last-name" className={inputClass(errors.last_name)} required value={fields.last_name} onChange={(event) => set('last_name', event.target.value)} />
          </Field>
        </div>
        <Field label="Phone number" id="at-phone" required error={errors.phone}>
          <PhoneCountryInput id="at-phone" options={phoneCountries} value={fields.phone} onChange={(value) => set('phone', value)} error={errors.phone} className="tm-input" />
        </Field>
        <Field label="Date of birth" id="at-date-of-birth" error={errors.date_of_birth}>
          <input id="at-date-of-birth" type="date" className={inputClass(errors.date_of_birth)} value={fields.date_of_birth} onChange={(event) => set('date_of_birth', event.target.value)} />
        </Field>
        <Field label="Type" id="at-type" error={errors.type}>
          <select id="at-type" className={inputClass(errors.type)} value={fields.type} onChange={(event) => set('type', event.target.value)}>
            <option value="Physical Therapist">Physical Therapist</option>
          </select>
        </Field>
        <Field label="License number" id="at-license-nb" error={errors.license_nb}>
          <input id="at-license-nb" className={inputClass(errors.license_nb)} value={fields.license_nb} onChange={(event) => set('license_nb', event.target.value)} />
        </Field>
        <Field label="Email" id="at-email" error={errors.email}>
          <input id="at-email" type="email" className={inputClass(errors.email)} value={fields.email} onChange={(event) => set('email', event.target.value)} />
        </Field>
        <Field label="Clinic address" id="at-clinic-address" error={errors.clinic_address}>
          <input id="at-clinic-address" className={inputClass(errors.clinic_address)} value={fields.clinic_address} onChange={(event) => set('clinic_address', event.target.value)} />
        </Field>
        <Field label="Password" id="at-password" error={errors.password}>
          <input id="at-password" type="text" autoComplete="new-password" className={inputClass(errors.password)} value={fields.password} onChange={(event) => set('password', event.target.value)} />
        </Field>
        <Field label="Confirm password" id="at-password-confirmation" error={errors.password_confirmation}>
          <input id="at-password-confirmation" type="text" autoComplete="new-password" className={inputClass(errors.password_confirmation)} value={fields.password_confirmation} onChange={(event) => set('password_confirmation', event.target.value)} />
        </Field>
        <Field label="Subscription plan" id="at-plan" required error={errors.plan_id}>
          <select id="at-plan" required className={inputClass(errors.plan_id)} value={fields.plan_id} onChange={(event) => setFields((current) => ({ ...current, plan_id: event.target.value, duration_months: '' }))}>
            <option value="">Select a plan</option>
            {plans.map((item) => (
              <option key={item.id} value={item.id}>{item.name}</option>
            ))}
          </select>
        </Field>
        <Field label="Duration" id="at-duration" required error={errors.duration_months}>
          <select
            id="at-duration"
            required
            className={inputClass(errors.duration_months)}
            value={fields.duration_months.startsWith('c:') ? 'c:custom' : fields.duration_months}
            onChange={(event) => set('duration_months', event.target.value === 'c:custom' ? 'c:1' : event.target.value)}
          >
            <option value="">Select a duration</option>
            {(plan?.durations ?? []).map((months) => (
              <option key={months} value={String(months)}>{months === 1 ? '1 month' : `${months} months`}</option>
            ))}
            {plan?.duration_days !== null && plan?.duration_days !== undefined && <option value={`d:${plan.duration_days}`}>{plan.duration_days} days</option>}
            {plan?.allows_custom && <option value="c:custom">Custom</option>}
          </select>
        </Field>
        {fields.duration_months.startsWith('c:') && (
          <div className="tm-grid">
            <Field label="Custom months" id="at-custom-months">
              <input id="at-custom-months" type="number" min={1} max={12} className="tm-input" value={fields.duration_months.slice(2)} onChange={(event) => set('duration_months', `c:${event.target.value}`)} />
            </Field>
            <Field label="Custom discount" id="at-custom-percent" error={errors.custom_discount_percent}>
              <input id="at-custom-percent" type="number" min={0} max={100} className={inputClass(errors.custom_discount_percent)} value={fields.custom_discount_percent} onChange={(event) => set('custom_discount_percent', event.target.value)} />
            </Field>
          </div>
        )}
        {plan?.discount && !fields.duration_months.startsWith('d:') && !fields.duration_months.startsWith('c:') && (
          <label className="tm-checkbox-label">
            <input type="checkbox" checked={fields.include_discount === '1'} onChange={(event) => set('include_discount', event.target.checked ? '1' : '0')} />
            Apply discount ({plan.discount.label})
          </label>
        )}
        {errors.include_discount !== undefined && <span className="tm-error">{errors.include_discount}</span>}
        <div className="tm-footer">
          <button type="button" className="tm-btn tm-btn--cancel" disabled={create.isPending} onClick={onClose}>Cancel</button>
          <button type="submit" className="tm-btn tm-btn--primary" disabled={create.isPending}>{create.isPending ? 'Saving…' : 'Create therapist'}</button>
        </div>
      </form>
    </FormModal>
  );
}

function Field({ label, id, required, error, children }: { label: string; id: string; required?: boolean; error?: string; children: ReactNode }) {
  return (
    <div className="tm-field">
      <label htmlFor={id} className="tm-label">{label}{required && <span className="tm-required">*</span>}</label>
      {children}
      {error !== undefined && <span className="tm-error">{error}</span>}
    </div>
  );
}

function inputClass(error?: string): string {
  return `tm-input${error !== undefined ? ' is-invalid' : ''}`;
}

function fieldErrors(error: unknown): Record<string, string> {
  if (!isAxiosError(error) || error.response?.status !== 422) return {};
  const bag = error.response.data?.errors;
  if (bag === null || typeof bag !== 'object') return {};
  const out: Record<string, string> = {};
  for (const [key, messages] of Object.entries(bag as Record<string, string[]>)) {
    if (typeof messages[0] === 'string') out[key] = messages[0];
  }
  return out;
}
