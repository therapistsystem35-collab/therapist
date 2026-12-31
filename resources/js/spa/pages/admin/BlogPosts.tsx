import { useTableView } from './useTableView';
import { useListState } from '@/lib/admin/listState';
import { ArrowUpRightIcon, EyeIcon, Icon, NewspaperIcon, PencilIcon, RotateCcwIcon } from '@/components/common/icons';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Badge } from '@/components/common/Badge';
import { StatusBadge } from '@/components/common/admin/StatusBadge';
import { ButtonAnchor, ButtonLink } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { FilterBar } from '@/components/common/FilterBar';
import { ListRow } from '@/components/common/List';
import { RowActions } from '@/components/common/RowActions';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { useBlogPosts, useRestoreBlogPost, type BlogPostRow as PostRow } from '../../lib/api/admin/blog';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';
import { formatDate, toDate } from '@/lib/admin/format';

/** The list answers `Published` or `Draft`; the badge label comes from the one admin status map. */
const isPublished = (row: PostRow) => row.status === 'Published';
const rowStatus = (row: PostRow) => (isPublished(row) ? 'published' : 'draft');
/** A trashed post shows "Deleted" (not a status of the admin map) instead of its old status. */
const statusBadge = (row: PostRow) => (row.trashed ? <Badge tone="neutral">{t('admin.blog_posts.deleted')}</Badge> : <StatusBadge status={rowStatus(row)} />);

/** The server words a change inside the last day as "5 minutes ago" or "3 hours ago"; those stay. Older ones become the shared date. */
const WITHIN_A_DAY = /^(just now|\d+ (second|minute|hour)s? ago)$/i;

/** A date the server already formatted ("Jan 2, 2026", "Jan 3, 2026 09:00"), in the shared admin date format; unreadable text stays as sent. */
const sharedDate = (value: string): string => (toDate(value) === null ? value : formatDate(value));

/** "Updated": the server's relative label inside 24 hours, else the shared date; the exact date and time is the hover. Needs backend: the raw timestamp, so `formatRelativeOrDate` can do this. */
const updatedLabel = (row: PostRow): string => {
  if (row.updated_at === null) {
    return '—';
  }
  if (WITHIN_A_DAY.test(row.updated_at.trim()) || row.updated_exact === null) {
    return row.updated_at;
  }

  return sharedDate(row.updated_exact);
};

/** The languages the post is written in: "EN", "EN · FR". */
const languageBadge = (row: PostRow) => <Badge tone="neutral">{row.languages.join(' · ')}</Badge>;

