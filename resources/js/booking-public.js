/*
 * Public booking pages: three small progressive enhancements. Every page works without this file.
 *
 *  - [data-otp]    six digit boxes in place of the single code field: auto advance, backspace goes back,
 *                  arrow keys, paste of the whole code.
 *  - [data-resend] the "Resend in 0:45" countdown on the resend button.
 *  - [data-country] the flag next to the country code follows the selected country.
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

    button.disabled = true;
    label();

    const timer = window.setInterval(() => {
        left -= 1;

        if (left <= 0) {
            window.clearInterval(timer);
            button.disabled = false;
            button.textContent = ready;

            return;
        }

        label();
    }, 1000);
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

document.querySelectorAll('[data-otp]').forEach(initOtp);
document.querySelectorAll('[data-resend]').forEach(initResend);
document.querySelectorAll('[data-country]').forEach(initCountry);
