import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { useListState } from '@/lib/admin/listState';
import { Button } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Field } from '@/components/common/Field';
import { FileField } from '@/components/common/FileField';
import { FilterBar } from '@/components/common/FilterBar';
import { FilterSelect } from '@/components/common/FilterSelect';
import { IconButton } from '@/components/common/IconButton';
import { Input } from '@/components/common/Input';
import { ListRow } from '@/components/common/List';
import { RowActions } from '@/components/common/RowActions';
import { Select } from '@/components/common/Select';
import { Text } from '@/components/common/Text';
import { Textarea } from '@/components/common/Textarea';
import {
  BookOpenIcon,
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
import { CategoryTreeItem, CategoryTreeList, CategoryTreePanel, CategoryTreeRow, DocumentCell, LibraryLayout, LibrarySkeleton } from '@/components/common/library/LibraryKit';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import {
  useAssessmentCategories,
  useAssessmentDocumentUrl,
  useAssessmentDocuments,
  useDeleteAssessmentCategory,
  useDeleteAssessmentDocument,
  useReorderAssessmentCategories,
  useSaveAssessmentCategory,
  useSaveAssessmentDocument,
  type AssessmentCategory,
  type AssessmentDocument,
  type AssessmentUploadLimits,
} from '@/lib/api/admin/assessmentDictionary';
import { t, tChoice } from '@/lib/i18n/t';
import { buildCategoryTree, categoryTrail, flattenTree, subtreeIds, type CategoryNode, type CategoryTree } from '@/lib/library/categoryTree';
import { documentKind, metaText, pathText, saveFromUrl, viewFromUrl } from '@/lib/library/documentKind';
import { usePageMeta } from '@/lib/shell/pageMeta';

type Node = CategoryNode<AssessmentCategory>;
type Tree = CategoryTree<AssessmentCategory>;

type CategoryDraft = { id: string | null; name: string; parent: string };
type DocumentDraft = { id: string | null; category: string; title: string; description: string; order: number; file: File | null; fileName: string };

const NO_LIMITS: AssessmentUploadLimits = { extensions: [], max_bytes: 0 };

/** "Neuro / Spinal cord / ASIA", the way a category is named in a picker. */
function pathLabel(tree: Tree, id: string): string {
  return pathText(categoryTrail(tree, id).map((category) => category.name));
}

/**
 * Admin assessment dictionary: the category tree (create, rename, move, reorder, delete when empty) beside the
 * documents, which can be searched, filtered by a category (and everything under it), uploaded, edited, moved,
 * replaced and deleted. Physiotherapists read the same documents in their Library.
 */
export function AssessmentDictionaryPage() {
  usePageMeta({ title: t('admin.assessment_dictionary.title'), breadcrumbs: [{ url: null, label: t('admin.assessment_dictionary.title') }] });

  const [search, setSearch] = useListState('search', '');
  const [category, setCategory] = useListState('category', '');
  const [page, setPage] = useState(1);

  const categories = useAssessmentCategories();
  const tree = useMemo(() => buildCategoryTree(categories.data?.data ?? []), [categories.data]);
  const limits = categories.data?.meta ?? NO_LIMITS;
  const filterCategory = category !== '' && tree.byId.has(category) ? category : '';
  const documents = useAssessmentDocuments({ search: search.trim(), category: filterCategory, page });
  const reorder = useReorderAssessmentCategories();
  const link = useAssessmentDocumentUrl();

  const [categoryDraft, setCategoryDraft] = useState<CategoryDraft | null>(null);
  const [pendingCategoryDelete, setPendingCategoryDelete] = useState<AssessmentCategory | null>(null);
  const [documentDraft, setDocumentDraft] = useState<DocumentDraft | null>(null);
  const [pendingDocumentDelete, setPendingDocumentDelete] = useState<AssessmentDocument | null>(null);

  const removeCategory = useDeleteAssessmentCategory();
  const removeDocument = useDeleteAssessmentDocument();

  const options = useMemo(() => flattenTree(tree).map((node) => ({ value: node.category.id, label: pathLabel(tree, node.category.id) })), [tree]);
  const filtered = search.trim() !== '' || filterCategory !== '';
  const rows = documents.data?.data ?? [];
  const meta = documents.data?.meta;

  const pickCategory = (id: string) => {
    setCategory(id);
    setPage(1);
  };
  const move = (node: Node, direction: -1 | 1) => {
    const parent = node.category.parent_id === null ? undefined : tree.byId.get(node.category.parent_id);
    const siblings = (parent === undefined ? tree.roots : parent.children).map((sibling) => sibling.category.id);
    const index = siblings.indexOf(node.category.id);
    const target = index + direction;
    if (index < 0 || target < 0 || target >= siblings.length) return;
    siblings.splice(index, 1);
    siblings.splice(target, 0, node.category.id);
    reorder.mutate(siblings);
  };
  const newDocument = (inCategory: string) => setDocumentDraft({ id: null, category: inCategory, title: '', description: '', order: 0, file: null, fileName: '' });
  const editDocument = (row: AssessmentDocument) => setDocumentDraft({ id: row.id, category: row.category_id, title: row.title, description: row.description ?? '', order: row.sort_order, file: null, fileName: row.file_name });
  const open = (row: AssessmentDocument, inline: boolean) => link.mutate({ id: row.id, inline }, { onSuccess: (url) => (inline ? viewFromUrl(url) : saveFromUrl(url)) });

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
    {
      key: 'title',
      primary: true,
      header: t('admin.assessment_dictionary.document'),
      render: (row) => (
        <DocumentCell kind={documentKind(row.extension)} title={row.title} fileName={row.file_name} />
      ),
    },
    { key: 'category', header: t('admin.assessment_dictionary.category'), hideBelow: 'lg', render: (row) => pathText(row.category_path) },
    { key: 'size', header: t('admin.assessment_dictionary.size'), numeric: true, render: (row) => row.file_size_label },
    { key: 'actions', header: <span className="sr-only">{t('admin.assessment_dictionary.actions')}</span>, align: 'end', sticky: 'end', render: actionsFor },
  ];

  return (
    <Page>
      <PageHeader
        layout="admin"
        title={t('admin.assessment_dictionary.title')}
        subtitle={t('admin.assessment_dictionary.subtitle')}
        actions={
          <div className="flex flex-wrap items-center gap-2">
            <Button variant="secondary" icon={<Icon icon={PlusIcon} />} onClick={() => setCategoryDraft({ id: null, name: '', parent: '' })}>{t('admin.assessment_dictionary.new_category')}</Button>
            <Button variant="primary" icon={<Icon icon={UploadIcon} />} disabled={tree.roots.length === 0} title={tree.roots.length === 0 ? t('admin.assessment_dictionary.create_a_category_first') : undefined} onClick={() => newDocument(filterCategory)}>
              {t('admin.assessment_dictionary.upload_file')}
            </Button>
          </div>
        }
      />

      <LibraryLayout wide>
        <CategoryTreePanel label={t('admin.assessment_dictionary.categories')} heading={<Text as="h2" weight="semibold">{t('admin.assessment_dictionary.categories')}</Text>}>
          {categories.isError && categories.data === undefined ? (
            <ErrorState size="compact" onRetry={() => void categories.refetch()} retrying={categories.isFetching} />
          ) : categories.isPending ? (
            <LibrarySkeleton />
          ) : tree.roots.length === 0 ? (
            <EmptyState
              appearance="admin"
              icon={FolderIcon}
              title={t('admin.assessment_dictionary.no_categories_yet')}
              description={t('admin.assessment_dictionary.no_categories_description')}
              action={<Button variant="primary" onClick={() => setCategoryDraft({ id: null, name: '', parent: '' })}>{t('admin.assessment_dictionary.new_category')}</Button>}
            />
          ) : (
            <>
              <CategoryTreeRow mark="pressed" label={t('admin.assessment_dictionary.all_files')} icon={BookOpenIcon} active={filterCategory === ''} onSelect={() => pickCategory('')} />
              <AdminCategoryBranch
                nodes={tree.roots}
                selected={filterCategory}
                reordering={reorder.isPending}
                onSelect={pickCategory}
                onMove={move}
                onAddChild={(node) => setCategoryDraft({ id: null, name: '', parent: node.category.id })}
                onEdit={(node) => setCategoryDraft({ id: node.category.id, name: node.category.name, parent: node.category.parent_id ?? '' })}
                onUpload={(node) => newDocument(node.category.id)}
                onDelete={(node) => setPendingCategoryDelete(node.category)}
              />
            </>
          )}
        </CategoryTreePanel>

        <Stack gap="3">
          <FilterBar
            appearance="admin"
            activeCount={filtered ? 1 : 0}
            search={{ value: search, onChange: (value) => { setSearch(value); setPage(1); }, placeholder: t('admin.assessment_dictionary.search_files'), debounceMs: 300 }}
            filters={
              <FilterSelect
                label={t('admin.assessment_dictionary.category')}
                value={filterCategory === '' ? 'all' : filterCategory}
                options={[{ value: 'all', label: t('admin.assessment_dictionary.all_categories') }, ...options]}
                onChange={(value) => pickCategory(value === 'all' ? '' : value)}
              />
            }
            active={filtered}
            onClear={() => { setSearch(''); pickCategory(''); }}
            busy={documents.isFetching}
          />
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
            mobile={(row) => (
              <ListRow
                title={row.title}
                meta={metaText([pathText(row.category_path), row.file_size_label])}
                actions={actionsFor(row)}
              />
            )}
            pagination={meta && meta.last_page > 1 ? { mode: 'cursor', currentPage: meta.current_page, perPage: meta.per_page, total: meta.total, hasPrev: meta.current_page > 1, hasMore: meta.current_page < meta.last_page, onPrev: () => setPage(Math.max(1, meta.current_page - 1)), onNext: () => setPage(meta.current_page + 1), label: t('admin.assessment_dictionary.files') } : undefined}
            empty={
              <EmptyState
                appearance="admin"
                icon={filtered ? FolderXIcon : FolderOpenIcon}
                title={filtered ? t('admin.assessment_dictionary.no_matching_files') : t('admin.assessment_dictionary.no_files_yet')}
                description={filtered ? t('admin.assessment_dictionary.try_a_different_search') : t('admin.assessment_dictionary.no_files_description')}
              />
            }
          />
        </Stack>
      </LibraryLayout>

      <CategoryModal draft={categoryDraft} tree={tree} onClose={() => setCategoryDraft(null)} />
      <DocumentModal draft={documentDraft} options={options} limits={limits} onClose={() => setDocumentDraft(null)} />

      <ConfirmModal
        title={t('admin.assessment_dictionary.delete_category')}
        dialogId="dictionary-category-delete"
        variant="alert"
        open={pendingCategoryDelete !== null}
        locked={removeCategory.isPending}
        onClose={() => { if (!removeCategory.isPending) setPendingCategoryDelete(null); }}
        onConfirm={() => pendingCategoryDelete && removeCategory.mutate(pendingCategoryDelete.id, { onSettled: () => setPendingCategoryDelete(null) })}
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

function AdminCategoryBranch({
  nodes,
  nested = false,
  selected,
  reordering,
  onSelect,
  onMove,
  onAddChild,
  onEdit,
  onUpload,
  onDelete,
}: {
  nodes: Node[];
  nested?: boolean;
  selected: string;
  reordering: boolean;
  onSelect: (id: string) => void;
  onMove: (node: Node, direction: -1 | 1) => void;
  onAddChild: (node: Node) => void;
  onEdit: (node: Node) => void;
  onUpload: (node: Node) => void;
  onDelete: (node: Node) => void;
}) {
  return (
    <CategoryTreeList nested={nested}>
      {nodes.map((node, index) => {
        const { id, name } = node.category;
        const active = selected === id;

        return (
          <CategoryTreeItem key={id}>
            <CategoryTreeRow
              mark="pressed"
              label={name}
              count={node.totalFiles}
              icon={active ? FolderOpenIcon : FolderIcon}
              active={active}
              onSelect={() => onSelect(id)}
              trailing={
                <>
                  <IconButton label={t('admin.assessment_dictionary.move_up', { name })} icon={<Icon icon={ChevronUpIcon} />} disabled={index === 0 || reordering} onClick={() => onMove(node, -1)} />
                  <IconButton label={t('admin.assessment_dictionary.move_down', { name })} icon={<Icon icon={ChevronDownIcon} />} disabled={index === nodes.length - 1 || reordering} onClick={() => onMove(node, 1)} />
                  <RowActions
                    appearance="admin"
                    label={name}
                    items={[
                      { label: t('admin.assessment_dictionary.add_subcategory'), icon: <Icon icon={PlusIcon} />, onSelect: () => onAddChild(node) },
                      { label: t('admin.assessment_dictionary.rename_or_move'), icon: <Icon icon={PencilIcon} />, onSelect: () => onEdit(node) },
                      { label: t('admin.assessment_dictionary.upload_here'), icon: <Icon icon={UploadIcon} />, onSelect: () => onUpload(node) },
                      { label: t('admin.assessment_dictionary.delete'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', onSelect: () => onDelete(node) },
                    ]}
                  />
                </>
              }
            />
            {node.children.length > 0 ? (
              <AdminCategoryBranch
                nested
                nodes={node.children}
                selected={selected}
                reordering={reordering}
                onSelect={onSelect}
                onMove={onMove}
                onAddChild={onAddChild}
                onEdit={onEdit}
                onUpload={onUpload}
                onDelete={onDelete}
              />
            ) : null}
          </CategoryTreeItem>
        );
      })}
    </CategoryTreeList>
  );
}

/** Create a category (top level or under `parent`), or rename / move one. It cannot move under itself or below. */
function CategoryModal({ draft, tree, onClose }: { draft: CategoryDraft | null; tree: Tree; onClose: () => void }) {
  const save = useSaveAssessmentCategory();
  const [form, setForm] = useState<CategoryDraft | null>(draft);
  const [seen, setSeen] = useState<CategoryDraft | null>(draft);
  if (draft !== seen) {
    setSeen(draft);
    setForm(draft);
  }
  const { reset } = save;
  useEffect(() => reset(), [draft, reset]);

  const editingId = form?.id ?? null;
  const blocked = editingId === null ? new Set<string>() : subtreeIds(tree, editingId);
  const parents = flattenTree(tree).filter((node) => !blocked.has(node.category.id));
  const errors = save.fieldErrors;
  const formId = 'dictionary-category-form';

  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (form === null || !(event.currentTarget as HTMLFormElement).reportValidity()) return;
    save.mutate({ id: form.id, fields: { name: form.name.trim(), parent_id: form.parent === '' ? null : form.parent } }, { onSuccess: onClose });
  };

  return (
    <FormModal
      title={form?.id ? t('admin.assessment_dictionary.edit_category') : t('admin.assessment_dictionary.new_category')}
      subtitle={t('admin.assessment_dictionary.category_modal_subtitle')}
      dialogId="dictionary-category-modal"
      open={draft !== null}
      onClose={() => { if (!save.isPending) onClose(); }}
      locked={save.isPending}
      busy={save.isPending}
      busyLabel={t('admin.assessment_dictionary.saving')}
      submitLabel={form?.id ? t('admin.assessment_dictionary.save_changes') : t('admin.assessment_dictionary.create')}
      formId={formId}
    >
      {form === null ? null : (
        <form id={formId} className="flex flex-col gap-4" onSubmit={submit}>
          <Field id="dictionary-category-name" label={t('admin.assessment_dictionary.name')} required error={errors.name}>
            <Input id="dictionary-category-name" required maxLength={150} invalid={Boolean(errors.name)} value={form.name} onChange={(event) => setForm({ ...form, name: event.target.value })} />
          </Field>
          <Field id="dictionary-category-parent" label={t('admin.assessment_dictionary.parent_category')} hint={t('admin.assessment_dictionary.parent_hint')} error={errors.parent_id}>
            <Select id="dictionary-category-parent" invalid={Boolean(errors.parent_id)} value={form.parent} onChange={(event) => setForm({ ...form, parent: event.target.value })}>
              <option value="">{t('admin.assessment_dictionary.top_level')}</option>
              {parents.map((node) => (
                <option key={node.category.id} value={node.category.id}>{pathLabel(tree, node.category.id)}</option>
              ))}
            </Select>
          </Field>
        </form>
      )}
    </FormModal>
  );
}

function stripExtension(name: string): string {
  const dot = name.lastIndexOf('.');
  return dot > 0 ? name.slice(0, dot) : name;
}

/** Upload a document, or edit one (details, category, order) and optionally replace the file. */
function DocumentModal({
  draft,
  options,
  limits,
  onClose,
}: {
  draft: DocumentDraft | null;
  options: { value: string; label: string }[];
  limits: AssessmentUploadLimits;
  onClose: () => void;
}) {
  const save = useSaveAssessmentDocument();
  const [form, setForm] = useState<DocumentDraft | null>(draft);
  const [seen, setSeen] = useState<DocumentDraft | null>(draft);
  const [progress, setProgress] = useState(0);
  const [fileError, setFileError] = useState<string | null>(null);
  const [pickerKey, setPickerKey] = useState(0);
  if (draft !== seen) {
    setSeen(draft);
    setForm(draft);
    setProgress(0);
    setFileError(null);
    setPickerKey((key) => key + 1);
  }
  const { reset } = save;
  useEffect(() => reset(), [draft, reset]);

  const errors = save.fieldErrors;
  const editing = form?.id !== null && form?.id !== undefined;
  const accept = limits.extensions.map((extension) => `.${extension}`).join(',');
  const maxMb = Math.round(limits.max_bytes / 1024 / 1024);
  const formId = 'dictionary-file-form';

  const pick = (files: File[]) => {
    if (form === null) return;
    const file = files[0] ?? null;
    if (file === null) {
      setForm({ ...form, file: null });
      return;
    }
    const extension = file.name.includes('.') ? file.name.split('.').pop()!.toLowerCase() : '';
    if (limits.extensions.length > 0 && !limits.extensions.includes(extension)) {
      setFileError(t('admin.assessment_dictionary.file_type_not_allowed'));
      setForm({ ...form, file: null });
      return;
    }
    if (limits.max_bytes > 0 && file.size > limits.max_bytes) {
      setFileError(t('admin.assessment_dictionary.file_too_large', { size: maxMb }));
      setForm({ ...form, file: null });
      return;
    }
    setFileError(null);
    setForm({ ...form, file, title: form.title.trim() === '' ? stripExtension(file.name) : form.title });
  };

  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (form === null || !(event.currentTarget as HTMLFormElement).reportValidity()) return;
    if (!editing && form.file === null) {
      setFileError(t('admin.assessment_dictionary.choose_a_file'));
      return;
    }
    setProgress(0);
    save.mutate(
      { id: form.id, fields: { category_id: form.category, title: form.title.trim(), description: form.description, sort_order: form.order, file: form.file }, onProgress: setProgress },
      { onSuccess: onClose },
    );
  };

  return (
    <FormModal
      title={editing ? t('admin.assessment_dictionary.edit_file') : t('admin.assessment_dictionary.upload_file')}
      subtitle={t('admin.assessment_dictionary.file_modal_subtitle', { size: maxMb })}
      dialogId="dictionary-file-modal"
      open={draft !== null}
      onClose={() => { if (!save.isPending) onClose(); }}
      locked={save.isPending}
      busy={save.isPending}
      busyLabel={progress >= 100 ? t('admin.assessment_dictionary.saving') : t('admin.assessment_dictionary.uploading')}
      submitLabel={editing ? t('admin.assessment_dictionary.save_changes') : t('admin.assessment_dictionary.upload')}
      formId={formId}
    >
      {form === null ? null : (
        <form id={formId} className="flex flex-col gap-4" onSubmit={submit}>
          <Field id="dictionary-file-category" label={t('admin.assessment_dictionary.category')} required error={errors.category_id}>
            <Select id="dictionary-file-category" required invalid={Boolean(errors.category_id)} value={form.category} onChange={(event) => setForm({ ...form, category: event.target.value })}>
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
            hint={editing ? t('admin.assessment_dictionary.current_file', { name: form.fileName }) : t('admin.assessment_dictionary.allowed_types')}
            error={fileError ?? errors.file}
          >
            <FileField
              key={pickerKey}
              id="dictionary-file-upload"
              trigger="control"
              accept={accept}
              invalid={Boolean(fileError ?? errors.file)}
              buttonLabel={editing ? t('admin.assessment_dictionary.choose_replacement') : t('admin.assessment_dictionary.choose_file')}
              emptyLabel={t('admin.assessment_dictionary.no_file_chosen')}
              uploading={save.isPending && form.file !== null}
              progress={progress}
              onChange={pick}
            />
          </Field>
          <Field id="dictionary-file-title" label={t('admin.assessment_dictionary.title_field')} hint={t('admin.assessment_dictionary.title_hint')} required error={errors.title}>
            <Input id="dictionary-file-title" required maxLength={200} invalid={Boolean(errors.title)} value={form.title} onChange={(event) => setForm({ ...form, title: event.target.value })} />
          </Field>
          <Field id="dictionary-file-description" label={t('admin.assessment_dictionary.description')} optional error={errors.description}>
            <Textarea id="dictionary-file-description" rows={3} maxLength={2000} value={form.description} onChange={(event) => setForm({ ...form, description: event.target.value })} />
          </Field>
          <Field id="dictionary-file-order" label={t('admin.assessment_dictionary.order')} hint={t('admin.assessment_dictionary.order_hint')} error={errors.sort_order}>
            <Input id="dictionary-file-order" type="number" min={0} max={100000} value={form.order} onChange={(event) => setForm({ ...form, order: Number(event.target.value) })} />
          </Field>
        </form>
      )}
    </FormModal>
  );
}
