import { DatePicker } from '@/components/common/DatePicker';
import { Field } from '@/components/common/Field';
import { FormSection } from '@/components/common/FormSection';
import { Input } from '@/components/common/Input';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { Select } from '@/components/common/Select';
import { Textarea } from '@/components/common/Textarea';
import { Stack } from '@/components/common/layout/layout';
import type { Lead, LeadFields } from '@/lib/api/admin/leads';
import type { FieldErrors } from '@/lib/api/mutation';
import type { Option } from '@/lib/api/types';
import type { PhoneCountryOption } from '@/lib/phone';
import { t } from '@/lib/i18n/t';

export const emptyLead = (): LeadFields => ({
  name: '',
  phone: '',
  instagram_handle: '',
  email: '',
  status: 'not_contacted',
  source: '',
  type: '',
  city: '',
  region: '',
  website: '',
  followers: '',
  found_at: '',
  follow_up_date: '',
  notes: '',
});

export const fieldsOf = (lead: Lead): LeadFields => ({
  name: lead.name,
  phone: lead.phone,
  instagram_handle: lead.instagram_handle,
  email: lead.email,
  status: lead.status,
  source: lead.source,
  type: lead.type,
  city: lead.city,
  region: lead.region,
  website: lead.website,
  followers: lead.followers === null ? '' : String(lead.followers),
  found_at: lead.found_at,
  follow_up_date: lead.follow_up_date,
  notes: lead.notes,
});

