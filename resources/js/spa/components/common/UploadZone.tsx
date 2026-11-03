import { UploadIcon } from './icons';
import { useId, useState } from 'react';
import { Meter } from './Meter';
import { useT } from '@/lib/i18n/I18nProvider';

/**
 * Drop target. Props: onUpload, accept, progress (0–100 while a file is transferring).
 */
export function UploadZone({
  onUpload,
  accept,
  progress,
}: {
  onUpload: (files: File[]) => void;
  accept?: string;
  progress?: number;
}) {
  const { t } = useT();
  const inputId = useId();
  const [dragging, setDragging] = useState(false);
  const percent = progress === undefined ? null : Math.max(0, Math.min(100, Math.round(progress)));

  const take = (list: FileList | null) => {
    if (list === null || list.length === 0) {
      return;
    }
    onUpload(Array.from(list));
  };

  return (
    <div className="grid gap-2">
      <label
        htmlFor={inputId}
        onDragEnter={(event) => {
          event.preventDefault();
          setDragging(true);
        }}
        onDragOver={(event) => {
          event.preventDefault();
          setDragging(true);
        }}
        onDragLeave={() => setDragging(false)}
        onDrop={(event) => {
          event.preventDefault();
          setDragging(false);
          take(event.dataTransfer.files);
        }}
        className={
          dragging
            ? 'grid cursor-pointer justify-items-center gap-1 rounded-lg border border-dashed border-primary bg-primary/5 px-4 py-8 text-center focus-within:shadow-focus'
            : 'grid cursor-pointer justify-items-center gap-1 rounded-lg border border-dashed border-border bg-card px-4 py-8 text-center focus-within:border-primary focus-within:shadow-focus'
        }
      >
        <UploadIcon className="size-6 text-muted-foreground" aria-hidden="true" />
        <span className="text-sm font-medium">{t('kit.upload_title')}</span>
        <span className="text-sm text-muted-foreground">{t('kit.upload_hint')}</span>
        <input
          id={inputId}
          type="file"
          multiple
          accept={accept}
          className="sr-only"
          onChange={(event) => {
            take(event.target.files);
            event.target.value = '';
          }}
        />
      </label>
      {percent !== null ? (
        <div className="grid gap-1">
          <p className="text-label text-muted-foreground">{t('kit.uploading_percent', { percent })}</p>
          <Meter value={percent} label={t('kit.upload_progress')} />
        </div>
      ) : null}
    </div>
  );
}
