import { useMemo, useState, type ReactNode } from 'react';
import { Badge } from '@/components/common/Badge';
import { Button, ButtonLink } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DescriptionList, type DescriptionItem } from '@/components/common/DescriptionList';
import { DropdownMenu, DropdownMenuItem } from '@/components/common/DropdownMenu';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { IconTile } from '@/components/common/IconTile';
import { FilterBar } from '@/components/common/FilterBar';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { Text } from '@/components/common/Text';
import {
  ArchiveIcon,
  ChartColumnIcon,
  EllipsisIcon,
  EyeIcon,
  FileTextIcon,
  Icon,
  PlusIcon,
  RefreshCwIcon,
  SearchIcon,
  SquarePenIcon,
  Trash2Icon,
} from '@/components/common/icons';
import { Cluster, Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { useSaveTemplate, useTemplateOptions, useTemplates, type TemplateCard } from '@/lib/api/admin/templates';
import { usePhysioTemplates, useTemplateLibraryAction, type PhysioTemplateCard } from '@/lib/api/physio/templates';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { t } from '@/lib/i18n/t';
import { usePageMeta } from '@/lib/shell/pageMeta';
import { AdminTemplateModal, blankAdminTemplate } from './AdminTemplateModal';

export type TemplatesPanel = 'admin' | 'physio';

/**
 * The form template library of a panel. Admin creates and edits any template (and picks its owner)
 * in a modal; a therapist searches, opens the editor (with its responses tab) and runs the one menu
 * action of a card.
 */
export function TemplatesPage({ panel }: { panel: TemplatesPanel }) {
  return panel === 'admin' ? <AdminTemplates /> : <PhysioTemplates />;
}

type LibraryCard = {
  id: string;
  name: string;
  description: string;
  icon: 'chart' | 'document';
  badges: ReactNode;
  details?: DescriptionItem[];
  actions: ReactNode;
};

type LibraryQuery = { isError: boolean; isLoading: boolean; isFetching: boolean; loaded: boolean; refetch: () => unknown };

/** Header, optional search, the empty and failed states, and the card grid both panels share. */
function TemplateLibrary({
  title,
  subtitle,
  headerAction,
  query,
  cards,
  search,
  emptyTitle,
  emptyDescription,
  descriptionFallback,
  label,
  children,
}: {
  title: string;
  subtitle: string;
  headerAction: ReactNode;
  query: LibraryQuery;
  cards: LibraryCard[];
  search?: { value: string; placeholder: string; onChange: (value: string) => void; noMatchTitle: string; noMatchDescription: string };
  emptyTitle: string;
  emptyDescription: string;
  /** Shown instead of a blank description. */
  descriptionFallback?: string;
  label?: string;
  children?: ReactNode;
}) {
  const term = (search?.value ?? '').trim().toLowerCase();
  const visible = useMemo(
    () => cards.filter((card) => term === '' || card.name.toLowerCase().includes(term) || card.description.toLowerCase().includes(term)),
    [cards, term],
  );
  const failed = query.isError && !query.loaded;

  return (
    <Page>
      <Stack gap="6">
        <PageHeader title={title} subtitle={subtitle} actions={headerAction} />
        {failed ? <ErrorState onRetry={() => void query.refetch()} retrying={query.isFetching} /> : (
          <>
            {search ? <FilterBar search={{ value: search.value, onChange: search.onChange, placeholder: search.placeholder }} active={search.value.trim() !== ''} onClear={() => search.onChange('')} /> : null}
            {query.isLoading ? <PageSkeleton variant="list" /> : null}
            {query.loaded && cards.length === 0 ? (
              <EmptyState title={emptyTitle} description={emptyDescription} icon={FileTextIcon} />
            ) : null}
            {search && cards.length > 0 && term !== '' && visible.length === 0 ? (
              <EmptyState title={search.noMatchTitle} description={search.noMatchDescription} icon={SearchIcon} />
            ) : null}
            {visible.length > 0 ? (
              <div className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3" aria-label={label}>
                {visible.map((card) => (
                  <Card key={card.id}>
                    <Stack gap="3">
                      <div className="flex items-start justify-between gap-3">
                        <IconTile>
                          {card.icon === 'chart' ? <Icon icon={ChartColumnIcon} size="md" /> : <Icon icon={FileTextIcon} size="md" />}
                        </IconTile>
                        <Cluster>{card.actions}</Cluster>
                      </div>
                      <Cluster>{card.badges}</Cluster>
                      <div className="grid min-w-0 gap-1">
                        <Text as="h2" size="base" weight="semibold" truncate title={card.name}>{card.name}</Text>
                        {card.description !== '' || descriptionFallback ? (
                          <Text tone="muted" clamp title={card.description || descriptionFallback}>{card.description || descriptionFallback}</Text>
                        ) : null}
                      </div>
                      {card.details ? <DescriptionList columns={2} items={card.details} /> : null}
                    </Stack>
                  </Card>
                ))}
              </div>
            ) : null}
          </>
        )}
      </Stack>
      {children}
    </Page>
  );
}

function AdminTemplates() {
  usePageMeta({ title: t('admin.templates.templates'), breadcrumbs: [{ url: null, label: t('admin.templates.templates') }] });
  const list = useTemplates();
  const options = useTemplateOptions();
  const form = useFormModal(useSaveTemplate(), {
    empty: blankAdminTemplate,
    variables: (fields, card: TemplateCard | null) => ({ ...fields, id: card?.id }),
  });
  const cards = (list.data ?? []).map((row): LibraryCard => ({
    id: row.id,
    name: row.name,
    description: row.desc,
    icon: 'document',
    badges: row.is_default ? <Badge tone="neutral">{t('admin.templates.default')}</Badge> : null,
    details: [
      { label: t('admin.templates.owner'), value: row.owner_label },
      { label: t('admin.templates.type'), value: row.type_label },
      { label: t('admin.templates.applies_to'), value: row.applies_to },
      { label: t('admin.templates.fields'), value: String(row.fields_count) },
    ],
    actions: <Button type="button" variant="secondary" icon={<Icon icon={SquarePenIcon} />} onClick={() => form.openWith(row.edit, row)}>{t('admin.templates.edit_template')}</Button>,
  }));

  return (
    <TemplateLibrary
      title={t('admin.templates.templates')}
      subtitle={t('admin.templates.manage_form_templates_for_admin_and_therapist_workflows')}
      headerAction={<Button type="button" variant="primary" icon={<Icon icon={PlusIcon} />} onClick={() => form.openWith()}>{t('admin.templates.create_template')}</Button>}
      query={{ isError: list.isError, isLoading: list.isLoading, isFetching: list.isFetching, loaded: list.data !== undefined, refetch: list.refetch }}
      cards={cards}
      emptyTitle={t('admin.templates.no_templates_yet')}
      emptyDescription={t('admin.templates.click_create_template_to_add_the_first_form')}
      label={t('admin.templates.template_library')}
    >
      <AdminTemplateModal form={form} options={options.data} />
    </TemplateLibrary>
  );
}

function actionCopy(template: PhysioTemplateCard): { heading: string; body: string; confirm: string; danger: boolean } {
  if (template.action === 'Activate') {
    return {
      heading: t('physio.templates.activate_template'),
      body: t('physio.templates.this_template_will_appear_again_when_assigning_forms'),
      confirm: t('physio.templates.confirm'),
      danger: false,
    };
  }
  if (template.is_system) {
    return {
      heading: t('physio.templates.deactivate_template'),
      body: t('physio.templates.this_shared_template_will_stay_in_your_library'),
      confirm: t('physio.templates.confirm'),
      danger: false,
    };
  }
  if (template.action === 'Delete') {
    return {
      heading: t('physio.templates.delete_template'),
      body: t('physio.templates.this_action_cannot_be_undone_the_template_has'),
      confirm: 'Delete',
      danger: true,
    };
  }
  return {
    heading: t('physio.templates.deactivate_template'),
    body: t('physio.templates.existing_filled_entries_stay_intact_but_this_template'),
    confirm: t('physio.templates.confirm'),
    danger: false,
  };
}

const EDITOR = '/physio-dashboard/templates/create';

function PhysioTemplates() {
  usePageMeta({ title: t('physio.templates.templates'), breadcrumbs: [{ url: null, label: t('physio.templates.templates') }] });
  const [search, setSearch] = useState('');
  const [pending, setPending] = useState<PhysioTemplateCard | null>(null);
  const list = usePhysioTemplates();
  const action = useTemplateLibraryAction();
  const copy = pending ? actionCopy(pending) : null;
  const cards = (list.data ?? []).map((template): LibraryCard => ({
    id: template.id,
    name: template.name,
    description: template.description,
    icon: template.icon === 'chart-bar' ? 'chart' : 'document',
    badges: (
      <>
        <Badge>{template.is_system ? t('physio.templates.system') : t('physio.templates.custom')}</Badge>
        <Badge tone={template.is_active ? 'success' : 'neutral'}>{template.is_active ? t('physio.templates.active') : t('physio.templates.inactive')}</Badge>
        {!template.is_system && template.publication_label ? <Badge>{template.publication_label}</Badge> : null}
      </>
    ),
    actions: (
      <>
        <ButtonLink
          to={`${EDITOR}?template_id=${encodeURIComponent(template.id)}`}
          variant="secondary"
          size="sm"
          iconOnly
          aria-label={t('physio.templates.view_template')}
          title={t('physio.templates.view')}
          icon={<Icon icon={EyeIcon} />}
        >{t('physio.templates.view_template')}</ButtonLink>
        <DropdownMenu
          align="end"
          trigger={(
            <Button variant="secondary" size="sm" iconOnly type="button" aria-label={t('physio.templates.more_actions')} icon={<Icon icon={EllipsisIcon} />}>{t('physio.templates.more_actions')}</Button>
          )}
        >
          <DropdownMenuItem
            tone={template.action === 'Delete' ? 'danger' : 'default'}
            onSelect={() => setPending(template)}
            icon={
              template.action === 'Delete' ? <Icon icon={Trash2Icon} />
                : template.action === 'Activate' ? <Icon icon={RefreshCwIcon} />
                  : <Icon icon={ArchiveIcon} />
            }
          >
            {template.action}
          </DropdownMenuItem>
        </DropdownMenu>
      </>
    ),
  }));

  return (
    <TemplateLibrary
      title={t('physio.templates.templates')}
      subtitle={t('physio.templates.build_reusable_patient_intake_and_assessment_forms')}
      headerAction={<ButtonLink to={EDITOR} icon={<Icon icon={PlusIcon} />}>{t('physio.templates.create_template')}</ButtonLink>}
      query={{ isError: list.isError, isLoading: list.isLoading, isFetching: list.isFetching, loaded: list.data !== undefined, refetch: list.refetch }}
      cards={cards}
      search={{
        value: search,
        placeholder: t('physio.templates.search_templates'),
        onChange: setSearch,
        noMatchTitle: t('physio.templates.no_templates_match_your_search'),
        noMatchDescription: t('physio.templates.try_a_different_name_or_clear_the_search'),
      }}
      emptyTitle={t('physio.templates.no_templates_yet')}
      emptyDescription={t('physio.templates.create_a_reusable_intake_or_assessment_form')}
      descriptionFallback={t('physio.templates.no_description_provided')}
    >
      <ConfirmModal
        title={copy?.heading ?? t('physio.templates.template_action')}
        dialogId="form-action-dialog"
        open={pending !== null}
        locked={action.isPending}
        variant={copy?.danger ? 'alert' : 'confirm'}
        onClose={() => {
          if (!action.isPending) setPending(null);
        }}
        onConfirm={() => { if (pending) action.mutate(pending, { onSuccess: () => setPending(null) }); }}
        confirmLabel={copy?.confirm ?? t('physio.templates.confirm')}
        busy={action.isPending}
        busyLabel={t('physio.templates.processing')}
        confirmDisabled={action.isPending}
      >
        {pending ? (
          <Stack gap="2">
            {pending.name.trim() !== '' ? <Text weight="medium" title={pending.name}>{pending.name}</Text> : null}
            <Text tone="muted">{copy?.body}</Text>
          </Stack>
        ) : null}
      </ConfirmModal>
    </TemplateLibrary>
  );
}
