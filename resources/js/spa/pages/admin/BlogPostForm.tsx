import { UnsavedChanges } from './UnsavedChanges';
import { copyAdminValue } from '@/lib/admin/copy';
import { ErrorState } from '@/components/common/ErrorState';
import { useMemo, useRef, useState, type FormEvent } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { ChoiceGroup } from '@/components/common/ChoiceGroup';
import { Field } from '@/components/common/Field';
import { FileField } from '@/components/common/FileField';
import { FormFieldError } from '@/components/common/FormFieldError';
import { FormSection } from '@/components/common/FormSection';
import { Input } from '@/components/common/Input';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { SearchableSelect } from '@/components/common/SearchableSelect';
import { Select } from '@/components/common/Select';
import { StickySaveBar } from '@/components/common/StickySaveBar';
import { Switch } from '@/components/common/Switch';
import { Text } from '@/components/common/Text';
import { Textarea } from '@/components/common/Textarea';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { StatusBadge } from '@/components/common/admin/StatusBadge';
import { InfoTip } from '@/components/common/InfoTip';
import { Tabs } from '@/components/common/Tabs';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { CollapsibleCard } from '@/components/common/CollapsibleCard';
import { DescriptionList } from '@/components/common/DescriptionList';
import { Cluster, PhoneLast, Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import {
  useBlogPost,
  useCreateBlogCategoryInline,
  useBlogPostOptions,
  useDeleteBlogPost,
  useImportBlogArticle,
  useRestoreBlogPost,
  useSaveBlogPost,
  useUnpublishBlogPost,
  BLOG_LANGUAGES,
  EMPTY_POST_TEXT,
  isWritten,
  type BlogFaq as Faq,
  type BlogLanguage,
  type BlogPostFields as PostForm,
  type BlogPostIntent,
  type BlogPostText,
} from '../../lib/api/admin/blog';
import type { NamedOption } from '../../lib/api/types';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { BlogMarkdownEditor } from './BlogMarkdownEditor';
import { BlogPostJsonTab } from './BlogPostJsonTab';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { t } from '@/lib/i18n/t';

const emptyTranslations = (): Record<BlogLanguage, BlogPostText> => ({ en: EMPTY_POST_TEXT, ar: EMPTY_POST_TEXT, fr: EMPTY_POST_TEXT });

const EMPTY: PostForm = {
  uuid: '',
  blog_category_id: '',
  translations: emptyTranslations(),
  blog_author_id: '',
  reviewer_name: '',
  reviewer_credentials: '',
  reviewed_at: '',
  canonical_url: '',
  related_post_ids: [],
  trashed: false,
  hide_from_search: false,
  status: 'Draft',
  published_at: null,
  content_updated_at: null,
  featured_existing: false,
  featured_alt: '',
  featured_caption: '',
  featured_url: null,
  inline_images: [],
  preview_url: null,
};

const isLanguage = (value: unknown): value is BlogLanguage => typeof value === 'string' && (BLOG_LANGUAGES as readonly string[]).includes(value);

const FORM_ID = 'blog-post-form';
const IMAGE_TYPES = 'image/jpeg,image/png,image/webp';

const wordCount = (text: string) => (text.trim() === '' ? 0 : text.trim().split(/\s+/).length);

/**
 * The live count under a field, with the range the server suggests; it turns to a warning outside the range and never blocks saving.
 * `inheritedFrom` is for a field left empty on purpose (meta title, meta description): the server fills it with the post title or
 * excerpt when the post is saved, so the counter measures that text and says where it comes from. Counting the empty field read "0
 * characters" under a placeholder that looks like a filled value.
 */
function Counter({ value, unit, min, max, inheritedFrom }: { value: string; unit: 'characters' | 'words'; min?: number; max: number; inheritedFrom?: 'title' | 'excerpt' }) {
  const count = unit === 'words' ? wordCount(value) : value.length;
  const outside = count > 0 && ((min !== undefined && count < min) || count > max);
  const range = min !== undefined ? t('admin.blog_post_form.range_between', { min, max }) : t('admin.blog_post_form.range_up_to', { max });
  const text = t(unit === 'words' ? 'admin.blog_post_form.counter_words' : 'admin.blog_post_form.counter_characters', { count, range });

  const source = inheritedFrom === undefined || count === 0 ? '' : t(inheritedFrom === 'title' ? 'admin.blog_post_form.counter_from_title' : 'admin.blog_post_form.counter_from_excerpt');

  return <Text tone={outside ? 'warning' : 'muted'} size="caption">{text}{source}{outside ? t('admin.blog_post_form.counter_outside') : ''}</Text>;
}

/** Fields of "More options" whose 422 errors must open the folded card. */
const MORE_OPTION_ERRORS = /^data\.(translations\.[a-z]{2}\.(slug|excerpt|tldr|faqs)|inline_images|reviewer_name|reviewer_credentials|reviewed_at)/;

/** The language a 422 key belongs to (`data.translations.fr.title` → fr). */
const errorLanguage = (key: string) => /^data\.translations\.([a-z]{2})\./.exec(key)?.[1];

/**
 * Write / edit a blog post. The article is the main column; publishing, category and search sit beside it.
 * The body is Markdown in a textarea with a formatting toolbar (BlogMarkdownEditor).
 *
 * A post is written in English, Arabic and/or French: the language switch above the article picks which language the
 * text fields (title, body, slug, summary, FAQ, SEO) edit. Category, author, cover, pictures and status are shared.
 * A reader whose language the post is not written in sees the English version (else the first one written).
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
  const [imageToDelete, setImageToDelete] = useState<number | null>(null);
  const [addedCategories, setAddedCategories] = useState<NamedOption[]>([]);
  const [mode, setMode] = useState<'form' | 'json'>('form');
  const [language, setLanguage] = useState<BlogLanguage>('en');
  const [today] = useState(() => new Date().toISOString().slice(0, 10));

  const [baseline, setBaseline] = useState(EMPTY);
  const savedNavigation = useRef(false);
  const [formSource, setFormSource] = useState<typeof existing.data>(undefined);
  if (existing.data !== formSource) {
    setFormSource(existing.data);
    if (existing.data) {
      // The API sends null for empty optional text (meta title, reviewer…); keep the form's '' default so inputs and counters get a string.
      const loaded = Object.fromEntries(Object.entries(existing.data.data).filter(([, value]) => value !== null));
      const translations = Object.fromEntries(BLOG_LANGUAGES.map((code) => {
        const text = existing.data?.data.translations?.[code];
        return [code, { ...EMPTY_POST_TEXT, ...text, faqs: (text?.faqs ?? []) as Faq[] }];
      })) as Record<BlogLanguage, BlogPostText>;
      const initial = { ...EMPTY, ...loaded, translations, inline_images: existing.data.data.inline_images ?? [], related_post_ids: existing.data.data.related_post_ids ?? [] };
      setForm(initial);
      setBaseline(initial);
      // Open the language the post is written in when it has no English.
      if (formSource === undefined) setLanguage(BLOG_LANGUAGES.find((code) => isWritten(translations[code])) ?? 'en');
      setReady(true);
    }
  }

  const patch = (partial: Partial<PostForm>) => setForm((current) => ({ ...current, ...partial }));
  /** Edits the open language's text. */
  const patchText = (partial: Partial<BlogPostText>) => setForm((current) => ({
    ...current,
    translations: { ...current.translations, [language]: { ...current.translations[language], ...partial } },
  }));
  const text = form.translations[language] ?? EMPTY_POST_TEXT;
  const written = BLOG_LANGUAGES.filter((code) => isWritten(form.translations[code]));
  /** The title to name the post by: English, else the first language written. */
  const postTitle = (form.translations.en?.title || written.map((code) => form.translations[code].title).find(Boolean)) ?? '';

  const words = wordCount(text.body || '');
  const readingTime = Math.max(1, Math.ceil(words / 200));
  const missing = useMemo(() => {
    // Publishing needs one language with both its title and its body.
    const complete = BLOG_LANGUAGES.some((code) => form.translations[code].title.trim() !== '' && form.translations[code].body.trim() !== '');
    const done: Record<string, boolean> = {
      title: complete || BLOG_LANGUAGES.some((code) => form.translations[code].title.trim() !== '' && form.translations[code].body.trim() === ''),
      body: complete || BLOG_LANGUAGES.some((code) => form.translations[code].body.trim() !== '' && form.translations[code].title.trim() === ''),
      category: form.blog_category_id !== '',
      featured_image: (form.featured_existing || featuredFile !== null) && form.featured_alt.trim() !== '',
    };
    return (options?.checklist ?? []).filter((item) => !done[item.key]);
  }, [form, featuredFile, options]);
  const hint = missing.length
    ? t('admin.blog_post_form.still_needed', { items: missing.map((item) => item.label.toLowerCase()).join(', ') })
    : t('admin.blog_post_form.everything_is_ready_to_publish');
  const published = form.status === 'Published';

  const save = useSaveBlogPost(postId ?? '');
  const unpublish = useUnpublishBlogPost(postId ?? '');
  const remove = useDeleteBlogPost(postId ?? '');
  const restore = useRestoreBlogPost();
  const errors = save.fieldErrors;

  /**
   * An update refreshes the post query, which reloads the form from the server. The JSON tab passes the fields it just
   * merged (state updates are not applied yet when it saves straight away).
   */
  const submitPost = (intent: BlogPostIntent, fields: PostForm = form, file: File | null = featuredFile, replacingCover: boolean = replacing) => save.mutate({ intent, fields, featuredFile: file, replacing: replacingCover }, {
    onSettled: () => setConfirm(null),
    onSuccess: (payload) => {
      setBaseline(fields);
      setFeaturedFile(null);
      setReplacing(false);
      if (!editing && 'id' in payload.data) {
        savedNavigation.current = true;
        navigate(`/admin-dashboard/blog-posts/${encodeURIComponent(payload.data.id)}/edit`);
      }
    },
  });

  /** The JSON tab's result: fill the form, and either show it for review or save it as it is. */
  const applyJson = (next: PostForm, coverFile: File | null, saveNow: boolean) => {
    const file = coverFile ?? featuredFile;
    const replacingCover = coverFile !== null ? next.featured_existing : replacing;
    setForm(next);
    if (coverFile !== null) {
      setFeaturedFile(coverFile);
      setReplacing(replacingCover);
    }
    if (saveNow) {
      submitPost(next.status === 'Published' ? 'save' : 'draft', next, file, replacingCover);
      return;
    }
    setMode('form');
    setLanguage(BLOG_LANGUAGES.find((code) => next.translations[code] !== form.translations[code]) ?? language);
    toast({ title: t('admin.blog_post_json.applied'), status: 'success' });
  };

  const unpublishPost = () => unpublish.mutate(undefined, { onSettled: () => setConfirm(null) });
  const removePost = () => remove.mutate(undefined, { onSuccess: () => { savedNavigation.current = true; navigate('/admin-dashboard/blog-posts'); } });

  const importer = useFormModal(useImportBlogArticle(), {
    empty: () => ({ markdown: '' }),
    variables: (fields) => fields.markdown,
    onSaved: ({ values }) => {
      // The article fills its `language` (front matter), else the open language.
      const target = isLanguage(values.locale) ? values.locale : language;
      const current = form.translations[target];
      setLanguage(target);
      patch({
        translations: {
          ...form.translations,
          [target]: {
            ...current,
            title: String(values.title ?? current.title),
            slug: String(values.slug ?? current.slug),
            excerpt: String(values.excerpt ?? current.excerpt),
            tldr: String(values.tldr ?? current.tldr),
            body: String(values.body ?? current.body),
            meta_title: String(values.meta_title ?? current.meta_title),
            meta_description: String(values.meta_description ?? current.meta_description),
            primary_keyword: String(values.primary_keyword ?? current.primary_keyword),
            faqs: Array.isArray(values.faqs) ? values.faqs as Faq[] : current.faqs,
          },
        },
        reviewer_name: String(values.reviewer_name ?? form.reviewer_name),
        reviewer_credentials: String(values.reviewer_credentials ?? form.reviewer_credentials),
        reviewed_at: String(values.reviewed_at ?? form.reviewed_at),
        canonical_url: String(values.canonical_url ?? form.canonical_url),
        blog_category_id: String(values.blog_category_id ?? form.blog_category_id),
        featured_alt: form.featured_alt || String(values.title ?? ''),
      });
    },
  });

  const categoryModal = useFormModal(useCreateBlogCategoryInline(), {
    empty: () => ({ name_en: '', name_ar: '' }),
    variables: (fields) => ({ ...fields, description_en: '', description_ar: '', is_active: true, sort_order: 0 }),
    onSaved: (created) => {
      setAddedCategories((current) => [...current, { id: created.data.id, name: categoryModal.fields.name_en }]);
      patch({ blog_category_id: created.data.id });
    },
  });

  const header = (
    <PageHeader
      layout="admin"
      title={editing ? t('admin.blog_post_form.edit_post') : t('admin.blog_post_form.write_a_post')}
      subtitle={t('admin.blog_post_form.write_in_markdown_add_pictures_from_the_inline')}
      actions={<Button type="button" variant="secondary" onClick={() => importer.openWith()}>{t('admin.blog_post_form.import_article')}</Button>}
    />
  );

  const source = editing ? existing : createdOptions;
  if (source.isError && source.data === undefined) {
    return <Page>{header}<ErrorState onRetry={() => void source.refetch()} retrying={source.isFetching} /></Page>;
  }

  if ((editing && !ready) || (!editing && createdOptions.isPending)) {
    return <Page>{header}<PageSkeleton variant="form" /></Page>;
  }

  const host = options?.host ?? '';
  const slugPreview = `${host}/${language}/blog/${text.slug || 'your-slug'}`;
  const textDir = language === 'ar' ? 'rtl' : 'ltr';
  const languageName = (code: BlogLanguage) => t(`admin.blog_post_form.language_names.${code}`);
  const languagesWithErrors = new Set(Object.keys(errors).map(errorLanguage).filter((code) => code !== undefined));
  const textError = (field: string) => errors[`data.translations.${language}.${field}`];
  const shownOnSite = (options?.blog_locales ?? ['en']).includes(language);
  const limits = options?.limits;
  const categories = [...(options?.categories ?? []), ...addedCategories.filter((added) => !(options?.categories ?? []).some((known) => known.id === added.id))];
  const filledOptions = [
    text.slug, text.excerpt, text.tldr, text.faqs.length > 0, form.inline_images.length > 0,
    form.hide_from_search, form.reviewer_name, form.reviewer_credentials, form.reviewed_at,
  ].filter(Boolean).length;
  const authors = options?.authors ?? [];
  const relatedOptions = (options?.related_posts ?? []);
  const relatedChosen = form.related_post_ids
    .map((id) => relatedOptions.find((option) => option.id === id))
    .filter((option) => option !== undefined);
  const relatedMax = limits?.related.max ?? 6;
  const moreOptionErrors = Object.keys(errors).some((key) => MORE_OPTION_ERRORS.test(key));
  const imageInBody = imageToDelete !== null && form.inline_images[imageToDelete] !== undefined
    && BLOG_LANGUAGES.some((code) => form.translations[code].body.includes(form.inline_images[imageToDelete].uuid));

  const confirmTitles = {
    delete: t('admin.blog_post_form.permanently_delete_post'),
    unpublish: t('admin.blog_post_form.return_this_post_to_draft'),
    publish: t('admin.blog_post_form.publish_this_post_now'),
  };

  const confirmLabels = {
    delete: t('admin.blog_post_form.delete_post'),
    unpublish: t('admin.blog_post_form.return_to_draft'),
    publish: t('admin.blog_post_form.publish_post'),
  };

  return (
    <Page>
      {header}
      <UnsavedChanges dirty={form !== baseline || featuredFile !== null} allowNavigation={() => savedNavigation.current} />
      <Tabs
        label={t('admin.blog_post_json.tabs_label')}
        value={mode}
        onChange={(value) => setMode(value === 'json' ? 'json' : 'form')}
        tabs={[{ id: 'form', label: t('admin.blog_post_json.tab_form') }, { id: 'json', label: t('admin.blog_post_json.tab_json') }]}
      >
      {mode === 'json' ? (
        <BlogPostJsonTab options={options} form={form} hasCover={form.featured_existing || featuredFile !== null} busy={save.isPending} onApply={applyJson} />
      ) : (
      <form id={FORM_ID} className="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]" onSubmit={(event: FormEvent) => { event.preventDefault(); submitPost(published ? 'save' : 'draft'); }}>
        <div className="flex flex-col gap-3 min-w-0">
          <FormSection title={t('admin.blog_post_form.article')} description={t('admin.blog_post_form.languages_description')}>
            <SegmentedControl
              label={t('admin.blog_post_form.language')}
              value={language}
              onChange={(value) => { if (isLanguage(value)) setLanguage(value); }}
              options={BLOG_LANGUAGES.map((code) => ({
                value: code,
                label: `${languageName(code)}${languagesWithErrors.has(code) ? ' ⚠' : (written.includes(code) ? ' ✓' : '')}`,
              }))}
            />
            <FormFieldError field="post-translations" error={errors['data.translations']} />
            <Text tone="muted" size="caption">
              {written.includes(language) ? t('admin.blog_post_form.language_written', { language: languageName(language) }) : t('admin.blog_post_form.language_empty', { language: languageName(language), fallback: languageName(written[0] ?? 'en') })}
              {shownOnSite ? '' : ` ${t('admin.blog_post_form.language_not_on_site', { language: languageName(language) })}`}
            </Text>
            <Field id="post-title" label={t('admin.blog_post_form.title')} info={t('admin.blog_post_form.tips.title')} required={written.length === 0 || written.includes(language)} error={textError('title')}>
              <Input id="post-title" invalid={Boolean(textError('title'))} maxLength={255} dir={textDir} value={text.title} onChange={(event) => {
                const title = event.target.value;
                patchText({ title });
                if (form.featured_alt === '' || form.featured_alt === text.title) patch({ featured_alt: title });
              }} />
            </Field>
            <Field id="post-body" label={t('admin.blog_post_form.body')} info={t('admin.blog_post_form.tips.body')} required={written.length === 0 || written.includes(language)} error={textError('body')} hint={t('admin.blog_post_form.markdown_only_raw_html_and_unsafe_links_are')}>
              <BlogMarkdownEditor id="post-body" dir={textDir} value={text.body} onChange={(body) => patchText({ body })} />
            </Field>
            {written.includes(language) && written.length > 1 ? (
              <Cluster>
                <Button type="button" variant="ghost" size="sm" onClick={() => patchText({ ...EMPTY_POST_TEXT })}>{t('admin.blog_post_form.remove_language', { language: languageName(language) })}</Button>
              </Cluster>
            ) : null}
          </FormSection>

          <FormSection title={t('admin.blog_post_form.cover_image')} description={t('admin.blog_post_form.shown_at_the_top_of_the_article_on')}>
            {form.featured_existing && !replacing && form.featured_url ? (
              <Stack gap="2">
                <img src={form.featured_url} alt={form.featured_alt} />
                <Cluster>
                  <Button type="button" variant="secondary" onClick={() => setReplacing(true)}>{t('admin.blog_post_form.replace')}</Button>
                  <Button type="button" variant="secondary" onClick={() => patch({ featured_existing: false, featured_alt: '', featured_url: null })}>{t('admin.blog_post_form.remove')}</Button>
                </Cluster>
              </Stack>
            ) : null}
            {(!form.featured_existing || replacing) ? (
              <Field id="post-cover" label={t('admin.blog_post_form.image')} info={t('admin.blog_post_form.tips.cover')} hint={t('admin.blog_post_form.jpeg_png_or_webp_up_to_8_mb_and_6000_pixels')}>
                <FileField id="post-cover" trigger="control" preview emptyLabel={t('admin.blog_post_form.no_file_chosen')} accept={IMAGE_TYPES} onChange={(files) => setFeaturedFile(files[0] ?? null)} />
              </Field>
            ) : null}
            <Field id="post-alt" label={t('admin.blog_post_form.alt_text')} info={t('admin.blog_post_form.tips.alt')} hint={t('admin.blog_post_form.describe_the_picture_for_readers_who_cannot_see')} error={errors['data.featured_alt'] || errors['data.featured_image']}>
              <Input id="post-alt" invalid={Boolean(errors['data.featured_alt'])} maxLength={limits?.alt.max} value={form.featured_alt} onChange={(event) => patch({ featured_alt: event.target.value })} />
            </Field>
            {limits ? <Counter value={form.featured_alt} unit="characters" max={limits.alt.max} /> : null}
            <Field id="post-caption" label={t('admin.blog_post_form.caption')} info={t('admin.blog_post_form.tips.caption')} hint={t('admin.blog_post_form.caption_hint')} error={errors['data.featured_caption']}>
              <Input id="post-caption" maxLength={limits?.caption.max ?? 255} value={form.featured_caption} onChange={(event) => patch({ featured_caption: event.target.value })} />
            </Field>
          </FormSection>

          <CollapsibleCard
            title={`${t('admin.blog_post_form.more_options')} · ${filledOptions}${t('admin.blog_post_form.filled')}`}
            titleCase="sentence"
            subtitle={t('admin.blog_post_form.more_options_description')}
            forceOpen={moreOptionErrors}
          >
            <Stack gap="6">
              <FormSection title={t('admin.blog_post_form.address_and_summary')}>
                <Field id="post-slug" label={t('admin.blog_post_form.slug')} info={t('admin.blog_post_form.tips.slug')} error={textError('slug')} hint={text.slug_redirects ? t('admin.blog_post_form.slug_change_redirects') : (text.slug === '' ? t('admin.blog_post_form.slug_generated_hint') : undefined)}>
                  <Input id="post-slug" dir="ltr" maxLength={200} value={text.slug} onChange={(event) => patchText({ slug: event.target.value })} />
                </Field>
                <Text tone="muted" size="caption" dir="ltr">{slugPreview}</Text>
                <Field id="post-excerpt" label={t('admin.blog_post_form.excerpt')} info={t('admin.blog_post_form.tips.excerpt')} error={textError('excerpt')} hint={t('admin.blog_post_form.optional_if_empty_the_first_plain_text_sentences')}>
                  <Textarea id="post-excerpt" rows={3} dir={textDir} value={text.excerpt} onChange={(event) => patchText({ excerpt: event.target.value })} />
                </Field>
                {limits ? <Counter value={text.excerpt} unit="characters" min={limits.excerpt.min} max={limits.excerpt.max} /> : null}
                <Field id="post-tldr" label={t('admin.blog_post_form.tldr')} info={t('admin.blog_post_form.tips.tldr')} error={textError('tldr')} hint={t('admin.blog_post_form.tldr_hint')}>
                  <Textarea id="post-tldr" rows={3} maxLength={1000} dir={textDir} value={text.tldr} onChange={(event) => patchText({ tldr: event.target.value })} />
                </Field>
                {limits ? <Counter value={text.tldr} unit="words" min={limits.tldr.min} max={limits.tldr.max} /> : null}
              </FormSection>

              <FormSection title={t('admin.blog_post_form.faq')}>
                {text.faqs.map((faq, index) => (
                  <Stack gap="2" key={`faq-${language}-${index}`}>
                    <Field id={`post-faq-${index}-question`} label={t('admin.blog_post_form.question')} info={t('admin.blog_post_form.tips.faq')} required error={textError(`faqs.${index}.question`)}>
                      <Input required maxLength={255} dir={textDir} value={faq.question} onChange={(event) => patchText({ faqs: text.faqs.map((item, itemIndex) => itemIndex === index ? { ...item, question: event.target.value } : item) })} />
                    </Field>
                    <Field id={`post-faq-${index}-answer`} label={t('admin.blog_post_form.answer')} required error={textError(`faqs.${index}.answer`)}>
                      <Textarea rows={3} required dir={textDir} value={faq.answer} onChange={(event) => patchText({ faqs: text.faqs.map((item, itemIndex) => itemIndex === index ? { ...item, answer: event.target.value } : item) })} />
                    </Field>
                    <Cluster>
                      <Button type="button" variant="ghost" size="sm" onClick={() => patchText({ faqs: text.faqs.filter((_, itemIndex) => itemIndex !== index) })}>{t('admin.blog_post_form.remove_question')}</Button>
                    </Cluster>
                  </Stack>
                ))}
                <FormFieldError field="post-faqs" error={textError('faqs')} />
                <Cluster>
                  <Button type="button" variant="secondary" onClick={() => patchText({ faqs: [...text.faqs, { question: '', answer: '' }] })}>{t('admin.blog_post_form.add_a_question')}</Button>
                </Cluster>
              </FormSection>

              <FormSection title={t('admin.blog_post_form.inline_images')} description={t('admin.blog_post_form.pictures_used_inside_the_article_copy_the')}>
                {form.inline_images.map((image, index) => (
                  <Stack gap="2" key={image.uuid}>
                    {image.preview ? <img src={image.preview} alt={image.alt} /> : null}
                    {!image.id ? (
                      <Field id={`post-inline-${image.uuid}`} label={t('admin.blog_post_form.image')} info={t('admin.blog_post_form.tips.inline_image')} hint={t('admin.blog_post_form.inline_image_types_hint')} error={errors[`data.inline_images.${index}.file`]}>
                        <FileField id={`post-inline-${image.uuid}`} trigger="control" preview emptyLabel={t('admin.blog_post_form.no_file_chosen')} accept={IMAGE_TYPES} onChange={(files) => patch({ inline_images: form.inline_images.map((item, itemIndex) => itemIndex === index ? { ...item, file: files[0] ?? null } : item) })} />
                      </Field>
                    ) : null}
                    <Field id={`post-inline-alt-${image.uuid}`} label={t('admin.blog_post_form.alt_text')} info={t('admin.blog_post_form.tips.alt')} required error={errors[`data.inline_images.${index}.alt`]}>
                      <Input required maxLength={limits?.alt.max} value={image.alt} onChange={(event) => patch({ inline_images: form.inline_images.map((item, itemIndex) => itemIndex === index ? { ...item, alt: event.target.value } : item) })} />
                    </Field>
                    <Field id={`post-inline-caption-${image.uuid}`} label={t('admin.blog_post_form.caption')} info={t('admin.blog_post_form.tips.caption')} error={errors[`data.inline_images.${index}.caption`]}>
                      <Input maxLength={limits?.caption.max ?? 255} value={image.caption ?? ''} onChange={(event) => patch({ inline_images: form.inline_images.map((item, itemIndex) => itemIndex === index ? { ...item, caption: event.target.value } : item) })} />
                    </Field>
                    <Cluster>
                      <Button type="button" variant="secondary" size="sm" onClick={async () => {
                        const markdownImage = `![${image.alt.replace(/[\]\r\n]/g, '')}](${(options?.media_template ?? '').replace('POST_UUID', form.uuid).replace('IMAGE_UUID', image.uuid)})`;
                        await copyAdminValue(markdownImage, t('admin.blog_post_form.markdown_copied'));
                      }}>{t('admin.blog_post_form.copy_markdown')}</Button>
                      <Button type="button" variant="ghost" size="sm" onClick={() => setImageToDelete(index)}>{t('admin.blog_post_form.delete_image')}</Button>
                    </Cluster>
                  </Stack>
                ))}
                <Cluster>
                  <Button type="button" variant="secondary" onClick={() => patch({ inline_images: [...form.inline_images, { uuid: crypto.randomUUID(), alt: '' }] })}>{t('admin.blog_post_form.add_an_inline_image')}</Button>
                </Cluster>
              </FormSection>

              <Stack gap="3">
                <Field id="post-reviewer" label={t('admin.blog_post_form.medical_reviewer')} info={t('admin.blog_post_form.tips.reviewer')} error={errors['data.reviewer_name']}>
                  <Input id="post-reviewer" maxLength={255} value={form.reviewer_name} onChange={(event) => patch({ reviewer_name: event.target.value })} />
                </Field>
                <Field id="post-credentials" label={t('admin.blog_post_form.reviewer_credentials')} info={t('admin.blog_post_form.tips.reviewer_credentials')} error={errors['data.reviewer_credentials']}>
                  <Input id="post-credentials" maxLength={255} value={form.reviewer_credentials} onChange={(event) => patch({ reviewer_credentials: event.target.value })} />
                </Field>
                <Field id="post-reviewed-at" label={t('admin.blog_post_form.reviewed_on')} info={t('admin.blog_post_form.tips.reviewed_on')} error={errors['data.reviewed_at']} hint={t('admin.blog_post_form.reviewed_on_hint')}>
                  <Input id="post-reviewed-at" type="date" max={today} value={form.reviewed_at} onChange={(event) => patch({ reviewed_at: event.target.value })} />
                </Field>
              </Stack>
            </Stack>
          </CollapsibleCard>

        </div>

        <div className="flex flex-col gap-4 min-w-0">
          <PhoneLast>
          <Card title={t('admin.blog_post_form.publish')}>
            <Stack gap="3">
              <Cluster>
                <StatusBadge status={published ? 'published' : 'draft'} />
                <Text as="span" tone="muted">{readingTime}{t('admin.blog_post_form.min_read')}</Text>
              </Cluster>
              <DescriptionList
                items={[
                  { label: t('admin.blog_post_form.first_published'), value: form.published_at ?? t('admin.blog_post_form.not_published_yet') },
                  { label: t('admin.blog_post_form.content_updated'), value: form.content_updated_at ?? (published ? t('admin.blog_post_form.not_changed_since_publishing') : '—') },
                ]}
              />
              {!published ? (
                <Stack gap="2">
                  <Text id="post-checklist-title" weight="medium">{t('admin.blog_post_form.before_you_publish')}</Text>
                  <ul aria-labelledby="post-checklist-title">
                    {(options?.checklist ?? []).map((item) => {
                      const done = !missing.some((missingItem) => missingItem.key === item.key);
                      return <li key={item.key}>{done ? '✓' : '○'} {item.label}</li>;
                    })}
                  </ul>
                </Stack>
              ) : null}
              {published ? (
                <Cluster>
                  <Button type="button" variant="secondary" onClick={() => setConfirm('unpublish')}>{t('admin.blog_post_form.unpublish')}</Button>
                </Cluster>
              ) : (
                <Stack gap="2">
                  <Cluster>
                    <Button type="button" variant="secondary" disabled={missing.length > 0 || save.isPending} aria-describedby={missing.length ? 'post-publish-hint' : undefined} onClick={() => setConfirm('publish')}>{t('admin.blog_post_form.publish')}</Button>
                  </Cluster>
                  {missing.length > 0 ? <Text id="post-publish-hint" tone="muted" size="caption">{hint}</Text> : null}
                </Stack>
              )}
              {editing && (text.view_url || form.preview_url) ? (
                <Cluster>
                  {text.view_url ? <a href={text.view_url} target="_blank" rel="noreferrer">{t('admin.blog_post_form.view_on_site_in', { language: languageName(language) })}</a> : null}
                  {form.preview_url ? <a href={`${form.preview_url}?lang=${language}`} target="_blank" rel="noreferrer">{t('admin.blog_post_form.preview_in', { language: languageName(language) })}</a> : null}
                </Cluster>
              ) : null}
              {!editing ? <Text tone="muted" size="caption">{t('admin.blog_post_form.save_the_draft_once_to_unlock_preview')}</Text> : null}
            </Stack>
          </Card>
          </PhoneLast>

          <Card title={t('admin.blog_post_form.category')} headerActions={<Cluster><InfoTip label={t('kit.about_field', { field: t('admin.blog_post_form.category') })} align="end">{t('admin.blog_post_form.tips.category')}</InfoTip><Button type="button" variant="secondary" size="sm" onClick={() => categoryModal.openWith()}>{t('admin.blog_post_form.new_category')}</Button></Cluster>}>
            <Stack gap="2">
              <ChoiceGroup
                label={t('admin.blog_post_form.category')}
                value={form.blog_category_id}
                onChange={(value) => patch({ blog_category_id: value })}
                options={categories.map((category) => ({ value: category.id, label: category.name }))}
              />
              <FormFieldError field="post-category" error={errors['data.blog_category_id']} />
            </Stack>
          </Card>

          <Card title={t('admin.blog_post_form.author')} headerActions={<a href="/admin-dashboard/blog-posts/authors" target="_blank" rel="noreferrer">{t('admin.blog_post_form.manage_authors')}</a>}>
            <Field id="post-author" label={t('admin.blog_post_form.author')} info={t('admin.blog_post_form.tips.author')} error={errors['data.blog_author_id']} hint={t('admin.blog_post_form.author_hint')}>
              <Select id="post-author" value={form.blog_author_id} onChange={(event) => patch({ blog_author_id: event.target.value })}>
                <option value="">{t('admin.blog_post_form.no_author_selected')}</option>
                {authors.map((author) => <option key={author.id} value={author.id}>{author.name}</option>)}
              </Select>
            </Field>
          </Card>

          <Card title={t('admin.blog_post_form.related_posts')} headerActions={<InfoTip label={t('kit.about_field', { field: t('admin.blog_post_form.related_posts') })} align="end">{t('admin.blog_post_form.tips.related')}</InfoTip>}>
            <Stack gap="2">
              <Text tone="muted" size="caption">{t('admin.blog_post_form.related_posts_hint', { max: relatedMax })}</Text>
              {relatedChosen.length > 0 ? (
                <ol className="flex flex-col gap-1">
                  {relatedChosen.map((option) => (
                    <li key={option.id} className="flex items-center justify-between gap-2">
                      <Text as="span" truncate>{option.name}</Text>
                      <Button type="button" variant="ghost" size="sm" onClick={() => patch({ related_post_ids: form.related_post_ids.filter((id) => id !== option.id) })}>{t('admin.blog_post_form.remove')}</Button>
                    </li>
                  ))}
                </ol>
              ) : null}
              {relatedChosen.length < relatedMax ? (
                <SearchableSelect
                  options={relatedOptions.filter((option) => !form.related_post_ids.includes(option.id))}
                  valueKey="id"
                  value=""
                  onChange={(option) => patch({ related_post_ids: [...form.related_post_ids, option.id] })}
                  placeholder={t('admin.blog_post_form.add_a_related_post')}
                  searchPlaceholder={t('admin.blog_post_form.search_posts')}
                  ariaLabel={t('admin.blog_post_form.add_a_related_post')}
                />
              ) : null}
              <FormFieldError field="post-related" error={errors['data.related_post_ids']} />
            </Stack>
          </Card>

          <Card title={t('admin.blog_post_form.seo')}>
            <Stack gap="3">
              <Text tone="muted" size="caption">{t('admin.blog_post_form.seo_for_language', { language: languageName(language) })}</Text>
              <Field id="post-meta-title" label={t('admin.blog_post_form.meta_title')} info={t('admin.blog_post_form.tips.meta_title')} error={textError('meta_title')}>
                <Input id="post-meta-title" maxLength={limits?.meta_title.max} dir={textDir} placeholder={text.title || t('admin.blog_post_form.uses_the_post_title')} value={text.meta_title} onChange={(event) => patchText({ meta_title: event.target.value })} />
              </Field>
              {limits ? <Counter value={text.meta_title || text.title} unit="characters" max={limits.meta_title.max} inheritedFrom={text.meta_title === '' ? 'title' : undefined} /> : null}
              <Field id="post-meta-description" label={t('admin.blog_post_form.meta_description')} info={t('admin.blog_post_form.tips.meta_description')} error={textError('meta_description')}>
                <Textarea id="post-meta-description" maxLength={limits?.meta_description.max_length} rows={3} dir={textDir} placeholder={text.excerpt || t('admin.blog_post_form.uses_the_post_excerpt')} value={text.meta_description} onChange={(event) => patchText({ meta_description: event.target.value })} />
              </Field>
              {limits ? <Counter value={text.meta_description || text.excerpt} unit="characters" max={limits.meta_description.max} inheritedFrom={text.meta_description === '' ? 'excerpt' : undefined} /> : null}
              <Stack gap="2">
                <Text weight="medium">{t('admin.blog_post_form.search_preview')}</Text>
                <Text tone="muted" size="caption" dir="ltr">{slugPreview}</Text>
                <Text weight="medium" dir={textDir}>{text.meta_title || text.title || t('admin.blog_post_form.uses_the_post_title')}</Text>
                <Text tone="muted" dir={textDir}>{text.meta_description || text.excerpt || t('admin.blog_post_form.uses_the_post_excerpt')}</Text>
              </Stack>
              <Field id="post-keyword" label={t('admin.blog_post_form.primary_keyword')} info={t('admin.blog_post_form.tips.primary_keyword')} error={textError('primary_keyword')} hint={t('admin.blog_post_form.primary_keyword_hint')}>
                <Input id="post-keyword" maxLength={120} dir={textDir} value={text.primary_keyword} onChange={(event) => patchText({ primary_keyword: event.target.value })} />
              </Field>
              <Field id="post-canonical" label={t('admin.blog_post_form.canonical_url')} info={t('admin.blog_post_form.tips.canonical_url')} error={errors['data.canonical_url']} hint={t('admin.blog_post_form.canonical_url_hint')}>
                <Input id="post-canonical" type="url" dir="ltr" maxLength={2048} placeholder={`https://${slugPreview}`} value={form.canonical_url} onChange={(event) => patch({ canonical_url: event.target.value })} />
              </Field>
              <Field id="post-noindex" label={t('admin.blog_post_form.hide_from_search_engines')} info={t('admin.blog_post_form.tips.hide_from_search')} hint={t('admin.blog_post_form.adds_a_noindex_tag_so_search_engines_will')}>
                <Switch id="post-noindex" checked={form.hide_from_search} label={t('admin.blog_post_form.hide_from_search_engines')} onChange={(checked) => patch({ hide_from_search: checked })} />
              </Field>
            </Stack>
          </Card>
        </div>
      </form>
      )}
      </Tabs>
      {editing && form.trashed ? (
        <Card title={t('admin.blog_post_form.in_the_trash')}>
          <Stack gap="3">
            <Text>{t('admin.blog_post_form.in_the_trash_description')}</Text>
            <Cluster>
              <Button type="button" variant="secondary" disabled={restore.isPending} onClick={() => postId && restore.mutate(postId)}>{t('admin.blog_post_form.restore_post')}</Button>
            </Cluster>
          </Stack>
        </Card>
      ) : null}
      {editing && !form.trashed && mode === 'form' ? (
        <Card title={t('admin.blog_post_form.danger_zone')}>
          <Cluster>
            <Button type="button" variant="danger-outline" onClick={() => setConfirm('delete')}>{t('admin.blog_post_form.delete_this_post')}</Button>
          </Cluster>
        </Card>
      ) : null}
      {mode === 'form' ? (
      <StickySaveBar
        aboveMobileNav
        formId={FORM_ID}
        busy={save.isPending}
        busyLabel={t('admin.blog_post_form.saving')}
        saveLabel={published ? t('admin.blog_post_form.update') : t('admin.blog_post_form.save_draft')}
      />
      ) : null}
      <ConfirmModal title={confirm === null ? '' : confirmTitles[confirm]} dialogId="post-confirm" open={confirm !== null} locked={save.isPending || unpublish.isPending || remove.isPending} onClose={() => setConfirm(null)} onConfirm={() => {
            if (confirm === 'publish') submitPost('publish');
            if (confirm === 'unpublish') unpublishPost();
            if (confirm === 'delete') removePost();
          }} confirmLabel={confirm === null ? '' : confirmLabels[confirm]} impact={confirm === 'delete' ? t('admin.blog_post_form.delete_impact', { title: postTitle || t('admin.blog_post_form.untitled_post') }) : undefined} busy={save.isPending || unpublish.isPending || remove.isPending} busyLabel={t('admin.blog_post_form.working')} variant={confirm === 'delete' ? 'danger' : 'confirm'}>
        <Text>
          {confirm === 'delete' && t('admin.blog_post_form.this_deletes_the_post_and_every_image_it')}
          {confirm === 'unpublish' && t('admin.blog_post_form.its_original_publication_date_will_be_kept')}
          {confirm === 'publish' && t('admin.blog_post_form.it_becomes_visible_on_the_blog')}
        </Text>
      </ConfirmModal>
      <ConfirmModal title={t('admin.blog_post_form.delete_this_image')} dialogId="post-image-delete" open={imageToDelete !== null} locked={false} onClose={() => setImageToDelete(null)} onConfirm={() => {
            patch({ inline_images: form.inline_images.filter((_, itemIndex) => itemIndex !== imageToDelete) });
            setImageToDelete(null);
          }} confirmLabel={t('admin.blog_post_form.delete_image')} busy={false} busyLabel={t('admin.blog_post_form.working')} variant="danger">
        <Text>{imageInBody ? t('admin.blog_post_form.image_in_use_warning') : ''}{t('admin.blog_post_form.image_delete_description')}</Text>
      </ConfirmModal>
      <FormModal title={t('admin.blog_post_form.new_category_heading')} dialogId="post-category-create" busyLabel={t('admin.blog_post_form.working')} submitLabel={t('admin.blog_post_form.create_category')} {...categoryModal.modal}>
        <Field id="post-new-category-en" label={t('admin.blog_categories.name_english')} required error={categoryModal.errors.name_en}>
          <Input required maxLength={120} value={categoryModal.fields.name_en} onChange={(event) => categoryModal.set({ name_en: event.target.value })} />
        </Field>
        <Field id="post-new-category-ar" label={t('admin.blog_categories.name_arabic')} required error={categoryModal.errors.name_ar}>
          <Input dir="rtl" required maxLength={120} value={categoryModal.fields.name_ar} onChange={(event) => categoryModal.set({ name_ar: event.target.value })} />
        </Field>
      </FormModal>
      <FormModal title={t('admin.blog_post_form.import_article')} subtitle={t('admin.blog_post_form.paste_markdown_with_yaml_front_matter_this_fills')} dialogId="post-import" busyLabel={t('admin.blog_post_form.reading')} submitLabel={t('admin.blog_post_form.fill_form')} {...importer.modal}>
        <Field id="post-import-markdown" label={t('admin.blog_post_form.markdown_with_yaml_front_matter')} required hint={t('admin.blog_post_form.maximum_200_kb_images_are_not_imported')} error={importer.errors.markdown}>
          <Textarea id="post-import-markdown" rows={6} dir="ltr" required placeholder={t('admin.blog_post_form.markdown_placeholder')} value={importer.fields.markdown} onChange={(event) => importer.set({ markdown: event.target.value })} />
        </Field>
      </FormModal>
    </Page>
  );
}
