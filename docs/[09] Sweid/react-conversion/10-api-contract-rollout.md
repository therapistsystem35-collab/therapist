# API contract rollout

Done: every area follows the contract, and `tests/Unit/Architecture/ApiContractGuardTest.php` keeps it that way (no `api.*` call in a page or shell, no `response()->json(` and no literal rule array in an API controller).

- **PHP:** each endpoint answers through a Resource in `app/Http/Resources/<Panel>/<Area>/`. Labels come from a domain `Presenters/` class. Write answers use `MutationResultResource`. Validation rules live in a `*Rules` class under the domain's `Requests/`. Physio ids resolve through `Api/Physio/Support/PhysioRecords`, patient ids through `Api/Patient/Support/PatientRecords`.
- **TypeScript:** `resources/js/spa/lib/api/<panel>/<area>.ts` holds the response types, the `useQuery` hooks and the writes (`useApiMutation`). Every key of the area starts with one root key in `queryKeys.ts`, and every write invalidates that root. Form modals use `useFormModal`.
- **Pages** import hooks and types only. They don't call `api.*`, build URLs or map 422 errors.
- **Shared pages:** admin and physio exercises (`pages/shared/exercises/`) and templates (`pages/shared/templates/`) take a `panel` prop.

Areas, all done: admin subscription plans (reference), therapists, admins, templates, blog, money, patients and operations, system and analytics; physio appointments, patient profile, case pages and patient record, exercises, settings (split per tab), patients, subscription, income, analysis, templates, dashboard; patient portal; notifications and shell widgets.

Known issue found during the pilot: `SubscriptionPlanPricing::formatStorage(2048)` returns `2.0 GB`, because `2048 / 1024` is the int `2` and `2 === floor(2)` compares an int with a float. The public pricing pages use it too, so fixing it changes rendered output.
