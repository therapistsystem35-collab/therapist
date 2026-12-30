import { useMemo, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { Breadcrumb } from '@/components/common/Breadcrumb';
import { Button } from '@/components/common/Button';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { SearchInput } from '@/components/common/SearchInput';
import { Text } from '@/components/common/Text';
import { ArrowLeftIcon, BookOpenIcon, DownloadIcon, EyeIcon, FolderIcon, FolderOpenIcon, Icon, SearchIcon } from '@/components/common/icons';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Stack } from '@/components/common/layout/layout';
import {
  BelowLargeOnly,
  CategoryTreeItem,
  CategoryTreeList,
  CategoryTreePanel,
  CategoryTreeRow,
  DocumentRow,
  DocumentRowList,
  FolderCard,
  FolderCardGrid,
  LibraryLayout,
  LibrarySkeleton,
} from '@/components/common/library/LibraryKit';
import { useLibraryCategories, useLibraryDocuments, useLibraryDocumentUrl, type LibraryCategory, type LibraryDocument } from '@/lib/api/physio/library';
import { useDebouncedValue } from '@/lib/hooks/useDebouncedValue';
import { t, tChoice } from '@/lib/i18n/t';
import { buildCategoryTree, categoryTrail, type CategoryNode, type CategoryTree } from '@/lib/library/categoryTree';
import { documentKind, metaText, pathText, saveFromUrl, viewFromUrl } from '@/lib/library/documentKind';
import { usePageMeta } from '@/lib/shell/pageMeta';

const BASE = '/physio-dashboard/library';

/** The page URL of a category (the top level without one). */
export function libraryUrl(categoryId: string): string {
  return categoryId === '' ? BASE : `${BASE}?category=${encodeURIComponent(categoryId)}`;
}

type Node = CategoryNode<LibraryCategory>;
type OpenDocument = (item: LibraryDocument, inline: boolean) => void;

/**
 * The physio Library: the admins' assessment documents, read-only. On a large screen the category tree sits beside
 * the open category (its subcategories, then its documents); on a phone the tree is hidden and the page walks one
 * level at a time with a back button. The open category is in the URL (`?category=`), so Back and links work.
 * Searching looks at document titles across every category and shows where each one lives.
 */
export function PhysioLibraryPage() {
  usePageMeta({ title: t('physio.library_page.library'), breadcrumbs: [{ url: null, label: t('physio.library_page.library') }] });

  const [params, setParams] = useSearchParams();
  const selected = params.get('category') ?? '';
  const [search, setSearch] = useState('');
  const [query, settleNow] = useDebouncedValue(search.trim());

  const categories = useLibraryCategories();
  const tree = useMemo(() => buildCategoryTree(categories.data ?? []), [categories.data]);
  const current = selected === '' ? undefined : tree.byId.get(selected);
  const documents = useLibraryDocuments({ category: current?.category.id ?? '', search: query });
  const link = useLibraryDocumentUrl();

  const [expanded, setExpanded] = useState<ReadonlySet<string>>(new Set());
  const [expandedFor, setExpandedFor] = useState('');
  if (current !== undefined && expandedFor !== selected) {
    setExpandedFor(selected);
    setExpanded((open) => new Set([...open, ...categoryTrail(tree, selected).map((category) => category.id)]));
  }

  const go = (categoryId: string) => {
    setSearch('');
    settleNow('');
    setParams(categoryId === '' ? {} : { category: categoryId });
  };
  const toggle = (id: string) => setExpanded((open) => {
    const next = new Set(open);
    if (next.has(id)) next.delete(id);
    else next.add(id);
    return next;
  });
  const openDocument: OpenDocument = (item, inline) => {
    link.mutate({ id: item.id, inline }, { onSuccess: (url) => (inline ? viewFromUrl(url) : saveFromUrl(url)) });
  };

  return (
    <Page>
      <PageHeader title={t('physio.library_page.library')} subtitle={t('physio.library_page.subtitle')} />
      <SearchInput variant="record" value={search} placeholder={t('physio.library_page.search_placeholder')} label={t('physio.library_page.search_label')} onChange={setSearch} />

      {categories.isError && categories.data === undefined ? (
        <ErrorState onRetry={() => void categories.refetch()} retrying={categories.isFetching} />
      ) : categories.isPending ? (
        <LibrarySkeleton tree />
      ) : tree.roots.length === 0 ? (
        <EmptyState appearance="physio" icon={BookOpenIcon} title={t('physio.library_page.empty_title')} description={t('physio.library_page.empty_description')} />
      ) : (
        <LibraryLayout>
          <CategoryTreePanel sticky label={t('physio.library_page.categories')}>
            <CategoryTreeRow label={t('physio.library_page.all_categories')} icon={BookOpenIcon} active={selected === '' && query === ''} onSelect={() => go('')} />
            <CategoryBranch nodes={tree.roots} selected={query === '' ? selected : ''} expanded={expanded} onToggle={toggle} onSelect={go} />
          </CategoryTreePanel>

          <Stack>
            {query !== '' ? (
              <SearchResults query={query} documents={documents} onOpen={openDocument} opening={link.isPending} />
            ) : selected !== '' && current === undefined ? (
              <EmptyState
                appearance="physio"
                icon={FolderIcon}
                title={t('physio.library_page.missing_title')}
                description={t('physio.library_page.missing_description')}
                action={<Button variant="secondary" onClick={() => go('')}>{t('physio.library_page.back_to_library')}</Button>}
              />
            ) : (
              <CategoryView tree={tree} current={current} documents={documents} onGo={go} onOpen={openDocument} opening={link.isPending} />
            )}
          </Stack>
        </LibraryLayout>
      )}
    </Page>
  );
}

