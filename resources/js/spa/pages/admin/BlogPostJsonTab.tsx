import { useMemo, useState } from 'react';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { ChoiceGroup } from '@/components/common/ChoiceGroup';
import { CodeBlock } from '@/components/common/CodeBlock';
import { Field } from '@/components/common/Field';
import { FileField } from '@/components/common/FileField';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { Text } from '@/components/common/Text';
import { Textarea } from '@/components/common/Textarea';
import { Cluster, Stack } from '@/components/common/layout/layout';
import type { BlogPostFields, BlogPostOptions } from '../../lib/api/admin/blog';
import {
  applyBlogJson,
  blogJsonPrompt,
  blogJsonTemplate,
  missingImageFiles,
  parseBlogJson,
  stripFence,
  type BlogJsonIssue,
} from '../../lib/admin/blogPostJson';
import { toast } from '../../lib/toast/toast';
import { t } from '@/lib/i18n/t';

const IMAGE_TYPES = 'image/jpeg,image/png,image/webp';

function IssueList({ title, issues, tone }: { title: string; issues: BlogJsonIssue[]; tone: 'danger' | 'warning' }) {
  if (issues.length === 0) {
    return null;
  }

  return (
    <Stack gap="2">
      <Text weight="medium" tone={tone}>{title}</Text>
      <ul>
        {issues.map((issue, index) => (
          <li key={`${issue.path}-${index}`}>
            <Text as="span" size="caption" tone={tone}>{issue.path ? `${issue.path}: ${issue.message}` : issue.message}</Text>
          </li>
        ))}
      </ul>
    </Stack>
  );
}

/**
 * The blog editor's "JSON (AI)" tab: the prompt to give an AI, a checked JSON box for its answer, and file pickers for
 * the pictures the JSON describes. Applying merges everything into the same form state the "Form" tab edits, so the
 * post is reviewed and saved the usual way (or saved as a draft straight away).
 */
