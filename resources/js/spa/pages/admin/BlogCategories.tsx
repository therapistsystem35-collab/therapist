import { useListState } from '@/lib/admin/listState';
import { useState, type FormEvent } from 'react';
import { Text } from '@/components/common/Text';
import { Numeric } from '@/components/common/layout/layout';
import { ChevronDownIcon, ChevronUpIcon, CircleCheckIcon, CircleMinusIcon, Icon, PencilIcon, TagIcon, Trash2Icon } from '@/components/common/icons';
import { useNavigate, useParams } from 'react-router-dom';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { AdminSwitch } from '@/components/common/admin/AdminControls';
import { StatusBadge } from '@/components/common/admin/StatusBadge';
import { IconButton } from '@/components/common/IconButton';
import { Textarea } from '@/components/common/Textarea';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { ButtonLink } from '@/components/common/Button';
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

const postsLabel = (count: number) => `${count} ${count === 1 ? t('admin.blog_categories.post_one') : t('admin.blog_categories.post_other')}`;

export function BlogCategoriesPage() {
  usePageMeta({ title: t('admin.blog_categories.blog_categories'), breadcrumbs: [{ url: null, label: t('admin.blog_categories.blog_categories') }] });
  const [search, setSearch] = useListState('search', '');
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
      appearance="admin"
      label={row.name_en}
      primary={{ label: t('admin.blog_categories.edit'), icon: <Icon icon={PencilIcon} />, to: `/admin-dashboard/blog-categories/${encodeURIComponent(row.id)}/edit` }}
      items={[
        row.is_active
          ? { label: t('admin.blog_categories.deactivate'), icon: <Icon icon={CircleMinusIcon} />, onSelect: () => toggle.mutate({ id: row.id, active: false }) }
          : { label: t('admin.blog_categories.activate'), icon: <Icon icon={CircleCheckIcon} />, onSelect: () => toggle.mutate({ id: row.id, active: true }) },
        { label: t('admin.blog_categories.delete'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', onSelect: () => setPendingDelete(row) },
      ]}
    />
  );

  const columns: DataTableColumn<Category>[] = [
    { key: 'name_en', primary: true, header: t('admin.blog_categories.name_english') },
    { key: 'name_ar', header: t('admin.blog_categories.name_arabic'), render: (row) => (row.name_ar ? <span dir="rtl">{row.name_ar}</span> : '—') },
    { key: 'slug', header: t('admin.blog_categories.slug'), hideBelow: 'lg' },
    { key: 'posts', header: t('admin.blog_categories.posts'), numeric: true, render: (row) => String(row.posts_count) },
    {
      key: 'active',
      header: t('admin.blog_categories.active'),
      render: (row) => <StatusBadge status={row.is_active ? 'active' : 'inactive'} />,
    },
    {
      key: 'order',
      header: t('admin.blog_categories.order'),
      hideBelow: 'lg',
      render: (row) => {
        const index = rows.findIndex((item) => item.id === row.id);
        return (
          <span className="flex items-center gap-1">
            <Numeric>{row.sort_order}</Numeric>
            {!filtered ? (
              <>
                <IconButton label={t('admin.blog_categories.move_up', { name: row.name_en })} icon={<Icon icon={ChevronUpIcon} />} disabled={index === 0 || reorder.isPending} onClick={() => move(index, -1)} />
                <IconButton label={t('admin.blog_categories.move_down', { name: row.name_en })} icon={<Icon icon={ChevronDownIcon} />} disabled={index === rows.length - 1 || reorder.isPending} onClick={() => move(index, 1)} />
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
      sticky: 'end',
      render: actionsFor,
    },
  ];

  return (
    <Page>
      <PageHeader
        layout="admin"
        title={t('admin.blog_categories.blog_categories')}
        subtitle={t('admin.blog_categories.categories_group_posts_on_the_blog_and_appear')}
        actions={<ButtonLink to="/admin-dashboard/blog-categories/create" variant="primary">{t('admin.blog_categories.create_category')}</ButtonLink>}
      />
      <FilterBar
        appearance="admin"
        activeCount={filtered ? 1 : 0}
        search={{ value: search, onChange: setSearch, placeholder: t('admin.blog_categories.search'), debounceMs: 300 }}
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
            title={row.name_en}
            meta={
              <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
                <span>{row.slug}</span>
                <span>{postsLabel(row.posts_count)}</span>
              </span>
            }
            status={<StatusBadge status={row.is_active ? 'active' : 'inactive'} />}
            actions={actionsFor(row)}
          />
        )}
        empty={
          <EmptyState
            appearance="admin"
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
  const [nameFr, setNameFr] = useState('');
  const [descriptionEn, setDescriptionEn] = useState('');
  const [descriptionAr, setDescriptionAr] = useState('');
  const [descriptionFr, setDescriptionFr] = useState('');
  const [metaTitle, setMetaTitle] = useState('');
  const [metaDescription, setMetaDescription] = useState('');
  const [active, setActive] = useState(true);
  const [order, setOrder] = useState(0);

  const [loaded, setLoaded] = useState<BlogCategoryDetail | undefined>(undefined);
  if (existing.data && existing.data !== loaded) {
    const row = existing.data.data;
    setLoaded(existing.data);
    setNameEn(row.name_en);
    setNameAr(row.name_ar);
    setNameFr(row.name_fr ?? '');
    setDescriptionEn(row.description_en ?? '');
    setDescriptionAr(row.description_ar ?? '');
    setDescriptionFr(row.description_fr ?? '');
    setMetaTitle(row.meta_title ?? '');
    setMetaDescription(row.meta_description ?? '');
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
      { name_en: nameEn, name_ar: nameAr, name_fr: nameFr, description_en: descriptionEn, description_ar: descriptionAr, description_fr: descriptionFr, meta_title: metaTitle, meta_description: metaDescription, is_active: active, sort_order: order },
      { onSuccess: () => navigate('/admin-dashboard/blog-categories') },
    );
  };

  const source = editing ? existing : catalog;
  const formId = 'blog-category-form';

  return (
    <Page>
      <BackLink to="/admin-dashboard/blog-categories" label={t('admin.blog_categories.back_to_categories')} />
      <PageHeader
        layout="admin"
        title={editing ? t('admin.blog_categories.edit_category') : t('admin.blog_categories.create_category')}
        subtitle={t('admin.blog_categories.categories_group_posts_on_the_blog_and_appear')}
      />
      <QueryBoundary<unknown> query={source} variant="form">
        {() => (
          <form id={formId} className="flex flex-col gap-3" onSubmit={submit}>
            <FormSection title={t('admin.blog_categories.names')} columns={2}>
              <Field id="category-name-en" label={t('admin.blog_categories.name_english')} required error={errors.name_en}>
                <Input id="category-name-en" invalid={Boolean(errors.name_en)} required maxLength={120} value={nameEn} onChange={(event) => setNameEn(event.target.value)} />
              </Field>
              <Field id="category-name-ar" label={t('admin.blog_categories.name_arabic')} required={arabic} error={errors.name_ar}>
                <Input id="category-name-ar" dir="rtl" required={arabic} maxLength={120} value={nameAr} onChange={(event) => setNameAr(event.target.value)} />
              </Field>
              <Field id="category-name-fr" label={t('admin.blog_categories.name_french')} hint={t('admin.blog_categories.french_falls_back')} error={errors.name_fr}>
                <Input id="category-name-fr" maxLength={120} placeholder={nameEn} value={nameFr} onChange={(event) => setNameFr(event.target.value)} />
              </Field>
            </FormSection>
            <FormSection title={t('admin.blog_categories.descriptions')} columns={2}>
              <Field id="category-description-en" label={t('admin.blog_categories.description_english')} hint={t('admin.blog_categories.shown_under_the_category_title_on_the_blog')}>
                <Textarea id="category-description-en" rows={3} value={descriptionEn} onChange={(event) => setDescriptionEn(event.target.value)} />
              </Field>
              <Field id="category-description-ar" label={t('admin.blog_categories.description_arabic')}>
                <Textarea id="category-description-ar" dir="rtl" rows={3} value={descriptionAr} onChange={(event) => setDescriptionAr(event.target.value)} />
              </Field>
              <Field id="category-description-fr" label={t('admin.blog_categories.description_french')}>
                <Textarea id="category-description-fr" rows={3} value={descriptionFr} onChange={(event) => setDescriptionFr(event.target.value)} />
              </Field>
            </FormSection>
            <FormSection title={t('admin.blog_categories.seo')} description={t('admin.blog_categories.seo_description')} columns={2}>
              <Field id="category-meta-title" label={t('admin.blog_categories.meta_title')} error={errors.meta_title} hint={t('admin.blog_categories.meta_title_hint')}>
                <Input id="category-meta-title" maxLength={60} placeholder={nameEn} value={metaTitle} onChange={(event) => setMetaTitle(event.target.value)} />
              </Field>
              <Field id="category-meta-description" label={t('admin.blog_categories.meta_description')} error={errors.meta_description} hint={t('admin.blog_categories.meta_description_hint')}>
                <Textarea id="category-meta-description" rows={3} maxLength={320} placeholder={descriptionEn} value={metaDescription} onChange={(event) => setMetaDescription(event.target.value)} />
              </Field>
            </FormSection>
            <FormSection title={t('admin.blog_categories.settings')} columns={2}>
              <Field id="category-active" label={t('admin.blog_categories.active')} hint={t('admin.blog_categories.inactive_categories_are_hidden_from_the_blog')}>
                <AdminSwitch id="category-active" checked={active} label={active ? t('admin.blog_categories.on') : t('admin.blog_categories.off')} onChange={setActive} />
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
