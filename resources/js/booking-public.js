/*
 * Public booking pages: small progressive enhancements. Every page works without this file.
 *
 *  - [data-otp]    six digit boxes in place of the single code field: auto advance, backspace goes back,
 *                  arrow keys, paste of the whole code.
 *  - [data-resend] the "Resend in 0:45" countdown on the resend link.
 *  - [data-copy]   "Copy link" for the manage link. Without the clipboard API (or when it is refused) the link
 *                  field is selected for a press and hold. [data-share] adds the share sheet on touch devices.
 *  - [data-persist-form] a language switch keeps what was typed on the details step.
 *  - [data-country] the flag next to the country code follows the selected country.
 *  - [data-booking-calendar] picking a day loads its times in place (GET /book/{code}/times?date=)
 *                  instead of reloading the page. Any failure falls back to following the day's link.
 *  - [data-therapist-id] the header photo follows a change made in Profile settings in another tab of the
 *                  same browser (BroadcastChannel), without a reload.
 */

function initOtp(root) {
    const boxes = Array.from(root.querySelectorAll('[data-otp-box]'));
    const collector = root.querySelector('[data-otp-value]');
    const fallback = root.querySelector('[data-otp-fallback]');
    const wrap = root.querySelector('[data-otp-boxes]');

    if (boxes.length === 0 || !collector || !wrap) {
        return;
    }

    if (fallback) {
        fallback.hidden = true;
        fallback.disabled = true;
    }
    wrap.hidden = false;
    collector.disabled = false;

    const sync = () => {
        collector.value = boxes.map((box) => box.value).join('');
    };

    const fill = (start, digits) => {
        digits.split('').slice(0, boxes.length - start).forEach((digit, offset) => {
            boxes[start + offset].value = digit;
        });
        sync();
        boxes[Math.min(start + digits.length, boxes.length - 1)].focus();
    };

    boxes.forEach((box, index) => {
        box.addEventListener('input', () => {
            const digits = box.value.replace(/\D/g, '');
            box.value = '';

            if (digits !== '') {
                fill(index, digits);
            } else {
                sync();
            }
        });

        box.addEventListener('keydown', (event) => {
            if (event.key === 'Backspace' && box.value === '' && index > 0) {
                boxes[index - 1].value = '';
                boxes[index - 1].focus();
                sync();
                event.preventDefault();
            } else if (event.key === 'ArrowLeft' && index > 0) {
                boxes[index - 1].focus();
                event.preventDefault();
            } else if (event.key === 'ArrowRight' && index < boxes.length - 1) {
                boxes[index + 1].focus();
                event.preventDefault();
            }
        });

        box.addEventListener('paste', (event) => {
            const digits = (event.clipboardData?.getData('text') ?? '').replace(/\D/g, '');

            if (digits !== '') {
                event.preventDefault();
                fill(0, digits);
            }
        });

        box.addEventListener('focus', () => box.select());
    });

    boxes[0].focus();
}

function initResend(button) {
    let left = Number.parseInt(button.dataset.seconds ?? '0', 10);
    const waiting = button.dataset.labelWait ?? '';
    const ready = button.dataset.labelReady ?? button.textContent;

    if (!Number.isFinite(left) || left <= 0) {
        return;
    }

    const label = () => {
        const time = `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`;
        button.textContent = waiting.replace(':time', time);
    };

    // A link cannot be disabled: it is marked and its clicks are ignored until the countdown ends.
    const hold = (event) => event.preventDefault();

    button.setAttribute('aria-disabled', 'true');
    button.classList.add('opacity-60');
    button.addEventListener('click', hold);
    label();

    const timer = window.setInterval(() => {
        left -= 1;

        if (left <= 0) {
            window.clearInterval(timer);
            button.removeAttribute('aria-disabled');
            button.classList.remove('opacity-60');
            button.removeEventListener('click', hold);
            button.textContent = ready;

            return;
        }

        label();
    }, 1000);
}

function selectField(field) {
    field.focus();
    field.select();
    field.setSelectionRange(0, field.value.length);
}

function initCopy(button) {
    const scope = button.parentElement;
    const fallback = scope.querySelector('[data-copy-fallback]');
    const field = fallback?.querySelector('[data-copy-field]');
    const text = button.querySelector('span') ?? button;
    const label = text.textContent;

    // The link field is always there to select and press-and-hold; it is also what a tap on it does.
    field?.addEventListener('focus', () => selectField(field));
    field?.addEventListener('click', () => selectField(field));

    // No Clipboard API (some in-app browsers, plain http): the selectable field stays as it is.
    if (!navigator.clipboard?.writeText) {
        return;
    }

    button.hidden = false;
    if (fallback) {
        fallback.hidden = true;
    }

    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(button.dataset.copy ?? '');
            text.textContent = button.dataset.copiedLabel ?? label;
            window.setTimeout(() => {
                text.textContent = label;
            }, 2000);
        } catch (error) {
            // Refused by the browser: show the field, selected, with "Press and hold to copy".
            if (fallback) {
                fallback.hidden = false;
            }
            if (field) {
                selectField(field);
            }
        }
    });
}

// Share sheet on touch devices that have one (phones, iPads). Desktop browsers keep Copy link.
function initShare(button) {
    if (typeof navigator.share !== 'function' || !window.matchMedia('(pointer: coarse)').matches) {
        return;
    }

    button.hidden = false;

    button.addEventListener('click', async () => {
        try {
            await navigator.share({ title: button.dataset.shareTitle ?? document.title, url: button.dataset.share ?? '' });
        } catch (error) {
            // Closing the sheet is an AbortError and is not a failure; anything else shows the selectable link.
            if (error?.name !== 'AbortError') {
                const fallback = button.parentElement.querySelector('[data-copy-fallback]');
                const field = fallback?.querySelector('[data-copy-field]');

                if (fallback) {
                    fallback.hidden = false;
                }
                if (field) {
                    selectField(field);
                }
            }
        }
    });
}

