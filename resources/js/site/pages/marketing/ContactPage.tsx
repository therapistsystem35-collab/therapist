import { ContactAside, ContactPanel, ContactSection } from '@site/marketing/contact/ContactSections';
import { MarketingLayout } from '@site/marketing/MarketingLayout';
import { PhonePicker } from '@site/marketing/phone/PhonePicker';
import type { ContactPageProps } from '@site/marketing/schema';
import { useT } from '@/lib/i18n/I18nProvider';

/** /{locale}/contact. */
export function ContactPage({ chrome, form }: ContactPageProps) {
  const { t } = useT();

  const phone = (
    <PhonePicker
      id="contact-phone"
      countries={form.phoneCountries}
      selectedIso={form.phone.iso}
      local={form.phone.local}
      value={form.values.phone ?? ''}
      placeholder={t('marketing.waitlist.phone_default_placeholder')}
      describedBy={form.errors.phone ? 'contact-phone-error' : undefined}
      invalid={Boolean(form.errors.phone)}
    />
  );

  return (
    <MarketingLayout chrome={chrome}>
      <ContactSection email={form.contactEmail}>
        <ContactPanel form={form} phone={phone} />
        <ContactAside email={form.contactEmail} />
      </ContactSection>
    </MarketingLayout>
  );
}
