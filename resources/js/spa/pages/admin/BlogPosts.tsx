import { useState } from 'react';
import { ArrowUpRightIcon, EyeIcon, Icon, NewspaperIcon, PencilIcon } from '@/components/common/icons';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Badge } from '@/components/common/Badge';
import { ButtonAnchor, ButtonLink } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { FilterBar } from '@/components/common/FilterBar';
import { ListRow } from '@/components/common/List';
import { RowActions } from '@/components/common/RowActions';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { useBlogPosts, type BlogPostRow as PostRow } from '../../lib/api/admin/blog';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

/** The list answers `Published` or `Draft`; the label shown comes from the language file. */
const isPublished = (row: PostRow) => row.status === 'Published';
const statusLabel = (row: PostRow) => (isPublished(row) ? t('admin.blog_posts.published') : t('admin.blog_posts.draft'));

export function BlogPostsPage() {
  usePageMeta({ title: t('admin.blog_posts.blog_posts'), breadcrumbs: [{ url: null, label: t('admin.blog_posts.blog_posts') }] });
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('');
  const [locale, setLocale] = useState('');
  const [category, setCategory] = useState('');
  const [page, setPage] = useState(1);

  const list = useBlogPosts({ search: search.trim(), status, locale, category, page });

  const rows = list.data?.data ?? [];
  const meta = list.data?.meta;
  const options = list.data?.options;
  const filtered = search.trim() !== '' || status !== '' || locale !== '' || category !== '';

  const actionsFor = (row: PostRow) => (
    <RowActions
      label={row.title}
      primary={{ label: t('admin.blog_posts.edit'), icon: <Icon icon={PencilIcon} />, to: `/admin-dashboard/blog-posts/${encodeURIComponent(row.id)}/edit` }}
      items={[
        ...(row.view_url ? [{ label: t('admin.blog_posts.view_on_site'), icon: <Icon icon={ArrowUpRightIcon} />, href: row.view_url }] : []),
        { label: t('admin.blog_posts.preview'), icon: <Icon icon={EyeIcon} />, href: row.preview_url },
      ]}
    />
  );

  const clear = () => {
    setSearch('');
    setStatus('');
    setLocale('');
    setCategory('');
    setPage(1);
  };

  const columns: DataTableColumn<PostRow>[] = [
    {
      key: 'image',
      header: t('admin.blog_posts.image'),
      render: (row) => (row.thumbnail ? <img src={row.thumbnail} alt="" width={85} height={48} /> : '—'),
    },
    {
      key: 'title',
      header: t('admin.blog_posts.title'),
      wrap: true,
      render: (row) => (
        <span className="flex flex-wrap items-center gap-2">
          <strong>{row.title}</strong>
          <Badge tone="neutral">{row.locale}</Badge>
        </span>
      ),
    },
    { key: 'category', header: t('admin.blog_posts.category') },
    { key: 'status', header: t('admin.blog_posts.status'), render: (row) => <Badge tone={isPublished(row) ? 'success' : 'neutral'}>{statusLabel(row)}</Badge> },
    { key: 'published_at', header: t('admin.blog_posts.published'), hideBelow: 'lg', render: (row) => row.published_at ?? '—' },
    { key: 'updated_at', header: t('admin.blog_posts.updated'), render: (row) => <span title={row.updated_exact ?? undefined}>{row.updated_at}</span> },
    {
      key: 'actions',
      header: <span className="sr-only">{t('admin.blog_posts.actions')}</span>,
      align: 'end',
      render: actionsFor,
    },
  ];

  return (
    <Page>
      <PageHeader
        title={t('admin.blog_posts.blog_posts')}
        subtitle={t('admin.blog_posts.posts_appear_on_the_public_blog_at_en')}
        actions={
          <span className="flex flex-wrap items-center gap-2">
            {list.data?.blog_url ? <ButtonAnchor href={list.data.blog_url} target="_blank" rel="noreferrer" variant="secondary">{t('admin.blog_posts.view_blog')}</ButtonAnchor> : null}
            <ButtonLink to="/admin-dashboard/blog-posts/create" variant="primary">{t('admin.blog_posts.write_a_post')}</ButtonLink>
          </span>
        }
      />

      <FilterBar
        search={{ value: search, onChange: (value) => { setSearch(value); setPage(1); }, placeholder: t('admin.blog_posts.search_by_title'), debounceMs: 300 }}
        active={filtered}
        onClear={clear}
        busy={list.isFetching}
        filters={
          <>
            <FilterSelect
              label={t('admin.blog_posts.status')}
              value={status}
              options={[
                { value: '', label: t('admin.blog_posts.status') },
                { value: 'draft', label: t('admin.blog_posts.draft') },
                { value: 'published', label: t('admin.blog_posts.published') },
              ]}
              onChange={(value) => { setStatus(value); setPage(1); }}
            />
            {options?.arabic_enabled ? (
              <FilterSelect
                label={t('admin.blog_posts.language')}
                value={locale}
                options={[
                  { value: '', label: t('admin.blog_posts.language') },
                  { value: 'en', label: t('admin.blog_posts.english') },
                  { value: 'ar', label: t('admin.blog_posts.arabic') },
                ]}
                onChange={(value) => { setLocale(value); setPage(1); }}
              />
            ) : null}
            <FilterSelect
              label={t('admin.blog_posts.category')}
              value={category}
              options={[{ value: '', label: t('admin.blog_posts.category') }, ...(options?.categories ?? []).map((item) => ({ value: item.id, label: item.name }))]}
              onChange={(value) => { setCategory(value); setPage(1); }}
            />
          </>
        }
      />

      <DataTable
        columns={columns}
        rows={rows}
        rowKey={(row) => row.id}
        loading={list.isPending}
        refetching={list.isFetching && !list.isPending}
        error={list.isError && list.data === undefined}
        onRetry={() => void list.refetch()}
        mobile={(row) => <ListRow title={row.title} meta={`${row.category} · ${statusLabel(row)}`} actions={actionsFor(row)} />}
        pagination={meta && meta.last_page > 1 ? { mode: 'cursor', currentPage: meta.current_page, perPage: meta.per_page, total: meta.total, hasPrev: meta.current_page > 1, hasMore: meta.current_page < meta.last_page, onPrev: () => setPage((current) => Math.max(1, current - 1)), onNext: () => setPage((current) => current + 1), label: t('admin.blog_posts.posts') } : undefined}
        empty={
          <EmptyState
            icon={NewspaperIcon}
            title={filtered ? t('admin.blog_posts.no_matching_blog_posts') : t('admin.blog_posts.no_blog_posts_yet')}
            description={filtered ? t('admin.blog_posts.try_a_different_search_or_filter') : t('admin.blog_posts.posts_appear_on_the_public_blog_at_en')}
            action={filtered ? undefined : <ButtonLink to="/admin-dashboard/blog-posts/create" variant="primary">{t('admin.blog_posts.write_your_first_post')}</ButtonLink>}
          />
        }
      />
    </Page>
  );
}
