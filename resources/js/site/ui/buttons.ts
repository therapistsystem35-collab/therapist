/*
 * Production's .tl-btn family (spa/styles/site-chrome.css, copied from home.css:390-483) as class strings.
 * The values live in the CSS, so a recipe is just the class names; page sheets add their own variants (hero green, outline).
 */
export const BUTTON = {
  primary: 'tl-btn tl-btn--primary',
  secondary: 'tl-btn tl-btn--secondary',
  ghost: 'tl-btn tl-btn--ghost',
  /** The mint Sign in call to action of the header and the drawer. */
  nav: 'tl-btn tl-btn--nav',
} as const;

export type ButtonRecipe = keyof typeof BUTTON;
