import { useState } from 'react';
import { Text } from '@/components/common/Text';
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
} from '@/lib/api/shared/exercises';
import { useFormModal } from '@/lib/hooks/useFormModal';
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
}: {
  panel: ExercisePanel;
  exerciseId: string;
  documents: ExerciseAttachment[];
  canEdit: boolean;
}) {
  const [removing, setRemoving] = useState<ExerciseAttachment | null>(null);
  const upload = useFormModal(useUploadExerciseAttachment(panel, exerciseId), {
    empty: (): { file: File | null } => ({ file: null }),
    variables: (fields) => fields,
  });
  const remove = useRemoveExerciseAttachment(panel, exerciseId);

  return (
    <>
      <Card
        title={t('portal.pages_shared_exercises_exercise_attachments.title')}
        subtitle={t('portal.pages_shared_exercises_exercise_attachments.subtitle', { max: MAX_ATTACHMENTS })}
        actions={canEdit && documents.length < MAX_ATTACHMENTS ? (
          <Button writes type="button" variant="secondary" onClick={() => upload.openWith()}>{t('portal.pages_shared_exercises_exercise_attachments.upload')}</Button>
        ) : undefined}
      >
        {documents.length === 0 ? (
          <EmptyState title={t('portal.pages_shared_exercises_exercise_attachments.empty')} size="compact" />
        ) : (
          <FileList
            removeLabel={panel === 'admin' ? (name) => t('admin.exercise_details.remove_attachment', { name }) : undefined}
            files={documents.map((document) => ({
              id: document.id,
              name: document.file_name,
              meta: document.file_size ? `${document.category.toUpperCase()} · ${document.file_size}` : document.category.toUpperCase(),
              href: document.url ?? undefined,
              newTab: panel === 'admin',
              onRemove: canEdit ? () => setRemoving(document) : undefined,
            }))}
          />
        )}
      </Card>

      <FormModal
        title={t('portal.pages_shared_exercises_exercise_attachments.upload')}
        subtitle={t('portal.pages_shared_exercises_exercise_attachments.upload_subtitle')}
        dialogId={`${panel}-attachment-upload`}
        busyLabel={t('portal.pages_shared_exercises_exercise_attachments.uploading')}
        submitLabel={t('portal.pages_shared_exercises_exercise_attachments.upload_submit')}
        {...upload.modal}
      >
        <Field
          id={`${panel}-attachment-file`}
          label={t('portal.pages_shared_exercises_exercise_attachments.file')}
          required
          hint={panel === 'admin' ? t('admin.exercise_details.upload_hint') : t('portal.pages_shared_exercises_exercise_attachments.file_hint')}
          error={upload.errors.file}
        >
          <Input
            id={`${panel}-attachment-file`}
            type="file"
            required
            accept={ACCEPT}
            invalid={upload.errors.file !== undefined}
            onChange={(event) => upload.set({ file: event.target.files?.[0] ?? null })}
          />
        </Field>
      </FormModal>

      <ConfirmModal writes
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
        <Text>{t('portal.pages_shared_exercises_exercise_attachments.remove_body', { name: removing?.file_name ?? '' })}</Text>
      </ConfirmModal>
    </>
  );
}
