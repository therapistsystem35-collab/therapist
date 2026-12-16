import { useReadOnly } from '@/components/common/readOnly';
import { lazy, Suspense, useCallback, useEffect, useMemo, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { Alert } from '@/components/common/Alert';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { Skeleton } from '@/components/common/Skeleton';
import { Tabs } from '@/components/common/Tabs';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import {
  FormBuilder,
  FormBuilderColumn,
  FormBuilderPanel,
  FormSettingRow,
  formQuestionInputId,
  newFormQuestionUid,
  splitQuestionErrors,
  type FormBuilderTypes,
} from '@/components/common/canvas/form-builder';
import {
  useSaveTemplateEditor,
  useTemplateEditor,
  useTemplatePreview,
  type TemplateEditor,
  type TemplateFieldRow as FieldRow,
  type TemplatePublication,
} from '@/lib/api/physio/templates';
import { t } from '@/lib/i18n/t';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { TemplateResponsesPanel } from './TemplateResponsesPanel';

/** SurveyJS (~1.3 MB) only renders the preview, so it loads in its own chunk when the Preview tab opens. */
const SurveyForm = lazy(() =>
  import('@/components/common/canvas/survey/SurveyForm').then((m) => ({ default: m.SurveyForm })),
);

type EditorTab = 'questions' | 'preview' | 'settings' | 'responses';

type Draft = {
  name: string;
  description: string;
  appliesCase: boolean;
  appliesSession: boolean;
  allowsRepeat: boolean;
  fields: FieldRow[];
};

const draftOf = (source: TemplateEditor): Draft => ({
  name: source.newTemplate_name,
  description: source.newTemplate_desc ?? '',
  appliesCase: source.newTemplate_appliesToCase,
  appliesSession: source.newTemplate_appliesToSession,
  allowsRepeat: source.newTemplate_allowsRepeat,
  fields: source.newTemplate_fields,
});

/** What a save would send: the uid is client-only, so a moved or edited row counts, a re-keyed one does not. */
const snapshot = (draft: Draft) => JSON.stringify({ ...draft, fields: draft.fields.map(({ uid: _uid, ...row }) => row) });

/**
 * The physio template editor: a Google Forms style builder (questions), the form as a patient sees it
 * (preview, from the unsaved rows), where the template is used (settings), and its answers (responses).
 * Ctrl+S saves in the current state; leaving with unsaved changes asks first.
 */
const FIELD_TYPES = ['text', 'number', 'textarea', 'select', 'boolean', 'date', 'multiselect', 'scale', 'section', 'grid'];

/** A TemplateFieldType value as the builder's type-menu label; an unknown value keeps the label the server sent. */
const fieldTypeLabel = (value: string, fallback: string): string => (FIELD_TYPES.includes(value) ? t(`physio.template_editor_page.field_type_${value}`) : fallback);

/** The template's publication status ("draft", "published") as the Templates list words it; anything else keeps the server label. */
const statusText = (status: string, fallback: string): string => (status === 'draft' || status === 'published' ? t(`physio.templates.${status}`) : fallback);

export function TemplateEditorPage() {
  const [params, setParams] = useSearchParams();
  const templateId = params.get('template_id') ?? '';
  const editor = useTemplateEditor(templateId);
  const source = editor.data;
  const [draft, setDraft] = useState<Draft | null>(null);
  const [baseline, setBaseline] = useState('');
  const [seededFrom, setSeededFrom] = useState<TemplateEditor | null>(null);
  const [tab, setTab] = useState<EditorTab>('questions');
  const dirty = draft !== null && snapshot(draft) !== baseline;

  const reseed = useCallback((next: TemplateEditor) => {
    const fresh = draftOf(next);
    setSeededFrom(next);
    setDraft(fresh);
    setBaseline(snapshot(fresh));
  }, []);

  // The first load seeds the draft. A later refetch only replaces it while nothing is unsaved, so a
  // background refresh never wipes edits; a save reseeds from its own answer (onSuccess below).
  if (source && source !== seededFrom && (draft === null || !dirty)) {
    reseed(source);
  }

  const save = useSaveTemplateEditor();
  const errors = save.fieldErrors;
  // A template that cannot be edited and an account that is read only lock the editor the same way.
  const accountLocked = useReadOnly();
  const readOnly = (source?.read_only ?? true) || accountLocked;
  const status = source?.status ?? 'draft';
  const published = status === 'published';

  const saveAs = useCallback((publication: TemplatePublication) => {
    if (!source || draft === null || save.isPending) return;
    save.mutate({
      source,
      publication,
      fields: {
        newTemplate_name: draft.name,
        newTemplate_desc: draft.description,
        newTemplate_appliesToCase: draft.appliesCase,
        newTemplate_appliesToSession: draft.appliesSession,
        newTemplate_allowsRepeat: draft.allowsRepeat,
        newTemplate_fields: draft.fields,
      },
    }, {
      onSuccess: (saved) => {
        reseed(saved);
        if (saved.id && saved.id !== templateId) {
          setParams({ template_id: saved.id }, { replace: true });
        }
      },
    });
  }, [draft, reseed, save, setParams, source, templateId]);

  const byIndex = useMemo(() => splitQuestionErrors(errors, 'newTemplate_fields'), [errors]);
  const settingsError = errors.newTemplate_appliesToCase ?? errors.template_applies_to;
  const formError = errors.template ?? errors.status;

  // A failed save opens the tab that holds the problem and puts the cursor on the first bad question.
  useEffect(() => {
    if (settingsError !== undefined) {
      setTab('settings');
      return;
    }
    const first = Object.keys(byIndex).map(Number).sort((a, b) => a - b)[0];
    if (first === undefined || draft === null) return;
    setTab('questions');
    const uid = draft.fields[first]?.uid;
    if (uid !== undefined) requestAnimationFrame(() => document.getElementById(formQuestionInputId(uid))?.focus());
    // Only a new error bag moves the cursor, not each keystroke after it.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [byIndex, settingsError]);

  // Ctrl+S / Cmd+S keeps the template in its state: a draft stays a draft, a published one is updated.
  useEffect(() => {
    if (readOnly) return undefined;
    const onKey = (event: KeyboardEvent) => {
      if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
        event.preventDefault();
        saveAs(published ? 'published' : 'draft');
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [published, readOnly, saveAs]);

  useEffect(() => {
    if (!dirty) return undefined;
    const onLeave = (event: BeforeUnloadEvent) => {
      event.preventDefault();
    };
    window.addEventListener('beforeunload', onLeave);
    return () => window.removeEventListener('beforeunload', onLeave);
  }, [dirty]);

  const preview = useTemplatePreview(draft?.name ?? '', draft?.fields ?? [], tab === 'preview' && draft !== null);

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

  if (editor.isLoading || !source || draft === null) {
    return (
      <Page>
        <PageSkeleton variant="form" />
      </Page>
    );
  }

  const update = (patch: Partial<Draft>) => setDraft((current) => (current === null ? current : { ...current, ...patch }));
  const locked = new Set(source.locked_field_ids);
  const types: FormBuilderTypes = {
    options: source.type_options.map((option) => ({ ...option, label: fieldTypeLabel(option.value, option.label) })),
    choice: source.option_types,
    multiChoice: 'multiselect',
    scale: source.scale_type,
    section: source.section_type,
    text: 'text',
    textarea: 'textarea',
    number: 'number',
    date: 'date',
    boolean: 'boolean',
  };
  const questionCount = draft.fields.filter((row) => row.type !== source.section_type && row.archived !== true).length;

  const actions = readOnly ? null : (
    <>
      {source.can_save_draft ? (
        <Button writes
          variant="secondary"
          disabled={save.isPending}
          busy={save.isPending && save.variables?.publication === 'draft'}
          busyLabel={t('physio.template_editor_page.saving')}
          onClick={() => saveAs('draft')}
        >
          {published ? t('physio.template_editor_page.move_to_draft') : t('physio.template_editor_page.save_draft')}
        </Button>
      ) : null}
      <Button writes
        variant="primary"
        disabled={save.isPending || (published && !dirty)}
        busy={save.isPending && save.variables?.publication === 'published'}
        busyLabel={published ? t('physio.template_editor_page.saving') : t('physio.template_editor_page.publishing')}
        onClick={() => saveAs('published')}
      >
        {published ? t('physio.template_editor_page.save_changes') : t('physio.template_editor_page.publish')}
      </Button>
    </>
  );

  const tabs = [
    { id: 'questions', label: t('physio.template_responses.tab_questions'), hint: questionCount > 0 ? String(questionCount) : undefined },
    { id: 'preview', label: t('physio.template_editor_page.preview') },
    { id: 'settings', label: t('physio.template_editor_page.settings') },
    ...(source.id ? [{ id: 'responses', label: t('physio.template_responses.tab_responses') }] : []),
  ];

  const panel = (() => {
    if (tab === 'responses' && source.id) return <TemplateResponsesPanel templateId={source.id} />;
    if (tab === 'preview') {
      return (
        <FormBuilderColumn>
          <Alert>{t('physio.template_editor_page.preview_note')}</Alert>
          {preview.isError && preview.data === undefined ? (
            <ErrorState onRetry={() => void preview.refetch()} retrying={preview.isFetching} />
          ) : preview.data === undefined ? (
            <Skeleton width="lg" />
          ) : questionCount === 0 ? (
            <EmptyState title={t('physio.template_editor_page.preview_empty')} description={t('physio.template_editor_page.preview_empty_body')} />
          ) : (
            <FormBuilderPanel>
              <Suspense fallback={<Skeleton width="lg" />}>
                <SurveyForm schema={preview.data} />
              </Suspense>
            </FormBuilderPanel>
          )}
        </FormBuilderColumn>
      );
    }
    if (tab === 'settings') {
      return (
        <FormBuilderColumn>
          {settingsError !== undefined ? <Alert tone="danger">{settingsError}</Alert> : null}
          <FormBuilderPanel title={t('physio.template_editor_page.where_used')} description={t('physio.template_editor_page.where_used_body')}>
            <FormSettingRow
              id="tpl-applies-case"
              title={t('physio.template_editor_page.use_in_cases')}
              description={t('physio.template_editor_page.use_in_cases_body')}
              checked={draft.appliesCase}
              disabled={readOnly}
              onChange={(appliesCase) => update({ appliesCase })}
            />
            <FormSettingRow
              id="tpl-applies-session"
              title={t('physio.template_editor_page.use_in_sessions')}
              description={t('physio.template_editor_page.use_in_sessions_body')}
              checked={draft.appliesSession}
              disabled={readOnly}
              onChange={(appliesSession) => update({ appliesSession })}
            />
          </FormBuilderPanel>
          <FormBuilderPanel title={t('physio.template_editor_page.responses_settings')}>
            <FormSettingRow
              id="tpl-allows-repeat"
              title={t('physio.template_editor_page.allow_repeat_title')}
              description={t('physio.template_editor_page.allow_repeat_body')}
              checked={draft.allowsRepeat}
              disabled={readOnly}
              onChange={(allowsRepeat) => update({ allowsRepeat })}
            />
          </FormBuilderPanel>
        </FormBuilderColumn>
      );
    }
    return (
      <FormBuilder
        title={draft.name}
        description={draft.description}
        onTitleChange={(name) => update({ name })}
        onDescriptionChange={(description) => update({ description })}
        questions={draft.fields}
        onQuestionsChange={(fields) => update({ fields })}
        createQuestion={(type) => ({ ...source.empty_field, uid: newFormQuestionUid(), type, options: [] })}
        types={types}
        scaleBounds={{ min: source.scale_min, max: source.scale_max }}
        lockedIds={locked}
        readOnly={readOnly}
        errors={{ title: errors.newTemplate_name, questions: errors.newTemplate_fields, byIndex }}
      />
    );
  })();

  return (
    <Page>
      <PageHeader
        title={editorTitle}
        meta={(
          <>
            <Badge tone={published ? 'success' : 'neutral'}>{statusText(source.status, source.status_label)}</Badge>
            {readOnly ? <Badge>{t('physio.template_editor_page.read_only_badge')}</Badge> : null}
          </>
        )}
        subtitle={accountLocked ? t('physio.shell_physio_shell.read_only_reason') : readOnly ? t('physio.template_editor_page.read_only_note') : dirty ? t('physio.template_editor_page.unsaved') : t('physio.template_editor_page.saved_shortcut')}
        actions={actions}
      />
      {formError !== undefined ? <Alert tone="danger">{formError}</Alert> : null}
      <Tabs label={t('physio.template_editor_page.template')} value={tab} onChange={(id) => setTab(id as EditorTab)} tabs={tabs}>
        {panel}
      </Tabs>
    </Page>
  );
}
