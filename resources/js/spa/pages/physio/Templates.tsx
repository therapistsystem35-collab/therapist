import { Text } from '@/components/common/Text';
import { useMemo, useState } from 'react';
import { ArchiveBoxIcon, ArrowPathIcon, ChartBarIcon, DocumentTextIcon, EllipsisHorizontalIcon, EyeIcon, Icon, MagnifyingGlassIcon, PlusIcon, TrashIcon } from '@/components/common/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { SearchInput } from '@/components/common/SearchInput';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Badge } from '@/components/common/Badge';
import { Button, ButtonLink } from '@/components/common/Button';
import { IconTile } from '@/components/common/IconTile';
import { Card } from '@/components/common/Card';
import { DropdownMenu } from '@/components/common/DropdownMenu';
import { EmptyState } from '@/components/common/EmptyState';
import { Cluster, Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { api } from '../../lib/api/client';
import { axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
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
          subtitle="Build reusable patient intake and assessment forms."
          actions={(
            <ButtonLink to="/physio-dashboard/templates/create" icon={<Icon icon={PlusIcon} />}>
              Create template
            </ButtonLink>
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
          <div className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
            {visible.map((template) => (
              <Card key={template.id}>
                <Stack gap="3">
                  <div className="flex items-start justify-between gap-3">
                    <IconTile>
                      {template.icon === 'chart-bar' ? <Icon icon={ChartBarIcon} size="md" /> : <Icon icon={DocumentTextIcon} size="md" />}
                    </IconTile>
                    <Cluster>
                      <ButtonLink
                        to={`/physio-dashboard/templates/create?template_id=${encodeURIComponent(template.id)}`}
                        variant="secondary"
                        size="sm"
                        iconOnly
                        aria-label="View template"
                        title="View"
                        icon={<Icon icon={EyeIcon} />}
                      >
                        View template
                      </ButtonLink>
                      <DropdownMenu
                        align="end"
                        trigger={(
                          <Button variant="secondary" size="sm" iconOnly type="button" aria-label="More actions" icon={<Icon icon={EllipsisHorizontalIcon} />}>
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
                              template.action === 'Delete' ? <Icon icon={TrashIcon} />
                                : template.action === 'Activate' ? <Icon icon={ArrowPathIcon} />
                                  : <Icon icon={ArchiveBoxIcon} />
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

                  <div className="grid min-w-0 gap-1">
                    <Text as="h2" size="base" weight="semibold" truncate title={template.name}>{template.name}</Text>
                    <Text tone="muted" clamp title={template.description || 'No description provided.'}>
                      {template.description || 'No description provided.'}
                    </Text>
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
            {pending.name.trim() !== '' ? <Text weight="medium" title={pending.name}>{pending.name}</Text> : null}
            <Text tone="muted">{copy?.body}</Text>
          </Stack>
        ) : null}
      </ConfirmModal>
    </Page>
  );
}
