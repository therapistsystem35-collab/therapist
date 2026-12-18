import { useEffect, useRef, type InputHTMLAttributes, type ReactNode } from 'react';
import { LoginEyeIcon, LoginEyeOffIcon } from '@/components/common/icons/custom/LoginIcons';
import { authFieldInputClass } from './authClasses';

/** The eye button at the end of a password field. */
const toggleClass =
  'absolute end-[12px] top-1/2 [transform:translateY(-50%)] w-8 h-8 min-w-11 min-h-11 p-0 border-none bg-transparent text-login-text-muted cursor-pointer rounded-[6px] flex items-center justify-center [transition:color_0.2s_ease,background_0.2s_ease] [&:hover]:text-login-accent [&:hover]:bg-login-accent-soft focus-visible:outline-none focus-visible:shadow-login-ring-3';

/**
 * One form group as production draws it: label, input wrap (optional leading icon, optional eye
 * toggle) and the live error line. `errorEnd` sits on the error line's far side (login's "Forgot password?").
 * `otp` is the verification-code input (centred, spaced digits).
 */
export function AuthField({
  id,
  label,
  icon,
  error,
  errorEnd,
  toggle,
  focusOnMount = false,
  otp = false,
  ...input
}: {
  id: string;
  label: string;
  icon?: ReactNode;
  error: string;
  errorEnd?: ReactNode;
  /** Present for a password field: the eye button. */
  toggle?: { visible: boolean; label: string; onClick: () => void };
  /** Production's `autofocus`, done on mount (the lint rules forbid the attribute). */
  focusOnMount?: boolean;
  otp?: boolean;
} & Omit<InputHTMLAttributes<HTMLInputElement>, 'id' | 'className'>): ReactNode {
  const errorId = `${id}Error`;
  const inputRef = useRef<HTMLInputElement>(null);

  useEffect(() => {
    if (focusOnMount) {
      inputRef.current?.focus();
    }
  }, [focusOnMount]);

  const errorLine = (
    <span className="text-[0.8rem] text-login-danger min-h-0 flex-1 not-empty:min-h-[1.2em]" id={errorId} aria-live="polite">
      {error}
    </span>
  );

  return (
    <div className="flex flex-col gap-[0.4rem]">
      <label className="text-[0.875rem] font-semibold text-login-text tracking-[0.01em] in-[.tl-login--fit]:upto-h-640:text-[0.8125rem]" htmlFor={id}>
        {label}
      </label>
      <div className="group/auth-field relative flex items-center">
        {icon}
        <input
          ref={inputRef}
          id={id}
          className={authFieldInputClass({ icon: icon !== undefined, password: toggle !== undefined, otp, error: error !== '' })}
          aria-invalid={error !== '' ? true : undefined}
          {...input}
          aria-describedby={[input['aria-describedby'], error && errorId].filter(Boolean).join(' ') || undefined}
        />
        {toggle !== undefined ? (
          <button type="button" className={toggleClass} aria-label={toggle.label} title={toggle.label} onClick={toggle.onClick}>
            {toggle.visible ? <LoginEyeOffIcon /> : <LoginEyeIcon />}
          </button>
        ) : null}
      </div>
      {errorEnd !== undefined ? <div className="flex justify-between items-center flex-wrap gap-2">{errorLine}{errorEnd}</div> : errorLine}
    </div>
  );
}
