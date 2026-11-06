import { ErrorState } from '@/components/common/ErrorState';
import { useMemo, useState, type FormEvent } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { Switch } from '@/components/common/Switch';
import { Textarea } from '@/components/common/Textarea';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { SectionOverlay } from '@/components/common/loading/SectionOverlay';
import { Badge } from '@/components/common/Badge';
import { Button, ButtonLink } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DescriptionList } from '@/components/common/DescriptionList';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import {
  useBlogPost,
  useBlogPostOptions,
  useDeleteBlogPost,
  useImportBlogArticle,
  useSaveBlogPost,
  useUnpublishBlogPost,
  type BlogFaq as Faq,
  type BlogPostFields as PostForm,
  type BlogPostIntent,
} from '../../lib/api/admin/blog';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { t } from '@/lib/i18n/t';

const EMPTY: PostForm = {
  uuid: '',
  translation_group_id: '',
  locale: 'en',
  blog_category_id: '',
  title: '',
  slug: '',
  slug_locked: false,
  excerpt: '',
  summary: '',
  body: '',
  faqs: [],
  reviewer_name: '',
  reviewer_credentials: '',
  meta_title: '',
  meta_description: '',
  hide_from_search: false,
  status: 'Draft',
  published_at: null,
  content_updated_at: null,
  featured_existing: false,
  featured_alt: '',
  featured_url: null,
  inline_images: [],
  view_url: null,
  preview_url: null,
};

/**
 * Write / edit a blog post. Layout uses blog-form so the publish card sits in the sidebar.
 * The body is Markdown in a textarea; there is no rich-text editor yet.
 */
