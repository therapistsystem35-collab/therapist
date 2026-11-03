import { Text } from '@react-email/components';
import { PrintBadge } from '@print/components/PrintBadge';
import { PrintDescriptionList } from '@print/components/PrintDescriptionList';
import { PrintTable } from '@print/components/PrintTable';
import { DocumentHeader, FooterConfidential, FooterFixed, PrintLayout, PrintSection } from '@print/PrintLayout';
import { MailLayout } from '@mail/MailLayout';
import { BlogCard } from '@site/components/content/BlogCard';
import { Prose } from '@site/components/content/Prose';
import { JsonLd, organizationJsonLd } from '@site/components/head/JsonLd';
import { Seo } from '@site/components/head/Seo';
import { SiteLayout } from '@site/components/layout/SiteLayout';
import { StatusLayout } from '@site/components/layout/StatusLayout';
import { ButtonAnchor } from '@/components/common/Button';
import { TriangleAlertIcon } from '@/components/common/icons';
import { Section } from '@site/components/sections/Section';
import type { SiteChrome } from '@site/components/types';

export interface KitProps {
  heading: string;
  body: string;
}

const CHROME: SiteChrome = {
  links: {
    home: '/en/home',
    about: '/en/about',
    blog: '/en/blog',
    policies: '/en/policies',
    contact: '/en/contact',
    signIn: '/login',
    locales: { en: '/en/home', ar: '/ar/home' },
  },
  contact: { phoneE164: '+96170123456', phoneDisplay: '+961 70 123 456', email: 'info@theralink.cloud', instagramUrl: 'https://www.instagram.com/theralink.lb' },
  current: 'home',
};

/** The site kit server-rendered: layout, head facts, structured data, a section, prose and a card. */
export function KitSite({ heading, body }: KitProps) {
  return (
    <SiteLayout {...CHROME}>
      <Seo title={heading} description={body} canonical="https://theralink.cloud/en/home" locale="en" siteName={heading} alternates={{ en: 'https://theralink.cloud/en/home' }} />
      <JsonLd node={organizationJsonLd({ name: heading, url: 'https://theralink.cloud', logo: 'https://theralink.cloud/Images/Logo-dashboards.webp' })} />
      <Section id="kit" heading={heading} lead={body}>
        <Prose html={`<p>${body}</p>`} />
        <BlogCard post={{ url: '/en/blog/kit', title: heading, excerpt: body, published: { iso: '2026-11-03', label: 'Nov 3, 2026' }, minutes: 3 }} />
      </Section>
    </SiteLayout>
  );
}

/** StatusLayout (error and maintenance pages) with router-free ButtonAnchor actions. */
export function KitStatus({ heading, body }: KitProps) {
  return (
    <StatusLayout
      icon={TriangleAlertIcon}
      tone="warning"
      code="419"
      title={heading}
      message={body}
      actions={(
        <>
          <ButtonAnchor href="/en/home">{heading}</ButtonAnchor>
          <ButtonAnchor href="/login" variant="secondary">{body}</ButtonAnchor>
        </>
      )}
    />
  );
}

/** MailLayout with a body paragraph and a footer. */
export function KitMail({ heading, body }: KitProps) {
  return (
    <MailLayout title={heading} preview={body} footer={<Text>{body}</Text>}>
      <Text>{body}</Text>
    </MailLayout>
  );
}

/** PrintLayout with a header, a section, a table, a description list, a badge and both footers. */
export function KitPrint({ heading, body }: KitProps) {
  return (
    <PrintLayout
      title={heading}
      header={<DocumentHeader title={heading} clinic={{ name: heading, lines: [body] }} meta={[body]} />}
      footer={(
        <>
          <FooterConfidential start={body} end={heading} />
          <FooterFixed>{body}</FooterFixed>
        </>
      )}
    >
      <PrintSection title={heading}>
        <PrintDescriptionList items={[{ key: 'a', label: heading, value: body }]} columns={2} />
        <PrintTable columns={[{ key: 'a', header: heading }, { key: 'b', header: body, align: 'end' }]} rows={[{ a: body, b: <PrintBadge tone="success">{heading}</PrintBadge> }]} />
      </PrintSection>
    </PrintLayout>
  );
}
