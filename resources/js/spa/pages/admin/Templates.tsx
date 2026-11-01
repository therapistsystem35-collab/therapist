import { Button } from '../../components/ui/Button';
import { Checkbox } from '../../components/form/Checkbox';
import { Input } from '../../components/form/Input';
import { RadioGroup } from '../../components/form/RadioGroup';
import { Select } from '../../components/form/Select';
import { Textarea } from '../../components/form/Textarea';
import { useEffect, useState } from 'react';
import { DocumentTextIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { FormModal } from '../../components/modal/FormModal';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { Icon } from '../../components/ui/Icon';
import { PageFrame } from '../../components/ui/PageFrame';
import { api } from '../../lib/api/client';
import { axiosFieldErrors } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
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
          <Button type="button" variant="primary" icon={<Icon name="plus" className="pcd-icon pcd-icon--sm" />} onClick={() => setOpen(true)}>Create template</Button>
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
                    <Button type="button" variant="secondary" icon={<Icon name="pencil" className="pcd-icon pcd-icon--sm" />} onClick={() => setEditing(row)}>Edit template</Button>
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
          <RadioGroup name={`${prefix}-owner`} value={fields.owner_type} options={[{ value: 'admin', label: 'Me (administrator)' }, { value: 'therapist', label: 'Therapist' }]} onChange={(value) => set(value === 'admin' ? { owner_type: value, therapist_id: '' } : { owner_type: value })} />
          {fields.owner_type === 'therapist' && (
            <div className="tm-field tm-field--full">
              <label className="tm-label" htmlFor={`${prefix}-therapist`}>Therapist <span className="tm-required">*</span></label>
              <Select id={`${prefix}-therapist`} required value={fields.therapist_id} onChange={(event) => set({ therapist_id: event.target.value })}>
                <option value="">Select an active therapist</option>
                {(options?.therapists ?? []).map((therapist) => <option key={therapist.id} value={therapist.id}>{therapist.label}</option>)}
              </Select>
              {errors.therapist_id && <span className="tm-error">{errors.therapist_id}</span>}
            </div>
          )}
          <p className="tm-hint">Platform default: {fields.owner_type === 'admin' ? 'Yes (platform default)' : 'No (therapist-owned)'}</p>
        </section>
        <section className="tm-section">
          <h3 className="tm-section__title">Template details</h3>
          <label className="tm-label" htmlFor={`${prefix}-name`}>Name <span className="tm-required">*</span></label>
          <Input id={`${prefix}-name`} required minLength={1} maxLength={255} value={fields.name} onChange={(event) => set({ name: event.target.value })} />
          {errors.name && <span className="tm-error">{errors.name}</span>}
          <label className="tm-label" htmlFor={`${prefix}-desc`}>Description <span className="tm-required">*</span></label>
          <Textarea id={`${prefix}-desc`} required minLength={1} maxLength={5000} rows={3} value={fields.desc} onChange={(event) => set({ desc: event.target.value })} />
          {errors.desc && <span className="tm-error">{errors.desc}</span>}
          <label className="tm-label" htmlFor={`${prefix}-type`}>Type <span className="tm-required">*</span></label>
          <Select id={`${prefix}-type`} required value={fields.type} onChange={(event) => set({ type: event.target.value })}>
            <option value="">Select a type</option>
            {(options?.types ?? []).map((type) => <option key={type.value} value={type.value}>{type.label}</option>)}
          </Select>
          {errors.type && <span className="tm-error">{errors.type}</span>}
          <Checkbox checked={fields.applies_to_case} label="Case" onChange={(event) => set({ applies_to_case: event.target.checked })} />
          <Checkbox checked={fields.applies_to_session} label="Session" onChange={(event) => set({ applies_to_session: event.target.checked })} />
          {errors.applies_to_case && <span className="tm-error">{errors.applies_to_case}</span>}
        </section>
        <div className="tm-footer">
          <Button type="button" variant="secondary" onClick={onClose}>Cancel</Button>
          <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel="Saving…">{templateId ? 'Save changes' : 'Create template'}</Button>
        </div>
      </form>
    </FormModal>
  );
}

function fieldErrors(error: unknown): Record<string, string> {
  const out = axiosFieldErrors(error);
  if (!isAxiosError(error) || error.response?.status !== 422) {
    toast({ title: 'Could not save the template', status: 'danger' });
    return {};
  }
  toast({ title: 'Please fix the highlighted fields', body: Object.values(out).slice(0, 4).join('\n'), status: 'danger' });
  return out;
}
