import { useState } from 'react';
import { CaseFilterBar, caseAction } from '@/components/common/casepage/CaseControls';
import { assessmentCount, painSeverityCounts } from './caseFormat';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { EmptyState } from '@/components/common/EmptyState';
import { PainMapImage } from '@/components/common/canvas/pain-map/PainMapImage';
import { PainMapSeverityLegend, CaseCardTitle, CaseEditButton, CaseTabGrid } from '@/components/common/casepage/CaseRead';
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
  const [filter, setFilter] = useState('all');
  const type = (name: string) => {
    if (name === t('physio.system_templates.templates.rom_assessment.name')) return 'rom';
    if (name === t('physio.system_templates.templates.muscle_strength_assessment.name')) return 'strength';
    return 'other';
  };
  // The API orders by assignment time descending. Stable sorting keeps it within each group.
  const rows = data.assessments
    .filter((entry) => filter === 'all' || (filter === 'pending' ? !entry.filled : type(entry.name) === filter))
    .sort((a, b) => Number(a.filled) - Number(b.filled));
  const assignButton = (variant: 'primary' | 'tinted') =>
    closed ? null : (
      <Button writes variant={variant} size="record" faceClassName={caseAction} type="button" icon={<Icon icon={PlusIcon} />} onClick={onAssign}>
        {text('assign_template')}
      </Button>
    );

  const { filled, pending } = assessmentCount(data.assessments);
  const templates =
    data.assessments.length === 0 ? (
      <Card spacing="relaxed" key="templates">
        <EmptyState
          appearance="physio"
          size="compact"
          icon={ClipboardListIcon}
          title={text('no_templates_assigned_yet')}
          action={assignButton('primary') ?? undefined}
        />
      </Card>
    ) : (
      <Card
        spacing="relaxed"
        key="templates"
        header={
          <CaseCardTitle icon={ClipboardListIcon}>
            <span>
              {filled} · <span className={pending ? 'text-soft-danger-foreground' : undefined}>{text('pending_short', { count: pending })}</span>
            </span>
          </CaseCardTitle>
        }
        divided={false}
        headerActions={assignButton('tinted') ?? undefined}
      >
        <div className="mb-3">
          <CaseFilterBar
            splitOnPhone
            label={text('assessments')}
            value={filter}
            onChange={setFilter}
            options={[
              {
                value: 'all',
                label: (
                  <>
                    {text('assess_all')} <span className="text-xs tabular-nums">{data.assessments.length}</span>
                  </>
                ),
              },
              {
                value: 'pending',
                label: (
                  <span className="inline-flex items-center gap-1.5 text-soft-danger-foreground">
                    {text('assess_pending')}
                    <span className="rounded-full bg-soft-danger px-1.5 text-xs font-semibold tabular-nums">{pending}</span>
                  </span>
                ),
              },
              ...['rom', 'strength', 'other'].map((value) => ({ value, label: text('assess_' + value) })),
            ]}
          />
        </div>
        {rows.length === 0 ? (
          <p>{text('assess_empty')}</p>
        ) : (
          <TemplateEntryTable
            menuActions
            label={text('assessments')}
            rows={rows}
            closed={closed}
            deleteUnfilled={false}
            viewWhenClosedUnfilled={false}
            onFill={onFill}
            onView={onView}
            onDelete={onDelete}
          />
        )}
      </Card>
    );

  const counts = painSeverityCounts(data.pain_points);
  const painMap = (
    <Card
      spacing="relaxed"
      key="painmap"
      header={<CaseCardTitle icon={PersonStandingIcon}>{text('pain_map')}</CaseCardTitle>}
      divided={false}
      headerActions={
        closed ? (
          <Button variant="ghost" size="record" faceClassName={caseAction} type="button" icon={<Icon icon={EyeIcon} />} onClick={onPainMap}>
            {text('view_pain_map')}
          </Button>
        ) : (
          <CaseEditButton label={text('edit_pain_map')} onClick={onPainMap}>
            {text('edit')}
          </CaseEditButton>
        )
      }
    >
      <div className="mx-auto max-w-sm overflow-hidden rounded-md">
        <PainMapImage variant="full" points={data.pain_points} alt={text('pain_map_body_chart')} />
      </div>
      {counts.length > 0 && (
        <div className="mt-3 [&>span]:flex-row [&>span]:flex-wrap [&>span]:justify-center [&>span]:gap-x-4">
          <PainMapSeverityLegend items={counts} />
        </div>
      )}
    </Card>
  );

  return <CaseTabGrid split="rail" stickyRail main={templates} side={painMap} />;
}
