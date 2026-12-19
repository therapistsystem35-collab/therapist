import type { ReactNode } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import { SiteButton, SiteInput, SiteSelect, SiteTextarea } from '@site/ui/controls';
import { RichText } from '../RichText';
import type { ContactPageProps } from '../schema';
import { CheckCircleIcon, ClockIcon, EnvelopeIcon, ExclamationTriangleIcon, ShieldCheckIcon, UserPlusIcon } from './icons';

/*
 * Production's contact page (P:resources/views/public/contact.blade.php:42-328) as static markup: no hooks, no client code.
 * The page works as a plain POST (hidden _token and _contact_token, honeypot), and enhance/contact.ts adds the checks and the
 * JSON submit against the same data-* hooks. Page styles: spa/styles/site/contact.css.
 */
type Form = ContactPageProps['form'];
type FieldName = 'name' | 'email' | 'phone' | 'enquiry_type' | 'subject' | 'message';

const FIELDS: FieldName[] = ['name', 'email', 'phone', 'enquiry_type', 'subject', 'message'];

const fieldId = (field: FieldName): string => `contact-${field.replace('_', '-')}`;

function Field({ field, label, optional, errors, children }: { field: FieldName; label: string; optional?: string; errors: Form['errors']; children: ReactNode }) {
  const { t } = useT();
  const id = fieldId(field);

  return (
    <div className="tl-contact-field">
      <div className="tl-contact-label-row">
        <label htmlFor={id}>
          {label} {optional !== undefined ? <span className="tl-contact-optional">{optional}</span> : <span className="tl-contact-required" aria-hidden="true">*</span>}
        </label>
        {field === 'message' ? (
          <>
            <span id="contact-message-hint">{t('marketing.contact.message_hint')}</span>
            <span dir="ltr" data-message-count hidden />
          </>
        ) : null}
      </div>
      {children}
      <p id={`${id}-error`} className="tl-contact-field__feedback" data-field-feedback={field} aria-live="polite">
        {errors[field] ?? ''}
      </p>
    </div>
  );
}

/** Strings the scripts read (production's TL_I18N keys), as the `tl-i18n` JSON script. */
function I18nScript({ email }: { email: string }) {
  const { t } = useT();
  const json = JSON.stringify({
    nameMin: t('marketing.contact.js.name_min'),
    emailRequired: t('marketing.contact.js.email_required'),
    emailInvalid: t('marketing.contact.js.email_invalid'),
    phoneMin: t('marketing.contact.js.phone_min'),
    enquiryTypeRequired: t('marketing.contact.js.enquiry_type_required'),
    subjectMin: t('marketing.contact.js.subject_min'),
    messageMin: t('marketing.contact.js.message_min'),
    submitLabel: t('marketing.contact.submit_label'),
    submitting: t('marketing.contact.submitting'),
    summaryHeading: t('marketing.contact.validation_summary_heading'),
    errorEmailPrefix: t('marketing.contact.error_email_prefix'),
    failure: t('marketing.contact.failure_message', { email }),
    email,
    lebaneseDigitsError: t('marketing.waitlist.lebanese_digits_error'),
  });

  return <script id="tl-i18n" type="application/json" dangerouslySetInnerHTML={{ __html: json.replace(/</g, '\\u003c') }} />;
}

