import type { ReactNode } from 'react';
import { Badge, type BadgeTone } from '@/components/common/Badge';
import { Button, ButtonLink } from '@/components/common/Button';
import { DropdownMenu, DropdownMenuItem } from '@/components/common/DropdownMenu';
import { IconTile } from '@/components/common/IconTile';
import { CardSkeleton } from '@/components/common/PageSkeleton';
import { ArchiveIcon, ChartColumnIcon, EllipsisIcon, EyeIcon, FileTextIcon, Icon, RefreshCwIcon, Trash2Icon } from '@/components/common/icons';
import type { PhysioTemplateCard as PhysioTemplate } from '@/lib/api/physio/templates';
import { t } from '@/lib/i18n/t';
import { PanelLink } from '@/lib/navigation/PanelLink';
import {
  accentClass,
  actionsClass,
  badgesClass,
  bodyClass,
  cardClass,
  cardSkeletonClass,
  cornerClass,
  descriptionClass,
  iconClass,
  kindBadgeClass,
  mainClass,
  moreClass,
  moreTriggerClass,
  titleClass,
  viewLinkClass,
  type TemplateKind,
} from './templatesClasses';

export const TEMPLATE_EDITOR = '/physio-dashboard/templates/create';

function actionLabel(action: PhysioTemplate['action']): string {
  if (action === 'Activate') return t('physio.templates.action_activate');
  if (action === 'Delete') return t('physio.templates.action_delete');
  return t('physio.templates.action_deactivate');
}

function actionIcon(action: PhysioTemplate['action']) {
  if (action === 'Delete') return <Icon icon={Trash2Icon} />;
  if (action === 'Activate') return <Icon icon={RefreshCwIcon} />;
  return <Icon icon={ArchiveIcon} />;
}

/** A badge colored by `kind` (System, Custom, Active, Inactive, Draft, Published). */
function KindBadge({ kind, tone, children }: { kind: TemplateKind; tone: BadgeTone; children: ReactNode }) {
  return <span className={kindBadgeClass(kind)} data-kind={kind}><Badge tone={tone}>{children}</Badge></span>;
}

/**
 * One template of the physio library: the whole body links to the editor, the corner runs the card's one action
 * (the More menu on phones), and the footer's View link opens the editor too.
 */
export function PhysioTemplateCard({ template, onAction }: { template: PhysioTemplate; onAction: (template: PhysioTemplate) => void }) {
  const label = actionLabel(template.action);
  const description = template.description || t('physio.templates.no_description_provided');
  const editor = `${TEMPLATE_EDITOR}?template_id=${encodeURIComponent(template.id)}`;

  return (
    <li data-part="card" data-tpl-card data-inactive={template.is_active ? undefined : ''} className={cardClass}>
      <div data-part="accent" aria-hidden="true" className={accentClass} />
      <Button writes
        type="button"
        variant="outlined"
        size="record"
        iconOnly
        data-part="corner"
        data-tpl-corner-action
        data-danger={template.action === 'Delete' ? '' : undefined}
        title={label}
        aria-label={label}
        icon={actionIcon(template.action)}
        onClick={() => onAction(template)}
        faceClassName={cornerClass}
      >{label}</Button>
      <PanelLink to={editor} data-part="body" aria-labelledby={`tpl-card-${template.id}-title`} className={bodyClass}>
        <span className={iconClass} data-part="icon">
          <IconTile>
            <Icon icon={template.icon === 'chart-bar' ? ChartColumnIcon : FileTextIcon} size="md" />
          </IconTile>
        </span>
        <div data-part="main" className={mainClass}>
          <div role="group" data-part="badges" aria-label={t('physio.templates.type_and_status')} className={badgesClass}>
            <KindBadge kind={template.is_system ? 'system' : 'custom'} tone={template.is_system ? 'neutral' : 'primary'}>
              {template.is_system ? t('physio.templates.system') : t('physio.templates.custom')}
            </KindBadge>
            <KindBadge kind={template.is_active ? 'active' : 'inactive'} tone={template.is_active ? 'success' : 'neutral'}>
              {template.is_active ? t('physio.templates.active') : t('physio.templates.inactive')}
            </KindBadge>
            {template.is_system ? null : (
              <KindBadge kind={template.publication === 'draft' ? 'draft' : 'published'} tone={template.publication === 'draft' ? 'neutral' : 'primary'}>
                {template.publication === 'draft' ? t('physio.templates.draft') : t('physio.templates.published')}
              </KindBadge>
            )}
          </div>
          <h2 id={`tpl-card-${template.id}-title`} data-part="title" title={template.name} className={titleClass}>{template.name}</h2>
          <p data-part="description" title={description} className={descriptionClass}>{description}</p>
        </div>
      </PanelLink>
      <div data-part="actions" className={actionsClass}>
        <ButtonLink to={editor} variant="tinted" size="section" icon={<Icon icon={EyeIcon} />} faceClassName={viewLinkClass}>{t('physio.templates.view')}</ButtonLink>
      </div>
      <div data-part="more" className={moreClass}>
        <DropdownMenu
          align="end"
          appearance="physio"
          trigger={(
            <Button type="button" variant="tinted" size="section" data-tpl-more-actions icon={<Icon icon={EllipsisIcon} />} faceClassName={moreTriggerClass}>{t('physio.templates.more_actions')}</Button>
          )}
        >
          <DropdownMenuItem writes tone={template.action === 'Delete' ? 'danger' : 'default'} icon={actionIcon(template.action)} onSelect={() => onAction(template)}>
            {label}
          </DropdownMenuItem>
        </DropdownMenu>
      </div>
    </li>
  );
}

/** One card-shaped placeholder while the library loads: the shared CardSkeleton inside this page's card frame. */
export function PhysioTemplateCardSkeleton() {
  return <CardSkeleton frameClassName={cardSkeletonClass} />;
}
