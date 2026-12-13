import { Card } from '@/components/common/Card';
import { CaseEmptyLine, CaseTabGrid } from '@/components/common/casepage/CaseRead';
import type { CaseAssessment, CaseDetail } from '../../../../lib/api/physio/cases';
import { InspectionCard, RomCard } from './CaseExamCards';
import { text } from './examText';

/** Seeded system template names (PhysicalExamSystemTemplates). */
export const ROM_TEMPLATE = 'ROM & Strength Assessment';
export const INSPECTION_TEMPLATE = 'Inspection & Palpation';

function findAssessment(list: CaseAssessment[], name: string): CaseAssessment | undefined {
  return list.find((entry) => entry.name === name);
}

/**
 * Exam tab: the two default physical-exam assessments (Inspection & Palpation, ROM & Strength) in focus —
 * status, a short clinical read-out, and Fill / View. Other templates stay on Assessments.
 */
export function CaseExamTab({
  data,
  onAssign,
  onFill,
  onView,
  onGoAssessments,
}: {
  data: CaseDetail;
  onAssign: () => void;
  onFill: (entry: CaseAssessment) => void;
  onView: (entry: CaseAssessment) => void;
  onGoAssessments: () => void;
}) {
  const closed = data.closed;
  const exam = data.physical_exam;
  const inspection = findAssessment(data.assessments, INSPECTION_TEMPLATE);
  const rom = findAssessment(data.assessments, ROM_TEMPLATE);

  return (
    <CaseTabGrid
      split="two-thirds"
      main={(
        <>
          <InspectionCard
            entry={inspection}
            exam={exam}
            closed={closed}
            onAssign={onAssign}
            onFill={onFill}
            onView={onView}
          />
          <Card spacing="relaxed" divided={false}>
            <CaseEmptyLine writes={false} action={text('all_assessments')} actionLabel={text('all_assessments')} onAction={onGoAssessments}>
              {text('exam_other_templates_hint')}
            </CaseEmptyLine>
          </Card>
        </>
      )}
      side={(
        <RomCard
          entry={rom}
          exam={exam}
          closed={closed}
          onAssign={onAssign}
          onFill={onFill}
          onView={onView}
        />
      )}
    />
  );
}
