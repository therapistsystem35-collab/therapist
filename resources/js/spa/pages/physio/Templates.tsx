import { useMemo, useState } from 'react';
import {
  ArchiveBoxIcon,
  ArrowPathIcon,
  ChartBarIcon,
  DocumentTextIcon,
  EllipsisHorizontalIcon,
  EyeIcon,
  MagnifyingGlassIcon,
  PlusIcon,
  TrashIcon,
} from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { SearchInput } from '../../components/form/SearchInput';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { Badge } from '../../components/ui/Badge';
import { Button } from '../../components/ui/Button';
import { Card } from '../../components/ui/Card';
import { DropdownMenu } from '../../components/ui/DropdownMenu';
import { EmptyState } from '../../components/ui/EmptyState';
import { Cluster, Stack } from '../../components/ui/layout';
import { Page } from '../../components/ui/Page';
import { PageHeader } from '../../components/ui/PageHeader';
import { Toolbar } from '../../components/ui/Toolbar';
import { api } from '../../lib/api/client';
import { axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';

type TemplateCard = {
  id: string;
  name: string;
  description: string;
  is_system: boolean;
  is_active: boolean;
  publication: string | null;
  publication_label: string | null;
  icon: 'chart-bar' | 'document-text';
  action: 'Activate' | 'Deactivate' | 'Delete';
};

function actionCopy(template: TemplateCard): { heading: string; body: string; confirm: string; danger: boolean } {
  if (template.action === 'Activate') {
    return {
      heading: 'Activate template?',
      body: 'This template will appear again when assigning forms to patients.',
      confirm: 'Confirm',
      danger: false,
    };
  }
  if (template.is_system) {
    return {
      heading: 'Deactivate template?',
      body: 'This shared template will stay in your library as inactive and will no longer appear when assigning forms to patients. Existing case entries are not affected.',
      confirm: 'Confirm',
      danger: false,
    };
  }
  if (template.action === 'Delete') {
    return {
      heading: 'Delete template?',
      body: 'This action cannot be undone. The template has no filled entries yet, so it will be permanently deleted from your library.',
      confirm: 'Delete',
      danger: true,
    };
  }
  return {
    heading: 'Deactivate template?',
    body: 'Existing filled entries stay intact, but this template will no longer appear when assigning forms to patients.',
    confirm: 'Confirm',
    danger: false,
  };
}

export function TemplatesPage() {
  usePageMeta({ title: 'Templates', breadcrumbs: [{ url: null, label: 'Templates' }] });
  const queryClient = useQueryClient();
  const [search, setSearch] = useState('');
  const [pending, setPending] = useState<TemplateCard | null>(null);

  const list = useQuery({
    queryKey: queryKeys.physio.templates,
    queryFn: async () => (await api.get<{ data: TemplateCard[] }>('/physio/templates')).data.data,
  });

  const action = useMutation({
    mutationFn: async (template: TemplateCard) => {
      await api.post(`/physio/templates/${encodeURIComponent(template.id)}/action`);
    },
    onSuccess: (_data, template) => {
      const message = template.action === 'Delete'
        ? 'Template deleted.'
        : template.action === 'Activate'
          ? 'Template activated.'
          : 'Template deactivated.';
      toast({ title: message, status: 'success' });
      setPending(null);
      void queryClient.invalidateQueries({ queryKey: queryKeys.physio.templates });
    },
    onError: (error) => toast({ title: axiosMessage(error) || 'Template action could not be completed.', status: 'danger' }),
  });

  const templates = list.data ?? [];
  const query = search.trim().toLowerCase();
  const visible = useMemo(
    () => templates.filter((template) => query === ''
      || template.name.toLowerCase().includes(query)
      || template.description.toLowerCase().includes(query)),
    [templates, query],
  );
  const copy = pending ? actionCopy(pending) : null;

  return (
    <Page>
      <Stack gap="6">
        <PageHeader
          title="Templates"
          description="Build reusable patient intake and assessment forms."
          actions={(
            <PanelLink
              to="/physio-dashboard/templates/create"
              className="inline-flex h-control items-center gap-2 rounded-control border border-primary bg-primary px-[0.85rem] text-control font-medium text-white hover:bg-[color-mix(in_srgb,var(--color-primary)_82%,black)]"
            >
              <PlusIcon className="size-4" aria-hidden="true" />
              Create template
            </PanelLink>
          )}
        />

        <Toolbar search={<SearchInput value={search} placeholder="Search templates…" onChange={setSearch} />} />

        {list.isSuccess && templates.length === 0 ? (
          <EmptyState title="No templates yet" description="Create a reusable intake or assessment form to get started." icon={DocumentTextIcon} />
        ) : null}

        {templates.length > 0 && query !== '' && visible.length === 0 ? (
          <EmptyState title="No templates match your search" description="Try a different name or clear the search field." icon={MagnifyingGlassIcon} />
        ) : null}

        {visible.length > 0 ? (
          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            {visible.map((template) => (
              <Card key={template.id}>
                <Stack gap="3">
                  <div className="flex items-start justify-between gap-3">
                    <span className="flex size-10 shrink-0 items-center justify-center rounded-control bg-[color-mix(in_srgb,var(--color-primary)_12%,var(--color-surface))] text-primary">
                      {template.icon === 'chart-bar' ? <ChartBarIcon className="size-5" aria-hidden="true" /> : <DocumentTextIcon className="size-5" aria-hidden="true" />}
                    </span>
                    <Cluster>
                      <PanelLink
                        to={`/physio-dashboard/templates/create?template_id=${encodeURIComponent(template.id)}`}
                        className="inline-flex size-8 items-center justify-center rounded-control border border-border text-foreground hover:bg-[color-mix(in_srgb,var(--color-muted)_12%,transparent)]"
                        aria-label="View template"
                        title="View"
                      >
                        <EyeIcon className="size-4" aria-hidden="true" />
                      </PanelLink>
                      <DropdownMenu
                        align="end"
                        trigger={(
                          <Button variant="secondary" size="sm" iconOnly type="button" aria-label="More actions" icon={<EllipsisHorizontalIcon className="size-4" aria-hidden="true" />}>
                            More actions
                          </Button>
                        )}
                      >
                        {(close) => (
                          <Button
                            variant={template.action === 'Delete' ? 'danger' : 'ghost'}
                            type="button"
                            role="menuitem"
                            onClick={() => {
                              close();
                              setPending(template);
                            }}
                            icon={
                              template.action === 'Delete' ? <TrashIcon className="size-4" aria-hidden="true" />
                                : template.action === 'Activate' ? <ArrowPathIcon className="size-4" aria-hidden="true" />
                                  : <ArchiveBoxIcon className="size-4" aria-hidden="true" />
                            }
                          >
                            {template.action}
                          </Button>
                        )}
                      </DropdownMenu>
                    </Cluster>
                  </div>

                  <Cluster>
                    <Badge>{template.is_system ? 'System' : 'Custom'}</Badge>
                    <Badge tone={template.is_active ? 'success' : 'neutral'}>{template.is_active ? 'Active' : 'Inactive'}</Badge>
                    {!template.is_system && template.publication_label ? <Badge>{template.publication_label}</Badge> : null}
                  </Cluster>

                  <div className="min-w-0">
                    <h2 className="truncate text-base font-semibold text-foreground" title={template.name}>{template.name}</h2>
                    <p className="mt-1 line-clamp-3 text-control text-muted" title={template.description || 'No description provided.'}>
                      {template.description || 'No description provided.'}
                    </p>
                  </div>
                </Stack>
              </Card>
            ))}
          </div>
        ) : null}
      </Stack>

      <ConfirmModal
        title={copy?.heading ?? 'Template action'}
        dialogId="form-action-dialog"
        open={pending !== null}
        locked={action.isPending}
        variant={copy?.danger ? 'alert' : 'confirm'}
        onClose={() => {
          if (!action.isPending) setPending(null);
        }}
        onConfirm={() => { if (pending) action.mutate(pending); }}
        confirmLabel={copy?.confirm ?? 'Confirm'}
        busy={action.isPending}
        busyLabel="Processing…"
        confirmDisabled={action.isPending}
      >
        {pending ? (
          <Stack gap="2">
            {pending.name.trim() !== '' ? <p className="font-medium text-foreground" title={pending.name}>{pending.name}</p> : null}
            <p className="text-control text-muted">{copy?.body}</p>
          </Stack>
        ) : null}
      </ConfirmModal>
    </Page>
  );
}
