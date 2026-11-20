import { useRef, useState, type ChangeEvent, type ReactNode } from 'react';
import { Button } from '@/components/common/Button';
import { Icon, SearchIcon, Trash2Icon, UploadIcon } from '@/components/common/icons';
import { Input } from '@/components/common/Input';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';

const ACCEPTED = ['image/jpeg', 'image/png', 'image/webp'];
export const PHOTO_MAX_BYTES = 10 * 1024 * 1024;

export interface ProfilePhotoLabels {
  title: ReactNode;
  /** An `InfoTip`. */
  tip: ReactNode;
  upload: string;
  change: string;
  saving: string;
  remove: string;
  hint: string;
  /** Names the avatar button when it opens the large view. */
  viewLarger: string;
  /** Names the avatar button when there is no photo and it opens the file picker. */
  pick: string;
  viewTitle: string;
  typeError: string;
  sizeError: string;
}

export interface ProfilePhotoFieldProps {
  photoUrl: string | null;
  initials: string;
  busy?: boolean;
  /** A server-side message for the photo, shown under the buttons. */
  error?: string;
  labels: ProfilePhotoLabels;
  /** A file that passed the type and size checks. */
  onPick: (file: File) => void;
  onRemove: () => void;
}

/**
 * Photo block of the Profile card: an 80px avatar (large view when there is a photo, file picker when there is not),
 * a Change/Upload button, Remove and the help line. Picking checks the type and size, then hands the file over.
 */
export function ProfilePhotoField({ photoUrl, initials, busy = false, error, labels, onPick, onRemove }: ProfilePhotoFieldProps) {
  const inputRef = useRef<HTMLInputElement>(null);
  const [viewOpen, setViewOpen] = useState(false);
  const [pickError, setPickError] = useState('');

  const openPicker = () => inputRef.current?.click();

  const choose = (event: ChangeEvent<HTMLInputElement>) => {
    const file = event.target.files?.[0];
    event.target.value = '';
    if (!file) return;
    if (!ACCEPTED.includes(file.type)) {
      setPickError(labels.typeError);
      return;
    }
    if (file.size > PHOTO_MAX_BYTES) {
      setPickError(labels.sizeError);
      return;
    }
    setPickError('');
    onPick(file);
  };

  const message = pickError || error || '';

  return (
    <div className="flex min-w-0 flex-col gap-2">
      <div className="flex items-center gap-2 text-small font-semibold text-foreground">
        {labels.title}
        {labels.tip}
      </div>
      <div className="flex flex-wrap items-center gap-4">
        <button
          type="button"
          disabled={busy}
          aria-haspopup={photoUrl ? 'dialog' : undefined}
          onClick={photoUrl ? () => setViewOpen(true) : openPicker}
          className="group relative size-20 shrink-0 overflow-hidden rounded-full bg-primary/15 text-xl font-semibold text-primary outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 disabled:opacity-60"
        >
          {photoUrl ? <img src={photoUrl} alt="" width={80} height={80} className="size-full object-cover" /> : <span aria-hidden="true" className="flex size-full items-center justify-center">{initials}</span>}
          <span aria-hidden="true" className="absolute inset-0 flex items-center justify-center bg-black/40 text-white opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100 motion-reduce:transition-none">
            <Icon icon={photoUrl ? SearchIcon : UploadIcon} size="md" />
          </span>
          <span className="sr-only">{photoUrl ? labels.viewLarger : labels.pick}</span>
        </button>
        <div className="flex min-w-0 flex-col gap-2">
          <div className="flex flex-wrap items-center gap-2">
            <Button variant="secondary" busy={busy} busyLabel={labels.saving} icon={<Icon icon={UploadIcon} />} onClick={openPicker}>
              {photoUrl ? labels.change : labels.upload}
            </Button>
            {photoUrl ? (
              <Button variant="ghost" disabled={busy} icon={<Icon icon={Trash2Icon} />} onClick={onRemove}>
                {labels.remove}
              </Button>
            ) : null}
          </div>
          <p className="text-label text-muted-foreground">{labels.hint}</p>
          {message ? <p role="alert" className="text-small text-destructive">{message}</p> : null}
        </div>
      </div>
      <div className="sr-only">
        <Input id="pph-input" type="file" accept={ACCEPTED.join(',')} tabIndex={-1} aria-hidden="true" ref={inputRef} onChange={choose} />
      </div>
      {photoUrl ? (
        <Dialog open={viewOpen} onOpenChange={setViewOpen}>
          <DialogContent aria-describedby={undefined} className="flex w-auto max-w-[min(92vw,32rem)] flex-col items-center gap-4 p-4">
            <DialogTitle className="sr-only">{labels.viewTitle}</DialogTitle>
            <DialogDescription className="sr-only">{labels.viewTitle}</DialogDescription>
            <img src={photoUrl} alt={labels.viewTitle} className="aspect-square w-full rounded-lg object-cover" />
            <Button
              variant="secondary"
              icon={<Icon icon={UploadIcon} />}
              onClick={() => {
                setViewOpen(false);
                openPicker();
              }}
            >
              {labels.change}
            </Button>
          </DialogContent>
        </Dialog>
      ) : null}
    </div>
  );
}
