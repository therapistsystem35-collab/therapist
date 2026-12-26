import { useEffect, type ReactNode } from 'react';
import { useSearchParams } from 'react-router-dom';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { DescriptionList, type DescriptionItem } from '@/components/common/DescriptionList';
import { LinkedCard, LinkedCardActionSpace } from '@/components/common/LinkedCard';
import { IconButton } from '@/components/common/IconButton';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { IconTile } from '@/components/common/IconTile';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { Text } from '@/components/common/Text';
import { ChartColumnIcon, FileTextIcon, Icon, PlusIcon, SquarePenIcon } from '@/components/common/icons';
import { Cluster, Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { useSaveTemplate, useTemplateOptions, useTemplates, type TemplateCard } from '@/lib/api/admin/templates';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { t } from '@/lib/i18n/t';
import { usePageMeta } from '@/lib/shell/pageMeta';
import { AdminTemplateModal, blankAdminTemplate } from './AdminTemplateModal';
import { PhysioTemplates } from './PhysioTemplates';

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
