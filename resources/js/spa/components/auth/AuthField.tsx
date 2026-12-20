import { useEffect, useRef, type InputHTMLAttributes, type ReactNode } from 'react';
import { LoginEyeIcon, LoginEyeOffIcon } from '@/components/common/icons/custom/LoginIcons';
import { authFieldInputClass } from './authClasses';

/** The eye button at the end of a password field. */
const toggleClass =
  'absolute end-1 top-1/2 [transform:translateY(-50%)] w-8 h-8 min-w-11 min-h-11 p-0 border-none bg-transparent text-login-text-muted cursor-pointer rounded-[6px] flex items-center justify-center [transition:color_0.2s_ease,background_0.2s_ease] [&:hover]:text-login-accent [&:hover]:bg-login-accent-soft focus-visible:outline-none focus-visible:shadow-login-ring-3';

/** Shared input, optional hint and live validation message for sign-in and recovery. */
export function AuthField({
  id,
  label,
  icon,
  error,
  hint,
  toggle,
  focusOnMount = false,
  otp = false,
  ...input
}: {
  id: string;
  label: string;
  icon?: ReactNode;
  error: string;
  hint?: string;
  /** Present for a password field: the eye button. */
  toggle?: { visible: boolean; label: string; onClick: () => void };
  /** Production's `autofocus`, done on mount (the lint rules forbid the attribute). */
  focusOnMount?: boolean;
  otp?: boolean;
} & Omit<InputHTMLAttributes<HTMLInputElement>, 'id' | 'className'>): ReactNode {
  const hintId = `${id}Hint`;
  const errorId = `${id}Error`;
  const inputRef = useRef<HTMLInputElement>(null);

  useEffect(() => {
    if (focusOnMount) {
      inputRef.current?.focus();
    }
  }, [focusOnMount]);

  return (
    <div className="flex min-w-0 flex-col">
      <label className="text-[0.875rem] font-semibold text-login-text tracking-[0.01em] in-[.tl-login--fit]:upto-h-640:text-[0.8125rem]" htmlFor={id}>
        {label}
      </label>
      <div className="group/auth-field relative mt-1.5 flex min-w-0 items-center">
        {icon}
        <input
          ref={inputRef}
          id={id}
          className={authFieldInputClass({ icon: icon !== undefined, password: toggle !== undefined, otp, error: error !== '' })}
          aria-invalid={error !== '' ? true : undefined}
          {...input}
          aria-describedby={[input['aria-describedby'], hint && hintId, error && errorId].filter(Boolean).join(' ') || undefined}
        />
        {toggle !== undefined ? (
          <button type="button" className={toggleClass} aria-label={toggle.label} title={toggle.label} onClick={toggle.onClick}>
            {toggle.visible ? <LoginEyeOffIcon /> : <LoginEyeIcon />}
          </button>
        ) : null}
      </div>
      {hint ? <p id={hintId} className="mt-1.5 text-[0.8125rem] leading-snug text-login-text-muted">{hint}</p> : null}
      <span className="text-[0.8125rem] leading-snug text-login-danger not-empty:mt-1.5" id={errorId} aria-live="polite">
        {error}
      </span>
    </div>
  );
}
