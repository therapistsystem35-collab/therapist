import type { FormEvent, ReactNode } from 'react';
import { Button } from './Button';

type FormModalProps = {
    open: boolean;
    title: string;
    description?: string;
    onClose: () => void;
    onSubmit: (event: FormEvent) => void;
    busy?: boolean;
    submitLabel?: string;
    busyLabel?: string;
    size?: 'md' | 'lg' | 'xl';
    hideSubmit?: boolean;
    children: ReactNode;
};

const sizeClass: Record<NonNullable<FormModalProps['size']>, string> = {
    md: 'max-w-lg',
    lg: 'max-w-2xl',
    xl: 'max-w-4xl',
};

/**
 * Pattern A–style always-mounted overlay: open/close via props (parent state).
 */
export function FormModal({
    open,
    title,
    description,
    onClose,
    onSubmit,
    busy = false,
    submitLabel = 'Save',
    busyLabel = 'Saving…',
    size = 'md',
    hideSubmit = false,
    children,
}: FormModalProps) {
    return (
        <div
            className={open ? 'fixed inset-0 z-40' : 'hidden'}
            role="dialog"
            aria-modal="true"
            aria-hidden={!open}
            aria-labelledby="spa-form-modal-title"
        >
            <button
                type="button"
                className="absolute inset-0 bg-zinc-900/40"
                aria-label="Close dialog"
                onClick={() => {
                    if (!busy) {
                        onClose();
                    }
                }}
            />
            <div className="absolute inset-0 flex items-end justify-center p-4 sm:items-center">
                <form
                    className={`relative z-10 w-full rounded-lg border border-zinc-200 bg-white p-5 shadow-lg ${sizeClass[size]}`}
                    onSubmit={onSubmit}
                >
                    <h2 id="spa-form-modal-title" className="text-lg font-semibold text-zinc-900">
                        {title}
                    </h2>
                    {description ? (
                        <p className="mt-1 text-sm text-zinc-600">{description}</p>
                    ) : null}

                    <div className="mt-4 space-y-3">{children}</div>

                    <div className="mt-5 flex flex-wrap justify-end gap-2">
                        <Button type="button" variant="secondary" disabled={busy} onClick={onClose}>
                            Cancel
                        </Button>
                        {hideSubmit ? null : (
                            <Button type="submit" busy={busy} busyLabel={busyLabel}>
                                {submitLabel}
                            </Button>
                        )}
                    </div>
                </form>
            </div>
        </div>
    );
}
