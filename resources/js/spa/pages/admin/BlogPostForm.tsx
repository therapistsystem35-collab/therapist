import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { isAxiosError } from 'axios';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate, useParams } from 'react-router-dom';
import { PageFrame } from '../../components/ui/PageFrame';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { FormModal } from '../../components/modal/FormModal';
import { BusyButton } from '../../components/loading/BusyButton';
import { SectionOverlay } from '../../components/loading/SectionOverlay';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';

type ChecklistItem = { key: string; label: string };
type CategoryOption = { id: string; name: string };
type Options = { arabic_enabled: boolean; categories: CategoryOption[]; checklist: ChecklistItem[]; host: string; media_template: string };
type Faq = { question: string; answer: string };
type InlineImage = { id?: string; uuid: string; alt: string; preview?: string | null; file?: File | null };

type PostForm = {
  id?: string;
  uuid: string;
  translation_group_id: string;
  locale: string;
  blog_category_id: string;
  title: string;
  slug: string;
  slug_locked: boolean;
  excerpt: string;
  summary: string;
  body: string;
  faqs: Faq[];
  reviewer_name: string;
  reviewer_credentials: string;
  meta_title: string;
  meta_description: string;
  hide_from_search: boolean;
  status: 'Draft' | 'Published';
  published_at: string | null;
  content_updated_at: string | null;
  featured_existing: boolean;
  featured_alt: string;
  featured_url: string | null;
  inline_images: InlineImage[];
  view_url: string | null;
  preview_url: string | null;
};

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

type ShowPayload = { data: PostForm; options: Options };
type ListPayload = { options: Options };

/**
 * Write / edit a blog post. Layout uses blog-form so the publish card sits in the sidebar.
 * The body is Markdown in a textarea; Filament's editor widget is not part of the SPA yet.
 */
