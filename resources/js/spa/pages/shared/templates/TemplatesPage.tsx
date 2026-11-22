import { useEffect, useState, type ReactNode } from 'react';
import { useSearchParams } from 'react-router-dom';
import { Badge, type BadgeTone } from '@/components/common/Badge';
import { Button, ButtonLink } from '@/components/common/Button';
import { DescriptionList, type DescriptionItem } from '@/components/common/DescriptionList';
import { LinkedCard, LinkedCardActionSpace } from '@/components/common/LinkedCard';
import { IconButton } from '@/components/common/IconButton';
import { DropdownMenu, DropdownMenuItem } from '@/components/common/DropdownMenu';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { IconTile } from '@/components/common/IconTile';
import { CardSkeleton, PageSkeleton } from '@/components/common/PageSkeleton';
import { SearchInput } from '@/components/common/SearchInput';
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
import { PanelLink } from '@/lib/navigation/PanelLink';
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
  /** Where the whole card goes. */
  to: string;
  /** The one action beside the card link, never inside it. */
  action: ReactNode;
};

type LibraryQuery = { isError: boolean; isLoading: boolean; isFetching: boolean; loaded: boolean; refetch: () => unknown };

/**
 * Columns for the card grid, chosen from the card count so the last row is never a lone card where the count allows it:
 * 1 card is one column, a multiple of 3 takes three from 1024px (two from 768px when the count is even), an even count takes two, anything else three.
 * Literal classes, so Tailwind sees them.
 */
function gridClass(count: number): string {
  if (count <= 1) return 'grid grid-cols-1 gap-4';
  if (count % 6 === 0) return 'grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3';
  if (count % 3 === 0) return 'grid grid-cols-1 gap-4 md:grid-cols-3';
  if (count % 2 === 0) return 'grid grid-cols-1 gap-4 md:grid-cols-2';
  return 'grid grid-cols-1 gap-4 md:grid-cols-3';
}

