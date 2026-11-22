import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { EmptyState } from '@/components/common/EmptyState';
import { CaseField, CaseFieldEmpty, CaseFieldList } from '@/components/common/casepage/CaseFieldList';
import { CaseLongText } from '@/components/common/casepage/CaseLongText';
import { CaseCardTitle, CaseEmptyLine, CaseTabGrid } from '@/components/common/casepage/CaseRead';
import { isFilled } from '@/components/common/casepage/caseText';
import { ActivityIcon, ClipboardListIcon, EyeIcon, Icon, PlusIcon, StethoscopeIcon } from '@/components/common/icons';
import { Cluster } from '@/components/common/layout/layout';
import { Meter } from '@/components/common/Meter';
import { t } from '@/lib/i18n/t';
import type { CaseAssessment, CaseDetail, CasePhysicalExam } from '../../../../lib/api/physio/cases';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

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
            <CaseEmptyLine action={text('all_assessments')} actionLabel={text('all_assessments')} onAction={onGoAssessments}>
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

function InspectionCard({
  entry,
  exam,
  closed,
  onAssign,
  onFill,
  onView,
}: {
  entry: CaseAssessment | undefined;
  exam: CasePhysicalExam | undefined;
  closed: boolean;
  onAssign: () => void;
  onFill: (entry: CaseAssessment) => void;
  onView: (entry: CaseAssessment) => void;
}) {
  const hasText = isFilled(exam?.inspection) || isFilled(exam?.palpation);

  return (
    <Card
      spacing="relaxed"
      header={<CaseCardTitle icon={StethoscopeIcon}>{text('inspection_palpation')}</CaseCardTitle>}
      divided={false}
      headerActions={<ExamActions entry={entry} closed={closed} onAssign={onAssign} onFill={onFill} onView={onView} />}
    >
      {entry === undefined ? (
        <EmptyState
          appearance="physio"
          size="compact"
          icon={ClipboardListIcon}
          title={text('exam_not_assigned')}
          description={text('exam_assign_inspection_hint')}
          action={closed ? undefined : (
            <Button variant="primary" size="record" type="button" icon={<Icon icon={PlusIcon} />} onClick={onAssign}>{text('assign_template')}</Button>
          )}
        />
      ) : hasText ? (
        <CaseFieldList>
          <CaseField label={text('inspection')}>
            {isFilled(exam?.inspection) ? <CaseLongText text={exam!.inspection!} lead /> : <CaseFieldEmpty>{text('not_set')}</CaseFieldEmpty>}
          </CaseField>
          <CaseField label={text('palpation')}>
            {isFilled(exam?.palpation) ? <CaseLongText text={exam!.palpation!} /> : <CaseFieldEmpty>{text('not_set')}</CaseFieldEmpty>}
          </CaseField>
        </CaseFieldList>
      ) : (
        <EmptyState
          appearance="physio"
          size="compact"
          icon={ClipboardListIcon}
          title={entry.filled ? text('exam_filled_open_to_view') : text('exam_awaiting_fill')}
          action={closed || entry.filled ? undefined : (
            <Button variant="primary" size="record" type="button" onClick={() => onFill(entry)}>{text('fill')}</Button>
          )}
        />
      )}
    </Card>
  );
}

function RomCard({
  entry,
  exam,
  closed,
  onAssign,
  onFill,
  onView,
}: {
  entry: CaseAssessment | undefined;
  exam: CasePhysicalExam | undefined;
  closed: boolean;
  onAssign: () => void;
  onFill: (entry: CaseAssessment) => void;
  onView: (entry: CaseAssessment) => void;
}) {
  const recorded = exam?.rom_strength_recorded === true;

  return (
    <Card
      spacing="relaxed"
      header={<CaseCardTitle icon={ActivityIcon}>{text('rom_strength')}</CaseCardTitle>}
      divided={false}
      headerActions={<ExamActions entry={entry} closed={closed} onAssign={onAssign} onFill={onFill} onView={onView} />}
    >
      {entry === undefined ? (
        <EmptyState
          appearance="physio"
          size="compact"
          icon={ActivityIcon}
          title={text('exam_not_assigned')}
          description={text('exam_assign_rom_hint')}
          action={closed ? undefined : (
            <Button variant="primary" size="record" type="button" icon={<Icon icon={PlusIcon} />} onClick={onAssign}>{text('assign_template')}</Button>
          )}
        />
      ) : (
        <div className="flex flex-col gap-3">
          <Cluster>
            <Badge tone={recorded ? 'success' : 'neutral'} appearance="record">
              {recorded ? text('rom_recorded') : text('rom_not_recorded')}
            </Badge>
            {entry.filled_at_label ? <span className="text-sm text-muted-foreground">{entry.filled_at_label}</span> : null}
          </Cluster>
          <Meter
            value={recorded ? 100 : 0}
            label={text('rom_strength')}
            valueText={recorded ? text('rom_recorded') : text('rom_not_recorded')}
          />
          {!recorded && !closed ? (
            <Button variant="primary" size="record" type="button" onClick={() => onFill(entry)}>{text('fill')}</Button>
          ) : null}
        </div>
      )}
    </Card>
  );
}

function ExamActions({
  entry,
  closed,
  onAssign,
  onFill,
  onView,
}: {
  entry: CaseAssessment | undefined;
  closed: boolean;
  onAssign: () => void;
  onFill: (entry: CaseAssessment) => void;
  onView: (entry: CaseAssessment) => void;
}) {
  if (entry === undefined) {
    return closed ? null : (
      <Button variant="tinted" size="record" type="button" icon={<Icon icon={PlusIcon} />} onClick={onAssign}>{text('assign_template')}</Button>
    );
  }
  if (entry.filled) {
    return (
      <Button variant="ghost" size="record" type="button" icon={<Icon icon={EyeIcon} />} onClick={() => onView(entry)}>{text('view')}</Button>
    );
  }
  if (closed) return null;
  return (
    <Button variant="tinted" size="record" type="button" onClick={() => onFill(entry)}>{text('fill')}</Button>
  );
}
