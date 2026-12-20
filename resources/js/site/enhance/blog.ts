/*
 * Site enhancement: blog (vanilla TypeScript, no React). Ported from P:public/js/blog.js:
 * scrolls the active category into view in the phone scroller.
 */
function centerActiveCategory(): void {
  const row = document.querySelector<HTMLElement>('.tl-blog-categories');
  const active = row?.querySelector<HTMLElement>('[aria-current="page"]');
  if (!row || !active || row.scrollWidth <= row.clientWidth) {
    return;
  }
  const rowBox = row.getBoundingClientRect();
  const box = active.getBoundingClientRect();
  row.scrollLeft += box.left + box.width / 2 - (rowBox.left + rowBox.width / 2);
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', centerActiveCategory);
} else {
  centerActiveCategory();
}
