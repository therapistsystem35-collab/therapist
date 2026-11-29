import { cva } from 'class-variance-authority';

/**
 * The auth screens' shared looks (production public/css/login.css, ported 1:1 to Tailwind). The tokens
 * (`*-login-*`) are the .tl-login variables in pages/auth/login.css. `in-[.tl-login--fit]:upto-h-*` is
 * production's login-page--fit-viewport height compaction (AuthShell `fit`).
 * Plain `:hover` (no hover media query) is kept as `[&:hover]`, so touch screens behave as before.
 */

/** The page root: fixed over the viewport, scrolls itself when the card does not fit. */
export const authRootClass =
  'fixed inset-0 z-1 isolate box-border overflow-x-hidden overflow-y-auto font-sans text-[16px] leading-[1.5] text-login-text bg-(image:--login-gradient) [-webkit-font-smoothing:antialiased] selection:bg-login-accent selection:text-white';

/** A fixed, non-interactive motif layer under the card. */
export const authLayerClass = 'fixed z-0 pointer-events-none';

export const authBackLayerClass =
  'inset-[-12%] bg-(image:--login-motif-back) bg-repeat bg-size-[960px_720px] bg-position-[8%_12%] will-change-transform animate-[login-bg-drift-back_110s_ease-in-out_infinite_alternate] motion-reduce:animate-none motion-reduce:will-change-auto motion-reduce:[transform:translate(-12px,8px)]';

export const authMidLayerClass =
  'inset-y-[-8%] inset-x-[-10%] bg-(image:--login-motif-mid) bg-repeat bg-size-[720px_540px] bg-position-[0_0] will-change-transform animate-[login-bg-drift-mid_90s_ease-in-out_infinite_alternate] motion-reduce:animate-none motion-reduce:will-change-auto motion-reduce:[transform:none]';

export const authFrontLayerClass =
  'inset-y-[-6%] inset-x-[-8%] bg-(image:--login-motif-front) bg-repeat bg-size-[520px_400px] bg-position-[40%_30%] will-change-transform animate-[login-bg-drift-front_70s_ease-in-out_infinite_alternate] motion-reduce:animate-none motion-reduce:will-change-auto motion-reduce:[transform:translate(14px,-8px)]';

export const authHomeClass =
  'absolute top-5 start-4 z-20 inline-flex items-center gap-2 py-2 px-[0.875rem] min-h-11 border border-login-home-border rounded-login-input bg-login-home-surface text-login-text-muted text-[0.875rem] font-medium leading-[1.25] no-underline shadow-login-home [transition:background-color_0.2s_ease,border-color_0.2s_ease,color_0.2s_ease,box-shadow_0.2s_ease] [&:hover]:border-white [&:hover]:bg-white [&:hover]:text-login-accent [&:hover:not(:focus-visible)]:shadow-login-home-hover focus-visible:outline-none focus-visible:shadow-login-home-focus in-[.tl-login--fit]:upto-h-720:top-3 in-[.tl-login--fit]:upto-h-720:start-3 in-[.tl-login--fit]:upto-h-720:py-[0.4rem] in-[.tl-login--fit]:upto-h-720:px-3 in-[.tl-login--fit]:upto-h-720:text-[0.8125rem]';

export const authCardClass =
  'relative z-10 w-full max-w-[440px] m-auto bg-login-surface rounded-login-card shadow-login-card pt-7 px-6 pb-5 animate-[login-card-enter_0.4s_ease_forwards] upto-480:pt-6 upto-480:px-5 upto-480:pb-4 in-[.tl-login--fit]:upto-h-720:pt-5 in-[.tl-login--fit]:upto-h-720:px-5 in-[.tl-login--fit]:upto-h-720:pb-[0.875rem] in-[.tl-login--fit]:upto-h-640:pt-4 in-[.tl-login--fit]:upto-h-640:px-[1.125rem] in-[.tl-login--fit]:upto-h-640:pb-3';

export const authLogoWrapClass =
  'flex justify-center items-center w-[min(100%,var(--login-brand-logo-crop-width))] h-(--login-brand-logo-crop-height) min-h-0 mx-auto mb-[0.125rem] leading-[0] overflow-hidden in-[.tl-login--fit]:upto-h-720:mb-[0.0625rem]';

export const authLogoClass =
  'w-auto h-(--login-brand-logo-height) max-w-none max-h-none object-contain block shrink-0 m-0 [transform:scale(var(--login-brand-logo-scale))] origin-center';

export const authTitleClass =
  'mt-0 mx-0 mb-[0.35rem] text-[1.625rem] font-bold text-login-text tracking-[-0.025em] leading-[1.25] upto-480:text-[1.5rem]';

export const authTaglineClass =
  'relative z-1 mt-0 mx-0 mb-[0.2rem] text-[1.125rem] font-bold text-login-text tracking-[-0.02em] leading-[1.25] upto-480:text-[1.0625rem] in-[.tl-login--fit]:upto-h-720:text-[1rem] in-[.tl-login--fit]:upto-h-640:text-[0.9375rem]';

