import type { SelectHTMLAttributes } from 'react';
import { FormFieldError } from './FormFieldError';

export type SelectOption = {
    value: string;
    label: string;
};

type SelectFieldProps = SelectHTMLAttributes<HTMLSelectElement> & {
    label: string;
    options: SelectOption[];
    error?: string;
    hint?: string;
};

export function SelectField({
    id,
    label,
    options,
    error,
    hint,
    className = '',
    ...props
}: SelectFieldProps) {
    const fieldId = id ?? props.name;

    return (
        <label className="block space-y-1.5" htmlFor={fieldId}>
            <span className="text-sm font-medium text-zinc-800">{label}</span>
            <select
                id={fieldId}
                className={`w-full rounded-md border bg-white px-3 py-2 text-sm text-zinc-900 outline-none ring-sky-500 focus:ring-2 ${
                    error ? 'border-red-400' : 'border-zinc-300'
                } ${className}`}
                aria-invalid={error ? true : undefined}
                aria-describedby={error ? `${fieldId}-error` : undefined}
                {...props}
            >
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
            {hint && !error ? <span className="text-xs text-zinc-500">{hint}</span> : null}
            <FormFieldError id={`${fieldId}-error`} message={error} />
        </label>
    );
}
