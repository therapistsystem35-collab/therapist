import type { ReactNode } from 'react';
import { Card } from '@/components/common/Card';
import { AdminSwitch } from '@/components/common/admin/AdminControls';
import { NoneText } from '@/components/common/admin/StatusBadge';
import { DescriptionGroup } from '@/components/common/DescriptionList';
import { Stack } from '@/components/common/layout/layout';
import { Text } from '@/components/common/Text';
import { Ltr } from '@/components/common/Ltr';
import { type TherapistDetail, useSetPatientIdentityPermission } from '../../../lib/api/admin/therapists';
import { formatDate } from '../../../lib/admin/format';
import { t } from '@/lib/i18n/t';

/** "N/A" and empty values show as a muted "—". */
function orNone(value: string | null | undefined): ReactNode {
  const text = (value ?? '').trim();

  return text === '' || text.toUpperCase() === 'N/A' ? <NoneText>{'—'}</NoneText> : text;
}


export function ProfilePanel({ row }: { row: TherapistDetail }) {
  const identity = useSetPatientIdentityPermission();

  return (
    <Stack gap="3">
      <Card title={t('admin.therapist_details.profile_details')}>
        <Stack gap="3">
          <DescriptionGroup
            title={t('admin.therapist_details.group_contact')}
            items={[
              {
                label: t('admin.therapist_details.email'),
                value: (
                  <div className="grid gap-0.5">
                    <Text as="span"><Ltr>{row.email}</Ltr></Text>
                    <Text as="span" size="caption" tone="muted" weight="regular">
                      {t('admin.therapist_details.official_email_for_account_and_verification')}
                    </Text>
                  </div>
                ),
              },
              { label: t('admin.therapist_details.phone_number'), value: row.phone_display ? <Ltr>{row.phone_display}</Ltr> : orNone('') },
              { label: t('admin.therapist_details.clinic_address'), value: orNone(row.edit.clinic_address) },
            ]}
          />
          <DescriptionGroup
            title={t('admin.therapist_details.group_account')}
            items={[
              { label: t('admin.therapist_details.member_since'), value: row.registration_date ? formatDate(row.registration_date) : orNone('') },
              { label: t('admin.therapist_details.last_login'), value: orNone(row.last_login_at) },
              {
                label: t('admin.therapist_details.password'),
                value: row.has_known_password ? (
                  <div className="grid gap-0.5">
                    <Text as="span" dir="ltr">{'••••••••'}</Text>
                    <Text as="span" size="caption" tone="muted" weight="regular">
                      {t('admin.therapist_details.hidden_from_admins')}
                    </Text>
                  </div>
                ) : orNone(''),
              },
            ]}
          />
          <DescriptionGroup
            title={t('admin.therapist_details.group_professional')}
            items={[
              { label: t('admin.therapist_details.specialty'), value: orNone(row.specialty) },
              { label: t('admin.therapist_details.license_number'), value: orNone(row.edit.license_nb) },
            ]}
          />
        </Stack>
      </Card>
      <Card title={t('admin.therapist_details.patient_identity')}>
        <Stack gap="2">
          <AdminSwitch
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
