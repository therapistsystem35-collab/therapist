import type { ReactNode } from 'react';
import { Button } from '@/components/common/Button';
import { FileTypeMark, type FileKind } from '@/components/common/FileTypeMark';
import { Skeleton } from '@/components/common/Skeleton';
import { Text } from '@/components/common/Text';
import { ChevronRightIcon, FolderIcon, Icon, type IconComponent } from '@/components/common/icons';
import { cn } from '@/lib/cn';

/*
 * The assessment dictionary's pieces (admin "Assessment dictionary", physio "Library"): a category tree of
 * selectable rows, folder cards for a category's subcategories, document rows, and their loading blocks.
 */

/** Two panes from 1024px: the tree on the start side, the open category beside it. One column below. */
export function LibraryLayout({ wide = false, children }: { wide?: boolean; children: ReactNode }) {
  return (
    <div className={cn('grid items-start gap-4', wide ? 'xl:grid-cols-[minmax(17rem,22rem)_minmax(0,1fr)]' : 'lg:grid-cols-[minmax(15rem,19rem)_minmax(0,1fr)]')}>
      {children}
    </div>
  );
}

/**
 * The tree's surface. `sticky` keeps it in view beside a long list and hides it below 1024px, where the page walks
 * one level at a time instead (the physio Library). Without it, it is a plain card with a heading (the admin).
 */
export function CategoryTreePanel({ label, heading, sticky = false, children }: { label: string; heading?: ReactNode; sticky?: boolean; children: ReactNode }) {
  const Tag = sticky ? 'nav' : 'section';

  return (
    <Tag
      aria-label={label}
      className={cn(
        'flex min-w-0 flex-col gap-1 rounded-xl border border-border bg-card p-2',
        sticky && 'sticky top-4 max-h-[calc(100vh-8rem)] overflow-auto max-lg:hidden',
      )}
    >
      {heading !== undefined ? <div className="px-1 pb-1">{heading}</div> : null}
      {children}
    </Tag>
  );
}

/** A level of the tree; a `nested` level is indented under its parent with a guide line. */
export function CategoryTreeList({ nested = false, children }: { nested?: boolean; children: ReactNode }) {
  return <ul className={cn('m-0 flex list-none flex-col gap-0.5 p-0', nested && 'ms-3 border-s border-border ps-2')}>{children}</ul>;
}

export function CategoryTreeItem({ children }: { children: ReactNode }) {
  return <li className="min-w-0">{children}</li>;
}

export interface CategoryTreeExpander {
  open: boolean;
  /** "Expand Neuro" / "Collapse Neuro". */
  label: string;
  onToggle: () => void;
}

/**
 * One selectable row: an optional expand chevron (or a spacer that keeps rows aligned), the icon, the name and a
 * count pill. `current` marks the open category (`aria-current`, physio) and `pressed` the active filter
 * (`aria-pressed`, admin); `trailing` holds row controls (order buttons, the ⋯ menu).
 */
export function CategoryTreeRow({
  label,
  count,
  icon,
  active = false,
  mark = 'current',
  expander,
  trailing,
  onSelect,
}: {
  label: string;
  count?: number;
  icon: IconComponent;
  active?: boolean;
  mark?: 'current' | 'pressed';
  expander?: CategoryTreeExpander | 'spacer';
  trailing?: ReactNode;
  onSelect: () => void;
}) {
  return (
    <div className="flex min-w-0 items-center gap-0.5">
      {expander === 'spacer' ? <span aria-hidden="true" className="inline-block size-8 shrink-0" /> : null}
      {expander !== undefined && expander !== 'spacer' ? (
        <span className={cn('inline-flex shrink-0 transition-transform duration-150 motion-reduce:transition-none', expander.open ? 'rotate-90' : 'rtl:rotate-180')}>
          <Button variant="ghost" size="sm" iconOnly aria-expanded={expander.open} title={expander.label} onClick={expander.onToggle} icon={<Icon icon={ChevronRightIcon} />}>
            {expander.label}
          </Button>
        </span>
      ) : null}
      <button
        type="button"
        onClick={onSelect}
        aria-current={mark === 'current' && active ? 'page' : undefined}
        aria-pressed={mark === 'pressed' ? active : undefined}
        className={cn(
          'flex min-h-9 w-full min-w-0 items-center gap-2 rounded-lg px-2 py-1.5 text-start text-sm text-foreground hover:bg-subtle focus-visible:shadow-focus focus-visible:outline-none',
          active && 'bg-primary-soft text-primary hover:bg-primary-soft',
        )}
      >
        <Icon icon={icon} />
        <span className="min-w-0 flex-1 truncate" title={label}>{label}</span>
        {count !== undefined ? <span className="ms-auto shrink-0 rounded-full bg-subtle px-2 py-px text-xs font-semibold text-muted-foreground">{count}</span> : null}
      </button>
      {trailing}
    </div>
  );
}

/** A category's subcategories as cards: one column on phones, two from 640px, three from 1280px. */
export function FolderCardGrid({ label, children }: { label: string; children: ReactNode }) {
  return <ul aria-label={label} className="m-0 grid list-none gap-2 p-0 sm:grid-cols-2 xl:grid-cols-3">{children}</ul>;
}

/** Opens a subcategory: a folder, its name, a line under it (the document count) and a chevron. */
export function FolderCard({ title, meta, onOpen }: { title: string; meta: ReactNode; onOpen: () => void }) {
  return (
    <li className="min-w-0">
      <button
        type="button"
        onClick={onOpen}
        className="flex min-h-14 w-full min-w-0 items-center gap-3 rounded-xl border border-border bg-card px-3 py-2 text-start transition-colors hover:border-primary/40 hover:bg-subtle focus-visible:shadow-focus focus-visible:outline-none"
      >
        <span className="inline-flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-soft text-primary"><Icon icon={FolderIcon} /></span>
        <span className="flex min-w-0 flex-1 flex-col">
          <Text as="span" weight="semibold" truncate title={title}>{title}</Text>
          <Text as="span" size="caption" tone="muted">{meta}</Text>
        </span>
        <span className="inline-flex shrink-0 text-muted-foreground rtl:rotate-180"><Icon icon={ChevronRightIcon} /></span>
      </button>
    </li>
  );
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

/** Shown below 1024px only (the phone's back button; the tree takes its place on a large screen). */
export function BelowLargeOnly({ children }: { children: ReactNode }) {
  return <div className="lg:hidden">{children}</div>;
}

/** Loading block for a list of rows; `tree` also draws the tree pane (hidden below 1024px). */
export function LibrarySkeleton({ tree = false }: { tree?: boolean }) {
  const rows = (
    <div aria-busy="true" className="flex flex-col gap-3 rounded-xl border border-border bg-card p-4">
      <Skeleton width="lg" />
      <Skeleton width="md" />
      <Skeleton width="lg" />
      <Skeleton width="sm" />
    </div>
  );

  if (!tree) return rows;

  return (
    <LibraryLayout>
      <div aria-busy="true" className="flex flex-col gap-3 rounded-xl border border-border bg-card p-4 max-lg:hidden">
        <Skeleton width="lg" />
        <Skeleton width="md" />
        <Skeleton width="md" />
        <Skeleton width="sm" />
      </div>
      {rows}
    </LibraryLayout>
  );
}
