import { useT } from '@/lib/i18n/I18nProvider';
import { SiteButton, SiteInput } from '@site/ui/controls';
import { PhonePicker } from '../phone/PhonePicker';
import type { HomeProps } from '../schema';
import { BellAlertIcon, CalendarDaysIcon } from './icons';

function Eyebrow({ text }: { text: string }) {
  return (
    <p className="tl-kicker tl-waiting-list__eyebrow">
      <span className="tl-waiting-list__eyebrow-badge" aria-hidden="true">
        <BellAlertIcon size={14} />
      </span>
      <span>{text}</span>
    </p>
  );
}

/**
 * The waiting-list band and its dialog (P:resources/views/public/partials/waiting-list-section.blade.php), shown only while the
 * list is open. The page is cached, so the form carries no CSRF token: enhance/home.ts asks /csrf-token before it posts, and
 * fills the country list from `phoneCountriesUrl` when the dialog first opens. Without JS the dialog stays closed, as in production.
 */
export function WaitingListSection({ waitingList }: { waitingList: NonNullable<HomeProps['waitingList']> }) {
  const { t } = useT();
  const { limits } = waitingList;

  return (
    <section
      className="tl-section tl-section--waiting-list"
      id="waiting-list"
      aria-labelledby="tl-waiting-list-heading"
      data-waiting-list-section
      data-waiting-list-modal
      data-waiting-list-modal-open="false"
    >
      <div className="tl-waiting-list tl-reveal">
        <article className="tl-waiting-list__card">
          <div className="tl-waiting-list__copy">
            <Eyebrow text={t('marketing.waitlist.kicker')} />
            <h2 id="tl-waiting-list-heading">{t('marketing.waitlist.section_heading')}</h2>
            <p className="tl-waiting-list__lead">{t('marketing.waitlist.launch_copy')}</p>
          </div>

          <SiteButton className="tl-btn tl-btn--primary tl-waiting-list__trigger" data-waiting-list-open aria-expanded="false" aria-controls="tl-waiting-list-dialog">
            <span className="tl-waiting-list__trigger-launch" aria-hidden="true">
              <CalendarDaysIcon size={14} />
              <span>{t('marketing.waitlist.launch_chip')}</span>
            </span>
            {t('marketing.waitlist.join_cta')}
            {' '}
            <span className="tl-btn__arrow" aria-hidden="true">{'→'}</span>
          </SiteButton>
        </article>

        <div className="tl-waiting-list__modal-shell" data-waiting-list-modal-shell hidden>
          <SiteButton className="tl-waiting-list__modal-backdrop" data-waiting-list-close tabIndex={-1} aria-label={t('marketing.waitlist.close_dialog_aria_label')} />

          <div className="tl-waiting-list__modal" id="tl-waiting-list-dialog" data-waiting-list-dialog role="dialog" aria-modal="true" aria-labelledby="tl-waiting-list-modal-heading" tabIndex={-1}>
            <div className="tl-waiting-list__modal-head">
              <div className="tl-waiting-list__copy tl-waiting-list__copy--modal">
                <Eyebrow text={t('marketing.waitlist.kicker')} />
                <h2 id="tl-waiting-list-modal-heading">{t('marketing.waitlist.modal_heading')}</h2>
                <p className="tl-waiting-list__lead">{t('marketing.waitlist.launch_copy')}</p>
              </div>

              <SiteButton className="tl-waiting-list__close" data-waiting-list-close aria-label={t('marketing.waitlist.close_dialog_aria_label')}>
                <span aria-hidden="true">{'×'}</span>
              </SiteButton>
            </div>

            <div className="tl-waiting-list__modal-body">
              <div data-waiting-list-feedback aria-live="polite" />

              <form
                className="tl-waiting-list__form"
                method="POST"
                action={waitingList.action}
                noValidate
                data-waiting-list-form
                data-full-name-max={limits.fullName}
                data-phone-max={limits.phone}
                data-email-max={limits.email}
                data-phone-countries-url={waitingList.phoneCountriesUrl}
              >
                <div className="tl-waiting-list__grid">
                  <div className="tl-waiting-list__field">
                    <label htmlFor="waiting-list-full-name">
                      {t('marketing.waitlist.full_name_label')} <span className="tl-waiting-list__required">{t('marketing.waitlist.required_marker')}</span>
                    </label>
                    <SiteInput
                      id="waiting-list-full-name"
                      type="text"
                      name="full_name"
                      autoComplete="name"
                      minLength={2}
                      maxLength={limits.fullName}
                      required
                      data-waiting-list-field="full_name"
                    />
                    <p className="tl-waiting-list__error" data-waiting-list-error="full_name" hidden />
                  </div>

                  <div className="tl-waiting-list__field">
                    <label htmlFor="waiting-list-phone">
                      {t('marketing.waitlist.phone_label')} <span className="tl-waiting-list__required">{t('marketing.waitlist.required_marker')}</span>
                    </label>
                    <PhonePicker
                      id="waiting-list-phone"
                      name="phone"
                      countries={[]}
                      inputClassName="tl-waiting-list__phone-local"
                      e164Max={limits.phone}
                      placeholder={t('marketing.waitlist.phone_placeholder')}
                    />
                    <p className="tl-waiting-list__error" data-waiting-list-error="phone" hidden />
                  </div>

                  <div className="tl-waiting-list__field tl-waiting-list__field--full">
                    <label htmlFor="waiting-list-email">
                      {t('marketing.waitlist.email_label')} <span className="tl-waiting-list__optional">{t('marketing.waitlist.optional_label')}</span>
                    </label>
                    <SiteInput id="waiting-list-email" type="email" name="email" autoComplete="email" maxLength={limits.email} data-waiting-list-field="email" />
                    <p className="tl-waiting-list__error" data-waiting-list-error="email" hidden />
                  </div>
                </div>

                <div className="tl-waiting-list__actions">
                  <SiteButton type="submit" className="tl-btn tl-btn--primary" data-waiting-list-submit>
                    {t('marketing.waitlist.join_cta')}
                  </SiteButton>
                </div>
              </form>
            </div>
          </div>
        </div>
      </div>
    </section>
  );
}

