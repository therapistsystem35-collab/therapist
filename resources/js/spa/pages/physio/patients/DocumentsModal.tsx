import { useMemo, useState } from 'react';
import { Alert } from '@/components/common/Alert';
import { Button } from '@/components/common/Button';
import { DocumentTreeFile } from '@/components/common/DocumentTree';
import {
  FilesBrowser,
  FilesNotice,
  FilesSearchField,
  FilesTree,
  FilesTreeEmpty,
  FilesTreeGroup,
  FilesTreeItem,
  FilesTreeTools,
  FilesUploadBar,
  FileTypePills,
} from '@/components/common/FilesBrowser';
import { fileKindFromName, fileKindLabel, type FileKind } from '@/components/common/FileTypeMark';
import { FilePreviewPanel } from '@/components/common/FilePreviewPanel';
import { DownloadIcon, Icon, Trash2Icon } from '@/components/common/icons';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { axiosFieldErrors } from '@/lib/api/errors';
import {
  useDeleteProfileFile,
  useProfileFiles,
  useProfileFileUrl,
  useUploadProfileFile,
  type ProfileFile,
  type ProfileFileGroup,
} from '@/lib/api/physio/patientProfile';
import { t, tChoice } from '@/lib/i18n/t';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { formatServerDay } from '@/lib/dates/format';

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

/** Filament fileVisible(): the type, then the search over the file name, its group's title and its category. */
function fileVisible(file: ProfileFile, group: ProfileFileGroup, needle: string, filter: TypeFilter): boolean {
  if (!matchesType(file.name, filter)) return false;
  if (needle === '') return true;
  return `${file.name} ${group.title} ${groupTitle(group)} ${file.category ?? ''}`.toLowerCase().includes(needle);
}

/** PatientGlobalDocumentTreePresenter names its groups in English: "General", and "Untitled case" for a case with no title. */
function groupTitle(group: ProfileFileGroup): string {
  if (group.key === 'general') return t('physio.patients_patient_profile_page.general');
  return group.title === 'Untitled case' ? t('physio.patients_patient_profile_page.untitled_case') : group.title;
}

