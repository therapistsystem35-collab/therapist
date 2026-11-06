import { ErrorState } from '@/components/common/ErrorState';
import { Text } from '@/components/common/Text';
import { Select } from '@/components/common/Select';
import { Input } from '@/components/common/Input';
import { Field } from '@/components/common/Field';
import { Button } from '@/components/common/Button';
import { useEffect, useState, type ReactNode } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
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
import { api } from '../../../lib/api/client';
import { queryKeys } from '../../../lib/api/queryKeys';
import { usePageMeta } from '../../../lib/shell/pageMeta';
import { PatientRecordNav } from './PatientRecordNav';
import { t } from '@/lib/i18n/t';

type CaseDocument = {
  id: string;
  file_name: string;
  file_name_preview: string;
  file_name_truncated: boolean;
  category: string | null;
  category_preview: string | null;
  category_truncated: boolean;
  file_type: string;
  size: string;
  date: string;
};

type CaseDocumentsPayload = {
  title: string;
  closed: boolean;
  documents: CaseDocument[];
};

const CATEGORIES = [
  'X-ray',
  'MRI / CT scan',
  'Lab result',
  'Referral letter',
  'Insurance document',
  'Consent form',
  'Progress report',
  'Other',
];

function firstError(error: unknown): string {
  const body = (error as { response?: { data?: { message?: string; errors?: Record<string, string[]> } } }).response?.data;
  const first = body?.errors ? Object.values(body.errors)[0]?.[0] : undefined;
  return first ?? body?.message ?? 'Could not save.';
}

