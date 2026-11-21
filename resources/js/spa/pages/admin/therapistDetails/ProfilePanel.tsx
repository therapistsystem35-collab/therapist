import { Card } from '@/components/common/Card';
import { DescriptionList } from '@/components/common/DescriptionList';
import { Stack } from '@/components/common/layout/layout';
import { Text } from '@/components/common/Text';
import { type TherapistDetail } from '../../../lib/api/admin/therapists';
import { t } from '@/lib/i18n/t';

export function ProfilePanel({ row }: { row: TherapistDetail }) {
  return (
    <Card title={t('admin.therapist_details.information')}>
      <DescriptionList
        columns={6}
        wrap
        items={[
          {
            label: t('admin.therapist_details.contact_info'),
            value: (
              <Stack gap="2">
                <Text as="span" dir="ltr">{row.email}</Text>
                <Text as="span" size="caption" tone="muted" weight="regular">
                  {t('admin.therapist_details.official_email_for_account_and_verification')}
                </Text>
              </Stack>
            ),
          },
          { label: t('admin.therapist_details.phone_number'), value: row.phone_display },
          { label: t('admin.therapist_details.registration_date'), value: row.registration_date || '—' },
          { label: t('admin.therapist_details.last_login'), value: row.last_login_at },
          { label: t('admin.therapist_details.specialty_category'), value: row.specialty || '—' },
          {
            label: t('admin.therapist_details.password'),
            value: row.has_known_password ? (
              <Stack gap="2">
                <Text as="span" dir="ltr">{'••••••••'}</Text>
                <Text as="span" size="caption" tone="muted" weight="regular">
                  {t('admin.therapist_details.hidden_from_admins')}
                </Text>
              </Stack>
            ) : '—',
          },
        ]}
      />
    </Card>
  );
}
