import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { z } from 'zod';
import { Alert } from '@/components/common/Alert';
import { Button } from '@/components/common/Button';
import { Field } from '@/components/common/Field';
import { ClockIcon, Icon, MailIcon, UserPlusIcon } from '@/components/common/icons';
import { Input } from '@/components/common/Input';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { Select } from '@/components/common/Select';
import { Textarea } from '@/components/common/Textarea';
import { api } from '@/lib/api/client';
import { axiosFieldErrors, axiosMessage } from '@/lib/api/errors';
import { useT } from '@/lib/i18n/I18nProvider';
import type { PhoneCountryOption } from '@/lib/phone';
import { RichText } from '../RichText';
import type { ContactPageProps } from '../schema';

type Form = ContactPageProps['form'];
type FieldName = 'name' | 'email' | 'phone' | 'enquiry_type' | 'subject' | 'message';
type Values = Record<FieldName, string>;

const FIELDS: FieldName[] = ['name', 'email', 'phone', 'enquiry_type', 'subject', 'message'];

const PANEL = 'min-w-0 rounded-[0.875rem] border border-foreground/10 bg-background shadow-card';

/** The browser checks of the contact form, with their messages. */
function fieldSchemas(t: (key: string) => string): Record<FieldName, z.ZodType<string>> {
  return {
    name: z.string().trim().min(2, t('marketing.contact.js.name_min')),
    email: z.string().trim().min(1, t('marketing.contact.js.email_required')).pipe(z.email(t('marketing.contact.js.email_invalid'))),
    phone: z.string().trim().refine((value) => value.length === 0 || value.length >= 7, t('marketing.contact.js.phone_min')),
    enquiry_type: z.string().min(1, t('marketing.contact.js.enquiry_type_required')),
    subject: z.string().trim().min(3, t('marketing.contact.js.subject_min')),
    message: z.string().trim().min(20, t('marketing.contact.js.message_min')),
  };
}

function initialValues(form: Form): Values {
  return Object.fromEntries(FIELDS.map((field) => [field, form.values[field] ?? ''])) as Values;
}

function fieldId(field: FieldName): string {
  return `contact-${field.replace('_', '-')}`;
}

