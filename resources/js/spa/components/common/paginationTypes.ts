export type NumberedProps = {
  variant?: 'numbered';
  page?: number;
  currentPage?: number;
  lastPage: number;
  onPage: (page: number) => void;
  total?: number;
  perPage?: number;
  label?: string;
  maxVisible?: number;
  showSummary?: boolean;
  busy?: boolean;
  /**
   * `center` stacks the summary over the page buttons, both centred, with the record pages' summary type
   * (Filament x-ui.pagination-numbered). Default `between` (unchanged).
   */
  align?: 'between' | 'center';
};

export type FooterProps = {
  variant: 'footer';
  /** Leave out when the server sends no total; the pager then shows only the page number. */
  total?: number;
  perPage: number;
  currentPage: number;
  hasMore: boolean;
  hasPrev: boolean;
  onNext: () => void;
  onPrev: () => void;
  label?: string;
  busy?: boolean;
  /**
   * `filament`: the shared cursor footer of the physio panel: visible "← Prev" / "Next →" (`prevLabel`, `nextLabel`), 34px buttons
   * (44px below 1024px), and on phones the summary on top with the two buttons stacked under it. `admin`: "Showing 1 to 10 of 18", a rows-per-page
   * control (from 640px), and labelled Previous / Next buttons, 44px below 1024px, on one row at every width. Default `default` (unchanged).
   */
  look?: 'default' | 'filament' | 'admin';
  prevLabel?: string;
  nextLabel?: string;
  /** `look="admin"`: the rows-per-page choices, with `onPerPage`. Leave out for no control. */
  perPageOptions?: number[];
  onPerPage?: (perPage: number) => void;
  /**
   * `look="admin"`: keep the pager (summary and rows per page) on a single page of results, so the rows-per-page control stays
   * reachable. It is still hidden when there are no rows. Default false (unchanged: hidden on one page).
   */
  alwaysShow?: boolean;
};

export type PaginationProps = NumberedProps | FooterProps;
