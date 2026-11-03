import type { ReactNode } from 'react';
import { Progress } from '@/components/ui/progress';

export interface UploadProgressProps {
  uploading: boolean;
  progress: number;
  uploadingLabel?: ReactNode;
  successMessage?: ReactNode;
  showSuccess?: boolean;
  children?: ReactNode;
}

/** File-input progress. Feed `progress` from the upload event, 0–100. */
export function UploadProgress({
  uploading,
  progress,
  uploadingLabel = 'Uploading…',
  successMessage = '✓ File ready to upload',
  showSuccess = true,
  children,
}: UploadProgressProps) {
  const percent = Math.max(0, Math.min(100, Math.round(progress)));

  return (
    <div className="flex flex-col gap-2">
      {children}
      {uploading && (
        <div className="flex flex-col gap-1">
          <div className="flex items-center justify-between text-label text-muted-foreground">
            <p>{uploadingLabel}</p>
            <p>{`${percent}%`}</p>
          </div>
          <Progress value={percent} aria-label="Upload progress" />
        </div>
      )}
      {showSuccess && !uploading && percent === 100 && <div className="text-label text-success">{successMessage}</div>}
    </div>
  );
}
