import { useEffect, useState } from 'react';
import { NewspaperIcon } from '@/components/common/icons';
import { useQuery } from '@tanstack/react-query';
import { FilterSelect } from '@/components/common/FilterSelect';
import { SearchInput } from '@/components/common/SearchInput';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Pagination } from '@/components/common/Pagination';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import type { RangePageMeta } from '../../lib/api/types';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

type PostRow = {
  id: string;
  title: string;
  locale: string;
  category: string;
  status: string;
  published_at: string | null;
  updated_at: string | null;
  updated_exact: string | null;
  thumbnail: string | null;
  view_url: string | null;
  preview_url: string;
};

type Option = { id: string; name: string };

type ListPayload = {
  data: PostRow[];
  meta: RangePageMeta & { blog_url: string };
  options: { arabic_enabled: boolean; categories: Option[] };
};

export function BlogPostsPage() {
  usePageMeta({ title: t('admin.blog_posts.blog_posts'), breadcrumbs: [{ url: null, label: t('admin.blog_posts.blog_posts') }] });
  const [search, setSearch] = useState('');
  const [debounced, setDebounced] = useState('');
  const [status, setStatus] = useState('');
  const [locale, setLocale] = useState('');
  const [category, setCategory] = useState('');
  const [page, setPage] = useState(1);

  useEffect(() => {
    const timer = window.setTimeout(() => {
      const next = search.trim();
      setDebounced((current) => {
        if (current !== next) {
          setPage(1);
        }
        return next;
      });
    }, 300);
    return () => window.clearTimeout(timer);
  }, [search]);

  const list = useQuery({
    queryKey: queryKeys.admin.blogPosts({ search: debounced, status, locale, category, page }),
    queryFn: async () => (await api.get<ListPayload>('/admin/blog-posts', {
      params: { search: debounced || undefined, status: status || undefined, locale: locale || undefined, category: category || undefined, page },
    })).data,
  });

  const rows = list.data?.data ?? [];
  const meta = list.data?.meta;
  const options = list.data?.options;
  const filtered = debounced !== '' || status !== '' || locale !== '' || category !== '';

  const columns: DataTableColumn<PostRow>[] = [
    {
      key: 'image',
      header: t('admin.blog_posts.image'),
      render: (row) => (row.thumbnail ? <img src={row.thumbnail} alt="" width={85} height={48} /> : '—'),
    },
    {
      key: 'title',
      header: t('admin.blog_posts.title'),
      render: (row) => (
        <span className="flex flex-wrap items-center gap-2">
          <strong>{row.title}</strong>
          <Badge tone="neutral">{row.locale}</Badge>
        </span>
      ),
    },
    { key: 'category', header: t('admin.blog_posts.category') },
    { key: 'status', header: t('admin.blog_posts.status'), render: (row) => <Badge tone={row.status === 'published' ? 'success' : 'neutral'}>{row.status}</Badge> },
    { key: 'published_at', header: t('admin.blog_posts.published'), render: (row) => row.published_at ?? '—' },
    { key: 'updated_at', header: t('admin.blog_posts.updated'), render: (row) => <span title={row.updated_exact ?? undefined}>{row.updated_at}</span> },
    {
      key: 'actions',
      header: t('admin.blog_posts.actions'),
      render: (row) => (
        <span className="flex flex-wrap items-center gap-2">
          <PanelLink to={`/admin-dashboard/blog-posts/${encodeURIComponent(row.id)}/edit`}>{t('admin.blog_posts.edit')}</PanelLink>
          {row.view_url ? <a href={row.view_url} target="_blank" rel="noreferrer">{t('admin.blog_posts.view_on_site')}</a> : null}
          <a href={row.preview_url} target="_blank" rel="noreferrer">{t('admin.blog_posts.preview')}</a>
        </span>
      ),
    },
  ];

  return (
    <Page>
      <PageHeader
        title={t('admin.blog_posts.blog_posts')}
        subtitle={t('admin.blog_posts.posts_appear_on_the_public_blog_at_en')}
        actions={
          <span className="flex flex-wrap items-center gap-2">
            {meta?.blog_url ? <a href={meta.blog_url} target="_blank" rel="noreferrer"><Button type="button" variant="secondary">{t('admin.blog_posts.view_blog')}</Button></a> : null}
            <PanelLink to="/admin-dashboard/blog-posts/create"><Button type="button" variant="primary">{t('admin.blog_posts.write_a_post')}</Button></PanelLink>
          </span>
        }
      />

      <Toolbar
        search={<SearchInput value={search} placeholder={t('admin.blog_posts.search_by_title')} onChange={setSearch} />}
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

      {list.isError && list.data === undefined ? (
        <ErrorState onRetry={() => void list.refetch()} retrying={list.isFetching} />
      ) : (
        <DataTable
          columns={columns}
          rows={rows}
          rowKey={(row) => row.id}
          loading={list.isPending || list.isFetching}
          empty={
            <EmptyState
              icon={NewspaperIcon}
              title={filtered ? t('admin.blog_posts.no_matching_blog_posts') : t('admin.blog_posts.no_blog_posts_yet')}
              description={filtered ? t('admin.blog_posts.try_a_different_search_or_filter') : t('admin.blog_posts.posts_appear_on_the_public_blog_at_en')}
              actions={filtered ? undefined : <PanelLink to="/admin-dashboard/blog-posts/create"><Button type="button" variant="primary">{t('admin.blog_posts.write_your_first_post')}</Button></PanelLink>}
            />
          }
        />
      )}

      {meta && meta.last_page > 1 ? (
        <Pagination
          variant="footer"
          total={meta.total}
          perPage={meta.per_page}
          currentPage={meta.current_page}
          hasMore={meta.current_page < meta.last_page}
          hasPrev={meta.current_page > 1}
          onNext={() => setPage(page + 1)}
          onPrev={() => setPage(Math.max(1, page - 1))}
          label={t('admin.blog_posts.posts')}
          busy={list.isFetching}
        />
      ) : null}
    </Page>
  );
}
