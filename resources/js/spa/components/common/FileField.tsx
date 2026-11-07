import { Input } from '@/components/common/Input';
import { UploadProgress } from '@/components/common/loading/UploadProgress';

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
  'aria-describedby'?: string;
  'aria-invalid'?: boolean | 'true' | 'false';
}

/**
 * A file picker, with the upload progress the rules ask for. Use it inside `Field`. Replaces the ten hand-placed
 * `<Input type="file">`s, each with its own reset and progress handling.
 */
export function FileField({ onChange, resetAfterSelect = false, uploading, progress = 0, ...rest }: FileFieldProps) {
  const input = (
    <Input
      {...rest}
      type="file"
      onChange={(event) => {
        const files = Array.from(event.target.files ?? []);
        if (resetAfterSelect) {
          event.target.value = '';
        }
        onChange(files);
      }}
    />
  );

  return uploading === undefined ? input : <UploadProgress uploading={uploading} progress={progress}>{input}</UploadProgress>;
}
