import type { FileKind } from '@/components/common/FileTypeMark';

/** The type mark of a dictionary document, from its extension: PDF, image, Word (Docs), anything else a plain file. */
export function documentKind(extension: string): FileKind {
  const lower = extension.toLowerCase();
  if (lower === 'pdf') return 'PDF';
  if (['jpg', 'jpeg', 'png', 'webp'].includes(lower)) return 'Image';
  if (['doc', 'docx'].includes(lower)) return 'Docs';
  return 'File';
}

/** Starts the download of a short-lived link in place (the server answers with an attachment, so the page stays). */
export function saveFromUrl(url: string): void {
  window.location.assign(url);
}

/** Opens a short-lived inline link (a PDF or an image) in a new tab. */
export function viewFromUrl(url: string): void {
  window.open(url, '_blank', 'noopener');
}

/** "Neuro / Spinal cord / ASIA": a category path as one line. */
export function pathText(path: readonly string[]): string {
  return path.join(' / ');
}

/** "PDF · 2 KB · Neuro / Spine": the parts that are set, as one meta line. */
export function metaText(parts: readonly (string | null | undefined)[]): string {
  return parts.filter((part): part is string => part !== null && part !== undefined && part !== '').join(' · ');
}
