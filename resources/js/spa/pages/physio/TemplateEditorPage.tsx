import { Textarea } from '@/components/common/Textarea';
import { Checkbox } from '@/components/common/Checkbox';
import { Select } from '@/components/common/Select';
import { Input } from '@/components/common/Input';
import { Button } from '@/components/common/Button';
import { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useSearchParams } from 'react-router-dom';
import { SurveyForm, type SurveySchema } from '@/components/common/canvas/survey/SurveyForm';
import { api } from '../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { Page } from '@/components/common/layout/Page';
import { Tabs } from '@/components/common/Tabs';
import { TemplateResponsesPanel } from './TemplateResponsesPanel';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { ErrorState } from '@/components/common/ErrorState';
import { t } from '@/lib/i18n/t';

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
  const [editorTab, setEditorTab] = useState<'questions' | 'responses'>('questions');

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
  usePageMeta({ title: source?.id ? t('physio.template_editor_page.edit_template') : t('physio.template_editor_page.create_template') });

  if (editor.isError && !source) {
    return (
      <Page>
        <PageHeader title={t('physio.template_editor_page.template')} />
        <ErrorState onRetry={() => void editor.refetch()} retrying={editor.isFetching} />
      </Page>
    );
  }

  if (editor.isLoading || !source) {
    return <p>{t('physio.template_editor_page.loading_template')}</p>;
  }

  function updateField(uid: string, patch: Partial<FieldRow>) {
    setFields((current) => current.map((field) => (field.uid === uid ? { ...field, ...patch } : field)));
  }

  return (
    <Page>
      <PageHeader title={t('physio.template_editor_page.template')} />
      {source.id ? (
        <Tabs
          label={t('physio.template_editor_page.template')}
          value={editorTab}
          onChange={(id) => setEditorTab(id as 'questions' | 'responses')}
          tabs={[
            { id: 'questions', label: t('physio.template_responses.tab_questions') },
            { id: 'responses', label: t('physio.template_responses.tab_responses') },
          ]}
        >
          {editorTab === 'responses' ? <TemplateResponsesPanel templateId={source.id} /> : null}
        </Tabs>
      ) : null}

    <div hidden={editorTab === 'responses'}>
      <header>
        <h1>{source.id ? t('physio.template_editor_page.edit_template') : t('physio.template_editor_page.create_template')}</h1>
        <div>
          <PanelLink to={source.links.library}>{t('physio.template_editor_page.back_to_templates')}</PanelLink>
        </div>
      </header>
      <p>{source.status_label}{source.read_only ? t('physio.template_editor_page.read_only') : ''}</p>
      {errors.newTemplate_name ? <p role="alert">{errors.newTemplate_name}</p> : null}
      <div>
        <label htmlFor="tpl-name">{t('physio.template_editor_page.name')}</label>
        <Input id="tpl-name" value={name} disabled={source.read_only} onChange={(event) => setName(event.target.value)} />
        <label htmlFor="tpl-desc">{t('physio.template_editor_page.description')}</label>
        <Textarea id="tpl-desc" value={description} disabled={source.read_only} onChange={(event) => setDescription(event.target.value)} />
        <label><Checkbox checked={appliesCase} disabled={source.read_only} onCheckedChange={(checked) => setAppliesCase(checked)} />{t('physio.template_editor_page.case')}</label>
        <label><Checkbox checked={appliesSession} disabled={source.read_only} onCheckedChange={(checked) => setAppliesSession(checked)} />{t('physio.template_editor_page.session')}</label>
        <label><Checkbox checked={allowsRepeat} disabled={source.read_only} onCheckedChange={(checked) => setAllowsRepeat(checked)} />{t('physio.template_editor_page.allow_repeat')}</label>
        {errors.newTemplate_appliesToCase ? <p role="alert">{errors.newTemplate_appliesToCase}</p> : null}
      </div>
      <section aria-label={t('physio.template_editor_page.questions')}>
        {fields.map((field) => {
          const frozen = field.id !== null && locked.has(field.id);
          return (
            <div key={field.uid}>
              <Input value={field.label} disabled={source.read_only} aria-label={t('physio.template_editor_page.question')} onChange={(event) => updateField(field.uid, { label: event.target.value })} />
              <Select value={field.type} disabled={source.read_only || frozen} aria-label={t('physio.template_editor_page.type')} onChange={(event) => updateField(field.uid, { type: event.target.value })}>
                {source.type_options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
              </Select>
              <label><Checkbox checked={field.required} disabled={source.read_only} onCheckedChange={(checked) => updateField(field.uid, { required: checked })} />{t('physio.template_editor_page.required')}</label>
              {source.option_types.includes(field.type) ? (
                <Input value={field.options.join(', ')} disabled={source.read_only || frozen} aria-label={t('physio.template_editor_page.options')} onChange={(event) => updateField(field.uid, { options: event.target.value.split(',').map((item) => item.trim()).filter((item) => item !== '') })} />
              ) : null}
              {field.type === source.scale_type ? (
                <div>
                  <Input type="number" value={field.scale_min} disabled={source.read_only || frozen} aria-label={t('physio.template_editor_page.scale_minimum')} onChange={(event) => updateField(field.uid, { scale_min: Number(event.target.value) })} />
                  <Input type="number" value={field.scale_max} disabled={source.read_only || frozen} aria-label={t('physio.template_editor_page.scale_maximum')} onChange={(event) => updateField(field.uid, { scale_max: Number(event.target.value) })} />
                  <Input type="number" value={field.scale_step} disabled={source.read_only || frozen} aria-label={t('physio.template_editor_page.scale_step')} onChange={(event) => updateField(field.uid, { scale_step: Number(event.target.value) })} />
                </div>
              ) : null}
              {!source.read_only && !frozen ? (
                <Button variant="secondary" type="button" onClick={() => setFields((current) => current.filter((item) => item.uid !== field.uid))}>{t('physio.template_editor_page.remove')}</Button>
              ) : null}
            </div>
          );
        })}
        {errors.newTemplate_fields ? <p role="alert">{errors.newTemplate_fields}</p> : null}
        {!source.read_only ? (
          <Button variant="secondary" type="button" onClick={() => setFields((current) => [...current, { ...source.empty_field, uid: `${source.empty_field.uid}-${current.length}` }])}>{t('physio.template_editor_page.add_question')}</Button>
        ) : null}
      </section>
      <div>
        {source.can_save_draft ? (
          <Button variant="secondary" type="button" disabled={save.isPending} onClick={() => save.mutate('draft')} busy={save.isPending && save.variables === 'draft'} busyLabel={t('physio.template_editor_page.saving')}>{t('physio.template_editor_page.save_draft')}</Button>
        ) : null}
        {!source.read_only ? (
          <Button variant="primary" type="button" disabled={save.isPending} onClick={() => save.mutate('published')} busy={save.isPending && save.variables === 'published'} busyLabel={t('physio.template_editor_page.publishing')}>{t('physio.template_editor_page.publish')}</Button>
        ) : null}
      </div>
      <section aria-label={t('physio.template_editor_page.preview')}>
        <SurveyForm schema={source.preview} readOnly />
      </section>
    </div>
  
  
    </Page>
  );
}
