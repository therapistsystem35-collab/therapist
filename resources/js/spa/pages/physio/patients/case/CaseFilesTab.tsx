import { Alert } from '@/components/common/Alert';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Field } from '@/components/common/Field';
import { FileField } from '@/components/common/FileField';
import { DownloadIcon, Icon, PaperclipIcon, Trash2Icon, UploadIcon } from '@/components/common/icons';
import { Cluster, Grid, Stack } from '@/components/common/layout/layout';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { RowActions } from '@/components/common/RowActions';
import { Select } from '@/components/common/Select';
import { Text } from '@/components/common/Text';
import { isNotFound } from '@/lib/api/errors';
import { t } from '@/lib/i18n/t';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { formatServerDay } from '@/lib/dates/format';
import { useState, type FormEvent } from 'react';
import { useCaseDocumentUrl, useCaseDocuments, useDeleteCaseDocument, useUploadCaseDocument, type CaseDocument } from '../../../../lib/api/physio/cases';

/** The value is what the server stores; only the label is translated. */
const CATEGORIES: Array<[string, string]> = [
  ['X-ray', 'category_x_ray'],
  ['MRI / CT scan', 'category_mri_ct'],
  ['Lab result', 'category_lab_result'],
  ['Referral letter', 'category_referral_letter'],
  ['Insurance document', 'category_insurance_document'],
  ['Consent form', 'category_consent_form'],
  ['Progress report', 'category_progress_report'],
  ['Other', 'category_other'],
];

/**
 * Case files list + upload, used as the Files tab on the case detail page.
 * Upload form open state is owned by the parent (`?action=upload` deep link).
 */
