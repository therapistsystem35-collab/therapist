import { Textarea } from '../../components/form/Textarea';
import { Checkbox } from '../../components/form/Checkbox';
import { Select } from '../../components/form/Select';
import { Input } from '../../components/form/Input';
import { Button } from '../../components/ui/Button';
import { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useSearchParams } from 'react-router-dom';
import { SurveyForm, type SurveySchema } from '../../components/survey/SurveyForm';
import { api } from '../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { Page } from '../../components/ui/Page';
import { PageHeader } from '../../components/ui/PageHeader';

type FieldRow = {
  id: number | null;
  uid: string;
  label: string;
  type: string;
  required: boolean;
  options: string[];
  scale_min: number;
  scale_max: number;
  scale_step: number;
  grid_rows: { key: string; label: string }[];
  grid_columns: { key: string; label: string }[];
  grid_input: { type: string; min: number; max: number; suffix: string | null };
  archived?: boolean;
};

type EditorPayload = {
  id: string | null;
  read_only: boolean;
  can_save_draft: boolean;
  status: string;
  status_label: string;
  newTemplate_name: string;
  newTemplate_desc: string | null;
  newTemplate_appliesToCase: boolean;
  newTemplate_appliesToSession: boolean;
  newTemplate_allowsRepeat: boolean;
  newTemplate_fields: FieldRow[];
  locked_field_ids: number[];
  empty_field: FieldRow;
  type_options: { value: string; label: string }[];
  option_types: string[];
  scale_type: string;
  preview: SurveySchema;
  links: { library: string };
};

