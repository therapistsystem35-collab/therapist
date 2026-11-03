import { Fragment, type ReactNode } from 'react';
import { Button, Link, Section, Text } from '@react-email/components';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { mailTokens, type MailPortal } from './tokens';

/**
 * Body pieces shared by the mail templates, inside MailLayout. Copy comes from the template; every
 * style is inline and reads the mail tokens.
 */

const TEXT = { margin: '0 0 12px', fontSize: '14px', lineHeight: 1.55 } as const;

export function MailText({ children, strong = false, muted = false, portal = 'site' }: { children: ReactNode; strong?: boolean; muted?: boolean; portal?: MailPortal }) {
  const tokens = mailTokens(portal);

  return (
    <Text style={{ ...TEXT, color: muted ? tokens.mutedForeground : tokens.foreground, fontSize: strong ? '16px' : TEXT.fontSize, fontWeight: strong ? 700 : 400 }}>
      {children}
    </Text>
  );
}

/**
 * Text that keeps the visitor's line breaks (messages typed into a form). Breaks become `<br>`: the
 * plain-text part ignores `white-space`.
 */
export function MailPreformatted({ text, portal = 'site' }: { text: string; portal?: MailPortal }) {
  const tokens = mailTokens(portal);
  const lines = text.split(/\r?\n/);

  return (
    <Text style={{ ...TEXT, margin: 0, color: tokens.foreground, whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}>
      {lines.map((line, index) => (
        <Fragment key={index}>
          {index > 0 ? <br /> : null}
          {line}
        </Fragment>
      ))}
    </Text>
  );
}

export interface MailDetail {
  label: string;
  value: ReactNode;
}

/**
 * Label and value rows (a presentation table, so every client keeps the columns). Each cell holds a
 * paragraph: the plain-text part runs bare table cells together.
 */
export function MailDetails({ rows, portal = 'site' }: { rows: MailDetail[]; portal?: MailPortal }) {
  const tokens = mailTokens(portal);
  const { dir } = useLocale();
  const gap = dir === 'rtl' ? { paddingLeft: '12px' } : { paddingRight: '12px' };
  const start = dir === 'rtl' ? 'right' : 'left';
  const cell = { margin: 0, fontSize: '14px', lineHeight: 1.5 } as const;

  return (
    <table role="presentation" cellPadding={0} cellSpacing={0} style={{ margin: '0 0 20px', borderCollapse: 'collapse' }}>
      <tbody>
        {rows.map((row) => (
          <tr key={row.label}>
            <td style={{ padding: '4px 0', ...gap, verticalAlign: 'top', textAlign: start, whiteSpace: 'nowrap' }}>
              <Text style={{ ...cell, color: tokens.mutedForeground }}>{row.label}</Text>
            </td>
            <td style={{ padding: '4px 0', textAlign: start, overflowWrap: 'anywhere' }}>
              <Text style={{ ...cell, color: tokens.foreground }}>{row.value}</Text>
            </td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}

/** A boxed note: a colored edge on the start side and a tinted background. */
export function MailNote({ children, portal = 'site' }: { children: ReactNode; portal?: MailPortal }) {
  const tokens = mailTokens(portal);
  const { dir } = useLocale();
  const edge = dir === 'rtl' ? { borderRight: `4px solid ${tokens.primary}` } : { borderLeft: `4px solid ${tokens.primary}` };

  return (
    <Section style={{ margin: '0 0 20px', padding: '12px 14px', ...edge, backgroundColor: tokens.muted }}>
      <Text style={{ ...TEXT, margin: 0, color: tokens.foreground }}>{children}</Text>
    </Section>
  );
}

/** A titled box around free text. */
export function MailPanel({ title, children, portal = 'site' }: { title: string; children: ReactNode; portal?: MailPortal }) {
  const tokens = mailTokens(portal);

  return (
    <Section style={{ margin: '20px 0 0', padding: '16px', border: `1px solid ${tokens.border}`, borderRadius: tokens.radius, backgroundColor: tokens.muted }}>
      <Text style={{ ...TEXT, margin: '0 0 8px', color: tokens.mutedForeground, fontSize: '13px', fontWeight: 700 }}>{title}</Text>
      {children}
    </Section>
  );
}

/** The one call to action. */
export function MailButton({ href, children, portal = 'site' }: { href: string; children: ReactNode; portal?: MailPortal }) {
  const tokens = mailTokens(portal);

  return (
    <Section style={{ margin: '4px 0 8px' }}>
      <Button
        href={href}
        style={{ display: 'inline-block', padding: '12px 20px', borderRadius: '8px', backgroundColor: tokens.primary, color: tokens.primaryForeground, fontSize: '14px', fontWeight: 700, textDecoration: 'none' }}
      >
        {children}
      </Button>
    </Section>
  );
}

export function MailLink({ href, children, portal = 'site' }: { href: string; children: ReactNode; portal?: MailPortal }) {
  const tokens = mailTokens(portal);

  return (
    <Link href={href} style={{ color: tokens.primary, textDecoration: 'underline' }}>
      {children}
    </Link>
  );
}
