import type { ButtonHTMLAttributes, ReactNode } from 'react';

type ButtonVariant = 'primary' | 'secondary' | 'danger' | 'ghost';

type ButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & {
    variant?: ButtonVariant;
    busy?: boolean;
    busyLabel?: string;
    children: ReactNode;
};

const variants: Record<ButtonVariant, string> = {
    primary:
        'bg-tl-accent text-tl-accent-contrast hover:bg-tl-accent-hover disabled:bg-tl-disabled-bg disabled:text-tl-disabled',
    secondary:
        'bg-tl-surface text-tl-text ring-1 ring-tl-border hover:bg-tl-surface-alt disabled:bg-tl-disabled-bg disabled:text-tl-disabled',
    danger:
        'bg-tl-error text-tl-inverse hover:brightness-95 disabled:bg-tl-disabled-bg disabled:text-tl-disabled',
    ghost: 'bg-transparent text-tl-text hover:bg-tl-surface-alt disabled:text-tl-disabled',
};

export function Button({
    variant = 'primary',
    busy = false,
    busyLabel = 'Working…',
    disabled,
    children,
    className = '',
    type = 'button',
    ...props
}: ButtonProps) {
    return (
        <button
            type={type}
            disabled={disabled || busy}
            aria-busy={busy || undefined}
            className={`inline-flex items-center justify-center gap-2 rounded-tl-md px-3.5 py-2 text-sm font-medium transition disabled:cursor-not-allowed ${variants[variant]} ${className}`}
            {...props}
        >
            {busy ? busyLabel : children}
        </button>
    );
}
