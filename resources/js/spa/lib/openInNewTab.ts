/**
 * Opens a link that is only fetched after the click (a short-lived document link) in a new tab.
 *
 * A popup blocker refuses a tab opened once the request is back, so the tab opens blank on the click (cut from this
 * page, as `noopener` would) and is sent to the link once it arrives, or closed on a failure (the fetching hook shows
 * the error). A blocked blank tab falls back to opening the link itself.
 *
 *   openInNewTab((done) => viewUrl.mutate(doc.id, done));
 */
export function openInNewTab(fetchUrl: (done: { onSuccess: (url: string) => void; onError: () => void }) => void): void {
  const tab = window.open('', '_blank');
  if (tab) tab.opener = null;
  fetchUrl({
    onSuccess: (url) => {
      if (tab && !tab.closed) tab.location.href = url;
      else window.open(url, '_blank', 'noopener');
    },
    onError: () => tab?.close(),
  });
}
