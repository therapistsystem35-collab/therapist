import { useEffect, useMemo } from 'react';

/**
 * A temporary `blob:` URL for a picked file, so a form can preview an image before it is uploaded.
 * The URL is revoked when the file changes or the component unmounts; null when there is no file.
 */
export function useObjectUrl(file: File | Blob | null | undefined): string | null {
  const url = useMemo(() => (file ? URL.createObjectURL(file) : null), [file]);

  useEffect(() => () => {
    if (url !== null) {
      URL.revokeObjectURL(url);
    }
  }, [url]);

  return url;
}
