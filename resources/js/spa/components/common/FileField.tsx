import { useRef } from 'react';
import { Button } from '@/components/common/Button';
import { Input } from '@/components/common/Input';
import { UploadProgress } from '@/components/common/loading/UploadProgress';
import { UploadIcon, Icon } from '@/components/common/icons';
import { t } from '@/lib/i18n/t';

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
   * (documents modal footer). `input` is the default visible file control.
   */
  trigger?: 'input' | 'button';
  buttonLabel?: string;
  busyLabel?: string;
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
  busyLabel,
  disabled,
  ...rest
}: FileFieldProps) {
  const inputRef = useRef<HTMLInputElement>(null);
  buttonLabel ??= t('kit.choose_file');
  busyLabel ??= t('kit.uploading');

  const input = (
    <Input
      {...rest}
      ref={inputRef}
      type="file"
      disabled={disabled}
      onChange={(event) => {
        const files = Array.from(event.target.files ?? []);
        if (resetAfterSelect) {
          event.target.value = '';
        }
        onChange(files);
      }}
    />
  );

  const control = trigger === 'button' ? (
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

  return uploading === undefined ? control : <UploadProgress uploading={uploading} progress={progress}>{control}</UploadProgress>;
}
