import type { ReactNode } from 'react';
import { Body, Container, Head, Heading, Html, Preview, Section } from '@react-email/components';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { mailTokens, type MailPortal } from './tokens';

/**
 * The frame of every React Email template (today's resources/views/mail/*): a centered card on the
 * page surface, a brand header with the title and the accent rule, then the body and an optional
 * footer. `lang` and `dir` follow the render locale. Every style is inline (mail clients).
 */
export function MailLayout({
  title,
  preview,
  portal = 'site',
  footer,
  children,
}: {
  title: string;
  /** Inbox preview line. */
  preview?: string;
  /** Whose brand color the header uses. */
  portal?: MailPortal;
  footer?: ReactNode;
  children?: ReactNode;
}) {
  const { locale, dir } = useLocale();
  const tokens = mailTokens(portal);
  const start = dir === 'rtl' ? 'right' : 'left';

  return (
    <Html lang={locale} dir={dir}>
      <Head>
        <title>{title}</title>
      </Head>
      {preview !== undefined ? <Preview>{preview}</Preview> : null}
      <Body style={{ margin: 0, padding: '24px', backgroundColor: tokens.surface, fontFamily: tokens.fontFamily, color: tokens.foreground }}>
        <Container
          style={{
            maxWidth: '640px',
            margin: '0 auto',
            overflow: 'hidden',
            border: `1px solid ${tokens.border}`,
            borderRadius: tokens.radius,
            backgroundColor: tokens.card,
          }}
        >
          <Section style={{ padding: '20px 24px', borderBottom: `4px solid ${tokens.accent}`, backgroundColor: tokens.primary }}>
            <Heading as="h1" style={{ margin: 0, color: tokens.primaryForeground, fontSize: '20px', lineHeight: 1.35, textAlign: start }}>
              {title}
            </Heading>
          </Section>
          <Section style={{ padding: '24px', fontSize: '14px', lineHeight: 1.55, textAlign: start }}>{children}</Section>
          {footer !== undefined ? (
            <Section style={{ padding: '16px 24px', borderTop: `1px solid ${tokens.border}`, color: tokens.mutedForeground, fontSize: '12px', lineHeight: 1.5, textAlign: start }}>
              {footer}
            </Section>
          ) : null}
        </Container>
      </Body>
    </Html>
  );
}