/**
 * The success dialog of production's public-home.js, as a <template> the script clones into the body on the first success
 * (production builds the same markup in JS; the guard keeps raw controls out of .ts files). The script fills title and copy.
 */
export function WaitingListSuccessTemplate() {
  const { t } = useT();
  const close = t('marketing.waitlist.close_confirmation');

  return (
    <template data-waiting-list-success-template>
      <div
        className="tl-waiting-list-success"
        data-waiting-list-success-dialog
        role="dialog"
        aria-modal="true"
        aria-labelledby="tl-waiting-list-success-title"
        aria-describedby="tl-waiting-list-success-message"
        hidden
      >
        <SiteButton className="tl-waiting-list-success__backdrop" data-waiting-list-success-close tabIndex={-1} aria-label={close} />
        <div className="tl-waiting-list-success__panel" tabIndex={-1}>
          <SiteButton className="tl-waiting-list-success__close" data-waiting-list-success-close aria-label={close}>
            <span aria-hidden="true">&times;</span>
          </SiteButton>
          <div className="tl-waiting-list-success__icon" aria-hidden="true">
            <svg className="tl-waiting-list-success__pulse tl-waiting-list-success__pulse--animate" viewBox="0 0 48 48" focusable="false" aria-hidden="true">
              <path d="M6 25h8l4-10 7 20 5-14 4 4h8" />
            </svg>
          </div>
          <p className="tl-waiting-list-success__eyebrow">{t('marketing.waitlist.confirmed_kicker')}</p>
          <h2 id="tl-waiting-list-success-title">{t('marketing.waitlist.success_headline')}</h2>
          <p id="tl-waiting-list-success-message">{t('marketing.waitlist.confirmed_copy')}</p>
          <SiteButton className="tl-btn tl-btn--primary tl-waiting-list-success__ok" data-waiting-list-success-close>
            {t('marketing.waitlist.got_it')}
          </SiteButton>
        </div>
      </div>
    </template>
  );
}
