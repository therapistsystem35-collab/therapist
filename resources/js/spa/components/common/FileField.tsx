import { useWriteLock } from '@/components/common/readOnly';
import { useRef, useState } from 'react';
import { Button } from '@/components/common/Button';
import { Input } from '@/components/common/Input';
import { UploadProgress } from '@/components/common/loading/UploadProgress';
import { UploadIcon, Icon } from '@/components/common/icons';
import { t } from '@/lib/i18n/t';
import { useObjectUrl } from '@/lib/hooks/useObjectUrl';

export interface FileFieldProps {
  id?: string;
  accept?: string;
  multiple?: boolean;
  disabled?: boolean;
  required?: boolean;
  invalid?: boolean;
  /** The files the user picked, as plain `File`s. */
  onChange: (files: File[]) => void;
  /** Clear the input after each pick: for a field that uploads at once, so the same file can be picked again. */
  resetAfterSelect?: boolean;
  /** Pass these to show upload progress under the field. Leave `uploading` out for a plain file picker. */
  uploading?: boolean;
  progress?: number;
  /**
   * `button` hides the native file control and shows a primary button that opens the picker
   * (documents modal footer). `input` is the default visible file control. `control` hides the native control too and
   * draws a styled one: a secondary button and the picked file's name (`emptyLabel` while none is picked).
   */
  trigger?: 'input' | 'button' | 'control';
  buttonLabel?: string;
  /** `control` only: the text beside the button before a file is picked. */
  emptyLabel?: string;
  busyLabel?: string;
  /** Show a thumbnail of the picked picture under the control, before anything is uploaded. */
  preview?: boolean;
  'aria-describedby'?: string;
  'aria-invalid'?: boolean | 'true' | 'false';
}

/**
 * A file picker, with the upload progress the rules ask for. Use it inside `Field`. Replaces the ten hand-placed
 * `<Input type="file">`s, each with its own reset and progress handling.
 */
export function FileField({
  onChange,
  resetAfterSelect = false,
  uploading,
  progress = 0,
  trigger = 'input',
  buttonLabel,
  emptyLabel,
  busyLabel,
  disabled,
  preview = false,
  ...rest
}: FileFieldProps) {
  const inputRef = useRef<HTMLInputElement>(null);
  const [names, setNames] = useState<string[]>([]);
  const [picked, setPicked] = useState<File | null>(null);
  const previewUrl = useObjectUrl(preview && picked !== null && picked.type.startsWith('image/') ? picked : null);
  buttonLabel ??= t('kit.choose_file');
  // Every file field uploads, so it locks by itself.
  disabled = useWriteLock(true, disabled).disabled;
  busyLabel ??= t('kit.uploading');

  const input = (
    <Input
      {...rest}
      ref={inputRef}
      type="file"
      tabIndex={trigger === 'control' ? -1 : undefined}
      disabled={disabled}
      onChange={(event) => {
        const files = Array.from(event.target.files ?? []);
        if (resetAfterSelect) {
          event.target.value = '';
        }
        setNames(files.map((file) => file.name));
        setPicked(files[0] ?? null);
        onChange(files);
      }}
    />
  );

  const control = trigger === 'control' ? (
    <div className="flex min-w-0 flex-wrap items-center gap-3">
      <div className="sr-only">{input}</div>
      <Button
        type="button"
        variant="secondary"
        disabled={disabled || uploading === true}
        onClick={() => inputRef.current?.click()}
        icon={<Icon icon={UploadIcon} />}
      >
        {buttonLabel}
      </Button>
      <span className="min-w-0 flex-1 truncate text-sm text-muted-foreground">{names.length > 0 ? names.join(', ') : emptyLabel}</span>
    </div>
  ) : trigger === 'button' ? (
    <div className="flex flex-col gap-2">
      <div className="sr-only">{input}</div>
      <Button
        type="button"
        variant="primary"
        disabled={disabled || uploading === true}
        busy={uploading === true}
        busyLabel={busyLabel}
        onClick={() => inputRef.current?.click()}
        icon={<Icon icon={UploadIcon} />}
      >
        {buttonLabel}
      </Button>
    </div>
  ) : (
    input
  );

  const withPreview = previewUrl === null ? control : (
    <div className="flex flex-col gap-2">
      {control}
      <img src={previewUrl} alt={t('kit.selected_image_preview')} className="max-h-48 w-auto max-w-full self-start rounded-md border border-border object-contain" />
    </div>
  );

  return uploading === undefined ? withPreview : <UploadProgress uploading={uploading} progress={progress}>{withPreview}</UploadProgress>;
}
