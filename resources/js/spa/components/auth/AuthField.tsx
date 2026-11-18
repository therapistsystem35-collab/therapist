import { useEffect, useRef, type InputHTMLAttributes, type ReactNode } from 'react';
import { LoginEyeIcon, LoginEyeOffIcon } from '@/components/common/icons/custom/LoginIcons';

/**
 * One form group as production draws it: label, input wrap (optional leading icon, optional eye
 * toggle) and the live error line. `errorEnd` sits on the error line's far side (login's "Forgot password?").
 */
export function AuthField({
  id,
  label,
  icon,
  error,
  errorEnd,
  toggle,
  focusOnMount = false,
  inputClassName = '',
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
  inputClassName?: string;
} & Omit<InputHTMLAttributes<HTMLInputElement>, 'id' | 'className'>): ReactNode {
  const errorId = `${id}Error`;
  const inputRef = useRef<HTMLInputElement>(null);

  useEffect(() => {
    if (focusOnMount) {
      inputRef.current?.focus();
    }
  }, [focusOnMount]);

  const errorLine = (
    <span className="tl-login__error" id={errorId} aria-live="polite">
      {error}
    </span>
  );

  return (
    <div className="tl-login__group">
      <label className="tl-login__label" htmlFor={id}>
        {label}
      </label>
      <div className={`tl-login__wrap${icon !== undefined ? ' tl-login__wrap--icon' : ''}${toggle !== undefined ? ' tl-login__wrap--password' : ''}`}>
        {icon}
        <input
          ref={inputRef}
          id={id}
          className={`tl-login__input${inputClassName !== '' ? ` ${inputClassName}` : ''}${error !== '' ? ' tl-login__input--error' : ''}`}
          aria-invalid={error !== '' ? true : undefined}
          aria-describedby={error !== '' ? errorId : undefined}
          {...input}
        />
        {toggle !== undefined ? (
          <button type="button" className="tl-login__toggle" aria-label={toggle.label} title={toggle.label} onClick={toggle.onClick}>
            {toggle.visible ? <LoginEyeOffIcon /> : <LoginEyeIcon />}
          </button>
        ) : null}
      </div>
      {errorEnd !== undefined ? <div className="tl-login__row">{errorLine}{errorEnd}</div> : errorLine}
    </div>
  );
}
