import { useEffect, useMemo, useState } from 'react';
import { Alert } from '@/components/common/Alert';
import { Button } from '@/components/common/Button';
import { DocumentTree, DocumentTreeFile, DocumentTreeFolder } from '@/components/common/DocumentTree';
import { Field } from '@/components/common/Field';
import { FileField } from '@/components/common/FileField';
import { fileKindFromName, type FileKind } from '@/components/common/FileTypeMark';
import { FilePreviewPanel } from '@/components/common/FilePreviewPanel';
import { DownloadIcon, Icon, Trash2Icon } from '@/components/common/icons';
import { Cluster, Stack } from '@/components/common/layout/layout';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { SearchInput } from '@/components/common/SearchInput';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { Select } from '@/components/common/Select';
import { Text } from '@/components/common/Text';
import {
  useDeleteProfileFile,
  useProfileFiles,
  useProfileFileUrl,
  useUploadProfileFile,
  type ProfileFile,
  type ProfileFileGroup,
} from '@/lib/api/physio/patientProfile';
import { t } from '@/lib/i18n/t';

type TypeFilter = 'all' | 'pdf' | 'images' | 'video' | 'docs';

type SelectedFile = { file: ProfileFile; group: ProfileFileGroup };

const EMPTY_GROUPS: ProfileFileGroup[] = [];

function matchesType(name: string, filter: TypeFilter): boolean {
  if (filter === 'all') return true;
  const kind = fileKindFromName(name);
  if (filter === 'pdf') return kind === 'PDF';
  if (filter === 'images') return kind === 'Image';
  if (filter === 'video') return kind === 'Video';
  return kind === 'Docs';
}

function openMap(groups: ProfileFileGroup[], nextOpen: boolean): Record<string, boolean> {
  return Object.fromEntries(groups.map((item) => [item.key, nextOpen]));
}

