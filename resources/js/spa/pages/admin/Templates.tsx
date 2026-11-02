import { useEffect, useState } from 'react';
import { DocumentTextIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { Checkbox } from '../../components/form/Checkbox';
import { Field } from '../../components/form/Field';
import { Input } from '../../components/form/Input';
import { RadioGroup } from '../../components/form/RadioGroup';
import { Select } from '../../components/form/Select';
import { Textarea } from '../../components/form/Textarea';
import { FormModal } from '../../components/modal/FormModal';
import { Badge } from '../../components/ui/Badge';
import { Button } from '../../components/ui/Button';
import { Card } from '../../components/ui/Card';
import { DescriptionList } from '../../components/ui/DescriptionList';
import { EmptyState } from '../../components/ui/EmptyState';
import { Icon } from '../../components/ui/Icon';
import { Page } from '../../components/ui/Page';
import { PageHeader } from '../../components/ui/PageHeader';
import { SettingsSection } from '../../components/ui/SettingsSection';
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
type CardRow = { id: string; name: string; desc: string; is_default: boolean; type_label: string; applies_to: string; fields_count: number; owner_label: string; edit: Edit };
type Options = { types: Array<{ value: string; label: string }>; therapists: Array<{ id: string; label: string }> };

const blank = (): Edit => ({ owner_type: 'admin', therapist_id: '', name: '', desc: '', type: '', applies_to_case: true, applies_to_session: false });

export function TemplatesPage() {
  usePageMeta({ title: 'Templates', breadcrumbs: [{ url: null, label: 'Templates' }] });
  const queryClient = useQueryClient();
  const [open, setOpen] = useState(false);
  const [editing, setEditing] = useState<CardRow | null>(null);

  const list = useQuery({
    queryKey: queryKeys.admin.templates,
    queryFn: async () => (await api.get<{ data: CardRow[] }>('/admin/templates')).data.data,
  });
  const options = useQuery({
    queryKey: queryKeys.admin.templateOptions,
    queryFn: async () => (await api.get<{ data: Options }>('/admin/templates/options')).data.data,
  });
  const rows = list.data ?? [];
  const refresh = () => void queryClient.invalidateQueries({ queryKey: queryKeys.admin.templates });

  return (
    <Page>
      <PageHeader
        title="Templates"
        subtitle="Manage form templates for admin and therapist workflows."
        actions={<Button type="button" variant="primary" icon={<Icon size="sm" name="plus" />} onClick={() => setOpen(true)}>Create template</Button>}
      />
      {rows.length === 0 && !list.isLoading ? (
        <EmptyState icon={DocumentTextIcon} title="No templates yet" description="Click Create template to add the first form template." />
      ) : (
        <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3" aria-label="Template library">
          {rows.map((row) => (
            <Card
              key={row.id}
              title={(
                <span className="flex flex-wrap items-center gap-2">
                  <span>{row.name}</span>
                  {row.is_default ? <Badge tone="neutral">Default</Badge> : null}
                </span>
              )}
              subtitle={row.desc}
              actions={<Button type="button" variant="secondary" icon={<Icon size="sm" name="pencil" />} onClick={() => setEditing(row)}>Edit template</Button>}
            >
              <DescriptionList
                columns={2}
                items={[
                  { label: 'Owner', value: row.owner_label },
                  { label: 'Type', value: row.type_label },
                  { label: 'Applies to', value: row.applies_to },
                  { label: 'Fields', value: String(row.fields_count) },
                ]}
              />
            </Card>
          ))}
        </div>
      )}
      <TemplateModal open={open} title="Create template" subtitle="Define ownership, type, and where this form template applies." options={options.data} initial={blank()} onClose={() => setOpen(false)} onSaved={() => { setOpen(false); refresh(); }} />
      <TemplateModal open={editing !== null} title="Edit template" subtitle="Update ownership, type, and where this form template applies." options={options.data} formId={editing?.id} initial={editing?.edit ?? blank()} onClose={() => setEditing(null)} onSaved={() => { setEditing(null); refresh(); }} />
    </Page>
  );
}

function TemplateModal({ open, title, subtitle, options, formId, initial, onClose, onSaved }: { open: boolean; title: string; subtitle: string; options?: Options; formId?: string; initial: Edit; onClose: () => void; onSaved: () => void }) {
  const [fields, setFields] = useState(initial);
  const [errors, setErrors] = useState<Record<string, string>>({});
  useEffect(() => {
    if (open) {
      setFields(initial);
      setErrors({});
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, formId]);
  const save = useMutation({
    mutationFn: async () => formId ? api.put(`/admin/templates/${encodeURIComponent(formId)}`, fields) : api.post('/admin/templates', fields),
    onSuccess: () => { toast({ title: formId ? 'Template updated' : 'Template created', status: 'success' }); onSaved(); },
    onError: (error) => setErrors(fieldErrors(error)),
  });
  const set = (patch: Partial<Edit>) => setFields((current) => ({ ...current, ...patch }));
  const prefix = formId ? 'edit' : 'create';

  return (
    <FormModal
      title={title}
      subtitle={subtitle}
      dialogId={`${prefix}-form-blueprint`}
      open={open}
      locked={save.isPending}
      busy={save.isPending}
      busyLabel="Saving…"
      submitLabel={formId ? 'Save changes' : 'Create template'}
      onClose={onClose}
      onSubmit={() => save.mutate()}
    >
      <div className="flex flex-col gap-4">
        <SettingsSection title="Ownership">
          <div className="flex flex-col gap-3">
            <RadioGroup name={`${prefix}-owner`} value={fields.owner_type} options={[{ value: 'admin', label: 'Me (administrator)' }, { value: 'therapist', label: 'Therapist' }]} onChange={(value) => set(value === 'admin' ? { owner_type: value, therapist_id: '' } : { owner_type: value })} />
            {fields.owner_type === 'therapist' ? (
              <Field id={`${prefix}-clinician`} label="Therapist" required error={errors.therapist_id}>
                <Select id={`${prefix}-clinician`} required value={fields.therapist_id} onChange={(event) => set({ therapist_id: event.target.value })}>
                  <option value="">Select an active therapist</option>
                  {(options?.therapists ?? []).map((therapist) => <option key={therapist.id} value={therapist.id}>{therapist.label}</option>)}
                </Select>
              </Field>
            ) : null}
            <p>Platform default: {fields.owner_type === 'admin' ? 'Yes (platform default)' : 'No (owned by clinician)'}</p>
          </div>
        </SettingsSection>
        <SettingsSection title="Details">
          <div className="flex flex-col gap-3">
            <Field id={`${prefix}-name`} label="Name" required error={errors.name}>
              <Input id={`${prefix}-name`} required minLength={1} maxLength={255} value={fields.name} onChange={(event) => set({ name: event.target.value })} />
            </Field>
            <Field id={`${prefix}-desc`} label="Description" required error={errors.desc}>
              <Textarea id={`${prefix}-desc`} required minLength={1} maxLength={5000} rows={3} value={fields.desc} onChange={(event) => set({ desc: event.target.value })} />
            </Field>
            <Field id={`${prefix}-type`} label="Type" required error={errors.type}>
              <Select id={`${prefix}-type`} required value={fields.type} onChange={(event) => set({ type: event.target.value })}>
                <option value="">Select a type</option>
                {(options?.types ?? []).map((type) => <option key={type.value} value={type.value}>{type.label}</option>)}
              </Select>
            </Field>
            <Checkbox checked={fields.applies_to_case} label="Case" onChange={(event) => set({ applies_to_case: event.target.checked })} />
            <Checkbox checked={fields.applies_to_session} label="Session" onChange={(event) => set({ applies_to_session: event.target.checked })} />
            {errors.applies_to_case ? <p>{errors.applies_to_case}</p> : null}
          </div>
        </SettingsSection>
      </div>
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
