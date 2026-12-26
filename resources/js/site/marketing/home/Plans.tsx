import { useT } from '@/lib/i18n/I18nProvider';
import { SiteButton } from '@site/ui/controls';
import { RichText } from '../RichText';
import type { HomePlan, HomePageProps } from '../schema';

/** P:home.blade.php:279-290: the icons the plan cards `<use>`, and the billing script's discount badge. */
export function IconSprite() {
  return (
    <svg className="tl-icon-sprite" aria-hidden="true" focusable="false">
      <symbol id="tl-icon-check" viewBox="0 0 24 24">
        <path d="m5 13 4 4 10-10" />
      </symbol>
      <symbol id="tl-icon-x" viewBox="0 0 24 24">
        <path d="m18 6-12 12M6 6l12 12" />
      </symbol>
      <symbol id="tl-icon-tag" viewBox="0 0 24 24">
        <path d="M10.5 3h3.9a2 2 0 0 1 1.4.6l5.6 5.6a2 2 0 0 1 0 2.8l-6.9 6.9a2 2 0 0 1-2.8 0L5.5 12.5A2 2 0 0 1 5 11.1V7.2A4.2 4.2 0 0 1 10.5 3Z" />
        <circle cx="9.5" cy="9.5" r="1.2" />
      </symbol>
    </svg>
  );
}

function Icon({ id, className }: { id: 'check' | 'x' | 'tag'; className: string }) {
  return (
    <svg className={`${className} tl-icon`} aria-hidden="true">
      <use href={`#tl-icon-${id}`} />
    </svg>
  );
}

function Feature({ text, icon = 'check', className }: { text: string; icon?: 'check' | 'x'; className?: string }) {
  return (
    <li className={className}>
      <Icon id={icon} className="tl-public-plans__feature-icon" />
      <span>{text}</span>
    </li>
  );
}

/** One plan card as production renders it for the first billing period (1 month); enhance/home.ts re-renders the price on a switch. */
function PlanCard({ plan, contactUrl }: { plan: HomePlan; contactUrl: string }) {
  const { t } = useT();
  const period = plan.periods['1'] ?? null;
  const unavailable = period !== null && !period.available && !plan.contactOnly;
  const name = plan.name;

  return (
    <article
      className={`tl-public-plans__card${plan.recommended ? ' tl-public-plans__card--recommended' : ''}${unavailable ? ' tl-public-plans__card--unavailable' : ''}`}
      data-plan-id={plan.id}
      aria-label={t('marketing.features.plan_card_aria_label', { name })}
      data-reveal
    >
      <header className="tl-public-plans__card-header">
        {plan.recommended ? <p className="tl-public-plans__recommendation">{t('marketing.features.plan_recommended')}</p> : null}
        <h3 className="tl-public-plans__card-name">{name}</h3>
      </header>

      <div className="tl-public-plans__pricing" data-pricing-root aria-label={t('marketing.features.price_for_selected_period_aria_label')}>
        {plan.contactOnly ? (
          <p className="tl-public-plans__contact-price"><strong>{t('marketing.features.contact_us')}</strong></p>
        ) : period === null || !period.available ? (
          <div className="tl-public-plans__pricing-unavailable">
            <p className="tl-public-plans__pricing-unavailable-title">{t('marketing.features.not_offered')}</p>
            <p className="tl-public-plans__pricing-unavailable-copy">
              {t('marketing.features.plan_not_available', { period: t('marketing.features.billing_one_month') })}
            </p>
          </div>
        ) : (
          <p className="tl-public-plans__price">
            {period.originalPrice !== null ? <span className="tl-public-plans__price-original">{period.originalPrice}</span> : null}
            <span className="tl-public-plans__price-amount">{period.price}</span>
            <span className="tl-public-plans__price-qualifier">{t('marketing.features.price_per_month')}</span>
            {period.supporting !== null ? <span className="tl-public-plans__price-supporting">{period.supporting}</span> : null}
          </p>
        )}
      </div>

      <div data-discount-root>
        {period !== null && period.available && period.discount !== null ? (
          <div className="tl-public-plans__discount-badge" aria-label={t('marketing.features.active_discount_aria_label')}>
            <Icon id="tag" className="tl-public-plans__discount-icon" />
            <div className="tl-public-plans__discount-copy">
              <span className="tl-public-plans__discount-label">{period.discount.label}</span>
              <span className="tl-public-plans__discount-expiry">{period.discount.expiry}</span>
            </div>
          </div>
        ) : null}
      </div>

      <ul className="tl-public-plans__features" aria-label={t('marketing.features.plan_features_aria_label', { name })}>
        <li className="tl-public-plans__limits">
          <Icon id="check" className="tl-public-plans__feature-icon" />
          <span>
            {plan.contactOnly
              ? t('marketing.features.plan_capacity_tailored')
              : <RichText text={t('marketing.features.plan_limits', { patients: plan.maxPatients, count: plan.maxPatients, storage: plan.storage })} />}
          </span>
        </li>
        <Feature text={t('marketing.features.plan_feature_appointments_records')} />
        <Feature text={t('marketing.features.plan_feature_cases_sessions')} />
        <Feature text={t('marketing.features.plan_feature_progress_reports')} />
        {plan.tier === 'starter' ? (
          <>
            <Feature text={t('marketing.features.plan_feature_partial_analytics')} />
            <Feature text={t('marketing.features.plan_feature_whatsapp_reminders')} icon="x" className="tl-public-plans__feature--unavailable" />
          </>
        ) : null}
        {plan.tier === 'basic' ? (
          <>
            <Feature text={t('marketing.features.plan_feature_full_analytics')} />
            <Feature text={t('marketing.features.plan_feature_whatsapp_reminders')} className="tl-public-plans__feature--highlight" />
          </>
        ) : null}
      </ul>

      <a href={contactUrl} className="tl-btn tl-btn--primary tl-public-plans__cta" aria-label={t('marketing.features.discuss_plan_aria_label', { name })}>
        <span>{t('marketing.features.discuss_plan')}</span>
        {' '}
        <span className="tl-btn__arrow" aria-hidden="true">{'→'}</span>
      </a>
    </article>
  );
}

