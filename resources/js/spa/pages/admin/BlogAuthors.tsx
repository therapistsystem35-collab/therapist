import { useListState } from '@/lib/admin/listState';
import { useState, type FormEvent } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { Avatar } from '@/components/common/Avatar';
import { Text } from '@/components/common/Text';
import { CircleCheckIcon, CircleMinusIcon, Icon, PencilIcon, Trash2Icon, UserIcon } from '@/components/common/icons';
import { Field } from '@/components/common/Field';
import { FileField } from '@/components/common/FileField';
import { Input } from '@/components/common/Input';
import { AdminSwitch } from '@/components/common/admin/AdminControls';
import { StatusBadge } from '@/components/common/admin/StatusBadge';
import { Textarea } from '@/components/common/Textarea';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Button, ButtonLink } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { FilterBar } from '@/components/common/FilterBar';
import { ListRow } from '@/components/common/List';
import { RowActions } from '@/components/common/RowActions';
import { FormSection } from '@/components/common/FormSection';
import { QueryBoundary } from '@/components/common/QueryBoundary';
import { StickySaveBar } from '@/components/common/StickySaveBar';
import { BackLink } from '@/components/common/layout/EntityHeader';
import { Cluster, Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import {
  useBlogAuthor,
  useBlogAuthors,
  useDeleteBlogAuthor,
  useSaveBlogAuthor,
  useSetBlogAuthorActive,
  type BlogAuthor as Author,
  type BlogAuthorDetail,
} from '../../lib/api/admin/blog';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

/** Authors live under Blog posts: /admin-dashboard/blog-posts/authors. */
const AUTHORS_PATH = '/admin-dashboard/blog-posts/authors';
const POSTS_CRUMB = { url: '/admin-dashboard/blog-posts', label: t('admin.blog_posts.blog_posts') };
const IMAGE_TYPES = 'image/jpeg,image/png,image/webp';

const postsLabel = (count: number) => `${count} ${count === 1 ? t('admin.blog_authors.post_one') : t('admin.blog_authors.post_other')}`;

/** "Maya Haddad, PT, DPT" */
const displayName = (author: Author) => (author.credentials ? `${author.name}, ${author.credentials}` : author.name);

const AuthorAvatar = ({ author, size = 'sm' }: { author: Author; size?: 'sm' | 'md' }) => (
  <Avatar src={author.photo_url} fallback={author.name.charAt(0).toUpperCase()} tone="auto" seed={author.name} size={size} />
);

export function BlogAuthorsPage() {
  usePageMeta({ title: t('admin.blog_authors.blog_authors'), breadcrumbs: [POSTS_CRUMB, { url: null, label: t('admin.blog_authors.authors') }] });
  const [search, setSearch] = useListState('search', '');
  const [pendingDelete, setPendingDelete] = useState<Author | null>(null);

  const list = useBlogAuthors(search.trim());
  const toggle = useSetBlogAuthorActive();
  const remove = useDeleteBlogAuthor();

  const rows = list.data?.data ?? [];
  const filtered = search.trim() !== '';

  const actionsFor = (row: Author) => (
    <RowActions
      appearance="admin"
      label={row.name}
      primary={{ label: t('admin.blog_authors.edit'), icon: <Icon icon={PencilIcon} />, to: `${AUTHORS_PATH}/${encodeURIComponent(row.id)}/edit` }}
      items={[
        row.is_active
          ? { label: t('admin.blog_authors.deactivate'), icon: <Icon icon={CircleMinusIcon} />, onSelect: () => toggle.mutate({ id: row.id, active: false }) }
          : { label: t('admin.blog_authors.activate'), icon: <Icon icon={CircleCheckIcon} />, onSelect: () => toggle.mutate({ id: row.id, active: true }) },
        { label: t('admin.blog_authors.delete'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', onSelect: () => setPendingDelete(row) },
      ]}
    />
  );

  const columns: DataTableColumn<Author>[] = [
    {
      key: 'name',
      primary: true,
      header: t('admin.blog_authors.name'),
      render: (row) => (
        <span className="flex items-center gap-3">
          <AuthorAvatar author={row} />
          <strong>{displayName(row)}</strong>
        </span>
      ),
    },
    { key: 'job_title', header: t('admin.blog_authors.job_title'), render: (row) => row.job_title ?? '—' },
    { key: 'slug', header: t('admin.blog_authors.slug'), hideBelow: 'lg' },
    { key: 'posts', header: t('admin.blog_authors.posts'), numeric: true, render: (row) => String(row.posts_count) },
    { key: 'active', header: t('admin.blog_authors.active'), render: (row) => <StatusBadge status={row.is_active ? 'active' : 'inactive'} /> },
    {
      key: 'actions',
      header: <span className="sr-only">{t('admin.blog_authors.actions')}</span>,
      align: 'end',
      sticky: 'end',
      render: actionsFor,
    },
  ];

  return (
    <Page>
      <BackLink to="/admin-dashboard/blog-posts" label={t('admin.blog_authors.back_to_posts')} />
      <PageHeader
        layout="admin"
        title={t('admin.blog_authors.blog_authors')}
        subtitle={t('admin.blog_authors.authors_subtitle')}
        actions={<ButtonLink to={`${AUTHORS_PATH}/create`} variant="primary">{t('admin.blog_authors.add_author')}</ButtonLink>}
      />
      <FilterBar
        appearance="admin"
        activeCount={filtered ? 1 : 0}
        search={{ value: search, onChange: setSearch, placeholder: t('admin.blog_authors.search'), debounceMs: 300 }}
        active={filtered}
        onClear={() => setSearch('')}
        busy={list.isFetching}
      />
      <DataTable
        appearance="admin"
        columns={columns}
        rows={rows}
        rowKey={(row) => row.id}
        loading={list.isPending}
        refetching={list.isFetching && !list.isPending}
        error={list.isError && list.data === undefined}
        onRetry={() => void list.refetch()}
        mobileBelow="xl"
        mobile={(row) => (
          <ListRow
            leading={<AuthorAvatar author={row} size="md" />}
            title={displayName(row)}
            meta={
              <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
                {row.job_title ? <Text as="span">{row.job_title}</Text> : null}
                <Text as="span">{postsLabel(row.posts_count)}</Text>
              </span>
            }
            status={<StatusBadge status={row.is_active ? 'active' : 'inactive'} />}
            actions={actionsFor(row)}
          />
        )}
        empty={
          <EmptyState
            appearance="admin"
            icon={UserIcon}
            title={filtered ? t('admin.blog_authors.no_matching_authors') : t('admin.blog_authors.no_authors_yet')}
            description={filtered ? t('admin.blog_authors.try_a_different_search') : t('admin.blog_authors.authors_subtitle')}
            action={filtered ? undefined : <ButtonLink to={`${AUTHORS_PATH}/create`} variant="primary">{t('admin.blog_authors.add_author')}</ButtonLink>}
          />
        }
      />
      <ConfirmModal
        title={t('admin.blog_authors.permanently_delete_author')}
        dialogId="author-delete"
        variant="alert"
        open={pendingDelete !== null}
        locked={remove.isPending}
        onClose={() => { if (!remove.isPending) setPendingDelete(null); }}
        onConfirm={() => pendingDelete && remove.mutate(pendingDelete.id, { onSettled: () => setPendingDelete(null) })}
        confirmLabel={t('admin.blog_authors.delete')}
        busy={remove.isPending}
        busyLabel={t('admin.blog_authors.deleting')}
        confirmDisabled={remove.isPending || pendingDelete === null || pendingDelete.posts_count > 0}
      >
        <Text>
          {pendingDelete
            ? (pendingDelete.posts_count > 0
              ? t('admin.blog_authors.this_author_is_credited_on', { count: postsLabel(pendingDelete.posts_count) })
              : t('admin.blog_authors.this_cannot_be_undone'))
            : ''}
        </Text>
      </ConfirmModal>
    </Page>
  );
}

export function BlogAuthorFormPage() {
  const { authorId } = useParams();
  const editing = Boolean(authorId);
  usePageMeta({
    title: editing ? t('admin.blog_authors.edit_author') : t('admin.blog_authors.add_author'),
    breadcrumbs: [POSTS_CRUMB, { url: AUTHORS_PATH, label: t('admin.blog_authors.authors') }, { url: null, label: editing ? t('admin.blog_authors.edit') : t('admin.blog_authors.create') }],
  });
  const navigate = useNavigate();
  const existing = useBlogAuthor(authorId ?? '');
  const catalog = useBlogAuthors('', !editing);
  const [name, setName] = useState('');
  const [slug, setSlug] = useState('');
  const [jobTitle, setJobTitle] = useState('');
  const [credentials, setCredentials] = useState('');
  const [bioEn, setBioEn] = useState('');
  const [bioAr, setBioAr] = useState('');
  const [bioFr, setBioFr] = useState('');
  const [linkedin, setLinkedin] = useState('');
  const [active, setActive] = useState(true);
  const [photo, setPhoto] = useState<File | null>(null);
  const [photoUrl, setPhotoUrl] = useState<string | null>(null);
  const [removePhoto, setRemovePhoto] = useState(false);

  const [loaded, setLoaded] = useState<BlogAuthorDetail | undefined>(undefined);
  if (existing.data && existing.data !== loaded) {
    const row = existing.data.data;
    setLoaded(existing.data);
    setName(row.name);
    setSlug(row.slug);
    setJobTitle(row.job_title ?? '');
    setCredentials(row.credentials ?? '');
    setBioEn(row.bio_en ?? '');
    setBioAr(row.bio_ar ?? '');
    setBioFr(row.bio_fr ?? '');
    setLinkedin(row.linkedin_url ?? '');
    setActive(row.is_active);
    setPhotoUrl(row.photo_url);
    setRemovePhoto(false);
    setPhoto(null);
  }

  const save = useSaveBlogAuthor(authorId ?? '');
  const errors = save.fieldErrors;
  const arabic = existing.data?.meta.arabic_enabled ?? catalog.data?.meta.arabic_enabled ?? false;

  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (!(event.currentTarget as HTMLFormElement).reportValidity()) {
      return;
    }
    save.mutate(
      { name, slug, job_title: jobTitle, credentials, bio_en: bioEn, bio_ar: bioAr, bio_fr: bioFr, linkedin_url: linkedin, is_active: active, photo, remove_photo: removePhoto },
      { onSuccess: () => navigate(AUTHORS_PATH) },
    );
  };

  const source = editing ? existing : catalog;
  const formId = 'blog-author-form';
  const showSaved = photoUrl !== null && !removePhoto && photo === null;

  return (
    <Page>
      <BackLink to={AUTHORS_PATH} label={t('admin.blog_authors.back_to_authors')} />
      <PageHeader layout="admin" title={editing ? t('admin.blog_authors.edit_author') : t('admin.blog_authors.add_author')} subtitle={t('admin.blog_authors.authors_subtitle')} />
      <QueryBoundary<unknown> query={source} variant="form">
        {() => (
          <form id={formId} className="flex flex-col gap-3" onSubmit={submit}>
            <FormSection title={t('admin.blog_authors.profile')} columns={2}>
              <Field id="author-name" label={t('admin.blog_authors.name')} info={t('admin.blog_authors.tips.name')} required error={errors.name}>
                <Input id="author-name" invalid={Boolean(errors.name)} required maxLength={120} value={name} onChange={(event) => setName(event.target.value)} />
              </Field>
              <Field id="author-slug" label={t('admin.blog_authors.slug')} info={t('admin.blog_authors.tips.slug')} error={errors.slug} hint={t('admin.blog_authors.slug_hint')}>
                <Input id="author-slug" dir="ltr" maxLength={160} value={slug} onChange={(event) => setSlug(event.target.value)} />
              </Field>
              <Field id="author-job-title" label={t('admin.blog_authors.job_title')} info={t('admin.blog_authors.tips.job_title')} error={errors.job_title} hint={t('admin.blog_authors.job_title_hint')}>
                <Input id="author-job-title" maxLength={120} value={jobTitle} onChange={(event) => setJobTitle(event.target.value)} />
              </Field>
              <Field id="author-credentials" label={t('admin.blog_authors.credentials')} info={t('admin.blog_authors.tips.credentials')} error={errors.credentials} hint={t('admin.blog_authors.credentials_hint')}>
                <Input id="author-credentials" maxLength={120} value={credentials} onChange={(event) => setCredentials(event.target.value)} />
              </Field>
              <Field id="author-linkedin" label={t('admin.blog_authors.linkedin_url')} info={t('admin.blog_authors.tips.linkedin_url')} error={errors.linkedin_url}>
                <Input id="author-linkedin" type="url" dir="ltr" maxLength={2048} placeholder={t('admin.blog_authors.linkedin_placeholder')} value={linkedin} onChange={(event) => setLinkedin(event.target.value)} />
              </Field>
            </FormSection>

            <FormSection title={t('admin.blog_authors.photo')} description={t('admin.blog_authors.photo_hint')}>
              {showSaved ? (
                <Stack gap="2">
                  <Avatar src={photoUrl} fallback={name.charAt(0).toUpperCase()} tone="auto" seed={name} size="md" />
                  <Cluster>
                    <Button type="button" variant="secondary" onClick={() => setRemovePhoto(true)}>{t('admin.blog_authors.remove_photo')}</Button>
                  </Cluster>
                </Stack>
              ) : (
                <Field id="author-photo" label={t('admin.blog_authors.photo')} info={t('admin.blog_authors.tips.photo')} error={errors.photo}>
                  <FileField id="author-photo" trigger="control" preview emptyLabel={t('admin.blog_authors.no_file_chosen')} accept={IMAGE_TYPES} onChange={(files) => setPhoto(files[0] ?? null)} />
                </Field>
              )}
            </FormSection>

            <FormSection title={t('admin.blog_authors.bio')} columns={2}>
              <Field id="author-bio-en" label={t('admin.blog_authors.bio_english')} info={t('admin.blog_authors.tips.bio')} error={errors.bio_en} hint={t('admin.blog_authors.bio_hint')}>
                <Textarea id="author-bio-en" rows={5} maxLength={2000} value={bioEn} onChange={(event) => setBioEn(event.target.value)} />
              </Field>
              <Field id="author-bio-ar" label={t('admin.blog_authors.bio_arabic')} info={t('admin.blog_authors.tips.bio')} error={errors.bio_ar} hint={arabic ? undefined : t('admin.blog_authors.bio_arabic_hint')}>
                <Textarea id="author-bio-ar" dir="rtl" rows={5} maxLength={2000} value={bioAr} onChange={(event) => setBioAr(event.target.value)} />
              </Field>
              <Field id="author-bio-fr" label={t('admin.blog_authors.bio_french')} info={t('admin.blog_authors.tips.bio')} error={errors.bio_fr} hint={t('admin.blog_authors.bio_french_hint')}>
                <Textarea id="author-bio-fr" rows={5} maxLength={2000} value={bioFr} onChange={(event) => setBioFr(event.target.value)} />
              </Field>
            </FormSection>

            <FormSection title={t('admin.blog_authors.settings')}>
              <Field id="author-active" label={t('admin.blog_authors.active')} info={t('admin.blog_authors.tips.active')} hint={t('admin.blog_authors.inactive_hint')}>
                <AdminSwitch id="author-active" checked={active} label={active ? t('admin.blog_authors.on') : t('admin.blog_authors.off')} onChange={setActive} />
              </Field>
            </FormSection>

            <StickySaveBar
              formId={formId}
              busy={save.isPending}
              busyLabel={t('admin.blog_authors.saving')}
              saveLabel={editing ? t('admin.blog_authors.save_changes') : t('admin.blog_authors.create')}
              onCancel={() => navigate(AUTHORS_PATH)}
            />
          </form>
        )}
      </QueryBoundary>
    </Page>
  );
}
