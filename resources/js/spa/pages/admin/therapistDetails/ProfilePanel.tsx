import { Card } from '@/components/common/Card';
import { DescriptionList } from '@/components/common/DescriptionList';
import { type TherapistDetail } from '../../../lib/api/admin/therapists';
import { t } from '@/lib/i18n/t';

export function ProfilePanel({ row }: { row: TherapistDetail }) {
  return (
    <Card title={t('admin.therapist_details.information')}>
      <DescriptionList
        columns={6}
        items={[
          {
            label: t('admin.therapist_details.contact_info'),
            value: (
              <span className="flex flex-col gap-1">
                <span className="break-all">{row.email}</span>
                <span className="text-xs font-normal text-muted-foreground">{t('admin.therapist_details.official_email_for_account_and_verification')}</span>
              </span>
            ),
          },
          { label: t('admin.therapist_details.phone_number'), value: row.phone_display },
          { label: t('admin.therapist_details.registration_date'), value: row.registration_date || '—' },
          { label: t('admin.therapist_details.last_login'), value: row.last_login_at },
          { label: t('admin.therapist_details.specialty_category'), value: row.specialty || '—' },
          { label: t('admin.therapist_details.password'), value: row.has_known_password ? '••••••••' : 'Not set' },
        ]}
      />
    </Card>
  );
}
