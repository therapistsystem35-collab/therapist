import { useState } from 'react';
import { BulletList } from '@/components/common/BulletList';
import { Button } from '@/components/common/Button';
import { DescriptionList } from '@/components/common/DescriptionList';
import { Field } from '@/components/common/Field';
import { FileField } from '@/components/common/FileField';
import { Text } from '@/components/common/Text';
import { Icon, UploadIcon } from '@/components/common/icons';
import { Stack } from '@/components/common/layout/layout';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { useConfirmLeadImport, usePreviewLeadImport, type LeadImportPreview, type LeadImportRow } from '@/lib/api/admin/leads';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { t } from '@/lib/i18n/t';

const rowLine = (row: LeadImportRow, reason?: string) =>
  `${t('admin.leads.import_row', { row: row.row })}: ${row.name || '—'}${reason === undefined ? '' : ` — ${reason}`}`;

/**
 * The two-step .xlsx import. Step one uploads the file and shows what confirming would do; step two tells the
 * server to read the file it kept again and save (the preview itself is never sent back).
 */
export function LeadImport({ onImported }: { onImported: () => void }) {
  const [preview, setPreview] = useState<LeadImportPreview | null>(null);
  const confirm = useConfirmLeadImport();
  const upload = useFormModal(usePreviewLeadImport(), {
    empty: () => ({ file: null as File | null }),
    variables: (fields) => fields.file as File,
    onSaved: setPreview,
  });

  const closePreview = () => {
    if (!confirm.isPending) setPreview(null);
  };
  const runImport = () => {
    if (preview === null) return;
    confirm.mutate({ token: preview.token, file_name: preview.file_name }, {
      onSuccess: () => {
        setPreview(null);
        onImported();
      },
    });
  };

  const counts = preview?.counts;
  const invalidLines = preview?.invalid.map((row) => rowLine(row, row.reason)) ?? [];
  const warningLines = preview?.new.flatMap((row) => row.warnings.map((warning) => rowLine(row, warning))) ?? [];
  const tokenError = confirm.fieldErrors.token;

  return (
    <>
      <Button variant="secondary" type="button" icon={<Icon icon={UploadIcon} />} onClick={() => upload.openWith()}>{t('admin.leads.import_leads')}</Button>

      <FormModal
        title={t('admin.leads.import_leads')}
        subtitle={t('admin.leads.import_leads_hint')}
        dialogId="import-leads-modal"
        busyLabel={t('admin.leads.reading_file')}
        submitLabel={t('admin.leads.preview_import')}
        {...upload.modal}
      >
        <Field id="import-leads-file" label={t('admin.leads.lead_file')} required hint={t('admin.leads.xlsx_up_to_5_mb')} error={upload.errors.file}>
          <FileField id="import-leads-file" accept=".xlsx" required invalid={upload.errors.file !== undefined} onChange={(files) => upload.set({ file: files[0] ?? null })} />
        </Field>
      </FormModal>

      <ConfirmModal
        title={t('admin.leads.import_preview')}
        subtitle={preview?.file_name}
        dialogId="import-leads-preview-modal"
        open={preview !== null}
        locked={confirm.isPending}
        onClose={closePreview}
        onConfirm={runImport}
        confirmLabel={t('admin.leads.import_n_leads', { count: counts?.new ?? 0 })}
        busy={confirm.isPending}
        busyLabel={t('admin.leads.importing')}
        confirmDisabled={confirm.isPending || counts === undefined || counts.new + counts.duplicate === 0}
      >
        <Stack gap="4">
          <DescriptionList
            columns={2}
            items={[
              { label: t('admin.leads.import_batch'), value: preview?.batch ?? '' },
              { label: t('admin.leads.rows_in_file'), value: counts?.total ?? 0 },
              { label: t('admin.leads.import_new'), value: counts?.new ?? 0 },
              { label: t('admin.leads.import_duplicates'), value: counts?.duplicate ?? 0 },
              { label: t('admin.leads.import_already_therapists'), value: counts?.already_therapist ?? 0 },
              { label: t('admin.leads.import_invalid'), value: counts?.invalid ?? 0 },
            ]}
          />
          <Text tone="muted">{t('admin.leads.import_duplicates_hint')}</Text>
          {invalidLines.length > 0 ? (
            <Stack gap="2">
              <Text weight="semibold">{t('admin.leads.import_invalid_rows')}</Text>
              <BulletList items={invalidLines} />
            </Stack>
          ) : null}
          {warningLines.length > 0 ? (
            <Stack gap="2">
              <Text weight="semibold">{t('admin.leads.import_warnings')}</Text>
              <BulletList items={warningLines} />
            </Stack>
          ) : null}
          {tokenError === undefined ? null : <Text tone="danger" role="alert">{tokenError}</Text>}
        </Stack>
      </ConfirmModal>
    </>
  );
}
