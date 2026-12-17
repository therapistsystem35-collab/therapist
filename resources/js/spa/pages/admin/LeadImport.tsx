import { FormModal } from '@/components/common/modal/FormModal';
import { SoftButton } from '@/components/common/SoftButton';
import { useConfirmLeadImport, usePreviewLeadImport, type LeadImportPreview, type LeadImportRow } from '@/lib/api/admin/leads';
import { axiosFieldErrors, axiosMessage } from '@/lib/api/errors';
import { formatCount, plural } from './leads/leadFormat';

type PreviewRow = LeadImportRow & { reason?: string };

const GROUPS = [
  { key: 'new', count: 'new', title: 'New', hint: 'Will be added as Not contacted.' },
  { key: 'duplicates', count: 'duplicate', title: 'Duplicates', hint: 'Skipped. Empty fields on the existing lead are filled in.' },
  { key: 'already_therapist', count: 'already_therapist', title: 'Already a therapist', hint: 'Skipped. This phone or email belongs to a therapist account.' },
  { key: 'invalid', count: 'invalid', title: 'Invalid', hint: 'Skipped. Fix the row in the file and import it again.' },
] as const;

const refusal = (error: unknown) => (error === null ? null : Object.values(axiosFieldErrors(error))[0] ?? axiosMessage(error));

/**
 * Import of the weekly lead workbook, in one modal: choosing a file previews it at once, confirming makes the server
 * read its kept copy again and save, then the result shows in the same modal.
 */
export function LeadImport({ open, onClose, onImported, sheet, maxKb }: { open: boolean; onClose: () => void; onImported: () => void; sheet: string; maxKb: number }) {
  const upload = usePreviewLeadImport();
  const confirm = useConfirmLeadImport();
  const result = confirm.data;
  const preview = confirm.isError ? undefined : upload.data;
  const error = refusal(confirm.error) ?? refusal(upload.error);

  const reset = () => {
    upload.reset();
    confirm.reset();
  };
  const close = () => {
    if (confirm.isPending) return;
    reset();
    onClose();
  };
  const run = () => {
    if (preview === undefined) return;
    confirm.mutate({ token: preview.token, file_name: preview.file_name }, { onSuccess: onImported });
  };

  return (
    <FormModal
      title="Import leads"
      subtitle={`Upload an .xlsx lead file. The ${sheet} sheet is read if present, otherwise the sheet with lead columns.`}
      dialogId="import-leads-modal"
      open={open}
      onClose={close}
      locked={confirm.isPending}
      frame="physio"
      confirmDiscard={false}
      contentClassName="sm:max-w-[44rem]"
      footer={result !== undefined ? (
        <SoftButton tone="primary" size="modal" onClick={close}>Done</SoftButton>
      ) : (
        <>
          <SoftButton tone="neutral" size="modal" disabled={confirm.isPending} onClick={close}>Cancel</SoftButton>
          {preview === undefined ? null : (
            <>
              <SoftButton tone="neutral" size="modal" disabled={confirm.isPending} onClick={reset}>Choose another file</SoftButton>
              <SoftButton
                writes
                tone="primary"
                size="modal"
                busy={confirm.isPending}
                busyLabel="Importing…"
                disabled={preview.counts.new === 0 && preview.counts.duplicate === 0}
                onClick={run}
              >
                {`Import ${formatCount(preview.counts.new)} new ${plural(preview.counts.new, 'lead')}`}
              </SoftButton>
            </>
          )}
        </>
      )}
    >
      <div className="leads-modal">
        <div className="tm-form-body">
          <section className="tm-section leads-page__import">
            <div aria-live="polite" role="status">
              {result !== undefined ? (
                <section className="leads-page__import-result" aria-labelledby="leads-import-result-title">
                  <h3 id="leads-import-result-title" className="tm-section__title">Import finished</h3>
                  <p className="leads-page__import-file">{result.file_name} (batch {result.batch})</p>
                  <Counts
                    items={[
                      ['Created', result.counts.created],
                      ['Existing leads filled in', result.counts.filled],
                      ['Skipped duplicates', result.counts.skipped_duplicates],
                      ['Skipped, already a therapist', result.counts.skipped_already_therapist],
                      ['Invalid rows', result.counts.invalid],
                    ]}
                  />
                </section>
              ) : error !== null ? (
                <p className="leads-page__import-error" role="alert">{error}</p>
              ) : null}
            </div>

            {result === undefined && preview === undefined ? (
              <div className="tm-field tm-field--full">
                <label htmlFor="leads-import-file" className="tm-label">
                  Lead file <span className="tm-hint">.xlsx, up to {formatCount(maxKb)} KB</span>
                </label>
                <input
                  id="leads-import-file"
                  type="file"
                  className="tm-input leads-page__file-input"
                  accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                  onChange={(event) => {
                    const file = event.target.files?.[0];
                    // The same file can be chosen again after a refusal.
                    event.target.value = '';
                    if (file === undefined) return;
                    confirm.reset();
                    upload.mutate(file);
                  }}
                />
                {upload.isPending ? <p className="leads-page__import-progress">Reading the file…</p> : null}
              </div>
            ) : null}

            {result === undefined && preview !== undefined ? <Preview preview={preview} /> : null}
          </section>
        </div>
      </div>
    </FormModal>
  );
}

