import { caseAction, caseIconAction } from '@/components/common/casepage/CaseControls';
import { useState } from 'react';
import type { UseQueryResult } from '@tanstack/react-query';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { RecordTable, RecordTableActions, RecordTableCell, RecordTableFolded, RecordTableFoldedLine, RecordTableRow, RecordTag } from '@/components/common/RecordTable';
import { CaseCardTitle, CaseEmptyLine, CaseFileName } from '@/components/common/casepage/CaseRead';
import { DownloadIcon, EyeIcon, FolderOpenIcon, Icon, Trash2Icon, UploadIcon } from '@/components/common/icons';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import { useCaseDocumentUrl, useDeleteCaseDocument, type CaseDocument, type CaseDocuments } from '../../../../lib/api/physio/cases';
import { DOCUMENT_CATEGORIES } from './caseForms';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);
const docText = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_documents_page.${key}`, replace);

/* A narrow tab (an open sidebar, a tablet) moves Type (under 48rem) and Size (under 64rem) under the file name. */
const FOLD_TYPE = '@3xl';
const FOLD_SIZE = '@5xl';

/** The upload form stores the English category value; a known one is shown in the reading language. */
function categoryLabel(category: string): string {
  const known = DOCUMENT_CATEGORIES.find(([value]) => value === category);

  return known ? docText(known[1]) : category;
}

/**
 * Files: one card with the case's documents (name with its type mark, category, type, size, upload date), each
 * viewable in a new tab (an inline short-lived link: the browser's PDF viewer or the image), downloadable through a
 * short-lived link and deletable (after a danger confirm) while the case is open, and Upload
 * document on the end side of its first row; with no files, the empty state centred in the card, with the upload.
 * No heading: the tab names it. The list
 * is the page's `useCaseDocuments` query; upload and delete answer with the new list, which replaces the cache.
 */
export function CaseFilesTab({
  patientId,
  caseId,
  closed,
  documents,
  onUpload,
}: {
  patientId: string;
  caseId: string;
  closed: boolean;
  documents: UseQueryResult<CaseDocuments>;
  onUpload: () => void;
}) {
  const { locale } = useLocale();
  const fileUrl = useCaseDocumentUrl(patientId, caseId);
  const viewUrl = useCaseDocumentUrl(patientId, caseId, { inline: true });
  const remove = useDeleteCaseDocument(patientId, caseId);
  const [deleting, setDeleting] = useState<CaseDocument | null>(null);
  const uploadButton = (variant: 'primary' | 'tinted') => closed ? null : (
    <Button writes variant={variant} size="record" faceClassName={caseAction} type="button" icon={<Icon icon={UploadIcon} />} onClick={onUpload}>{text('upload_document')}</Button>
  );
  const list = documents.data?.documents ?? [];

  const download = (doc: CaseDocument) => {
    fileUrl.mutate(doc.id, { onSuccess: (url) => window.open(url, '_blank', 'noopener') });
  };

  /*
   * The link is fetched after the click, and a popup blocker refuses a tab opened later; so the tab opens blank on
   * the click (cut from this page, as noopener would) and is sent to the link once it arrives, or closed on a failure.
   * A blocked blank tab falls back to opening the link itself.
   */
  const view = (doc: CaseDocument) => {
    const tab = window.open('', '_blank');
    if (tab) tab.opener = null;
    viewUrl.mutate(doc.id, {
      onSuccess: (url) => {
        if (tab && !tab.closed) tab.location.href = url;
        else window.open(url, '_blank', 'noopener');
      },
      onError: () => tab?.close(),
    });
  };

  let body;
  if (documents.isPending) {
    body = <CaseEmptyLine>{docText('loading_documents')}</CaseEmptyLine>;
  } else if (documents.isError) {
    body = <ErrorState size="compact" onRetry={() => void documents.refetch()} retrying={documents.isFetching} />;
  } else if (list.length === 0) {
    body = <EmptyState appearance="physio" size="compact" icon={FolderOpenIcon} title={t('kit.no_files')} action={uploadButton('primary') ?? undefined} />;
  } else {
    body = (
      <RecordTable
        label={text('files')}
        columns={[
          { key: 'file', header: docText('file') },
          { key: 'category', header: docText('category') },
          { key: 'type', header: docText('type'), width: 'short', hideBelow: FOLD_TYPE },
          { key: 'size', header: docText('size'), width: 'short', hideBelow: FOLD_SIZE },
          { key: 'date', header: docText('date'), width: 'date' },
          { key: 'actions', header: '', width: closed ? 'icon-actions' : 'icon-actions-3' },
        ]}
      >
        {list.map((doc) => (
          <RecordTableRow key={doc.id}>
            <RecordTableCell label={docText('file')}>
              <CaseFileName name={doc.file_name} />
              {doc.file_type || doc.size ? (
                <RecordTableFoldedLine>
                  {doc.file_type ? <RecordTableFolded below={FOLD_TYPE} label={docText('type')}>{doc.file_type}</RecordTableFolded> : null}
                  {doc.size ? <RecordTableFolded below={FOLD_SIZE} label={docText('size')}>{doc.size}</RecordTableFolded> : null}
                </RecordTableFoldedLine>
              ) : null}
            </RecordTableCell>
            <RecordTableCell label={docText('category')} tone={doc.category ? 'default' : 'faint'}>
              {doc.category ? <RecordTag title={categoryLabel(doc.category)}>{categoryLabel(doc.category)}</RecordTag> : '—'}
            </RecordTableCell>
            <RecordTableCell label={docText('type')} hideBelow={FOLD_TYPE}>{doc.file_type}</RecordTableCell>
            <RecordTableCell label={docText('size')} hideBelow={FOLD_SIZE}>{doc.size}</RecordTableCell>
            <RecordTableCell label={docText('date')} tone={doc.date ? 'default' : 'faint'}>{doc.date ? formatServerDay(doc.date, locale) : '—'}</RecordTableCell>
            <RecordTableCell label="">
              <RecordTableActions spacing="comfortable">
                <Button
                  variant="outlined"
                  size="record" faceClassName={caseIconAction}
                  iconOnly
                  aria-label={docText('view_file_name', { file_name: doc.file_name })}
                  icon={<Icon icon={EyeIcon} />}
                  busy={viewUrl.isPending && viewUrl.variables === doc.id}
                  busyLabel={docText('view')}
                  onClick={() => view(doc)}
                >
                  {docText('view')}
                </Button>
                <Button
                  variant="outlined"
                  size="record" faceClassName={caseIconAction}
                  iconOnly
                  aria-label={docText('download_file_name', { file_name: doc.file_name })}
                  icon={<Icon icon={DownloadIcon} />}
                  busy={fileUrl.isPending && fileUrl.variables === doc.id}
                  busyLabel={docText('download')}
                  onClick={() => download(doc)}
                >
                  {docText('download')}
                </Button>
                {closed ? null : (
                  <Button writes
                    variant="outlined"
                    size="record" faceClassName={caseIconAction}
                    iconOnly
                    aria-label={docText('delete_file_name', { file_name: doc.file_name })}
                    icon={<Icon icon={Trash2Icon} />}
                    onClick={() => setDeleting(doc)}
                  >
                    {docText('delete')}
                  </Button>
                )}
              </RecordTableActions>
            </RecordTableCell>
          </RecordTableRow>
        ))}
      </RecordTable>
    );
  }

  return (
    <>
      <Card spacing="relaxed" divided={false} header={list.length ? <CaseCardTitle icon={FolderOpenIcon}>{text('files')}</CaseCardTitle> : undefined} headerActions={list.length > 0 ? (uploadButton('tinted') ?? undefined) : undefined}>
        <div className="[&_th]:text-foreground! lg:[&_td]:align-middle">{body}</div>
      </Card>

      <ConfirmModal writes
        title={docText('delete_document')}
        dialogId="case-document-delete"
        open={deleting !== null}
        locked={remove.isPending}
        onClose={() => setDeleting(null)}
        onConfirm={() => {
          if (deleting === null) return;
          remove.mutate(deleting.id, { onSuccess: () => setDeleting(null) });
        }}
        confirmLabel={docText('delete')}
        busy={remove.isPending}
        busyLabel={docText('deleting')}
        variant="danger"
        body={docText('delete_document_body', { name: deleting?.file_name ?? '' })}
      />
    </>
  );
}
