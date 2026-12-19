import { useT } from '@/lib/i18n/I18nProvider';
import { SiteButton } from '@site/ui/controls';
import { NotFoundSpine } from './NotFoundSpine';
import { NotFoundStretchFigure } from './NotFoundStretchFigure';
import type { NotFoundPageProps } from './schema';

/** The four neck stretch steps, in order (`errors.not_found.steps.{key}`). */
const STEPS = [
  { key: 'tilt-right', copy: 'tilt_right' },
  { key: 'tilt-left', copy: 'tilt_left' },
  { key: 'chin', copy: 'chin' },
  { key: 'roll', copy: 'roll' },
] as const;

/**
 * Production's 404 (P:resources/views/errors/404.blade.php): a standalone page with the realign-the-spine puzzle and a neck stretch.
 * DOM order is the phone order and the reading order: text and buttons, then the game, then the stretch. On wider screens the
 * grid places the spine in a left column. enhance/not-found.ts adds the puzzle, the "Go back" button and the stretch;
 * without it the spine renders aligned and those controls stay hidden.
 * The copy is English in both languages, as production's is (lang/ar/errors.php holds the same text).
 */
export function NotFoundPage({ isGuest, homeUrl, stretchSeconds, game }: NotFoundPageProps) {
  const { t } = useT();
  const [helpBefore, helpAfter] = t('errors.not_found.game_help', {
    noun: t(game.displacedCount === 1 ? 'errors.not_found.game_bone' : 'errors.not_found.game_bones'),
  }).split(':count');

  // Filled in by hand: the translator would turn the number into Arabic digits, and production's 404 stays English.
  const stretchLabel = t('errors.not_found.stretch_toggle').replace(':seconds', String(stretchSeconds));

  return (
    <main className="nf-page tl-support-background">
      <div className="nf-card">
        <div className="nf-content">
          <img className="nf-logo" src="/Images/Logo-dashboards.svg" alt={t('errors.not_found.logo_alt')} width={151} height={40} />
          <p className="nf-code">{t('errors.not_found.code')}</p>
          <h1 className="nf-title" tabIndex={-1} data-nf-title="">{t('errors.not_found.heading')}</h1>
          <p className="nf-message" data-nf-message="">{t('errors.not_found.message')}</p>

          <div className="nf-actions">
            <a className="nf-btn nf-btn--primary" href={homeUrl} data-nf-home="">
              {t(isGuest ? 'errors.not_found.back_to_home' : 'errors.not_found.back_to_dashboard')}
            </a>
            {isGuest ? null : (
              <SiteButton className="nf-btn nf-btn--outline" data-nf-back="" hidden>{t('errors.not_found.go_back')}</SiteButton>
            )}
          </div>
        </div>

        <div
          className="nf-illustration"
          data-nf-game=""
          data-displaced-count={game.displacedCount}
          data-snap-distance={game.snapDistance}
          data-key-step={game.keyStep}
          data-idle-hint-seconds={game.idleHintSeconds}
        >
          <NotFoundSpine />

          <div className="nf-game" data-nf-game-panel="" hidden>
            <p className="nf-game__help">{helpBefore}<span data-nf-game-count="">{game.displacedCount}</span>{helpAfter}</p>
            <p className="nf-game__tip">
              <svg className="nf-game__tip-icon" viewBox="-6 -6 12 12" aria-hidden="true" focusable="false">
                <circle r="5" />
                <path d="M2.3 -1.6A2.7 2.7 0 1 0 2.4 1.4M2.3 -1.6L2.6 -3.6M2.3 -1.6L0.4 -1.2" />
              </svg>
              {t('errors.not_found.game_tip')}
            </p>
            {/* Read with each loose bone; shown only while one has keyboard focus. */}
            <p className="nf-game__keys" id="nf-game-keys">{t('errors.not_found.game_keys')}</p>
            <p className="nf-game__progress" aria-live="polite" data-nf-game-progress=""></p>
            <SiteButton className="nf-text-btn" data-nf-game-reset="" hidden>{t('errors.not_found.shuffle')}</SiteButton>
          </div>
        </div>

        <div className="nf-stretch" data-nf-stretch="" data-stretch-seconds={stretchSeconds} hidden>
          <SiteButton className="nf-text-btn nf-stretch__toggle" data-nf-stretch-toggle="" aria-expanded="false" aria-controls="nf-stretch-panel">
            <svg className="nf-stretch__icon" viewBox="0 0 16 16" aria-hidden="true" focusable="false">
              <path d="M4 6l4 4 4-4" />
            </svg>
            <span data-nf-stretch-label="">{stretchLabel}</span>
          </SiteButton>

          <section className="nf-stretch__panel" id="nf-stretch-panel" aria-labelledby="nf-stretch-title" hidden>
            <h2 className="nf-stretch__title" id="nf-stretch-title" tabIndex={-1}>{t('errors.not_found.stretch_title')}</h2>

            <div className="nf-stretch__stage">
              <NotFoundStretchFigure />

              <div className="nf-ring" aria-hidden="true">
                <svg className="nf-ring__svg" viewBox="0 0 120 120">
                  <circle className="nf-ring__track" cx="60" cy="60" r="52" />
                  <circle className="nf-ring__progress" cx="60" cy="60" r="52" data-nf-ring="" />
                </svg>
                <span className="nf-ring__count">
                  <span className="nf-ring__number" data-nf-count="">{stretchSeconds}</span>
                  <span className="nf-ring__unit">{t('errors.not_found.seconds')}</span>
                </span>
              </div>

              <div className="nf-stretch__info">
                <p className="nf-stretch__now" data-nf-now="">
                  <span className="nf-stretch__now-name" data-nf-now-name=""></span>
                  <span className="nf-stretch__now-text" data-nf-now-text=""></span>
                </p>
                <p className="nf-stretch__done" data-nf-done="" hidden>{t('errors.not_found.done')}</p>
                <SiteButton className="nf-btn nf-btn--outline nf-btn--small" data-nf-restart="" hidden>{t('errors.not_found.restart')}</SiteButton>
              </div>
            </div>

            <ol className="nf-steps">
              {STEPS.map((step) => (
                <li key={step.key} className="nf-steps__item" data-nf-step={step.key} data-nf-step-text={t(`errors.not_found.steps.${step.copy}.text`)}>
                  {t(`errors.not_found.steps.${step.copy}.name`)}
                </li>
              ))}
            </ol>
          </section>
        </div>

        <p className="nf-visually-hidden" aria-live="polite" data-nf-live=""></p>
      </div>
    </main>
  );
}
