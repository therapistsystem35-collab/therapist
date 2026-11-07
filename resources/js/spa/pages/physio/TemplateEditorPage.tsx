import { Textarea } from '@/components/common/Textarea';
import { Alert } from '@/components/common/Alert';
import { Card } from '@/components/common/Card';
import { Checkbox } from '@/components/common/Checkbox';
import { Field } from '@/components/common/Field';
import { FormSection } from '@/components/common/FormSection';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { BackLink } from '@/components/common/layout/EntityHeader';
import { Cluster, Stack } from '@/components/common/layout/layout';
import { Select } from '@/components/common/Select';
import { Input } from '@/components/common/Input';
import { Button } from '@/components/common/Button';
import { lazy, Suspense, useMemo, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { Skeleton } from '@/components/common/Skeleton';
import { useSaveTemplateEditor, useTemplateEditor, type TemplateFieldRow as FieldRow } from '@/lib/api/physio/templates';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { Page } from '@/components/common/layout/Page';
import { Tabs } from '@/components/common/Tabs';
import { TemplateResponsesPanel } from './TemplateResponsesPanel';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { ErrorState } from '@/components/common/ErrorState';
import { t } from '@/lib/i18n/t';

/** SurveyJS (~1.3 MB) only renders the preview, so it loads in its own chunk after the editor paints. */
const SurveyForm = lazy(() =>
  import('@/components/common/canvas/survey/SurveyForm').then((m) => ({ default: m.SurveyForm })),
);

export function TemplateEditorPage() {
  const [params, setParams] = useSearchParams();
  const templateId = params.get('template_id') ?? '';
  const editor = useTemplateEditor(templateId);
  const source = editor.data;
  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const [appliesCase, setAppliesCase] = useState(true);
  const [appliesSession, setAppliesSession] = useState(false);
  const [allowsRepeat, setAllowsRepeat] = useState(true);
  const [fields, setFields] = useState<FieldRow[]>([]);
  const [seed, setSeed] = useState('');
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

  const save = useSaveTemplateEditor();
  const errors = save.fieldErrors;
  const saveAs = (publication: 'draft' | 'published') => {
    if (!source) return;
    save.mutate({
      source,
      publication,
      fields: {
        newTemplate_name: name,
        newTemplate_desc: description,
        newTemplate_appliesToCase: appliesCase,
        newTemplate_appliesToSession: appliesSession,
        newTemplate_allowsRepeat: allowsRepeat,
        newTemplate_fields: fields,
      },
    }, {
      onSuccess: (saved) => {
        if (saved.id && saved.id !== templateId) {
          setParams({ template_id: saved.id }, { replace: true });
        }
      },
    });
  };

  const locked = useMemo(() => new Set(source?.locked_field_ids ?? []), [source?.locked_field_ids]);
  const editorTitle = source?.id ? t('physio.template_editor_page.edit_template') : t('physio.template_editor_page.create_template');
  usePageMeta({
    title: editorTitle,
    breadcrumbs: [
      { url: '/physio-dashboard/templates', label: t('physio.templates.templates') },
      { url: null, label: editorTitle },
    ],
  });

  if (editor.isError && !source) {
    return (
      <Page>
        <PageHeader title={t('physio.template_editor_page.template')} />
        <ErrorState onRetry={() => void editor.refetch()} retrying={editor.isFetching} />
      </Page>
    );
  }

  if (editor.isLoading || !source) {
    return (
      <Page>
        <BackLink to="/physio-dashboard/templates" label={t('physio.template_editor_page.back_to_templates')} />
        <PageSkeleton variant="form" />
      </Page>
    );
  }

  function updateField(uid: string, patch: Partial<FieldRow>) {
    setFields((current) => current.map((field) => (field.uid === uid ? { ...field, ...patch } : field)));
  }

  const readOnly = source.read_only;

  return (
    <Page>
      <BackLink to={source.links.library} label={t('physio.template_editor_page.back_to_templates')} />
      <PageHeader title={editorTitle} subtitle={`${source.status_label}${readOnly ? t('physio.template_editor_page.read_only') : ''}`} />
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
        <Stack gap="6">
          {errors.newTemplate_name ? <Alert tone="danger">{errors.newTemplate_name}</Alert> : null}
          <FormSection title={t('physio.template_editor_page.name')} columns={2}>
            <Field id="tpl-name" label={t('physio.template_editor_page.name')}>
              <Input id="tpl-name" value={name} disabled={readOnly} onChange={(event) => setName(event.target.value)} />
            </Field>
            <Field id="tpl-desc" label={t('physio.template_editor_page.description')} full>
              <Textarea id="tpl-desc" value={description} disabled={readOnly} onChange={(event) => setDescription(event.target.value)} />
            </Field>
            <Checkbox checked={appliesCase} disabled={readOnly} onCheckedChange={(checked) => setAppliesCase(checked)} label={t('physio.template_editor_page.case')} />
            <Checkbox checked={appliesSession} disabled={readOnly} onCheckedChange={(checked) => setAppliesSession(checked)} label={t('physio.template_editor_page.session')} />
            <Checkbox checked={allowsRepeat} disabled={readOnly} onCheckedChange={(checked) => setAllowsRepeat(checked)} label={t('physio.template_editor_page.allow_repeat')} />
            {errors.newTemplate_appliesToCase ? <Alert tone="danger">{errors.newTemplate_appliesToCase}</Alert> : null}
          </FormSection>

          <section aria-label={t('physio.template_editor_page.questions')}>
            <Stack gap="3">
              {fields.map((field) => {
                const frozen = field.id !== null && locked.has(field.id);
                return (
                  <Card key={field.uid}>
                    <Stack gap="3">
                      <Field id={`q-${field.uid}-label`} label={t('physio.template_editor_page.question')}>
                        <Input id={`q-${field.uid}-label`} value={field.label} disabled={readOnly} onChange={(event) => updateField(field.uid, { label: event.target.value })} />
                      </Field>
                      <Field id={`q-${field.uid}-type`} label={t('physio.template_editor_page.type')}>
                        <Select id={`q-${field.uid}-type`} value={field.type} disabled={readOnly || frozen} onChange={(event) => updateField(field.uid, { type: event.target.value })}>
                          {source.type_options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                        </Select>
                      </Field>
                      <Checkbox checked={field.required} disabled={readOnly} onCheckedChange={(checked) => updateField(field.uid, { required: checked })} label={t('physio.template_editor_page.required')} />
                      {source.option_types.includes(field.type) ? (
                        <Field id={`q-${field.uid}-options`} label={t('physio.template_editor_page.options')}>
                          <Input id={`q-${field.uid}-options`} value={field.options.join(', ')} disabled={readOnly || frozen} onChange={(event) => updateField(field.uid, { options: event.target.value.split(',').map((item) => item.trim()).filter((item) => item !== '') })} />
                        </Field>
                      ) : null}
                      {field.type === source.scale_type ? (
                        <Cluster>
                          <Field id={`q-${field.uid}-min`} label={t('physio.template_editor_page.scale_minimum')}>
                            <Input id={`q-${field.uid}-min`} type="number" value={field.scale_min} disabled={readOnly || frozen} onChange={(event) => updateField(field.uid, { scale_min: Number(event.target.value) })} />
                          </Field>
                          <Field id={`q-${field.uid}-max`} label={t('physio.template_editor_page.scale_maximum')}>
                            <Input id={`q-${field.uid}-max`} type="number" value={field.scale_max} disabled={readOnly || frozen} onChange={(event) => updateField(field.uid, { scale_max: Number(event.target.value) })} />
                          </Field>
                          <Field id={`q-${field.uid}-step`} label={t('physio.template_editor_page.scale_step')}>
                            <Input id={`q-${field.uid}-step`} type="number" value={field.scale_step} disabled={readOnly || frozen} onChange={(event) => updateField(field.uid, { scale_step: Number(event.target.value) })} />
                          </Field>
                        </Cluster>
                      ) : null}
                      {!readOnly && !frozen ? (
                        <div>
                          <Button variant="secondary" type="button" onClick={() => setFields((current) => current.filter((item) => item.uid !== field.uid))}>{t('physio.template_editor_page.remove')}</Button>
                        </div>
                      ) : null}
                    </Stack>
                  </Card>
                );
              })}
              {errors.newTemplate_fields ? <Alert tone="danger">{errors.newTemplate_fields}</Alert> : null}
              {!readOnly ? (
                <div>
                  <Button variant="secondary" type="button" onClick={() => setFields((current) => [...current, { ...source.empty_field, uid: `${source.empty_field.uid}-${current.length}` }])}>{t('physio.template_editor_page.add_question')}</Button>
                </div>
              ) : null}
            </Stack>
          </section>

          <Cluster>
            {source.can_save_draft ? (
              <Button variant="secondary" type="button" disabled={save.isPending} onClick={() => saveAs('draft')} busy={save.isPending && save.variables?.publication === 'draft'} busyLabel={t('physio.template_editor_page.saving')}>{t('physio.template_editor_page.save_draft')}</Button>
            ) : null}
            {!readOnly ? (
              <Button variant="primary" type="button" disabled={save.isPending} onClick={() => saveAs('published')} busy={save.isPending && save.variables?.publication === 'published'} busyLabel={t('physio.template_editor_page.publishing')}>{t('physio.template_editor_page.publish')}</Button>
            ) : null}
          </Cluster>

          <section aria-label={t('physio.template_editor_page.preview')}>
            <Suspense fallback={<Skeleton width="lg" />}>
              <SurveyForm schema={source.preview} readOnly />
            </Suspense>
          </section>
        </Stack>
      </div>
    </Page>
  );
}
