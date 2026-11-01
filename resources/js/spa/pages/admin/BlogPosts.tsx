import { useEffect, useState } from 'react';
import { NewspaperIcon } from '@heroicons/react/24/outline';
import { useQuery } from '@tanstack/react-query';
import { PageFrame } from '../../components/ui/PageFrame';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { SectionOverlay } from '../../components/loading/SectionOverlay';
import { TableOverlay } from '../../components/loading/TableOverlay';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';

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
  meta: { total: number; per_page: number; current_page: number; last_page: number; from: number | null; to: number | null; blog_url: string };
  options: { arabic_enabled: boolean; categories: Option[] };
};

export function BlogPostsPage() {
  const stylesReady = usePageStyles({ page: [], bundles: adminBundleStyles('Blog') });
  usePageMeta({ title: 'Blog Posts', breadcrumbs: [{ url: null, label: 'Blog Posts' }] });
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
  const loading = !stylesReady || list.isPending;
  const filtered = debounced !== '' || status !== '' || locale !== '' || category !== '';

  return (
    <PageFrame>
      <AdminPageHeader title="Blog Posts" subtitle="Posts appear on the public blog at /en/blog once they are published." />
      <div className="tm-settings-card__actions">
        <input type="search" className="tm-input" placeholder="Search by title" aria-label="Search by title" value={search} onChange={(event) => setSearch(event.target.value)} />
        <select className="tm-input" aria-label="Status" value={status} onChange={(event) => { setStatus(event.target.value); setPage(1); }}>
          <option value="">Status</option>
          <option value="draft">Draft</option>
          <option value="published">Published</option>
        </select>
        {options?.arabic_enabled && (
          <select className="tm-input" aria-label="Language" value={locale} onChange={(event) => { setLocale(event.target.value); setPage(1); }}>
            <option value="">Language</option>
            <option value="en">English</option>
            <option value="ar">Arabic</option>
          </select>
        )}
        <select className="tm-input" aria-label="Category" value={category} onChange={(event) => { setCategory(event.target.value); setPage(1); }}>
          <option value="">Category</option>
          {(options?.categories ?? []).map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
        </select>
        {meta?.blog_url && <a className="pcd-btn pcd-btn--secondary" href={meta.blog_url} target="_blank" rel="noreferrer">View blog</a>}
        <PanelLink to="/admin-dashboard/blog-posts/create" className="pcd-btn pcd-btn--primary pcd-btn--section-edit"><span className="pcd-btn__label">Write a post</span></PanelLink>
      </div>
      {loading ? <SectionOverlay show message="Loading posts…" /> : rows.length === 0 ? (
        <EmptyState icon={NewspaperIcon} title={filtered ? 'No matching blog posts' : 'No blog posts yet'} description={filtered ? 'Try a different search or filter.' : 'Posts appear on the public blog at /en/blog once they are published.'} actions={filtered ? undefined : <PanelLink to="/admin-dashboard/blog-posts/create" className="pcd-btn pcd-btn--primary"><span className="pcd-btn__label">Write your first post</span></PanelLink>} />
      ) : (
        <div className={`system-errors-page__table-wrap${list.isFetching ? ' is-loading' : ''}`} role="region" aria-label="Blog posts" tabIndex={0}>
          <TableOverlay show={list.isFetching && !list.isPending} />
          <table className="system-errors-page__table">
            <thead>
              <tr>
                <th scope="col">Image</th>
                <th scope="col">Title</th>
                <th scope="col">Category</th>
                <th scope="col">Status</th>
                <th scope="col">Published</th>
                <th scope="col">Updated</th>
                <th scope="col">Actions</th>
              </tr>
            </thead>
            <tbody>
              {rows.map((row) => (
                <tr key={row.id}>
                  <td>{row.thumbnail ? <img className="blog-thumb" src={row.thumbnail} alt="" width={85} height={48} /> : null}</td>
                  <td className="blog-title-cell"><strong>{row.title}</strong> <span className="blog-locale-badge">{row.locale}</span></td>
                  <td>{row.category}</td>
                  <td>{row.status}</td>
                  <td>{row.published_at ?? '—'}</td>
                  <td title={row.updated_exact ?? undefined}>{row.updated_at}</td>
                  <td>
                    <PanelLink to={`/admin-dashboard/blog-posts/${encodeURIComponent(row.id)}/edit`}>Edit</PanelLink>
                    {row.view_url && <a href={row.view_url} target="_blank" rel="noreferrer">View on site</a>}
                    <a href={row.preview_url} target="_blank" rel="noreferrer">Preview</a>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          {meta && meta.last_page > 1 && (
            <div className="system-errors-page__pagination">
              <button type="button" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</button>
              <span>Showing {meta.from} to {meta.to} of {meta.total}</span>
              <button type="button" disabled={page >= meta.last_page} onClick={() => setPage(page + 1)}>Next</button>
            </div>
          )}
        </div>
      )}
    </PageFrame>
  );
}