/** `.tl-contact-panel`: the alerts of a no-JS round trip, then the form. */
export function ContactPanel({ form, phone }: { form: Form; phone: ReactNode }) {
  const { t } = useT();
  const { errors, values } = form;
  const summary = FIELDS.filter((field) => errors[field] !== undefined && errors[field] !== '');
  const fieldA11y = (field: FieldName) => ({
    'aria-invalid': errors[field] ? true : undefined,
    'aria-describedby': field === 'message' ? 'contact-message-hint contact-message-error contact-privacy-note' : `${fieldId(field)}-error`,
  });

  return (
    <div className="tl-contact-panel">
      <h2 id="contact-message-heading">{t('marketing.contact.form_heading')}</h2>
      {form.success !== null ? (
        <div className="tl-contact-alert tl-contact-alert--success" role="status" aria-live="polite" tabIndex={-1} data-contact-feedback>
          <CheckCircleIcon className="tl-contact-icon" width={20} height={20} />
          <p><RichText text={form.success} /></p>
        </div>
      ) : null}

      {form.error !== null ? (
        <div className="tl-contact-alert tl-contact-alert--error" role="alert" aria-live="assertive" tabIndex={-1} data-contact-feedback>
          <ExclamationTriangleIcon className="tl-contact-icon" width={20} height={20} />
          <p>
            {form.error}{' '}
            <a href={`mailto:${form.contactEmail}`}>{t('marketing.contact.error_email_prefix')} <span dir="ltr">{form.contactEmail}</span></a>
          </p>
        </div>
      ) : null}

      {summary.length > 0 ? (
        <div id="contact-validation-summary" className="tl-contact-alert tl-contact-alert--error tl-contact-validation-summary" role="alert" aria-labelledby="contact-validation-heading" tabIndex={-1} data-validation-summary>
          <ExclamationTriangleIcon className="tl-contact-icon" width={20} height={20} />
          <div>
            <h3 id="contact-validation-heading">{t('marketing.contact.validation_summary_heading')}</h3>
            <ul>
              {summary.map((field) => (
                <li key={field}><a href={`#${fieldId(field)}`}>{errors[field]}</a></li>
              ))}
            </ul>
          </div>
        </div>
      ) : null}

      <form method="post" action={form.action} className="tl-contact-form" aria-labelledby="contact-message-heading" data-contact-form noValidate>
        <SiteInput type="hidden" name="_token" value={form.csrfToken} />
        <SiteInput type="hidden" name="_contact_token" value={form.token} />

        <div className="tl-contact-honeypot" aria-hidden="true">
          <label htmlFor="contact-website">{t('marketing.contact.honeypot_label')}</label>
          <SiteInput id="contact-website" type="text" name="website" defaultValue="" tabIndex={-1} autoComplete="off" aria-hidden="true" />
        </div>

        <div className="tl-contact-field-row">
          <Field field="name" label={t('marketing.contact.name_label')} errors={errors}>
            <SiteInput id="contact-name" type="text" name="name" placeholder={t('marketing.contact.name_placeholder')} defaultValue={values.name ?? ''} minLength={2} maxLength={120} required aria-required="true" autoComplete="name" {...fieldA11y('name')} />
          </Field>
          <Field field="email" label={t('marketing.contact.email_label')} errors={errors}>
            <SiteInput id="contact-email" type="email" name="email" placeholder={t('marketing.contact.email_placeholder')} defaultValue={values.email ?? ''} maxLength={254} required aria-required="true" autoComplete="email" inputMode="email" {...fieldA11y('email')} />
          </Field>
        </div>

        <div className="tl-contact-field-row">
          <Field field="phone" label={t('marketing.contact.phone_label')} optional={t('marketing.contact.optional_label')} errors={errors}>
            {phone}
          </Field>
          <Field field="enquiry_type" label={t('marketing.contact.enquiry_type_label')} errors={errors}>
            <SiteSelect id="contact-enquiry-type" name="enquiry_type" required aria-required="true" defaultValue={values.enquiry_type ?? ''} {...fieldA11y('enquiry_type')}>
              <option value="">{t('marketing.contact.enquiry_type_placeholder')}</option>
              {form.enquiryTypes.map((type) => (
                <option key={type} value={type}>{t(`marketing.contact.enquiry_type_${type}`)}</option>
              ))}
            </SiteSelect>
          </Field>
        </div>

        <Field field="subject" label={t('marketing.contact.subject_label')} errors={errors}>
          <SiteInput id="contact-subject" type="text" name="subject" placeholder={t('marketing.contact.subject_placeholder')} defaultValue={values.subject ?? ''} minLength={3} maxLength={150} required aria-required="true" {...fieldA11y('subject')} />
        </Field>

        <Field field="message" label={t('marketing.contact.message_label')} errors={errors}>
          <SiteTextarea id="contact-message" name="message" placeholder={t('marketing.contact.message_placeholder')} rows={3} defaultValue={values.message ?? ''} minLength={20} maxLength={5000} required aria-required="true" {...fieldA11y('message')} />
        </Field>

        <div className="tl-contact-actions">
          <p id="contact-privacy-note" className="tl-contact-privacy-note">
            <ShieldCheckIcon width={18} height={18} />
            <span>{t('marketing.contact.privacy_note')} <a href={form.privacyUrl}>{t('marketing.contact.privacy_link')}</a></span>
          </p>

          <SiteButton type="submit" className="tl-btn tl-btn--primary tl-contact-submit" data-contact-submit>
            <span className="tl-contact-submit__loader" data-submit-loader hidden>
              <span className="tl-heartbeat-loader tl-heartbeat-loader--md tl-heartbeat-loader--on-primary" role="status">
                <span className="tl-heartbeat-loader__sr-only">{t('marketing.contact.loading_sr')}</span>
                <svg className="tl-heartbeat-loader__svg" viewBox="-16 2 632 56" preserveAspectRatio="xMidYMid meet" aria-hidden="true" focusable="false">
                  <path className="tl-heartbeat-loader__underlay" d="M0 30 H160 L190 30 L215 8 L240 52 L275 2 L310 40 L335 30 H600" fill="none" stroke="currentColor" strokeWidth="3.5" strokeLinecap="round" strokeLinejoin="round" />
                  <path className="tl-heartbeat-loader__trace" pathLength={100} d="M0 30 H160 L190 30 L215 8 L240 52 L275 2 L310 40 L335 30 H600" fill="none" stroke="currentColor" strokeWidth="4.75" strokeLinecap="round" strokeLinejoin="round" />
                </svg>
              </span>
            </span>
            <span data-submit-label>{t('marketing.contact.submit_label')}</span>
          </SiteButton>
        </div>
      </form>
    </div>
  );
}

