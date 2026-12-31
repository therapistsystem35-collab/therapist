import type { AxiosProgressEvent, AxiosRequestConfig } from 'axios';

export type FormValue = string | number | boolean | Blob | null | undefined | FormValue[] | { [key: string]: FormValue };

/**
 * A multipart body in Laravel's bracket notation: `{data: {faqs: [{q}]}}` becomes `data[faqs][0][q]`,
 * booleans become `1` / `0`, files stay files, and `null` / `undefined` are left out.
 */
export function toFormData(fields: Record<string, FormValue>): FormData {
  const form = new FormData();
  Object.entries(fields).forEach(([key, value]) => append(form, key, value));
  return form;
}

function append(form: FormData, name: string, value: FormValue): void {
  if (value === null || value === undefined) return;
  if (value instanceof Blob) {
    form.append(name, value);
    return;
  }
  if (Array.isArray(value)) {
    value.forEach((item, index) => append(form, `${name}[${index}]`, item));
    return;
  }
  if (typeof value === 'object') {
    Object.entries(value).forEach(([key, child]) => append(form, `${name}[${key}]`, child));
    return;
  }
  form.append(name, typeof value === 'boolean' ? (value ? '1' : '0') : String(value));
}

/**
 * The axios config that reports an upload's progress as a whole percent (0–100). Empty without a
 * callback, or when the browser does not know the body's size.
 */
export function uploadProgress(onProgress?: (percent: number) => void): Pick<AxiosRequestConfig, 'onUploadProgress'> {
  if (onProgress === undefined) return {};

  return {
    onUploadProgress: (event: AxiosProgressEvent) => {
      if (!event.total) return;
      onProgress(Math.min(100, Math.round((event.loaded / event.total) * 100)));
    },
  };
}
