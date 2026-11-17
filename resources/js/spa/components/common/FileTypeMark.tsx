import { FileIcon, FileTextIcon, Icon, type IconComponent } from '@/components/common/icons';
import { t } from '@/lib/i18n/t';

export type FileKind = 'PDF' | 'Image' | 'File' | 'Video' | 'Docs';

const BOX_TONE: Record<FileKind, string> = {
  PDF: 'bg-destructive/10 text-destructive',
  Image: 'bg-primary/12 text-primary',
  File: 'bg-muted text-muted-foreground',
  Video: 'bg-warning/10 text-warning-soft-foreground',
  Docs: 'bg-success/10 text-success-soft-foreground',
};

const LABEL_TONE: Record<FileKind, string> = {
  PDF: 'text-destructive',
  Image: 'text-primary',
  File: 'text-muted-foreground',
  Video: 'text-warning-soft-foreground',
  Docs: 'text-success-soft-foreground',
};

const GLYPH: Record<FileKind, IconComponent> = {
  PDF: FileTextIcon,
  Image: FileIcon,
  File: FileIcon,
  Video: FileIcon,
  Docs: FileTextIcon,
};

const BOX = {
  sm: 'size-8 rounded-md',
  lg: 'size-20 rounded-xl',
} as const;

const ICON = {
  sm: 'sm' as const,
  lg: 'lg' as const,
};

/** The kind's visible name in the app locale ("PDF", "Image" / "صورة", …). */
export function fileKindLabel(kind: FileKind): string {
  return t(`kit.file_type_mark.${kind.toLowerCase()}`);
}

/** Colored file-type mark (PDF rose, image primary, …). `lg` is the preview hero. */
export function FileTypeMark({
  kind,
  size = 'sm',
  showLabel = false,
}: {
  kind: FileKind;
  size?: 'sm' | 'lg';
  showLabel?: boolean;
}) {
  return (
    <span className={`inline-flex flex-col items-center gap-2 ${size === 'lg' ? '' : 'shrink-0'}`}>
      <span className={`inline-flex items-center justify-center ${BOX[size]} ${BOX_TONE[kind]}`}>
        <Icon icon={GLYPH[kind]} size={ICON[size]} />
      </span>
      {showLabel ? <span className={`text-sm font-semibold ${LABEL_TONE[kind]}`}>{fileKindLabel(kind)}</span> : null}
    </span>
  );
}

export function fileKindFromName(name: string): FileKind {
  const lower = name.toLowerCase();
  if (lower.endsWith('.pdf')) return 'PDF';
  if (/\.(jpe?g|png|webp|gif)$/.test(lower)) return 'Image';
  if (/\.(mp4|mov|webm|avi)$/.test(lower)) return 'Video';
  if (/\.(docx?|rtf|txt)$/.test(lower)) return 'Docs';
  return 'File';
}
