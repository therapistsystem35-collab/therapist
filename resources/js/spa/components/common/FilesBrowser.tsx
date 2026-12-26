import { useWriteLock } from '@/components/common/readOnly';
import { useRef, type ReactNode } from 'react';
import { Alert } from '@/components/common/Alert';
import { Button } from '@/components/common/Button';
import { ChevronRightIcon, FolderIcon, Icon } from '@/components/common/icons';
import { Input } from '@/components/ui/input';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { Progress } from '@/components/ui/progress';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { cn } from '@/lib/cn';
import { intlLocale } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';

/** A count in the reading locale's digits (Arabic: the panel's digits, as lib/dates/format.ts). */
function useCount(): (value: number) => string {
  const { locale } = useLocale();
  return (value) => value.toLocaleString(intlLocale(locale));
}

/*
 * The patient's "All files" browser, from the Filament global documents modal (patientDetails.css the gfiles rules):
 * a search and type pills bar, the folder tree (left, on the canvas fill) beside the selected file (right, plain),
 * and the upload footer. 60 canvas (bg-subtle), 30 surface (bg-background), 10 accent (primary,
 * primary-soft). Under 761px the panes stack, tree first (1.3fr / 1fr). Sit it in `FormModal size="files"
 * bodyFlush`.
 */

/** gfiles root, `__bar`, `__body`, `__tree-wrap`, `__preview`, `__foot`. */
export function FilesBrowser({
  toolbar,
  tree,
  preview,
  footer,
}: {
  toolbar: ReactNode;
  tree: ReactNode;
  preview: ReactNode;
  footer: ReactNode;
}) {
  return (
    <div className="flex min-h-0 flex-1 flex-col bg-background text-sm text-foreground">
      <div className="flex flex-wrap items-center gap-2 border-b border-border bg-background px-5 py-2.5">{toolbar}</div>
      <div className="grid min-h-0 flex-1 grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)] max-[760px]:grid-cols-1 max-[760px]:grid-rows-[1.3fr_1fr]">
        <div className="min-h-0 overflow-auto border-e border-border bg-subtle pt-3.5 pe-4 pb-5 ps-5 max-[760px]:border-e-0 max-[760px]:border-b">
          {tree}
        </div>
        <div className="min-h-0 overflow-auto bg-background p-5">{preview}</div>
      </div>
      <div className="flex flex-col items-stretch gap-2 border-t border-border bg-subtle px-5 py-2.5">{footer}</div>
    </div>
  );
}

/** gfiles `__search`: grows to fill the bar (160px floor), canvas fill, 10px radius, 8px / 12px padding. */
export function FilesSearchField({
  value,
  placeholder,
  label,
  onChange,
}: {
  value: string;
  placeholder: string;
  /** The accessible name (Filament "Search files"); the placeholder is only a hint. */
  label: string;
  onChange: (value: string) => void;
}) {
  return (
    <Input
      type="search"
      value={value}
      placeholder={placeholder}
      aria-label={label}
      autoComplete="off"
      onChange={(event) => onChange(event.target.value)}
      className="h-auto min-w-40 flex-[1_1_160px] rounded-[10px] border-border bg-subtle px-3 py-2 text-sm text-foreground shadow-none md:text-sm focus-visible:border-border focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary focus-visible:ring-0"
    />
  );
}

export interface FileTypePillOption<T extends string> {
  value: T;
  label: ReactNode;
}

/**
 * gfiles `__chip`: one choice out of a few, as separate rounded pills. The chosen pill has the accent outline,
 * soft accent fill and accent text, semibold. A single-choice toggle group (each pill is a radio with aria-checked).
 */
export function FileTypePills<T extends string>({
  label,
  value,
  options,
  onChange,
}: {
  label: string;
  value: T;
  options: FileTypePillOption<T>[];
  onChange: (value: T) => void;
}) {
  const { dir } = useLocale();

  return (
    <ToggleGroup
      type="single"
      dir={dir}
      aria-label={label}
      value={value}
      spacing={2}
      className="flex-wrap gap-2"
      onValueChange={(next) => {
        const picked = options.find((option) => option.value === next);
        if (picked !== undefined) onChange(picked.value);
      }}
    >
      {options.map((option) => (
        <ToggleGroupItem
          key={option.value}
          value={option.value}
          className="h-auto min-w-0 rounded-full border border-border bg-transparent px-3 py-[5px] text-sm font-normal text-muted-foreground shadow-none hover:bg-transparent hover:text-muted-foreground data-[state=on]:border-primary data-[state=on]:bg-primary-soft data-[state=on]:font-semibold data-[state=on]:text-primary"
        >
          {option.label}
        </ToggleGroupItem>
      ))}
    </ToggleGroup>
  );
}

