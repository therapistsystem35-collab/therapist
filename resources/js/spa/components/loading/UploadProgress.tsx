import type { ReactNode } from 'react';
import { cn } from '../../lib/cn';

/**
 * UploadProgress — React port of resources/views/components/loading/upload-progress.blade.php.
 * Wraps the file input; feed it from axios `onUploadProgress`
 * (Math.round(event.loaded / event.total * 100)).
 *
 *   div.tl-loading-upload
 *     {children}
 *     div.tl-loading-upload-panel   (while uploading) > .tl-loading-upload__status (label + %) + .tl-loading-upload__track > .tl-loading-upload__fill (width %)
 *     div.tl-loading-upload__success (done at 100%, when showSuccess)
 */
export interface UploadProgressProps {
  uploading: boolean;
  /** 0–100 */
  progress: number;
  uploadingLabel?: ReactNode;
  successMessage?: ReactNode;
  showSuccess?: boolean;
  className?: string;
  children?: ReactNode;
}

export function UploadProgress({
  uploading,
  progress,
  uploadingLabel = 'Uploading…',
  successMessage = '✓ File ready to upload',
  showSuccess = true,
  className,
  children,
}: UploadProgressProps) {
  const percent = Math.max(0, Math.min(100, Math.round(progress)));

  return (
    <div className={cn('tl-loading-upload', className)}>
      {children}
      {uploading && (
        <div className="tl-loading-upload-panel">
          <div className="tl-loading-upload__status">
            <p className="tl-loading-upload__label">{uploadingLabel}</p>
            <p className="tl-loading-upload__percent">{`${percent}%`}</p>
          </div>
          <div className="tl-loading-upload__track">
            <div className="tl-loading-upload__fill" style={{ width: `${percent}%` }} />
          </div>
        </div>
      )}
      {showSuccess && !uploading && percent === 100 && <div className="tl-loading-upload__success">{successMessage}</div>}
    </div>
  );
}
