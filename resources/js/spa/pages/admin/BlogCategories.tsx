import { useEffect, useState, type FormEvent } from 'react';
import { TagIcon } from '@/components/common/icons';
import { useNavigate, useParams } from 'react-router-dom';
import { Checkbox } from '@/components/common/Checkbox';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { SearchInput } from '@/components/common/SearchInput';
import { Switch } from '@/components/common/Switch';
import { Textarea } from '@/components/common/Textarea';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { SectionOverlay } from '@/components/common/loading/SectionOverlay';
import { Button, ButtonLink } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Toolbar } from '@/components/common/layout/Toolbar';
import {
  useBlogCategories,
  useBlogCategory,
  useDeleteBlogCategory,
  useReorderBlogCategories,
  useSaveBlogCategory,
  useSetBlogCategoryActive,
  type BlogCategory as Category,
  type BlogCategoryDetail,
} from '../../lib/api/admin/blog';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

export function BlogCategoriesPage() {
  usePageMeta({ title: t('admin.blog_categories.blog_categories'), breadcrumbs: [{ url: null, label: t('admin.blog_categories.blog_categories') }] });
  const [search, setSearch] = useState('');
  const [debounced, setDebounced] = useState('');
  const [pendingDelete, setPendingDelete] = useState<Category | null>(null);

  useEffect(() => {
    const timer = window.setTimeout(() => setDebounced(search.trim()), 300);
    return () => window.clearTimeout(timer);
  }, [search]);

  const list = useBlogCategories(debounced);
  const toggle = useSetBlogCategoryActive();
  const reorder = useReorderBlogCategories();
  const remove = useDeleteBlogCategory();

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
    { key: 'name_en', header: t('admin.blog_categories.name_english') },
    ...(arabic ? [{ key: 'name_ar', header: t('admin.blog_categories.name_arabic'), render: (row: Category) => <span dir="rtl">{row.name_ar}</span> }] as DataTableColumn<Category>[] : []),
    { key: 'slug', header: t('admin.blog_categories.slug') },
    { key: 'posts', header: t('admin.blog_categories.posts'), render: (row) => String(row.posts_count) },
    {
      key: 'active',
      header: t('admin.blog_categories.active'),
      render: (row) => <Checkbox aria-label={t('admin.blog_categories.active_name_en', { name_en: row.name_en })} checked={row.is_active} onCheckedChange={() => toggle.mutate({ id: row.id, active: !row.is_active })} />,
    },
    {
      key: 'order',
      header: t('admin.blog_categories.order'),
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
      header: t('admin.blog_categories.actions'),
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
        subtitle={t('admin.blog_categories.categories_group_posts_on_the_blog_and_appear')}
        actions={<ButtonLink to="/admin-dashboard/blog-categories/create" variant="primary">{t('admin.blog_categories.create_category')}</ButtonLink>}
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
              title={filtered ? t('admin.blog_categories.no_matching_categories') : t('admin.blog_categories.no_categories_yet')}
              description={filtered ? t('admin.blog_categories.try_a_different_search') : t('admin.blog_categories.categories_group_your_posts_on_the_blog_so')}
              actions={filtered ? undefined : <ButtonLink to="/admin-dashboard/blog-categories/create" variant="primary">{t('admin.blog_categories.create_category')}</ButtonLink>}
            />
          }
        />
      )}
      <ConfirmModal title={t('admin.blog_categories.permanently_delete_category')} dialogId="category-delete" variant="alert" open={pendingDelete !== null} locked={remove.isPending} onClose={() => { if (!remove.isPending) setPendingDelete(null); }} onConfirm={() => pendingDelete && remove.mutate(pendingDelete.id, { onSettled: () => setPendingDelete(null) })} confirmLabel={t('admin.blog_categories.delete')} busy={remove.isPending} busyLabel={t('admin.blog_categories.deleting')} confirmDisabled={remove.isPending || pendingDelete === null}>
        <p>{pendingDelete ? (pendingDelete.posts_count > 0 ? t('admin.blog_categories.this_category_is_used_by_posts_count_value', { posts_count: pendingDelete.posts_count, value: pendingDelete.posts_count === 1 ? 'post' : 'posts' }) : t('admin.blog_categories.this_cannot_be_undone')) : ''}</p>
      </ConfirmModal>
    </Page>
  );
}

