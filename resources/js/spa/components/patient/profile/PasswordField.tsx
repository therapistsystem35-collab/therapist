import { useState } from 'react';
import { EyeGlyph, EyeSlashGlyph } from '@/components/common/icons/custom/PatientProfileIcons';
import { cn } from '@/lib/cn';
import { t } from '@/lib/i18n/t';
import { ProfileField } from './ProfileCard';
import { profileEyeClass, profileInputClass, profileInputErrorClass } from './profileClasses';

/** A password input with the production eye toggle. */
export function PasswordField({
  id,
  label,
  value,
  onChange,
  error,
  placeholder,
  autoComplete,
}: {
  id: string;
  label: string;
  value: string;
  onChange: (value: string) => void;
  error?: string;
  placeholder: string;
  autoComplete: string;
}) {
  const [shown, setShown] = useState(false);
  const errorId = `${id}-error`;
  return (
    <ProfileField htmlFor={id} label={label} error={error} errorId={errorId}>
      <div className="relative">
        <input
          id={id}
          type={shown ? 'text' : 'password'}
          value={value}
          autoComplete={autoComplete}
          placeholder={placeholder}
          className={cn(profileInputClass, 'pe-11', error && profileInputErrorClass)}
          aria-invalid={error ? true : undefined}
          aria-describedby={error ? errorId : undefined}
          data-pt="input"
          onChange={(event) => onChange(event.target.value)}
        />
        <button type="button" className={profileEyeClass} aria-label={t('patient.profile_page.toggle_visibility')} aria-pressed={shown} onClick={() => setShown((current) => !current)}>
          {shown ? <EyeSlashGlyph /> : <EyeGlyph />}
        </button>
      </div>
    </ProfileField>
  );
}
