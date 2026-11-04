import { useEffect, useState, type FormEvent } from 'react';
import { isAxiosError } from 'axios';
import { TagIcon } from '@/components/common/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate, useParams } from 'react-router-dom';
import { Checkbox } from '@/components/common/Checkbox';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { SearchInput } from '@/components/common/SearchInput';
import { Switch } from '@/components/common/Switch';
import { Textarea } from '@/components/common/Textarea';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { SectionOverlay } from '@/components/common/loading/SectionOverlay';
import { Button } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { t } from '@/lib/i18n/t';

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
    onSuccess: () => queryClient.invalidateQueries({ queryKey: queryKeys.admin.blogCategories('').slice(0, 2) }),
  });

  const reorder = useMutation({
    mutationFn: async (ids: string[]) => api.post('/admin/blog-categories/reorder', { ids }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: queryKeys.admin.blogCategories('').slice(0, 2) }),
  });

  const remove = useMutation({
    mutationFn: async (id: string) => (await api.delete<{ title: string; body?: string }>(`/admin/blog-categories/${encodeURIComponent(id)}`)).data,
    onSuccess: async (payload) => {
      setPendingDelete(null);
      toast({ title: payload.title, status: 'success' });
      await queryClient.invalidateQueries({ queryKey: queryKeys.admin.blogCategories('').slice(0, 2) });
    },
    onError: (error) => {
      setPendingDelete(null);
      const data = isAxiosError(error) ? error.response?.data as { title?: string; body?: string } : undefined;
      toast({ title: data?.title || 'Category not deleted', body: data?.body, status: 'danger' });
    },
  });

  const rows = list.data?.data ?? [];
  const arabic = list.data?.meta.arabic_enabled ?? false;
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

  const columns: DataTableColumn<Category>[] = [
    { key: 'name_en', header: 'Name (English)' },
    ...(arabic ? [{ key: 'name_ar', header: 'Name (Arabic)', render: (row: Category) => <span dir="rtl">{row.name_ar}</span> }] as DataTableColumn<Category>[] : []),
    { key: 'slug', header: 'Slug' },
    { key: 'posts', header: 'Posts', render: (row) => String(row.posts_count) },
    {
      key: 'active',
      header: 'Active',
      render: (row) => <Checkbox aria-label={`Active ${row.name_en}`} checked={row.is_active} onCheckedChange={() => toggle.mutate(row)} />,
    },
    {
      key: 'order',
      header: 'Order',
      render: (row) => {
        const index = rows.findIndex((item) => item.id === row.id);
        return (
          <span className="flex items-center gap-2">
            <span>{row.sort_order}</span>
            {!filtered ? (
              <>
                <Button type="button" variant="secondary" size="sm" disabled={index === 0 || reorder.isPending} onClick={() => move(index, -1)}>{t('admin.blog_categories.up')}</Button>
                <Button type="button" variant="secondary" size="sm" disabled={index === rows.length - 1 || reorder.isPending} onClick={() => move(index, 1)}>{t('admin.blog_categories.down')}</Button>
              </>
            ) : null}
          </span>
        );
      },
    },
    {
      key: 'actions',
      header: 'Actions',
      render: (row) => (
        <span className="flex items-center gap-2">
          <PanelLink to={`/admin-dashboard/blog-categories/${encodeURIComponent(row.id)}/edit`}>{t('admin.blog_categories.edit')}</PanelLink>
          <Button type="button" variant="danger" size="sm" onClick={() => setPendingDelete(row)}>{t('admin.blog_categories.delete')}</Button>
        </span>
      ),
    },
  ];

  return (
    <Page>
      <PageHeader
        title={t('admin.blog_categories.blog_categories')}
        subtitle="Categories group posts on the blog and appear as filters at the top of it."
        actions={<PanelLink to="/admin-dashboard/blog-categories/create"><Button type="button" variant="primary">{t('admin.blog_categories.create_category')}</Button></PanelLink>}
      />
      <Toolbar search={<SearchInput value={search} placeholder={t('admin.blog_categories.search')} onChange={setSearch} />} />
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
              icon={TagIcon}
              title={filtered ? 'No matching categories' : 'No categories yet'}
              description={filtered ? 'Try a different search.' : 'Categories group your posts on the blog, so readers can find related articles.'}
              actions={filtered ? undefined : <PanelLink to="/admin-dashboard/blog-categories/create"><Button type="button" variant="primary">{t('admin.blog_categories.create_category')}</Button></PanelLink>}
            />
          }
        />
      )}
      <ConfirmModal title={t('admin.blog_categories.permanently_delete_category')} dialogId="category-delete" variant="alert" open={pendingDelete !== null} locked={remove.isPending} onClose={() => { if (!remove.isPending) setPendingDelete(null); }} onConfirm={() => pendingDelete && remove.mutate(pendingDelete.id)} confirmLabel="Delete" busy={remove.isPending} busyLabel="Deleting…" confirmDisabled={remove.isPending || pendingDelete === null}>
        <p>{pendingDelete ? (pendingDelete.posts_count > 0 ? `This category is used by ${pendingDelete.posts_count} ${pendingDelete.posts_count === 1 ? 'post' : 'posts'}, so it cannot be deleted.` : 'This cannot be undone.') : ''}</p>
      </ConfirmModal>
    </Page>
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

  const [loaded, setLoaded] = useState<ShowPayload | undefined>(undefined);
  if (existing.data && existing.data !== loaded) {
    const row = existing.data.data;
    setLoaded(existing.data);
    setNameEn(row.name_en);
    setNameAr(row.name_ar);
    setDescriptionEn(row.description_en ?? '');
    setDescriptionAr(row.description_ar ?? '');
    setActive(row.is_active);
    setOrder(row.sort_order);
    setReady(true);
  }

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

  const source = editing ? existing : catalog;
  if (source.isError && source.data === undefined) {
    return (
      <Page>
        <PageHeader title={editing ? 'Edit category' : 'Create category'} subtitle="Categories group posts on the blog and appear as filters at the top of it." />
        <ErrorState onRetry={() => void source.refetch()} retrying={source.isFetching} />
      </Page>
    );
  }

  if ((editing && !ready) || (!editing && catalog.isPending)) {
    return <Page><SectionOverlay show message="Loading category…" /></Page>;
  }

  return (
    <Page>
      <PageHeader title={editing ? 'Edit category' : 'Create category'} subtitle="Categories group posts on the blog and appear as filters at the top of it." />
      <form className="flex flex-col gap-4" onSubmit={submit}>
        <div className="grid gap-3 md:grid-cols-2">
          <Field id="category-name-en" label={t('admin.blog_categories.name_english')} required error={errors.name_en}>
            <Input id="category-name-en" invalid={Boolean(errors.name_en)} required maxLength={120} value={nameEn} onChange={(event) => setNameEn(event.target.value)} />
          </Field>
          <Field id="category-name-ar" label={t('admin.blog_categories.name_arabic')} required={arabic} error={errors.name_ar}>
            <Input id="category-name-ar" dir="rtl" required={arabic} maxLength={120} value={nameAr} onChange={(event) => setNameAr(event.target.value)} />
          </Field>
          <Field id="category-active" label={t('admin.blog_categories.active')} hint="Inactive categories are hidden from the blog.">
            <Switch id="category-active" checked={active} label={active ? 'On' : 'Off'} onChange={setActive} />
          </Field>
        </div>
        <details>
          <summary>{t('admin.blog_categories.more_options')}</summary>
          <div className="grid gap-3 md:grid-cols-2">
            <Field id="category-description-en" label={t('admin.blog_categories.description_english')} hint="Shown under the category title on the blog.">
              <Textarea id="category-description-en" rows={3} value={descriptionEn} onChange={(event) => setDescriptionEn(event.target.value)} />
            </Field>
            <Field id="category-description-ar" label={t('admin.blog_categories.description_arabic')}>
              <Textarea id="category-description-ar" dir="rtl" rows={3} value={descriptionAr} onChange={(event) => setDescriptionAr(event.target.value)} />
            </Field>
            <Field id="category-order" label={t('admin.blog_categories.order')} hint="Lower numbers come first. You can also move rows in the list.">
              <Input id="category-order" type="number" min={0} value={order} onChange={(event) => setOrder(Number(event.target.value))} />
            </Field>
          </div>
        </details>
        <div className="flex flex-wrap items-center gap-2">
          <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel="Saving…">{editing ? 'Save changes' : 'Create'}</Button>
          <PanelLink to="/admin-dashboard/blog-categories"><Button type="button" variant="secondary">{t('admin.blog_categories.cancel')}</Button></PanelLink>
        </div>
      </form>
    </Page>
  );
}
