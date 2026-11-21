import { useState, type FormEvent } from 'react';
import { Text } from '@/components/common/Text';
import { Icon, PencilIcon, TagIcon, Trash2Icon } from '@/components/common/icons';
import { useNavigate, useParams } from 'react-router-dom';
import { Checkbox } from '@/components/common/Checkbox';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { Switch } from '@/components/common/Switch';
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
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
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
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

export function BlogCategoriesPage() {
  usePageMeta({ title: t('admin.blog_categories.blog_categories'), breadcrumbs: [{ url: null, label: t('admin.blog_categories.blog_categories') }] });
  const [search, setSearch] = useState('');
  const [pendingDelete, setPendingDelete] = useState<Category | null>(null);

  const list = useBlogCategories(search.trim());
  const toggle = useSetBlogCategoryActive();
  const reorder = useReorderBlogCategories();
  const remove = useDeleteBlogCategory();

  const rows = list.data?.data ?? [];
  const filtered = search.trim() !== '';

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

  const actionsFor = (row: Category) => (
    <RowActions
      label={row.name_en}
      primary={{ label: t('admin.blog_categories.edit'), icon: <Icon icon={PencilIcon} />, to: `/admin-dashboard/blog-categories/${encodeURIComponent(row.id)}/edit` }}
      items={[{ label: t('admin.blog_categories.delete'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', onSelect: () => setPendingDelete(row) }]}
    />
  );

  const columns: DataTableColumn<Category>[] = [
    { key: 'name_en', header: t('admin.blog_categories.name_english') },
    { key: 'name_ar', header: t('admin.blog_categories.name_arabic'), render: (row) => (row.name_ar ? <span dir="rtl">{row.name_ar}</span> : '—') },
    { key: 'slug', header: t('admin.blog_categories.slug'), hideBelow: 'lg' },
    { key: 'posts', header: t('admin.blog_categories.posts'), numeric: true, render: (row) => String(row.posts_count) },
    {
      key: 'active',
      header: t('admin.blog_categories.active'),
      render: (row) => <Checkbox aria-label={t('admin.blog_categories.active_name_en', { name_en: row.name_en })} checked={row.is_active} onCheckedChange={() => toggle.mutate({ id: row.id, active: !row.is_active })} />,
    },
    {
      key: 'order',
      header: t('admin.blog_categories.order'),
      numeric: true,
      hideBelow: 'lg',
      render: (row) => {
        const index = rows.findIndex((item) => item.id === row.id);
        return (
          <span className="flex items-center gap-2">
            <Text as="span" tone="inherit">{row.sort_order}</Text>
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
      header: <span className="sr-only">{t('admin.blog_categories.actions')}</span>,
      align: 'end',
      render: actionsFor,
    },
  ];

  return (
    <Page>
      <PageHeader
        title={t('admin.blog_categories.blog_categories')}
        subtitle={t('admin.blog_categories.categories_group_posts_on_the_blog_and_appear')}
        actions={<ButtonLink to="/admin-dashboard/blog-categories/create" variant="primary">{t('admin.blog_categories.create_category')}</ButtonLink>}
      />
      <FilterBar
        search={{ value: search, onChange: setSearch, placeholder: t('admin.blog_categories.search'), debounceMs: 300 }}
        active={filtered}
        onClear={() => setSearch('')}
        busy={list.isFetching}
      />
      <DataTable
        columns={columns}
        rows={rows}
        rowKey={(row) => row.id}
        loading={list.isPending}
        refetching={list.isFetching && !list.isPending}
        error={list.isError && list.data === undefined}
        onRetry={() => void list.refetch()}
        mobile={(row) => <ListRow title={row.name_en} meta={`${row.slug} · ${row.posts_count}`} actions={actionsFor(row)} />}
        empty={
          <EmptyState
            icon={TagIcon}
            title={filtered ? t('admin.blog_categories.no_matching_categories') : t('admin.blog_categories.no_categories_yet')}
            description={filtered ? t('admin.blog_categories.try_a_different_search') : t('admin.blog_categories.categories_group_your_posts_on_the_blog_so')}
            action={filtered ? undefined : <ButtonLink to="/admin-dashboard/blog-categories/create" variant="primary">{t('admin.blog_categories.create_category')}</ButtonLink>}
          />
        }
      />
      <ConfirmModal title={t('admin.blog_categories.permanently_delete_category')} dialogId="category-delete" variant="alert" open={pendingDelete !== null} locked={remove.isPending} onClose={() => { if (!remove.isPending) setPendingDelete(null); }} onConfirm={() => pendingDelete && remove.mutate(pendingDelete.id, { onSettled: () => setPendingDelete(null) })} confirmLabel={t('admin.blog_categories.delete')} busy={remove.isPending} busyLabel={t('admin.blog_categories.deleting')} confirmDisabled={remove.isPending || pendingDelete === null || pendingDelete.posts_count > 0}>
        <Text>{pendingDelete ? (pendingDelete.posts_count > 0 ? t('admin.blog_categories.this_category_is_used_by_posts_count_value', { posts_count: pendingDelete.posts_count, value: pendingDelete.posts_count === 1 ? t('admin.blog_categories.post_one') : t('admin.blog_categories.post_other') }) : t('admin.blog_categories.this_cannot_be_undone')) : ''}</Text>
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

  const source = editing ? existing : catalog;
  const formId = 'blog-category-form';

  return (
    <Page>
      <BackLink to="/admin-dashboard/blog-categories" label={t('admin.blog_categories.back_to_categories')} />
      <PageHeader
        title={editing ? t('admin.blog_categories.edit_category') : t('admin.blog_categories.create_category')}
        subtitle={t('admin.blog_categories.categories_group_posts_on_the_blog_and_appear')}
      />
      <QueryBoundary<unknown> query={source} variant="form">
        {() => (
          <form id={formId} className="flex flex-col gap-6" onSubmit={submit}>
            <FormSection title={t('admin.blog_categories.names')} columns={2}>
              <Field id="category-name-en" label={t('admin.blog_categories.name_english')} required error={errors.name_en}>
                <Input id="category-name-en" invalid={Boolean(errors.name_en)} required maxLength={120} value={nameEn} onChange={(event) => setNameEn(event.target.value)} />
              </Field>
              <Field id="category-name-ar" label={t('admin.blog_categories.name_arabic')} required={arabic} error={errors.name_ar}>
                <Input id="category-name-ar" dir="rtl" required={arabic} maxLength={120} value={nameAr} onChange={(event) => setNameAr(event.target.value)} />
              </Field>
            </FormSection>
            <FormSection title={t('admin.blog_categories.descriptions')} columns={2}>
              <Field id="category-description-en" label={t('admin.blog_categories.description_english')} hint={t('admin.blog_categories.shown_under_the_category_title_on_the_blog')}>
                <Textarea id="category-description-en" rows={3} value={descriptionEn} onChange={(event) => setDescriptionEn(event.target.value)} />
              </Field>
              <Field id="category-description-ar" label={t('admin.blog_categories.description_arabic')}>
                <Textarea id="category-description-ar" dir="rtl" rows={3} value={descriptionAr} onChange={(event) => setDescriptionAr(event.target.value)} />
              </Field>
            </FormSection>
            <FormSection title={t('admin.blog_categories.settings')} columns={2}>
              <Field id="category-active" label={t('admin.blog_categories.active')} hint={t('admin.blog_categories.inactive_categories_are_hidden_from_the_blog')}>
                <Switch id="category-active" checked={active} label={active ? t('admin.blog_categories.on') : t('admin.blog_categories.off')} onChange={setActive} />
              </Field>
              <Field id="category-order" label={t('admin.blog_categories.order')} hint={t('admin.blog_categories.lower_numbers_come_first_you_can_also_move')}>
                <Input id="category-order" type="number" min={0} value={order} onChange={(event) => setOrder(Number(event.target.value))} />
              </Field>
            </FormSection>
            <StickySaveBar
              formId={formId}
              busy={save.isPending}
              busyLabel={t('admin.blog_categories.saving')}
              saveLabel={editing ? t('admin.blog_categories.save_changes') : t('admin.blog_categories.create')}
              onCancel={() => navigate('/admin-dashboard/blog-categories')}
            />
          </form>
        )}
      </QueryBoundary>
    </Page>
  );
}
