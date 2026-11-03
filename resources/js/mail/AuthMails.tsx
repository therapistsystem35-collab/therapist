import type { ReactNode } from 'react';
import { z } from 'zod';
import { useT } from '@/lib/i18n/I18nProvider';
import { MailLayout } from './MailLayout';
import { MailLink, MailText } from './parts';

/**
 * The account emails (App\Notifications\Auth\Mail\*): the password reset code and the lockout notice.
 * They keep what Laravel's mail layout carried: the link to the app and the copyright line.
 */
const accountMail = z.object({
  /** The app's home URL. */
  appUrl: z.string().url(),
  year: z.number().int(),
});

export const resetCodeSchema = accountMail.extend({ code: z.string().min(1) });
export const accountLockedSchema = accountMail;

export type ResetCodeProps = z.infer<typeof resetCodeSchema>;
export type AccountLockedProps = z.infer<typeof accountLockedSchema>;

export const accountLockedFixture: AccountLockedProps = { appUrl: 'https://theralink.test', year: 2026 };
export const resetCodeFixture: ResetCodeProps = { ...accountLockedFixture, code: '482913' };

function AccountMail({ title, appUrl, year, children }: AccountLockedProps & { title: string; children: ReactNode }) {
  const { t } = useT();

  return (
    <MailLayout
      title={title}
      footer={
        <>
          <MailText muted>
            <MailLink href={appUrl}>{t('mail.auth.brand')}</MailLink>
          </MailText>
          <MailText muted>{t('mail.auth.copyright', { year })}</MailText>
        </>
      }
    >
      <MailText strong>{t('mail.auth.greeting')}</MailText>
      {children}
      <MailText>{t('mail.auth.sign_off')}</MailText>
    </MailLayout>
  );
}

export function ResetCodeMail({ code, ...props }: ResetCodeProps) {
  const { t } = useT();

  return (
    <AccountMail {...props} title={t('mail.reset_code.subject')}>
      <MailText>
        {t('mail.reset_code.code')} <strong>{code}</strong>
      </MailText>
      <MailText>{t('mail.reset_code.expires')}</MailText>
      <MailText muted>{t('mail.reset_code.ignore')}</MailText>
    </AccountMail>
  );
}

export function AccountLockedMail(props: AccountLockedProps) {
  const { t } = useT();

  return (
    <AccountMail {...props} title={t('mail.account_locked.subject')}>
      <MailText>{t('mail.account_locked.attempts')}</MailText>
      <MailText>{t('mail.account_locked.locked')}</MailText>
      <MailText>{t('mail.account_locked.advice')}</MailText>
    </AccountMail>
  );
}