/** The create and edit form of a lead. A lead needs a phone, an Instagram handle or an email: any one of the three. */
export function LeadForm({
  fields,
  set,
  countries,
  statusOptions,
  sourceOptions,
  typeOptions,
  errors,
  idPrefix,
  phoneAsInput = false,
}: {
  fields: LeadFields;
  set: (patch: Partial<LeadFields>) => void;
  countries: PhoneCountryOption[];
  statusOptions: Option[];
  sourceOptions: Option[];
  typeOptions: Option[];
  errors: FieldErrors;
  idPrefix: string;
  phoneAsInput?: boolean;
}) {
  return (
    <Stack gap="4">
      <FormSection title={t('admin.leads.contact_details')} description={t('admin.leads.one_contact_is_enough')} columns={2}>
        <Field id={`${idPrefix}-name`} label={t('admin.leads.name')} required error={errors.name}>
          <Input id={`${idPrefix}-name`} name="name" type="text" invalid={errors.name !== undefined} placeholder={t('admin.leads.dr_jane_smith')} required minLength={1} maxLength={255} autoComplete="name" value={fields.name} onChange={(event) => set({ name: event.target.value })} />
        </Field>
        <Field id={`${idPrefix}-phone`} label={t('admin.leads.phone')} hint={t('admin.leads.e_164_e_g_96170123456')} error={errors.phone}>
          {phoneAsInput ? (
            <Input id={`${idPrefix}-phone`} name="phone" type="tel" invalid={errors.phone !== undefined} pattern="\+[1-9]\d{6,14}" placeholder={t('admin.leads.phone_placeholder')} value={fields.phone} onChange={(event) => set({ phone: event.target.value })} />
          ) : (
            <PhoneCountryInput countryCodeLabel={t('admin.ui.country_code')} id={`${idPrefix}-phone`} name="phone" options={countries} value={fields.phone} blurSync errorKey="phone" error={errors.phone ?? ''} onChange={(phone) => set({ phone })} />
          )}
        </Field>
        <Field id={`${idPrefix}-instagram`} label={t('admin.leads.instagram')} error={errors.instagram_handle}>
          <Input id={`${idPrefix}-instagram`} name="instagram_handle" type="text" invalid={errors.instagram_handle !== undefined} placeholder={t('admin.leads.instagram_placeholder')} maxLength={200} value={fields.instagram_handle} onChange={(event) => set({ instagram_handle: event.target.value })} />
        </Field>
        <Field id={`${idPrefix}-email`} label={t('admin.leads.email')} error={errors.email}>
          <Input id={`${idPrefix}-email`} name="email" type="email" invalid={errors.email !== undefined} placeholder={t('admin.leads.email_placeholder')} maxLength={254} autoComplete="off" value={fields.email} onChange={(event) => set({ email: event.target.value })} />
        </Field>
        <Field id={`${idPrefix}-website`} full label={t('admin.leads.website')} optional error={errors.website}>
          <Input id={`${idPrefix}-website`} name="website" type="text" invalid={errors.website !== undefined} placeholder={t('admin.leads.website_placeholder')} value={fields.website} onChange={(event) => set({ website: event.target.value })} />
        </Field>
      </FormSection>
      <FormSection title={t('admin.leads.about_the_lead')} columns={2}>
        <Field id={`${idPrefix}-type`} label={t('admin.leads.type')} optional error={errors.type}>
          <Select id={`${idPrefix}-type`} name="type" value={fields.type} onChange={(event) => set({ type: event.target.value })}>
            <option value="">{t('admin.leads.not_specified')}</option>
            {typeOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
          </Select>
        </Field>
        <Field id={`${idPrefix}-source`} label={t('admin.leads.source')} optional error={errors.source}>
          <Select id={`${idPrefix}-source`} name="source" value={fields.source} onChange={(event) => set({ source: event.target.value })}>
            <option value="">{t('admin.leads.not_specified')}</option>
            {sourceOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
          </Select>
        </Field>
        <Field id={`${idPrefix}-city`} label={t('admin.leads.city')} optional error={errors.city}>
          <Input id={`${idPrefix}-city`} name="city" type="text" invalid={errors.city !== undefined} maxLength={120} value={fields.city} onChange={(event) => set({ city: event.target.value })} />
        </Field>
        <Field id={`${idPrefix}-region`} label={t('admin.leads.region')} optional error={errors.region}>
          <Input id={`${idPrefix}-region`} name="region" type="text" invalid={errors.region !== undefined} maxLength={120} value={fields.region} onChange={(event) => set({ region: event.target.value })} />
        </Field>
        <Field id={`${idPrefix}-followers`} label={t('admin.leads.followers')} optional error={errors.followers}>
          <Input id={`${idPrefix}-followers`} name="followers" type="number" min={0} step={1} invalid={errors.followers !== undefined} value={fields.followers} onChange={(event) => set({ followers: event.target.value })} />
        </Field>
        <Field id={`${idPrefix}-found-at`} label={t('admin.leads.found_on')} optional error={errors.found_at}>
          <DatePicker id={`${idPrefix}-found-at`} name="found_at" invalid={errors.found_at !== undefined} value={fields.found_at} onChange={(value) => set({ found_at: value })} />
        </Field>
      </FormSection>
      <FormSection title={t('admin.leads.follow_up')} columns={2}>
        <Field id={`${idPrefix}-status`} label={t('admin.leads.status')} required error={errors.status}>
          <Select id={`${idPrefix}-status`} name="status" required value={fields.status} onChange={(event) => set({ status: event.target.value })}>
            {statusOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
          </Select>
        </Field>
        <Field id={`${idPrefix}-follow-up`} label={t('admin.leads.follow_up_date')} optional error={errors.follow_up_date}>
          <DatePicker id={`${idPrefix}-follow-up`} name="follow_up_date" invalid={errors.follow_up_date !== undefined} value={fields.follow_up_date} onChange={(value) => set({ follow_up_date: value })} />
        </Field>
        <Field id={`${idPrefix}-notes`} full label={t('admin.leads.notes')} optional error={errors.notes}>
          <Textarea id={`${idPrefix}-notes`} name="notes" rows={3} maxLength={5000} placeholder={t('admin.leads.conversation_summary_next_steps')} value={fields.notes} onChange={(event) => set({ notes: event.target.value })} />
        </Field>
      </FormSection>
    </Stack>
  );
}
