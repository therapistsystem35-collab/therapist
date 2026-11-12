import { useEffect, useMemo, useState } from 'react';
import { Alert } from '@/components/common/Alert';
import { Button } from '@/components/common/Button';
import { Collapsible } from '@/components/common/Collapsible';
import { DescriptionList } from '@/components/common/DescriptionList';
import { EmptyState } from '@/components/common/EmptyState';
import { Field } from '@/components/common/Field';
import { FileField } from '@/components/common/FileField';
import { DownloadIcon, FileIcon, FileTextIcon, FolderIcon, Icon, Trash2Icon } from '@/components/common/icons';
import { Cluster, Stack } from '@/components/common/layout/layout';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { RowButton } from '@/components/common/RowButton';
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

type TypeFilter = 'all' | 'pdf' | 'images';

type SelectedFile = { file: ProfileFile; group: ProfileFileGroup };

function fileType(name: string): 'PDF' | 'Image' | 'File' {
  const lower = name.toLowerCase();
  if (lower.endsWith('.pdf')) return 'PDF';
  if (/\.(jpe?g|png|webp|gif)$/.test(lower)) return 'Image';
  return 'File';
}

function matchesType(name: string, filter: TypeFilter): boolean {
  if (filter === 'all') return true;
  const type = fileType(name);
  if (filter === 'pdf') return type === 'PDF';
  return type === 'Image';
}

function typeIcon(name: string) {
  return fileType(name) === 'Image' ? FileIcon : FileTextIcon;
}

