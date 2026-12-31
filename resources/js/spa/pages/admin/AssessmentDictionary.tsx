import { useMemo, useState, type FormEvent } from 'react';
import { useSearchParams } from 'react-router-dom';
import { useListState } from '@/lib/admin/listState';
import { Breadcrumb } from '@/components/common/Breadcrumb';
import { Button } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Field } from '@/components/common/Field';
import { FileField } from '@/components/common/FileField';
import { FilterBar } from '@/components/common/FilterBar';
import { Input } from '@/components/common/Input';
import { ListRow } from '@/components/common/List';
import { RowActions } from '@/components/common/RowActions';
import { type RowAction } from '@/components/common/rowActionTypes';
import { Select } from '@/components/common/Select';
import { Tabs } from '@/components/common/Tabs';
import { Text } from '@/components/common/Text';
import { Textarea } from '@/components/common/Textarea';
import {
  ChevronDownIcon,
  ChevronUpIcon,
  DownloadIcon,
  EyeIcon,
  FolderIcon,
  FolderOpenIcon,
  FolderXIcon,
  Icon,
  PencilIcon,
  PlusIcon,
  Trash2Icon,
  UploadIcon,
} from '@/components/common/icons';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Stack } from '@/components/common/layout/layout';
import { DocumentCell, DocumentRow, DocumentRowList, FolderCard, FolderCardGrid, FolderSectionLabel, FolderToolbar, LibrarySkeleton } from '@/components/common/library/LibraryKit';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import {
  useAssessmentCategories,
  useAssessmentDocumentUrl,
  useAssessmentDocuments,
  useAssessmentFolderFiles,
  useDeleteAssessmentCategory,
  useDeleteAssessmentDocument,
  useReorderAssessmentCategories,
  useSaveAssessmentCategory,
  useSaveAssessmentDocument,
  type AssessmentCategory,
  type AssessmentDocument,
  type AssessmentUploadLimits,
} from '@/lib/api/admin/assessmentDictionary';
import { useFormModal, type FormModalState } from '@/lib/hooks/useFormModal';
import { t, tChoice } from '@/lib/i18n/t';
import { buildCategoryTree, categoryTrail, flattenTree, subtreeIds, type CategoryNode, type CategoryTree } from '@/lib/library/categoryTree';
import { documentKind, metaText, pathText, saveFromUrl } from '@/lib/library/documentKind';
import { openInNewTab } from '@/lib/openInNewTab';
import { usePageMeta } from '@/lib/shell/pageMeta';

type Node = CategoryNode<AssessmentCategory>;
type Tree = CategoryTree<AssessmentCategory>;

/** `parent` is the parent's stable key ('' for the top level). */
type CategoryFields = { name: string; parent: string };
/** The category being edited: `id` is the EncryptedId to save to, `key` its stable key. */
type CategoryTarget = { id: string; key: string };
/** `category` is the chosen category's stable key; `fileError` the picker's own check (type, size, missing). */
type DocumentFields = { category: string; title: string; description: string; order: number; file: File | null; fileName: string; fileError: string | null };
type CategoryForm = FormModalState<CategoryFields, CategoryTarget>;
/** The target is the EncryptedId of the document being edited. */
type DocumentForm = FormModalState<DocumentFields, string>;
/** `value` is the stable key shown in the select; `id` the EncryptedId the save sends. */
type CategoryOption = { value: string; id: string; label: string };

const emptyCategory = (): CategoryFields => ({ name: '', parent: '' });
const emptyDocument = (): DocumentFields => ({ category: '', title: '', description: '', order: 0, file: null, fileName: '', fileError: null });

const NO_LIMITS: AssessmentUploadLimits = { extensions: [], max_bytes: 0 };
const BASE = '/admin-dashboard/assessment-dictionary';

const folderUrl = (id: string) => (id === '' ? BASE : `${BASE}?category=${encodeURIComponent(id)}`);

/** "Neuro / Spinal cord / ASIA", the way a category is named in a picker. */
function pathLabel(tree: Tree, id: string): string {
  return pathText(categoryTrail(tree, id).map((category) => category.name));
}

