import { useEffect, useState } from 'react';
import { FileTextIcon, Icon, PlusIcon, SquarePenIcon } from '@/components/common/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { Checkbox } from '@/components/common/Checkbox';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { RadioGroup } from '@/components/common/RadioGroup';
import { Select } from '@/components/common/Select';
import { Textarea } from '@/components/common/Textarea';
import { FormModal } from '@/components/common/modal/FormModal';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DescriptionList } from '@/components/common/DescriptionList';
import { EmptyState } from '@/components/common/EmptyState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { SettingsSection } from '@/components/common/SettingsSection';
import { api } from '../../lib/api/client';
import { axiosFieldErrors } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { t } from '@/lib/i18n/t';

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
        title={t('admin.templates.templates')}
        subtitle="Manage form templates for admin and therapist workflows."
        actions={<Button type="button" variant="primary" icon={<Icon icon={PlusIcon} />} onClick={() => setOpen(true)}>{t('admin.templates.create_template')}</Button>}
      />
      {rows.length === 0 && !list.isLoading ? (
        <EmptyState icon={FileTextIcon} title={t('admin.templates.no_templates_yet')} description={t('admin.templates.click_create_template_to_add_the_first_form')} />
      ) : (
        <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3" aria-label={t('admin.templates.template_library')}>
          {rows.map((row) => (
            <Card
              key={row.id}
              title={(
                <span className="flex flex-wrap items-center gap-2">
                  <span>{row.name}</span>
                  {row.is_default ? <Badge tone="neutral">{t('admin.templates.default')}</Badge> : null}
                </span>
              )}
              subtitle={row.desc}
              actions={<Button type="button" variant="secondary" icon={<Icon icon={SquarePenIcon} />} onClick={() => setEditing(row)}>{t('admin.templates.edit_template')}</Button>}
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
      <TemplateModal open={open} title={t('admin.templates.create_template')} subtitle="Define ownership, type, and where this form template applies." options={options.data} initial={blank()} onClose={() => setOpen(false)} onSaved={() => { setOpen(false); refresh(); }} />
      <TemplateModal open={editing !== null} title={t('admin.templates.edit_template')} subtitle="Update ownership, type, and where this form template applies." options={options.data} formId={editing?.id} initial={editing?.edit ?? blank()} onClose={() => setEditing(null)} onSaved={() => { setEditing(null); refresh(); }} />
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
        <SettingsSection title={t('admin.templates.ownership')}>
          <div className="flex flex-col gap-3">
            <RadioGroup name={`${prefix}-owner`} value={fields.owner_type} options={[{ value: 'admin', label: 'Me (administrator)' }, { value: 'therapist', label: 'Therapist' }]} onChange={(value) => set(value === 'admin' ? { owner_type: value, therapist_id: '' } : { owner_type: value })} />
            {fields.owner_type === 'therapist' ? (
              <Field id={`${prefix}-clinician`} label={t('admin.templates.therapist')} required error={errors.therapist_id}>
                <Select id={`${prefix}-clinician`} required value={fields.therapist_id} onChange={(event) => set({ therapist_id: event.target.value })}>
                  <option value="">{t('admin.templates.select_an_active_therapist')}</option>
                  {(options?.therapists ?? []).map((therapist) => <option key={therapist.id} value={therapist.id}>{therapist.label}</option>)}
                </Select>
              </Field>
            ) : null}
            <p>{t('admin.templates.platform_default')}{fields.owner_type === 'admin' ? 'Yes (platform default)' : 'No (owned by clinician)'}</p>
          </div>
        </SettingsSection>
        <SettingsSection title={t('admin.templates.details')}>
          <div className="flex flex-col gap-3">
            <Field id={`${prefix}-name`} label={t('admin.templates.name')} required error={errors.name}>
              <Input id={`${prefix}-name`} required minLength={1} maxLength={255} value={fields.name} onChange={(event) => set({ name: event.target.value })} />
            </Field>
            <Field id={`${prefix}-desc`} label={t('admin.templates.description')} required error={errors.desc}>
              <Textarea id={`${prefix}-desc`} required minLength={1} maxLength={5000} rows={3} value={fields.desc} onChange={(event) => set({ desc: event.target.value })} />
            </Field>
            <Field id={`${prefix}-type`} label={t('admin.templates.type')} required error={errors.type}>
              <Select id={`${prefix}-type`} required value={fields.type} onChange={(event) => set({ type: event.target.value })}>
                <option value="">{t('admin.templates.select_a_type')}</option>
                {(options?.types ?? []).map((type) => <option key={type.value} value={type.value}>{type.label}</option>)}
              </Select>
            </Field>
            <Checkbox checked={fields.applies_to_case} label={t('admin.templates.case')} onCheckedChange={(checked) => set({ applies_to_case: checked })} />
            <Checkbox checked={fields.applies_to_session} label={t('admin.templates.session')} onCheckedChange={(checked) => set({ applies_to_session: checked })} />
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
