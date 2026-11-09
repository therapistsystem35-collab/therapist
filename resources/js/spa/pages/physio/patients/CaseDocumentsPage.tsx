import { ErrorState } from '@/components/common/ErrorState';
import { Text } from '@/components/common/Text';
import { Select } from '@/components/common/Select';
import { FileField } from '@/components/common/FileField';
import { Field } from '@/components/common/Field';
import { Button } from '@/components/common/Button';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { RowActions } from '@/components/common/RowActions';
import { isNotFound } from '@/lib/api/errors';
import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { useSearchParams } from 'react-router-dom';
import { DownloadIcon, Icon, PaperclipIcon, Trash2Icon, UploadIcon } from '@/components/common/icons';
import { Alert } from '@/components/common/Alert';
import { Card } from '@/components/common/Card';
import { Cluster, Grid, Stack } from '@/components/common/layout/layout';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { useCaseDocumentUrl, useCaseDocuments, useDeleteCaseDocument, useUploadCaseDocument, type CaseDocument } from '../../../lib/api/physio/cases';
import { usePageMeta } from '../../../lib/shell/pageMeta';
import { PatientRecordNav } from './PatientRecordNav';
import { t } from '@/lib/i18n/t';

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

export function CaseDocumentsPage(): ReactNode {
  const [params] = useSearchParams();
  const patientId = params.get('patient_id') ?? '';
  const caseId = params.get('case_id') ?? '';
  const query = useCaseDocuments(patientId, caseId);
  const [uploadOpen, setUploadOpen] = useState(false);
  const [category, setCategory] = useState('');
  const [file, setFile] = useState<File | null>(null);
  const [deleting, setDeleting] = useState<CaseDocument | null>(null);
  const [openedUpload, setOpenedUpload] = useState(false);

  usePageMeta({
    title: query.data?.title ? t('physio.patients_case_documents_page.title_documents', { title: query.data.title }) : t('physio.patients_case_documents_page.documents'),
    breadcrumbs: [
      { url: '/physio-dashboard/patients', label: t('physio.patients_case_documents_page.patients') },
      { url: patientId === '' ? null : `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}`, label: query.data?.patient_name || t('physio.patients_case_documents_page.patient') },
      { url: patientId === '' || caseId === '' ? null : `/physio-dashboard/patients/case?patient_id=${encodeURIComponent(patientId)}&case_id=${encodeURIComponent(caseId)}`, label: query.data?.title || t('physio.patients_case_documents_page.case') },
      { url: null, label: t('physio.patients_case_documents_page.documents') },
    ],
  });

  if (query.data && !openedUpload && params.get('action') === 'upload' && !query.data.closed) {
    setOpenedUpload(true);
    setUploadOpen(true);
  }

  useEffect(() => {
    if (!openedUpload) return;
    const url = new URL(window.location.href);
    url.searchParams.delete('action');
    window.history.replaceState({}, '', `${url.pathname}${url.search}`);
  }, [openedUpload]);

  const upload = useUploadCaseDocument(patientId, caseId);
  const remove = useDeleteCaseDocument(patientId, caseId);
  const download = useCaseDocumentUrl(patientId, caseId);

  const openUpload = (): void => {
    upload.reset();
    setUploadOpen(true);
  };

  const closeUpload = (): void => {
    upload.reset();
    setUploadOpen(false);
  };

  const submitUpload = (event: FormEvent): void => {
    event.preventDefault();
    upload.mutate({ file, category }, {
      onSuccess: () => {
        setUploadOpen(false);
        setFile(null);
        setCategory('');
      },
    });
  };

  if (patientId === '' || caseId === '') {
    return <Page><EmptyState title={t('physio.patients_case_documents_page.documents')} description={t('physio.patients_case_documents_page.open_documents_from_a_case')} icon={PaperclipIcon} /></Page>;
  }

  const caseUrl = `/physio-dashboard/patients/case?patient_id=${encodeURIComponent(patientId)}&case_id=${encodeURIComponent(caseId)}`;
  const documentsUrl = `/physio-dashboard/patients/case-documents?patient_id=${encodeURIComponent(patientId)}&case_id=${encodeURIComponent(caseId)}`;

  if (!query.data) {
    return (
      <Page>
        <Stack gap="6">
          <PatientRecordNav patientId={patientId} current="files" caseUrl={caseUrl} documentsUrl={documentsUrl} />
          <PageHeader title={t('physio.patients_case_documents_page.documents')} />
          {query.isPending ? (
            <PageSkeleton variant="list" />
          ) : isNotFound(query.error) ? (
            <EmptyState title={t('physio.patients_case_documents_page.case_not_found')} description={t('physio.patients_case_documents_page.case_not_found_hint')} icon={PaperclipIcon} />
          ) : (
            <ErrorState onRetry={() => void query.refetch()} retrying={query.isFetching} />
          )}
        </Stack>
      </Page>
    );
  }

  const data = query.data;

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
          {document.category_preview ?? '—'}
        </Text>
      ),
    },
    { key: 'file_type', header: t('physio.patients_case_documents_page.type'), hideBelow: 'lg' },
    { key: 'size', header: t('physio.patients_case_documents_page.size'), hideBelow: 'xl' },
    { key: 'date', header: t('physio.patients_case_documents_page.date'), hideBelow: 'lg' },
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
    <Page>
      <Stack gap="6">
        <PatientRecordNav patientId={patientId} current="files" caseUrl={caseUrl} documentsUrl={documentsUrl} />

        <PageHeader
          title={t('physio.patients_case_documents_page.documents')}
          subtitle={t('physio.patients_case_documents_page.files_attached_to_value', { value: data.title || t('physio.patients_case_documents_page.this_case') })}
          actions={
            !data.closed && !uploadOpen ? (
              <Button variant="secondary" type="button" onClick={openUpload} icon={<Icon icon={UploadIcon} />}>{t('physio.patients_case_documents_page.upload_doc')}</Button>
            ) : undefined
          }
        />

        {data.closed ? (
          <Alert tone="warning" title={t('physio.patients_case_documents_page.case_closed')}>{t('physio.patients_case_documents_page.data_is_read_only_use_reopen_case_to_make')}</Alert>
        ) : null}

        {uploadOpen ? (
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
      </Stack>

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
    </Page>
  );
}