export function CaseDocumentsPage(): ReactNode {
  const [params] = useSearchParams();
  const patientId = params.get('patient_id') ?? '';
  const caseId = params.get('case_id') ?? '';
  const queryClient = useQueryClient();
  const base = `/physio/patients/${encodeURIComponent(patientId)}/cases/${encodeURIComponent(caseId)}/documents`;
  const query = useQuery({
    queryKey: queryKeys.physio.caseDocuments(patientId, caseId),
    enabled: patientId !== '' && caseId !== '',
    queryFn: async () => (await api.get<CaseDocumentsPayload>(base)).data,
  });
  const [uploadOpen, setUploadOpen] = useState(false);
  const [category, setCategory] = useState('');
  const [file, setFile] = useState<File | null>(null);
  const [deleting, setDeleting] = useState<CaseDocument | null>(null);
  const [error, setError] = useState('');
  const [openedUpload, setOpenedUpload] = useState(false);

  usePageMeta({
    title: query.data?.title ? t('physio.patients_case_documents_page.title_documents', { title: query.data.title }) : t('physio.patients_case_documents_page.documents'),
    breadcrumbs: [
      { url: '/physio-dashboard/patients', label: t('physio.patients_case_documents_page.patients') },
      { url: patientId === '' ? null : `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}`, label: t('physio.patients_case_documents_page.patient') },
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

  const refresh = async (payload: CaseDocumentsPayload): Promise<void> => {
    queryClient.setQueryData(queryKeys.physio.caseDocuments(patientId, caseId), payload);
  };

  const upload = useMutation({
    mutationFn: async () => {
      const body = new FormData();
      if (file) body.append('caseUploadFile', file);
      body.append('caseUploadCategory', category);
      return (await api.post<CaseDocumentsPayload>(base, body)).data;
    },
    onSuccess: async (payload) => {
      setUploadOpen(false);
      setFile(null);
      setCategory('');
      setError('');
      await refresh(payload);
    },
    onError: (reason: unknown) => setError(firstError(reason)),
  });

  const remove = useMutation({
    mutationFn: async (id: string) => (await api.delete<CaseDocumentsPayload>(`${base}/${encodeURIComponent(id)}`)).data,
    onSuccess: async (payload) => {
      setDeleting(null);
      setError('');
      await refresh(payload);
    },
    onError: (reason: unknown) => setError(firstError(reason)),
  });

  const download = useMutation({
    mutationFn: async (id: string) => (await api.get<{ url: string }>(`${base}/${encodeURIComponent(id)}/url`)).data,
    onSuccess: (payload) => {
      window.location.assign(payload.url);
    },
    onError: (reason: unknown) => setError(firstError(reason)),
  });

  if (patientId === '' || caseId === '') {
    return <Page><EmptyState title={t('physio.patients_case_documents_page.documents')} description={t('physio.patients_case_documents_page.open_documents_from_a_case')} icon={PaperclipIcon} /></Page>;
  }

  if (query.isError && query.data === undefined) {
    return <Page><ErrorState onRetry={() => void query.refetch()} retrying={query.isFetching} /></Page>;
  }

  if (query.isPending || !query.data) {
    return <Page><Text tone="muted">{t('physio.patients_case_documents_page.loading_documents')}</Text></Page>;
  }

  const data = query.data;
  const caseUrl = `/physio-dashboard/patients/case?patient_id=${encodeURIComponent(patientId)}&case_id=${encodeURIComponent(caseId)}`;
  const documentsUrl = `/physio-dashboard/patients/case-documents?patient_id=${encodeURIComponent(patientId)}&case_id=${encodeURIComponent(caseId)}`;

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
        <span title={document.category_truncated ? document.category ?? undefined : undefined}>
          {document.category_preview ?? '—'}
        </span>
      ),
    },
    { key: 'file_type', header: t('physio.patients_case_documents_page.type'), hideBelow: 'lg' },
    { key: 'size', header: t('physio.patients_case_documents_page.size'), hideBelow: 'xl' },
    { key: 'date', header: t('physio.patients_case_documents_page.date'), hideBelow: 'lg' },
    {
      key: 'actions',
      header: '',
      align: 'end',
      render: (document) => (
        <Cluster>
          <Button
            variant="secondary"
            size="sm"
            iconOnly
            type="button"
            aria-label={t('physio.patients_case_documents_page.download_file_name', { file_name: document.file_name })}
            title={t('physio.patients_case_documents_page.download')}
            onClick={() => download.mutate(document.id)}
            icon={<Icon icon={DownloadIcon} />}
          >{t('physio.patients_case_documents_page.download')}</Button>
          {!data.closed ? (
            <Button
              variant="danger"
              size="sm"
              iconOnly
              type="button"
              aria-label={t('physio.patients_case_documents_page.delete_file_name', { file_name: document.file_name })}
              title={t('physio.patients_case_documents_page.delete')}
              onClick={() => setDeleting(document)}
              icon={<Icon icon={Trash2Icon} />}
            >{t('physio.patients_case_documents_page.delete')}</Button>
          ) : null}
        </Cluster>
      ),
    },
  ];

  return (
    <Page>
      <Stack gap="6">
        <PatientRecordNav patientId={patientId} current="files" caseUrl={caseUrl} documentsUrl={documentsUrl} />

        <PageHeader
          title={t('physio.patients_case_documents_page.documents')}
          subtitle={t('physio.patients_case_documents_page.files_attached_to_value', { value: data.title || 'this case' })}
          actions={
            !data.closed && !uploadOpen ? (
              <Button variant="secondary" type="button" onClick={() => { setError(''); setUploadOpen(true); }} icon={<Icon icon={UploadIcon} />}>{t('physio.patients_case_documents_page.upload_doc')}</Button>
            ) : undefined
          }
        />

        {data.closed ? (
          <Alert tone="warning" title={t('physio.patients_case_documents_page.case_closed')}>{t('physio.patients_case_documents_page.data_is_read_only_use_reopen_case_to_make')}</Alert>
        ) : null}

        {error !== '' ? <Alert tone="danger">{error}</Alert> : null}

        {uploadOpen ? (
          <Card title={t('physio.patients_case_documents_page.upload_document')}>
            <Stack gap="4">
              <Grid>
                <Field id="case-upload-file" label={t('physio.patients_case_documents_page.file')} required hint={t('physio.patients_case_documents_page.pdf_jpg_png_max_20_mb')}>
                  <Input
                    id="case-upload-file"
                    type="file"
                    accept=".pdf,.jpg,.jpeg,.png,.webp"
                    onChange={(event) => setFile(event.target.files?.[0] ?? null)}
                  />
                </Field>
                <Field id="case-upload-category" label={t('physio.patients_case_documents_page.category')}>
                  <Select id="case-upload-category" value={category} onChange={(event) => setCategory(event.target.value)}>
                    <option value="">{t('physio.patients_case_documents_page.select')}</option>
                    {CATEGORIES.map((item) => <option key={item} value={item}>{item}</option>)}
                  </Select>
                </Field>
              </Grid>
              <Cluster>
                <Button variant="ghost" type="button" onClick={() => { setUploadOpen(false); setError(''); }}>{t('physio.patients_case_documents_page.cancel')}</Button>
                <Button variant="primary" type="button" disabled={upload.isPending} onClick={() => upload.mutate()} busy={upload.isPending} busyLabel={t('physio.patients_case_documents_page.uploading')}>{t('physio.patients_case_documents_page.upload')}</Button>
              </Cluster>
            </Stack>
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
        onConfirm={() => { if (deleting) remove.mutate(deleting.id); }}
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