export function BlogCategoryFormPage() {
  const { categoryId } = useParams();
  const editing = Boolean(categoryId);
  usePageMeta({ title: editing ? t('admin.blog_categories.edit_category') : t('admin.blog_categories.create_category'), breadcrumbs: [{ url: '/admin-dashboard/blog-categories', label: t('admin.blog_categories.blog_categories') }, { url: null, label: editing ? t('admin.blog_categories.edit') : t('admin.blog_categories.create') }] });
  const navigate = useNavigate();
  const existing = useBlogCategory(categoryId ?? '');
  const catalog = useBlogCategories('', !editing);
  const [nameEn, setNameEn] = useState('');
  const [nameAr, setNameAr] = useState('');
  const [descriptionEn, setDescriptionEn] = useState('');
  const [descriptionAr, setDescriptionAr] = useState('');
  const [active, setActive] = useState(true);
  const [order, setOrder] = useState(0);
  const [ready, setReady] = useState(!editing);

  const [loaded, setLoaded] = useState<BlogCategoryDetail | undefined>(undefined);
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

  const save = useSaveBlogCategory(categoryId ?? '');
  const errors = save.fieldErrors;

  const arabic = existing.data?.meta.arabic_enabled ?? catalog.data?.meta.arabic_enabled ?? false;
  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (!(event.currentTarget as HTMLFormElement).reportValidity()) {
      return;
    }
    save.mutate(
      { name_en: nameEn, name_ar: nameAr, description_en: descriptionEn, description_ar: descriptionAr, is_active: active, sort_order: order },
      { onSuccess: () => navigate('/admin-dashboard/blog-categories') },
    );
  };

  const header = <PageHeader title={editing ? t('admin.blog_categories.edit_category') : t('admin.blog_categories.create_category')} subtitle={t('admin.blog_categories.categories_group_posts_on_the_blog_and_appear')} />;
  const source = editing ? existing : catalog;
  if (source.isError && source.data === undefined) {
    return (
      <Page>
        {header}
        <ErrorState onRetry={() => void source.refetch()} retrying={source.isFetching} />
      </Page>
    );
  }

  if ((editing && !ready) || (!editing && catalog.isPending)) {
    return <Page><SectionOverlay show message={t('admin.blog_categories.loading_category')} /></Page>;
  }

  return (
    <Page>
      {header}
      <form className="flex flex-col gap-4" onSubmit={submit}>
        <div className="grid gap-3 md:grid-cols-2">
          <Field id="category-name-en" label={t('admin.blog_categories.name_english')} required error={errors.name_en}>
            <Input id="category-name-en" invalid={Boolean(errors.name_en)} required maxLength={120} value={nameEn} onChange={(event) => setNameEn(event.target.value)} />
          </Field>
          <Field id="category-name-ar" label={t('admin.blog_categories.name_arabic')} required={arabic} error={errors.name_ar}>
            <Input id="category-name-ar" dir="rtl" required={arabic} maxLength={120} value={nameAr} onChange={(event) => setNameAr(event.target.value)} />
          </Field>
          <Field id="category-active" label={t('admin.blog_categories.active')} hint={t('admin.blog_categories.inactive_categories_are_hidden_from_the_blog')}>
            <Switch id="category-active" checked={active} label={active ? t('admin.blog_categories.on') : t('admin.blog_categories.off')} onChange={setActive} />
          </Field>
        </div>
        <details>
          <summary>{t('admin.blog_categories.more_options')}</summary>
          <div className="grid gap-3 md:grid-cols-2">
            <Field id="category-description-en" label={t('admin.blog_categories.description_english')} hint={t('admin.blog_categories.shown_under_the_category_title_on_the_blog')}>
              <Textarea id="category-description-en" rows={3} value={descriptionEn} onChange={(event) => setDescriptionEn(event.target.value)} />
            </Field>
            <Field id="category-description-ar" label={t('admin.blog_categories.description_arabic')}>
              <Textarea id="category-description-ar" dir="rtl" rows={3} value={descriptionAr} onChange={(event) => setDescriptionAr(event.target.value)} />
            </Field>
            <Field id="category-order" label={t('admin.blog_categories.order')} hint={t('admin.blog_categories.lower_numbers_come_first_you_can_also_move')}>
              <Input id="category-order" type="number" min={0} value={order} onChange={(event) => setOrder(Number(event.target.value))} />
            </Field>
          </div>
        </details>
        <div className="flex flex-wrap items-center gap-2">
          <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel={t('admin.blog_categories.saving')}>{editing ? t('admin.blog_categories.save_changes') : t('admin.blog_categories.create')}</Button>
          <ButtonLink to="/admin-dashboard/blog-categories" variant="secondary">{t('admin.blog_categories.cancel')}</ButtonLink>
        </div>
      </form>
    </Page>
  );
}
