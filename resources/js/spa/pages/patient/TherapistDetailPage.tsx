import { useParams } from 'react-router-dom';
import { TherapistDetailView } from '@/components/patient/therapist/TherapistDetailView';
import { t } from '@/lib/i18n/t';
import { useTherapistDetail } from '../../lib/api/patient/home';
import { usePageMeta } from '../../lib/shell/pageMeta';

/** Patient therapist detail. The view owns the look. */
export function TherapistDetailPage() {
  const { encryptedPatientId = '' } = useParams();
  const detailQuery = useTherapistDetail(encryptedPatientId);
  const detail = detailQuery.data;

  usePageMeta({
    title: detail?.pageTitle ?? t('patient.therapist_detail_page.therapist'),
    breadcrumbs: [
      { url: '/patient-dashboard', label: t('patient.therapist_detail_page.home') },
      { url: null, label: detail?.pageTitle ?? t('patient.therapist_detail_page.therapist') },
    ],
  });

  return (
    <TherapistDetailView
      detail={detail}
      failed={detailQuery.isError}
      pending={detailQuery.isPending}
      retrying={detailQuery.isFetching}
      onRetry={() => void detailQuery.refetch()}
    />
  );
}