function Counts({ items }: { items: [string, number, string?][] }) {
  return (
    <dl className="leads-page__import-counts">
      {items.map(([label, value, className]) => (
        <div key={label} className={className}>
          <dt>{label}</dt>
          <dd>{formatCount(value)}</dd>
        </div>
      ))}
    </dl>
  );
}

function Preview({ preview }: { preview: LeadImportPreview }) {
  const total = preview.counts.total;

  return (
    <section className="leads-page__import-preview" aria-labelledby="leads-import-preview-title">
      <h3 id="leads-import-preview-title" className="tm-section__title">Preview</h3>
      <p className="leads-page__import-file">
        {preview.file_name}: {formatCount(total)} {plural(total, 'row')} read. Batch {preview.batch}.
      </p>
      <Counts items={GROUPS.map((group) => [group.title, preview.counts[group.count], `leads-page__import-count--${group.key}`])} />

      {GROUPS.map((group) => {
        const count = preview.counts[group.count];
        const rows: PreviewRow[] = preview[group.key];
        return count > 0 ? (
          <details key={group.key} className="leads-page__import-group" open={group.key === 'new' || group.key === 'invalid'}>
            <summary>
              {group.title} ({formatCount(count)}) <span className="leads-page__import-hint">{group.hint}</span>
            </summary>
            <ul className="leads-page__import-rows">
              {rows.map((row) => {
                const contact = row.phone || (row.instagram_handle !== '' ? `@${row.instagram_handle}` : row.email);
                return (
                  <li key={row.row}>
                    <span className="leads-page__import-row-number">Row {row.row}</span>
                    <span className="leads-page__import-row-name">{row.name || 'No name'}</span>
                    {contact !== '' ? <span className="leads-page__import-row-contact">{contact}</span> : null}
                    {row.reason ? <span className="leads-page__import-row-reason">{row.reason}</span> : null}
                  </li>
                );
              })}
            </ul>
            {count > rows.length ? <p className="leads-page__import-more">Showing the first {formatCount(rows.length)} of {formatCount(count)}.</p> : null}
          </details>
        ) : null;
      })}

      {preview.warning_count > 0 ? (
        <details className="leads-page__import-group leads-page__import-group--warnings" open>
          <summary>
            Imported with a field left out ({formatCount(preview.warning_count)}){' '}
            <span className="leads-page__import-hint">These rows are added. Check the note below for what was changed or left out.</span>
          </summary>
          <ul className="leads-page__import-rows">
            {preview.warnings.map((row) => (
              <li key={row.row}>
                <span className="leads-page__import-row-number">Row {row.row}</span>
                <span className="leads-page__import-row-name">{row.name || 'No name'}</span>
                {row.warnings.map((warning) => <span key={warning} className="leads-page__import-row-reason">{warning}</span>)}
              </li>
            ))}
          </ul>
        </details>
      ) : null}
    </section>
  );
}