export function BlogPostFormPage() {
  const { postId } = useParams();
  const editing = Boolean(postId);
  const stylesReady = usePageStyles({ page: [], bundles: adminBundleStyles('Blog') });
  usePageMeta({
    title: editing ? 'Edit post' : 'Write a post',
    breadcrumbs: [{ url: '/admin-dashboard/blog-posts', label: 'Blog Posts' }, { url: null, label: editing ? 'Edit' : 'Write' }],
  });
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const existing = useQuery({
    queryKey: queryKeys.admin.blogPost(postId ?? ''),
    enabled: editing,
    queryFn: async () => (await api.get<ShowPayload>(`/admin/blog-posts/${encodeURIComponent(postId ?? '')}`)).data,
  });
  const createdOptions = useQuery({
    queryKey: queryKeys.admin.blogPostOptions,
    enabled: !editing,
    queryFn: async () => (await api.get<ListPayload>('/admin/blog-posts', { params: { page: 1 } })).data.options,
  });
  const options = existing.data?.options ?? createdOptions.data;
  const [form, setForm] = useState<PostForm>(EMPTY);
  const [featuredFile, setFeaturedFile] = useState<File | null>(null);
  const [replacing, setReplacing] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [confirm, setConfirm] = useState<'publish' | 'unpublish' | 'delete' | null>(null);
  const [importOpen, setImportOpen] = useState(false);
  const [markdown, setMarkdown] = useState('');
  const [ready, setReady] = useState(!editing);

  useEffect(() => {
    if (!existing.data) {
      return;
    }
    setForm({ ...EMPTY, ...existing.data.data, faqs: existing.data.data.faqs ?? [], inline_images: existing.data.data.inline_images ?? [] });
    setReady(true);
  }, [existing.data]);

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

  const save = useMutation({
    mutationFn: async (intent: 'draft' | 'publish' | 'save') => {
      const body = new FormData();
      body.append('intent', intent === 'save' ? 'save' : intent);
      appendData(body, 'data', {
        title: form.title,
        body: form.body,
        blog_category_id: form.blog_category_id,
        slug: form.slug,
        excerpt: form.excerpt,
        summary: form.summary,
        faqs: form.faqs,
        locale: form.locale,
        meta_title: form.meta_title,
        meta_description: form.meta_description,
        hide_from_search: form.hide_from_search,
        reviewer_name: form.reviewer_name,
        reviewer_credentials: form.reviewer_credentials,
        uuid: form.uuid || undefined,
        translation_group_id: form.translation_group_id || undefined,
        featured_alt: form.featured_alt,
        featured_existing: form.featured_existing && !replacing,
        inline_images: form.inline_images.map((item) => ({ id: item.id, uuid: item.uuid, alt: item.alt })),
      });
      if (featuredFile) {
        body.append('featured_image', featuredFile);
      }
      form.inline_images.forEach((item) => {
        if (item.file) {
          body.append(`inline_files[${item.uuid}]`, item.file);
        }
      });
      const url = editing ? `/admin/blog-posts/${encodeURIComponent(postId ?? '')}` : '/admin/blog-posts';
      const response = await api.post<{ title: string; data: PostForm }>(url, body);
      return response.data;
    },
    onSuccess: async (payload) => {
      toast({ title: payload.title, status: 'success' });
      setConfirm(null);
      setFeaturedFile(null);
      setReplacing(false);
      await queryClient.invalidateQueries({ queryKey: ['admin', 'blog-posts'] });
      if (!editing && payload.data.id) {
        navigate(`/admin-dashboard/blog-posts/${encodeURIComponent(payload.data.id)}/edit`);
      } else {
        setForm({ ...EMPTY, ...payload.data, faqs: payload.data.faqs ?? [], inline_images: payload.data.inline_images ?? [] });
      }
    },
    onError: (error) => {
      setConfirm(null);
      applyErrors(error, setErrors);
    },
  });

  const unpublish = useMutation({
    mutationFn: async () => (await api.post<{ title: string; data: PostForm }>(`/admin/blog-posts/${encodeURIComponent(postId ?? '')}/unpublish`)).data,
    onSuccess: (payload) => {
      toast({ title: payload.title, status: 'success' });
      setConfirm(null);
      setForm({ ...EMPTY, ...payload.data, faqs: payload.data.faqs ?? [], inline_images: payload.data.inline_images ?? [] });
    },
  });

  const remove = useMutation({
    mutationFn: async () => (await api.delete<{ title: string }>(`/admin/blog-posts/${encodeURIComponent(postId ?? '')}`)).data,
    onSuccess: (payload) => {
      toast({ title: payload.title, status: 'success' });
      navigate('/admin-dashboard/blog-posts');
    },
  });

  const importer = useMutation({
    mutationFn: async () => (await api.post<{ title: string; body?: string; data: { values: Record<string, unknown>; filled: string[] } }>('/admin/blog-posts/import', { markdown })).data,
    onSuccess: (payload) => {
      const values = payload.data.values;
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
      setImportOpen(false);
      setMarkdown('');
      toast({ title: payload.title, body: `Filled: ${(payload.data.filled ?? []).join(', ') || 'no supported fields'}. Nothing has been saved yet.`, status: 'success' });
    },
    onError: (error) => applyErrors(error, setErrors),
  });

  if (!stylesReady || (editing && !ready) || (!editing && createdOptions.isPending)) {
    return <PageFrame><SectionOverlay show message="Loading post…" /></PageFrame>;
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

  return (
    <PageFrame>
      <AdminPageHeader title={editing ? 'Edit post' : 'Write a post'} subtitle="Write in Markdown. Add pictures from the Inline images card." />
      <div className="tm-settings-card__actions">
        <button type="button" className="pcd-btn pcd-btn--secondary" onClick={() => setImportOpen(true)}>Import article</button>
        <PanelLink to="/admin-dashboard/blog-posts" className="pcd-btn pcd-btn--secondary">Back to posts</PanelLink>
      </div>
      <form className="blog-form" onSubmit={(event: FormEvent) => { event.preventDefault(); save.mutate(published ? 'save' : 'draft'); }}>
        <div className="fi-sc">
          <div className="fi-grid-col">
            <div className="blog-form__publish">
              <section className="blog-publish" aria-label="Publish">
                <div className="blog-publish__status">
                  <span>{published ? 'Published' : 'Draft'}</span>
                  <span className="blog-publish__reading">{readingTime} min read</span>
                </div>
                <dl className="blog-publish__dates">
                  <div><dt>First published</dt><dd>{form.published_at ?? 'Not published yet'}</dd></div>
                  <div><dt>Content updated</dt><dd>{form.content_updated_at ?? (published ? 'Not changed since publishing' : '—')}</dd></div>
                </dl>
                {!published && (
                  <div className="blog-publish__checklist">
                    <p className="blog-publish__checklist-title" id="blog-checklist-title">Before you publish</p>
                    <ul aria-labelledby="blog-checklist-title">
                      {(options?.checklist ?? []).map((item) => {
                        const done = !missing.some((missingItem) => missingItem.key === item.key);
                        return <li key={item.key} className={done ? 'is-done' : ''}><span className="blog-check" aria-hidden="true">{done ? '✓' : '○'}</span><span>{item.label}</span></li>;
                      })}
                    </ul>
                  </div>
                )}
                <div className="blog-publish__buttons">
                  {published ? (
                    <>
                      <button type="submit" className="pcd-btn pcd-btn--primary" disabled={save.isPending}><BusyButton busy={save.isPending} idleLabel="Update" busyLabel="Saving…" /></button>
                      <button type="button" className="pcd-btn pcd-btn--secondary" onClick={() => setConfirm('unpublish')}>Unpublish</button>
                    </>
                  ) : (
                    <>
                      <button type="submit" className="pcd-btn pcd-btn--secondary" disabled={save.isPending}><BusyButton busy={save.isPending} idleLabel="Save draft" busyLabel="Saving…" /></button>
                      <span className="blog-publish__publish-wrap" title={hint}>
                        <button type="button" className="pcd-btn pcd-btn--primary" disabled={missing.length > 0 || save.isPending} aria-describedby={missing.length ? 'blog-publish-hint' : undefined} onClick={() => setConfirm('publish')}>Publish</button>
                      </span>
                      {missing.length > 0 && <p className="blog-publish__hint" id="blog-publish-hint">{hint}</p>}
                    </>
                  )}
                  {editing && form.view_url && <a href={form.view_url} target="_blank" rel="noreferrer">View on site</a>}
                  {editing && form.preview_url && <a href={form.preview_url} target="_blank" rel="noreferrer">Preview</a>}
                  {!editing && <p className="blog-publish__hint">Save the draft once to unlock Preview.</p>}
                </div>
              </section>
            </div>
          </div>
          <div className="fi-grid-col">
            <div className="blog-form__main">
              <div className="tm-field blog-title-input">
                <label className="tm-label" htmlFor="blog-title">Title <span className="tm-required">*</span></label>
                <input id="blog-title" className={errors['data.title'] ? 'tm-input is-invalid' : 'tm-input'} required maxLength={255} dir={form.locale === 'ar' ? 'rtl' : 'ltr'} value={form.title} onChange={(event) => patch({ title: event.target.value, featured_alt: form.featured_alt || event.target.value })} />
                {errors['data.title'] && <span className="tm-error">{errors['data.title']}</span>}
              </div>
              <section aria-label="Cover image">
                <h2>Cover image</h2>
                <p>Shown at the top of the article, on the blog card and when the page is shared.</p>
                {form.featured_existing && !replacing && form.featured_url && (
                  <div className="blog-featured">
                    <img className="blog-featured__img" src={form.featured_url} alt={form.featured_alt} />
                    <div className="blog-featured__actions">
                      <button type="button" onClick={() => setReplacing(true)}>Replace</button>
                      <button type="button" onClick={() => patch({ featured_existing: false, featured_alt: '', featured_url: null })}>Remove</button>
                    </div>
                  </div>
                )}
                {(!form.featured_existing || replacing) && (
                  <input type="file" accept="image/jpeg,image/png,image/webp" aria-label="Image" onChange={(event) => setFeaturedFile(event.target.files?.[0] ?? null)} />
                )}
                <p>JPEG, PNG or WebP. Up to 8 MB and 6000 pixels on the longest side. Best at 16:9 (for example 1600 × 900).</p>
                <label className="tm-label" htmlFor="blog-alt">Alt text</label>
                <input id="blog-alt" className={errors['data.featured_alt'] ? 'tm-input is-invalid' : 'tm-input'} maxLength={125} dir={form.locale === 'ar' ? 'rtl' : 'ltr'} value={form.featured_alt} onChange={(event) => patch({ featured_alt: event.target.value })} />
                <p>Describe the picture for readers who cannot see it. Required to publish.</p>
                {errors['data.featured_alt'] && <span className="tm-error">{errors['data.featured_alt']}</span>}
                {errors['data.featured_image'] && <span className="tm-error">{errors['data.featured_image']}</span>}
              </section>
              <section aria-label="Body">
                <h2>Body</h2>
                <p>Write in Markdown. Add pictures from the Inline images card.</p>
                <textarea className="tm-input blog-body-editor" required rows={18} dir={form.locale === 'ar' ? 'rtl' : 'ltr'} aria-label="Body" value={form.body} onChange={(event) => patch({ body: event.target.value })} />
                <p>Markdown only. Raw HTML and unsafe links are removed when the post is shown.</p>
                {errors['data.body'] && <span className="tm-error">{errors['data.body']}</span>}
              </section>
              <section className="blog-category-chips" aria-label="Category">
                <h2>Category</h2>
                <div role="group" aria-label="Category">
                  {(options?.categories ?? []).map((category) => (
                    <button key={category.id} type="button" className={form.blog_category_id === category.id ? 'pcd-btn pcd-btn--primary' : 'pcd-btn pcd-btn--secondary'} aria-pressed={form.blog_category_id === category.id} onClick={() => patch({ blog_category_id: category.id })}>{category.name}</button>
                  ))}
                </div>
                {errors['data.blog_category_id'] && <span className="tm-error">{errors['data.blog_category_id']}</span>}
                <PanelLink to="/admin-dashboard/blog-categories/create">+ New category</PanelLink>
              </section>
              <details>
                <summary>More options · {filled} filled</summary>
                <p>Optional publishing, translation, search, image and review details.</p>
                <label className="tm-label" htmlFor="blog-slug">Slug</label>
                <input id="blog-slug" className="tm-input" dir="ltr" maxLength={200} readOnly={form.slug_locked} value={form.slug} onChange={(event) => patch({ slug: event.target.value })} />
                <p className="blog-url-preview" dir="ltr">{slugPreview}</p>
                <p>Permanent after the post has been published.</p>
                {options?.arabic_enabled && (
                  <>
                    <label className="tm-label" htmlFor="blog-locale">Language</label>
                    <select id="blog-locale" className="tm-input" value={form.locale} onChange={(event) => patch({ locale: event.target.value })}>
                      <option value="en">English</option>
                      <option value="ar">Arabic</option>
                    </select>
                  </>
                )}
                <label className="tm-label" htmlFor="blog-excerpt">Excerpt</label>
                <textarea id="blog-excerpt" className="tm-input" rows={3} dir={form.locale === 'ar' ? 'rtl' : 'ltr'} value={form.excerpt} onChange={(event) => patch({ excerpt: event.target.value })} />
                <p>Optional. If empty, the first plain-text sentences of the body are used (up to 160 characters).</p>
                <label className="tm-label" htmlFor="blog-summary">Quick answer</label>
                <textarea id="blog-summary" className="tm-input" rows={4} dir={form.locale === 'ar' ? 'rtl' : 'ltr'} value={form.summary} onChange={(event) => patch({ summary: event.target.value })} />
                <p>Optional. When used, aim for 40 to 60 words; the counter is a warning only.</p>
                <h3>FAQ</h3>
                {form.faqs.map((faq, index) => (
                  <div className="tm-field" key={`faq-${index}`}>
                    <input className="tm-input" aria-label="Question" maxLength={255} value={faq.question} onChange={(event) => patch({ faqs: form.faqs.map((item, itemIndex) => itemIndex === index ? { ...item, question: event.target.value } : item) })} />
                    <textarea className="tm-input" aria-label="Answer" rows={3} value={faq.answer} onChange={(event) => patch({ faqs: form.faqs.map((item, itemIndex) => itemIndex === index ? { ...item, answer: event.target.value } : item) })} />
                    <button type="button" onClick={() => patch({ faqs: form.faqs.filter((_, itemIndex) => itemIndex !== index) })}>Remove question</button>
                  </div>
                ))}
                <button type="button" onClick={() => patch({ faqs: [...form.faqs, { question: '', answer: '' }] })}>Add a question</button>
                <h3>Inline images</h3>
                <p>Pictures used inside the article. Copy the Markdown and paste it into the body.</p>
                {form.inline_images.map((image, index) => (
                  <div key={image.uuid}>
                    {image.preview && <img className="blog-inline-thumb__img" src={image.preview} alt={image.alt} />}
                    {!image.id && <input type="file" accept="image/jpeg,image/png,image/webp" aria-label="Image" onChange={(event) => patch({ inline_images: form.inline_images.map((item, itemIndex) => itemIndex === index ? { ...item, file: event.target.files?.[0] ?? null } : item) })} />}
                    <input className="tm-input" aria-label="Alt text" required maxLength={125} value={image.alt} onChange={(event) => patch({ inline_images: form.inline_images.map((item, itemIndex) => itemIndex === index ? { ...item, alt: event.target.value } : item) })} />
                    <button type="button" onClick={async () => {
                      const markdownImage = `![${image.alt.replace(/[\]\r\n]/g, '')}](${(options?.media_template ?? '').replace('POST_UUID', form.uuid).replace('IMAGE_UUID', image.uuid)})`;
                      await navigator.clipboard.writeText(markdownImage);
                      toast({ title: 'Markdown copied', status: 'success' });
                    }}>Copy Markdown</button>
                    <button type="button" onClick={() => patch({ inline_images: form.inline_images.filter((_, itemIndex) => itemIndex !== index) })}>Delete image</button>
                  </div>
                ))}
                <button type="button" onClick={() => patch({ inline_images: [...form.inline_images, { uuid: crypto.randomUUID(), alt: '' }] })}>Add an inline image</button>
                <h3>SEO</h3>
                <label className="tm-label" htmlFor="blog-meta-title">Meta title</label>
                <input id="blog-meta-title" className="tm-input" maxLength={60} placeholder={form.title || 'Uses the post title'} value={form.meta_title} onChange={(event) => patch({ meta_title: event.target.value })} />
                <label className="tm-label" htmlFor="blog-meta-description">Meta description</label>
                <textarea id="blog-meta-description" className="tm-input" maxLength={320} rows={3} placeholder={form.excerpt || 'Uses the post excerpt'} value={form.meta_description} onChange={(event) => patch({ meta_description: event.target.value })} />
                <div className="blog-serp">
                  <p className="blog-serp__label">Search preview</p>
                  <p className="blog-serp__url">{slugPreview}</p>
                  <p className="blog-serp__title">{form.meta_title || form.title || 'Uses the post title'}</p>
                  <p className="blog-serp__desc">{form.meta_description || form.excerpt || 'Uses the post excerpt'}</p>
                </div>
                <label className="tm-toggle" htmlFor="blog-noindex">
                  <input id="blog-noindex" type="checkbox" checked={form.hide_from_search} onChange={(event) => patch({ hide_from_search: event.target.checked })} />
                  <span className="tm-toggle__track" aria-hidden="true" />
                  <span className="tm-toggle__text">Hide from search engines</span>
                </label>
                <p>Adds a "noindex" tag so search engines will not list this post. Visitors with the link can still read it.</p>
                <label className="tm-label" htmlFor="blog-reviewer">Medical reviewer</label>
                <input id="blog-reviewer" className="tm-input" maxLength={255} value={form.reviewer_name} onChange={(event) => patch({ reviewer_name: event.target.value })} />
                <label className="tm-label" htmlFor="blog-credentials">Reviewer credentials</label>
                <input id="blog-credentials" className="tm-input" maxLength={255} value={form.reviewer_credentials} onChange={(event) => patch({ reviewer_credentials: event.target.value })} />
              </details>
              {editing && (
                <section className="blog-danger-zone">
                  <h2>Danger zone</h2>
                  <button type="button" className="pcd-btn" onClick={() => setConfirm('delete')}>Delete this post</button>
                </section>
              )}
            </div>
          </div>
        </div>
      </form>
      <ConfirmModal title={confirm === 'delete' ? 'Permanently delete post?' : confirm === 'unpublish' ? 'Return this post to draft?' : 'Publish this post now?'} open={confirm !== null} locked={save.isPending || unpublish.isPending || remove.isPending} onClose={() => setConfirm(null)} footer={
        <>
          <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setConfirm(null)}>Cancel</button>
          <button type="button" className="tm-btn tm-btn--primary" onClick={() => {
            if (confirm === 'publish') save.mutate('publish');
            if (confirm === 'unpublish') unpublish.mutate();
            if (confirm === 'delete') remove.mutate();
          }}>
            <BusyButton busy={save.isPending || unpublish.isPending || remove.isPending} idleLabel="Confirm" busyLabel="Working…" />
          </button>
        </>
      }>
        <p className="tm-confirm-text">
          {confirm === 'delete' && 'This deletes the post and every image. It cannot be undone.'}
          {confirm === 'unpublish' && 'Its original publication date will be kept.'}
          {confirm === 'publish' && 'It becomes visible on the blog.'}
        </p>
      </ConfirmModal>
      <FormModal title="Import article" subtitle="Paste Markdown with YAML front matter. This fills the form only; review it before saving." open={importOpen} onClose={() => { if (!importer.isPending) setImportOpen(false); }}>
        <label className="tm-label" htmlFor="blog-import">Markdown with YAML front matter</label>
        <textarea id="blog-import" className="tm-input" rows={18} dir="ltr" required value={markdown} onChange={(event) => setMarkdown(event.target.value)} />
        <p>Maximum 200 KB. Images are not imported.</p>
        {errors.markdown && <span className="tm-error">{errors.markdown}</span>}
        <div className="tm-footer">
          <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setImportOpen(false)}>Cancel</button>
          <button type="button" className="tm-btn tm-btn--primary" disabled={importer.isPending || markdown.trim() === ''} onClick={() => importer.mutate()}>
            <BusyButton busy={importer.isPending} idleLabel="Fill form" busyLabel="Reading…" />
          </button>
        </div>
      </FormModal>
    </PageFrame>
  );
}