/** Patient-wide documents browser: colored tree on the left, file preview on the right, upload in the footer. */
export function DocumentsModal({
  patientId,
  patientName,
  open,
  onClose,
}: {
  patientId: string;
  patientName: string;
  open: boolean;
  onClose: () => void;
}) {
  const docs = useProfileFiles(patientId, open);
  const groups = docs.data ?? EMPTY_GROUPS;
  const [group, setGroup] = useState('general');
  const [search, setSearch] = useState('');
  const [typeFilter, setTypeFilter] = useState<TypeFilter>('all');
  const [selected, setSelected] = useState<SelectedFile | null>(null);
  const [deleting, setDeleting] = useState<ProfileFile | null>(null);
  const [progress, setProgress] = useState(0);
  const [status, setStatus] = useState<string | null>(null);
  const [folderOpen, setFolderOpen] = useState<Record<string, boolean>>({});
  const [wasOpen, setWasOpen] = useState(open);

  const upload = useUploadProfileFile(patientId);
  const remove = useDeleteProfileFile(patientId);
  const fileUrl = useProfileFileUrl(patientId);

  if (open !== wasOpen) {
    setWasOpen(open);
    if (!open) {
      setSelected(null);
      setDeleting(null);
      setProgress(0);
      setStatus(null);
      setSearch('');
      setTypeFilter('all');
      setGroup('general');
      setFolderOpen({});
    }
  }

  useEffect(() => {
    if (!open || groups.length === 0) return;
    setFolderOpen((current) => {
      let changed = false;
      const next = { ...current };
      for (const item of groups) {
        if (next[item.key] === undefined) {
          next[item.key] = true;
          changed = true;
        }
      }
      return changed ? next : current;
    });
    if (!groups.some((item) => item.key === group)) {
      setGroup(groups.find((item) => item.open)?.key ?? 'general');
    }
  }, [open, groups, group]);

  const filteredGroups = useMemo(() => {
    const needle = search.trim().toLowerCase();
    return groups.map((item) => ({
      ...item,
      files: item.files.filter((file) => {
        if (!matchesType(file.name, typeFilter)) return false;
        if (needle === '') return true;
        return file.name.toLowerCase().includes(needle) || (file.category ?? '').toLowerCase().includes(needle);
      }),
    }));
  }, [groups, search, typeFilter]);

  const totalFiles = groups.reduce((count, item) => count + item.files.length, 0);
  const visibleFiles = filteredGroups.reduce((count, item) => count + item.files.length, 0);

  useEffect(() => {
    if (!selected) return;
    const stillThere = groups.some((item) => item.key === selected.group.key && item.files.some((file) => file.id === selected.file.id));
    if (!stillThere) setSelected(null);
  }, [groups, selected]);

  function download(file: ProfileFile) {
    fileUrl.mutate(file, { onSuccess: (url) => window.open(url, '_blank', 'noopener') });
  }

  function uploadFiles(files: File[]) {
    const file = files[0];
    if (!file || upload.isPending) return;
    setProgress(0);
    setStatus(null);
    const target = groups.find((item) => item.key === group);
    upload.mutate(
      { group, file, onProgress: setProgress },
      {
        onSuccess: () => {
          setProgress(100);
          setStatus(t('physio.patients_patient_profile_page.file_added_to_group', { group: target?.title ?? group }));
          setFolderOpen((current) => ({ ...current, [group]: true }));
        },
      },
    );
  }

  const selectedKind: FileKind | undefined = selected ? fileKindFromName(selected.file.name) : undefined;

  return (
    <>
      <FormModal
        title={`${patientName} · ${t('physio.patients_patient_profile_page.all_files')}`}
        subtitle={
          totalFiles === 1
            ? t('physio.patients_patient_profile_page.one_file_many_groups', { groups: groups.length })
            : t('physio.patients_patient_profile_page.many_files_many_groups', { count: totalFiles, groups: groups.length })
        }
        dialogId="global-documents"
        open={open}
        locked={upload.isPending || remove.isPending}
        onClose={onClose}
        size="xl"
        footer={(
          <div className="flex w-full min-w-0 flex-wrap items-end justify-between gap-3">
            <div className="grid min-w-0 flex-1 gap-3 md:grid-cols-[minmax(0,12rem)_minmax(0,1fr)]">
              <Field id="doc-group" label={t('physio.patients_patient_profile_page.upload_to')}>
                <Select id="doc-group" value={group} disabled={upload.isPending} onChange={(event) => setGroup(event.target.value)}>
                  {(groups.length > 0 ? groups : [{ key: 'general', title: t('physio.patients_patient_profile_page.general'), open: true, files: [] }]).map((item) => (
                    <option key={item.key} value={item.key} disabled={!item.open && item.key !== 'general'}>
                      {`${item.title} (${item.files.length})`}
                    </option>
                  ))}
                </Select>
              </Field>
              <Field id="doc-upload" label={t('physio.patients_patient_profile_page.choose_files_and_upload')} hint={t('physio.patients_patient_profile_page.pdf_or_image_up_to_20_mb')}>
                <FileField
                  id="doc-upload"
                  accept=".pdf,.jpg,.jpeg,.png,.webp"
                  disabled={upload.isPending}
                  resetAfterSelect
                  trigger="button"
                  buttonLabel={t('physio.patients_patient_profile_page.choose_files_and_upload')}
                  busyLabel={t('kit.uploading')}
                  uploading={upload.isPending}
                  progress={progress}
                  onChange={uploadFiles}
                />
              </Field>
            </div>
            {status ? <Text tone="muted">{status}</Text> : null}
          </div>
        )}
      >
        <Stack gap="4">
          <div className="grid w-full min-w-0 gap-3 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
            <SearchInput
              value={search}
              placeholder={t('physio.patients_patient_profile_page.search_documents')}
              onChange={setSearch}
            />
            <SegmentedControl
              label={t('physio.patients_patient_profile_page.document_type_filter')}
              value={typeFilter}
              options={[
                { value: 'all', label: t('physio.patients_patient_profile_page.filter_all') },
                { value: 'pdf', label: t('physio.patients_patient_profile_page.filter_pdf') },
                { value: 'images', label: t('physio.patients_patient_profile_page.filter_images') },
                { value: 'video', label: t('physio.patients_patient_profile_page.filter_video') },
                { value: 'docs', label: t('physio.patients_patient_profile_page.filter_docs') },
              ]}
              onChange={(next) => {
                if (next === 'pdf' || next === 'images' || next === 'video' || next === 'docs') {
                  setTypeFilter(next);
                  return;
                }
                setTypeFilter('all');
              }}
            />
          </div>

          {docs.isPending ? <Text tone="muted">{t('physio.patients_patient_profile_page.loading_documents')}</Text> : null}
          {docs.isError ? (
            <Alert tone="danger">{t('physio.patients_patient_profile_page.could_not_load_documents')}</Alert>
          ) : null}

          {!docs.isPending && !docs.isError ? (
            <div className="grid w-full min-w-0 gap-4 lg:grid-cols-2">
              <DocumentTree
                title={t('physio.patients_patient_profile_page.patient_files')}
                countLabel={
                  visibleFiles === 1
                    ? t('physio.patients_patient_profile_page.one_file')
                    : t('physio.patients_patient_profile_page.many_files', { count: visibleFiles })
                }
                actions={(
                  <Cluster>
                    <Button variant="ghost" size="sm" type="button" onClick={() => setFolderOpen(openMap(filteredGroups, true))}>
                      {t('physio.patients_patient_profile_page.expand_all')}
                    </Button>
                    <Button variant="ghost" size="sm" type="button" onClick={() => setFolderOpen(openMap(filteredGroups, false))}>
                      {t('physio.patients_patient_profile_page.collapse_all')}
                    </Button>
                  </Cluster>
                )}
              >
                {filteredGroups.length === 0 ? (
                  <Text tone="muted">{t('physio.patients_patient_profile_page.no_document_groups')}</Text>
                ) : null}

                {filteredGroups.map((item) => (
                  <DocumentTreeFolder
                    key={item.key}
                    title={item.title}
                    count={item.files.length}
                    open={folderOpen[item.key] ?? true}
                    onOpenChange={(next) => setFolderOpen((current) => ({ ...current, [item.key]: next }))}
                  >
                    {item.files.length === 0 ? (
                      <Text tone="muted">{t('physio.patients_patient_profile_page.no_files_yet')}</Text>
                    ) : (
                      item.files.map((file) => (
                        <DocumentTreeFile
                          key={file.id}
                          name={file.name}
                          date={file.date}
                          kind={fileKindFromName(file.name)}
                          selected={selected?.file.id === file.id && selected.group.key === item.key}
                          canDelete={file.can_delete}
                          downloadLabel={t('physio.patients_patient_profile_page.download')}
                          deleteLabel={t('physio.patients_patient_profile_page.delete')}
                          onSelect={() => setSelected({ file, group: item })}
                          onDownload={() => download(file)}
                          onDelete={file.can_delete ? () => setDeleting(file) : undefined}
                        />
                      ))
                    )}
                  </DocumentTreeFolder>
                ))}
              </DocumentTree>

              <FilePreviewPanel
                kind={selectedKind}
                name={selected?.file.name}
                path={selected ? `${t('physio.patients_patient_profile_page.patient_files')} › ${selected.group.title}` : undefined}
                details={selected ? [
                  { label: t('physio.patients_patient_profile_page.type'), value: selectedKind ?? 'File' },
                  { label: t('physio.patients_patient_profile_page.size'), value: selected.file.size },
                  { label: t('physio.patients_patient_profile_page.uploaded'), value: selected.file.date },
                ] : undefined}
                emptyTitle={t('physio.patients_patient_profile_page.select_a_file')}
                emptyDescription={t('physio.patients_patient_profile_page.select_a_file_hint')}
                actions={selected ? (
                  <>
                    <Button
                      variant="primary"
                      type="button"
                      busy={fileUrl.isPending}
                      busyLabel={t('physio.patients_patient_profile_page.opening')}
                      onClick={() => download(selected.file)}
                      icon={<Icon icon={DownloadIcon} />}
                    >
                      {t('physio.patients_patient_profile_page.download')}
                    </Button>
                    {selected.file.can_delete ? (
                      <Button
                        variant="danger"
                        type="button"
                        disabled={remove.isPending}
                        onClick={() => setDeleting(selected.file)}
                        icon={<Icon icon={Trash2Icon} />}
                      >
                        {t('physio.patients_patient_profile_page.delete')}
                      </Button>
                    ) : null}
                  </>
                ) : undefined}
              />
            </div>
          ) : null}
        </Stack>
      </FormModal>

      <ConfirmModal
        title={t('physio.patients_patient_profile_page.delete_file')}
        dialogId="global-documents-delete"
        open={deleting !== null}
        locked={remove.isPending}
        onClose={() => setDeleting(null)}
        onConfirm={() => {
          if (!deleting) return;
          remove.mutate(deleting, {
            onSuccess: () => {
              setDeleting(null);
              setSelected((current) => (current?.file.id === deleting.id ? null : current));
            },
          });
        }}
        confirmLabel={t('physio.patients_patient_profile_page.delete')}
        busy={remove.isPending}
        busyLabel={t('physio.patients_patient_profile_page.deleting')}
        variant="danger"
      >
        <p>{t('physio.patients_patient_profile_page.delete_file_body', { name: deleting?.name ?? '' })}</p>
      </ConfirmModal>
    </>
  );
}
