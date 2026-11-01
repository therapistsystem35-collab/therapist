import { useEffect, useState } from 'react';
import { DocumentTextIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { BusyButton } from '../../components/loading/BusyButton';
import { FormModal } from '../../components/modal/FormModal';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { Icon } from '../../components/ui/Icon';
import { PageFrame } from '../../components/ui/PageFrame';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';

type Edit = {
  owner_type: string;
  therapist_id: string;
  name: string;
  desc: string;
  type: string;
  applies_to_case: boolean;
  applies_to_session: boolean;
};
type Card = { id: string; name: string; desc: string; is_default: boolean; type_label: string; applies_to: string; fields_count: number; owner_label: string; edit: Edit };
type Options = { types: Array<{ value: string; label: string }>; therapists: Array<{ id: string; label: string }> };

const blank = (): Edit => ({ owner_type: 'admin', therapist_id: '', name: '', desc: '', type: '', applies_to_case: true, applies_to_session: false });

export function TemplatesPage() {
  usePageMeta({ title: 'Templates', breadcrumbs: [{ url: null, label: 'Templates' }] });
  usePageStyles({ page: ['css/filament/Admin/Pages/templates.css'], bundles: adminBundleStyles('Templates') });
  const queryClient = useQueryClient();
  const [open, setOpen] = useState(false);
  const [editing, setEditing] = useState<Card | null>(null);

  const list = useQuery({
    queryKey: queryKeys.admin.templates,
    queryFn: async () => (await api.get<{ data: Card[] }>('/admin/templates')).data.data,
  });
  const options = useQuery({
    queryKey: queryKeys.admin.templateOptions,
    queryFn: async () => (await api.get<{ data: Options }>('/admin/templates/options')).data.data,
  });
  const rows = list.data ?? [];
  const refresh = () => void queryClient.invalidateQueries({ queryKey: queryKeys.admin.templates });

  return (
    <PageFrame>
      <div className="templates-page">
        <AdminPageHeader title="Templates - react" subtitle="Manage form templates for admin and therapist workflows." actions={
          <button type="button" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" onClick={() => setOpen(true)}>
            <Icon name="plus" className="pcd-icon pcd-icon--sm" /><span className="pcd-btn__label">Create template</span>
          </button>
        } />
        <section className="templates-page__grid-section" aria-label="Template library">
          {rows.length === 0 && !list.isLoading ? (
            <EmptyState icon={DocumentTextIcon} title="No templates yet" description="Click Create template to add the first form template." />
          ) : (
            <div className="templates-page__grid">
              {rows.map((row) => (
                <article key={row.id} className="templates-page__card">
                  <div className="templates-page__card-head">
                    <h2 className="templates-page__card-title">{row.name}</h2>
                    {row.is_default && <span className="templates-page__badge templates-page__badge--default">Default</span>}
                  </div>
                  <p className="templates-page__card-desc">{row.desc}</p>
                  <dl className="templates-page__card-meta">
                    <div><dt>Owner</dt><dd>{row.owner_label}</dd></div>
                    <div><dt>Type</dt><dd>{row.type_label}</dd></div>
                    <div><dt>Applies to</dt><dd>{row.applies_to}</dd></div>
                    <div><dt>Fields</dt><dd>{row.fields_count}</dd></div>
                  </dl>
                  <footer className="templates-page__card-footer">
                    <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit pcd-btn--compact w-full!" onClick={() => setEditing(row)}>
                      <Icon name="pencil" className="pcd-icon pcd-icon--sm" /><span className="pcd-btn__label">Edit template</span>
                    </button>
                  </footer>
                </article>
              ))}
            </div>
          )}
        </section>
        <TemplateModal open={open} title="Create template" subtitle="Define ownership, type, and where this form template applies." options={options.data} initial={blank()} onClose={() => setOpen(false)} onSaved={() => { setOpen(false); refresh(); }} />
        <TemplateModal open={editing !== null} title="Edit template" subtitle="Update ownership, type, and where this form template applies." options={options.data} templateId={editing?.id} initial={editing?.edit ?? blank()} onClose={() => setEditing(null)} onSaved={() => { setEditing(null); refresh(); }} />
      </div>
    </PageFrame>
  );
}

function TemplateModal({ open, title, subtitle, options, templateId, initial, onClose, onSaved }: { open: boolean; title: string; subtitle: string; options?: Options; templateId?: string; initial: Edit; onClose: () => void; onSaved: () => void }) {
  const [fields, setFields] = useState(initial);
  const [errors, setErrors] = useState<Record<string, string>>({});
  useEffect(() => {
    if (open) {
      setFields(initial);
      setErrors({});
    }
    // Reset only when the dialog opens or the edited row changes.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, templateId]);
  const save = useMutation({
    mutationFn: async () => templateId ? api.put(`/admin/templates/${encodeURIComponent(templateId)}`, fields) : api.post('/admin/templates', fields),
    onSuccess: () => { toast({ title: templateId ? 'Template updated' : 'Template created', status: 'success' }); onSaved(); },
    onError: (error) => setErrors(fieldErrors(error)),
  });
  const set = (patch: Partial<Edit>) => setFields((current) => ({ ...current, ...patch }));
  const prefix = templateId ? 'edit' : 'create';

  return (
    <FormModal title={title} subtitle={subtitle} dialogId={`${prefix}-template`} open={open} locked={save.isPending} onClose={onClose}>
      <form className="tm-form-body" onSubmit={(event) => { event.preventDefault(); if (!event.currentTarget.reportValidity()) return; save.mutate(); }}>
        <section className="tm-section">
          <h3 className="tm-section__title">Ownership</h3>
          <div className="templates-page__radio-group" role="radiogroup">
            <label className="templates-page__radio"><input type="radio" name={`${prefix}-owner`} checked={fields.owner_type === 'admin'} onChange={() => set({ owner_type: 'admin', therapist_id: '' })} /> <span>Me (administrator)</span></label>
            <label className="templates-page__radio"><input type="radio" name={`${prefix}-owner`} checked={fields.owner_type === 'therapist'} onChange={() => set({ owner_type: 'therapist' })} /> <span>Therapist</span></label>
          </div>
          {fields.owner_type === 'therapist' && (
            <div className="tm-field tm-field--full">
              <label className="tm-label" htmlFor={`${prefix}-therapist`}>Therapist <span className="tm-required">*</span></label>
              <select id={`${prefix}-therapist`} className="tm-input" required value={fields.therapist_id} onChange={(event) => set({ therapist_id: event.target.value })}>
                <option value="">Select an active therapist</option>
                {(options?.therapists ?? []).map((therapist) => <option key={therapist.id} value={therapist.id}>{therapist.label}</option>)}
              </select>
              {errors.therapist_id && <span className="tm-error">{errors.therapist_id}</span>}
            </div>
          )}
          <p className="tm-hint">Platform default: {fields.owner_type === 'admin' ? 'Yes (platform default)' : 'No (therapist-owned)'}</p>
        </section>
        <section className="tm-section">
          <h3 className="tm-section__title">Template details</h3>
          <label className="tm-label" htmlFor={`${prefix}-name`}>Name <span className="tm-required">*</span></label>
          <input id={`${prefix}-name`} className="tm-input" required minLength={1} maxLength={255} value={fields.name} onChange={(event) => set({ name: event.target.value })} />
          {errors.name && <span className="tm-error">{errors.name}</span>}
          <label className="tm-label" htmlFor={`${prefix}-desc`}>Description <span className="tm-required">*</span></label>
          <textarea id={`${prefix}-desc`} className="tm-input tm-input--textarea" required minLength={1} maxLength={5000} rows={3} value={fields.desc} onChange={(event) => set({ desc: event.target.value })} />
          {errors.desc && <span className="tm-error">{errors.desc}</span>}
          <label className="tm-label" htmlFor={`${prefix}-type`}>Type <span className="tm-required">*</span></label>
          <select id={`${prefix}-type`} className="tm-input" required value={fields.type} onChange={(event) => set({ type: event.target.value })}>
            <option value="">Select a type</option>
            {(options?.types ?? []).map((type) => <option key={type.value} value={type.value}>{type.label}</option>)}
          </select>
          {errors.type && <span className="tm-error">{errors.type}</span>}
          <label className="tm-checkbox-label"><input type="checkbox" checked={fields.applies_to_case} onChange={(event) => set({ applies_to_case: event.target.checked })} /> Case</label>
          <label className="tm-checkbox-label"><input type="checkbox" checked={fields.applies_to_session} onChange={(event) => set({ applies_to_session: event.target.checked })} /> Session</label>
          {errors.applies_to_case && <span className="tm-error">{errors.applies_to_case}</span>}
        </section>
        <div className="tm-footer">
          <button type="button" className="tm-btn tm-btn--cancel" onClick={onClose}>Cancel</button>
          <button type="submit" className="tm-btn tm-btn--primary" disabled={save.isPending}><BusyButton busy={save.isPending} idleLabel={templateId ? 'Save changes' : 'Create template'} busyLabel="Saving…" /></button>
        </div>
      </form>
    </FormModal>
  );
}

function fieldErrors(error: unknown): Record<string, string> {
  if (!isAxiosError(error) || error.response?.status !== 422) {
    toast({ title: 'Could not save the template', status: 'danger' });
    return {};
  }
  const bag = error.response.data?.errors;
  const out: Record<string, string> = {};
  if (bag && typeof bag === 'object') {
    for (const [key, messages] of Object.entries(bag as Record<string, string[]>)) {
      if (typeof messages[0] === 'string') out[key] = messages[0];
    }
  }
  toast({ title: 'Please fix the highlighted fields', body: Object.values(out).slice(0, 4).join('\n'), status: 'danger' });
  return out;
}
