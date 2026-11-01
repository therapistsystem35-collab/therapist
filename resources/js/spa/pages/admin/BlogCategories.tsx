import { useEffect, useState, type FormEvent } from 'react';
import { isAxiosError } from 'axios';
import { TagIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate, useParams } from 'react-router-dom';
import { PageFrame } from '../../components/ui/PageFrame';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { BusyButton } from '../../components/loading/BusyButton';
import { SectionOverlay } from '../../components/loading/SectionOverlay';
import { TableOverlay } from '../../components/loading/TableOverlay';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';

type Category = {
  id: string;
  name_en: string;
  name_ar: string;
  slug: string;
  description_en: string | null;
  description_ar: string | null;
  is_active: boolean;
  sort_order: number;
  posts_count: number;
};

type ListPayload = { data: Category[]; meta: { arabic_enabled: boolean } };
type ShowPayload = { data: Category; meta: { arabic_enabled: boolean; delete_message: string } };

export function BlogCategoriesPage() {
  const stylesReady = usePageStyles({ page: [], bundles: adminBundleStyles('Blog') });
  usePageMeta({ title: 'Blog Categories', breadcrumbs: [{ url: null, label: 'Blog Categories' }] });
  const queryClient = useQueryClient();
  const [search, setSearch] = useState('');
  const [debounced, setDebounced] = useState('');
  const [pendingDelete, setPendingDelete] = useState<Category | null>(null);

  useEffect(() => {
    const timer = window.setTimeout(() => setDebounced(search.trim()), 300);
    return () => window.clearTimeout(timer);
  }, [search]);

  const list = useQuery({
    queryKey: queryKeys.admin.blogCategories(debounced),
    queryFn: async () => (await api.get<ListPayload>('/admin/blog-categories', { params: { search: debounced || undefined } })).data,
  });

  const toggle = useMutation({
    mutationFn: async (category: Category) => api.patch(`/admin/blog-categories/${encodeURIComponent(category.id)}/active`, { is_active: !category.is_active }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['admin', 'blog-categories'] }),
  });

  const reorder = useMutation({
    mutationFn: async (ids: string[]) => api.post('/admin/blog-categories/reorder', { ids }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['admin', 'blog-categories'] }),
  });

  const remove = useMutation({
    mutationFn: async (id: string) => (await api.delete<{ title: string; body?: string }>(`/admin/blog-categories/${encodeURIComponent(id)}`)).data,
    onSuccess: async (payload) => {
      setPendingDelete(null);
      toast({ title: payload.title, status: 'success' });
      await queryClient.invalidateQueries({ queryKey: ['admin', 'blog-categories'] });
    },
    onError: (error) => {
      setPendingDelete(null);
      const data = isAxiosError(error) ? error.response?.data as { title?: string; body?: string } : undefined;
      toast({ title: data?.title || 'Category not deleted', body: data?.body, status: 'danger' });
    },
  });

  const rows = list.data?.data ?? [];
  const arabic = list.data?.meta.arabic_enabled ?? false;
  const loading = !stylesReady || list.isPending;
  const filtered = debounced !== '';

  const move = (index: number, direction: -1 | 1) => {
    const next = rows.slice();
    const target = index + direction;
    if (target < 0 || target >= next.length) {
      return;
    }
    const [item] = next.splice(index, 1);
    next.splice(target, 0, item);
    reorder.mutate(next.map((row) => row.id));
  };

  return (
    <PageFrame>
      <AdminPageHeader title="Blog Categories" subtitle="Categories group posts on the blog and appear as filters at the top of it." />
      <div className="tm-settings-card__actions">
        <input type="search" className="tm-input" placeholder="Search" aria-label="Search categories" value={search} onChange={(event) => setSearch(event.target.value)} />
        <PanelLink to="/admin-dashboard/blog-categories/create" className="pcd-btn pcd-btn--primary pcd-btn--section-edit"><span className="pcd-btn__label">Create category</span></PanelLink>
      </div>
      {loading ? <SectionOverlay show message="Loading categories…" /> : rows.length === 0 ? (
        <EmptyState icon={TagIcon} title={filtered ? 'No matching categories' : 'No categories yet'} description={filtered ? 'Try a different search.' : 'Categories group your posts on the blog, so readers can find related articles.'} actions={filtered ? undefined : <PanelLink to="/admin-dashboard/blog-categories/create" className="pcd-btn pcd-btn--primary"><span className="pcd-btn__label">Create category</span></PanelLink>} />
      ) : (
        <div className={`system-errors-page__table-wrap${list.isFetching ? ' is-loading' : ''}`} role="region" aria-label="Blog categories" tabIndex={0}>
          <TableOverlay show={list.isFetching && !list.isPending} />
          <table className="system-errors-page__table">
            <thead>
              <tr>
                <th scope="col">Name (English)</th>
                {arabic && <th scope="col">Name (Arabic)</th>}
                <th scope="col">Slug</th>
                <th scope="col">Posts</th>
                <th scope="col">Active</th>
                <th scope="col">Order</th>
                <th scope="col">Actions</th>
              </tr>
            </thead>
            <tbody>
              {rows.map((row, index) => (
                <tr key={row.id}>
                  <td>{row.name_en}</td>
                  {arabic && <td dir="rtl">{row.name_ar}</td>}
                  <td>{row.slug}</td>
                  <td>{row.posts_count}</td>
                  <td>
                    <input type="checkbox" aria-label={`Active ${row.name_en}`} checked={row.is_active} onChange={() => toggle.mutate(row)} />
                  </td>
                  <td>
                    {row.sort_order}
                    {!filtered && (
                      <>
                        <button type="button" className="pcd-btn" disabled={index === 0 || reorder.isPending} onClick={() => move(index, -1)}>Up</button>
                        <button type="button" className="pcd-btn" disabled={index === rows.length - 1 || reorder.isPending} onClick={() => move(index, 1)}>Down</button>
                      </>
                    )}
                  </td>
                  <td>
                    <PanelLink to={`/admin-dashboard/blog-categories/${encodeURIComponent(row.id)}/edit`}>Edit</PanelLink>
                    <button type="button" onClick={() => setPendingDelete(row)}>Delete</button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      <ConfirmModal title="Permanently delete category?" dialogId="blog-category-delete" variant="alert" open={pendingDelete !== null} locked={remove.isPending} onClose={() => { if (!remove.isPending) setPendingDelete(null); }} footer={
        <>
          <button type="button" className="tm-btn tm-btn--cancel" disabled={remove.isPending} onClick={() => setPendingDelete(null)}>Cancel</button>
          <button type="button" className="tm-btn tm-btn--danger" disabled={remove.isPending || pendingDelete === null} onClick={() => pendingDelete && remove.mutate(pendingDelete.id)}>
            <BusyButton busy={remove.isPending} idleLabel="Delete" busyLabel="Deleting…" />
          </button>
        </>
      }>
        <p className="tm-confirm-text">{pendingDelete ? (pendingDelete.posts_count > 0 ? `This category is used by ${pendingDelete.posts_count} ${pendingDelete.posts_count === 1 ? 'post' : 'posts'}, so it cannot be deleted.` : 'This cannot be undone.') : ''}</p>
      </ConfirmModal>
    </PageFrame>
  );
}

export function BlogCategoryFormPage() {
  const { categoryId } = useParams();
  const editing = Boolean(categoryId);
  const stylesReady = usePageStyles({ page: [], bundles: adminBundleStyles('Blog') });
  usePageMeta({ title: editing ? 'Edit category' : 'Create category', breadcrumbs: [{ url: '/admin-dashboard/blog-categories', label: 'Blog Categories' }, { url: null, label: editing ? 'Edit' : 'Create' }] });
  const navigate = useNavigate();
  const existing = useQuery({
    queryKey: queryKeys.admin.blogCategory(categoryId ?? ''),
    enabled: editing,
    queryFn: async () => (await api.get<ShowPayload>(`/admin/blog-categories/${encodeURIComponent(categoryId ?? '')}`)).data,
  });
  const catalog = useQuery({
    queryKey: queryKeys.admin.blogCategories(''),
    enabled: !editing,
    queryFn: async () => (await api.get<ListPayload>('/admin/blog-categories')).data,
  });
  const [nameEn, setNameEn] = useState('');
  const [nameAr, setNameAr] = useState('');
  const [descriptionEn, setDescriptionEn] = useState('');
  const [descriptionAr, setDescriptionAr] = useState('');
  const [active, setActive] = useState(true);
  const [order, setOrder] = useState(0);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [ready, setReady] = useState(!editing);

  useEffect(() => {
    if (!existing.data) {
      return;
    }
    const row = existing.data.data;
    setNameEn(row.name_en);
    setNameAr(row.name_ar);
    setDescriptionEn(row.description_en ?? '');
    setDescriptionAr(row.description_ar ?? '');
    setActive(row.is_active);
    setOrder(row.sort_order);
    setReady(true);
  }, [existing.data]);

  const save = useMutation({
    mutationFn: async () => {
      const body = { name_en: nameEn, name_ar: nameAr, description_en: descriptionEn, description_ar: descriptionAr, is_active: active, sort_order: order };
      const response = editing
        ? await api.put(`/admin/blog-categories/${encodeURIComponent(categoryId ?? '')}`, body)
        : await api.post('/admin/blog-categories', body);
      return response.data as { title: string };
    },
    onSuccess: (payload) => {
      toast({ title: payload.title, status: 'success' });
      navigate('/admin-dashboard/blog-categories');
    },
    onError: (error) => {
      if (!isAxiosError(error) || error.response?.status !== 422) {
        toast({ title: 'Save failed', status: 'danger' });
        return;
      }
      const bag = error.response.data?.errors ?? {};
      const mapped: Record<string, string> = {};
      Object.entries(bag).forEach(([key, messages]) => {
        if (Array.isArray(messages) && typeof messages[0] === 'string') {
          mapped[key] = messages[0];
        }
      });
      setErrors(mapped);
      toast({ title: 'Please fix the invalid fields', body: Object.values(mapped).slice(0, 4).join('\n'), status: 'danger' });
    },
  });

  const arabic = existing.data?.meta.arabic_enabled ?? catalog.data?.meta.arabic_enabled ?? false;
  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (!(event.currentTarget as HTMLFormElement).reportValidity()) {
      return;
    }
    save.mutate();
  };

  if (!stylesReady || (editing && !ready) || (!editing && catalog.isPending)) {
    return <PageFrame><SectionOverlay show message="Loading category…" /></PageFrame>;
  }

  return (
    <PageFrame>
      <AdminPageHeader title={editing ? 'Edit category' : 'Create category'} subtitle="Categories group posts on the blog and appear as filters at the top of it." />
      <form className="tm-settings-card" onSubmit={submit}>
        <div className="tm-grid">
          <div className="tm-field">
            <label className="tm-label" htmlFor="category-name-en">Name (English) <span className="tm-required">*</span></label>
            <input id="category-name-en" className={errors.name_en ? 'tm-input is-invalid' : 'tm-input'} required maxLength={120} value={nameEn} onChange={(event) => setNameEn(event.target.value)} />
            {errors.name_en && <span className="tm-error">{errors.name_en}</span>}
          </div>
          <div className="tm-field">
            <label className="tm-label" htmlFor="category-name-ar">Name (Arabic){arabic && <span className="tm-required"> *</span>}</label>
            <input id="category-name-ar" className="tm-input" dir="rtl" required={arabic} maxLength={120} value={nameAr} onChange={(event) => setNameAr(event.target.value)} />
            {errors.name_ar && <span className="tm-error">{errors.name_ar}</span>}
          </div>
          <div className="tm-field">
            <span className="tm-label">Active</span>
            <label className="tm-toggle" htmlFor="category-active">
              <input id="category-active" type="checkbox" checked={active} onChange={(event) => setActive(event.target.checked)} />
              <span className="tm-toggle__track" aria-hidden="true" />
              <span className="tm-toggle__text">{active ? 'On' : 'Off'}</span>
            </label>
            <p className="tm-confirm-hint">Inactive categories are hidden from the blog.</p>
          </div>
        </div>
        <details>
          <summary>More options</summary>
          <div className="tm-grid">
            <div className="tm-field">
              <label className="tm-label" htmlFor="category-description-en">Description (English)</label>
              <textarea id="category-description-en" className="tm-input" rows={3} value={descriptionEn} onChange={(event) => setDescriptionEn(event.target.value)} />
              <p className="tm-confirm-hint">Shown under the category title on the blog.</p>
            </div>
            <div className="tm-field">
              <label className="tm-label" htmlFor="category-description-ar">Description (Arabic)</label>
              <textarea id="category-description-ar" className="tm-input" dir="rtl" rows={3} value={descriptionAr} onChange={(event) => setDescriptionAr(event.target.value)} />
            </div>
            <div className="tm-field">
              <label className="tm-label" htmlFor="category-order">Order</label>
              <input id="category-order" type="number" min={0} className="tm-input" value={order} onChange={(event) => setOrder(Number(event.target.value))} />
              <p className="tm-confirm-hint">Lower numbers come first. You can also move rows in the list.</p>
            </div>
          </div>
        </details>
        <div className="tm-settings-card__actions">
          <button type="submit" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" disabled={save.isPending}>
            <BusyButton busy={save.isPending} idleLabel={editing ? 'Save changes' : 'Create'} busyLabel="Saving…" />
          </button>
          <PanelLink to="/admin-dashboard/blog-categories" className="pcd-btn pcd-btn--secondary">Cancel</PanelLink>
        </div>
      </form>
    </PageFrame>
  );
}