export const authContextClass =
  'm-0 text-[0.8125rem] font-normal text-login-text-muted tracking-[0.03em] leading-[1.4] upto-480:tracking-[0.035em] in-[.tl-login--fit]:upto-h-720:text-[0.75rem] in-[.tl-login--fit]:upto-h-720:leading-[1.35]';

/** The form column (production .login-form). */
export const authFormClass = 'flex flex-col gap-3 in-[.tl-login--fit]:upto-h-720:gap-[0.625rem]';

/** The line under the card (production .login-footer). */
export const authFooterClass =
  'mt-3 mx-0 mb-0 text-[13px] text-login-text-muted text-center leading-[1.4] in-[.tl-login--fit]:upto-h-720:mt-2 in-[.tl-login--fit]:upto-h-720:text-[0.75rem] in-[.tl-login--fit]:upto-h-720:leading-[1.35]';

/** Production's .forgot-link: a blue text link (Forgot password, Back to login, Back to forgot password). */
export const authTextLinkClass =
  'inline-flex items-center min-h-11 text-[0.875rem] text-login-accent no-underline [transition:color_0.2s_ease,text-decoration_0.2s_ease] [&:hover]:text-login-accent-hover [&:hover]:underline focus-visible:outline-none focus-visible:underline focus-visible:shadow-login-ring-2 focus-visible:rounded-[2px]';

/** The footer's inline link (Contact). */
export const authFooterLinkClass =
  'inline-flex items-center justify-center min-h-11 min-w-11 text-login-accent font-medium no-underline [transition:color_0.2s_ease,text-decoration_0.2s_ease] [&:hover]:text-login-accent-hover [&:hover]:underline focus-visible:outline-none focus-visible:underline focus-visible:shadow-login-ring-2 focus-visible:rounded-[2px]';

/** A field's leading icon; it turns accent while its input has focus (AuthField's wrap is `group/auth-field`). */
export const authFieldIconClass =
  'absolute start-[13px] top-1/2 [transform:translateY(-50%)] text-login-text-muted pointer-events-none group-focus-within/auth-field:text-login-accent';

/** The Turnstile block: a centred column; a Cloudflare dummy key's "For testing only" strip is clipped at 65px. */
export const authTurnstileClass = 'mt-0 pt-0 flex flex-col items-center w-full';

export const authTurnstileFrameClass = 'flex w-full justify-center';

export const authTurnstileDummyFrameClass = 'max-h-[65px] overflow-clip';

export const authTurnstileWidgetClass = 'flex w-full max-w-full justify-center overflow-x-clip [&>div]:mx-auto [&>div]:max-w-full';

export const authTurnstileDummyWidgetClass = 'max-h-[65px] overflow-clip [&>div]:max-h-[65px] [&>div]:overflow-clip';

export const authTurnstileStatusClass =
  'block min-h-0 mt-[0.375rem] text-[0.8125rem] text-login-text-muted text-center leading-[1.4] not-empty:min-h-[1.25em]';

/**
 * A field's input. `icon` / `password` make room for the leading icon / the eye toggle on the side the page's
 * direction puts them (typed values stay left-to-right in Arabic, so this follows .tl-login[dir], not the input's own dir).
 */
export const authFieldInputClass = cva(
  'w-full h-11.5 min-h-11 m-0 px-[14px] py-0 leading-[normal] text-login-text bg-login-surface border rounded-login-input [transition:border-color_0.2s_ease,box-shadow_0.2s_ease] placeholder:text-login-text-muted upto-480:placeholder:text-[0.875rem] focus:outline-none in-[.tl-login--fit]:upto-h-720:h-[42px] in-[.tl-login--fit]:upto-h-640:h-10',
  {
    variants: {
      icon: { true: '[.tl-login[dir=ltr]_&]:pl-[2.625rem] [.tl-login[dir=rtl]_&]:pr-[2.625rem]', false: '' },
      password: { true: '[.tl-login[dir=ltr]_&]:pr-[2.75rem] [.tl-login[dir=rtl]_&]:pl-[2.75rem]', false: '' },
      // The verification code: centred, spaced digits, on every screen size.
      otp: {
        true: 'text-center text-[1.375rem] tracking-[0.35em]',
        false: 'text-[1rem] [.tl-login[dir=rtl]_&[dir=ltr]]:text-right in-[.tl-login--fit]:upto-h-720:text-[0.9375rem]',
      },
      error: {
        true: 'border-login-danger focus:shadow-login-danger-focus',
        false: 'border-login-border [&:hover:not(:focus)]:border-login-border-hover focus:border-login-accent focus:shadow-login-focus',
      },
    },
    defaultVariants: { icon: false, password: false, otp: false, error: false },
  },
);