/**
 * The patient's "All files" (profile ⋮ → Global documents), as the Filament PatientGlobalDocumentsModal: search and
 * type pills, the group tree beside the selected file, and the upload footer.
 */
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
  const { locale } = useLocale();
  const groups = docs.data ?? EMPTY_GROUPS;
  const [group, setGroup] = useState('general');
  const [search, setSearch] = useState('');
  const [typeFilter, setTypeFilter] = useState<TypeFilter>('all');
  const [selected, setSelected] = useState<SelectedFile | null>(null);
  const [deleting, setDeleting] = useState<ProfileFile | null>(null);
  const [progress, setProgress] = useState(0);
  const [status, setStatus] = useState<string | null>(null);
  const [failed, setFailed] = useState(false);
  const [closedGroups, setClosedGroups] = useState<Record<string, boolean>>({});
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
      setFailed(false);
      setSearch('');
      setTypeFilter('all');
      setGroup('general');
      setClosedGroups({});
    }
  }

  const uploadGroups = groups.filter((item) => item.open);

  if (open && groups.length > 0 && !uploadGroups.some((item) => item.key === group)) {
    setGroup(uploadGroups[0]?.key ?? 'general');
  }

  if (selected !== null) {
    const stillThere = groups.some((item) => item.key === selected.group.key && item.files.some((file) => file.id === selected.file.id));
    if (!stillThere) {
      setSelected(null);
    }
  }

  const needle = search.trim().toLowerCase();
  const filtering = needle !== '' || typeFilter !== 'all';

  const shownGroups = useMemo(
    () => groups.map((item) => ({ group: item, files: item.files.filter((file) => fileVisible(file, item, needle, typeFilter)) })),
    [groups, needle, typeFilter],
  );

  const totalFiles = groups.reduce((count, item) => count + item.files.length, 0);
  const shownFiles = shownGroups.reduce((count, item) => count + item.files.length, 0);
  const uploadError = Object.values(axiosFieldErrors(upload.error))[0];

  function download(file: ProfileFile) {
    fileUrl.mutate(file, { onSuccess: (url) => window.open(url, '_blank', 'noopener') });
  }

  function uploadFiles(files: File[]) {
    const file = files[0];
    if (!file || upload.isPending) return;
    setProgress(0);
    setStatus(null);
    setFailed(false);
    const target = groups.find((item) => item.key === group);
    upload.mutate(
      { group, file, onProgress: setProgress },
      {
        onSuccess: (answer) => {
          const saved = answer.data.saved;
          setProgress(100);
          setStatus(tChoice('physio.patient_global_files.files_added_to_group', saved, { count: saved, group: target ? groupTitle(target) : group }));
          setClosedGroups((current) => ({ ...current, [group]: false }));
        },
        onError: () => {
          setFailed(true);
          setStatus(t('physio.patient_global_files.upload_failed'));
        },
      },
    );
  }

  const selectedKind: FileKind | undefined = selected ? fileKindFromName(selected.file.name) : undefined;

  const tree = docs.isPending ? (
    <FilesNotice>{t('physio.patients_patient_profile_page.loading_documents')}</FilesNotice>
  ) : docs.isError ? (
    <Alert tone="danger">{t('physio.patients_patient_profile_page.could_not_load_documents')}</Alert>
  ) : (
    <>
      <FilesTreeTools
        summary={tChoice('physio.patient_global_files.shown_of_files', totalFiles, { shown: shownFiles, count: totalFiles })}
        expandLabel={t('physio.patients_patient_profile_page.expand_all')}
        collapseLabel={t('physio.patients_patient_profile_page.collapse_all')}
        onExpand={() => setClosedGroups({})}
        onCollapse={() => setClosedGroups(Object.fromEntries(groups.map((item) => [item.key, true])))}
      />
      <FilesTree title={t('physio.patients_patient_profile_page.patient_files')} count={shownFiles}>
        {shownGroups
          .filter((item) => !filtering || item.files.length > 0)
          .map(({ group: item, files }) => (
            <FilesTreeGroup
              key={item.key}
              title={groupTitle(item)}
              count={files.length}
              open={needle !== '' || closedGroups[item.key] !== true}
              onOpenChange={(next) => setClosedGroups((current) => ({ ...current, [item.key]: !next }))}
              closedLabel={item.open ? undefined : t('physio.patients_patient_profile_page.closed')}
            >
              {item.files.length === 0 ? (
                <FilesTreeEmpty>{t('physio.patients_patient_profile_page.no_files_yet')}</FilesTreeEmpty>
              ) : (
                files.map((file) => (
                  <FilesTreeItem key={file.id}>
                    <DocumentTreeFile
                      name={file.name}
                      date={formatServerDay(file.date, locale)}
                      kind={fileKindFromName(file.name)}
                      selected={selected?.file.id === file.id && selected.group.key === item.key}
                      canDelete={file.can_delete}
                      downloadLabel={t('physio.patients_patient_profile_page.download')}
                      deleteLabel={t('physio.patients_patient_profile_page.delete')}
                      onSelect={() => setSelected({ file, group: item })}
                      onDownload={() => download(file)}
                      onDelete={file.can_delete ? () => setDeleting(file) : undefined}
                    />
                  </FilesTreeItem>
                ))
              )}
            </FilesTreeGroup>
          ))}
      </FilesTree>
      {filtering && shownFiles === 0 ? <FilesNotice>{t('physio.patient_global_files.no_files_match')}</FilesNotice> : null}
    </>
  );

  return (
    <>
      <FormModal
        title={`${patientName} · ${t('physio.patients_patient_profile_page.all_files')}`}
        subtitle={`${tChoice('physio.patient_global_files.file_count', totalFiles, { count: totalFiles })} · ${tChoice('physio.patient_global_files.group_count', groups.length, { count: groups.length })}`}
        dialogId="global-documents"
        open={open}
        locked={upload.isPending || remove.isPending}
        onClose={onClose}
        size="files"
        headerTone="subtle"
        bodyFlush
      >
        <FilesBrowser
          toolbar={(
            <>
              <FilesSearchField
                value={search}
                placeholder={t('physio.patients_patient_profile_page.search_documents')}
                label={t('physio.patient_global_files.search_files')}
                onChange={setSearch}
              />
              <FileTypePills
                label={t('physio.patients_patient_profile_page.document_type_filter')}
                value={typeFilter}
                options={[
                  { value: 'all', label: t('physio.patients_patient_profile_page.filter_all') },
                  { value: 'pdf', label: t('physio.patients_patient_profile_page.filter_pdf') },
                  { value: 'images', label: t('physio.patients_patient_profile_page.filter_images') },
                  { value: 'video', label: t('physio.patients_patient_profile_page.filter_video') },
                  { value: 'docs', label: t('physio.patients_patient_profile_page.filter_docs') },
                ]}
                onChange={setTypeFilter}
              />
            </>
          )}
          tree={tree}
          preview={(
            <FilePreviewPanel
              framed={false}
              kind={selectedKind}
              name={selected?.file.name}
              path={selected ? `${t('physio.patients_patient_profile_page.patient_files')} › ${groupTitle(selected.group)}` : undefined}
              details={selected ? [
                { label: t('physio.patients_patient_profile_page.type'), value: fileKindLabel(selectedKind ?? 'File') },
                { label: t('physio.patients_patient_profile_page.size'), value: selected.file.size },
                { label: t('physio.patients_patient_profile_page.uploaded'), value: formatServerDay(selected.file.date, locale) },
              ] : undefined}
              emptyTitle={t('physio.patients_patient_profile_page.select_a_file')}
              emptyDescription={t('physio.patient_global_files.select_a_file_hint')}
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
                    <Button writes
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
          )}
          footer={(
            <FilesUploadBar
              id="global-files-group"
              label={t('physio.patients_patient_profile_page.upload_to')}
              groupLabel={t('physio.patient_global_files.group')}
              group={group}
              groups={(uploadGroups.length > 0 ? uploadGroups : [{ key: 'general', title: t('physio.patients_patient_profile_page.general'), open: true, files: [] }]).map((item) => ({
                value: item.key,
                label: groupTitle(item),
                count: item.files.length,
              }))}
              onGroupChange={setGroup}
              buttonLabel={t('physio.patients_patient_profile_page.choose_files_and_upload')}
              busy={upload.isPending}
              busyLabel={progress >= 100 ? t('physio.patient_global_files.saving') : t('kit.uploading')}
              progress={progress}
              progressLabel={t('kit.upload_progress')}
              accept=".pdf,.jpg,.jpeg,.png,.webp"
              onFiles={uploadFiles}
              status={upload.isPending
                ? (progress >= 100 ? t('physio.patient_global_files.saving') : t('kit.uploading'))
                : (status ?? t('physio.patient_global_files.pick_a_group_hint'))}
              error={failed ? uploadError : undefined}
            />
          )}
        />
      </FormModal>

      <ConfirmModal writes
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
