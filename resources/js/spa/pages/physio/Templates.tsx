import { Text } from '@/components/common/Text';
import { useMemo, useState } from 'react';
import { ArchiveIcon, ChartColumnIcon, EllipsisIcon, EyeIcon, FileTextIcon, Icon, PlusIcon, RefreshCwIcon, SearchIcon, Trash2Icon } from '@/components/common/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { SearchInput } from '@/components/common/SearchInput';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Badge } from '@/components/common/Badge';
import { Button, ButtonLink } from '@/components/common/Button';
import { IconTile } from '@/components/common/IconTile';
import { Card } from '@/components/common/Card';
import { DropdownMenu, DropdownMenuItem } from '@/components/common/DropdownMenu';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Cluster, Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { api } from '../../lib/api/client';
import { axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { t } from '@/lib/i18n/t';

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

  const templates = useMemo(() => list.data ?? [], [list.data]);
  const query = search.trim().toLowerCase();
  const visible = useMemo(
    () => templates.filter((template) => query === ''
      || template.name.toLowerCase().includes(query)
      || template.description.toLowerCase().includes(query)),
    [templates, query],
  );
  const copy = pending ? actionCopy(pending) : null;
  const header = (
    <PageHeader
      title={t('physio.templates.templates')}
      subtitle="Build reusable patient intake and assessment forms."
      actions={(
        <ButtonLink to="/physio-dashboard/templates/create" icon={<Icon icon={PlusIcon} />}>{t('physio.templates.create_template')}</ButtonLink>
      )}
    />
  );

  if (list.isError && list.data === undefined) {
    return (
      <Page>
        <Stack gap="6">
          {header}
          <ErrorState onRetry={() => void list.refetch()} retrying={list.isFetching} />
        </Stack>
      </Page>
    );
  }

  return (
    <Page>
      <Stack gap="6">
        {header}

        <Toolbar search={<SearchInput value={search} placeholder={t('physio.templates.search_templates')} onChange={setSearch} />} />

        {list.isSuccess && templates.length === 0 ? (
          <EmptyState title={t('physio.templates.no_templates_yet')} description={t('physio.templates.create_a_reusable_intake_or_assessment_form')} icon={FileTextIcon} />
        ) : null}

        {templates.length > 0 && query !== '' && visible.length === 0 ? (
          <EmptyState title={t('physio.templates.no_templates_match_your_search')} description={t('physio.templates.try_a_different_name_or_clear_the_search')} icon={SearchIcon} />
        ) : null}

        {visible.length > 0 ? (
          <div className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
            {visible.map((template) => (
              <Card key={template.id}>
                <Stack gap="3">
                  <div className="flex items-start justify-between gap-3">
                    <IconTile>
                      {template.icon === 'chart-bar' ? <Icon icon={ChartColumnIcon} size="md" /> : <Icon icon={FileTextIcon} size="md" />}
                    </IconTile>
                    <Cluster>
                      <ButtonLink
                        to={`/physio-dashboard/templates/create?template_id=${encodeURIComponent(template.id)}`}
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
