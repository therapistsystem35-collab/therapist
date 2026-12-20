import type { ButtonHTMLAttributes, ReactNode } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import { LoginHeartbeatIcon } from '@/components/common/icons/custom/LoginIcons';
import { cn } from '@/lib/cn';

/** Production's .login-button: the accent fill, 46px tall; it lifts 1px on hover. */
const buttonClass =
  'relative w-full h-11.5 min-h-11 mt-0 py-0 px-5 text-[1rem] font-semibold leading-[normal] text-white bg-login-accent border-none rounded-login-input cursor-pointer [transition:background-color_0.2s_ease,transform_0.2s_ease,box-shadow_0.2s_ease] [&:hover:not(:disabled)]:bg-login-accent-hover [&:hover:not(:active,:disabled)]:[transform:translateY(-1px)] active:[transform:translateY(0)] focus:outline-none focus:shadow-login-ring-3 disabled:bg-login-disabled disabled:cursor-not-allowed disabled:[transform:none] in-[.tl-login--fit]:upto-h-720:h-[42px] in-[.tl-login--fit]:upto-h-720:text-[0.9375rem] in-[.tl-login--fit]:upto-h-640:h-10';

/** Its login-button--text variant (the OTP "Resend"): an accent text link with a 44px target. */
const textButtonClass =
  'relative inline-flex items-center w-auto h-auto min-h-11 mt-0 p-0 text-[1rem] font-medium leading-[1.4] text-login-accent bg-transparent border-none rounded-login-input cursor-pointer [transition:background-color_0.2s_ease,transform_0.2s_ease,box-shadow_0.2s_ease] [&:hover]:text-login-accent-hover [&:hover]:underline [&:hover]:[transform:none] active:[transform:translateY(0)] [&:focus]:[transform:none] focus:outline-none focus:text-login-accent-hover focus-visible:underline focus-visible:shadow-login-ring-2 focus-visible:rounded-[2px] disabled:cursor-not-allowed disabled:[transform:none] in-[.tl-login--fit]:upto-h-720:h-[42px] in-[.tl-login--fit]:upto-h-720:text-[0.9375rem] in-[.tl-login--fit]:upto-h-640:h-10';

/** While loading, a disabled button keeps the accent fill and shows the wait cursor (production .is-loading:disabled). */
const loadingClass = 'disabled:bg-login-accent disabled:cursor-wait';

const heartbeatClass = 'inline-flex items-center justify-center align-middle leading-[0] box-border';

/** The md, on-primary loader in the main button. */
const heartbeatMdClass =
  'text-login-heartbeat w-[min(18rem,calc(100%-2.5rem))] h-7 max-h-[calc(100%-0.5rem)] mx-auto upto-480:w-[calc(100%-1.25rem)] upto-480:h-6 upto-480:max-h-[calc(100%-0.375rem)]';

/** The sm, green loader in the text button. */
const heartbeatSmClass =
  'text-login-success w-[min(6.5rem,100%)] h-12 max-w-[calc(100%-2.5rem)] max-h-none mx-0 upto-480:w-[min(5.25rem,100%)] upto-480:h-10 upto-480:max-w-[calc(100%-1.25rem)]';

/**
 * Production's .login-button (label, and the heartbeat loader laid over it while `loading`).
 * `text` is its login-button--text variant (the OTP "Resend" link-button, small loader).
 */
export function AuthSubmitButton({
  loading,
  text = false,
  children,
  ...rest
}: {
  loading: boolean;
  text?: boolean;
  children: ReactNode;
} & Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'children'>): ReactNode {
  const { t } = useT();

  return (
    <button
      type="submit"
      className={cn(text ? textButtonClass : buttonClass, loading && cn('is-loading', loadingClass))}
      aria-busy={loading ? true : undefined}
      {...rest}
    >
      <span className={cn('relative flex items-center justify-center w-full h-full', text && 'min-w-14')}>
        <span
          className={cn(
            'tl-login__button-label inline-flex items-center justify-center gap-[0.55rem] [transition:opacity_0.2s_ease] motion-reduce:[transition:none]',
            loading && 'opacity-0',
          )}
        >
          <span>{children}</span>
        </span>
        {loading ? (
          <span className="absolute inset-0 flex items-center justify-center py-1 px-4 box-border overflow-hidden upto-480:py-[0.2rem] upto-480:px-[0.625rem]">
            <span className={cn('tl-login__heartbeat', heartbeatClass, text ? heartbeatSmClass : heartbeatMdClass)} role="status">
              <span className="sr-only">{t('kit.loading')}</span>
              <LoginHeartbeatIcon className="block overflow-visible max-w-full max-h-full w-full h-full" />
            </span>
          </span>
        ) : null}
      </span>
    </button>
  );
}
