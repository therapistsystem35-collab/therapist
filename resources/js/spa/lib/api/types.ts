/** Response pieces shared by every area's API module (lib/api/<panel>/<area>.ts). */

export type Option = { value: string; label: string };

/** A picker row the server names by its EncryptedId: plans, categories, locations, templates. */
export type NamedOption = { id: string; name: string };

/** A picker row whose label the server composed (e.g. "Name · email"). */
export type LabeledOption = { id: string; label: string };

/** App\Domains\Patients\Support\NationalityHelper::options(). */
export type NationalityOption = { iso: string; name: string; label: string; flag: string; pinned: boolean };

/** The change-password form of the physio settings and the patient profile; the names are the 422 keys. */
export type PasswordFields = { current_password: string; password: string; password_confirmation: string };

/** Pagination meta of a page-of-rows answer. */
export type PageMeta = { total: number; per_page: number; current_page: number; has_more: boolean };

/** Pagination meta of a numbered-pages answer (Laravel's length-aware paginator). */
export type NumberedPageMeta = { total: number; per_page: number; current_page: number; last_page: number };

/** NumberedPageMeta with the 1-based row range of the page (`null` when empty). */
export type RangePageMeta = NumberedPageMeta & { from: number | null; to: number | null };

/** App\Http\Resources\MutationResultResource. */
export type Created = { data: { id: string } };
export type Updated = { data: { updated: true } };
export type Deleted = { data: { deleted: true } };
export type Saved = { data: { saved: true } };
