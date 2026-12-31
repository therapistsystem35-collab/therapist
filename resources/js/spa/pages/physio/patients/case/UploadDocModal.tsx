import { useState } from 'react';
import { Field } from '@/components/common/Field';
import { FileField } from '@/components/common/FileField';
import { UploadProgress } from '@/components/common/loading/UploadProgress';
import { FormModal } from '@/components/common/modal/FormModal';
import { ModalFieldCell, ModalFieldGrid, PhysioModalForm } from '@/components/common/modal/PhysioModalForm';
import { ModalSection } from '@/components/common/SectionLabel';
import { Select } from '@/components/common/Select';
import { t } from '@/lib/i18n/t';
import { useUploadCaseDocument } from '../../../../lib/api/physio/cases';
import { DOCUMENT_CATEGORIES } from './caseForms';

const text = (key: string): string => t(`physio.patients_case_detail_page.${key}`);
const FORM_ID = 'case-upload-document-form';

/**
 * "Upload document" (Filament upload-case-document-modal): a required file (PDF, JPG, PNG, WebP up to 20MB) and an
 * optional category.
 */
export function UploadDocModal({ patientId, caseId, open, onClose }: {
  patientId: string;
  caseId: string;
  open: boolean;
  onClose: () => void;
}) {
  const upload = useUploadCaseDocument(patientId, caseId);
  const [file, setFile] = useState<File | null>(null);
  const [category, setCategory] = useState('');
  const [fileKey, setFileKey] = useState(0);
  const [progress, setProgress] = useState(0);

  const pending = upload.isPending;

  const reset = () => {
    upload.reset();
    setFile(null);
    setCategory('');
    setProgress(0);
    // A file input cannot be cleared from React state; a new key mounts a fresh one.
    setFileKey((key) => key + 1);
  };

  const close = () => {
    if (pending) return;
    reset();
    onClose();
  };

  const submit = () => {
    if (pending) return;
    setProgress(0);
    upload.mutate({ file, category, onProgress: setProgress }, {
      onSuccess: () => {
        reset();
        onClose();

      },
    });
  };

  return (
    <>
      <FormModal
        title={text('upload_document')}
        subtitle={text('upload_document_subtitle')}
        dialogId="case-upload-document"
        size="form"
        frame="physio"
        mobileFullScreen
        open={open}
        onClose={close}
        busy={pending}
        locked={pending}
        dirty={file !== null || category !== ''}
        submitLabel={text('upload')}
        busyLabel={text('uploading')}
        formId={FORM_ID}
      >
        <PhysioModalForm id={FORM_ID} pending={pending} onSubmit={submit}>
          <ModalSection label={text('section_file_details')} labelId="case-upload-section">
            <ModalFieldGrid>
              <ModalFieldCell wide>
                <Field id="case-upload-file" label={text('file')} required hint={text('upload_file_hint')} error={upload.fieldErrors.file}>
                  <UploadProgress
                    uploading={pending}
                    progress={progress}
                    uploadingLabel={progress >= 100 ? t('physio.patient_global_files.saving') : undefined}
                    showSuccess={false}
                  >
                    <FileField key={fileKey} accept=".pdf,.jpg,.jpeg,.png,.webp" required onChange={(files) => setFile(files[0] ?? null)} />
                  </UploadProgress>
                </Field>
              </ModalFieldCell>
              <ModalFieldCell wide>
                <Field id="case-upload-category" label={text('category')} error={upload.fieldErrors.category}>
                  <Select value={category} onChange={(event) => setCategory(event.target.value)}>
                    <option value="">{text('select_dash')}</option>
                    {DOCUMENT_CATEGORIES.map(([value, key]) => <option key={value} value={value}>{t(`physio.patients_case_documents_page.${key}`)}</option>)}
                  </Select>
                </Field>
              </ModalFieldCell>
            </ModalFieldGrid>
          </ModalSection>
        </PhysioModalForm>
      </FormModal>

    </>
  );
}