/** "2 subcategories · 5 files": what a folder card holds (files counted through every subfolder). */
function folderContents(node: Node): string {
  return metaText([
    node.children.length > 0 ? tChoice('admin.assessment_dictionary.subcategory_count', node.children.length, { count: node.children.length }) : null,
    node.totalFiles > 0 ? tChoice('admin.assessment_dictionary.file_count', node.totalFiles, { count: node.totalFiles }) : t('admin.assessment_dictionary.empty'),
  ]);
}

/**
 * Admin assessment dictionary, laid out like the physio Library's explorer: the top-level categories are tabs;
 * inside one, subcategories are folder cards that open to show their own folders and files. Each folder can get a
 * subcategory or a file, and be renamed, moved, reordered or deleted (when empty); each file can be viewed,
 * downloaded, edited, moved, replaced or deleted. A search lists matching files from every category in a table.
 */
export function AssessmentDictionaryPage() {
  usePageMeta({ title: t('admin.assessment_dictionary.title'), breadcrumbs: [{ url: null, label: t('admin.assessment_dictionary.title') }] });

  const [params, setParams] = useSearchParams();
  const [search, setSearch] = useListState('search', '');
  const [page, setPage] = useState(1);

  const categories = useAssessmentCategories();
  const tree = useMemo(() => buildCategoryTree(categories.data?.data ?? []), [categories.data]);
  const limits = categories.data?.meta ?? NO_LIMITS;
  const asked = params.get('category') ?? '';
  const current: Node | undefined = asked === '' ? tree.roots[0] : tree.byKey.get(asked);
  const root = current === undefined ? '' : (categoryTrail(tree, current.category.key)[0]?.key ?? '');
  const searching = search.trim() !== '';

  const documents = useAssessmentDocuments({ search: search.trim(), category: '', page });
  const folderFiles = useAssessmentFolderFiles(searching || current === undefined ? null : { id: current.category.id, key: current.category.key });
  const reorder = useReorderAssessmentCategories();
  const link = useAssessmentDocumentUrl();

  const [pendingCategoryDelete, setPendingCategoryDelete] = useState<AssessmentCategory | null>(null);
  const [pendingDocumentDelete, setPendingDocumentDelete] = useState<AssessmentDocument | null>(null);
  const [progress, setProgress] = useState(0);

  const removeCategory = useDeleteAssessmentCategory();
  const removeDocument = useDeleteAssessmentDocument();

  const options = useMemo<CategoryOption[]>(() => flattenTree(tree).map((node) => ({ value: node.category.key, id: node.category.id, label: pathLabel(tree, node.category.key) })), [tree]);

  const categoryForm = useFormModal(useSaveAssessmentCategory(), {
    empty: emptyCategory,
    variables: (fields, target: CategoryTarget | null) => ({
      id: target?.id ?? null,
      fields: { name: fields.name.trim(), parent_id: fields.parent === '' ? null : (tree.byKey.get(fields.parent)?.category.id ?? null) },
    }),
  });
  const documentForm = useFormModal(useSaveAssessmentDocument(), {
    empty: emptyDocument,
    variables: (fields, target: string | null) => ({
      id: target,
      fields: { category_id: options.find((option) => option.value === fields.category)?.id ?? '', title: fields.title.trim(), description: fields.description, sort_order: fields.order, file: fields.file },
      onProgress: setProgress,
    }),
  });
  const rows = documents.data?.data ?? [];
  const meta = documents.data?.meta;

  const go = (id: string) => setParams(id === '' ? {} : { category: id });
  const siblingsOf = (node: Node) => {
    const parent = node.category.parent_key === null ? undefined : tree.byKey.get(node.category.parent_key);
    return parent === undefined ? tree.roots : parent.children;
  };
  const move = (node: Node, direction: -1 | 1) => {
    const siblings = siblingsOf(node).slice();
    const index = siblings.indexOf(node);
    const target = index + direction;
    if (index < 0 || target < 0 || target >= siblings.length) return;
    siblings.splice(index, 1);
    siblings.splice(target, 0, node);
    reorder.mutate(siblings.map((sibling) => sibling.category.id));
  };
  const newCategory = (parent: string) => categoryForm.openWith({ ...emptyCategory(), parent });
  const editCategory = (node: Node) => categoryForm.openWith({ name: node.category.name, parent: node.category.parent_key ?? '' }, { id: node.category.id, key: node.category.key });
  const newDocument = (inCategory: string) => documentForm.openWith({ ...emptyDocument(), category: inCategory });
  const editDocument = (row: AssessmentDocument) => documentForm.openWith(
    { ...emptyDocument(), category: row.category_key, title: row.title, description: row.description ?? '', order: row.sort_order, fileName: row.file_name },
    row.id,
  );
  const uploadDocument = () => {
    setProgress(0);
    documentForm.submit();
  };
  const open = (row: AssessmentDocument, inline: boolean) => {
    if (inline) openInNewTab((done) => link.mutate({ id: row.id, inline }, done));
    else link.mutate({ id: row.id, inline }, { onSuccess: saveFromUrl });
  };

  /** The ⋯ menu of a folder: on its card, and for the open folder in the toolbar. */
  const folderMenu = (node: Node, withOpen: boolean): RowAction[] => {
    const siblings = siblingsOf(node);
    const index = siblings.indexOf(node);
    return [
      ...(withOpen ? [{ label: t('admin.assessment_dictionary.open'), icon: <Icon icon={FolderOpenIcon} />, onSelect: () => go(node.category.key) }] : []),
      { label: t('admin.assessment_dictionary.add_subcategory'), icon: <Icon icon={PlusIcon} />, onSelect: () => newCategory(node.category.key) },
      { label: t('admin.assessment_dictionary.upload_here'), icon: <Icon icon={UploadIcon} />, onSelect: () => newDocument(node.category.key) },
      { label: t('admin.assessment_dictionary.rename_or_move'), icon: <Icon icon={PencilIcon} />, onSelect: () => editCategory(node) },
      { label: t('admin.assessment_dictionary.move_earlier'), icon: <Icon icon={ChevronUpIcon} />, disabled: index <= 0 || reorder.isPending, onSelect: () => move(node, -1) },
      { label: t('admin.assessment_dictionary.move_later'), icon: <Icon icon={ChevronDownIcon} />, disabled: index === siblings.length - 1 || reorder.isPending, onSelect: () => move(node, 1) },
      { label: t('admin.assessment_dictionary.delete'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', onSelect: () => setPendingCategoryDelete(node.category) },
    ];
  };

  const actionsFor = (row: AssessmentDocument) => (
    <RowActions
      appearance="admin"
      label={row.title}
      primary={{ label: t('admin.assessment_dictionary.edit'), icon: <Icon icon={PencilIcon} />, onSelect: () => editDocument(row) }}
      items={[
        ...(row.previewable ? [{ label: t('admin.assessment_dictionary.view'), icon: <Icon icon={EyeIcon} />, onSelect: () => open(row, true) }] : []),
        { label: t('admin.assessment_dictionary.download'), icon: <Icon icon={DownloadIcon} />, onSelect: () => open(row, false) },
        { label: t('admin.assessment_dictionary.delete'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', onSelect: () => setPendingDocumentDelete(row) },
      ]}
    />
  );

  const columns: DataTableColumn<AssessmentDocument>[] = [
    { key: 'title', primary: true, header: t('admin.assessment_dictionary.document'), render: (row) => <DocumentCell kind={documentKind(row.extension)} title={row.title} fileName={row.file_name} /> },
    { key: 'category', header: t('admin.assessment_dictionary.category'), hideBelow: 'lg', render: (row) => pathText(row.category_path) },
    { key: 'size', header: t('admin.assessment_dictionary.size'), numeric: true, render: (row) => row.file_size_label },
    { key: 'actions', header: <span className="sr-only">{t('admin.assessment_dictionary.actions')}</span>, align: 'end', sticky: 'end', render: actionsFor },
  ];

  const trail = current === undefined ? [] : categoryTrail(tree, current.category.key);
  const files = folderFiles.data ?? [];

  return (
    <Page>
      <PageHeader
        layout="admin"
        title={t('admin.assessment_dictionary.title')}
        subtitle={t('admin.assessment_dictionary.subtitle')}
        actions={<Button variant="secondary" icon={<Icon icon={PlusIcon} />} onClick={() => newCategory('')}>{t('admin.assessment_dictionary.new_top_category')}</Button>}
      />
      <FilterBar
        appearance="admin"
        activeCount={searching ? 1 : 0}
        search={{ value: search, onChange: (value) => { setSearch(value); setPage(1); }, placeholder: t('admin.assessment_dictionary.search_files'), debounceMs: 300 }}
        active={searching}
        onClear={() => setSearch('')}
        busy={documents.isFetching}
      />

      {categories.isError && categories.data === undefined ? (
        <ErrorState onRetry={() => void categories.refetch()} retrying={categories.isFetching} />
      ) : categories.isPending ? (
        <LibrarySkeleton />
      ) : searching ? (
        <DataTable
          appearance="admin"
          columns={columns}
          rows={rows}
          rowKey={(row) => row.id}
          loading={documents.isPending}
          refetching={documents.isFetching && !documents.isPending}
          error={documents.isError && documents.data === undefined}
          onRetry={() => void documents.refetch()}
          mobileBelow="xl"
          mobile={(row) => <ListRow title={row.title} meta={metaText([pathText(row.category_path), row.file_size_label])} actions={actionsFor(row)} />}
          pagination={meta && meta.last_page > 1 ? { mode: 'cursor', currentPage: meta.current_page, perPage: meta.per_page, total: meta.total, hasPrev: meta.current_page > 1, hasMore: meta.current_page < meta.last_page, onPrev: () => setPage(Math.max(1, meta.current_page - 1)), onNext: () => setPage(meta.current_page + 1), label: t('admin.assessment_dictionary.files') } : undefined}
          empty={<EmptyState appearance="admin" icon={FolderXIcon} title={t('admin.assessment_dictionary.no_matching_files')} description={t('admin.assessment_dictionary.try_a_different_search')} />}
        />
      ) : tree.roots.length === 0 ? (
        <EmptyState
          appearance="admin"
          icon={FolderIcon}
          title={t('admin.assessment_dictionary.no_categories_yet')}
          description={t('admin.assessment_dictionary.no_categories_description')}
          action={<Button variant="primary" onClick={() => newCategory('')}>{t('admin.assessment_dictionary.new_top_category')}</Button>}
        />
      ) : (
        <Tabs
          appearance="underline"
          standalone
          label={t('admin.assessment_dictionary.categories')}
          tabs={tree.roots.map((node) => ({ id: node.category.key, label: node.category.name, hint: node.totalFiles }))}
          value={root === '' ? tree.roots[0].category.key : root}
          onChange={go}
        >
          {current === undefined ? (
            <EmptyState
              appearance="admin"
              icon={FolderXIcon}
              title={t('admin.assessment_dictionary.folder_missing')}
              action={<Button variant="secondary" onClick={() => go('')}>{t('admin.assessment_dictionary.back_to_start')}</Button>}
            />
          ) : (
            <Stack>
              <FolderToolbar
                trail={<Breadcrumb truncate items={trail.map((category, index) => ({ label: category.name, url: index === trail.length - 1 ? null : folderUrl(category.key) }))} />}
                actions={
                  <>
                    <Button variant="secondary" size="sm" icon={<Icon icon={PlusIcon} />} onClick={() => newCategory(current.category.key)}>{t('admin.assessment_dictionary.add_subcategory')}</Button>
                    <Button variant="primary" size="sm" icon={<Icon icon={UploadIcon} />} onClick={() => newDocument(current.category.key)}>{t('admin.assessment_dictionary.upload_here')}</Button>
                    <RowActions appearance="admin" label={current.category.name} items={folderMenu(current, false).slice(2)} />
                  </>
                }
              />

              {current.children.length > 0 ? (
                <Stack gap="2">
                  <FolderSectionLabel>{t('admin.assessment_dictionary.folders')}</FolderSectionLabel>
                  <FolderCardGrid label={t('admin.assessment_dictionary.folders')}>
                    {current.children.map((node) => (
                      <FolderCard
                        key={node.category.key}
                        title={node.category.name}
                        meta={folderContents(node)}
                        onOpen={() => go(node.category.key)}
                        actions={<RowActions appearance="admin" label={node.category.name} items={folderMenu(node, true)} />}
                      />
                    ))}
                  </FolderCardGrid>
                </Stack>
              ) : null}

              {folderFiles.isError && folderFiles.data === undefined ? (
                <ErrorState size="compact" onRetry={() => void folderFiles.refetch()} retrying={folderFiles.isFetching} />
              ) : folderFiles.isPending ? (
                <LibrarySkeleton />
              ) : files.length > 0 ? (
                <Stack gap="2">
                  <FolderSectionLabel>{t('admin.assessment_dictionary.files')}</FolderSectionLabel>
                  <DocumentRowList label={t('admin.assessment_dictionary.files')}>
                    {files.map((row) => (
                      <DocumentRow
                        key={row.id}
                        kind={documentKind(row.extension)}
                        title={row.title}
                        description={row.description}
                        meta={metaText([row.file_name, row.file_size_label])}
                        actions={actionsFor(row)}
                      />
                    ))}
                  </DocumentRowList>
                </Stack>
              ) : current.children.length === 0 ? (
                <EmptyState appearance="admin" icon={FolderOpenIcon} title={t('admin.assessment_dictionary.empty_folder_title')} description={t('admin.assessment_dictionary.empty_folder_description')} />
              ) : null}
            </Stack>
          )}
        </Tabs>
      )}

      <CategoryModal form={categoryForm} tree={tree} />
      <DocumentModal form={documentForm} options={options} limits={limits} progress={progress} onSubmit={uploadDocument} />

      <ConfirmModal
        title={t('admin.assessment_dictionary.delete_category')}
        dialogId="dictionary-category-delete"
        variant="alert"
        open={pendingCategoryDelete !== null}
        locked={removeCategory.isPending}
        onClose={() => { if (!removeCategory.isPending) setPendingCategoryDelete(null); }}
        onConfirm={() => {
          if (pendingCategoryDelete === null) return;
          const deleting = pendingCategoryDelete;
          removeCategory.mutate(deleting.id, {
            onSuccess: () => { if (current?.category.key === deleting.key) go(deleting.parent_key ?? ''); },
            onSettled: () => setPendingCategoryDelete(null),
          });
        }}
        confirmLabel={t('admin.assessment_dictionary.delete')}
        busy={removeCategory.isPending}
        busyLabel={t('admin.assessment_dictionary.deleting')}
        confirmDisabled={pendingCategoryDelete === null || removeCategory.isPending || categoryBlocked(pendingCategoryDelete)}
      >
        <Text>{pendingCategoryDelete === null ? '' : categoryDeleteMessage(pendingCategoryDelete)}</Text>
      </ConfirmModal>

      <ConfirmModal
        title={t('admin.assessment_dictionary.delete_file')}
        dialogId="dictionary-file-delete"
        variant="alert"
        open={pendingDocumentDelete !== null}
        locked={removeDocument.isPending}
        onClose={() => { if (!removeDocument.isPending) setPendingDocumentDelete(null); }}
        onConfirm={() => pendingDocumentDelete && removeDocument.mutate(pendingDocumentDelete.id, { onSettled: () => setPendingDocumentDelete(null) })}
        confirmLabel={t('admin.assessment_dictionary.delete')}
        busy={removeDocument.isPending}
        busyLabel={t('admin.assessment_dictionary.deleting')}
      >
        <Text>{pendingDocumentDelete === null ? '' : t('admin.assessment_dictionary.delete_file_body', { title: pendingDocumentDelete.title })}</Text>
      </ConfirmModal>
    </Page>
  );
}

function categoryBlocked(category: AssessmentCategory): boolean {
  return category.children_count > 0 || category.files_count > 0;
}

function categoryDeleteMessage(category: AssessmentCategory): string {
  if (!categoryBlocked(category)) {
    return t('admin.assessment_dictionary.delete_category_body', { name: category.name });
  }

  const parts = [
    category.children_count > 0 ? tChoice('admin.assessment_dictionary.subcategory_count', category.children_count, { count: category.children_count }) : null,
    category.files_count > 0 ? tChoice('admin.assessment_dictionary.file_count', category.files_count, { count: category.files_count }) : null,
  ].filter((part): part is string => part !== null);
  const contents = parts.length === 2 ? t('admin.assessment_dictionary.and', { first: parts[0], second: parts[1] }) : parts[0];

  return t('admin.assessment_dictionary.category_not_empty', { name: category.name, contents });
}

/** Create a category (top level or under `parent`), or rename / move one. It cannot move under itself or below. */
function CategoryModal({ form, tree }: { form: CategoryForm; tree: Tree }) {
  const { fields, set, errors } = form;
  const editingKey = form.target?.key ?? null;
  const blocked = editingKey === null ? new Set<string>() : subtreeIds(tree, editingKey);
  const parents = flattenTree(tree).filter((node) => !blocked.has(node.category.key));
  const formId = 'dictionary-category-form';

  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (event.currentTarget.reportValidity()) form.submit();
  };

  return (
    <FormModal
      title={form.target ? t('admin.assessment_dictionary.edit_category') : t('admin.assessment_dictionary.new_category')}
      subtitle={t('admin.assessment_dictionary.category_modal_subtitle')}
      dialogId="dictionary-category-modal"
      busyLabel={t('admin.assessment_dictionary.saving')}
      submitLabel={form.target ? t('admin.assessment_dictionary.save_changes') : t('admin.assessment_dictionary.create')}
      formId={formId}
      {...form.modal}
    >
      <form id={formId} className="flex flex-col gap-4" onSubmit={submit}>
        <Field id="dictionary-category-name" label={t('admin.assessment_dictionary.name')} required error={errors.name}>
          <Input id="dictionary-category-name" required maxLength={150} invalid={Boolean(errors.name)} value={fields.name} onChange={(event) => set({ name: event.target.value })} />
        </Field>
        <Field id="dictionary-category-parent" label={t('admin.assessment_dictionary.parent_category')} hint={t('admin.assessment_dictionary.parent_hint')} error={errors.parent_id}>
          <Select id="dictionary-category-parent" invalid={Boolean(errors.parent_id)} value={fields.parent} onChange={(event) => set({ parent: event.target.value })}>
            <option value="">{t('admin.assessment_dictionary.top_level')}</option>
            {parents.map((node) => (
              <option key={node.category.key} value={node.category.key}>{pathLabel(tree, node.category.key)}</option>
            ))}
          </Select>
        </Field>
      </form>
    </FormModal>
  );
}

function stripExtension(name: string): string {
  const dot = name.lastIndexOf('.');
  return dot > 0 ? name.slice(0, dot) : name;
}

/** Upload a document, or edit one (details, category, order) and optionally replace the file. */
function DocumentModal({
  form,
  options,
  limits,
  progress,
  onSubmit,
}: {
  form: DocumentForm;
  options: CategoryOption[];
  limits: AssessmentUploadLimits;
  /** Upload progress 0-100 of the running save. */
  progress: number;
  onSubmit: () => void;
}) {
  const { fields, set, errors } = form;
  const editing = form.target !== null;
  const accept = limits.extensions.map((extension) => `.${extension}`).join(',');
  const maxMb = Math.round(limits.max_bytes / 1024 / 1024);
  const formId = 'dictionary-file-form';

  const pick = (files: File[]) => {
    const file = files[0] ?? null;
    if (file === null) {
      set({ file: null });
      return;
    }
    const extension = file.name.includes('.') ? file.name.split('.').pop()!.toLowerCase() : '';
    if (limits.extensions.length > 0 && !limits.extensions.includes(extension)) {
      set({ file: null, fileError: t('admin.assessment_dictionary.file_type_not_allowed') });
      return;
    }
    if (limits.max_bytes > 0 && file.size > limits.max_bytes) {
      set({ file: null, fileError: t('admin.assessment_dictionary.file_too_large', { size: maxMb }) });
      return;
    }
    set({ file, fileError: null, title: fields.title.trim() === '' ? stripExtension(file.name) : fields.title });
  };

  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!event.currentTarget.reportValidity()) return;
    if (!editing && fields.file === null) {
      set({ fileError: t('admin.assessment_dictionary.choose_a_file') });
      return;
    }
    onSubmit();
  };

  return (
    <FormModal
      title={editing ? t('admin.assessment_dictionary.edit_file') : t('admin.assessment_dictionary.upload_file')}
      subtitle={t('admin.assessment_dictionary.file_modal_subtitle', { size: maxMb })}
      dialogId="dictionary-file-modal"
      busyLabel={progress >= 100 ? t('admin.assessment_dictionary.saving') : t('admin.assessment_dictionary.uploading')}
      submitLabel={editing ? t('admin.assessment_dictionary.save_changes') : t('admin.assessment_dictionary.upload')}
      formId={formId}
      {...form.modal}
    >
      <form id={formId} className="flex flex-col gap-4" onSubmit={submit}>
        <Field id="dictionary-file-category" label={t('admin.assessment_dictionary.category')} required error={errors.category_id}>
          <Select id="dictionary-file-category" required invalid={Boolean(errors.category_id)} value={fields.category} onChange={(event) => set({ category: event.target.value })}>
            <option value="" disabled>{t('admin.assessment_dictionary.choose_a_category')}</option>
            {options.map((option) => (
              <option key={option.value} value={option.value}>{option.label}</option>
            ))}
          </Select>
        </Field>
        <Field
          id="dictionary-file-upload"
          label={editing ? t('admin.assessment_dictionary.replace_document') : t('admin.assessment_dictionary.document')}
          required={!editing}
          hint={editing ? t('admin.assessment_dictionary.current_file', { name: fields.fileName }) : t('admin.assessment_dictionary.allowed_types')}
          error={fields.fileError ?? errors.file}
        >
          {/* Remounted on every opening, so the picker never shows the previous opening's file. */}
          <FileField
            key={form.open ? 'open' : 'closed'}
            id="dictionary-file-upload"
            trigger="control"
            accept={accept}
            invalid={Boolean(fields.fileError ?? errors.file)}
            buttonLabel={editing ? t('admin.assessment_dictionary.choose_replacement') : t('admin.assessment_dictionary.choose_file')}
            emptyLabel={t('admin.assessment_dictionary.no_file_chosen')}
            uploading={form.pending && fields.file !== null}
            progress={progress}
            onChange={pick}
          />
        </Field>
        <Field id="dictionary-file-title" label={t('admin.assessment_dictionary.title_field')} hint={t('admin.assessment_dictionary.title_hint')} required error={errors.title}>
          <Input id="dictionary-file-title" required maxLength={200} invalid={Boolean(errors.title)} value={fields.title} onChange={(event) => set({ title: event.target.value })} />
        </Field>
        <Field id="dictionary-file-description" label={t('admin.assessment_dictionary.description')} optional error={errors.description}>
          <Textarea id="dictionary-file-description" rows={3} maxLength={2000} value={fields.description} onChange={(event) => set({ description: event.target.value })} />
        </Field>
        <Field id="dictionary-file-order" label={t('admin.assessment_dictionary.order')} hint={t('admin.assessment_dictionary.order_hint')} error={errors.sort_order}>
          <Input id="dictionary-file-order" type="number" min={0} max={100000} value={fields.order} onChange={(event) => set({ order: Number(event.target.value) })} />
        </Field>
      </form>
    </FormModal>
  );
}
