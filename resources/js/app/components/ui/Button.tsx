import type { ButtonHTMLAttributes, ReactNode } from 'react';

type ButtonVariant = 'primary' | 'secondary' | 'danger' | 'ghost';

type ButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & {
    variant?: ButtonVariant;
    busy?: boolean;
    busyLabel?: string;
    children: ReactNode;
};

const variants: Record<ButtonVariant, string> = {
    primary: 'bg-sky-600 text-white hover:bg-sky-700 disabled:bg-sky-400',
    secondary: 'bg-white text-zinc-800 ring-1 ring-zinc-300 hover:bg-zinc-50',
    danger: 'bg-red-600 text-white hover:bg-red-700 disabled:bg-red-400',
    ghost: 'bg-transparent text-zinc-700 hover:bg-zinc-100',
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
            className={`inline-flex items-center justify-center gap-2 rounded-md px-3.5 py-2 text-sm font-medium transition disabled:cursor-not-allowed ${variants[variant]} ${className}`}
            {...props}
        >
            {busy ? busyLabel : children}
        </button>
    );
}
