import type { ReactNode } from 'react';
import { FileTypeMark, type FileKind } from '@/components/common/FileTypeMark';
import { Skeleton } from '@/components/common/Skeleton';
import { Text } from '@/components/common/Text';
import { ChevronRightIcon, FolderIcon, Icon } from '@/components/common/icons';

/*
 * The assessment dictionary's explorer pieces (admin "Assessment dictionary", physio "Library"): the top-level
 * categories are tabs; inside one, folder cards open the subcategories and document rows list the files.
 */

/** A category's subcategories as cards: one column on phones, two from 640px, three from 1280px. */
export function FolderCardGrid({ label, children }: { label: string; children: ReactNode }) {
  return <ul aria-label={label} className="m-0 grid list-none gap-2 p-0 sm:grid-cols-2 xl:grid-cols-3">{children}</ul>;
}

/**
 * A folder (subcategory) card: the folder, its name and a line under it (what it holds). The card opens the folder;
 * `actions` (an admin's ⋯ menu) sit inside the card's frame but outside the open button.
 */
export function FolderCard({ title, meta, onOpen, actions }: { title: string; meta: ReactNode; onOpen: () => void; actions?: ReactNode }) {
  return (
    <li className="flex min-w-0 items-center gap-1 rounded-xl border border-border bg-card pe-1 transition-colors hover:border-primary/40 hover:bg-subtle">
      <button
        type="button"
        onClick={onOpen}
        className="flex min-h-16 min-w-0 flex-1 items-center gap-3 rounded-xl px-3 py-2 text-start focus-visible:shadow-focus focus-visible:outline-none"
      >
        <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary-soft text-primary"><Icon icon={FolderIcon} /></span>
        <span className="flex min-w-0 flex-1 flex-col">
          <Text as="span" weight="semibold" truncate title={title}>{title}</Text>
          <Text as="span" size="caption" tone="muted">{meta}</Text>
        </span>
        {actions === undefined ? <span className="inline-flex shrink-0 text-muted-foreground rtl:rotate-180"><Icon icon={ChevronRightIcon} /></span> : null}
      </button>
      {actions}
    </li>
  );
}

/** The explorer's bar above a folder's content: where you are (breadcrumb, back) on the start side, actions on the end. */
export function FolderToolbar({ trail, actions }: { trail: ReactNode; actions?: ReactNode }) {
  return (
    <div className="flex flex-wrap items-center justify-between gap-2">
      <div className="flex min-w-0 flex-wrap items-center gap-2">{trail}</div>
      {actions !== undefined && actions !== null ? <div className="flex flex-wrap items-center gap-2">{actions}</div> : null}
    </div>
  );
}

/** A small heading over a part of the folder (its folders, its documents). */
export function FolderSectionLabel({ children }: { children: ReactNode }) {
  return <Text as="h3" size="caption" tone="muted" weight="semibold">{children}</Text>;
}

export function DocumentRowList({ label, children }: { label: string; children: ReactNode }) {
  return <ul aria-label={label} className="m-0 flex list-none flex-col gap-2 p-0">{children}</ul>;
}

/** A document: its type mark, title, optional description (three lines at most), a meta line and the actions. */
export function DocumentRow({ kind, title, description, meta, actions }: { kind: FileKind; title: string; description?: string | null; meta: ReactNode; actions: ReactNode }) {
  return (
    <li className="flex flex-col gap-3 rounded-xl border border-border bg-card p-3 sm:flex-row sm:items-center">
      <div className="flex min-w-0 flex-1 items-start gap-3">
        <FileTypeMark kind={kind} />
        <div className="flex min-w-0 flex-1 flex-col gap-0.5">
          <Text weight="semibold" truncate title={title}>{title}</Text>
          {description ? <Text size="label" tone="muted" clamp>{description}</Text> : null}
          <Text size="caption" tone="muted">{meta}</Text>
        </div>
      </div>
      <div className="flex shrink-0 flex-wrap items-center gap-2 max-sm:ps-11">{actions}</div>
    </li>
  );
}

/** A table cell for a document: the type mark beside its title and file name. */
export function DocumentCell({ kind, title, fileName }: { kind: FileKind; title: string; fileName: string }) {
  return (
    <span className="flex min-w-0 items-center gap-3">
      <FileTypeMark kind={kind} />
      <span className="flex min-w-0 flex-col">
        <Text as="span" weight="medium" truncate title={title}>{title}</Text>
        <Text as="span" size="caption" tone="muted" truncate title={fileName}>{fileName}</Text>
      </span>
    </span>
  );
}

/** Loading block for a folder: a row of card placeholders, then list rows. */
export function LibrarySkeleton() {
  return (
    <div aria-busy="true" className="flex flex-col gap-3 rounded-xl border border-border bg-card p-4">
      <Skeleton width="lg" />
      <Skeleton width="md" />
      <Skeleton width="lg" />
      <Skeleton width="sm" />
    </div>
  );
}