function CategoryBranch({
  nodes,
  nested = false,
  selected,
  expanded,
  onToggle,
  onSelect,
}: {
  nodes: Node[];
  nested?: boolean;
  selected: string;
  expanded: ReadonlySet<string>;
  onToggle: (id: string) => void;
  onSelect: (id: string) => void;
}) {
  return (
    <CategoryTreeList nested={nested}>
      {nodes.map((node) => {
        const { id, name } = node.category;
        const open = expanded.has(id);
        const hasChildren = node.children.length > 0;

        return (
          <CategoryTreeItem key={id}>
            <CategoryTreeRow
              label={name}
              count={node.totalFiles}
              icon={selected === id ? FolderOpenIcon : FolderIcon}
              active={selected === id}
              expander={hasChildren ? { open, label: open ? t('physio.library_page.collapse', { name }) : t('physio.library_page.expand', { name }), onToggle: () => onToggle(id) } : 'spacer'}
              onSelect={() => onSelect(id)}
            />
            {hasChildren && open ? <CategoryBranch nested nodes={node.children} selected={selected} expanded={expanded} onToggle={onToggle} onSelect={onSelect} /> : null}
          </CategoryTreeItem>
        );
      })}
    </CategoryTreeList>
  );
}

type DocumentsQuery = ReturnType<typeof useLibraryDocuments>;

function CategoryView({
  tree,
  current,
  documents,
  onGo,
  onOpen,
  opening,
}: {
  tree: CategoryTree<LibraryCategory>;
  current: Node | undefined;
  documents: DocumentsQuery;
  onGo: (id: string) => void;
  onOpen: OpenDocument;
  opening: boolean;
}) {
  const folders = current === undefined ? tree.roots : current.children;
  const trail = current === undefined ? [] : categoryTrail(tree, current.category.id);
  const parentId = current?.category.parent_id ?? '';
  const files = current === undefined ? [] : (documents.data ?? []);

  return (
    <>
      <Stack gap="2">
        {current !== undefined ? (
          <>
            <BelowLargeOnly>
              <Button variant="ghost" size="sm" icon={<Icon icon={ArrowLeftIcon} />} onClick={() => onGo(parentId)}>
                {parentId === '' ? t('physio.library_page.back_to_library') : t('physio.library_page.back')}
              </Button>
            </BelowLargeOnly>
            <Breadcrumb
              truncate
              items={[
                { label: t('physio.library_page.library'), url: libraryUrl('') },
                ...trail.map((category, index) => ({ label: category.name, url: index === trail.length - 1 ? null : libraryUrl(category.id) })),
              ]}
            />
          </>
        ) : null}
        <Text as="h2" size="base" weight="semibold">{current === undefined ? t('physio.library_page.all_categories') : current.category.name}</Text>
      </Stack>

      {folders.length > 0 ? (
        <FolderCardGrid label={t('physio.library_page.subcategories')}>
          {folders.map((node) => (
            <FolderCard key={node.category.id} title={node.category.name} meta={documentCount(node.totalFiles)} onOpen={() => onGo(node.category.id)} />
          ))}
        </FolderCardGrid>
      ) : null}

      {current === undefined ? null : documents.isError && documents.data === undefined ? (
        <ErrorState size="compact" onRetry={() => void documents.refetch()} retrying={documents.isFetching} />
      ) : documents.isPending ? (
        <LibrarySkeleton />
      ) : files.length > 0 ? (
        <DocumentList documents={files} onOpen={onOpen} opening={opening} />
      ) : folders.length === 0 ? (
        <EmptyState appearance="physio" size="compact" icon={FolderOpenIcon} title={t('physio.library_page.empty_category_title')} description={t('physio.library_page.empty_category_description')} />
      ) : null}
    </>
  );
}

function SearchResults({ query, documents, onOpen, opening }: { query: string; documents: DocumentsQuery; onOpen: OpenDocument; opening: boolean }) {
  const rows = documents.data ?? [];

  return (
    <>
      <Text as="h2" size="base" weight="semibold">{t('physio.library_page.results_for', { query })}</Text>
      {documents.isError && documents.data === undefined ? (
        <ErrorState size="compact" onRetry={() => void documents.refetch()} retrying={documents.isFetching} />
      ) : documents.isPending ? (
        <LibrarySkeleton />
      ) : rows.length === 0 ? (
        <EmptyState appearance="physio" size="compact" icon={SearchIcon} title={t('physio.library_page.no_results_title')} description={t('physio.library_page.no_results_description')} />
      ) : (
        <DocumentList documents={rows} onOpen={onOpen} opening={opening} showPath />
      )}
    </>
  );
}

function DocumentList({ documents, onOpen, opening, showPath = false }: { documents: LibraryDocument[]; onOpen: OpenDocument; opening: boolean; showPath?: boolean }) {
  return (
    <DocumentRowList label={t('physio.library_page.documents')}>
      {documents.map((item) => (
        <DocumentRow
          key={item.id}
          kind={documentKind(item.extension)}
          title={item.title}
          description={item.description}
          meta={metaText([item.extension.toUpperCase(), item.file_size_label, showPath ? pathText(item.category_path) : null])}
          actions={
            <>
              {item.previewable ? (
                <Button variant="ghost" size="sm" disabled={opening} icon={<Icon icon={EyeIcon} />} onClick={() => onOpen(item, true)}>{t('physio.library_page.view')}</Button>
              ) : null}
              <Button variant="secondary" size="sm" disabled={opening} icon={<Icon icon={DownloadIcon} />} onClick={() => onOpen(item, false)}>{t('physio.library_page.download')}</Button>
            </>
          }
        />
      ))}
    </DocumentRowList>
  );
}

function documentCount(count: number): string {
  return tChoice('physio.library_page.document_count', count, { count });
}
