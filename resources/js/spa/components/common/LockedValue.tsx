import { LockClosedIcon } from './icons';
import { Input } from './Input';
import { Textarea } from './Textarea';

/** A read-only value with a lock mark, for fields the viewer may not change. */
export function LockedValue({ id, value, multiline = false }: { id: string; value: string; multiline?: boolean }) {
  return (
    <div className="relative">
      {multiline ? (
        <Textarea id={id} rows={3} readOnly tabIndex={-1} aria-readonly="true" placeholder="—" value={value} />
      ) : (
        <Input id={id} type="text" value={value} placeholder="—" readOnly tabIndex={-1} aria-readonly="true" />
      )}
      <span className="pointer-events-none absolute end-3 top-2.5 text-muted-foreground" title="Locked" aria-hidden="true">
        <LockClosedIcon className="size-4" />
      </span>
    </div>
  );
}
