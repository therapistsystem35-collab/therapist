import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { EmptyState } from '@/components/common/EmptyState';
import { PainMapImage } from '@/components/common/canvas/pain-map/PainMapImage';
import { CaseCardTitle, CaseEditButton, CaseTabGrid } from '@/components/common/casepage/CaseRead';
import { TemplateEntryTable } from '@/components/common/casepage/TemplateEntryTable';
import { ClipboardListIcon, EyeIcon, Icon, PersonStandingIcon, PlusIcon } from '@/components/common/icons';
import { t } from '@/lib/i18n/t';
import type { CaseAssessment, CaseDetail } from '../../../../lib/api/physio/cases';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

/**
 * Assessments: the assigned templates in one card (the shared TemplateEntryTable: name, assigned date, one status
 * badge, last filled date, actions; Assign template on the end side of the card's first row), and the full pain map.
 * Side by side once the tab is 68rem wide (1440px with the sidebar open, 1280px with it collapsed): the templates in
 * the wide column, the pain map in a 20rem one; narrower, stacked, so the template names keep the free width.
 * Actions as before: an unfilled template is filled (open case only) and cannot be deleted; a filled one is viewed,
 * and deleted while the case is open.
 */
export function CaseAssessmentsTab({
  data,
  onAssign,
  onFill,
  onView,
  onDelete,
  onPainMap,
}: {
  data: CaseDetail;
  onAssign: () => void;
  onFill: (entry: CaseAssessment) => void;
  onView: (entry: CaseAssessment) => void;
  onDelete: (entry: CaseAssessment) => void;
  onPainMap: () => void;
}) {
  const closed = data.closed;
  const assignButton = (variant: 'primary' | 'tinted') => closed ? null : (
    <Button writes variant={variant} size="record" type="button" icon={<Icon icon={PlusIcon} />} onClick={onAssign}>{text('assign_template')}</Button>
  );

  const templates = data.assessments.length === 0 ? (
    <Card spacing="relaxed" key="templates">
      <EmptyState appearance="physio" size="compact" icon={ClipboardListIcon} title={text('no_templates_assigned_yet')} action={assignButton('primary') ?? undefined} />
    </Card>
  ) : (
    <Card spacing="relaxed" key="templates" divided={false} headerActions={assignButton('tinted') ?? undefined}>
      <TemplateEntryTable
        label={text('assessments')}
        rows={data.assessments}
        closed={closed}
        deleteUnfilled={false}
        viewWhenClosedUnfilled={false}
        onFill={onFill}
        onView={onView}
        onDelete={onDelete}
      />
    </Card>
  );

  const painMap = (
    <Card
      spacing="relaxed"
      key="painmap"
      header={<CaseCardTitle icon={PersonStandingIcon}>{text('pain_map')}</CaseCardTitle>}
      divided={false}
      headerActions={closed ? (
        <Button variant="ghost" size="record" type="button" icon={<Icon icon={EyeIcon} />} onClick={onPainMap}>{text('view_pain_map')}</Button>
      ) : (
        <CaseEditButton label={text('edit_pain_map')} onClick={onPainMap}>{text('edit')}</CaseEditButton>
      )}
    >
      <PainMapImage variant="full" points={data.pain_points} alt={text('pain_map_body_chart')} />
    </Card>
  );

  return <CaseTabGrid split="rail" main={templates} side={painMap} />;
}