/** Header, the empty and failed states, and the card grid the admin library shows. */
function TemplateLibrary({
  title,
  subtitle,
  headerAction,
  query,
  cards,
  emptyTitle,
  emptyDescription,
  label,
  children,
}: {
  title: string;
  subtitle: string;
  headerAction: ReactNode;
  query: LibraryQuery;
  cards: LibraryCard[];
  emptyTitle: string;
  emptyDescription: string;
  label?: string;
  children?: ReactNode;
}) {
  const failed = query.isError && !query.loaded;

  return (
    <Page>
      <Stack gap="6">
        <PageHeader title={title} subtitle={subtitle} actions={headerAction} />
        {failed ? <ErrorState onRetry={() => void query.refetch()} retrying={query.isFetching} /> : (
          <>
            {query.isLoading ? <PageSkeleton variant="list" /> : null}
            {query.loaded && cards.length === 0 ? (
              <EmptyState title={emptyTitle} description={emptyDescription} icon={FileTextIcon} />
            ) : null}
            {cards.length > 0 ? (
              <div className={gridClass(cards.length)} aria-label={label}>
                {cards.map((card) => (
                  <LinkedCard
                    key={card.id}
                    to={card.to}
                    labelledBy={`template-${card.id}-name`}
                    describedBy={card.description !== '' ? `template-${card.id}-desc` : undefined}
                    action={card.action}
                  >
                    <Stack gap="3">
                      <div className="flex items-start justify-between gap-3">
                        <IconTile>
                          {card.icon === 'chart' ? <Icon icon={ChartColumnIcon} size="md" /> : <Icon icon={FileTextIcon} size="md" />}
                        </IconTile>
                        <LinkedCardActionSpace />
                      </div>
                      <Cluster>{card.badges}</Cluster>
                      <div className="grid min-w-0 gap-1">
                        <Text as="h2" size="base" weight="semibold" truncate dir="auto" title={card.name} id={`template-${card.id}-name`}>{card.name}</Text>
                        {card.description !== '' ? (
                          <Text tone="muted" clamp dir="auto" title={card.description} id={`template-${card.id}-desc`}>{card.description}</Text>
                        ) : null}
                      </div>
                      {card.details ? <DescriptionList columns="fit" items={card.details} /> : null}
                    </Stack>
                  </LinkedCard>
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

const LIST_URL = '/admin-dashboard/templates';
const OPEN_PARAM = 'template';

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
    to: `${LIST_URL}?${OPEN_PARAM}=${encodeURIComponent(row.id)}`,
    action: <IconButton type="button" label={t('admin.templates.edit_name', { name: row.name })} icon={<Icon icon={SquarePenIcon} />} onClick={() => form.openWith(row.edit, row)} />,
  }));

  // A card link ("?template=<id>") opens that template's edit dialog, then drops the parameter so the page URL stays clean.
  const [params, setParams] = useSearchParams();
  const wanted = params.get(OPEN_PARAM);
  const target = wanted === null ? undefined : (list.data ?? []).find((row) => row.id === wanted);
  useEffect(() => {
    if (wanted === null || target === undefined) return;
    form.openWith(target.edit, target);
    setParams((current) => {
      const next = new URLSearchParams(current);
      next.delete(OPEN_PARAM);
      return next;
    }, { replace: true });
    // `form` changes every render; the parameter and the loaded card are what decide.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [wanted, target]);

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
      confirm: t('physio.templates.action_delete'),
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

/** How long the search box waits after the last key before the URL and the list follow it. */
const SEARCH_DEBOUNCE_MS = 200;
const SKELETON_CARDS = 6;

/** The typed text, the term the list filters by (the `search` URL parameter) and the typed-text setter. */
function useUrlSearch(): [string, string, (text: string) => void] {
  const [params, setParams] = useSearchParams();
  const applied = params.get('search') ?? '';
  const [text, setText] = useState(applied);

  useEffect(() => {
    if (text === applied) return undefined;
    const timer = window.setTimeout(() => {
      setParams((current) => {
        const next = new URLSearchParams(current);
        if (text === '') next.delete('search');
        else next.set('search', text);
        return next;
      }, { replace: true });
    }, SEARCH_DEBOUNCE_MS);
    return () => window.clearTimeout(timer);
  }, [text, applied, setParams]);

  return [text, applied, setText];
}

function actionLabel(action: PhysioTemplateCard['action']): string {
  if (action === 'Activate') return t('physio.templates.action_activate');
  if (action === 'Delete') return t('physio.templates.action_delete');
  return t('physio.templates.action_deactivate');
}

function actionIcon(action: PhysioTemplateCard['action']) {
  if (action === 'Delete') return <Icon icon={Trash2Icon} />;
  if (action === 'Activate') return <Icon icon={RefreshCwIcon} />;
  return <Icon icon={ArchiveIcon} />;
}

/** A badge the physio skin colors by `kind` (System, Custom, Active, Inactive, Draft, Published). */
function KindBadge({ kind, tone, children }: { kind: string; tone: BadgeTone; children: ReactNode }) {
  return <span className="contents" data-kind={kind}><Badge tone={tone}>{children}</Badge></span>;
}

function PhysioTemplates() {
  usePageMeta({ title: t('physio.templates.templates'), breadcrumbs: [{ url: null, label: t('physio.templates.templates') }] });
  const [text, applied, setText] = useUrlSearch();
  const [pending, setPending] = useState<PhysioTemplateCard | null>(null);
  const list = usePhysioTemplates();
  const action = useTemplateLibraryAction();
  const copy = pending ? actionCopy(pending) : null;
  const cards = list.data ?? [];
  const term = applied.trim().toLowerCase();
  const visible = cards.filter((card) => term === '' || card.name.toLowerCase().includes(term) || card.description.toLowerCase().includes(term));
  const failed = list.isError && list.data === undefined;
  const loaded = list.data !== undefined;

  return (
    <Page>
      <div className="@container flex min-w-0 flex-col gap-4" data-templates-skin="">
        <PageHeader title={t('physio.templates.templates')} />
        <div data-part="toolbar">
          {failed ? null : (
            <div data-part="search">
              <SearchInput variant="record" value={text} placeholder={t('physio.templates.search_templates')} label={t('physio.templates.search_aria')} onChange={setText} />
            </div>
          )}
          <div data-part="create">
            <ButtonLink to={EDITOR} size="section" icon={<Icon icon={PlusIcon} />}>{t('physio.templates.create_template')}</ButtonLink>
          </div>
        </div>
        {failed ? <ErrorState onRetry={() => void list.refetch()} retrying={list.isFetching} /> : null}
        {list.isLoading ? (
          <div data-part="grid" data-tpl-grid aria-busy="true">
            <span className="sr-only">{t('kit.loading')}</span>
            {Array.from({ length: SKELETON_CARDS }, (_, index) => <CardSkeleton key={index} />)}
          </div>
        ) : null}
        {loaded && cards.length === 0 ? (
          <EmptyState appearance="physio" title={t('physio.templates.no_templates_yet')} description={t('physio.templates.create_a_reusable_intake_or_assessment_form')} icon={FileTextIcon} />
        ) : null}
        {cards.length > 0 && visible.length === 0 ? (
          <EmptyState appearance="physio" title={t('physio.templates.no_templates_match_your_search')} description={t('physio.templates.try_a_different_name_or_clear_the_search')} icon={SearchIcon} />
        ) : null}
        {visible.length > 0 ? (
          <ul data-part="grid" data-tpl-grid>
            {visible.map((template) => {
              const label = actionLabel(template.action);
              const description = template.description || t('physio.templates.no_description_provided');

              return (
                <li key={template.id} data-part="card" data-tpl-card data-inactive={template.is_active ? undefined : ''}>
                  <div data-part="accent" aria-hidden="true" />
                  <Button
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
                    onClick={() => setPending(template)}
                  >{label}</Button>
                  <PanelLink to={`${EDITOR}?template_id=${encodeURIComponent(template.id)}`} data-part="body" aria-labelledby={`template-card-${template.id}-title`}>
                    <span className="contents" data-part="icon">
                      <IconTile>
                        <Icon icon={template.icon === 'chart-bar' ? ChartColumnIcon : FileTextIcon} size="md" />
                      </IconTile>
                    </span>
                    <div data-part="main">
                      <div role="group" data-part="badges" aria-label={t('physio.templates.type_and_status')}>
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
                      <h2 id={`template-card-${template.id}-title`} data-part="title" title={template.name}>{template.name}</h2>
                      <p data-part="description" title={description}>{description}</p>
                    </div>
                  </PanelLink>
                  <div data-part="actions">
                    <ButtonLink to={`${EDITOR}?template_id=${encodeURIComponent(template.id)}`} variant="tinted" size="section" icon={<Icon icon={EyeIcon} />}>{t('physio.templates.view')}</ButtonLink>
                  </div>
                  <div data-part="more">
                    <DropdownMenu
                      align="end"
                      appearance="physio"
                      trigger={(
                        <Button type="button" variant="tinted" size="section" data-tpl-more-actions icon={<Icon icon={EllipsisIcon} />}>{t('physio.templates.more_actions')}</Button>
                      )}
                    >
                      <DropdownMenuItem tone={template.action === 'Delete' ? 'danger' : 'default'} icon={actionIcon(template.action)} onSelect={() => setPending(template)}>
                        {label}
                      </DropdownMenuItem>
                    </DropdownMenu>
                  </div>
                </li>
              );
            })}
          </ul>
        ) : null}
      </div>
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
    </Page>
  );
}
