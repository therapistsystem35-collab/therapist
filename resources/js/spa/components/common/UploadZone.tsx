import { ArrowUpTrayIcon } from './icons';
import { useId, useState } from 'react';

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
  const inputId = useId();
  const [dragging, setDragging] = useState(false);
  const percent = progress === undefined ? null : Math.max(0, Math.min(100, Math.round(progress)));
  const width = percent === null ? '0%' : `${percent}%`;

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
            ? 'grid cursor-pointer justify-items-center gap-1 rounded-card border border-dashed border-primary bg-primary/5 px-4 py-8 text-center focus-within:shadow-focus'
            : 'grid cursor-pointer justify-items-center gap-1 rounded-card border border-dashed border-border bg-surface px-4 py-8 text-center focus-within:border-primary focus-within:shadow-focus'
        }
      >
        <ArrowUpTrayIcon className="size-6 text-muted-foreground" aria-hidden="true" />
        <span className="text-sm font-medium">Upload a file</span>
        <span className="text-sm text-muted-foreground">Drop it here, or choose a file</span>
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
          <p className="text-label text-muted-foreground">Uploading {percent}%</p>
          <div className="h-1.5 overflow-hidden rounded-full bg-border">
            <div role="progressbar" aria-valuenow={percent} aria-valuemin={0} aria-valuemax={100} className="h-full rounded-full bg-primary" style={{ width }} />
          </div>
        </div>
      ) : null}
    </div>
  );
}