export function CaseFilesTab({
  patientId,
  caseId,
  uploadOpen = false,
  onUploadOpenChange,
}: {
  patientId: string;
  caseId: string;
  uploadOpen?: boolean;
  onUploadOpenChange?: (open: boolean) => void;
}) {
  const query = useCaseDocuments(patientId, caseId);
  const { locale } = useLocale();
  const [category, setCategory] = useState('');
  const [file, setFile] = useState<File | null>(null);
  const [deleting, setDeleting] = useState<CaseDocument | null>(null);

  const upload = useUploadCaseDocument(patientId, caseId);
  const remove = useDeleteCaseDocument(patientId, caseId);
  const download = useCaseDocumentUrl(patientId, caseId);

  const openUpload = (): void => {
    upload.reset();
    onUploadOpenChange?.(true);
  };

  const closeUpload = (): void => {
    upload.reset();
    onUploadOpenChange?.(false);
  };

  const submitUpload = (event: FormEvent): void => {
    event.preventDefault();
    upload.mutate({ file, category }, {
      onSuccess: () => {
        onUploadOpenChange?.(false);
        setFile(null);
        setCategory('');
      },
    });
  };

  if (!query.data) {
    if (query.isPending) {
      return <PageSkeleton variant="list" />;
    }
    if (isNotFound(query.error)) {
      return <EmptyState title={t('physio.patients_case_documents_page.case_not_found')} description={t('physio.patients_case_documents_page.case_not_found_hint')} icon={PaperclipIcon} size="compact" />;
    }
    return <ErrorState onRetry={() => void query.refetch()} retrying={query.isFetching} />;
  }

  const data = query.data;
  const showUpload = uploadOpen && !data.closed;
  /** A category picked from CATEGORIES is stored in English; it shows in the app locale (a typed one stays as is). */
  const categoryKey = (value: string | null): string | undefined => CATEGORIES.find(([stored]) => stored === value)?.[1];
  const columns: DataTableColumn<CaseDocument>[] = [
    {
      key: 'file',
      header: t('physio.patients_case_documents_page.file'),
      render: (document) => (
        <Text as="span" weight="medium" title={document.file_name_truncated ? document.file_name : undefined}>
          {document.file_name_preview}
        </Text>
      ),
    },
    {
      key: 'category',
      header: t('physio.patients_case_documents_page.category'),
      hideBelow: 'lg',
      render: (document) => (
        <Text as="span" title={document.category_truncated ? document.category ?? undefined : undefined}>
          {categoryKey(document.category) ? t(`physio.patients_case_documents_page.${categoryKey(document.category)}`) : (document.category_preview ?? '—')}
        </Text>
      ),
    },
    { key: 'file_type', header: t('physio.patients_case_documents_page.type'), hideBelow: 'lg' },
    { key: 'size', header: t('physio.patients_case_documents_page.size'), hideBelow: 'xl' },
    { key: 'date', header: t('physio.patients_case_documents_page.date'), hideBelow: 'lg', render: (document) => formatServerDay(document.date, locale) },
    {
      key: 'actions',
      header: <span className="sr-only">{t('physio.patients_case_documents_page.actions')}</span>,
      align: 'end',
      render: (document) => (
        <RowActions
          label={document.file_name}
          primary={{
            label: t('physio.patients_case_documents_page.download'),
            icon: <Icon icon={DownloadIcon} />,
            onSelect: () => download.mutate(document.id, { onSuccess: (url) => window.location.assign(url) }),
          }}
          items={data.closed ? [] : [{ label: t('physio.patients_case_documents_page.delete'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', onSelect: () => setDeleting(document) }]}
        />
      ),
    },
  ];

  return (
    <Stack gap="4">
      {data.closed ? (
        <Alert tone="warning" title={t('physio.patients_case_documents_page.case_closed')}>{t('physio.patients_case_documents_page.data_is_read_only_use_reopen_case_to_make')}</Alert>
      ) : null}

      {!data.closed && !showUpload ? (
        <Toolbar
          actions={(
            <Button variant="primary" type="button" onClick={openUpload} icon={<Icon icon={UploadIcon} />}>{t('physio.patients_case_documents_page.upload_doc')}</Button>
          )}
        />
      ) : null}

      {showUpload ? (
        <Card title={t('physio.patients_case_documents_page.upload_document')}>
          <form className="flex flex-col gap-4" onSubmit={submitUpload}>
            <Grid>
              <Field id="case-upload-file" label={t('physio.patients_case_documents_page.file')} required hint={t('physio.patients_case_documents_page.pdf_jpg_png_max_20_mb')} error={upload.fieldErrors.caseUploadFile}>
                <FileField id="case-upload-file" accept=".pdf,.jpg,.jpeg,.png,.webp" onChange={(files) => setFile(files[0] ?? null)} />
              </Field>
              <Field id="case-upload-category" label={t('physio.patients_case_documents_page.category')} error={upload.fieldErrors.caseUploadCategory}>
                <Select id="case-upload-category" value={category} onChange={(event) => setCategory(event.target.value)}>
                  <option value="">{t('physio.patients_case_documents_page.select')}</option>
                  {CATEGORIES.map(([value, key]) => <option key={value} value={value}>{t(`physio.patients_case_documents_page.${key}`)}</option>)}
                </Select>
              </Field>
            </Grid>
            <Cluster>
              <Button variant="ghost" type="button" disabled={upload.isPending} onClick={closeUpload}>{t('physio.patients_case_documents_page.cancel')}</Button>
              <Button variant="primary" type="submit" disabled={upload.isPending} busy={upload.isPending} busyLabel={t('physio.patients_case_documents_page.uploading')}>{t('physio.patients_case_documents_page.upload')}</Button>
            </Cluster>
          </form>
        </Card>
      ) : null}

      <DataTable
        columns={columns}
        rows={data.documents}
        rowKey={(row) => row.id}
        empty={<EmptyState title={t('physio.patients_case_documents_page.no_documents_yet')} description={t('physio.patients_case_documents_page.upload_x_rays_referrals_or_other_case_files')} icon={PaperclipIcon} size="compact" />}
      />

      <ConfirmModal
        title={t('physio.patients_case_documents_page.delete_document')}
        dialogId="case-document-delete-confirm"
        open={deleting !== null}
        locked={remove.isPending}
        onClose={() => setDeleting(null)}
        onConfirm={() => { if (deleting) remove.mutate(deleting.id, { onSuccess: () => setDeleting(null) }); }}
        confirmLabel={t('physio.patients_case_documents_page.delete')}
        busy={remove.isPending}
        busyLabel={t('physio.patients_case_documents_page.deleting')}
        variant="danger"
      >
        <p>{t('physio.patients_case_documents_page.delete_document_body', { name: deleting?.file_name ?? '' })}</p>
      </ConfirmModal>
    </Stack>
  );
}
