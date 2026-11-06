import { FileIcon, XIcon } from './icons';
import type { ReactNode } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';

export interface FileListItem {
  id: string;
  name: string;
  meta?: ReactNode;
  href?: string;
  onRemove?: () => void;
}

/** Files already stored. Props: files. Remove lives on each item. */
export function FileList({ files }: { files: FileListItem[] }) {
  const { t } = useT();
  if (files.length === 0) {
    return <p className="text-sm text-muted-foreground">{t('kit.no_files')}</p>;
  }

  return (
    <ul className="divide-y divide-border overflow-hidden rounded-lg border border-border bg-card">
      {files.map((file) => (
        <li key={file.id} className="flex items-center gap-3 px-4 py-3">
          <FileIcon className="size-5 shrink-0 text-muted-foreground" aria-hidden="true" />
          <div className="grid min-w-0 flex-1 gap-0.5">
            {file.href !== undefined && file.href !== '' ? (
              <a href={file.href} className="truncate font-medium text-primary underline-offset-2 hover:underline">
                {file.name}
              </a>
            ) : (
              <p className="truncate font-medium" title={file.name}>
                {file.name}
              </p>
            )}
            {file.meta !== undefined && file.meta !== null && file.meta !== '' ? <p className="truncate text-sm text-muted-foreground">{file.meta}</p> : null}
          </div>
          {file.onRemove !== undefined ? (
            <button
              type="button"
              onClick={file.onRemove}
              aria-label={t('kit.file_list.remove_name', { name: file.name })}
              className="inline-flex size-10 shrink-0 items-center justify-center rounded-md text-muted-foreground hover:bg-destructive/10 hover:text-destructive focus-visible:shadow-focus"
            >
              <XIcon className="size-5" aria-hidden="true" />
            </button>
          ) : null}
        </li>
      ))}
    </ul>
  );
}