export function BlogPostJsonTab({
  options,
  form,
  hasCover,
  busy,
  onApply,
}: {
  options: BlogPostOptions | undefined;
  form: BlogPostFields;
  /** The post already has a saved cover picture (or one is picked in the Form tab). */
  hasCover: boolean;
  busy: boolean;
  onApply: (next: BlogPostFields, coverFile: File | null, save: boolean) => void;
}) {
  const [topic, setTopic] = useState('');
  const [text, setText] = useState('');
  const [coverFile, setCoverFile] = useState<File | null>(null);
  const [files, setFiles] = useState<Record<string, File | null>>({});
  const [categoryId, setCategoryId] = useState(form.blog_category_id);
  const [authorId, setAuthorId] = useState(form.blog_author_id);
  const [links, setLinks] = useState<Record<string, string>>({});
  const linkTargets = (options?.related_posts ?? []).filter((post) => post.url);

  const prompt = useMemo(() => blogJsonPrompt(options, topic), [options, topic]);
  const result = useMemo(() => parseBlogJson(text, options), [text, options]);
  const errors = result.issues.filter((issue) => issue.level === 'error');
  const warnings = result.issues.filter((issue) => issue.level === 'warning');
  const draft = result.draft;
  const missing = draft ? missingImageFiles(draft, files) : [];
  const ready = draft !== null && missing.length === 0 && categoryId !== '';

  const copyPrompt = async () => {
    await navigator.clipboard.writeText(prompt);
    toast({ title: t('admin.blog_post_json.prompt_copied'), status: 'success' });
  };

  const format = () => {
    try {
      setText(JSON.stringify(JSON.parse(stripFence(text)), null, 2));
    } catch {
      // The checker already shows where the JSON breaks.
    }
  };

  const apply = (save: boolean) => {
    if (!draft || !ready) {
      return;
    }
    onApply(applyBlogJson(form, draft, files, options?.media_template ?? '', undefined, { categoryId, authorId, links }), coverFile, save);
  };

  return (
    <Stack gap="6">
      <Text tone="muted">{t('admin.blog_post_json.intro')}</Text>

      <Card title={t('admin.blog_post_json.step_prompt')} headerActions={<Button type="button" variant="secondary" size="sm" onClick={() => void copyPrompt()}>{t('admin.blog_post_json.copy_prompt')}</Button>}>
        <Stack gap="3">
          <Field id="post-json-topic" label={t('admin.blog_post_json.topic')} hint={t('admin.blog_post_json.topic_hint')}>
            <Input id="post-json-topic" maxLength={300} value={topic} onChange={(event) => setTopic(event.target.value)} />
          </Field>
          <CodeBlock label={t('admin.blog_post_json.prompt_label')}>{prompt}</CodeBlock>
        </Stack>
      </Card>

      <Card
        title={t('admin.blog_post_json.step_json')}
        headerActions={(
          <Cluster>
            <Button type="button" variant="ghost" size="sm" onClick={() => setText(blogJsonTemplate())}>{t('admin.blog_post_json.insert_template')}</Button>
            <Button type="button" variant="ghost" size="sm" disabled={text.trim() === ''} onClick={format}>{t('admin.blog_post_json.format_json')}</Button>
          </Cluster>
        )}
      >
        <Stack gap="3">
          <Field id="post-json" label={t('admin.blog_post_json.json_label')} hint={t('admin.blog_post_json.json_hint')}>
            <Textarea id="post-json" rows={20} dir="ltr" spellCheck={false} value={text} onChange={(event) => setText(event.target.value)} />
          </Field>
          {text.trim() === '' ? <Text tone="muted" size="caption">{t('admin.blog_post_json.empty')}</Text> : null}
          {draft ? <Text tone="success" size="caption">{t('admin.blog_post_json.valid', { count: Object.keys(draft.fields).length })}</Text> : null}
          <IssueList title={t('admin.blog_post_json.errors_title')} issues={errors} tone="danger" />
          <IssueList title={t('admin.blog_post_json.warnings_title')} issues={warnings} tone="warning" />
        </Stack>
      </Card>

      <Card title={t('admin.blog_post_json.step_files')}>
        <Stack gap="4">
          <Text tone="muted" size="caption">{t('admin.blog_post_json.files_hint')}</Text>
          <Field id="post-json-cover" label={t('admin.blog_post_json.cover_file')} hint={hasCover ? t('admin.blog_post_json.cover_keep') : undefined}>
            <FileField id="post-json-cover" trigger="control" preview emptyLabel={t('admin.blog_post_form.no_file_chosen')} accept={IMAGE_TYPES} onChange={(picked) => setCoverFile(picked[0] ?? null)} />
          </Field>
          {(draft?.images ?? []).map((image) => (
            <Field key={image.key} id={`post-json-image-${image.key}`} label={t('admin.blog_post_json.image_file', { key: image.key })} hint={image.alt} required>
              <FileField id={`post-json-image-${image.key}`} trigger="control" preview emptyLabel={t('admin.blog_post_form.no_file_chosen')} accept={IMAGE_TYPES} onChange={(picked) => setFiles((current) => ({ ...current, [image.key]: picked[0] ?? null }))} />
            </Field>
          ))}
        </Stack>
      </Card>

      <Card title={t('admin.blog_post_json.category_step')}>
        <Stack gap="2">
          <Text tone="muted" size="caption">{t('admin.blog_post_json.category_hint')}</Text>
          <ChoiceGroup
            label={t('admin.blog_post_json.category_step')}
            value={categoryId}
            onChange={setCategoryId}
            options={(options?.categories ?? []).map((category) => ({ value: category.id, label: category.name }))}
          />
        </Stack>
      </Card>

      <Card title={t('admin.blog_post_json.author_step')}>
        <Stack gap="2">
          <Text tone="muted" size="caption">{t('admin.blog_post_json.author_hint')}</Text>
          <ChoiceGroup
            label={t('admin.blog_post_json.author_step')}
            value={authorId}
            onChange={setAuthorId}
            options={[{ value: '', label: t('admin.blog_post_json.no_author') }, ...(options?.authors ?? []).map((author) => ({ value: author.id, label: author.name }))]}
          />
        </Stack>
      </Card>

      {draft && draft.links.length > 0 ? (
        <Card title={t('admin.blog_post_json.links_title')}>
          <Stack gap="3">
            <Text tone="muted" size="caption">{t('admin.blog_post_json.links_hint')}</Text>
            {draft.links.map((link) => (
              <Field key={link.key} id={`post-json-link-${link.key}`} label={t('admin.blog_post_json.link_label', { text: link.text, key: link.key })}>
                <Select id={`post-json-link-${link.key}`} value={links[link.key] ?? ''} onChange={(event) => setLinks((current) => ({ ...current, [link.key]: event.target.value }))}>
                  <option value="">{t('admin.blog_post_json.link_plain_text')}</option>
                  {linkTargets.map((post) => <option key={post.id} value={post.url ?? ''}>{post.name}</option>)}
                </Select>
              </Field>
            ))}
          </Stack>
        </Card>
      ) : null}

      <Card title={t('admin.blog_post_json.step_apply')}>
        <Stack gap="2">
          {draft && missing.length > 0 ? <Text tone="warning" size="caption">{t('admin.blog_post_json.missing_files', { keys: missing.join(', ') })}</Text> : null}
          {draft && categoryId === '' ? <Text tone="warning" size="caption">{t('admin.blog_post_json.pick_a_category')}</Text> : null}
          <Cluster>
            <Button type="button" variant="secondary" disabled={!ready || busy} onClick={() => apply(false)}>{t('admin.blog_post_json.apply_to_form')}</Button>
            <Button type="button" variant="primary" disabled={!ready || busy} busy={busy} busyLabel={t('admin.blog_post_form.saving')} onClick={() => apply(true)}>{t('admin.blog_post_json.apply_and_save')}</Button>
          </Cluster>
        </Stack>
      </Card>
    </Stack>
  );
}
