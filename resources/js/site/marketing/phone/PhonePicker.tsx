import { useT } from '@/lib/i18n/I18nProvider';
import { SiteButton, SiteInput } from '@site/ui/controls';

/** One country of the picker (App\Domains\Patients\Support\PhoneCountryHelper::options(), without the example number). */
export interface PhoneCountry {
  iso: string;
  name: string;
  dial: string;
  label: string;
  flag: string;
}

/** What the trigger shows before the list arrives, or when it is empty: Lebanon, PhoneCountryHelper::DEFAULT_ISO. */
const FALLBACK: PhoneCountry = { iso: 'LB', name: '', dial: '961', label: '', flag: 'https://flagcdn.com/24x18/lb.png' };

/**
 * Production's phone-country-input-static (resources/views/components): a flag trigger with a searchable panel of every
 * country, the local number input (no name, so it never posts) and a hidden input named `name` that carries the E.164 value.
 * The markup is complete without JS; enhance/phonePicker.ts opens the panel, filters it, formats the digits and keeps the
 * hidden value in step. Pass `countries` for the full list, or [] to fill the panel later (renderOptions).
 */
export function PhonePicker({
  id,
  name = 'phone',
  countries,
  selectedIso = 'LB',
  local = '',
  value = '',
  inputClassName,
  placeholder,
  describedBy,
  invalid = false,
  e164Max = 30,
}: {
  id: string;
  name?: string;
  countries: PhoneCountry[];
  selectedIso?: string;
  local?: string;
  /** The stored E.164 number, for the hidden input. */
  value?: string;
  /** The class of the local number input (the page's own field style). */
  inputClassName?: string;
  placeholder: string;
  /** An external feedback region, when the form handles its own validation. */
  describedBy?: string;
  invalid?: boolean;
  e164Max?: number;
}) {
  const { t } = useT();
  const selected = countries.find((country) => country.iso === selectedIso) ?? countries[0] ?? FALLBACK;

  return (
    <div className="phone-country-input phone-country-input--static" data-phone-country-static data-selected-iso={selected.iso} data-local={local}>
      <div className="flag-select" data-static-flag-select>
        <SiteButton className="flag-select__trigger" data-static-flag-trigger aria-haspopup="listbox" aria-expanded="false">
          <span className="flag-select__trigger-inner">
            <img className="flag-select__flag" src={selected.flag} alt={selected.name} loading="lazy" decoding="async" data-static-flag />
            <span className="flag-select__dial" data-static-dial dir="ltr">+{selected.dial}</span>
          </span>
        </SiteButton>

        <div className="flag-select__panel" data-static-flag-panel hidden>
          <SiteInput type="search" className="flag-select__search" data-static-flag-search placeholder={t('marketing.waitlist.country_search_placeholder')} aria-label={t('marketing.waitlist.country_search_placeholder')} />
          <div className="flag-select__options" role="listbox" data-static-flag-options>
            {countries.map((country) => (
              <SiteButton
                key={country.iso}
                className="flag-select__option"
                data-static-flag-option
                data-iso={country.iso}
                data-name={country.name}
                data-dial={country.dial}
                data-flag={country.flag}
                role="option"
                aria-selected={country.iso === selected.iso}
              >
                <img className="flag-select__flag" src={country.flag} alt={country.name} loading="lazy" decoding="async" data-static-flag />
                <span className="flag-select__option-main">{country.name}</span>
                <span className="flag-select__option-meta" dir="ltr">+{country.dial}</span>
              </SiteButton>
            ))}
          </div>
        </div>
      </div>

      <div className="phone-country-input__local">
        <SiteInput
          id={id}
          type="tel"
          className={inputClassName}
          placeholder={placeholder}
          inputMode="numeric"
          autoComplete="tel-national"
          maxLength={selected.iso === 'LB' ? 10 : 19}
          defaultValue={local}
          data-static-local
          aria-describedby={describedBy}
          aria-invalid={invalid ? true : undefined}
        />
        {describedBy ? null : <p className="phone-country-input__error" data-static-local-error hidden />}
      </div>

      <SiteInput id={`${id}-e164`} name={name} type="hidden" defaultValue={value} maxLength={e164Max} data-static-hidden />
    </div>
  );
}
