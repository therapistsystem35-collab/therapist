import { FooterPager } from './FooterPager';
import { NumberedPager } from './NumberedPager';
import type { PaginationProps } from './paginationTypes';

export { visiblePageWindow } from './visiblePageWindow';
export type { PaginationProps } from './paginationTypes';

/** Page control. `numbered` is the page list. `footer` is the previous / next summary. */
export function Pagination(props: PaginationProps) {
  if (props.variant === 'footer') {
    return <FooterPager {...props} />;
  }

  return <NumberedPager {...props} />;
}
