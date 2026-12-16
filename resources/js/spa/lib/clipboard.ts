/**
 * Puts `text` on the clipboard. Falls back to a hidden text area and execCommand where the async clipboard
 * is refused (http pages, some in-app browsers). Never throws.
 */
export async function copyText(text: string): Promise<void> {
  try {
    await navigator.clipboard.writeText(text);
  } catch {
    const field = document.createElement('textarea');
    field.value = text;
    field.setAttribute('readonly', '');
    field.style.position = 'fixed';
    field.style.opacity = '0';
    document.body.appendChild(field);
    field.select();
    try {
      document.execCommand('copy');
    } catch {
      /* nothing more to try */
    }
    document.body.removeChild(field);
  }
}