/** gfiles `__tools`: the shown count on the start side, "Expand all · Collapse all" underlined links on the end side. */
export function FilesTreeTools({
  summary,
  expandLabel,
  collapseLabel,
  onExpand,
  onCollapse,
}: {
  summary: ReactNode;
  expandLabel: ReactNode;
  collapseLabel: ReactNode;
  onExpand: () => void;
  onCollapse: () => void;
}) {
  const link = 'cursor-pointer border-0 bg-transparent p-0 text-primary underline focus-visible:shadow-focus';

  return (
    <div className="mb-2 flex justify-between gap-2 text-[12.5px] text-muted-foreground">
      <span>{summary}</span>
      <span>
        <button type="button" className={link} onClick={onExpand}>{expandLabel}</button>
        <span aria-hidden="true"> · </span>
        <button type="button" className={link} onClick={onCollapse}>{collapseLabel}</button>
      </span>
    </div>
  );
}

/** gfiles `__tree ul > li`: 2px connector lines, an elbow at 16px, the last child's line stops at its row. */
const BRANCH = cn(
  'relative',
  "before:absolute before:-start-3.5 before:top-4 before:w-3.5 before:border-t-2 before:border-border before:content-['']",
  "after:absolute after:-start-3.5 after:top-0 after:bottom-0 after:border-s-2 after:border-border after:content-['']",
  'last:after:bottom-auto last:after:h-[17px]',
);

/** gfiles `__row`: 32px tall, 9px radius, 5px / 8px padding; hover lifts to the surface. */
const ROW = 'flex min-h-8 w-full items-center gap-2 rounded-[9px] border border-transparent px-2 py-[5px] text-start';

/** gfiles `__badge` on the canvas: a surface pill, 12px semibold muted. */
const COUNT = 'ms-auto shrink-0 rounded-full bg-background px-[9px] py-px text-xs font-semibold text-muted-foreground';

/** gfiles `__tree`: the unboxed root row (folder, title, shown count) and its groups. */
export function FilesTree({ title, count, children }: { title: ReactNode; count: number; children?: ReactNode }) {
  const formatCount = useCount();

  return (
    <ul className="m-0 list-none p-0">
      <li>
        <div className={cn(ROW, 'cursor-default text-[15px] font-bold')}>
          <span className="inline-flex shrink-0 text-primary"><Icon icon={FolderIcon} /></span>
          <span>{title}</span>
          <span className={COUNT}>{formatCount(count)}</span>
        </div>
        <ul className="m-0 list-none p-0 ps-[26px]">{children}</ul>
      </li>
    </ul>
  );
}

/** gfiles `__node`: a group (General, a case) with a chevron, folder, title, optional "Closed" pill and count. */
export function FilesTreeGroup({
  title,
  count,
  open,
  onOpenChange,
  closedLabel,
  children,
}: {
  title: ReactNode;
  count: number;
  open: boolean;
  onOpenChange: (open: boolean) => void;
  /** Set for a closed case (gfiles `__closed`). */
  closedLabel?: ReactNode;
  children?: ReactNode;
}) {
  const formatCount = useCount();

  return (
    <li className={BRANCH}>
      <button
        type="button"
        aria-expanded={open}
        onClick={() => onOpenChange(!open)}
        className={cn(ROW, 'cursor-pointer bg-transparent font-semibold text-inherit hover:bg-background focus-visible:shadow-focus')}
      >
        <span
          className={cn(
            'inline-flex shrink-0 text-muted-foreground transition-transform duration-150 motion-reduce:transition-none [&>svg]:size-3.5',
            open ? 'rotate-90' : 'rtl:rotate-180',
          )}
        >
          <Icon icon={ChevronRightIcon} />
        </span>
        <span className="inline-flex shrink-0 text-primary"><Icon icon={FolderIcon} /></span>
        <span className="min-w-0 flex-1 truncate">{title}</span>
        {closedLabel !== undefined && closedLabel !== null && closedLabel !== '' ? (
          <span className="shrink-0 rounded-full bg-muted px-2 py-px text-xs font-semibold text-muted-foreground">{closedLabel}</span>
        ) : null}
        <span className={COUNT}>{formatCount(count)}</span>
      </button>
      {open ? <ul className="m-0 list-none p-0 ps-[26px]">{children}</ul> : null}
    </li>
  );
}