/** The static clinic card: custom-built TheraLink systems, not a priced plan. */
function CustomCard({ contactUrl }: { contactUrl: string }) {
  const { t } = useT();

  return (
    <article className="tl-public-plans__card tl-public-plans__card--custom" aria-label={t('marketing.features.custom_clinic_card_aria_label')} data-reveal>
      <header className="tl-public-plans__card-header">
        <p className="tl-public-plans__clinic-label">{t('marketing.features.for_clinics')}</p>
        <h3 className="tl-public-plans__card-name">{t('marketing.features.custom_plan_name')}</h3>
      </header>

      <div className="tl-public-plans__pricing" aria-label={t('marketing.features.custom_pricing_aria_label')}>
        <p className="tl-public-plans__contact-price"><strong>{t('marketing.features.contact_us')}</strong></p>
      </div>

      <p className="tl-public-plans__custom-lede">{t('marketing.features.custom_lede')}</p>

      <ul className="tl-public-plans__features" aria-label={t('marketing.features.custom_features_aria_label')}>
        <Feature text={t('marketing.features.custom_feature_workflows')} className="tl-public-plans__limits" />
        <Feature text={t('marketing.features.custom_feature_integrations')} />
        <Feature text={t('marketing.features.custom_feature_setup')} />
        <Feature text={t('marketing.features.custom_feature_support')} />
      </ul>

      <a href={contactUrl} className="tl-btn tl-btn--secondary tl-public-plans__cta" aria-label={t('marketing.features.custom_contact_aria_label')}>
        <span>{t('marketing.features.custom_contact')}</span>
        {' '}
        <span className="tl-btn__arrow" aria-hidden="true">{'→'}</span>
      </a>
    </article>
  );
}

/**
 * The billing script's data (P:public-subscription-plans.blade.php:5-22), in production's field names. A contact-only plan
 * sends no periods. The labels are the server's, so the script formats nothing.
 */
function payload({ periods, plans }: HomePageProps['plans']): string {
  const json = JSON.stringify({
    periods,
    plans: plans.map((plan) => ({
      id: plan.id,
      contact_only: plan.contactOnly,
      periods: Object.fromEntries(
        Object.entries(plan.periods).map(([months, period]) => [
          months,
          {
            available: period.available,
            has_discount: period.originalPrice !== null,
            base_display_label: period.originalPrice ?? period.price,
            discounted_display_label: period.price,
            supporting_price_label: period.supporting ?? '',
            discount: period.discount === null ? null : { label: period.discount.label, expiry_label: period.discount.expiry },
          },
        ]),
      ),
    })),
  });

  return json.replace(/</g, '\\u003c');
}

/** `#plans` (P:resources/views/partials/public-subscription-plans.blade.php): the billing switch and the cards. Hidden when no plan is active. */
export function HomePlans({ plans, contactUrl }: { plans: HomePageProps['plans']; contactUrl: string }) {
  const { t } = useT();

  if (plans.plans.length === 0) {
    return null;
  }

  return (
    <section className="tl-section tl-section--plans" id="plans">
      <div className="tl-section__heading tl-reveal">
        <p className="tl-kicker">{t('marketing.features.plans_kicker')}</p>
        <h2>{t('marketing.features.plans_heading')}</h2>
      </div>

      <div className="tl-public-plans" id="tl-public-plans">
        <div className="tl-public-plans__billing-bar" aria-label={t('marketing.features.billing_period_aria_label')} data-reveal>
          <span className="tl-public-plans__billing-label">{t('marketing.features.billing_period_label')}</span>
          <div className="tl-public-plans__billing-toggle" data-billing-toggle role="group" aria-label={t('marketing.features.billing_months_aria_label')}>
            {plans.periods.map((months) => (
              <SiteButton
                key={months}
                className={`tl-public-plans__billing-toggle-btn${months === 1 ? ' tl-public-plans__billing-toggle-btn--active' : ''}`}
                data-billing-months={months}
                aria-pressed={months === 1}
              >
                {months === 1 ? t('marketing.features.billing_one_month_short') : t('marketing.features.billing_months_short', { months })}
              </SiteButton>
            ))}
          </div>
        </div>

        <div className="tl-public-plans__grid">
          {plans.plans.map((plan) => (
            <PlanCard key={plan.id} plan={plan} contactUrl={contactUrl} />
          ))}
          <CustomCard contactUrl={contactUrl} />
        </div>
      </div>

      <script type="application/json" id="tl-plans-payload" dangerouslySetInnerHTML={{ __html: payload(plans) }} />
    </section>
  );
}
