import { Card } from '@/components/common/Card';
import { Switch } from '@/components/common/Switch';
import { DescriptionList } from '@/components/common/DescriptionList';
import { Stack } from '@/components/common/layout/layout';
import { Text } from '@/components/common/Text';
import { Ltr } from '@/components/common/Ltr';
import { type TherapistDetail, useSetPatientIdentityPermission } from '../../../lib/api/admin/therapists';
import { t } from '@/lib/i18n/t';

export function ProfilePanel({ row }: { row: TherapistDetail }) {
  const identity = useSetPatientIdentityPermission();

  return (
    <Stack gap="4">
      <Card title={t('admin.therapist_details.information')}>
        <DescriptionList
          columns={6}
          wrap
          items={[
            {
              label: t('admin.therapist_details.contact_info'),
              value: (
                <Stack gap="2">
                  <Text as="span"><Ltr>{row.email}</Ltr></Text>
                  <Text as="span" size="caption" tone="muted" weight="regular">
                    {t('admin.therapist_details.official_email_for_account_and_verification')}
                  </Text>
                </Stack>
              ),
            },
            { label: t('admin.therapist_details.phone_number'), value: <Ltr>{row.phone_display}</Ltr> },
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
      <Card title={t('admin.therapist_details.patient_identity')}>
        <Stack gap="2">
          <Switch
            checked={row.can_edit_patient_identity}
            disabled={identity.isPending}
            label={t('admin.therapist_details.can_edit_patient_identity')}
            onChange={(checked) => identity.mutate({ id: row.id, enabled: checked })}
          />
          <Text as="span" size="caption" tone="muted" weight="regular">{t('admin.therapist_details.patient_identity_help')}</Text>
        </Stack>
      </Card>
    </Stack>
  );
}
