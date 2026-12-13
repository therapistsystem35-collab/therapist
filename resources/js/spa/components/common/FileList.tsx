import { Button } from './Button';
import { IconButton } from './IconButton';
import { FileIcon, XIcon } from './icons';
import type { ReactNode } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';

export interface FileListItem {
  id: string;
  name: string;
  meta?: ReactNode;
  href?: string;
  /** Opens `href` in a new tab. */
  newTab?: boolean;
  onRemove?: () => void;
}

/**
 * Files already stored. Props: files. Remove lives on each item. `removeLabel` names each remove button ("Remove attachment <name>")
 * and gives it the 44px hit area and a tooltip (an IconButton); default: the plain "Remove <name>" button.
 */
export function FileList({ files, removeLabel }: { files: FileListItem[]; removeLabel?: (name: string) => string }) {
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
              <a href={file.href} {...(file.newTab ? { target: '_blank', rel: 'noopener noreferrer' } : {})} className="truncate font-medium text-primary underline-offset-2 hover:underline">
                {file.name}
              </a>
            ) : (
              <p className="truncate font-medium" title={file.name}>
                {file.name}
              </p>
            )}
            {file.meta !== undefined && file.meta !== null && file.meta !== '' ? <p className="truncate text-sm text-muted-foreground">{file.meta}</p> : null}
          </div>
          {file.onRemove !== undefined && removeLabel !== undefined ? (
            <IconButton label={removeLabel(file.name)} icon={<XIcon aria-hidden="true" />} onClick={file.onRemove} writes />
          ) : file.onRemove !== undefined ? (
            <Button writes variant="ghost" iconOnly onClick={file.onRemove} icon={<XIcon aria-hidden="true" />}>
              {t('kit.file_list.remove_name', { name: file.name })}
            </Button>
          ) : null}
        </li>
      ))}
    </ul>
  );
}
