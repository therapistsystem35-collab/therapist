import { ButtonLink } from '@/components/common/Button';
import { DescriptionList } from '@/components/common/DescriptionList';
import { Drawer } from '@/components/common/Drawer';
import { Ltr } from '@/components/common/Ltr';
import { QueryBoundary } from '@/components/common/QueryBoundary';
import { StatusBadge } from '@/components/common/admin/StatusBadge';
import { useAdminPatient } from '@/lib/api/admin/patients';
import { useTherapist } from '@/lib/api/admin/therapists';
import { t } from '@/lib/i18n/t';

interface PreviewProps {
  id: string;
  name: string;
  to: string;
  onClose: () => void;
}

function contact(email: string | null, phone: string, lastLogin: string, status: string) {
  return [
    { label: t('admin.patient_detail.status'), value: <StatusBadge status={status} /> },
    { label: t('admin.patient_detail.last_login'), value: lastLogin || '—' },
    { label: t('admin.patient_detail.email'), value: <Ltr>{email || '—'}</Ltr> },
    { label: t('admin.patient_detail.phone'), value: <Ltr>{phone || '—'}</Ltr> },
  ];
}

export function PatientPreview({ id, name, to, onClose }: PreviewProps) {
  const query = useAdminPatient(id);
  return (
    <Drawer open title={name} onClose={onClose} footer={<ButtonLink to={to}>{t('admin.patients.view_details')}</ButtonLink>}>
      <QueryBoundary query={query} variant="detail">
        {(row) => (
          <DescriptionList wrap items={[
            ...contact(row.email, row.phone_display, row.last_login_at, row.is_active ? 'active' : 'disabled'),
            { label: t('admin.patient_detail.assigned_therapists'), value: row.therapists.map((item) => item.name).join(' · ') || '—' },
            { label: t('admin.patient_detail.guardians'), value: row.guardians.map((item) => item.name).join(' · ') || '—' },
          ]} />
        )}
      </QueryBoundary>
    </Drawer>
  );
}

export function TherapistPreview({ id, name, to, onClose }: PreviewProps) {
  const query = useTherapist(id);
  return (
    <Drawer open title={name} onClose={onClose} footer={<ButtonLink to={to}>{t('admin.therapists.view')}</ButtonLink>}>
      <QueryBoundary query={query} variant="detail">
        {(row) => (
          <DescriptionList wrap items={[
            ...contact(row.email, row.phone_display, row.last_login_at, row.is_active ? 'active' : 'suspended'),
            { label: t('admin.therapist_details.current_plan'), value: row.subscription_plan || '—' },
            { label: t('admin.therapist_details.subscription_ends'), value: row.subscription_ends_at || '—' },
            { label: t('admin.therapist_details.total_patients'), value: row.total_patients },
            { label: t('admin.therapist_details.storage_used'), value: row.storage.used_label },
          ]} />
        )}
      </QueryBoundary>
    </Drawer>
  );
}
