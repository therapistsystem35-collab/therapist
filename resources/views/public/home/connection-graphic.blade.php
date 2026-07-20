<div class="cc-connection" aria-hidden="true">
    <div class="cc-connection__status">
        <span></span>
        Care journey connected
    </div>

    <svg class="cc-connection__svg" viewBox="0 0 560 500" focusable="false">
        <defs>
            <linearGradient id="cc-link-gradient" x1="104" y1="260" x2="456" y2="260" gradientUnits="userSpaceOnUse">
                <stop offset="0" stop-color="#43C5B1" />
                <stop offset="0.5" stop-color="#39A9F0" />
                <stop offset="1" stop-color="#167BC1" />
            </linearGradient>
            <radialGradient id="cc-node-glow">
                <stop offset="0" stop-color="#39A9F0" stop-opacity=".34" />
                <stop offset="1" stop-color="#39A9F0" stop-opacity="0" />
            </radialGradient>
            <filter id="cc-soft-glow" x="-100%" y="-100%" width="300%" height="300%">
                <feGaussianBlur stdDeviation="5" result="blur" />
                <feMerge>
                    <feMergeNode in="blur" />
                    <feMergeNode in="SourceGraphic" />
                </feMerge>
            </filter>
        </defs>

        <g class="cc-network" opacity=".42">
            <path d="M66 112 176 70l70 64M494 116 388 72l-68 62M68 388l105 44 74-58m246 14-105 44-75-58" />
            <circle cx="66" cy="112" r="4" />
            <circle cx="176" cy="70" r="4" />
            <circle cx="246" cy="134" r="4" />
            <circle cx="494" cy="116" r="4" />
            <circle cx="388" cy="72" r="4" />
            <circle cx="320" cy="134" r="4" />
            <circle cx="68" cy="388" r="4" />
            <circle cx="173" cy="432" r="4" />
            <circle cx="247" cy="374" r="4" />
            <circle cx="493" cy="388" r="4" />
            <circle cx="388" cy="432" r="4" />
            <circle cx="313" cy="374" r="4" />
        </g>

        <path class="cc-link-shadow" d="M104 260C200 120 360 120 456 260" />
        <path class="cc-link-path" d="M104 260C200 120 360 120 456 260" />
        <path class="cc-link-return" d="M456 260C360 400 200 400 104 260" />

        <g class="cc-node cc-node--therapist" transform="translate(104 260)">
            <circle class="cc-node__halo" r="70" fill="url(#cc-node-glow)" />
            <circle class="cc-node__ring" r="50" />
            <circle class="cc-node__surface" r="42" />
            <path class="cc-node__person" d="M0-18a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm-20 44c2-13 10-20 20-20s18 7 20 20" />
        </g>

        <g class="cc-node cc-node--patient" transform="translate(456 260)">
            <circle class="cc-node__halo" r="70" fill="url(#cc-node-glow)" />
            <circle class="cc-node__ring" r="50" />
            <circle class="cc-node__surface" r="42" />
            <path class="cc-node__person" d="M0-18a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm-20 44c2-13 10-20 20-20s18 7 20 20" />
        </g>

        <circle class="cc-link-traveler" r="7" filter="url(#cc-soft-glow)" />
        <circle class="cc-link-static" cx="280" cy="155" r="6" filter="url(#cc-soft-glow)" />
    </svg>

    <div class="cc-node-label cc-node-label--therapist">
        <strong>Therapist</strong>
        <span>Care team</span>
    </div>
    <div class="cc-node-label cc-node-label--patient">
        <strong>Patient</strong>
        <span>Care journey</span>
    </div>

    <div class="cc-connection-pill cc-connection-pill--plan">
        <span aria-hidden="true"></span>
        Care plan
    </div>
    <div class="cc-connection-pill cc-connection-pill--appointment">
        <span aria-hidden="true"></span>
        Appointment
    </div>
    <div class="cc-connection-pill cc-connection-pill--followup">
        <span aria-hidden="true"></span>
        Follow-up
    </div>
</div>
