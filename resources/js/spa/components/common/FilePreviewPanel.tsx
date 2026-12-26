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
  framed = true,
}: {
  kind?: FileKind;
  name?: string;
  path?: ReactNode;
  details?: DescriptionItem[];
  actions?: ReactNode;
  emptyTitle: ReactNode;
  emptyDescription?: ReactNode;
  /**
   * Default true (unchanged): a bordered card, and an icon empty state. `false` is the Filament files modal's plain
   * pane (gfiles `__preview-empty`): no frame, and a centred muted title and line, 60px from the top.
   */
  framed?: boolean;
}) {
  if ((!kind || !name) && !framed) {
    return (
      <div className="grid gap-1 px-2.5 py-15 text-center text-muted-foreground">
        <strong>{emptyTitle}</strong>
        {emptyDescription !== undefined && emptyDescription !== null && emptyDescription !== '' ? <span>{emptyDescription}</span> : null}
      </div>
    );
  }

  if (!kind || !name) {
    return (
      <div className="flex items-center justify-center rounded-lg border border-border bg-card p-6">
        <EmptyState title={emptyTitle} description={emptyDescription} icon={FileTextIcon} size="compact" />
      </div>
    );
  }

  return (
    <div className={framed ? 'flex flex-col gap-4 rounded-lg border border-border bg-card p-4' : 'flex flex-col gap-4'}>
      <div className="flex min-h-44 items-center justify-center rounded-lg bg-primary/5">
        <FileTypeMark kind={kind} size="lg" showLabel />
      </div>
      <div className="min-w-0">
        <h3 className="truncate text-base font-semibold text-foreground" title={name}>{name}</h3>
        {path !== undefined && path !== null && path !== '' ? (
          <p className="mt-1 truncate text-sm text-muted-foreground">{path}</p>
        ) : null}
      </div>
      {details !== undefined && details.length > 0 ? <DescriptionList columns={3} items={details} /> : null}
      {actions !== undefined && actions !== null ? <div className="flex flex-wrap gap-2">{actions}</div> : null}
    </div>
  );
}
