import { t } from '@/lib/i18n/t';
import { EyeIcon, EyeOffIcon, Icon } from '@/components/common/icons';
import type { ReactNode } from 'react';
import { Field as KitField } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { Button } from '@/components/common/Button';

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
  shown,
  error,
  hint,
  minLength,
  autoComplete,
  onChange,
  onToggle,
}: {
  id: string;
  label: string;
  value: string;
  shown: boolean;
  error: string;
  hint?: string;
  minLength?: number;
  autoComplete: string;
  onChange: (value: string) => void;
  onToggle: () => void;
}) {
  return (
    <KitField id={id} label={label} required error={error || null} hint={hint}>
      <div className="flex gap-2">
        <Input id={id} type={shown ? 'text' : 'password'} required minLength={minLength} autoComplete={autoComplete} value={value} onChange={(event) => onChange(event.target.value)} />
        <Button variant="secondary" type="button" aria-label={shown ? t('physio.settings_fields.hide_password') : t('physio.settings_fields.show_password')} aria-pressed={shown} onClick={onToggle}>
          {shown ? <Icon icon={EyeOffIcon} size="md" /> : <Icon icon={EyeIcon} size="md" />}
        </Button>
      </div>
    </KitField>
  );
}
