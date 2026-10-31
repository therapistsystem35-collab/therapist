/*
 * Public booking pages: small progressive enhancements. Every page works without this file.
 *
 *  - [data-otp]    six digit boxes in place of the single code field: auto advance, backspace goes back,
 *                  arrow keys, paste of the whole code.
 *  - [data-resend] the "Resend in 0:45" countdown on the resend link.
 *  - [data-copy]   "Copy link" for the manage link. Without the clipboard API (or when it is refused) the link
 *                  field is selected for a press and hold. [data-share] adds the share sheet on touch devices.
 *  - [data-persist-form] a language switch keeps what was typed on the details step.
 *  - [data-country] shows the select as the flag and the code, which follow the choice, as does the
 *                  number's placeholder.
 *  - [data-booking-calendar] picking a day loads its times in place (GET /book/{code}/times?date=)
 *                  instead of reloading the page, with a skeleton while it loads, then scrolls the times
 *                  into view and says what loaded. Any failure falls back to following the day's link.
 *  - form[method=post] the pressed button shows a spinner and a second press is ignored until the next page.
 *  - a.tlb-btn     a link drawn as a button that opens another page does the same.
 *  - [data-booking-calendar] arrow keys move between the open days (one tab stop, roving tabindex).
 *  - [aria-invalid] after a failed submit, the first field with an error gets the focus.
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

    let sent = '';

    // The sixth digit sends the form, once per code: a wrong code comes back as a new page anyway.
    const sync = () => {
        collector.value = boxes.map((box) => box.value).join('');

        if (/^\d{6}$/.test(collector.value) && collector.value !== sent && typeof root.requestSubmit === 'function') {
            sent = collector.value;
            root.requestSubmit();
        }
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

    // After a wrong code the first box is the one to type in again.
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
    const picker = select.closest('[data-country-picker]');
    const flag = picker?.querySelector('[data-country-flag]');
    const dial = picker?.querySelector('[data-country-dial]');
    const phone = document.querySelector(select.dataset.phoneField);

    if (picker) {
        picker.dataset.enhanced = 'true';
    }

    // A flag that does not load leaves the code on its own, never a broken image.
    flag?.addEventListener('error', () => {
        flag.hidden = true;
    });

    select.addEventListener('change', () => {
        const option = select.selectedOptions[0];

        if (!option) {
            return;
        }

        if (flag && option.dataset.flag) {
            flag.hidden = false;
            flag.src = option.dataset.flag;
        }

        if (dial) {
            dial.textContent = `+${option.dataset.dial ?? ''}`;
        }

        if (phone && option.dataset.example) {
            phone.placeholder = option.dataset.example;
        }
    });
}

const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// Grey bars in the shape of the heading and two rows of chips, while a day's times load.
function timesSkeleton() {
    const wrap = document.createElement('div');
    wrap.setAttribute('aria-hidden', 'true');
    wrap.innerHTML = '<div class="tlb-skeleton mb-2 h-6 w-3/5"></div><div class="tlb-skeleton mb-5 h-4 w-2/5"></div>'
        + `<div class="tlb-chips">${'<div class="tlb-skeleton h-12"></div>'.repeat(8)}</div>`;

    return wrap;
}

// "2026-11-04" moved by a number of days, as the same form.
function shiftDate(date, days) {
    const day = new Date(`${date}T00:00:00Z`);
    day.setUTCDate(day.getUTCDate() + days);

    return day.toISOString().slice(0, 10);
}

/*
 * One tab stop for the month: the picked day (or the first open one) is in the tab order, the others are
 * reached with the arrow keys. Left and right go to the open day before or after (mirrored on an Arabic
 * page), up and down to the open day a week away or the nearest one past it, Home and End to the first
 * and last. Enter follows the day's link as before. Returns the function that moves the tab stop.
 */