function appendData(form: FormData, prefix: string, value: unknown): void {
  if (value === undefined || value === null || value === '') {
    return;
  }
  if (Array.isArray(value)) {
    value.forEach((item, index) => {
      if (item && typeof item === 'object') {
        Object.entries(item).forEach(([key, child]) => appendData(form, `${prefix}[${index}][${key}]`, child));
      }
    });
    return;
  }
  if (typeof value === 'boolean') {
    form.append(prefix, value ? '1' : '0');
    return;
  }
  if (typeof value === 'object') {
    Object.entries(value).forEach(([key, child]) => appendData(form, `${prefix}[${key}]`, child));
    return;
  }
  form.append(prefix, String(value));
}

function applyErrors(error: unknown, setErrors: (errors: Record<string, string>) => void): void {
  if (!isAxiosError(error) || !error.response?.data?.errors) {
    toast({ title: 'Save failed', body: 'Something went wrong. Please try again.', status: 'danger' });
    return;
  }
  const mapped: Record<string, string> = {};
  Object.entries(error.response.data.errors as Record<string, unknown>).forEach(([key, messages]) => {
    if (Array.isArray(messages) && typeof messages[0] === 'string') {
      mapped[key] = messages[0];
    }
  });
  setErrors(mapped);
  toast({ title: 'Please fix the invalid fields', body: Object.values(mapped).slice(0, 4).join('\n'), status: 'danger' });
}
