import { Button } from '@/components/common/Button';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { ArrowUpRightIcon, CheckIcon, CircleCheckIcon, Icon, MapPinIcon, RefreshCwIcon, Trash2Icon, TriangleAlertIcon, XIcon } from '@/components/common/icons';
import { buttonVariants } from '@/components/ui/button';
import { pinLabel, pinMapsUrl } from './pin';
import type { PinCapture } from './usePinCapture';

export interface LocationPinLabels {
  title: string;
  optional: string;
  currentLocation: string;
  useCurrent: string;
  locating: string;
  checkGroup: string;
  checkTitle: string;
  /** ":meters" is the accuracy in metres. */
  accuracy: (meters: number) => string;
  usePin: string;
  preview: string;
  tryAgain: string;
  discard: string;
  pinSet: string;
  change: string;
  changing: string;
  removePin: string;
  or: string;
  linkLabel: string;
  linkPlaceholder: string;
  resolving: string;
  linkFailed: string;
}

export type LinkPinStatus = 'idle' | 'resolving' | 'failed';

export interface LocationPinProps {
  id: string;
  labels: LocationPinLabels;
  capture: PinCapture;
  /** The message for a failed capture. */
  failureMessage: string;
  /** The pin of the draft, or null. */
  pin: { latitude: string; longitude: string } | null;
  onCapture: () => void;
  onAccept: () => void;
  onDiscard: () => void;
  onRemove: () => void;
  link: { value: string; status: LinkPinStatus; error?: string; onChange: (value: string) => void };
}

const CARD = 'flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-band px-3.5 py-3';
const NOTICE = 'mt-2 flex items-start gap-1.5 text-label text-warning';
const COORDS = 'text-label text-muted-foreground [unicode-bidi:plaintext]';
const ICON_LINK = buttonVariants({ variant: 'outline', size: 'icon-sm' });

/**
 * The "Map pin" block of the clinic location form (main's `appt-location-pin`): two routes to one pin, the browser's
 * location or a pasted Google Maps link. It only draws the state it is given; the capture and the link lookup live in the form.
 */
export function LocationPin({ id, labels, capture, failureMessage, pin, onCapture, onAccept, onDiscard, onRemove, link }: LocationPinProps) {
  const locating = capture.status === 'locating';
  const confirming = capture.status === 'confirm';

  return (
    <section aria-labelledby={`${id}-title`} className="rounded-2xl border border-border p-4">
      <header className="mb-3 flex items-center gap-2">
        <Icon icon={MapPinIcon} />
        <h3 id={`${id}-title`} className="text-sm font-semibold text-foreground">{labels.title}</h3>
        <span className="rounded-full bg-muted px-2 py-0.5 text-[0.7rem] font-semibold text-muted-foreground">{labels.optional}</span>
      </header>

      <div className="grid gap-3">
        <div className="grid gap-1.5">
          <span className="text-label font-medium text-foreground">{labels.currentLocation}</span>

          {confirming ? (
            <div role="group" aria-label={labels.checkGroup} className={CARD}>
              <div className="flex min-w-0 items-start gap-2">
                <span className="text-warning"><Icon icon={TriangleAlertIcon} /></span>
                <div className="grid min-w-0">
                  <strong className="text-sm font-semibold text-foreground">{labels.checkTitle}</strong>
                  <span className={COORDS} dir="ltr">
                    {pinLabel(capture.latitude, capture.longitude)}
                    {capture.accuracy ? ` · ${labels.accuracy(capture.accuracy)}` : ''}
                  </span>
                </div>
              </div>
              <div className="flex items-center gap-1.5">
                <Button size="sm" icon={<Icon icon={CheckIcon} />} onClick={onAccept}>{labels.usePin}</Button>
                <a className={ICON_LINK} href={pinMapsUrl(capture.latitude, capture.longitude)} target="_blank" rel="noopener noreferrer" title={labels.preview} aria-label={labels.preview}>
                  <Icon icon={ArrowUpRightIcon} />
                </a>
                <Button variant="secondary" size="sm" iconOnly icon={<Icon icon={RefreshCwIcon} />} onClick={onCapture}>{labels.tryAgain}</Button>
                <Button variant="secondary" size="sm" iconOnly icon={<Icon icon={XIcon} />} onClick={onDiscard}>{labels.discard}</Button>
              </div>
            </div>
          ) : pin ? (
            <div className={CARD}>
              <div className="flex min-w-0 items-start gap-2">
                <span className="text-success"><Icon icon={CircleCheckIcon} /></span>
                <div className="grid min-w-0">
                  <strong className="text-sm font-semibold text-foreground">{labels.pinSet}</strong>
                  <a className={`${COORDS} inline-flex items-center gap-1 hover:text-primary-ink hover:underline`} dir="ltr" href={pinMapsUrl(pin.latitude, pin.longitude)} target="_blank" rel="noopener noreferrer" title={labels.preview}>
                    {pinLabel(pin.latitude, pin.longitude)}
                    <Icon icon={ArrowUpRightIcon} />
                  </a>
                </div>
              </div>
              <div className="flex items-center gap-1.5">
                <Button variant="secondary" size="sm" disabled={locating} icon={<Icon icon={RefreshCwIcon} />} onClick={onCapture}>{locating ? labels.changing : labels.change}</Button>
                <Button variant="danger" size="sm" iconOnly icon={<Icon icon={Trash2Icon} />} onClick={onRemove}>{labels.removePin}</Button>
              </div>
            </div>
          ) : (
            <Button variant="secondary" disabled={locating} aria-busy={locating ? 'true' : 'false'} icon={<Icon icon={locating ? RefreshCwIcon : MapPinIcon} />} onClick={onCapture}>
              {locating ? labels.locating : labels.useCurrent}
            </Button>
          )}

          {capture.status === 'failed' ? (
            <p role="status" className={NOTICE}>
              <Icon icon={TriangleAlertIcon} />
              <span>{failureMessage}</span>
            </p>
          ) : null}
        </div>

        <div aria-hidden="true" className="flex items-center gap-3 text-label text-muted-foreground before:h-px before:flex-1 before:bg-border after:h-px after:flex-1 after:bg-border">
          <span>{labels.or}</span>
        </div>

        <div className="grid gap-1.5">
          <Field id={`${id}-link`} label={labels.linkLabel} error={link.error ?? null}>
            <Input type="url" dir="ltr" maxLength={2048} placeholder={labels.linkPlaceholder} value={link.value} onChange={(event) => link.onChange(event.target.value)} />
          </Field>
          {link.status === 'resolving' ? (
            <p role="status" className="flex items-center gap-1.5 text-label text-muted-foreground">
              <Icon icon={RefreshCwIcon} />
              {labels.resolving}
            </p>
          ) : null}
          {link.status === 'failed' ? (
            <p role="status" className={NOTICE}>
              <Icon icon={TriangleAlertIcon} />
              <span>{labels.linkFailed}</span>
            </p>
          ) : null}
        </div>
      </div>
    </section>
  );
}