export function BlogPostFormPage() {
  const { postId } = useParams();
  const editing = Boolean(postId);
  usePageMeta({
    title: editing ? t('admin.blog_post_form.edit_post') : t('admin.blog_post_form.write_a_post'),
    breadcrumbs: [{ url: '/admin-dashboard/blog-posts', label: t('admin.blog_post_form.blog_posts') }, { url: null, label: editing ? t('admin.blog_post_form.edit') : t('admin.blog_post_form.write') }],
  });
  const navigate = useNavigate();
  const existing = useBlogPost(postId ?? '');
  const createdOptions = useBlogPostOptions(!editing);
  const options = existing.data?.options ?? createdOptions.data;
  const [form, setForm] = useState<PostForm>(EMPTY);
  const [featuredFile, setFeaturedFile] = useState<File | null>(null);
  const [replacing, setReplacing] = useState(false);
  const [confirm, setConfirm] = useState<'publish' | 'unpublish' | 'delete' | null>(null);
  const [ready, setReady] = useState(!editing);

  const [formSource, setFormSource] = useState<typeof existing.data>(undefined);
  if (existing.data !== formSource) {
    setFormSource(existing.data);
    if (existing.data) {
      setForm({ ...EMPTY, ...existing.data.data, faqs: existing.data.data.faqs ?? [], inline_images: existing.data.data.inline_images ?? [] });
      setReady(true);
    }
  }

  const patch = (partial: Partial<PostForm>) => setForm((current) => ({ ...current, ...partial }));

  const words = (form.body || '').trim() === '' ? 0 : form.body.trim().split(/\s+/).length;
  const readingTime = Math.max(1, Math.ceil(words / 200));
  const missing = useMemo(() => {
    const done: Record<string, boolean> = {
      title: form.title.trim() !== '',
      body: form.body.trim() !== '',
      category: form.blog_category_id !== '',
      featured_image: (form.featured_existing || featuredFile !== null) && form.featured_alt.trim() !== '',
    };
    return (options?.checklist ?? []).filter((item) => !done[item.key]);
  }, [form, featuredFile, options]);
  const hint = missing.length ? `Still needed: ${missing.map((item) => item.label.toLowerCase()).join(', ')}.` : 'Everything is ready to publish.';
  const published = form.status === 'Published';

  const save = useSaveBlogPost(postId ?? '');
  const unpublish = useUnpublishBlogPost(postId ?? '');
  const remove = useDeleteBlogPost(postId ?? '');
  const errors = save.fieldErrors;

  /** An update refreshes the post query, which reloads the form from the server. */
  const submitPost = (intent: BlogPostIntent) => save.mutate({ intent, fields: form, featuredFile, replacing }, {
    onSettled: () => setConfirm(null),
    onSuccess: (payload) => {
      setFeaturedFile(null);
      setReplacing(false);
      if (!editing && 'id' in payload.data) {
        navigate(`/admin-dashboard/blog-posts/${encodeURIComponent(payload.data.id)}/edit`);
      }
    },
  });

  const unpublishPost = () => unpublish.mutate(undefined, { onSettled: () => setConfirm(null) });
  const removePost = () => remove.mutate(undefined, { onSuccess: () => navigate('/admin-dashboard/blog-posts') });

  const importer = useFormModal(useImportBlogArticle(), {
    empty: () => ({ markdown: '' }),
    variables: (fields) => fields.markdown,
    onSaved: ({ values }) => {
      patch({
        title: String(values.title ?? form.title),
        slug: String(values.slug ?? form.slug),
        locale: String(values.locale ?? form.locale),
        excerpt: String(values.excerpt ?? form.excerpt),
        summary: String(values.summary ?? form.summary),
        body: String(values.body ?? form.body),
        meta_title: String(values.meta_title ?? form.meta_title),
        meta_description: String(values.meta_description ?? form.meta_description),
        reviewer_name: String(values.reviewer_name ?? form.reviewer_name),
        reviewer_credentials: String(values.reviewer_credentials ?? form.reviewer_credentials),
        blog_category_id: String(values.blog_category_id ?? form.blog_category_id),
        featured_alt: form.featured_alt || String(values.title ?? ''),
        faqs: Array.isArray(values.faqs) ? values.faqs as Faq[] : form.faqs,
      });
    },
  });

  const source = editing ? existing : createdOptions;
  if (source.isError && source.data === undefined) {
    return <Page><ErrorState onRetry={() => void source.refetch()} retrying={source.isFetching} /></Page>;
  }

  if ((editing && !ready) || (!editing && createdOptions.isPending)) {
    return <Page><SectionOverlay show message={t('admin.blog_post_form.loading_post')} /></Page>;
  }

  const host = options?.host ?? '';
  const slugPreview = `${host}/${form.locale || 'en'}/blog/${form.slug || 'your-slug'}`;
  const filled = ['slug', 'excerpt', 'summary', 'faqs', 'inline_images', 'meta_title', 'meta_description', 'hide_from_search', 'reviewer_name', 'reviewer_credentials']
    .filter((key) => {
      const value = form[key as keyof PostForm];
      if (Array.isArray(value)) {
        return value.length > 0;
      }
      if (typeof value === 'boolean') {
        return value;
      }
      return Boolean(value);
    }).length;

  const confirmTitles = {
    delete: t('admin.blog_post_form.permanently_delete_post'),
    unpublish: t('admin.blog_post_form.return_this_post_to_draft'),
    publish: t('admin.blog_post_form.publish_this_post_now'),
  };

  return (
    <Page>
      <PageHeader
        title={editing ? t('admin.blog_post_form.edit_post') : t('admin.blog_post_form.write_a_post')}
        subtitle={t('admin.blog_post_form.write_in_markdown_add_pictures_from_the_inline')}
        actions={(
          <span className="flex flex-wrap items-center gap-2">
            <Button type="button" variant="secondary" onClick={() => importer.openWith()}>{t('admin.blog_post_form.import_article')}</Button>
            <ButtonLink to="/admin-dashboard/blog-posts" variant="secondary">{t('admin.blog_post_form.back_to_posts')}</ButtonLink>
          </span>
        )}
      />
      <form className="flex flex-col gap-4" onSubmit={(event: FormEvent) => { event.preventDefault(); submitPost(published ? 'save' : 'draft'); }}>
        <div className="flex flex-col gap-4">
          <Card title={t('admin.blog_post_form.publish')}>
            <div className="flex flex-col gap-3">
              <div className="flex flex-wrap items-center gap-2">
                <Badge tone={published ? 'success' : 'neutral'}>{published ? t('admin.blog_post_form.published') : t('admin.blog_post_form.draft')}</Badge>
                <span>{readingTime}{t('admin.blog_post_form.min_read')}</span>
              </div>
              <DescriptionList
                items={[
                  { label: t('admin.blog_post_form.first_published'), value: form.published_at ?? 'Not published yet' },
                  { label: t('admin.blog_post_form.content_updated'), value: form.content_updated_at ?? (published ? 'Not changed since publishing' : '—') },
                ]}
              />
              {!published ? (
                <div className="flex flex-col gap-2">
                  <p id="post-checklist-title">{t('admin.blog_post_form.before_you_publish')}</p>
                  <ul aria-labelledby="post-checklist-title">
                    {(options?.checklist ?? []).map((item) => {
                      const done = !missing.some((missingItem) => missingItem.key === item.key);
                      return <li key={item.key}>{done ? '✓' : '○'} {item.label}</li>;
                    })}
                  </ul>
                </div>
              ) : null}
              <div className="flex flex-col gap-2">
                {published ? (
                  <>
                    <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel={t('admin.blog_post_form.saving')}>{t('admin.blog_post_form.update')}</Button>
                    <Button type="button" variant="secondary" onClick={() => setConfirm('unpublish')}>{t('admin.blog_post_form.unpublish')}</Button>
                  </>
                ) : (
                  <>
                    <Button variant="secondary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel={t('admin.blog_post_form.saving')}>{t('admin.blog_post_form.save_draft')}</Button>
                    <Button type="button" variant="primary" disabled={missing.length > 0 || save.isPending} aria-describedby={missing.length ? 'post-publish-hint' : undefined} onClick={() => setConfirm('publish')}>{t('admin.blog_post_form.publish')}</Button>
                    {missing.length > 0 ? <p id="post-publish-hint">{hint}</p> : null}
                  </>
                )}
                {editing && form.view_url ? <a href={form.view_url} target="_blank" rel="noreferrer">{t('admin.blog_post_form.view_on_site')}</a> : null}
                {editing && form.preview_url ? <a href={form.preview_url} target="_blank" rel="noreferrer">{t('admin.blog_post_form.preview')}</a> : null}
                {!editing ? <p>{t('admin.blog_post_form.save_the_draft_once_to_unlock_preview')}</p> : null}
              </div>
            </div>
          </Card>
        </div>

        <div className="flex flex-col gap-4 min-w-0 w-full">
          <Field id="post-title" label={t('admin.blog_post_form.title')} required error={errors['data.title']}>
            <Input id="post-title" invalid={Boolean(errors['data.title'])} required maxLength={255} dir={form.locale === 'ar' ? 'rtl' : 'ltr'} value={form.title} onChange={(event) => patch({ title: event.target.value, featured_alt: form.featured_alt || event.target.value })} />
          </Field>

          <Card title={t('admin.blog_post_form.cover_image')} subtitle={t('admin.blog_post_form.shown_at_the_top_of_the_article_on')}>
            <div className="flex flex-col gap-3">
              {form.featured_existing && !replacing && form.featured_url ? (
                <div className="flex flex-col gap-2">
                  <img src={form.featured_url} alt={form.featured_alt} />
                  <span className="flex items-center gap-2">
                    <Button type="button" variant="secondary" onClick={() => setReplacing(true)}>{t('admin.blog_post_form.replace')}</Button>
                    <Button type="button" variant="secondary" onClick={() => patch({ featured_existing: false, featured_alt: '', featured_url: null })}>{t('admin.blog_post_form.remove')}</Button>
                  </span>
                </div>
              ) : null}
              {(!form.featured_existing || replacing) ? (
                <Input type="file" accept="image/jpeg,image/png,image/webp" aria-label={t('admin.blog_post_form.image')} onChange={(event) => setFeaturedFile(event.target.files?.[0] ?? null)} />
              ) : null}
              <p>{t('admin.blog_post_form.jpeg_png_or_webp_up_to_8_mb_and_6000_pixels')}</p>
              <Field id="post-alt" label={t('admin.blog_post_form.alt_text')} hint={t('admin.blog_post_form.describe_the_picture_for_readers_who_cannot_see')} error={errors['data.featured_alt'] || errors['data.featured_image']}>
                <Input id="post-alt" invalid={Boolean(errors['data.featured_alt'])} maxLength={125} dir={form.locale === 'ar' ? 'rtl' : 'ltr'} value={form.featured_alt} onChange={(event) => patch({ featured_alt: event.target.value })} />
              </Field>
            </div>
          </Card>

          <Card title={t('admin.blog_post_form.body')} subtitle={t('admin.blog_post_form.write_in_markdown_add_pictures_from_the_inline')}>
            <Field id="post-body" label={t('admin.blog_post_form.body')} required error={errors['data.body']} hint={t('admin.blog_post_form.markdown_only_raw_html_and_unsafe_links_are')}>
              <Textarea id="post-body" required rows={6} dir={form.locale === 'ar' ? 'rtl' : 'ltr'} aria-label={t('admin.blog_post_form.body')} value={form.body} onChange={(event) => patch({ body: event.target.value })} />
            </Field>
          </Card>

          <Card title={t('admin.blog_post_form.category')}>
            <div className="flex flex-col gap-2">
              <div className="flex flex-wrap gap-2" role="group" aria-label={t('admin.blog_post_form.category')}>
                {(options?.categories ?? []).map((category) => (
                  <Button key={category.id} type="button" variant={form.blog_category_id === category.id ? 'primary' : 'secondary'} aria-pressed={form.blog_category_id === category.id} onClick={() => patch({ blog_category_id: category.id })}>{category.name}</Button>
                ))}
              </div>
              {errors['data.blog_category_id'] ? <p>{errors['data.blog_category_id']}</p> : null}
              <PanelLink to="/admin-dashboard/blog-categories/create">{t('admin.blog_post_form.new_category')}</PanelLink>
            </div>
          </Card>

          <details>
            <summary>{t('admin.blog_post_form.more_options')}{filled}{t('admin.blog_post_form.filled')}</summary>
            <div className="flex flex-col gap-3">
              <p>{t('admin.blog_post_form.optional_publishing_translation_search_image')}</p>
              <Field id="post-slug" label={t('admin.blog_post_form.slug')} hint={t('admin.blog_post_form.permanent_after_the_post_has_been_published')}>
                <Input id="post-slug" dir="ltr" maxLength={200} readOnly={form.slug_locked} value={form.slug} onChange={(event) => patch({ slug: event.target.value })} />
              </Field>
              <p dir="ltr">{slugPreview}</p>
              {options?.arabic_enabled ? (
                <Field id="post-locale" label={t('admin.blog_post_form.language')}>
                  <Select id="post-locale" value={form.locale} onChange={(event) => patch({ locale: event.target.value })}>
                    <option value="en">{t('admin.blog_post_form.english')}</option>
                    <option value="ar">{t('admin.blog_post_form.arabic')}</option>
                  </Select>
                </Field>
              ) : null}
              <Field id="post-excerpt" label={t('admin.blog_post_form.excerpt')} hint={t('admin.blog_post_form.optional_if_empty_the_first_plain_text_sentences')}>
                <Textarea id="post-excerpt" rows={3} dir={form.locale === 'ar' ? 'rtl' : 'ltr'} value={form.excerpt} onChange={(event) => patch({ excerpt: event.target.value })} />
              </Field>
              <Field id="post-summary" label={t('admin.blog_post_form.quick_answer')} hint={t('admin.blog_post_form.optional_when_used_aim_for_40_to_60')}>
                <Textarea id="post-summary" rows={3} dir={form.locale === 'ar' ? 'rtl' : 'ltr'} value={form.summary} onChange={(event) => patch({ summary: event.target.value })} />
              </Field>
              <h3>{t('admin.blog_post_form.faq')}</h3>
              {form.faqs.map((faq, index) => (
                <div className="flex flex-col gap-2" key={`faq-${index}`}>
                  <Input aria-label={t('admin.blog_post_form.question')} maxLength={255} value={faq.question} onChange={(event) => patch({ faqs: form.faqs.map((item, itemIndex) => itemIndex === index ? { ...item, question: event.target.value } : item) })} />
                  <Textarea aria-label={t('admin.blog_post_form.answer')} rows={3} value={faq.answer} onChange={(event) => patch({ faqs: form.faqs.map((item, itemIndex) => itemIndex === index ? { ...item, answer: event.target.value } : item) })} />
                  <Button type="button" variant="secondary" onClick={() => patch({ faqs: form.faqs.filter((_, itemIndex) => itemIndex !== index) })}>{t('admin.blog_post_form.remove_question')}</Button>
                </div>
              ))}
              <Button type="button" variant="secondary" onClick={() => patch({ faqs: [...form.faqs, { question: '', answer: '' }] })}>{t('admin.blog_post_form.add_a_question')}</Button>
              <h3>{t('admin.blog_post_form.inline_images')}</h3>
              <p>{t('admin.blog_post_form.pictures_used_inside_the_article_copy_the')}</p>
              {form.inline_images.map((image, index) => (
                <div className="flex flex-col gap-2" key={image.uuid}>
                  {image.preview ? <img src={image.preview} alt={image.alt} /> : null}
                  {!image.id ? <Input type="file" accept="image/jpeg,image/png,image/webp" aria-label={t('admin.blog_post_form.image')} onChange={(event) => patch({ inline_images: form.inline_images.map((item, itemIndex) => itemIndex === index ? { ...item, file: event.target.files?.[0] ?? null } : item) })} /> : null}
                  <Input aria-label={t('admin.blog_post_form.alt_text')} required maxLength={125} value={image.alt} onChange={(event) => patch({ inline_images: form.inline_images.map((item, itemIndex) => itemIndex === index ? { ...item, alt: event.target.value } : item) })} />
                  <span className="flex items-center gap-2">
                    <Button type="button" variant="secondary" onClick={async () => {
                      const markdownImage = `![${image.alt.replace(/[\]\r\n]/g, '')}](${(options?.media_template ?? '').replace('POST_UUID', form.uuid).replace('IMAGE_UUID', image.uuid)})`;
                      await navigator.clipboard.writeText(markdownImage);
                      toast({ title: t('admin.blog_post_form.markdown_copied'), status: 'success' });
                    }}>{t('admin.blog_post_form.copy_markdown')}</Button>
                    <Button type="button" variant="danger" onClick={() => patch({ inline_images: form.inline_images.filter((_, itemIndex) => itemIndex !== index) })}>{t('admin.blog_post_form.delete_image')}</Button>
                  </span>
                </div>
              ))}
              <Button type="button" variant="secondary" onClick={() => patch({ inline_images: [...form.inline_images, { uuid: crypto.randomUUID(), alt: '' }] })}>{t('admin.blog_post_form.add_an_inline_image')}</Button>
              <h3>{t('admin.blog_post_form.seo')}</h3>
              <Field id="post-meta-title" label={t('admin.blog_post_form.meta_title')}>
                <Input id="post-meta-title" maxLength={60} placeholder={form.title || t('admin.blog_post_form.uses_the_post_title')} value={form.meta_title} onChange={(event) => patch({ meta_title: event.target.value })} />
              </Field>
              <Field id="post-meta-description" label={t('admin.blog_post_form.meta_description')}>
                <Textarea id="post-meta-description" maxLength={320} rows={3} placeholder={form.excerpt || t('admin.blog_post_form.uses_the_post_excerpt')} value={form.meta_description} onChange={(event) => patch({ meta_description: event.target.value })} />
              </Field>
              <div className="flex flex-col gap-1">
                <p>{t('admin.blog_post_form.search_preview')}</p>
                <p dir="ltr">{slugPreview}</p>
                <p>{form.meta_title || form.title || t('admin.blog_post_form.uses_the_post_title')}</p>
                <p>{form.meta_description || form.excerpt || t('admin.blog_post_form.uses_the_post_excerpt')}</p>
              </div>
              <Field id="post-noindex" label={t('admin.blog_post_form.hide_from_search_engines')} hint={t('admin.blog_post_form.adds_a_noindex_tag_so_search_engines_will')}>
                <Switch id="post-noindex" checked={form.hide_from_search} label={t('admin.blog_post_form.hide_from_search_engines')} onChange={(checked) => patch({ hide_from_search: checked })} />
              </Field>
              <Field id="post-reviewer" label={t('admin.blog_post_form.medical_reviewer')}>
                <Input id="post-reviewer" maxLength={255} value={form.reviewer_name} onChange={(event) => patch({ reviewer_name: event.target.value })} />
              </Field>
              <Field id="post-credentials" label={t('admin.blog_post_form.reviewer_credentials')}>
                <Input id="post-credentials" maxLength={255} value={form.reviewer_credentials} onChange={(event) => patch({ reviewer_credentials: event.target.value })} />
              </Field>
            </div>
          </details>

          {editing ? (
            <Card title={t('admin.blog_post_form.danger_zone')}>
              <Button type="button" variant="secondary" onClick={() => setConfirm('delete')}>{t('admin.blog_post_form.delete_this_post')}</Button>
            </Card>
          ) : null}
        </div>
      </form>
      <ConfirmModal title={confirm === null ? '' : confirmTitles[confirm]} dialogId="post-confirm" open={confirm !== null} locked={save.isPending || unpublish.isPending || remove.isPending} onClose={() => setConfirm(null)} onConfirm={() => {
            if (confirm === 'publish') submitPost('publish');
            if (confirm === 'unpublish') unpublishPost();
            if (confirm === 'delete') removePost();
          }} confirmLabel={t('admin.blog_post_form.confirm')} busy={save.isPending || unpublish.isPending || remove.isPending} busyLabel={t('admin.blog_post_form.working')} variant={confirm === 'delete' ? 'danger' : 'confirm'}>
        <p>
          {confirm === 'delete' && t('admin.blog_post_form.this_deletes_the_post_and_every_image_it')}
          {confirm === 'unpublish' && t('admin.blog_post_form.its_original_publication_date_will_be_kept')}
          {confirm === 'publish' && t('admin.blog_post_form.it_becomes_visible_on_the_blog')}
        </p>
      </ConfirmModal>
      <FormModal title={t('admin.blog_post_form.import_article')} subtitle={t('admin.blog_post_form.paste_markdown_with_yaml_front_matter_this_fills')} dialogId="post-import" busyLabel={t('admin.blog_post_form.reading')} submitLabel={t('admin.blog_post_form.fill_form')} {...importer.modal}>
        <Field id="post-import" label={t('admin.blog_post_form.markdown_with_yaml_front_matter')} required hint={t('admin.blog_post_form.maximum_200_kb_images_are_not_imported')} error={importer.errors.markdown}>
          <Textarea id="post-import" rows={6} dir="ltr" required value={importer.fields.markdown} onChange={(event) => importer.set({ markdown: event.target.value })} />
        </Field>
      </FormModal>
    </Page>
  );

}