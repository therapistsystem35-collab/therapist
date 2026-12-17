import type { ReactNode } from 'react';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import type { Lead, LeadFields } from '@/lib/api/admin/leads';
import type { FieldErrors } from '@/lib/api/mutation';
import type { Option } from '@/lib/api/types';
import type { PhoneCountryOption } from '@/lib/phone';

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

/**
 * The create and edit form of a lead (main's lead-form-fields). A lead needs a phone, an Instagram handle or an email.
 * Create picks a phone country; edit is a plain E.164 field, as on main.
 */
export function LeadForm({
  formId,
  onSubmit,
  disabled,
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
  formId: string;
  onSubmit: () => void;
  disabled: boolean;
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
  const field = (name: keyof LeadFields, label: string, hint: string | null, control: (props: ControlProps) => ReactNode, full = false) => {
    const id = `${idPrefix}-${name}`;
    const invalid = errors[name] !== undefined;
    return (
      <div className={`tm-field${full ? ' tm-field--full' : ''}`}>
        <label htmlFor={name === 'phone' && !phoneAsInput ? `${id}-local` : id} className="tm-label">
          {label} {hint === null ? <span className="tm-required">*</span> : <span className="tm-hint">{hint}</span>}
        </label>
        {control({ id, name, className: `tm-input${invalid ? ' is-invalid' : ''}`, 'aria-invalid': invalid || undefined, value: fields[name], onChange: (event) => set({ [name]: event.target.value }) })}
        {invalid ? <span className="tm-error">{errors[name]}</span> : null}
      </div>
    );
  };
  const select = (options: Option[], empty?: string) => (props: ControlProps) => (
    <select {...props} required={empty === undefined}>
      {empty === undefined ? null : <option value="">{empty}</option>}
      {options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
    </select>
  );
  const plainText = { autoComplete: 'off', autoCapitalize: 'none', spellCheck: false } as const;

  return (
    <form id={formId} onSubmit={(event) => { event.preventDefault(); onSubmit(); }}>
      <fieldset className="tm-form-body" disabled={disabled}>
        <section className="tm-section">
          <h3 className="tm-section__title">Contact</h3>
          <p className="tm-hint tm-hint--section">Enter at least one of phone number, Instagram handle or email address.</p>
          <div className="tm-grid">
            {field('phone', 'Phone', 'E.164, e.g. +96170123456', (props) => (phoneAsInput
              ? <input {...props} type="tel" pattern="\+[1-9]\d{6,14}" autoComplete="off" />
              : <PhoneCountryInput countryCodeLabel="Country code" id={props.id} name="phone" options={countries} value={fields.phone} blurSync errorKey="phone" error={errors.phone ?? ''} invalid={errors.phone !== undefined} onChange={(phone) => set({ phone })} />))}
            {field('instagram_handle', 'Instagram', 'Handle or profile link', (props) => <input {...props} {...plainText} type="text" placeholder="@clinic.name" maxLength={200} />)}
            {field('email', 'Email', 'Optional', (props) => <input {...props} {...plainText} type="email" placeholder="clinic@example.com" maxLength={254} />)}
            {field('website', 'Website', 'Optional', (props) => <input {...props} {...plainText} type="text" inputMode="url" placeholder="https://example.com" maxLength={500} />)}
          </div>
        </section>

        <section className="tm-section">
          <h3 className="tm-section__title">Lead</h3>
          <div className="tm-grid">
            {field('name', 'Name', null, (props) => <input {...props} type="text" placeholder="Dr. Jane Smith" required minLength={1} maxLength={255} autoComplete="name" />)}
            {field('type', 'Type', 'Optional', select(typeOptions, 'Not specified'))}
            {field('status', 'Status', null, select(statusOptions))}
            {field('source', 'Source', 'Optional', select(sourceOptions, 'Not specified'))}
          </div>
        </section>

        <section className="tm-section">
          <h3 className="tm-section__title">Location</h3>
          <div className="tm-grid">
            {field('city', 'City', 'Optional', (props) => <input {...props} type="text" maxLength={120} />)}
            {field('region', 'Region', 'Optional', (props) => <input {...props} type="text" maxLength={120} />)}
          </div>
        </section>

        <section className="tm-section">
          <h3 className="tm-section__title">Pipeline</h3>
          <div className="tm-grid">
            {field('follow_up_date', 'Follow-up date', 'Optional', (props) => <input {...props} type="date" />)}
            {field('found_at', 'Found on', 'Optional', (props) => <input {...props} type="date" />)}
            {field('followers', 'Followers', 'Optional', (props) => <input {...props} type="number" min={0} step={1} inputMode="numeric" />)}
          </div>
        </section>

        <section className="tm-section">
          <h3 className="tm-section__title">Notes</h3>
          <div className="tm-grid">
            {field('notes', 'Notes', 'Optional', (props) => <textarea {...props} rows={4} maxLength={5000} placeholder="Conversation summary, next steps" />, true)}
          </div>
        </section>
      </fieldset>
    </form>
  );
}

type ControlProps = {
  id: string;
  name: string;
  className: string;
  'aria-invalid': true | undefined;
  value: string;
  onChange: (event: { target: { value: string } }) => void;
};
