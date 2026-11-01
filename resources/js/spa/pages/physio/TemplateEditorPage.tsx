import { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useSearchParams } from 'react-router-dom';
import { BusyButton } from '../../components/loading/BusyButton';
import { SurveyForm, type SurveySchema } from '../../components/survey/SurveyForm';
import { api } from '../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';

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
        <input id="tpl-name" className="tm-input" value={name} disabled={source.read_only} onChange={(event) => setName(event.target.value)} />
        <label className="pcd-case-block__label" htmlFor="tpl-desc">Description</label>
        <textarea id="tpl-desc" className="tm-input" value={description} disabled={source.read_only} onChange={(event) => setDescription(event.target.value)} />
        <label><input type="checkbox" checked={appliesCase} disabled={source.read_only} onChange={(event) => setAppliesCase(event.target.checked)} /> Case</label>
        <label><input type="checkbox" checked={appliesSession} disabled={source.read_only} onChange={(event) => setAppliesSession(event.target.checked)} /> Session</label>
        <label><input type="checkbox" checked={allowsRepeat} disabled={source.read_only} onChange={(event) => setAllowsRepeat(event.target.checked)} /> Allow repeat</label>
        {errors.newTemplate_appliesToCase ? <p className="tm-error" role="alert">{errors.newTemplate_appliesToCase}</p> : null}
      </div>
      <section className="pcd-case-info-section" aria-label="Questions">
        {fields.map((field) => {
          const frozen = field.id !== null && locked.has(field.id);
          return (
            <div key={field.uid} className="pcd-case-block">
              <input className="tm-input" value={field.label} disabled={source.read_only} aria-label="Question" onChange={(event) => updateField(field.uid, { label: event.target.value })} />
              <select className="tm-input" value={field.type} disabled={source.read_only || frozen} aria-label="Type" onChange={(event) => updateField(field.uid, { type: event.target.value })}>
                {source.type_options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
              </select>
              <label><input type="checkbox" checked={field.required} disabled={source.read_only} onChange={(event) => updateField(field.uid, { required: event.target.checked })} /> Required</label>
              {source.option_types.includes(field.type) ? (
                <input className="tm-input" value={field.options.join(', ')} disabled={source.read_only || frozen} aria-label="Options" onChange={(event) => updateField(field.uid, { options: event.target.value.split(',').map((item) => item.trim()).filter((item) => item !== '') })} />
              ) : null}
              {field.type === source.scale_type ? (
                <div>
                  <input className="tm-input" type="number" value={field.scale_min} disabled={source.read_only || frozen} aria-label="Scale minimum" onChange={(event) => updateField(field.uid, { scale_min: Number(event.target.value) })} />
                  <input className="tm-input" type="number" value={field.scale_max} disabled={source.read_only || frozen} aria-label="Scale maximum" onChange={(event) => updateField(field.uid, { scale_max: Number(event.target.value) })} />
                  <input className="tm-input" type="number" value={field.scale_step} disabled={source.read_only || frozen} aria-label="Scale step" onChange={(event) => updateField(field.uid, { scale_step: Number(event.target.value) })} />
                </div>
              ) : null}
              {!source.read_only && !frozen ? (
                <button type="button" className="pcd-btn pcd-btn--secondary" onClick={() => setFields((current) => current.filter((item) => item.uid !== field.uid))}>Remove</button>
              ) : null}
            </div>
          );
        })}
        {errors.newTemplate_fields ? <p className="tm-error" role="alert">{errors.newTemplate_fields}</p> : null}
        {!source.read_only ? (
          <button type="button" className="pcd-btn pcd-btn--secondary" onClick={() => setFields((current) => [...current, { ...source.empty_field, uid: `${source.empty_field.uid}-${current.length}` }])}>Add question</button>
        ) : null}
      </section>
      <div className="pcd-header-actions">
        {source.can_save_draft ? (
          <button type="button" className="pcd-btn pcd-btn--secondary" disabled={save.isPending} onClick={() => save.mutate('draft')}>
            <BusyButton busy={save.isPending && save.variables === 'draft'} idleLabel="Save draft" busyLabel="Saving…" />
          </button>
        ) : null}
        {!source.read_only ? (
          <button type="button" className="pcd-btn pcd-btn--primary" disabled={save.isPending} onClick={() => save.mutate('published')}>
            <BusyButton busy={save.isPending && save.variables === 'published'} idleLabel="Publish" busyLabel="Publishing…" />
          </button>
        ) : null}
      </div>
      <section className="tpl-survey-preview" aria-label="Preview">
        <SurveyForm schema={source.preview} readOnly />
      </section>
    </div>
  );
}
