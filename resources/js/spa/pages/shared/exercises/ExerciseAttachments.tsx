import { useState } from 'react';
import type { QueryKey } from '@tanstack/react-query';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { EmptyState } from '@/components/common/EmptyState';
import { Field } from '@/components/common/Field';
import { FileList } from '@/components/common/FileList';
import { Input } from '@/components/common/Input';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import {
  useRemoveExerciseAttachment,
  useUploadExerciseAttachment,
  type ExerciseAttachment,
  type ExercisePanel,
} from '@/lib/api/shared/exerciseAttachments';
import { t } from '@/lib/i18n/t';

/** The server keeps at most this many attachments per exercise. */
const MAX_ATTACHMENTS = 5;

const ACCEPT = '.pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp';

/** Attachments of one exercise on the admin and physio details pages. */
export function ExerciseAttachments({
  panel,
  exerciseId,
  documents,
  canEdit,
  invalidates,
}: {
  panel: ExercisePanel;
  exerciseId: string;
  documents: ExerciseAttachment[];
  canEdit: boolean;
  invalidates: QueryKey;
}) {
  const [uploadOpen, setUploadOpen] = useState(false);
  const [file, setFile] = useState<File | null>(null);
  const [removing, setRemoving] = useState<ExerciseAttachment | null>(null);
  const upload = useUploadExerciseAttachment(panel, exerciseId, invalidates);
  const remove = useRemoveExerciseAttachment(panel, exerciseId, invalidates);

  const closeUpload = () => {
    if (upload.isPending) return;
    setUploadOpen(false);
    setFile(null);
  };

  return (
    <>
      <Card
        title={t('portal.pages_shared_exercises_exercise_attachments.title')}
        subtitle={t('portal.pages_shared_exercises_exercise_attachments.subtitle', { max: MAX_ATTACHMENTS })}
        actions={canEdit && documents.length < MAX_ATTACHMENTS ? (
          <Button type="button" variant="secondary" onClick={() => setUploadOpen(true)}>{t('portal.pages_shared_exercises_exercise_attachments.upload')}</Button>
        ) : undefined}
      >
        {documents.length === 0 ? (
          <EmptyState title={t('portal.pages_shared_exercises_exercise_attachments.empty')} size="compact" />
        ) : (
          <FileList
            files={documents.map((document) => ({
              id: document.id,
              name: document.file_name,
              meta: document.file_size ? `${document.category.toUpperCase()} · ${document.file_size}` : document.category.toUpperCase(),
              href: document.url ?? undefined,
              onRemove: canEdit ? () => setRemoving(document) : undefined,
            }))}
          />
        )}
      </Card>

      <FormModal
        title={t('portal.pages_shared_exercises_exercise_attachments.upload')}
        subtitle={t('portal.pages_shared_exercises_exercise_attachments.upload_subtitle')}
        dialogId={`${panel}-attachment-upload`}
        open={uploadOpen}
        locked={upload.isPending}
        busy={upload.isPending}
        busyLabel={t('portal.pages_shared_exercises_exercise_attachments.uploading')}
        submitLabel={t('portal.pages_shared_exercises_exercise_attachments.upload_submit')}
        onClose={closeUpload}
        onSubmit={() => {
          if (file && !upload.isPending) upload.mutate(file, { onSuccess: () => { setUploadOpen(false); setFile(null); } });
        }}
      >
        <Field id={`${panel}-attachment-file`} label={t('portal.pages_shared_exercises_exercise_attachments.file')} required hint={t('portal.pages_shared_exercises_exercise_attachments.file_hint')}>
          <Input id={`${panel}-attachment-file`} type="file" required accept={ACCEPT} onChange={(event) => setFile(event.target.files?.[0] ?? null)} />
        </Field>
      </FormModal>

      <ConfirmModal
        title={t('portal.pages_shared_exercises_exercise_attachments.remove_title')}
        dialogId={`${panel}-attachment-delete`}
        open={removing !== null}
        locked={remove.isPending}
        onClose={() => setRemoving(null)}
        onConfirm={() => { if (removing) remove.mutate(removing.id, { onSuccess: () => setRemoving(null) }); }}
        confirmLabel={t('portal.pages_shared_exercises_exercise_attachments.remove')}
        busy={remove.isPending}
        busyLabel={t('portal.pages_shared_exercises_exercise_attachments.removing')}
        confirmDisabled={remove.isPending}
        variant="danger"
      >
        <p>{t('portal.pages_shared_exercises_exercise_attachments.remove_body', { name: removing?.file_name ?? '' })}</p>
      </ConfirmModal>
    </>
  );
}
