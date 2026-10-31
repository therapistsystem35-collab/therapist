type LoadingVariant = 'inline' | 'section' | 'table';

type LoadingProps = {
    show?: boolean;
    label?: string;
    variant?: LoadingVariant;
    className?: string;
};

/**
 * One loading primitive:
 * - inline  → spinner + label
 * - section / table → absolute veil
 */
export function Loading({
    show = true,
    label = 'Loading…',
    variant = 'inline',
    className = '',
}: LoadingProps) {
    if (!show) {
        return null;
    }

    const body = (
        <div className={`inline-flex items-center gap-2 text-sm text-zinc-600 ${className}`}>
            <span
                className="h-4 w-4 animate-spin rounded-full border-2 border-zinc-300 border-t-zinc-700"
                aria-hidden
            />
            <span>{label}</span>
        </div>
    );

    if (variant === 'inline') {
        return body;
    }

    return (
        <div className="absolute inset-0 z-10 flex items-center justify-center bg-white/65">
            {body}
        </div>
    );
}