/** The enquiry form: checks each field on blur and input, posts JSON, keeps a fresh one-time token. */
export function ContactForm({ form }: { form: Form }) {
  const { t } = useT();
  const schemas = fieldSchemas(t);
  const [values, setValues] = useState<Values>(() => initialValues(form));
  const [errors, setErrors] = useState<Partial<Record<FieldName, string>>>(form.errors);
  const [touched, setTouched] = useState<Partial<Record<FieldName, boolean>>>({});
  const [serverErrors, setServerErrors] = useState<Partial<Record<FieldName, string>>>(form.errors);
  const [success, setSuccess] = useState<string | null>(form.success);
  const [failure, setFailure] = useState<string | null>(form.error);
  const [token, setToken] = useState(form.token);
  const [honeypot, setHoneypot] = useState('');
  const [busy, setBusy] = useState(false);
  const [phoneOptions, setPhoneOptions] = useState<PhoneCountryOption[]>([]);
  const feedbackRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    let alive = true;
    api
      .get<{ data: PhoneCountryOption[] }>(form.phoneCountriesUrl, { baseURL: '' })
      .then(({ data }) => alive && setPhoneOptions(data.data))
      .catch(() => undefined);

    return () => {
      alive = false;
    };
  }, [form.phoneCountriesUrl]);

  useEffect(() => {
    if (form.success !== null || form.error !== null || Object.keys(form.errors).length > 0) {
      feedbackRef.current?.focus();
    }
  }, [form.error, form.errors, form.success]);

  const check = (field: FieldName, value: string): string | undefined => {
    const result = schemas[field].safeParse(value);

    return result.success ? undefined : result.error.issues[0]?.message;
  };

  const change = (field: FieldName) => (value: string) => {
    setValues((current) => ({ ...current, [field]: value }));
    setTouched((current) => ({ ...current, [field]: true }));
    setErrors((current) => ({ ...current, [field]: value.trim() === '' && field === 'phone' ? undefined : check(field, value) }));
  };

  const blur = (field: FieldName) => () => {
    setTouched((current) => ({ ...current, [field]: true }));
    setErrors((current) => ({ ...current, [field]: values[field].trim() === '' && field === 'phone' ? undefined : check(field, values[field]) }));
  };

  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const found = Object.fromEntries(FIELDS.map((field) => [field, check(field, values[field])]).filter(([, message]) => message !== undefined));
    setErrors(found);
    setTouched(Object.fromEntries(FIELDS.map((field) => [field, true])));

    if (Object.keys(found).length > 0) {
      document.getElementById(fieldId(Object.keys(found)[0] as FieldName))?.focus();

      return;
    }

    setBusy(true);
    setFailure(null);
    setSuccess(null);
    setServerErrors({});

    try {
      const { data } = await api.post<{ ok: boolean; message?: string; token?: string; reload?: boolean }>(
        form.action,
        { ...values, website: honeypot, _contact_token: token },
        { baseURL: '' },
      );

      if (data.reload) {
        window.location.reload();

        return;
      }

      setSuccess(data.message ?? '');
      setValues(initialValues({ ...form, values: {} }));
      setTouched({});
      setErrors({});
      if (data.token) {
        setToken(data.token);
      }
    } catch (error) {
      const fieldErrors = axiosFieldErrors(error) as Partial<Record<FieldName, string>>;
      setServerErrors(fieldErrors);
      setErrors(fieldErrors);
      if (Object.keys(fieldErrors).length === 0) {
        setFailure(axiosMessage(error) || t('marketing.contact.failure_message', { email: form.contactEmail }));
      }
    } finally {
      setBusy(false);
      window.requestAnimationFrame(() => feedbackRef.current?.focus());
    }
  };

  const labels: Record<FieldName, string> = {
    name: t('marketing.contact.name_label'),
    email: t('marketing.contact.email_label'),
    phone: t('marketing.contact.phone_label'),
    enquiry_type: t('marketing.contact.enquiry_type_label'),
    subject: t('marketing.contact.subject_label'),
    message: t('marketing.contact.message_label'),
  };
  const valid = (field: FieldName) => (touched[field] && errors[field] === undefined && values[field].trim() !== '' ? t('marketing.contact.js.field_valid') : undefined);
  const summary = FIELDS.filter((field) => serverErrors[field]);

  return (
    <div className={`${PANEL} px-[1.35rem] py-5`}>
      <div ref={feedbackRef} tabIndex={-1} className="grid gap-3 focus:outline-none [&:not(:empty)]:mb-4">
        {success !== null ? (
          <div role="status" aria-live="polite">
            <Alert tone="success"><RichText text={success} /></Alert>
          </div>
        ) : null}
        {failure !== null ? (
          <div role="alert" aria-live="assertive">
            <Alert tone="danger">
              {failure}{' '}
              <a href={`mailto:${form.contactEmail}`} className="font-semibold underline underline-offset-2">
                {t('marketing.contact.error_email_prefix')} <span dir="ltr">{form.contactEmail}</span>
              </a>
            </Alert>
          </div>
        ) : null}
        {summary.length > 0 ? (
          <div role="alert" aria-labelledby="contact-validation-heading">
            <Alert tone="danger" title={<span id="contact-validation-heading">{t('marketing.contact.validation_summary_heading')}</span>}>
              <ul className="m-0 grid list-disc gap-1 ps-5">
                {summary.map((field) => (
                  <li key={field}>
                    <a href={`#${fieldId(field)}`} className="underline underline-offset-2">{serverErrors[field]}</a>
                  </li>
                ))}
              </ul>
            </Alert>
          </div>
        ) : null}
      </div>

      <form method="post" action={form.action} noValidate onSubmit={(event) => void submit(event)} className="grid gap-[0.85rem]">
        <div aria-hidden="true" className="absolute -start-[9999px] size-px overflow-hidden">
          <Field id="contact-website" label={t('marketing.contact.honeypot_label')}>
            <Input name="website" tabIndex={-1} autoComplete="off" value={honeypot} onChange={(event) => setHoneypot(event.target.value)} />
          </Field>
        </div>

        <Row>
          <Field id={fieldId('name')} label={labels.name} required error={errors.name} hint={valid('name')}>
            <Input name="name" placeholder={t('marketing.contact.name_placeholder')} minLength={2} maxLength={120} required autoComplete="name" invalid={errors.name !== undefined} value={values.name} onChange={(event) => change('name')(event.target.value)} onBlur={blur('name')} />
          </Field>
          <Field id={fieldId('email')} label={labels.email} required error={errors.email} hint={valid('email')}>
            <Input type="email" name="email" placeholder={t('marketing.contact.email_placeholder')} maxLength={254} required autoComplete="email" inputMode="email" invalid={errors.email !== undefined} value={values.email} onChange={(event) => change('email')(event.target.value)} onBlur={blur('email')} />
          </Field>
        </Row>

        <Row>
          <Field id={fieldId('phone')} label={<>{labels.phone} <span className="ms-1 text-xs font-medium text-muted-foreground">{t('marketing.contact.optional_label')}</span></>} error={errors.phone} hint={valid('phone')}>
            <PhoneCountryInput id={fieldId('phone')} name="phone" options={phoneOptions} value={values.phone} invalid={errors.phone !== undefined} onChange={change('phone')} onBlur={blur('phone')} lebaneseDigitsError={t('marketing.waitlist.lebanese_digits_error')} />
          </Field>
          <Field id={fieldId('enquiry_type')} label={labels.enquiry_type} required error={errors.enquiry_type} hint={valid('enquiry_type')}>
            <Select name="enquiry_type" required invalid={errors.enquiry_type !== undefined} value={values.enquiry_type} onChange={(event) => change('enquiry_type')(event.target.value)} onBlur={blur('enquiry_type')}>
              <option value="">{t('marketing.contact.enquiry_type_placeholder')}</option>
              {form.enquiryTypes.map((type) => (
                <option key={type} value={type}>{t(`marketing.contact.enquiry_type_${type}`)}</option>
              ))}
            </Select>
          </Field>
        </Row>

        <Field id={fieldId('subject')} label={labels.subject} required error={errors.subject} hint={valid('subject')}>
          <Input name="subject" placeholder={t('marketing.contact.subject_placeholder')} minLength={3} maxLength={150} required invalid={errors.subject !== undefined} value={values.subject} onChange={(event) => change('subject')(event.target.value)} onBlur={blur('subject')} />
        </Field>

        <Field id={fieldId('message')} label={labels.message} required error={errors.message} hint={valid('message')}>
          <Textarea name="message" placeholder={t('marketing.contact.message_placeholder')} rows={6} minLength={20} maxLength={5000} required aria-describedby="contact-privacy-note" invalid={errors.message !== undefined} value={values.message} onChange={(event) => change('message')(event.target.value)} onBlur={blur('message')} />
        </Field>

        <p id="contact-privacy-note" className="m-0 text-xs leading-normal text-muted-foreground">
          {t('marketing.contact.privacy_note')} <a href={form.privacyUrl} className="font-semibold text-primary underline underline-offset-2">{t('marketing.contact.privacy_link')}</a>
        </p>

        <div>
          <Button type="submit" busy={busy} busyLabel={t('marketing.contact.submitting')}>{t('marketing.contact.submit_label')}</Button>
        </div>
      </form>
    </div>
  );
}

