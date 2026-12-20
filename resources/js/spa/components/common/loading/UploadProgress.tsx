import { t } from '@/lib/i18n/t';
import type { ReactNode } from 'react';
import { Progress } from '@/components/ui/progress';
import { useT } from '@/lib/i18n/I18nProvider';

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
  uploadingLabel,
  successMessage = t('kit.loading_upload_progress.file_ready_to_upload'),
  showSuccess = true,
  children,
}: UploadProgressProps) {
  const { t } = useT();
  uploadingLabel ??= t('kit.uploading');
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
          <Progress value={percent} aria-label={t('kit.upload_progress')} />
        </div>
      )}
      {showSuccess && !uploading && percent === 100 && <div className="text-label text-success">{successMessage}</div>}
    </div>
  );
}