export function BlogPostsPage() {
  usePageMeta({ title: t('admin.blog_posts.blog_posts'), breadcrumbs: [{ url: null, label: t('admin.blog_posts.blog_posts') }] });
  const [search, setSearch] = useListState('search', '');
  const [status, setStatus] = useListState('status', '');
  const [locale, setLocale] = useListState('locale', '');
  const [category, setCategory] = useListState('category', '');
  const [page, setPage] = useListState('page', 1);

  const list = useBlogPosts({ search: search.trim(), status, locale, category, page });
  const restore = useRestoreBlogPost();

  const rows = list.data?.data ?? [];
  const meta = list.data?.meta;
  const options = list.data?.options;
  const filtered = search.trim() !== '' || status !== '' || locale !== '' || category !== '';

  const actionsFor = (row: PostRow) => (row.trashed ? (
    <RowActions
      appearance="admin"
      label={row.title}
      primary={{ label: t('admin.blog_posts.restore'), icon: <Icon icon={RotateCcwIcon} />, onSelect: () => restore.mutate(row.id) }}
      items={[{ label: t('admin.blog_posts.preview'), icon: <Icon icon={EyeIcon} />, href: row.preview_url }]}
    />
  ) : (
    <RowActions
      appearance="admin"
      label={row.title}
      primary={{ label: t('admin.blog_posts.edit'), icon: <Icon icon={PencilIcon} />, to: `/admin-dashboard/blog-posts/${encodeURIComponent(row.id)}/edit` }}
      items={[
        ...(row.view_url ? [{ label: t('admin.blog_posts.view_on_site'), icon: <Icon icon={ArrowUpRightIcon} />, href: row.view_url }] : []),
        { label: t('admin.blog_posts.preview'), icon: <Icon icon={EyeIcon} />, href: row.preview_url },
      ]}
    />
  ));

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
      primary: true,
      header: t('admin.blog_posts.title'),
      wrap: true,
      render: (row) => (
        <span className="flex flex-wrap items-center gap-2">
          {languageBadge(row)}
          <strong>{row.title}</strong>
        </span>
      ),
    },
    { key: 'category', header: t('admin.blog_posts.category') },
    { key: 'status', header: t('admin.blog_posts.status'), render: (row) => statusBadge(row) },
    { key: 'published_at', header: t('admin.blog_posts.published'), hideBelow: 'lg', render: (row) => (row.published_at === null ? '—' : sharedDate(row.published_at)) },
    { key: 'updated_at', header: t('admin.blog_posts.updated'), render: (row) => <span title={row.updated_exact ?? undefined}>{updatedLabel(row)}</span> },
    {
      key: 'actions',
      header: <span className="sr-only">{t('admin.blog_posts.actions')}</span>,
      align: 'end',
      sticky: 'end',
      render: actionsFor,
    },
  ];
  const tableView = useTableView('BlogPosts', columns, 'xl');

  return (
    <Page>
      <PageHeader
        layout="admin"
        title={t('admin.blog_posts.blog_posts')}
        subtitle={t('admin.blog_posts.posts_appear_on_the_public_blog_at_en')}
        actions={
          <>
            {tableView.control}
            <ButtonLink to="/admin-dashboard/blog-posts/authors" variant="secondary">{t('admin.blog_posts.manage_authors')}</ButtonLink>
            {list.data?.blog_url ? <ButtonAnchor href={list.data.blog_url} target="_blank" rel="noreferrer" variant="secondary">{t('admin.blog_posts.view_blog')}</ButtonAnchor> : null}
            <ButtonLink to="/admin-dashboard/blog-posts/create" variant="primary">{t('admin.blog_posts.write_a_post')}</ButtonLink>
          </>
        }
      />

      <FilterBar
        appearance="admin"
        activeCount={[search.trim() !== '', status !== '', locale !== '', category !== ''].filter(Boolean).length}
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
                { value: '', label: t('admin.blog_posts.all_statuses') },
                { value: 'draft', label: t('admin.blog_posts.draft') },
                { value: 'published', label: t('admin.blog_posts.published') },
                { value: 'trashed', label: t('admin.blog_posts.deleted') },
              ]}
              onChange={(value) => { setStatus(value); setPage(1); }}
            />
            <FilterSelect
              label={t('admin.blog_posts.language')}
              value={locale}
              options={[
                { value: '', label: t('admin.blog_posts.all_languages') },
                { value: 'en', label: t('admin.blog_posts.english') },
                { value: 'ar', label: t('admin.blog_posts.arabic') },
                { value: 'fr', label: t('admin.blog_posts.french') },
              ]}
              onChange={(value) => { setLocale(value); setPage(1); }}
            />
            <FilterSelect
              label={t('admin.blog_posts.category')}
              value={category}
              options={[{ value: '', label: t('admin.blog_posts.all_categories') }, ...(options?.categories ?? []).map((item) => ({ value: item.id, label: item.name }))]}
              onChange={(value) => { setCategory(value); setPage(1); }}
            />
          </>
        }
      />

      <DataTable
        appearance="admin"
        columns={tableView.columns} density={tableView.density}
        rows={rows}
        rowKey={(row) => row.id}
        loading={list.isPending}
        refetching={list.isFetching && !list.isPending}
        error={list.isError && list.data === undefined}
        onRetry={() => void list.refetch()}
        mobileBelow="xl"
        mobile={(row) => (
          <ListRow
            leading={row.thumbnail ? <img src={row.thumbnail} alt="" width={64} height={36} /> : undefined}
            title={<span className="flex flex-wrap items-center gap-2">{languageBadge(row)}<span>{row.title}</span></span>}
            meta={(
              <span className="flex min-w-0 flex-col gap-0.5">
                <span>{row.category}</span>
                <span>{t('admin.blog_posts.published')}: {row.published_at === null ? '—' : sharedDate(row.published_at)}</span>
                <span title={row.updated_exact ?? undefined}>{t('admin.blog_posts.updated')}: {updatedLabel(row)}</span>
              </span>
            )}
            status={statusBadge(row)}
            actions={actionsFor(row)}
          />
        )}
        pagination={meta && meta.last_page > 1 ? { mode: 'cursor', currentPage: meta.current_page, perPage: meta.per_page, total: meta.total, hasPrev: meta.current_page > 1, hasMore: meta.current_page < meta.last_page, onPrev: () => setPage((current) => Math.max(1, current - 1)), onNext: () => setPage((current) => current + 1), label: t('admin.blog_posts.posts') } : undefined}
        empty={
          <EmptyState
            appearance="admin"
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
