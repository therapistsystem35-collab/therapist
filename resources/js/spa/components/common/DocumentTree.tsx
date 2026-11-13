import type { ReactNode } from 'react';
import { Button } from '@/components/common/Button';
import { FileTypeMark, type FileKind } from '@/components/common/FileTypeMark';
import { ChevronDownIcon, ChevronRightIcon, DownloadIcon, FolderIcon, Icon, Trash2Icon } from '@/components/common/icons';
import { cn } from '@/lib/cn';

/** Bordered left pane for the patient documents browser. */
export function DocumentTree({
  title,
  countLabel,
  actions,
  children,
}: {
  title: ReactNode;
  countLabel?: ReactNode;
  actions?: ReactNode;
  children?: ReactNode;
}) {
  return (
    <div className="flex max-h-[min(32rem,calc(90vh-18rem))] min-h-80 flex-col overflow-hidden rounded-lg border border-border bg-card">
      <div className="flex shrink-0 items-center justify-between gap-2 border-b border-border bg-primary/5 px-3 py-2.5">
        <div className="flex min-w-0 items-center gap-2">
          <span className="inline-flex size-8 shrink-0 items-center justify-center rounded-md bg-primary/12 text-primary">
            <Icon icon={FolderIcon} />
          </span>
          <div className="min-w-0">
            <p className="truncate text-sm font-semibold text-foreground">{title}</p>
            {countLabel !== undefined && countLabel !== null && countLabel !== '' ? (
              <p className="truncate text-label text-muted-foreground">{countLabel}</p>
            ) : null}
          </div>
        </div>
        {actions !== undefined && actions !== null ? <div className="flex shrink-0 items-center gap-1">{actions}</div> : null}
      </div>
      <div className="min-h-0 flex-1 space-y-1 overflow-y-auto p-2">{children}</div>
    </div>
  );
}

/** One folder in the tree (General, a case). */
export function DocumentTreeFolder({
  title,
  count,
  open,
  onOpenChange,
  children,
}: {
  title: ReactNode;
  count: number;
  open: boolean;
  onOpenChange: (open: boolean) => void;
  children?: ReactNode;
}) {
  return (
    <div className="rounded-md">
      <button
        type="button"
        aria-expanded={open}
        onClick={() => onOpenChange(!open)}
        className="flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-start text-sm font-medium text-foreground hover:bg-accent focus-visible:shadow-focus"
      >
        <Icon icon={open ? ChevronDownIcon : ChevronRightIcon} size="sm" />
        <span className="inline-flex size-6 shrink-0 items-center justify-center rounded-sm bg-primary/10 text-primary">
          <Icon icon={FolderIcon} size="sm" />
        </span>
        <span className="min-w-0 flex-1 truncate">{title}</span>
        <span className="rounded-full bg-muted px-2 py-0.5 text-label text-muted-foreground">{count}</span>
      </button>
      {open ? <div className="ms-4 space-y-1 border-s border-border ps-2 pt-1">{children}</div> : null}
    </div>
  );
}

/** Selectable file row with type color, date, and download/delete. */
export function DocumentTreeFile({
  name,
  date,
  kind,
  selected = false,
  canDelete = false,
  onSelect,
  onDownload,
  onDelete,
  downloadLabel,
  deleteLabel,
}: {
  name: string;
  date: string;
  kind: FileKind;
  selected?: boolean;
  canDelete?: boolean;
  onSelect: () => void;
  onDownload: () => void;
  onDelete?: () => void;
  downloadLabel: string;
  deleteLabel: string;
}) {
  return (
    <div
      className={cn(
        'flex items-center gap-1 rounded-md border px-1.5 py-1',
        selected ? 'border-primary bg-primary/10' : 'border-transparent hover:bg-accent/60',
      )}
    >
      <button
        type="button"
        onClick={onSelect}
        aria-pressed={selected ? 'true' : 'false'}
        className="flex min-w-0 flex-1 items-center gap-2 rounded-sm px-1 py-1 text-start focus-visible:shadow-focus"
      >
        <FileTypeMark kind={kind} size="sm" />
        <span className="min-w-0 flex-1">
          <span className="block truncate text-sm font-medium text-foreground">{name}</span>
          <span className="block truncate text-label text-muted-foreground">{date}</span>
        </span>
      </button>
      <div className="flex shrink-0 items-center">
        <Button
          variant="ghost"
          size="sm"
          iconOnly
          type="button"
          aria-label={downloadLabel}
          title={downloadLabel}
          onClick={onDownload}
          icon={<Icon icon={DownloadIcon} />}
        >
          {downloadLabel}
        </Button>
        {canDelete && onDelete ? (
          <Button
            variant="danger"
            size="sm"
            iconOnly
            type="button"
            aria-label={deleteLabel}
            title={deleteLabel}
            onClick={onDelete}
            icon={<Icon icon={Trash2Icon} />}
          >
            {deleteLabel}
          </Button>
        ) : null}
      </div>
    </div>
  );
}
