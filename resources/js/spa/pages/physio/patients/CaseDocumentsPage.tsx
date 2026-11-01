import { Select } from '../../../components/form/Select';
import { Input } from '../../../components/form/Input';
import { Button } from '../../../components/ui/Button';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useSearchParams } from 'react-router-dom';
import { ArrowDownTrayIcon, ArrowUpTrayIcon, LockClosedIcon, PaperClipIcon, TrashIcon } from '@heroicons/react/24/outline';
import { EmptyState } from '../../../components/ui/EmptyState';
import { api } from '../../../lib/api/client';
import { queryKeys } from '../../../lib/api/queryKeys';
import { Page } from '../../../components/ui/Page';
import { PageHeader } from '../../../components/ui/PageHeader';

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
  const [deletingId, setDeletingId] = useState<string | null>(null);
  const [error, setError] = useState('');
  const openedUpload = useRef(false);

  useEffect(() => {
    if (!query.data || openedUpload.current) return;
    if (params.get('action') === 'upload' && !query.data.closed) {
      openedUpload.current = true;
      setUploadOpen(true);
      const url = new URL(window.location.href);
      url.searchParams.delete('action');
      window.history.replaceState({}, '', `${url.pathname}${url.search}`);
    }
  }, [params, query.data]);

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
      setDeletingId(null);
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
    return <h1 className="pcd-page-title">Documents</h1>;
  }

  if (query.isPending || !query.data) {
    return <h1 className="pcd-page-title">Documents</h1>;
  }

  const data = query.data;

  return (
    <Page>
      <PageHeader title="Documents" />

    <div className="case-detail-page">
      {data.closed ? (
        <div className="pcd-callout pcd-callout--warning" role="status">
          <LockClosedIcon className="pcd-callout__icon pcd-icon pcd-icon--md" aria-hidden="true" />
          <p>
            This case is closed. Data is read-only. Use <strong>Reopen Case</strong> to make changes.
          </p>
        </div>
      ) : null}

      <header className="pcd-page-header">
        <div>
          <h1 className="pcd-page-title text-xl! md:text-2xl!">Documents</h1>
          <p className="pcd-section__sub mt-1">Files attached to {data.title || 'this case'}</p>
        </div>
        {!data.closed && !uploadOpen ? (
          <div className="pcd-header-actions">
            <Button variant="secondary" type="button" onClick={() => { setError(''); setUploadOpen(true); }}>
              <ArrowUpTrayIcon className="pcd-icon pcd-icon--sm" aria-hidden="true" />
              <span className="pcd-btn__label">Upload doc</span>
            </Button>
          </div>
        ) : null}
      </header>

      {error !== '' ? <p className="pcd-field-error">{error}</p> : null}

      <div className="pcd-card pcd-card--table pcd-documents-card" aria-labelledby="pcd-documents-heading">
        <div className="pcd-section__body-pad">
          {uploadOpen ? (
            <div className="pcd-documents-upload">
              <div className="pcd-documents-upload__grid">
                <div>
                  <label className="pcd-label" htmlFor="case-upload-file">
                    File <span className="pcd-req">*</span>
                  </label>
                  <Input
                    id="case-upload-file"
                    type="file"
                    accept=".pdf,.jpg,.jpeg,.png,.webp"

                    onChange={(event) => setFile(event.target.files?.[0] ?? null)}
                  />
                  <p className="pcd-field-hint">PDF, JPG, PNG — max 20MB</p>
                </div>
                <div>
                  <label className="pcd-label" htmlFor="case-upload-category">Category</label>
                  <Select id="case-upload-category" value={category} onChange={(event) => setCategory(event.target.value)}>
                    <option value="">— Select —</option>
                    {CATEGORIES.map((item) => <option key={item} value={item}>{item}</option>)}
                  </Select>
                </div>
              </div>
              <div className="pcd-documents-upload__actions">
                <Button variant="ghost" type="button" onClick={() => { setUploadOpen(false); setError(''); }}>Cancel</Button>
                <Button variant="primary" type="button" disabled={upload.isPending} onClick={() => upload.mutate()} busy={upload.isPending} busyLabel="Uploading…">Upload</Button>
              </div>
            </div>
          ) : null}

          {data.documents.length === 0 && !uploadOpen ? (
            <EmptyState title="No documents yet" description="Upload X-rays, referrals, or other case files." icon={PaperClipIcon} />
          ) : null}

          {data.documents.length > 0 ? (
            <>
              <table className="pcd-table pcd-table--docs hidden md:table">
                <thead>
                  <tr>
                    <th className="pcd-table__th pcd-table__th--file">File</th>
                    <th className="pcd-table__th pcd-table__th--category">Category</th>
                    <th className="pcd-table__th pcd-table__th--type">Type</th>
                    <th className="pcd-table__th pcd-table__th--size">Size</th>
                    <th className="pcd-table__th pcd-table__th--date">Date</th>
                    <th className="pcd-table__th pcd-table__th--action">Actions</th>
                  </tr>
                </thead>
                <tbody>
                  {data.documents.map((document) => (
                    deletingId === document.id ? (
                      <tr key={document.id} className="pcd-table__row pcd-table__row--danger">
                        <td colSpan={5} className="pcd-table__td">
                          <p className="pcd-docs-delete-prompt">Delete <strong>{document.file_name}</strong>?</p>
                        </td>
                        <td className="pcd-table__td pcd-table__td--right">
                          <div className="pcd-row-actions">
                            <Button variant="danger" type="button" disabled={remove.isPending} onClick={() => remove.mutate(document.id)} busy={remove.isPending} busyLabel="Deleting…">Delete</Button>
                            <Button variant="ghost" type="button" onClick={() => setDeletingId(null)}>Cancel</Button>
                          </div>
                        </td>
                      </tr>
                    ) : (
                      <tr key={document.id} className="pcd-table__row">
                        <td className="pcd-table__td pcd-table__td--truncate">
                          <span className="pcd-table__truncate pcd-table__truncate--file" title={document.file_name_truncated ? document.file_name : undefined}>
                            {document.file_name_preview}
                          </span>
                        </td>
                        <td className="pcd-table__td pcd-table__td--truncate">
                          <span className="pcd-table__truncate" title={document.category_truncated ? document.category ?? undefined : undefined}>
                            {document.category_preview ?? '—'}
                          </span>
                        </td>
                        <td className="pcd-table__td pcd-table__td--type">{document.file_type}</td>
                        <td className="pcd-table__td pcd-table__td--size">{document.size}</td>
                        <td className="pcd-table__td pcd-table__td--nowrap">{document.date}</td>
                        <td className="pcd-table__td pcd-table__td--right">
                          <div className="pcd-row-actions">
                            <Button variant="secondary" type="button" aria-label={`Download ${document.file_name}`} title="Download" onClick={() => download.mutate(document.id)}>
                              <ArrowDownTrayIcon className="pcd-icon" aria-hidden="true" />
                            </Button>
                            {!data.closed ? (
                              <Button variant="danger" type="button" aria-label={`Delete ${document.file_name}`} title="Delete" onClick={() => setDeletingId(document.id)}>
                                <TrashIcon className="pcd-icon" aria-hidden="true" />
                              </Button>
                            ) : null}
                          </div>
                        </td>
                      </tr>
                    )
                  ))}
                </tbody>
              </table>

              <div className="block md:hidden pcd-documents-mobile">
                {data.documents.map((document) => (
                  deletingId === document.id ? (
                    <div key={document.id} className="pcd-documents-mobile__item pcd-documents-mobile__item--danger">
                      <p className="pcd-docs-delete-prompt">Delete <strong>{document.file_name}</strong>?</p>
                      <div className="pcd-row-actions pcd-row-actions--stretch">
                        <Button variant="danger" type="button" disabled={remove.isPending} onClick={() => remove.mutate(document.id)} busy={remove.isPending} busyLabel="Deleting…">Delete</Button>
                        <Button variant="ghost" type="button" onClick={() => setDeletingId(null)}>Cancel</Button>
                      </div>
                    </div>
                  ) : (
                    <div key={document.id} className="pcd-documents-mobile__item">
                      <div className="pcd-documents-mobile__main">
                        <PaperClipIcon className="pcd-icon pcd-icon--md pcd-documents-mobile__icon" aria-hidden="true" />
                        <div className="pcd-documents-mobile__copy min-w-0">
                          <p className="pcd-documents-mobile__name" title={document.file_name_truncated ? document.file_name : undefined}>{document.file_name_preview}</p>
                          <div className="pcd-documents-mobile__meta">
                            {document.category_preview ? <span className="pcd-documents-mobile__category">{document.category_preview}</span> : null}
                            <span className="pcd-documents-mobile__type">{document.file_type}</span>
                            <span className="pcd-documents-mobile__size">{document.size}</span>
                            <span className="pcd-documents-mobile__date">{document.date}</span>
                          </div>
                        </div>
                      </div>
                      <div className="pcd-row-actions">
                        <Button variant="secondary" type="button" aria-label={`Download ${document.file_name}`} title="Download" onClick={() => download.mutate(document.id)}>
                          <ArrowDownTrayIcon className="pcd-icon" aria-hidden="true" />
                        </Button>
                        {!data.closed ? (
                          <Button variant="danger" type="button" aria-label={`Delete ${document.file_name}`} title="Delete" onClick={() => setDeletingId(document.id)}>
                            <TrashIcon className="pcd-icon" aria-hidden="true" />
                          </Button>
                        ) : null}
                      </div>
                    </div>
                  )
                ))}
              </div>
            </>
          ) : null}
        </div>
      </div>
    </div>
  
  
    </Page>
  );
}