/*
 * Language switch keeps what was typed. The switch is a normal link to the same page with ?lang=, so the
 * form's values are held in sessionStorage for the moment between the click and the reloaded page, then
 * put back and removed. Names, phone numbers and file numbers are never kept any longer than that.
 */
const PERSIST_SKIP = new Set(['_token', 'website', 'idempotency_key', 'cf-turnstile-response']);

function initLanguagePersist(form) {
    const key = `tlb-lang-switch:${window.location.pathname}`;

    try {
        const raw = window.sessionStorage.getItem(key);
        window.sessionStorage.removeItem(key);

        if (raw) {
            Object.entries(JSON.parse(raw)).forEach(([name, value]) => {
                const field = form.elements.namedItem(name);

                if (field && 'value' in field && (field.value === '' || field instanceof HTMLSelectElement)) {
                    field.value = value;
                    field.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });
        }
    } catch (error) {
        // Storage can be blocked (private mode, in-app browsers): the page works the same without it.
    }

    document.querySelectorAll('[data-locale-switcher] a[href]').forEach((link) => {
        link.addEventListener('click', () => {
            const values = {};

            Array.from(form.elements).forEach((field) => {
                if (field.name && !PERSIST_SKIP.has(field.name) && ['text', 'tel', 'select-one'].includes(field.type) && field.value !== '') {
                    values[field.name] = field.value;
                }
            });

            try {
                window.sessionStorage.setItem(key, JSON.stringify(values));
            } catch (error) {
                // see above
            }
        });
    });
}

function initCountry(select) {
    const flag = document.querySelector(select.dataset.country);

    if (!flag) {
        return;
    }

    select.addEventListener('change', () => {
        const code = select.selectedOptions[0]?.value.toLowerCase();

        if (code) {
            flag.src = `https://flagcdn.com/w40/${code}.png`;
        }
    });
}

function initCalendar(root) {
    const url = root.dataset.timesUrl;
    const slot = root.querySelector('[data-times-slot]');

    if (!url || !slot) {
        return;
    }

    const pick = async (date, link) => {
        slot.querySelector('[data-times]')?.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(`${url}?date=${encodeURIComponent(date)}`, {
                credentials: 'same-origin',
                headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            });

            if (!response.ok) {
                window.location.assign(link.href);

                return;
            }

            slot.innerHTML = await response.text();
            root.querySelectorAll('[data-cal-day]').forEach((day) => {
                day.setAttribute('aria-pressed', day.dataset.calDay === date ? 'true' : 'false');
            });
            window.history.replaceState(null, '', link.href);
        } catch (error) {
            window.location.assign(link.href);
        }
    };

    root.addEventListener('click', (event) => {
        const link = event.target.closest('[data-cal-day], [data-next-day]');

        if (!link || event.metaKey || event.ctrlKey || event.shiftKey) {
            return;
        }

        const date = link.dataset.calDay ?? link.dataset.nextDay;
        const day = root.querySelector(`[data-cal-day="${date}"]`);

        // A next day in another month is a normal page load, so the calendar shows that month.
        if (!day) {
            return;
        }

        event.preventDefault();
        pick(date, day);
    });
}

const PHOTO_CLASS = 'size-12 flex-none rounded-full object-cover';
const INITIALS_CLASS = 'inline-flex size-12 flex-none items-center justify-center rounded-full bg-tl-blue text-base font-bold text-white';

function initLivePhoto(root) {
    if (typeof BroadcastChannel !== 'function') {
        return;
    }

    const channel = new BroadcastChannel('theralink-therapist-photo');

    channel.addEventListener('message', (event) => {
        const data = event.data || {};

        if (String(data.therapistId) !== root.dataset.therapistId) {
            return;
        }

        const current = root.querySelector('[data-therapist-photo], [data-therapist-initials]');
        let next;

        if (data.photo) {
            next = document.createElement('img');
            next.className = PHOTO_CLASS;
            next.alt = '';
            next.width = 48;
            next.height = 48;
            next.setAttribute('data-therapist-photo', '');
            next.src = data.photo;
        } else {
            next = document.createElement('span');
            next.className = INITIALS_CLASS;
            next.setAttribute('aria-hidden', 'true');
            next.setAttribute('data-therapist-initials', '');
            next.textContent = data.initials || 'T';
        }

        if (current) {
            current.replaceWith(next);
        } else {
            root.prepend(next);
        }

        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches && typeof next.animate === 'function') {
            next.animate([{ opacity: 0, transform: 'scale(0.9)' }, { opacity: 1, transform: 'scale(1)' }], { duration: 240, easing: 'ease-out' });
        }
    });
}

document.querySelectorAll('[data-otp]').forEach(initOtp);
document.querySelectorAll('[data-booking-calendar]').forEach(initCalendar);
document.querySelectorAll('[data-resend]').forEach(initResend);
document.querySelectorAll('[data-country]').forEach(initCountry);
document.querySelectorAll('[data-copy]').forEach(initCopy);
document.querySelectorAll('[data-share]').forEach(initShare);
document.querySelectorAll('[data-persist-form]').forEach(initLanguagePersist);
document.querySelectorAll('[data-therapist-id]').forEach(initLivePhoto);
