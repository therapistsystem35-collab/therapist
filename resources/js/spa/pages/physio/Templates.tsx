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
import { BusyButton } from '../../components/loading/BusyButton';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { EmptyState } from '../../components/ui/EmptyState';
import { api } from '../../lib/api/client';
import { axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { physioBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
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
  usePageStyles({
    page: ['css/filament/Physio/Pages/templates.css'],
    bundles: physioBundleStyles('TemplatesList'),
  });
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
    <div className="templates-page">
      <header className="templates-page__header">
        <div>
          <h1 className="templates-page__title">Templates</h1>
          <p className="templates-page__subtitle">Build reusable patient intake and assessment forms.</p>
        </div>
      </header>

      <div className="templates-toolbar">
        <div className="templates-search">
          <MagnifyingGlassIcon className="templates-search__icon" aria-hidden="true" />
          <input
            type="search"
            name="templates_search"
            placeholder="Search templates…"
            autoComplete="off"
            aria-label="Search templates"
            value={search}
            onChange={(event) => setSearch(event.target.value)}
          />
        </div>
        <div className="templates-actions">
          <PanelLink to="/physio-dashboard/templates/create" className="pcd-btn pcd-btn--primary pcd-btn--section-edit">
            <PlusIcon className="pcd-icon pcd-icon--sm" aria-hidden="true" />
            <span className="pcd-btn__label">Create template</span>
          </PanelLink>
        </div>
      </div>

      <div className="templates-list" role="list">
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
            className={`template-card template-library-card${template.is_active ? '' : ' template-library-card--inactive'}`}
            role="listitem"
          >
            <div className="template-library-card__accent" aria-hidden="true" />
            <button
              type="button"
              className={`template-card-icon-btn template-card-icon-btn--corner${template.action === 'Delete' ? ' template-card-icon-btn--danger' : ''}`}
              title={template.action}
              aria-label={template.action}
              onClick={() => setPending(template)}
            >
              {template.action === 'Delete' ? <TrashIcon className="pcd-icon pcd-icon--sm" aria-hidden="true" /> : null}
              {template.action === 'Activate' ? <ArrowPathIcon className="pcd-icon pcd-icon--sm" aria-hidden="true" /> : null}
              {template.action === 'Deactivate' ? <ArchiveBoxIcon className="pcd-icon pcd-icon--sm" aria-hidden="true" /> : null}
            </button>
            <div className="template-library-body">
              <div className={`template-icon${template.is_active ? '' : ' template-icon--muted'}`} aria-hidden="true">
                {template.icon === 'chart-bar'
                  ? <ChartBarIcon className="template-icon__svg" />
                  : <DocumentTextIcon className="template-icon__svg" />}
              </div>
              <div className="template-card-main">
                <div className="template-card-badges" aria-label="Template type and status">
                  <span className={`template-badge ${template.is_system ? 'template-badge--system' : 'template-badge--custom'}`}>
                    {template.is_system ? 'System' : 'Custom'}
                  </span>
                  <span className={`template-badge ${template.is_active ? 'template-badge--active' : 'template-badge--inactive'}`}>
                    {template.is_active ? 'Active' : 'Inactive'}
                  </span>
                  {!template.is_system && template.publication_label ? (
                    <span className={`template-badge ${template.publication === 'draft' ? 'template-badge--draft' : 'template-badge--published'}`}>
                      {template.publication_label}
                    </span>
                  ) : null}
                </div>
                <h2 className="template-title" title={template.name}>{template.name}</h2>
                <p className="template-description" title={template.description || 'No description provided.'}>
                  {template.description || 'No description provided.'}
                </p>
              </div>
            </div>
            <div className="template-card-actions template-library-actions">
              <PanelLink
                to={`/physio-dashboard/templates/create?template_id=${encodeURIComponent(template.id)}`}
                className="pcd-btn pcd-btn--secondary pcd-btn--section-edit pcd-btn--compact template-library-view-btn"
              >
                <EyeIcon className="pcd-icon pcd-icon--sm" aria-hidden="true" />
                <span className="pcd-btn__label">View</span>
              </PanelLink>
            </div>
            <div className={`template-card-menu action-menu${menuId === template.id ? ' open' : ''}`}>
              <button
                type="button"
                className="pcd-btn pcd-btn--secondary pcd-btn--section-edit template-card-menu__trigger"
                aria-expanded={menuId === template.id}
                aria-haspopup="menu"
                onClick={() => setMenuId(menuId === template.id ? null : template.id)}
              >
                <EllipsisHorizontalIcon className="pcd-icon pcd-icon--sm" aria-hidden="true" />
                <span className="pcd-btn__label">More actions</span>
              </button>
              {menuId === template.id ? (
                <div className="menu-dropdown template-card-menu__dropdown" role="menu">
                  <button
                    type="button"
                    className={`menu-item template-card-menu__item${template.action === 'Delete' ? ' danger-link' : ''}`}
                    role="menuitem"
                    onClick={() => {
                      setMenuId(null);
                      setPending(template);
                    }}
                  >
                    {template.action}
                  </button>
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
        dialogId="template-action"
        open={pending !== null}
        locked={action.isPending}
        variant={copy?.danger ? 'alert' : 'confirm'}
        onClose={() => {
          if (!action.isPending) setPending(null);
        }}
        footer={pending && copy ? (
          <>
            <button type="button" className="tm-btn tm-btn--cancel" disabled={action.isPending} onClick={() => setPending(null)}>
              Cancel
            </button>
            <button
              type="button"
              className={`tm-btn ${copy.danger ? 'tm-btn--danger' : 'tm-btn--primary'}`}
              disabled={action.isPending}
              onClick={() => action.mutate(pending)}
            >
              <BusyButton busy={action.isPending} idleLabel={copy.confirm} busyLabel="Processing…" />
            </button>
          </>
        ) : null}
      >
        {pending ? (
          <>
            {pending.name.trim() !== '' ? (
              <p className="tm-confirm-text mb-2 font-semibold" title={pending.name}>{pending.name}</p>
            ) : null}
            <p className="tm-confirm-text">{copy?.body}</p>
          </>
        ) : null}
      </ConfirmModal>
    </div>
  );
}
