import { useT } from '@/lib/i18n/I18nProvider';
import { ContactAside, ContactForm, ContactSection } from '@site/marketing/contact/ContactSections';
import { MarketingLayout } from '@site/marketing/MarketingLayout';
import type { ContactPageProps } from '@site/marketing/schema';

/** /{locale}/contact (was resources/views/public/contact.blade.php). */
export function ContactPage({ chrome, seo, form }: ContactPageProps) {
  const { t } = useT();

  return (
    <MarketingLayout
      chrome={chrome}
      seo={seo}
      head={{
        title: t('marketing.contact.meta_title'),
        description: t('marketing.contact.meta_description'),
        ogTitle: t('marketing.contact.og_title'),
        ogDescription: t('marketing.contact.og_description'),
        twitterTitle: t('marketing.contact.twitter_title'),
        twitterDescription: t('marketing.contact.twitter_description'),
      }}
    >
      <ContactSection aside={<ContactAside email={form.contactEmail} />}>
        <ContactForm form={form} />
      </ContactSection>
    </MarketingLayout>
  );
}
