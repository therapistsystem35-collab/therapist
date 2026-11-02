import { Input } from '../../components/form/Input';
import { Button } from '../../components/ui/Button';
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
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { EmptyState } from '../../components/ui/EmptyState';
import { api } from '../../lib/api/client';
import { axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { Page } from '../../components/ui/Page';
import { PageHeader } from '../../components/ui/PageHeader';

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
  const [menuId, setMenuId] = useState<string | null>(null);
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
      <PageHeader title="Templates" />

    <div>
      <header>
        <div>
          <h1>Templates</h1>
          <p>Build reusable patient intake and assessment forms.</p>
        </div>
      </header>

      <div>
        <div>
          <MagnifyingGlassIcon aria-hidden="true" />
          <Input
            type="search"
            name="templates_search"
            placeholder="Search templates…"
            autoComplete="off"
            aria-label="Search templates"
            value={search}
            onChange={(event) => setSearch(event.target.value)}
          />
        </div>
        <div>
          <PanelLink to="/physio-dashboard/templates/create">
            <PlusIcon aria-hidden="true" />
            <span>Create template</span>
          </PanelLink>
        </div>
      </div>

      <div role="list">
        {list.isSuccess && templates.length === 0 ? (
          <EmptyState
            title="No templates yet"
            description="Create a reusable intake or assessment form to get started."
            icon={DocumentTextIcon}
          />
        ) : null}
        {visible.map((template) => (
          <article
            key={template.id}
            role="listitem"
          >
            <div aria-hidden="true" />
            <Button variant="danger"
              type="button"

              title={template.action}
              aria-label={template.action}
              onClick={() => setPending(template)}
            >
              {template.action === 'Delete' ? <TrashIcon aria-hidden="true" /> : null}
              {template.action === 'Activate' ? <ArrowPathIcon aria-hidden="true" /> : null}
              {template.action === 'Deactivate' ? <ArchiveBoxIcon aria-hidden="true" /> : null}
            </Button>
            <div>
              <div aria-hidden="true">
                {template.icon === 'chart-bar'
                  ? <ChartBarIcon />
                  : <DocumentTextIcon />}
              </div>
              <div>
                <div aria-label="Template type and status">
                  <span>
                    {template.is_system ? 'System' : 'Custom'}
                  </span>
                  <span>
                    {template.is_active ? 'Active' : 'Inactive'}
                  </span>
                  {!template.is_system && template.publication_label ? (
                    <span>
                      {template.publication_label}
                    </span>
                  ) : null}
                </div>
                <h2 title={template.name}>{template.name}</h2>
                <p title={template.description || 'No description provided.'}>
                  {template.description || 'No description provided.'}
                </p>
              </div>
            </div>
            <div>
              <PanelLink
                to={`/physio-dashboard/templates/create?template_id=${encodeURIComponent(template.id)}`}
              >
                <EyeIcon aria-hidden="true" />
                <span>View</span>
              </PanelLink>
            </div>
            <div>
              <Button variant="secondary"
                type="button"

                aria-expanded={menuId === template.id}
                aria-haspopup="menu"
                onClick={() => setMenuId(menuId === template.id ? null : template.id)}
              >
                <EllipsisHorizontalIcon aria-hidden="true" />
                <span>More actions</span>
              </Button>
              {menuId === template.id ? (
                <div role="menu">
                  <Button variant="danger"
                    type="button"

                    role="menuitem"
                    onClick={() => {
                      setMenuId(null);
                      setPending(template);
                    }}
                  >
                    {template.action}
                  </Button>
                </div>
              ) : null}
            </div>
          </article>
        ))}
        {templates.length > 0 && query !== '' && visible.length === 0 ? (
          <EmptyState
            title="No templates match your search"
            description="Try a different name or clear the search field."
            icon={MagnifyingGlassIcon}
          />
        ) : null}
      </div>

      <ConfirmModal
        title={copy?.heading ?? 'Template action'}
        dialogId="template-action-dialog"
        open={pending !== null}
        locked={action.isPending}
        variant={copy?.danger ? 'alert' : 'confirm'}
        onClose={() => {
          if (!action.isPending) setPending(null);
        }}
        onConfirm={() => { if (pending) action.mutate(pending); }} confirmLabel={copy?.confirm ?? 'Confirm'} busy={action.isPending} busyLabel="Processing…" confirmDisabled={action.isPending}
      >
        {pending ? (
          <>
            {pending.name.trim() !== '' ? (
              <p title={pending.name}>{pending.name}</p>
            ) : null}
            <p>{copy?.body}</p>
          </>
        ) : null}
      </ConfirmModal>
    </div>
  
  
    </Page>
  );
}
