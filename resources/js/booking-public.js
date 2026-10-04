/*
 * Public booking pages: small progressive enhancements. Every page works without this file.
 *
 *  - [data-otp]    six digit boxes in place of the single code field: auto advance, backspace goes back,
 *                  arrow keys, paste of the whole code.
 *  - [data-resend] the "Resend in 0:45" countdown on the resend link.
 *  - [data-copy]   "Copy link" for the manage link on the done page. Hidden without the clipboard API.
 *  - [data-country] the flag next to the country code follows the selected country.
 *  - [data-booking-calendar] picking a day loads its times in place (GET /book/{code}/times?date=)
 *                  instead of reloading the page. Any failure falls back to following the day's link.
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

function initCopy(button) {
    if (!navigator.clipboard) {
        return;
    }

    const label = button.textContent;
    button.hidden = false;

    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(button.dataset.copy ?? '');
            button.textContent = button.dataset.copiedLabel ?? label;
            window.setTimeout(() => {
                button.textContent = label;
            }, 2000);
        } catch (error) {
            button.hidden = true;
        }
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

document.querySelectorAll('[data-otp]').forEach(initOtp);
document.querySelectorAll('[data-booking-calendar]').forEach(initCalendar);
document.querySelectorAll('[data-resend]').forEach(initResend);
document.querySelectorAll('[data-country]').forEach(initCountry);
document.querySelectorAll('[data-copy]').forEach(initCopy);
