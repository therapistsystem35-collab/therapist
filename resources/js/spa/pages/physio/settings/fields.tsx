import type { ReactNode } from 'react';
import { Field as KitField } from '@/components/common/Field';
import { PasswordInput } from '@/components/common/PasswordInput';

export function Field({ id, label, required, error, hint, children }: { id: string; label: string; required?: boolean; error?: string; hint?: string; children: ReactNode }) {
  return (
    <KitField id={id} label={label} required={required} error={error || null} hint={hint}>
      {children}
    </KitField>
  );
}

export function PasswordField({
  id,
  label,
  value,
  error,
  hint,
  placeholder,
  minLength,
  autoComplete,
  onChange,
  onGenerate,
}: {
  id: string;
  label: string;
  value: string;
  error: string;
  hint?: string;
  placeholder?: string;
  minLength?: number;
  autoComplete: string;
  onChange: (value: string) => void;
  onGenerate?: (password: string) => void;
}) {
  return (
    <KitField id={id} label={label} required error={error || null} hint={hint}>
      <PasswordInput
        id={id}
        required
        minLength={minLength}
        autoComplete={autoComplete}
        placeholder={placeholder}
        value={value}
        onChange={(event) => onChange(event.target.value)}
        onGenerate={onGenerate}
      />
    </KitField>
  );
}
