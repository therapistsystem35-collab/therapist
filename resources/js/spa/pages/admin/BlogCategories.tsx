import { Button } from '../../components/ui/Button';
import { useEffect, useState, type FormEvent } from 'react';
import { isAxiosError } from 'axios';
import { TagIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate, useParams } from 'react-router-dom';
import { Checkbox } from '../../components/form/Checkbox';
import { Input } from '../../components/form/Input';
import { Switch } from '../../components/form/Switch';
import { Textarea } from '../../components/form/Textarea';
import { PageFrame } from '../../components/ui/PageFrame';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { SectionOverlay } from '../../components/loading/SectionOverlay';
import { TableOverlay } from '../../components/loading/TableOverlay';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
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
  const loading = list.isPending;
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
        <Input type="search" placeholder="Search" aria-label="Search categories" value={search} onChange={(event) => setSearch(event.target.value)} />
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
                    <Checkbox aria-label={`Active ${row.name_en}`} checked={row.is_active} onChange={() => toggle.mutate(row)} />
                  </td>
                  <td>
                    {row.sort_order}
                    {!filtered && (
                      <>
                        <Button type="button" variant="secondary" disabled={index === 0 || reorder.isPending} onClick={() => move(index, -1)}>Up</Button>
                        <Button type="button" variant="secondary" disabled={index === rows.length - 1 || reorder.isPending} onClick={() => move(index, 1)}>Down</Button>
                      </>
                    )}
                  </td>
                  <td>
                    <PanelLink to={`/admin-dashboard/blog-categories/${encodeURIComponent(row.id)}/edit`}>Edit</PanelLink>
                    <Button type="button" variant="danger" onClick={() => setPendingDelete(row)}>Delete</Button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      <ConfirmModal title="Permanently delete category?" dialogId="blog-category-delete" variant="alert" open={pendingDelete !== null} locked={remove.isPending} onClose={() => { if (!remove.isPending) setPendingDelete(null); }}  onConfirm={() => pendingDelete && remove.mutate(pendingDelete.id)} confirmLabel="Delete" busy={remove.isPending} busyLabel="Deleting…" confirmDisabled={remove.isPending || pendingDelete === null}>
        <p className="tm-confirm-text">{pendingDelete ? (pendingDelete.posts_count > 0 ? `This category is used by ${pendingDelete.posts_count} ${pendingDelete.posts_count === 1 ? 'post' : 'posts'}, so it cannot be deleted.` : 'This cannot be undone.') : ''}</p>
      </ConfirmModal>
    </PageFrame>
  );
}

export function BlogCategoryFormPage() {
  const { categoryId } = useParams();
  const editing = Boolean(categoryId);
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

  if ((editing && !ready) || (!editing && catalog.isPending)) {
    return <PageFrame><SectionOverlay show message="Loading category…" /></PageFrame>;
  }

  return (
    <PageFrame>
      <AdminPageHeader title={editing ? 'Edit category' : 'Create category'} subtitle="Categories group posts on the blog and appear as filters at the top of it." />
      <form className="tm-settings-card" onSubmit={submit}>
        <div className="tm-grid">
          <div className="tm-field">
            <label className="tm-label" htmlFor="category-name-en">Name (English) <span className="tm-required">*</span></label>
            <Input id="category-name-en" invalid={Boolean(errors.name_en)} required maxLength={120} value={nameEn} onChange={(event) => setNameEn(event.target.value)} />
            {errors.name_en && <span className="tm-error">{errors.name_en}</span>}
          </div>
          <div className="tm-field">
            <label className="tm-label" htmlFor="category-name-ar">Name (Arabic){arabic && <span className="tm-required"> *</span>}</label>
            <Input id="category-name-ar" dir="rtl" required={arabic} maxLength={120} value={nameAr} onChange={(event) => setNameAr(event.target.value)} />
            {errors.name_ar && <span className="tm-error">{errors.name_ar}</span>}
          </div>
          <div className="tm-field">
            <span className="tm-label">Active</span>
            <Switch id="category-active" checked={active} label={active ? 'On' : 'Off'} onChange={setActive} />
            <p className="tm-confirm-hint">Inactive categories are hidden from the blog.</p>
          </div>
        </div>
        <details>
          <summary>More options</summary>
          <div className="tm-grid">
            <div className="tm-field">
              <label className="tm-label" htmlFor="category-description-en">Description (English)</label>
              <Textarea id="category-description-en" rows={3} value={descriptionEn} onChange={(event) => setDescriptionEn(event.target.value)} />
              <p className="tm-confirm-hint">Shown under the category title on the blog.</p>
            </div>
            <div className="tm-field">
              <label className="tm-label" htmlFor="category-description-ar">Description (Arabic)</label>
              <Textarea id="category-description-ar" dir="rtl" rows={3} value={descriptionAr} onChange={(event) => setDescriptionAr(event.target.value)} />
            </div>
            <div className="tm-field">
              <label className="tm-label" htmlFor="category-order">Order</label>
              <Input id="category-order" type="number" min={0} value={order} onChange={(event) => setOrder(Number(event.target.value))} />
              <p className="tm-confirm-hint">Lower numbers come first. You can also move rows in the list.</p>
            </div>
          </div>
        </details>
        <div className="tm-settings-card__actions">
          <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel="Saving…">{editing ? 'Save changes' : 'Create'}</Button>
          <PanelLink to="/admin-dashboard/blog-categories" className="pcd-btn pcd-btn--secondary">Cancel</PanelLink>
        </div>
      </form>
    </PageFrame>
  );
}