/** Patient-wide documents browser: tree on the left, file details on the right, upload in the footer. */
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
  const groups = docs.data ?? [];
  const [group, setGroup] = useState('general');
  const [search, setSearch] = useState('');
  const [typeFilter, setTypeFilter] = useState<TypeFilter>('all');
  const [selected, setSelected] = useState<SelectedFile | null>(null);
  const [deleting, setDeleting] = useState<ProfileFile | null>(null);
  const [progress, setProgress] = useState(0);
  const [status, setStatus] = useState<string | null>(null);
  const [expandToken, setExpandToken] = useState(0);
  const [expandDefault, setExpandDefault] = useState(true);

  const upload = useUploadProfileFile(patientId);
  const remove = useDeleteProfileFile(patientId);
  const fileUrl = useProfileFileUrl(patientId);

  useEffect(() => {
    if (!open) {
      setSelected(null);
      setDeleting(null);
      setProgress(0);
      setStatus(null);
      setSearch('');
      setTypeFilter('all');
      setGroup('general');
      return;
    }
    if (groups.some((item) => item.key === group)) return;
    setGroup(groups.find((item) => item.open)?.key ?? 'general');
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
  const filtersActive = search.trim() !== '' || typeFilter !== 'all';

  useEffect(() => {
    if (!selected) return;
    const stillThere = groups.some((item) => item.key === selected.group.key && item.files.some((file) => file.id === selected.file.id));
    if (!stillThere) setSelected(null);
  }, [groups, selected]);

  function expandAll() {
    setExpandDefault(true);
    setExpandToken((token) => token + 1);
  }

  function collapseAll() {
    setExpandDefault(false);
    setExpandToken((token) => token + 1);
  }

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
        },
      },
    );
  }

  const TypeIcon = selected ? typeIcon(selected.file.name) : FileTextIcon;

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
        size="wide"
        footer={(
          <div className="flex w-full min-w-0 flex-col gap-3">
            <div className="grid w-full min-w-0 gap-3 md:grid-cols-2">
              <Field id="doc-group" label={t('physio.patients_patient_profile_page.upload_to')}>
                <Select id="doc-group" value={group} disabled={upload.isPending} onChange={(event) => setGroup(event.target.value)}>
                  {(groups.length > 0 ? groups : [{ key: 'general', title: t('physio.patients_patient_profile_page.general'), open: true, files: [] }]).map((item) => (
                    <option key={item.key} value={item.key} disabled={!item.open && item.key !== 'general'}>
                      {`${item.title} (${item.files.length})`}
                    </option>
                  ))}
                </Select>
              </Field>
              <Field
                id="doc-upload"
                label={t('physio.patients_patient_profile_page.choose_files_and_upload')}
                hint={t('physio.patients_patient_profile_page.pdf_or_image_up_to_20_mb')}
              >
                <FileField
                  id="doc-upload"
                  accept=".pdf,.jpg,.jpeg,.png,.webp"
                  disabled={upload.isPending}
                  resetAfterSelect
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
          <div className="grid w-full min-w-0 gap-3 md:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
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
              ]}
              onChange={(next) => setTypeFilter(next === 'pdf' || next === 'images' ? next : 'all')}
            />
          </div>

          {docs.isPending ? <Text tone="muted">{t('physio.patients_patient_profile_page.loading_documents')}</Text> : null}
          {docs.isError ? (
            <Alert tone="danger">{t('physio.patients_patient_profile_page.could_not_load_documents')}</Alert>
          ) : null}

          {!docs.isPending && !docs.isError ? (
            <div className="grid w-full min-w-0 gap-4 lg:grid-cols-2">
              <Stack gap="3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <Cluster>
                    <Icon icon={FolderIcon} />
                    <Text as="h3" weight="semibold">{t('physio.patients_patient_profile_page.patient_files')}</Text>
                    <Text as="span" tone="muted">
                      {visibleFiles === 1
                        ? t('physio.patients_patient_profile_page.one_file')
                        : t('physio.patients_patient_profile_page.many_files', { count: visibleFiles })}
                    </Text>
                  </Cluster>
                  <Cluster>
                    <Button variant="ghost" size="sm" type="button" onClick={expandAll}>
                      {t('physio.patients_patient_profile_page.expand_all')}
                    </Button>
                    <Button variant="ghost" size="sm" type="button" onClick={collapseAll}>
                      {t('physio.patients_patient_profile_page.collapse_all')}
                    </Button>
                  </Cluster>
                </div>

                {filteredGroups.length === 0 ? (
                  <EmptyState
                    title={t('physio.patients_patient_profile_page.no_document_groups')}
                    description={t('physio.patients_patient_profile_page.no_document_groups_hint')}
                    icon={FolderIcon}
                    size="compact"
                  />
                ) : null}

                {filtersActive && visibleFiles === 0 && filteredGroups.length > 0 ? (
                  <EmptyState
                    title={t('physio.patients_patient_profile_page.no_documents_match')}
                    description={t('physio.patients_patient_profile_page.no_documents_match_hint')}
                    icon={FileTextIcon}
                    size="compact"
                  />
                ) : null}

                <Stack gap="2">
                  {filteredGroups.map((item) => (
                    <Collapsible key={`${item.key}-${expandToken}`} defaultOpen={expandDefault}>
                      <Collapsible.Trigger>
                        {`${item.title} (${item.files.length})`}
                      </Collapsible.Trigger>
                      <Collapsible.Content>
                        <Stack gap="2">
                          {item.files.length === 0 ? (
                            <Text tone="muted">{t('physio.patients_patient_profile_page.no_files_yet')}</Text>
                          ) : (
                            item.files.map((file) => (
                              <RowButton
                                key={file.id}
                                selected={selected?.file.id === file.id && selected.group.key === item.key}
                                leading={<Icon icon={typeIcon(file.name)} />}
                                title={file.name}
                                meta={file.date}
                                onClick={() => setSelected({ file, group: item })}
                              />
                            ))
                          )}
                        </Stack>
                      </Collapsible.Content>
                    </Collapsible>
                  ))}
                </Stack>
              </Stack>

              <Stack gap="4">
                {selected ? (
                  <>
                    <EmptyState
                      title={fileType(selected.file.name)}
                      description={selected.file.name}
                      icon={TypeIcon}
                      size="compact"
                    />
                    <Stack gap="2">
                      <Text as="h3" weight="semibold" truncate title={selected.file.name}>{selected.file.name}</Text>
                      <Text tone="muted">
                        {t('physio.patients_patient_profile_page.patient_files')}
                        {' › '}
                        {selected.group.title}
                      </Text>
                    </Stack>
                    <DescriptionList
                      columns={1}
                      items={[
                        { label: t('physio.patients_patient_profile_page.type'), value: fileType(selected.file.name) },
                        { label: t('physio.patients_patient_profile_page.size'), value: selected.file.size },
                        { label: t('physio.patients_patient_profile_page.uploaded'), value: selected.file.date },
                      ]}
                    />
                    <Cluster>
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
                    </Cluster>
                  </>
                ) : (
                  <EmptyState
                    title={t('physio.patients_patient_profile_page.select_a_file')}
                    description={t('physio.patients_patient_profile_page.select_a_file_hint')}
                    icon={FileTextIcon}
                    size="compact"
                  />
                )}
              </Stack>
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