function InfoBlock({ icon, title, children }: { icon: ReactNode; title: string; children: ReactNode }) {
  return (
    <div className="tl-contact-info-block">
      <span className="tl-contact-info-block__icon" aria-hidden="true">{icon}</span>
      <div>
        <h3>{title}</h3>
        {children}
      </div>
    </div>
  );
}

/** `.tl-contact-aside`: where to write, how access works, and the reply time. */
export function ContactAside({ email }: { email: string }) {
  const { t } = useT();

  return (
    <aside aria-labelledby="contact-details-heading">
      <div className="tl-contact-aside">
        <h2 id="contact-details-heading">{t('marketing.contact.aside_heading')}</h2>
        <InfoBlock icon={<EnvelopeIcon className="tl-contact-icon" width={18} height={18} />} title={t('marketing.contact.aside_email_title')}>
          <a className="tl-contact-email" href={`mailto:${email}`}><span dir="ltr">{email}</span></a>
        </InfoBlock>
        <InfoBlock icon={<UserPlusIcon className="tl-contact-icon" width={18} height={18} />} title={t('marketing.contact.aside_access_title')}>
          <p>{t('marketing.contact.aside_access_copy')}</p>
        </InfoBlock>
        <InfoBlock icon={<ClockIcon className="tl-contact-icon" width={18} height={18} />} title={t('marketing.contact.aside_response_title')}>
          <p>{t('marketing.contact.aside_response_copy')}</p>
        </InfoBlock>
      </div>
      <img className="tl-contact-illustration" src="/Images/contact-therapist.webp" alt="" width={912} height={480} decoding="async" />
    </aside>
  );
}

/** Production's <main class="tl-main tl-contact-main"> body, then `.tl-contact-section`: header, then the form panel and the side card. */
export function ContactSection({ email, children }: { email: string; children: ReactNode }) {
  const { t } = useT();

  return (
    <div className="tl-contact-page tl-main tl-contact-main">
      <section className="tl-contact-section tl-support-background" aria-labelledby="contact-form-heading">
        <div className="tl-contact-container">
          <header className="tl-contact-header">
            <h1 id="contact-form-heading" className="tl-contact-page-title">{t('marketing.contact.page_title')}</h1>
            <p className="tl-contact-header__lead">{t('marketing.contact.header_lead')}</p>
          </header>
          <div className="tl-contact-grid">{children}</div>
        </div>
      </section>
      <I18nScript email={email} />
    </div>
  );
}
