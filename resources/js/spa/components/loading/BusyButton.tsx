import type { ReactNode } from 'react';

/**
 * BusyButton — React port of resources/views/components/loading/busy-button.blade.php.
 * Spec: docs/[09] Sweid/react-conversion/pages/_shared/components.md §3
 *
 * Like the Blade component, this is the LABEL that goes inside a <button>, not the button itself:
 *
 *   <button type="submit" className="tm-btn tm-btn--primary" disabled={busy}>
 *     <BusyButton busy={busy} idleLabel="Save changes" busyLabel="Saving…" />
 *   </button>
 *
 * Markup: span.tl-loading-busy[aria-busy] > span.tl-loading-spinner.tl-loading-spinner--btn (busy only)
 *         + span.tl-loading-busy-label (idle, stays in layout, `hidden` while busy)
 *         + span.tl-loading-busy-label (busy text).
 * The Blade `wireTarget` mode also adds `is-busy` to the wrapper; both modes map to `busy` here.
 */
export interface BusyButtonProps {
  busy: boolean;
  idleLabel: ReactNode;
  busyLabel?: ReactNode;
}

export function BusyButton({ busy, idleLabel, busyLabel = 'Loading…' }: BusyButtonProps) {
  return (
    <span className={busy ? 'tl-loading-busy is-busy' : 'tl-loading-busy'} aria-busy={busy ? 'true' : 'false'}>
      {busy && <span className="tl-loading-spinner tl-loading-spinner--btn" aria-hidden="true" />}
      <span className="tl-loading-busy-label" hidden={busy}>
        {idleLabel}
      </span>
      {busy && <span className="tl-loading-busy-label">{busyLabel}</span>}
    </span>
  );
}
