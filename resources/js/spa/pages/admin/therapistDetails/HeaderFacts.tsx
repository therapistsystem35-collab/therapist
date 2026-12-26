import { copyAdminValue } from '@/lib/admin/copy';
import { useState, type ReactNode } from 'react';
import { PlainList } from '@/components/common/layout/layout';
import { CalendarIcon, CheckIcon, CopyIcon, Icon, MailIcon, PhoneIcon, StethoscopeIcon, type IconComponent } from '@/components/common/icons';
import { IconButton } from '@/components/common/IconButton';
import { Ltr } from '@/components/common/Ltr';
import { t } from '@/lib/i18n/t';
import { formatDate } from '@/lib/admin/format';
import { isBlank } from './shared';
import type { TherapistDetail } from '../../../lib/api/admin/therapists';

function Fact({ icon, label, children }: { icon: IconComponent; label: string; children: ReactNode }) {
  return (
    <li className="flex items-center gap-1.5">
      <Icon icon={icon} />
      <span className="sr-only">{label}</span>
      {children}
    </li>
  );
}

/** The identity line of the header: email (with copy), phone, specialty and member-since. A fact with no value is left out. */
export function HeaderFacts({ therapist }: { therapist: TherapistDetail }) {
  const [copied, setCopied] = useState(false);

  const copyEmail = async () => {
    if (await copyAdminValue(therapist.email)) {
      setCopied(true);
      window.setTimeout(() => setCopied(false), 1600);
    } else {
      setCopied(false);
    }
  };

  const hasEmail = !isBlank(therapist.email);
  const hasPhone = !isBlank(therapist.phone_display);
  const hasSpecialty = !isBlank(therapist.specialty);
  const hasSince = !isBlank(therapist.registration_date) && formatDate(therapist.registration_date) !== '—';

  return (
    <PlainList layout="wrap">
      {hasEmail ? (
        <Fact icon={MailIcon} label={t('admin.therapist_details.email')}>
          <Ltr>{therapist.email}</Ltr>
          <IconButton
            size="sm"
            label={copied ? t('admin.therapist_details.copied_email_named', { email: therapist.email }) : t('admin.therapist_details.copy_email_named', { email: therapist.email })}
            icon={<Icon icon={copied ? CheckIcon : CopyIcon} />}
            onClick={() => void copyEmail()}
          />
        </Fact>
      ) : null}
      {hasPhone ? <Fact icon={PhoneIcon} label={t('admin.therapist_details.phone_number')}><Ltr>{therapist.phone_display}</Ltr></Fact> : null}
      {hasSpecialty ? <Fact icon={StethoscopeIcon} label={t('admin.therapist_details.specialty')}>{therapist.specialty}</Fact> : null}
      {hasSince ? (
        <Fact icon={CalendarIcon} label={t('admin.therapist_details.member_since')}>
          {t('admin.therapist_details.member_since_date', { date: formatDate(therapist.registration_date) })}
        </Fact>
      ) : null}
    </PlainList>
  );
}