export function TemplateEditorPage() {
  const [params, setParams] = useSearchParams();
  const templateId = params.get('template_id') ?? '';
  const queryClient = useQueryClient();
  const editor = useQuery({
    queryKey: queryKeys.physio.templateEditor(templateId),
    queryFn: async () => {
      const query = templateId !== '' ? `?template_id=${encodeURIComponent(templateId)}` : '';
      return (await api.get<EditorPayload>(`/physio/templates/editor${query}`)).data;
    },
  });
  const source = editor.data;
  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const [appliesCase, setAppliesCase] = useState(true);
  const [appliesSession, setAppliesSession] = useState(false);
  const [allowsRepeat, setAllowsRepeat] = useState(true);
  const [fields, setFields] = useState<FieldRow[]>([]);
  const [seed, setSeed] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});

  if (source && seed !== `${source.id ?? 'new'}:${source.status}:${source.newTemplate_fields.length}`) {
    setSeed(`${source.id ?? 'new'}:${source.status}:${source.newTemplate_fields.length}`);
    setName(source.newTemplate_name);
    setDescription(source.newTemplate_desc ?? '');
    setAppliesCase(source.newTemplate_appliesToCase);
    setAppliesSession(source.newTemplate_appliesToSession);
    setAllowsRepeat(source.newTemplate_allowsRepeat);
    setFields(source.newTemplate_fields);
  }

  const save = useMutation({
    mutationFn: async (publication: 'draft' | 'published') =>
      (
        await api.post<{ data: { message: string }; template: EditorPayload }>('/physio/templates/editor', {
          template_id: source?.id,
          publication,
          newTemplate_name: name,
          newTemplate_desc: description,
          newTemplate_appliesToCase: appliesCase,
          newTemplate_appliesToSession: appliesSession,
          newTemplate_allowsRepeat: allowsRepeat,
          newTemplate_fields: fields,
        })
      ).data,
    onSuccess: async (result) => {
      toast({ title: result.data.message, status: 'success' });
      setErrors({});
      if (result.template.id && result.template.id !== templateId) {
        setParams({ template_id: result.template.id }, { replace: true });
      }
      await queryClient.invalidateQueries({ queryKey: queryKeys.physio.templates });
      queryClient.setQueryData(queryKeys.physio.templateEditor(result.template.id ?? ''), result.template);
    },
    onError: (error) => {
      setErrors(axiosFieldErrors(error));
      toast({ title: axiosMessage(error), status: 'danger' });
    },
  });

  const locked = useMemo(() => new Set(source?.locked_field_ids ?? []), [source?.locked_field_ids]);
  usePageMeta({ title: source?.id ? 'Edit template' : 'Create template' });

  if (editor.isLoading || !source) {
    return <p className="pcd-case-info-hint">Loading template…</p>;
  }

  function updateField(uid: string, patch: Partial<FieldRow>) {
    setFields((current) => current.map((field) => (field.uid === uid ? { ...field, ...patch } : field)));
  }

  return (
    <Page>
      <PageHeader title="Template" />

    <div className="tpl-designer">
      <header className="pcd-page-header">
        <h1 className="pcd-page-title text-xl! md:text-2xl!">{source.id ? 'Edit template' : 'Create template'}</h1>
        <div className="pcd-header-actions">
          <PanelLink to={source.links.library} className="pcd-btn pcd-btn--secondary">Back to templates</PanelLink>
        </div>
      </header>
      <p className="pcd-case-info-hint">{source.status_label}{source.read_only ? ' · Read only' : ''}</p>
      {errors.newTemplate_name ? <p className="tm-error" role="alert">{errors.newTemplate_name}</p> : null}
      <div className="pcd-case-info">
        <label className="pcd-case-block__label" htmlFor="tpl-name">Name</label>
        <Input id="tpl-name" value={name} disabled={source.read_only} onChange={(event) => setName(event.target.value)} />
        <label className="pcd-case-block__label" htmlFor="tpl-desc">Description</label>
        <Textarea id="tpl-desc" value={description} disabled={source.read_only} onChange={(event) => setDescription(event.target.value)} />
        <label><Checkbox checked={appliesCase} disabled={source.read_only} onChange={(event) => setAppliesCase(event.target.checked)} /> Case</label>
        <label><Checkbox checked={appliesSession} disabled={source.read_only} onChange={(event) => setAppliesSession(event.target.checked)} /> Session</label>
        <label><Checkbox checked={allowsRepeat} disabled={source.read_only} onChange={(event) => setAllowsRepeat(event.target.checked)} /> Allow repeat</label>
        {errors.newTemplate_appliesToCase ? <p className="tm-error" role="alert">{errors.newTemplate_appliesToCase}</p> : null}
      </div>
      <section className="pcd-case-info-section" aria-label="Questions">
        {fields.map((field) => {
          const frozen = field.id !== null && locked.has(field.id);
          return (
            <div key={field.uid} className="pcd-case-block">
              <Input value={field.label} disabled={source.read_only} aria-label="Question" onChange={(event) => updateField(field.uid, { label: event.target.value })} />
              <Select value={field.type} disabled={source.read_only || frozen} aria-label="Type" onChange={(event) => updateField(field.uid, { type: event.target.value })}>
                {source.type_options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
              </Select>
              <label><Checkbox checked={field.required} disabled={source.read_only} onChange={(event) => updateField(field.uid, { required: event.target.checked })} /> Required</label>
              {source.option_types.includes(field.type) ? (
                <Input value={field.options.join(', ')} disabled={source.read_only || frozen} aria-label="Options" onChange={(event) => updateField(field.uid, { options: event.target.value.split(',').map((item) => item.trim()).filter((item) => item !== '') })} />
              ) : null}
              {field.type === source.scale_type ? (
                <div>
                  <Input type="number" value={field.scale_min} disabled={source.read_only || frozen} aria-label="Scale minimum" onChange={(event) => updateField(field.uid, { scale_min: Number(event.target.value) })} />
                  <Input type="number" value={field.scale_max} disabled={source.read_only || frozen} aria-label="Scale maximum" onChange={(event) => updateField(field.uid, { scale_max: Number(event.target.value) })} />
                  <Input type="number" value={field.scale_step} disabled={source.read_only || frozen} aria-label="Scale step" onChange={(event) => updateField(field.uid, { scale_step: Number(event.target.value) })} />
                </div>
              ) : null}
              {!source.read_only && !frozen ? (
                <Button variant="secondary" type="button" onClick={() => setFields((current) => current.filter((item) => item.uid !== field.uid))}>Remove</Button>
              ) : null}
            </div>
          );
        })}
        {errors.newTemplate_fields ? <p className="tm-error" role="alert">{errors.newTemplate_fields}</p> : null}
        {!source.read_only ? (
          <Button variant="secondary" type="button" onClick={() => setFields((current) => [...current, { ...source.empty_field, uid: `${source.empty_field.uid}-${current.length}` }])}>Add question</Button>
        ) : null}
      </section>
      <div className="pcd-header-actions">
        {source.can_save_draft ? (
          <Button variant="secondary" type="button" disabled={save.isPending} onClick={() => save.mutate('draft')} busy={save.isPending && save.variables === 'draft'} busyLabel="Saving…">Save draft</Button>
        ) : null}
        {!source.read_only ? (
          <Button variant="primary" type="button" disabled={save.isPending} onClick={() => save.mutate('published')} busy={save.isPending && save.variables === 'published'} busyLabel="Publishing…">Publish</Button>
        ) : null}
      </div>
      <section className="tpl-survey-preview" aria-label="Preview">
        <SurveyForm schema={source.preview} readOnly />
      </section>
    </div>
  
  
    </Page>
  );
}
