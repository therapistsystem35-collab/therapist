import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { EmptyState } from '@/components/common/EmptyState';
import { CaseField, CaseFieldEmpty, CaseFieldList } from '@/components/common/casepage/CaseFieldList';
import { CaseLongText } from '@/components/common/casepage/CaseLongText';
import { CaseCardTitle } from '@/components/common/casepage/CaseRead';
import { isFilled } from '@/components/common/casepage/caseText';
import { ActivityIcon, ClipboardListIcon, EyeIcon, Icon, PlusIcon, StethoscopeIcon } from '@/components/common/icons';
import { Text } from '@/components/common/Text';
import { Cluster } from '@/components/common/layout/layout';
import { Meter } from '@/components/common/Meter';
import type { CaseAssessment, CasePhysicalExam } from '../../../../lib/api/physio/cases';
import { text } from './examText';

export function InspectionCard({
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
            <Button writes variant="primary" size="record" type="button" icon={<Icon icon={PlusIcon} />} onClick={onAssign}>{text('assign_template')}</Button>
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
          title={text(entry.filled ? 'exam_filled_open_to_view' : 'exam_awaiting_fill')}
          action={closed || entry.filled ? undefined : (
            <Button writes variant="primary" size="record" type="button" onClick={() => onFill(entry)}>{text('fill')}</Button>
          )}
        />
      )}
    </Card>
  );
}

export function RomCard({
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
            <Button writes variant="primary" size="record" type="button" icon={<Icon icon={PlusIcon} />} onClick={onAssign}>{text('assign_template')}</Button>
          )}
        />
      ) : (
        <div className="flex flex-col gap-3">
          <Cluster>
            <Badge tone={recorded ? 'success' : 'neutral'} appearance="record">
              {recorded ? text('rom_recorded') : text('rom_not_recorded')}
            </Badge>
            {entry.filled_at_label ? <Text as="span" size="sm" tone="muted">{entry.filled_at_label}</Text> : null}
          </Cluster>
          <Meter
            value={recorded ? 100 : 0}
            label={text('rom_strength')}
            valueText={text(recorded ? 'rom_recorded' : 'rom_not_recorded')}
          />
          {!recorded && !closed ? (
            <Button writes variant="primary" size="record" type="button" onClick={() => onFill(entry)}>{text('fill')}</Button>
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
      <Button writes variant="tinted" size="record" type="button" icon={<Icon icon={PlusIcon} />} onClick={onAssign}>{text('assign_template')}</Button>
    );
  }
  if (entry.filled) {
    return (
      <Button variant="ghost" size="record" type="button" icon={<Icon icon={EyeIcon} />} onClick={() => onView(entry)}>{text('view')}</Button>
    );
  }
  if (closed) return null;
  return (
    <Button writes variant="tinted" size="record" type="button" onClick={() => onFill(entry)}>{text('fill')}</Button>
  );
}