/** One file under a group: wraps the file row so it hangs off the group's connector line. */
export function FilesTreeItem({ children }: { children: ReactNode }) {
  return <li className={BRANCH}>{children}</li>;
}

/** gfiles `__none` inside a group ("No files yet"), on the connector line. */
export function FilesTreeEmpty({ children }: { children: ReactNode }) {
  return <li className={cn(BRANCH, 'px-1.5 py-2 text-muted-foreground')}>{children}</li>;
}

/** gfiles `__none` under the tree (no match, loading). */
export function FilesNotice({ children }: { children: ReactNode }) {
  return <p className="px-1.5 py-2 text-muted-foreground">{children}</p>;
}

export interface FilesUploadGroup {
  value: string;
  label: string;
  /** Shown after the label in brackets: "General (2)". */
  count: number;
}

/**
 * gfiles `__foot`: errors on top, then one row — "Upload to" inline, the group select (190px floor), the primary
 * "Choose files and upload" at its natural width, and the status line pushed to the end edge; the progress track
 * spans the row while a file goes up.
 */
export function FilesUploadBar({
  id,
  label,
  groupLabel,
  group,
  groups,
  onGroupChange,
  buttonLabel,
  busy,
  busyLabel,
  progress,
  progressLabel,
  accept,
  onFiles,
  status,
  error,
}: {
  id: string;
  /** "Upload to", the visible label of the select. */
  label: ReactNode;
  /** The select's accessible name (Filament aria-label "Group"). */
  groupLabel: string;
  group: string;
  groups: FilesUploadGroup[];
  onGroupChange: (group: string) => void;
  buttonLabel: ReactNode;
  busy: boolean;
  busyLabel: ReactNode;
  /** 0–100 while `busy`. */
  progress: number;
  progressLabel: string;
  accept: string;
  /** The picked files; the input clears after each pick so the same file can go again. */
  onFiles: (files: File[]) => void;
  status: ReactNode;
  /** A refused upload's message (the Filament error banner). */
  error?: ReactNode;
}) {
  const input = useRef<HTMLInputElement>(null);
  const formatCount = useCount();
  const locked = useWriteLock(true).disabled;
  const percent = Math.max(0, Math.min(100, Math.round(progress)));

  return (
    <>
      {error !== undefined && error !== null && error !== '' ? <Alert tone="danger">{error}</Alert> : null}
      <div className="flex flex-wrap items-center gap-2">
        <label htmlFor={id} className="font-semibold text-muted-foreground">{label}</label>
        <div className="min-w-[190px]">
          <NativeSelect
            id={id}
            aria-label={groupLabel}
            value={group}
            disabled={busy}
            onChange={(event) => onGroupChange(event.target.value)}
            className="h-auto rounded-[10px] border-border bg-background py-2 ps-3 text-sm text-foreground shadow-none"
          >
            {groups.map((item) => (
              <NativeSelectOption key={item.value} value={item.value}>{`${item.label} (${formatCount(item.count)})`}</NativeSelectOption>
            ))}
          </NativeSelect>
        </div>
        <input
          ref={input}
          type="file"
          accept={accept}
          tabIndex={-1}
          aria-hidden="true"
          className="sr-only"
          disabled={busy || locked}
          onChange={(event) => {
            const files = Array.from(event.target.files ?? []);
            event.target.value = '';
            onFiles(files);
          }}
        />
        <Button writes type="button" variant="primary" busy={busy} busyLabel={busyLabel} onClick={() => input.current?.click()}>
          {buttonLabel}
        </Button>
        <output className="ms-auto text-[12.5px] text-muted-foreground">{status}</output>
      </div>
      {busy ? <Progress value={percent} aria-label={progressLabel} /> : null}
    </>
  );
}
