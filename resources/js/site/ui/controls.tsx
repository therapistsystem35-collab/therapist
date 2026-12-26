import type { ButtonHTMLAttributes, InputHTMLAttributes, SelectHTMLAttributes, TextareaHTMLAttributes } from 'react';

/*
 * The only place in resources/js/site that writes a raw form control (a parity exemption in DesignSystemContractGuardTest):
 * the public site is server markup with production's classes and hooks, so these are thin wrappers that pass every
 * attribute through, with no variants and no panel kit. Everything else on the site uses them.
 */

/** A <button> that defaults to type="button". */
export function SiteButton({ type = 'button', ...props }: ButtonHTMLAttributes<HTMLButtonElement>) {
  return <button type={type} {...props} />;
}

export function SiteInput(props: InputHTMLAttributes<HTMLInputElement>) {
  return <input {...props} />;
}

export function SiteSelect(props: SelectHTMLAttributes<HTMLSelectElement>) {
  return <select {...props} />;
}

export function SiteTextarea(props: TextareaHTMLAttributes<HTMLTextAreaElement>) {
  return <textarea {...props} />;
}