function initCalendarKeys(root) {
    const grid = root.querySelector('[data-cal-grid]');
    const days = () => Array.from(root.querySelectorAll('[data-cal-day]'));
    const rove = (target) => days().forEach((day) => {
        day.tabIndex = day === target ? 0 : -1;
    });

    if (!grid) {
        return () => {};
    }

    rove(root.querySelector('[data-cal-day][aria-current="true"]') ?? days()[0]);
    if (grid.dataset.keysHint) {
        grid.setAttribute('aria-describedby', grid.dataset.keysHint);
    }

    grid.addEventListener('keydown', (event) => {
        const current = event.target.closest('[data-cal-day]');

        if (!current || event.altKey || event.ctrlKey || event.metaKey) {
            return;
        }

        const all = days();
        const index = all.indexOf(current);
        const rtl = window.getComputedStyle(grid).direction === 'rtl';
        let next;

        switch (event.key) {
            case 'ArrowRight':
                next = all[index + (rtl ? -1 : 1)];
                break;
            case 'ArrowLeft':
                next = all[index + (rtl ? 1 : -1)];
                break;
            case 'ArrowDown': {
                const target = shiftDate(current.dataset.calDay, 7);
                next = all.find((day) => day.dataset.calDay >= target);
                break;
            }
            case 'ArrowUp': {
                const target = shiftDate(current.dataset.calDay, -7);
                next = [...all].reverse().find((day) => day.dataset.calDay <= target);
                break;
            }
            case 'Home':
                next = all[0];
                break;
            case 'End':
                next = all[all.length - 1];
                break;
            default:
                return;
        }

        event.preventDefault();

        if (next) {
            rove(next);
            next.focus();
        }
    });

    return rove;
}

function initCalendar(root) {
    const url = root.dataset.timesUrl;
    const slot = root.querySelector('[data-times-slot]');
    const status = root.querySelector('[data-times-status]');
    const rove = initCalendarKeys(root);

    if (!url || !slot) {
        return;
    }

    const pick = async (date, link) => {
        slot.setAttribute('aria-busy', 'true');
        slot.replaceChildren(timesSkeleton());
        if (status) {
            status.textContent = status.dataset.loadingLabel ?? '';
        }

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
            slot.removeAttribute('aria-busy');
            // A short fade so the times do not snap in after the skeleton. Opacity only; none when motion is reduced.
            if (!reducedMotion()) {
                slot.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 150, easing: 'cubic-bezier(0.23, 1, 0.32, 1)' });
            }
            slot.querySelectorAll('form[method="post"]').forEach(initSubmitOnce);
            root.querySelectorAll('[data-cal-day]').forEach((day) => {
                if (day.dataset.calDay === date) {
                    day.setAttribute('aria-current', 'true');
                } else {
                    day.removeAttribute('aria-current');
                }
            });
            rove(link);
            window.history.replaceState(null, '', link.href);

            // The new section is not a live region (it was just replaced), so the status line says it.
            if (status) {
                status.textContent = slot.querySelector('#times-title')?.textContent.trim() ?? '';
            }

            // On a phone the times land under the calendar, off screen: bring the top of them up.
            const times = slot.querySelector('[data-times]');
            if (times && times.getBoundingClientRect().top > window.innerHeight * 0.6) {
                times.scrollIntoView({ behavior: reducedMotion() ? 'auto' : 'smooth', block: 'start' });
            }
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
const INITIALS_CLASS = 'inline-flex size-12 flex-none items-center justify-center rounded-full bg-tl-blue-dark text-base font-bold text-white';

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

        if (!reducedMotion() && typeof next.animate === 'function') {
            next.animate([{ opacity: 0, transform: 'scale(0.9)' }, { opacity: 1, transform: 'scale(1)' }], { duration: 240, easing: 'ease-out' });
        }
    });
}

/*
 * Submit buttons stay enabled. A form sent with an unticked box (data-required-message) says why next to
 * the box, and nothing is sent, so the Turnstile token is not spent on a request that would fail anyway.
 * A press before the bot check has its token is held and sent by itself (components/turnstile-scripts,
 * which catches it before this runs). The server checks both again.
 */
function showFieldError(field, message) {
    const id = `${field.id}-error`;
    let error = document.getElementById(id);

    if (!error) {
        error = document.createElement('p');
        error.id = id;
        error.className = 'mt-2 mb-0 text-sm font-semibold text-tl-danger';
        error.setAttribute('data-field-error', '');
        (field.closest('label') ?? field).insertAdjacentElement('afterend', error);
    }

    error.textContent = message;
    field.setAttribute('aria-invalid', 'true');
    field.setAttribute('aria-describedby', id);
}

