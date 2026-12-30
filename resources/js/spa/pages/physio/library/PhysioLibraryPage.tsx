import { useMemo, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { Breadcrumb } from '@/components/common/Breadcrumb';
import { Button } from '@/components/common/Button';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { SearchInput } from '@/components/common/SearchInput';
import { Tabs } from '@/components/common/Tabs';
import { Text } from '@/components/common/Text';
import { ArrowLeftIcon, BookOpenIcon, DownloadIcon, EyeIcon, FolderIcon, FolderOpenIcon, Icon, SearchIcon } from '@/components/common/icons';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Stack } from '@/components/common/layout/layout';
import { DocumentRow, DocumentRowList, FolderCard, FolderCardGrid, FolderSectionLabel, FolderToolbar, LibrarySkeleton } from '@/components/common/library/LibraryKit';
import { useLibraryCategories, useLibraryDocuments, useLibraryDocumentUrl, type LibraryCategory, type LibraryDocument } from '@/lib/api/physio/library';
import { useDebouncedValue } from '@/lib/hooks/useDebouncedValue';
import { t, tChoice } from '@/lib/i18n/t';
import { buildCategoryTree, categoryTrail, type CategoryNode, type CategoryTree } from '@/lib/library/categoryTree';
import { documentKind, metaText, pathText, saveFromUrl, viewFromUrl } from '@/lib/library/documentKind';
import { usePageMeta } from '@/lib/shell/pageMeta';

const BASE = '/physio-dashboard/library';

/** The page URL of a folder, by its stable key (the first tab without one). */
export function libraryUrl(categoryId: string): string {
  return categoryId === '' ? BASE : `${BASE}?category=${encodeURIComponent(categoryId)}`;
}

type Node = CategoryNode<LibraryCategory>;
type OpenDocument = (item: LibraryDocument, inline: boolean) => void;

/** "2 folders · 5 documents": what a folder card holds (documents counted through every subfolder). */
export function folderContents(node: Node): string {
  return metaText([
    node.children.length > 0 ? tChoice('physio.library_page.folder_count', node.children.length, { count: node.children.length }) : null,
    tChoice('physio.library_page.document_count', node.totalFiles, { count: node.totalFiles }),
  ]);
}

/**
 * The physio Library, read-only, laid out like a file explorer: the top-level categories are tabs; inside one, its
 * subcategories are folder cards that open to show their own folders and documents, with a breadcrumb and a back
 * button to climb out. The open folder is in the URL (`?category=`), so Back and links work. Searching looks across
 * every category and shows where each document lives.
 */
export function PhysioLibraryPage() {
  usePageMeta({ title: t('physio.library_page.library'), breadcrumbs: [{ url: null, label: t('physio.library_page.library') }] });

  const [params, setParams] = useSearchParams();
  const [search, setSearch] = useState('');
  const [query, settleNow] = useDebouncedValue(search.trim());

  const categories = useLibraryCategories();
  const tree = useMemo(() => buildCategoryTree(categories.data ?? []), [categories.data]);
  const asked = params.get('category') ?? '';
  const current: Node | undefined = asked === '' ? tree.roots[0] : tree.byKey.get(asked);
  const trail = current === undefined ? [] : categoryTrail(tree, current.category.key);
  const root = trail[0]?.key ?? '';

  const documents = useLibraryDocuments({ category: query === '' ? (current?.category.id ?? '') : '', categoryKey: current?.category.key ?? '', search: query });
  const link = useLibraryDocumentUrl();

  const go = (categoryId: string) => {
    setSearch('');
    settleNow('');
    setParams(categoryId === '' ? {} : { category: categoryId });
  };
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
        <LibrarySkeleton />
      ) : tree.roots.length === 0 ? (
        <EmptyState appearance="physio" icon={BookOpenIcon} title={t('physio.library_page.empty_title')} description={t('physio.library_page.empty_description')} />
      ) : query !== '' ? (
        <SearchResults query={query} documents={documents} onOpen={openDocument} opening={link.isPending} />
      ) : (
        <Tabs
          appearance="underline"
          standalone
          label={t('physio.library_page.categories')}
          tabs={tree.roots.map((node) => ({ id: node.category.key, label: node.category.name, hint: node.totalFiles }))}
          value={root === '' ? tree.roots[0].category.key : root}
          onChange={go}
        >
          {current === undefined ? (
            <EmptyState
              appearance="physio"
              icon={FolderIcon}
              title={t('physio.library_page.missing_title')}
              description={t('physio.library_page.missing_description')}
              action={<Button variant="secondary" onClick={() => go('')}>{t('physio.library_page.back_to_library')}</Button>}
            />
          ) : (
            <FolderView tree={tree} current={current} documents={documents} onGo={go} onOpen={openDocument} opening={link.isPending} />
          )}
        </Tabs>
      )}
    </Page>
  );
}

type DocumentsQuery = ReturnType<typeof useLibraryDocuments>;

/** One open folder: where it is, its subfolders as cards, then its own documents. */
function FolderView({
  tree,
  current,
  documents,
  onGo,
  onOpen,
  opening,
}: {
  tree: CategoryTree<LibraryCategory>;
  current: Node;
  documents: DocumentsQuery;
  onGo: (id: string) => void;
  onOpen: OpenDocument;
  opening: boolean;
}) {
  const trail = categoryTrail(tree, current.category.key);
  const nested = trail.length > 1;
  const files = documents.data ?? [];
  const folders = current.children;

  return (
    <Stack>
      {nested ? (
        <FolderToolbar
          trail={
            <>
              <Button variant="ghost" size="sm" icon={<Icon icon={ArrowLeftIcon} />} onClick={() => onGo(current.category.parent_key ?? '')}>
                {t('physio.library_page.back')}
              </Button>
              <Breadcrumb
                truncate
                items={trail.map((category, index) => ({ label: category.name, url: index === trail.length - 1 ? null : libraryUrl(category.key) }))}
              />
            </>
          }
        />
      ) : null}

      {folders.length > 0 ? (
        <Stack gap="2">
          <FolderSectionLabel>{t('physio.library_page.subcategories')}</FolderSectionLabel>
          <FolderCardGrid label={t('physio.library_page.subcategories')}>
            {folders.map((node) => (
              <FolderCard key={node.category.key} title={node.category.name} meta={folderContents(node)} onOpen={() => onGo(node.category.key)} />
            ))}
          </FolderCardGrid>
        </Stack>
      ) : null}

      {documents.isError && documents.data === undefined ? (
        <ErrorState size="compact" onRetry={() => void documents.refetch()} retrying={documents.isFetching} />
      ) : documents.isPending ? (
        <LibrarySkeleton />
      ) : files.length > 0 ? (
        <Stack gap="2">
          <FolderSectionLabel>{t('physio.library_page.documents')}</FolderSectionLabel>
          <DocumentList documents={files} onOpen={onOpen} opening={opening} />
        </Stack>
      ) : folders.length === 0 ? (
        <EmptyState appearance="physio" size="compact" icon={FolderOpenIcon} title={t('physio.library_page.empty_category_title')} description={t('physio.library_page.empty_category_description')} />
      ) : null}
    </Stack>
  );
}

function SearchResults({ query, documents, onOpen, opening }: { query: string; documents: DocumentsQuery; onOpen: OpenDocument; opening: boolean }) {
  const rows = documents.data ?? [];

  return (
    <Stack>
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
    </Stack>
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
