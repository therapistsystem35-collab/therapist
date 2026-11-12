import type { ReactNode } from 'react';
import { DescriptionList, type DescriptionItem } from '@/components/common/DescriptionList';
import { FileTypeMark, type FileKind } from '@/components/common/FileTypeMark';
import { EmptyState } from '@/components/common/EmptyState';
import { FileTextIcon } from '@/components/common/icons';

/** Right-hand details pane for a selected document (preview hero + meta + actions). */
export function FilePreviewPanel({
  kind,
  name,
  path,
  details,
  actions,
  emptyTitle,
  emptyDescription,
}: {
  kind?: FileKind;
  name?: string;
  path?: ReactNode;
  details?: DescriptionItem[];
  actions?: ReactNode;
  emptyTitle: ReactNode;
  emptyDescription?: ReactNode;
}) {
  if (!kind || !name) {
    return (
      <div className="flex min-h-80 items-center justify-center rounded-lg border border-border bg-card p-4">
        <EmptyState title={emptyTitle} description={emptyDescription} icon={FileTextIcon} size="compact" />
      </div>
    );
  }

  return (
    <div className="flex min-h-80 flex-col gap-4 rounded-lg border border-border bg-card p-4">
      <div className="flex min-h-44 items-center justify-center rounded-lg bg-primary/5">
        <FileTypeMark kind={kind} size="lg" showLabel />
      </div>
      <div className="min-w-0">
        <h3 className="truncate text-base font-semibold text-foreground" title={name}>{name}</h3>
        {path !== undefined && path !== null && path !== '' ? (
          <p className="mt-1 truncate text-sm text-muted-foreground">{path}</p>
        ) : null}
      </div>
      {details !== undefined && details.length > 0 ? <DescriptionList columns={1} items={details} /> : null}
      {actions !== undefined && actions !== null ? <div className="mt-auto flex flex-wrap gap-2">{actions}</div> : null}
    </div>
  );
}
