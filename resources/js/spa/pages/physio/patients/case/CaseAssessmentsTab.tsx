import { useCallback, useEffect, useState } from 'react';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { caseAction } from '@/components/common/casepage/CaseControls';
import { EmptyState } from '@/components/common/EmptyState';
import { ClipboardListIcon, Icon, PlusIcon } from '@/components/common/icons';
import { t } from '@/lib/i18n/t';
import type { CaseProgress } from '../../../../lib/api/physio/caseProgress';
import type { CaseAssessment, CaseDetail } from '../../../../lib/api/physio/cases';
import { AssessmentPane } from './assessments/AssessmentPane';
import { AssessmentRail } from '@/components/common/casepage/AssessmentRail';
import { canCompare, comparable } from '@/components/common/casepage/assessmentGrid';
import { AssessmentCompare } from './assessments/AssessmentCompare';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

/** The assessment open when none is picked (or the picked one is gone): the newest pending on an open case, else the newest. */
export function defaultAssessment(rows: CaseAssessment[], closed: boolean, selectedId: string | null): CaseAssessment | undefined {
  return rows.find((row) => row.id === selectedId) ?? (closed ? undefined : rows.find((row) => !row.filled)) ?? rows[0];
}

/**
 * Assessments: the assigned templates as a list on the start side (Assign template, the filled and pending counts,
 * one row per template, newest assignment first) and the open one beside it (AssessmentPane: its facts, then its
 * answers, filled in place). Side by side once the tab is 56rem wide; narrower, the list stacks above. The pain map
 * lives on Overview. `onSelect` goes through the page's leave guard, so unsaved answers are never dropped silently.
 * Compare (as on Sessions): pick two forms of one template on the list, and the comparison takes the open
 * assessment's place until Back or another row is opened; starting it goes through the leave guard (`guard`) too.
 */
export function CaseAssessmentsTab({
  patientId,
  caseId,
  data,
  progress,
  selectedId,
  onDefault,
  onSelect,
  onAssign,
  onDelete,
  guard,
}: {
  patientId: string;
  caseId: string;
  data: CaseDetail;
  progress: CaseProgress | undefined;
  selectedId: string | null;
  /** Keeps the assessment opened by default open, so a later assignment (newer, so first) does not take its place. */
  onDefault: (id: string) => void;
  onSelect: (entry: CaseAssessment) => void;
  onAssign: () => void;
  onDelete: (entry: CaseAssessment) => void;
  /** The page's leave guard: runs the action at once, or after "Discard unsaved changes?". */
  guard: (action: () => void) => void;
}) {
  const closed = data.closed;
  const [dirty, setDirty] = useState(false);
  const reportDirty = useCallback((value: boolean) => setDirty(value), []);
  const selected = defaultAssessment(data.assessments, closed, selectedId);
  const selectedRowId = selected?.id;
  const [selecting, setSelecting] = useState(false);
  const [picked, setPicked] = useState<string[]>([]);
  const [comparing, setComparing] = useState<[string, string] | null>(null);
  // A compared form deleted meanwhile ends the comparison.
  const compared = comparing !== null && comparing.every((id) => data.assessments.some((row) => row.id === id)) ? comparing : null;
  const endSelecting = () => {
    setSelecting(false);
    setPicked([]);
  };
  useEffect(() => {
    if (selectedRowId !== undefined && selectedRowId !== selectedId) onDefault(selectedRowId);
  }, [selectedRowId, selectedId, onDefault]);

  if (data.assessments.length === 0) {
    return (
      <Card spacing="relaxed">
        <EmptyState
          appearance="physio"
          size="compact"
          icon={ClipboardListIcon}
          title={text('no_templates_assigned_yet')}
          action={
            closed ? undefined : (
              <Button writes variant="primary" size="record" faceClassName={caseAction} type="button" icon={<Icon icon={PlusIcon} />} onClick={onAssign}>
                {text('assign_template')}
              </Button>
            )
          }
        />
      </Card>
    );
  }

  return (
    <div className="@container">
      <div className="grid grid-cols-1 items-start gap-4 @min-[56rem]:grid-cols-[18rem_minmax(0,1fr)]">
        <div className="min-w-0 @min-[56rem]:sticky @min-[56rem]:top-[calc(var(--sticky-header-h,0px)+3.75rem+1px)]">
          <AssessmentRail
            rows={data.assessments}
            selectedIds={compared ?? (selected ? [selected.id] : [])}
            dirty={dirty}
            closed={closed}
            onSelect={(entry) => {
              if (compared === null) {
                onSelect(entry);
                return;
              }
              setComparing(null);
              if (entry.id !== selected?.id) onSelect(entry);
            }}
            onAssign={onAssign}
            compare={{
              selecting,
              picked,
              available: canCompare(data.assessments),
              pickable: (row) => comparable(data.assessments, picked, row),
              onStart: () => setSelecting(true),
              onToggle: (row, checked) => setPicked((now) => (checked ? [...now, row.id].slice(0, 2) : now.filter((id) => id !== row.id))),
              onConfirm: () => {
                const [first, second] = picked;
                if (first === undefined || second === undefined) return;
                guard(() => {
                  endSelecting();
                  setComparing([first, second]);
                });
              },
              onCancel: endSelecting,
            }}
          />
        </div>
        <div className="min-w-0">
          {compared ? (
            <AssessmentCompare patientId={patientId} caseId={caseId} ids={compared} onBack={() => setComparing(null)} />
          ) : selected ? (
            <AssessmentPane key={selected.id} patientId={patientId} caseId={caseId} row={selected} closed={closed} progress={progress} onDelete={onDelete} onDirty={reportDirty} />
          ) : null}
        </div>
      </div>
    </div>
  );
}