function Row({ children }: { children: ReactNode }) {
  return <div className="grid grid-cols-2 gap-3 max-sm:grid-cols-1">{children}</div>;
}

function InfoBlock({ icon, title, children }: { icon: Parameters<typeof Icon>[0]['icon']; title: string; children: ReactNode }) {
  return (
    <div className="flex items-start gap-3 border-t border-foreground/10 py-3.5 first-of-type:border-t-0">
      <span aria-hidden="true" className="inline-flex size-9 flex-none items-center justify-center rounded-xl bg-primary/10 text-primary">
        <Icon icon={icon} size="sm" />
      </span>
      <div className="min-w-0">
        <h3 className="m-0 mb-1 text-sm font-bold text-foreground">{title}</h3>
        {children}
      </div>
    </div>
  );
}

/** The side card: where to write, how access works, and the reply time. */
export function ContactAside({ email }: { email: string }) {
  const { t } = useT();

  return (
    <aside aria-labelledby="contact-details-heading" className={`${PANEL} sticky top-20 flex flex-col px-[1.15rem] py-[1.1rem] max-[900px]:static`}>
      <div className="mb-[0.35rem]">
        <p className="m-0 mb-2 text-caption font-extrabold uppercase leading-[1.3] tracking-[0.14em] text-primary">{t('marketing.contact.aside_eyebrow')}</p>
        <h2 id="contact-details-heading" className="m-0 text-[1.05rem] font-bold leading-tight tracking-[-0.02em] text-primary">{t('marketing.contact.aside_heading')}</h2>
      </div>
      <InfoBlock icon={MailIcon} title={t('marketing.contact.aside_email_title')}>
        <a href={`mailto:${email}`} className="text-sm font-semibold text-primary"><span dir="ltr">{email}</span></a>
      </InfoBlock>
      <InfoBlock icon={UserPlusIcon} title={t('marketing.contact.aside_access_title')}>
        <p className="m-0 text-sm leading-normal text-muted-foreground">{t('marketing.contact.aside_access_copy')}</p>
      </InfoBlock>
      <InfoBlock icon={ClockIcon} title={t('marketing.contact.aside_response_title')}>
        <p className="m-0 text-sm leading-normal text-muted-foreground">{t('marketing.contact.aside_response_copy')}</p>
      </InfoBlock>
    </aside>
  );
}

/** The page header: eyebrow, the page's h1, and the lead. */
export function ContactHeader() {
  const { t } = useT();

  return (
    <header className="mb-6 max-w-xl">
      <p className="m-0 mb-2 text-caption font-extrabold uppercase leading-[1.3] tracking-[0.14em] text-primary">{t('marketing.contact.eyebrow')}</p>
      <h1 id="contact-form-heading" className="m-0 text-balance text-[clamp(1.5rem,3vw,1.875rem)] font-bold leading-[1.2] tracking-[-0.03em] text-primary">{t('marketing.contact.page_title')}</h1>
      <p className="mt-2 mb-0 max-w-[40ch] text-body-sm leading-[1.55] text-muted-foreground">{t('marketing.contact.header_lead')}</p>
    </header>
  );
}

/** `.tl-contact-section`: header, then the form and the side card. */
export function ContactSection({ children, aside }: { children: ReactNode; aside: ReactNode }) {
  return (
    <section aria-labelledby="contact-form-heading" className="bg-background px-[clamp(1.25rem,4vw,2rem)] pt-6 pb-[clamp(2rem,4vw,3rem)]">
      <div className="mx-auto w-[min(100%,1040px)]">
        <ContactHeader />
        <div className="grid grid-cols-[minmax(0,1fr)_minmax(18rem,22rem)] items-start gap-5 max-[900px]:grid-cols-1">
          {children}
          {aside}
        </div>
      </div>
    </section>
  );
}