function initSubmitGate(form) {
    form.addEventListener('submit', (event) => {
        const unticked = form.querySelector('input[type="checkbox"][data-required-message]:not(:checked)');

        if (!unticked) {
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();
        showFieldError(unticked, unticked.dataset.requiredMessage);
        unticked.focus();
    });

    form.querySelectorAll('input[type="checkbox"][data-required-message]').forEach((box) => {
        box.addEventListener('change', () => {
            if (box.checked) {
                box.removeAttribute('aria-invalid');
                document.getElementById(`${box.id}-error`)?.remove();
            }
        });
    });
}

/*
 * After a no match: Try again clears the file number and puts the focus in it.
 */
function initTryAgain(link) {
    link.addEventListener('click', (event) => {
        const field = document.getElementById(link.dataset.tryAgain);

        if (!field) {
            return;
        }

        event.preventDefault();
        field.value = '';
        field.focus();
    });
}

/*
 * One press per submit. The pressed button gets aria-busy (a spinner in the CSS) and any further submit of
 * that form is dropped until the next page. Buttons are not disabled: a disabled button would drop its own
 * name and value (the landing and location choices are those). Coming back with the browser's Back button
 * restores the page from its cache, so the state is cleared on pageshow.
 */
function initSubmitOnce(form) {
    const live = document.querySelector('[data-busy-status]');

    form.addEventListener('submit', (event) => {
        if (form.dataset.submitting === 'true') {
            event.preventDefault();

            return;
        }

        const button = event.submitter ?? form.querySelector('button[type="submit"]');
        form.dataset.submitting = 'true';
        button?.setAttribute('aria-busy', 'true');
        if (live) {
            live.textContent = live.dataset.label ?? '';
        }
    });

    window.addEventListener('pageshow', () => {
        delete form.dataset.submitting;
        form.querySelectorAll('[aria-busy="true"]').forEach((button) => button.removeAttribute('aria-busy'));
        if (live) {
            live.textContent = '';
        }
    });
}

/*
 * A link drawn as a button that opens another page (Manage your booking, Cancel request, Pick another day)
 * gets the same spinner as a sent form, and a second press is ignored until that page comes. Links that
 * leave this page in place are left alone: a new tab, tel:, an in-page anchor, the calendar file
 * ([data-no-busy]) and the next day button the calendar loads in place.
 */
const BUSY_LINK = 'a.tlb-btn[href]:not([target]):not([href^="tel:"]):not([href^="#"]):not([data-no-busy]):not([data-next-day])';

function initBusyLinks() {
    const live = document.querySelector('[data-busy-status]');

    document.addEventListener('click', (event) => {
        const link = event.target.closest(BUSY_LINK);

        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        if (link.getAttribute('aria-busy') === 'true') {
            event.preventDefault();

            return;
        }

        link.setAttribute('aria-busy', 'true');
        if (live) {
            live.textContent = live.dataset.label ?? '';
        }
    });

    window.addEventListener('pageshow', () => {
        document.querySelectorAll(`${BUSY_LINK}[aria-busy="true"]`).forEach((link) => link.removeAttribute('aria-busy'));
    });
}

/*
 * After a failed submit: the first field with an error gets the focus, so it is on screen and its error is
 * read with it. The links in the error list at the top go to their field; the code boxes stand in for the
 * plain code field when they replaced it.
 */
function fieldFor(name) {
    const field = document.getElementById(name);

    if (field && !field.hidden && !field.disabled) {
        return field;
    }

    return name === 'code' ? document.querySelector('[data-otp-box]') : null;
}

function initErrorFocus() {
    document.querySelectorAll('[data-error-link]').forEach((link) => {
        link.addEventListener('click', (event) => {
            const field = fieldFor(link.dataset.errorLink);

            if (field) {
                event.preventDefault();
                field.focus();
            }
        });
    });

    const first = document.querySelector('[data-error-link]');
    const field = first ? fieldFor(first.dataset.errorLink) : null;

    if (field && !field.matches('[data-otp-box]')) {
        field.focus();
    }
}

document.querySelectorAll('[data-otp]').forEach(initOtp);
// The gate first: it stops a submit before initSubmitOnce marks the form as sending.
document.querySelectorAll('form[method="post"]').forEach(initSubmitGate);
document.querySelectorAll('form[method="post"]').forEach(initSubmitOnce);
document.querySelectorAll('[data-try-again]').forEach(initTryAgain);
document.querySelectorAll('[data-booking-calendar]').forEach(initCalendar);
document.querySelectorAll('[data-resend]').forEach(initResend);
document.querySelectorAll('[data-country]').forEach(initCountry);
document.querySelectorAll('[data-copy]').forEach(initCopy);
document.querySelectorAll('[data-share]').forEach(initShare);
document.querySelectorAll('[data-persist-form]').forEach(initLanguagePersist);
document.querySelectorAll('[data-therapist-id]').forEach(initLivePhoto);
initBusyLinks();
initErrorFocus();
