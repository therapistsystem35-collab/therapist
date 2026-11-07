import { Badge } from '@/components/common/Badge';
import { BoxList, BoxRow } from '@/components/common/BoxList';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { EmptyState } from '@/components/common/EmptyState';
import type { CaseDetail } from '../../../../lib/api/physio/cases';
import { t } from '@/lib/i18n/t';
import type { CaseForms } from './caseForms';

export function CaseAssessmentsTab({ data, template }: { data: CaseDetail; template: CaseForms['template'] }) {
  return (
    <div>
      <Card
        title={t('physio.patients_case_detail_page.assessments')}
        actions={
          !data.closed ? (
            <Button variant="secondary" type="button" onClick={() => template.openWith(undefined, 'case')}>{t('physio.patients_case_detail_page.assign_template')}</Button>
          ) : undefined
        }
      >
        {data.assessments.length === 0 ? (
          <EmptyState title={t('physio.patients_case_detail_page.no_assessments_yet')} description={t('physio.patients_case_detail_page.assign_a_case_template_to_start_an')} size="compact" />
        ) : (
          <BoxList>
            {data.assessments.map((row) => (
              <BoxRow key={row.id} trailing={<Badge tone={row.filled ? 'success' : 'neutral'}>{row.filled ? t('physio.patients_case_detail_page.done') : t('physio.patients_case_detail_page.pending')}</Badge>}>
                {row.name}
              </BoxRow>
            ))}
          </BoxList>
        )}
      </Card>
    </div>
  );
}
