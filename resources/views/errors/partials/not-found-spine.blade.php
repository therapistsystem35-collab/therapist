{{--
    Static side (sagittal) view of the spine for errors.404, front of the body on the left.
    C1 (atlas, decorative), 6 cervical, 9 thoracic and 5 lumbar vertebrae, then the fused sacrum
    and the coccyx. The geometry was generated once from a Catmull-Rom curve through the body
    centres (cervical lordosis, thoracic kyphosis, lumbar lordosis, sacral curve): each vertebra
    sits at its point on the curve, rotated to the curve tangent, with its body in front and its
    spinous process behind. Discs join each lower end plate to the next upper one.

    Each [data-nf-vertebra] wraps: transform group (home position) > .nf-vertebra__bone (wobble
    target) > hit area, arch, body, focus ring. public/js/errors-404.js moves the outer group for
    the realign game and switches the svg from role="img" to role="group" while it is in play.
    Without JavaScript the spine renders aligned and nothing is interactive.
--}}
<svg class="nf-spine-art" viewBox="47 3 140 421" role="img" aria-labelledby="nf-spine-title" data-nf-spine-art>
<title id="nf-spine-title">Side view of a human spine with its natural S curve: neck, upper back, lower back, sacrum and tailbone</title>
<defs>
    <linearGradient id="nf-fill-cervical" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#ffffff" /><stop offset="1" stop-color="#2080be" stop-opacity="0.32" /></linearGradient>
    <linearGradient id="nf-fill-thoracic" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#ffffff" /><stop offset="0.5" stop-color="#2080be" stop-opacity="0.18" /><stop offset="1" stop-color="#4eae92" stop-opacity="0.42" /></linearGradient>
    <linearGradient id="nf-fill-lumbar" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#ffffff" /><stop offset="1" stop-color="#4eae92" stop-opacity="0.4" /></linearGradient>
    <linearGradient id="nf-fill-sacrum" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#4eae92" stop-opacity="0.22" /><stop offset="1" stop-color="#4eae92" stop-opacity="0.58" /></linearGradient>
    <linearGradient id="nf-fill-disc" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#2080be" stop-opacity="0.55" /><stop offset="1" stop-color="#4eae92" stop-opacity="0.55" /></linearGradient>
</defs>
<g class="nf-spine" data-nf-spine>
<path class="nf-disc" data-nf-disc d="M96.4 26.4C98 26.8 104.5 29.4 105.7 30.2C107 31.1 105.6 31.9 105.3 32.5C105 33.1 105.3 34.7 103.8 34.3C102.2 34 95.5 30.8 94.2 29.9C92.9 29 94.2 28.3 94.5 27.8C94.8 27.3 94.8 26.1 96.4 26.4Z" />
<path class="nf-disc" data-nf-disc d="M90.9 37C92.5 37.3 99.1 40.6 100.5 41.4C101.8 42.3 100.7 42.6 100.5 43C100.4 43.4 101.1 44.3 99.4 44.2C97.8 44.1 90.1 42.9 88.6 42.2C87.2 41.5 88.6 40.1 88.9 39.3C89.2 38.6 89.3 36.7 90.9 37Z" />
<path class="nf-disc" data-nf-disc d="M87.2 49.9C88.9 49.7 96.4 51.4 98 51.9C99.7 52.3 98.8 52.7 98.9 53C98.9 53.4 100.1 53.7 98.5 54.2C96.9 54.7 89 56.5 87.3 56.3C85.6 56.2 86.4 54 86.4 53.1C86.4 52.2 85.6 50.1 87.2 49.9Z" />
<path class="nf-disc" data-nf-disc d="M88.8 64.4C90.4 63.8 98.3 62.4 100 62.3C101.8 62.2 101.1 63.3 101.3 63.8C101.5 64.3 103 64.8 101.4 65.6C99.9 66.4 91.9 69.1 90.1 69.3C88.3 69.5 88.8 67.8 88.6 67.1C88.4 66.4 87.2 65.1 88.8 64.4Z" />
<path class="nf-disc" data-nf-disc d="M92.8 77.5C94.4 76.7 102.3 74.1 104.1 73.9C105.9 73.6 105.2 75.2 105.5 75.8C105.7 76.4 107.3 77.2 105.7 78C104 78.8 95.7 81.3 93.8 81.6C92 81.8 92.6 80.4 92.4 79.8C92.3 79.3 91.1 78.4 92.8 77.5Z" />
<path class="nf-disc" data-nf-disc d="M96.4 90.3C98.1 89.4 106.4 87 108.3 86.8C110.1 86.5 109.5 87.8 109.7 88.2C109.9 88.7 111.7 89.2 110 90.1C108.3 91.1 99.7 94.6 97.8 95C95.8 95.3 96.4 93.6 96.2 92.9C96.1 92.3 94.7 91.2 96.4 90.3Z" />
<path class="nf-disc" data-nf-disc d="M101.4 104.2C103.2 103.2 111.7 99.9 113.7 99.4C115.6 98.9 114.9 100.4 115.1 100.9C115.4 101.4 117.2 101.9 115.4 102.9C113.7 103.9 104.7 107.5 102.7 108C100.7 108.5 101.4 107 101.2 106.4C101 105.9 99.7 105.2 101.4 104.2Z" />
<path class="nf-disc" data-nf-disc d="M106.6 117.7C108.4 116.7 117.3 113.1 119.3 112.6C121.3 112.2 120.5 113.8 120.8 114.4C121 114.9 123 115.6 121.1 116.6C119.3 117.5 109.7 120.8 107.6 121.3C105.6 121.8 106.4 120.3 106.3 119.8C106.1 119.3 104.7 118.7 106.6 117.7Z" />
<path class="nf-disc" data-nf-disc d="M111.3 131.6C113.2 130.7 122.7 127.2 124.8 126.9C126.9 126.5 126 128.3 126.2 129C126.5 129.6 128.5 130.5 126.5 131.4C124.5 132.2 114.3 134.7 112.1 135C109.9 135.3 110.9 134 110.8 133.6C110.7 133.1 109.3 132.6 111.3 131.6Z" />
<path class="nf-disc" data-nf-disc d="M114.8 146.1C117 145.3 127.1 142.6 129.3 142.5C131.5 142.3 130.3 144.3 130.5 145.1C130.7 145.9 132.7 147.4 130.5 148C128.4 148.5 117.4 148.9 115.1 148.9C112.8 148.8 114.1 148 114.1 147.6C114 147.2 112.7 146.8 114.8 146.1Z" />
<path class="nf-disc" data-nf-disc d="M115.8 160.8C118.1 160.4 129 159.6 131.2 159.8C133.5 160.1 131.9 161.8 131.9 162.6C131.9 163.4 133.7 165.1 131.4 165.3C129.1 165.5 117.7 164.3 115.4 163.9C113.1 163.5 114.6 162.8 114.7 162.3C114.8 161.9 113.5 161.1 115.8 160.8Z" />
<path class="nf-disc" data-nf-disc d="M114.3 176.2C116.7 176.2 128 177.1 130.3 177.7C132.6 178.2 130.7 179.6 130.7 180.3C130.6 181 132.2 182.8 129.8 182.8C127.4 182.7 115.8 180.5 113.5 179.8C111.1 179.1 112.9 178.4 113 177.9C113.1 177.4 111.9 176.3 114.3 176.2Z" />
<path class="nf-disc" data-nf-disc d="M111.2 192.5C113.7 192.6 125.2 194.7 127.5 195.4C129.9 196.2 127.9 197.3 127.8 197.9C127.6 198.6 129.3 200.4 126.8 200.2C124.3 200 112.4 197.2 110 196.4C107.6 195.6 109.6 194.8 109.7 194.3C109.9 193.7 108.7 192.3 111.2 192.5Z" />
<path class="nf-disc" data-nf-disc d="M107.1 209.4C109.6 209.7 121.5 212.4 123.8 213.2C126.2 214.1 124.1 215 124 215.6C123.9 216.2 125.6 218 123.1 217.7C120.5 217.5 108.2 214.7 105.7 213.8C103.3 212.9 105.3 212 105.5 211.4C105.7 210.8 104.5 209.2 107.1 209.4Z" />
<path class="nf-disc" data-nf-disc d="M102.7 227.3C105.4 227.7 117.6 230.2 120.1 231.2C122.5 232.2 120.5 233.5 120.4 234.3C120.4 235.2 122.4 237.7 119.6 237.1C116.8 236.5 103 231.5 100.3 230.3C97.7 229.1 100.3 229 100.6 228.5C101 228.1 100 226.9 102.7 227.3Z" />
<path class="nf-disc" data-nf-disc d="M95 245.3C98 246 111.6 250.8 114.3 252.2C117 253.5 114.2 254.4 113.9 255.1C113.7 255.9 115.5 258.3 112.4 257.7C109.4 257.1 95.1 252.2 92.3 250.8C89.6 249.4 92.4 248.5 92.8 247.8C93.2 247 92 244.7 95 245.3Z" />
<path class="nf-disc" data-nf-disc d="M86.8 266.7C90 267 104.1 272.4 106.9 273.6C109.8 274.8 107.2 274.9 107.1 275.3C106.9 275.8 109.2 276.7 106 276.8C102.8 276.8 87 276.5 84 275.7C81 274.9 84.1 272.3 84.5 271C84.9 269.7 83.7 266.3 86.8 266.7Z" />
<path class="nf-disc" data-nf-disc d="M83.1 292.9C86.3 292.4 101.9 293.6 105.1 294C108.4 294.4 106.1 295.3 106.2 295.8C106.4 296.3 109.2 296.7 106.1 297.7C103 298.6 87.5 302.4 84.2 302.5C81 302.5 82.9 299.1 82.8 297.8C82.6 296.4 80 293.4 83.1 292.9Z" />
<path class="nf-disc" data-nf-disc d="M87.9 319.3C91 318.2 106.6 314.8 109.8 314.5C113.1 314.3 110.9 316.9 111.1 317.8C111.3 318.8 114.4 320.2 111.3 321.4C108.2 322.5 92.3 325.8 88.9 326C85.6 326.2 87.7 323.8 87.5 322.9C87.4 321.9 84.8 320.5 87.9 319.3Z" />
<path class="nf-disc" data-nf-disc d="M92.4 342.5C95.3 341.2 111.3 338.3 114.7 337.9C118.1 337.4 116.3 338.8 116.7 339.2C117.1 339.7 120.3 339.2 117.5 341C114.8 342.8 100.4 351.1 97 352C93.7 353 94.5 348.9 93.9 347.6C93.2 346.3 89.5 343.9 92.4 342.5Z" />
<g class="nf-atlas">
<path class="nf-atlas__arch" d="M106.4 13C107.7 12.7 111.4 14.1 113.5 14.7C115.6 15.3 119.1 16.2 120.4 17.1C121.7 17.9 122.5 19.6 122.3 20.3C122.1 21.1 120.5 22.1 119 21.9C117.5 21.7 114.3 19.8 112.2 19.1C110.2 18.4 106.1 18 105.3 17.1C104.4 16.2 105.2 13.4 106.4 13Z" />
<ellipse class="nf-atlas__front" cx="102.5" cy="14.2" rx="2.2" ry="4.4" transform="rotate(16.1 102.5 14.2)" />
</g>
<g class="nf-vertebra nf-vertebra--cervical" data-nf-vertebra data-region="Cervical">
    <g transform="translate(102.6 24.5) rotate(22.1)">
        <g class="nf-vertebra__bone">
            <rect class="nf-vertebra__hit" x="-12.1" y="-20.2" width="38.3" height="40" />
            <path class="nf-vertebra__arch" d="M3.6 -3.6C4.5 -4.1 8.5 -2.9 9.4 -3.2C10.3 -3.5 9.3 -5.1 9.5 -5.7C9.8 -6.2 10.7 -7.2 11.2 -7C11.7 -6.7 12.3 -4.7 12.7 -4C13.1 -3.2 12.9 -2.5 13.8 -1.8C14.8 -1.1 18.1 -0.2 19 0.4C19.9 1 19.8 1.8 19.7 2.3C19.6 2.8 19.3 3.6 18.1 3.6C16.9 3.7 12.5 2.4 11.6 2.7C10.8 3 12.5 5.1 12.4 5.7C12.3 6.3 11.2 7 10.7 6.6C10.3 6.2 10.5 3.8 9.4 2.8C8.3 1.9 4.5 1.2 3.6 0.2C2.7 -0.8 2.7 -3.1 3.6 -3.6Z" />
            <path class="nf-vertebra__body" d="M-3.7 -4.7L-4.2 -4.7C-4.7 -9.9 0.5 -10.9 0 -4.7Q0 -4.4 3.7 -4.7Q5.6 -4.7 5.6 -2.8L5.6 2.8Q5.6 4.7 3.7 4.7Q0 4.4 -3.7 4.7Q-5.6 4.7 -5.5 2.8Q-4.8 0 -5.5 -2.8Q-5.6 -4.7 -3.7 -4.7Z" />
            <rect class="nf-vertebra__ring" x="-8.1" y="-9.5" width="30.3" height="18.6" rx="4" />
        </g>
    </g>
</g>
<g class="nf-vertebra nf-vertebra--cervical" data-nf-vertebra data-region="Cervical">
    <g transform="translate(97.3 35.6) rotate(25)">
        <g class="nf-vertebra__bone">
            <rect class="nf-vertebra__hit" x="-12.3" y="-20.2" width="39.7" height="40" />
            <path class="nf-vertebra__arch" d="M3.8 -3.4C4.7 -3.9 8.9 -2.8 9.8 -3.1C10.7 -3.4 9.7 -4.9 10 -5.4C10.3 -6 11.2 -6.9 11.7 -6.7C12.2 -6.4 12.9 -4.5 13.3 -3.8C13.7 -3 13.4 -2.4 14.4 -1.7C15.4 -1.1 19.2 0 20.2 0.6C21.2 1.2 21 2 20.8 2.5C20.7 2.9 20.6 3.7 19.3 3.7C18 3.7 13.2 2.4 12.2 2.6C11.3 2.9 13.1 4.9 13 5.4C12.8 6 11.7 6.7 11.2 6.3C10.7 5.9 10.9 3.6 9.8 2.7C8.7 1.8 4.7 1.1 3.8 0.2C2.9 -0.7 2.9 -2.9 3.8 -3.4Z" />
            <path class="nf-vertebra__body" d="M-4 -4.5Q0 -4.2 4 -4.5Q5.8 -4.5 5.8 -2.7L5.8 2.7Q5.8 4.5 4 4.5Q0 4.2 -4 4.5Q-5.8 4.5 -5.7 2.7Q-5 0 -5.7 -2.7Q-5.8 -4.5 -4 -4.5Z" />
            <rect class="nf-vertebra__ring" x="-8.3" y="-9.2" width="31.7" height="18" rx="4" />
        </g>
    </g>
</g>
<g class="nf-vertebra nf-vertebra--cervical" data-nf-vertebra data-region="Cervical">
    <g transform="translate(93.3 47) rotate(10.3)">
        <g class="nf-vertebra__bone">
            <rect class="nf-vertebra__hit" x="-12.6" y="-20.2" width="41.2" height="40" />
            <path class="nf-vertebra__arch" d="M4.1 -3.4C5 -3.9 9.3 -2.8 10.2 -3.1C11.2 -3.4 10.1 -4.9 10.4 -5.4C10.7 -6 11.7 -6.9 12.3 -6.7C12.8 -6.4 13.5 -4.5 13.9 -3.8C14.3 -3 13.9 -2.4 15 -1.7C16.1 -1 20.4 0.1 21.4 0.8C22.5 1.4 22.2 2.2 22.1 2.6C21.9 3.1 21.9 3.9 20.5 3.9C19.1 3.9 13.8 2.4 12.8 2.6C11.8 2.8 13.7 4.9 13.5 5.4C13.4 6 12.2 6.7 11.7 6.3C11.2 5.9 11.4 3.6 10.2 2.7C9.1 1.8 5 1.1 4.1 0.2C3.2 -0.7 3.2 -2.9 4.1 -3.4Z" />
            <path class="nf-vertebra__body" d="M-4.3 -4.5Q0 -4.2 4.3 -4.5Q6.1 -4.5 6.1 -2.7L6.1 2.7Q6.1 4.5 4.3 4.5Q0 4.2 -4.3 4.5Q-6.1 4.5 -6 2.7Q-5.2 0 -6 -2.7Q-6.1 -4.5 -4.3 -4.5Z" />
            <rect class="nf-vertebra__ring" x="-8.6" y="-9.2" width="33.2" height="18" rx="4" />
        </g>
    </g>
</g>
<g class="nf-vertebra nf-vertebra--cervical" data-nf-vertebra data-region="Cervical">
    <g transform="translate(93.6 59.3) rotate(-10.7)">
        <g class="nf-vertebra__bone">
            <rect class="nf-vertebra__hit" x="-12.9" y="-20.2" width="42.7" height="40" />
            <path class="nf-vertebra__arch" d="M4.4 -3.6C5.3 -4.1 9.7 -2.9 10.7 -3.2C11.7 -3.5 10.6 -5.1 10.9 -5.7C11.2 -6.2 12.2 -7.2 12.8 -7C13.3 -6.7 14.1 -4.7 14.5 -4C14.9 -3.2 14.4 -2.5 15.7 -1.8C16.9 -1.1 21.5 0.2 22.7 0.9C23.8 1.6 23.5 2.4 23.4 2.9C23.2 3.4 23.2 4.2 21.7 4.2C20.2 4.2 14.5 2.5 13.3 2.7C12.2 3 14.3 5.1 14.1 5.7C13.9 6.3 12.7 7 12.2 6.6C11.7 6.2 11.9 3.8 10.7 2.8C9.5 1.9 5.3 1.2 4.4 0.2C3.4 -0.8 3.4 -3.1 4.4 -3.6Z" />
            <path class="nf-vertebra__body" d="M-4.5 -4.7Q0 -4.4 4.5 -4.7Q6.4 -4.7 6.4 -2.8L6.4 2.8Q6.4 4.7 4.5 4.7Q0 4.4 -4.5 4.7Q-6.4 4.7 -6.2 2.8Q-5.5 0 -6.2 -2.8Q-6.4 -4.7 -4.5 -4.7Z" />
            <rect class="nf-vertebra__ring" x="-8.9" y="-9.5" width="34.7" height="18.6" rx="4" />
        </g>
    </g>
</g>
<g class="nf-vertebra nf-vertebra--cervical" data-nf-vertebra data-region="Cervical">
    <g transform="translate(97.1 71.6) rotate(-18)">
        <g class="nf-vertebra__bone">
            <rect class="nf-vertebra__hit" x="-13.1" y="-20.2" width="44.3" height="40" />
            <path class="nf-vertebra__arch" d="M4.6 -3.8C5.6 -4.3 10.1 -3 11.1 -3.4C12.1 -3.7 11 -5.3 11.3 -5.9C11.6 -6.5 12.7 -7.6 13.3 -7.3C13.9 -7 14.6 -5 15.1 -4.1C15.5 -3.3 15 -2.7 16.3 -1.9C17.6 -1.1 22.7 0.3 24 1C25.2 1.8 24.8 2.6 24.7 3.1C24.5 3.6 24.6 4.5 23 4.5C21.4 4.4 15.1 2.6 13.9 2.9C12.6 3.1 14.9 5.3 14.7 5.9C14.5 6.5 13.2 7.4 12.7 6.9C12.2 6.5 12.3 4 11.1 3C9.9 2 5.6 1.2 4.6 0.2C3.6 -0.8 3.6 -3.2 4.6 -3.8Z" />
            <path class="nf-vertebra__body" d="M-4.6 -4.9Q0 -4.6 4.6 -4.9Q6.6 -4.9 6.6 -3L6.6 3Q6.6 4.9 4.6 4.9Q0 4.6 -4.6 4.9Q-6.6 4.9 -6.5 3Q-5.7 0 -6.5 -3Q-6.6 -4.9 -4.6 -4.9Z" />
            <rect class="nf-vertebra__ring" x="-9.1" y="-9.8" width="36.3" height="19.2" rx="4" />
        </g>
    </g>
</g>
<g class="nf-vertebra nf-vertebra--cervical" data-nf-vertebra data-region="Cervical">
    <g transform="translate(101 84.2) rotate(-16.6)">
        <g class="nf-vertebra__bone">
            <rect class="nf-vertebra__hit" x="-13.4" y="-20.1" width="49.2" height="40" />
            <path class="nf-vertebra__arch" d="M4.9 -3.9C5.9 -4.5 10.5 -3.2 11.5 -3.5C12.6 -3.8 11.4 -5.6 11.8 -6.2C12.1 -6.8 13.2 -7.9 13.8 -7.6C14.4 -7.4 15.2 -5.2 15.7 -4.3C16.2 -3.5 15.3 -3.1 17.3 -1.8C19.3 -0.6 27.1 2.9 28.9 4.1C30.7 5.4 29.6 5.8 29.3 6.4C29.1 6.9 29.7 8 27.4 7.5C25.1 7 15.9 3.1 14.1 2.9C12.3 2.7 15.4 5.5 15.3 6.2C15.1 6.8 13.8 7.7 13.2 7.2C12.6 6.8 12.8 4.1 11.5 3.1C10.3 2 5.9 1.3 4.9 0.2C3.9 -0.8 3.9 -3.4 4.9 -3.9Z" />
            <path class="nf-vertebra__body" d="M-4.8 -5.2Q0 -4.8 4.8 -5.2Q6.9 -5.2 6.9 -3.1L6.9 3.1Q6.9 5.2 4.8 5.2Q0 4.8 -4.8 5.2Q-6.9 5.2 -6.7 3.1Q-5.9 0 -6.7 -3.1Q-6.9 -5.2 -4.8 -5.2Z" />
            <rect class="nf-vertebra__ring" x="-9.4" y="-10.1" width="41.2" height="20.2" rx="4" />
        </g>
    </g>
</g>
<g class="nf-vertebra nf-vertebra--thoracic" data-nf-vertebra data-region="Thoracic">
    <g transform="translate(105.7 97.2) rotate(-21.6)">
        <g class="nf-vertebra__bone">
            <rect class="nf-vertebra__hit" x="-13.8" y="-18.5" width="49.5" height="40" />
            <path class="nf-vertebra__arch" d="M5.3 -4.2C6.2 -4.8 10.2 -3.4 11.1 -3.8C12 -4.2 11 -6 11.3 -6.7C11.7 -7.4 12.9 -8.6 13.5 -8.3C14.1 -8 14.8 -5.7 15.5 -4.7C16.1 -3.7 15.7 -3.6 17.8 -1.6C19.8 0.4 27.5 6.8 29.2 8.7C30.9 10.5 29.4 10.3 29.1 10.7C28.8 11.1 29.5 12.5 27.1 11.3C24.7 10.1 15 3.5 13.2 2.8C11.4 2.1 15.1 5.9 15 6.7C15 7.5 13.4 8.3 12.9 7.8C12.3 7.3 12.2 4.5 11.1 3.4C10 2.2 6.2 1.4 5.3 0.2C4.4 -0.9 4.4 -3.6 5.3 -4.2Z" />
            <path class="nf-vertebra__body" d="M-5.1 -5.6Q0 -5.2 5.1 -5.6Q7.3 -5.6 7.3 -3.4L7.3 3.4Q7.3 5.6 5.1 5.6Q0 5.2 -5.1 5.6Q-7.3 5.6 -7.1 3.4Q-6.3 0 -7.1 -3.4Q-7.3 -5.6 -5.1 -5.6Z" />
            <rect class="nf-vertebra__ring" x="-9.8" y="-10.8" width="41.5" height="24.6" rx="4" />
        </g>
    </g>
</g>
<g class="nf-vertebra nf-vertebra--thoracic" data-nf-vertebra data-region="Thoracic">
    <g transform="translate(111 110.3) rotate(-21.7)">
        <g class="nf-vertebra__bone">
            <rect class="nf-vertebra__hit" x="-14.1" y="-17.5" width="48.8" height="40" />
            <path class="nf-vertebra__arch" d="M5.6 -4.4C6.5 -5.1 10.7 -3.6 11.6 -4C12.5 -4.3 11.4 -6.3 11.8 -7C12.2 -7.7 13.5 -8.9 14.1 -8.6C14.8 -8.3 15.4 -6 16.2 -4.9C16.9 -3.8 17.2 -3.7 19 -1.3C20.8 1.2 26.9 9.2 28.2 11.4C29.4 13.6 28 13.2 27.6 13.5C27.2 13.8 27.6 15.3 25.5 13.7C23.3 12 14.8 3.5 13.3 2.5C11.9 1.5 15.7 6.1 15.7 7C15.7 7.8 14 8.7 13.4 8.2C12.8 7.6 12.8 4.7 11.6 3.5C10.4 2.3 6.5 1.4 5.6 0.2C4.7 -1 4.7 -3.8 5.6 -4.4Z" />
            <path class="nf-vertebra__body" d="M-5.3 -5.8Q0 -5.4 5.3 -5.8Q7.6 -5.8 7.6 -3.5L7.6 3.5Q7.6 5.8 5.3 5.8Q0 5.4 -5.3 5.8Q-7.6 5.8 -7.5 3.5Q-6.6 0 -7.5 -3.5Q-7.6 -5.8 -5.3 -5.8Z" />
            <rect class="nf-vertebra__ring" x="-10.1" y="-11.1" width="40.8" height="27.3" rx="4" />
        </g>
    </g>
</g>
<g class="nf-vertebra nf-vertebra--thoracic" data-nf-vertebra data-region="Thoracic">
    <g transform="translate(116.2 124.1) rotate(-19.4)">
        <g class="nf-vertebra__bone">
            <rect class="nf-vertebra__hit" x="-14.4" y="-16.9" width="48.4" height="40" />
            <path class="nf-vertebra__arch" d="M5.9 -4.6C6.9 -5.3 11.1 -3.7 12.1 -4.1C13 -4.5 11.9 -6.6 12.3 -7.3C12.7 -8 14 -9.3 14.7 -9C15.4 -8.7 16 -6.3 16.8 -5.1C17.6 -3.9 18.5 -3.7 20.1 -1C21.6 1.7 26.5 10.7 27.4 13.1C28.4 15.5 27 14.9 26.6 15.2C26.1 15.5 26.3 17 24.4 15C22.4 13.1 14.8 3.4 13.6 2.2C12.4 1 16.3 6.3 16.4 7.3C16.4 8.2 14.6 9 14 8.5C13.3 7.9 13.3 4.9 12.1 3.6C10.9 2.4 6.9 1.5 5.9 0.2C5 -1 5 -4 5.9 -4.6Z" />
            <path class="nf-vertebra__body" d="M-5.5 -6.1Q0 -5.6 5.5 -6.1Q7.9 -6.1 7.9 -3.6L7.9 3.6Q7.9 6.1 5.5 6.1Q0 5.6 -5.5 6.1Q-7.9 6.1 -7.8 3.6Q-6.8 0 -7.8 -3.6Q-7.9 -6.1 -5.5 -6.1Z" />
            <rect class="nf-vertebra__ring" x="-10.4" y="-11.5" width="40.4" height="29.1" rx="4" />
        </g>
    </g>
</g>
<g class="nf-vertebra nf-vertebra--thoracic" data-nf-vertebra data-region="Thoracic">
    <g transform="translate(120.7 138.7) rotate(-14)">
        <g class="nf-vertebra__bone">
            <rect class="nf-vertebra__hit" x="-14.8" y="-16.8" width="49.2" height="40" />
            <path class="nf-vertebra__arch" d="M6.3 -4.8C7.2 -5.5 11.6 -3.9 12.6 -4.3C13.6 -4.7 12.4 -6.8 12.8 -7.6C13.2 -8.3 14.6 -9.7 15.3 -9.3C16 -9 16.7 -6.6 17.5 -5.3C18.4 -4 19.4 -3.8 20.9 -0.9C22.5 1.9 27 11.1 27.9 13.6C28.8 16.2 27.4 15.5 26.9 15.7C26.4 16 26.5 17.6 24.6 15.5C22.7 13.5 15.3 3.4 14.1 2.2C13 1 17 6.6 17 7.6C17.1 8.6 15.2 9.4 14.6 8.8C13.9 8.3 13.8 5.1 12.6 3.8C11.3 2.5 7.2 1.5 6.3 0.3C5.3 -1 5.3 -4.1 6.3 -4.8Z" />
            <path class="nf-vertebra__body" d="M-5.7 -6.3Q0 -5.9 5.7 -6.3Q8.3 -6.3 8.3 -3.8L8.3 3.8Q8.3 6.3 5.7 6.3Q0 5.9 -5.7 6.3Q-8.3 6.3 -8.1 3.8Q-7.1 0 -8.1 -3.8Q-8.3 -6.3 -5.7 -6.3Z" />
            <rect class="nf-vertebra__ring" x="-10.8" y="-11.8" width="41.2" height="30.1" rx="4" />
        </g>
    </g>
</g>
<g class="nf-vertebra nf-vertebra--thoracic" data-nf-vertebra data-region="Thoracic">
    <g transform="translate(123.2 154.4) rotate(-3.4)">
        <g class="nf-vertebra__bone">
            <rect class="nf-vertebra__hit" x="-15.1" y="-17" width="50.8" height="40" />
            <path class="nf-vertebra__arch" d="M6.6 -5C7.6 -5.7 12 -4 13.1 -4.5C14.1 -4.9 12.9 -7.1 13.3 -7.9C13.7 -8.6 15.2 -10 15.9 -9.7C16.6 -9.3 17.3 -6.8 18.2 -5.5C19.1 -4.2 20 -3.9 21.7 -1.1C23.3 1.8 28.2 10.9 29.2 13.5C30.2 16 28.8 15.4 28.3 15.7C27.8 16 27.9 17.5 25.9 15.5C23.9 13.5 16 3.5 14.7 2.4C13.5 1.2 17.6 6.8 17.7 7.9C17.8 8.9 15.8 9.8 15.1 9.2C14.4 8.6 14.3 5.3 13.1 3.9C11.8 2.6 7.6 1.6 6.6 0.3C5.6 -1.1 5.6 -4.3 6.6 -5Z" />
            <path class="nf-vertebra__body" d="M-6 -6.6Q0 -6.1 6 -6.6Q8.6 -6.6 8.6 -3.9L8.6 3.9Q8.6 6.6 6 6.6Q0 6.1 -6 6.6Q-8.6 6.6 -8.4 3.9Q-7.4 0 -8.4 -3.9Q-8.6 -6.6 -6 -6.6Z" />
            <rect class="nf-vertebra__ring" x="-11.1" y="-12.2" width="42.8" height="30.4" rx="4" />
        </g>
    </g>
</g>
<g class="nf-vertebra nf-vertebra--thoracic" data-nf-vertebra data-region="Thoracic">
    <g transform="translate(122.8 170.8) rotate(5.1)">
        <g class="nf-vertebra__bone">
            <rect class="nf-vertebra__hit" x="-15.4" y="-17.4" width="52.9" height="40" />
            <path class="nf-vertebra__arch" d="M6.9 -5.2C7.9 -5.9 12.5 -4.2 13.5 -4.6C14.6 -5.1 13.4 -7.3 13.8 -8.2C14.3 -9 15.7 -10.4 16.5 -10.1C17.3 -9.7 18 -7 18.9 -5.7C19.8 -4.4 20.5 -4.1 22.4 -1.3C24.2 1.5 29.8 10.3 30.9 12.8C32.1 15.3 30.6 14.8 30.1 15.2C29.6 15.5 29.9 17.1 27.7 15.2C25.4 13.3 16.8 3.7 15.4 2.7C14 1.6 18.3 7.1 18.4 8.2C18.4 9.2 16.4 10.1 15.7 9.5C15 8.9 14.9 5.5 13.5 4.1C12.2 2.7 7.9 1.7 6.9 0.3C5.9 -1.1 5.9 -4.4 6.9 -5.2Z" />
            <path class="nf-vertebra__body" d="M-6.2 -6.8Q0 -6.3 6.2 -6.8Q8.9 -6.8 8.9 -4.1L8.9 4.1Q8.9 6.8 6.2 6.8Q0 6.3 -6.2 6.8Q-8.9 6.8 -8.7 4.1Q-7.7 0 -8.7 -4.1Q-8.9 -6.8 -6.2 -6.8Z" />
            <rect class="nf-vertebra__ring" x="-11.4" y="-12.6" width="44.9" height="30.3" rx="4" />
        </g>
    </g>
</g>
<g class="nf-vertebra nf-vertebra--thoracic" data-nf-vertebra data-region="Thoracic">
    <g transform="translate(120.5 187.6) rotate(10.2)">
        <g class="nf-vertebra__bone">
            <rect class="nf-vertebra__hit" x="-15.7" y="-18.1" width="55.6" height="40" />
            <path class="nf-vertebra__arch" d="M7.2 -5.3C8.3 -6.1 13 -4.3 14 -4.8C15.1 -5.2 13.9 -7.6 14.3 -8.4C14.8 -9.3 16.3 -10.8 17.1 -10.4C17.9 -10 18.7 -7.2 19.6 -5.9C20.4 -4.6 20.8 -4.3 22.8 -1.7C24.9 0.8 31.9 8.9 33.4 11.2C34.9 13.5 33.3 13.3 32.9 13.7C32.4 14.2 32.8 15.7 30.3 14.1C27.9 12.5 18 4 16.3 3.1C14.6 2.3 19 7.4 19 8.4C19 9.4 17 10.5 16.3 9.8C15.5 9.2 15.4 5.7 14 4.2C12.7 2.8 8.3 1.7 7.2 0.3C6.2 -1.2 6.2 -4.6 7.2 -5.3Z" />
            <path class="nf-vertebra__body" d="M-6.4 -7Q0 -6.5 6.4 -7Q9.2 -7 9.2 -4.2L9.2 4.2Q9.2 7 6.4 7Q0 6.5 -6.4 7Q-9.2 7 -9 4.2Q-7.9 0 -9 -4.2Q-9.2 -7 -6.4 -7Z" />
            <rect class="nf-vertebra__ring" x="-11.7" y="-12.9" width="47.6" height="29.5" rx="4" />
        </g>
    </g>
</g>
<g class="nf-vertebra nf-vertebra--thoracic" data-nf-vertebra data-region="Thoracic">
    <g transform="translate(116.9 204.8) rotate(12.8)">
        <g class="nf-vertebra__bone">
            <rect class="nf-vertebra__hit" x="-16.1" y="-19.2" width="58.4" height="40" />
            <path class="nf-vertebra__arch" d="M7.6 -5.5C8.6 -6.3 13.4 -4.5 14.5 -4.9C15.6 -5.4 14.3 -7.9 14.8 -8.7C15.3 -9.6 16.9 -11.2 17.7 -10.8C18.5 -10.4 19.4 -7.4 20.3 -6.1C21.1 -4.8 20.8 -4.5 23.2 -2.2C25.5 0 33.9 6.7 35.8 8.8C37.7 10.8 36.2 10.9 35.8 11.5C35.4 12 36 13.5 33.3 12.3C30.5 11.2 19.4 4.2 17.4 3.7C15.3 3.1 19.8 7.8 19.7 8.7C19.6 9.7 17.6 10.8 16.8 10.2C16 9.5 15.9 5.8 14.5 4.4C13.1 2.9 8.6 1.8 7.6 0.3C6.5 -1.2 6.5 -4.7 7.6 -5.5Z" />
            <path class="nf-vertebra__body" d="M-6.6 -7.3Q0 -6.8 6.6 -7.3Q9.6 -7.3 9.6 -4.4L9.6 4.4Q9.6 7.3 6.6 7.3Q0 6.8 -6.6 7.3Q-9.6 7.3 -9.4 4.4Q-8.2 0 -9.4 -4.4Q-9.6 -7.3 -6.6 -7.3Z" />
            <rect class="nf-vertebra__ring" x="-12.1" y="-13.3" width="50.4" height="28.1" rx="4" />
        </g>
    </g>
</g>
<g class="nf-vertebra nf-vertebra--thoracic" data-nf-vertebra data-region="Thoracic">
    <g transform="translate(112.9 222.5) rotate(12.6)">
        <g class="nf-vertebra__bone">
            <rect class="nf-vertebra__hit" x="-16.4" y="-20.3" width="61.1" height="40" />
            <path class="nf-vertebra__arch" d="M7.9 -5.7C9 -6.5 13.9 -4.6 15 -5.1C16.1 -5.6 14.8 -8.1 15.3 -9C15.8 -9.9 17.4 -11.5 18.3 -11.1C19.1 -10.7 20.2 -7.6 20.9 -6.3C21.7 -5 20.9 -4.5 23.4 -2.6C25.9 -0.8 35.6 4.4 37.8 6.1C40 7.8 38.5 8.2 38.2 8.8C38 9.4 38.8 10.8 35.8 10.1C32.9 9.4 20.8 4.3 18.5 4.1C16.2 4 20.5 8.1 20.4 9C20.2 10 18.2 11.2 17.4 10.5C16.6 9.8 16.4 6 15 4.5C13.6 3 9 1.8 7.9 0.3C6.8 -1.2 6.8 -4.9 7.9 -5.7Z" />
            <path class="nf-vertebra__body" d="M-6.9 -7.5Q0 -7 6.9 -7.5Q9.9 -7.5 9.9 -4.5L9.9 4.5Q9.9 7.5 6.9 7.5Q0 7 -6.9 7.5Q-9.9 7.5 -9.7 4.5Q-8.5 0 -9.7 -4.5Q-9.9 -7.5 -6.9 -7.5Z" />
            <rect class="nf-vertebra__ring" x="-12.4" y="-13.6" width="53.1" height="26.6" rx="4" />
        </g>
    </g>
</g>
<g class="nf-vertebra nf-vertebra--lumbar" data-nf-vertebra data-region="Lumbar">
    <g transform="translate(107.3 241.2) rotate(19.5)">
        <g class="nf-vertebra__bone">
            <rect class="nf-vertebra__hit" x="-17.9" y="-20.3" width="64.6" height="40" />
            <path class="nf-vertebra__arch" d="M9.4 -6.5C10.6 -7.5 16.1 -5.3 17.3 -5.8C18.5 -6.4 17.1 -9.3 17.6 -10.3C18.2 -11.3 20.1 -13.2 21.1 -12.7C22 -12.3 23.4 -8.3 24.1 -7.2C24.8 -6.1 23.9 -5.8 25.8 -5.3C27.8 -4.7 34.9 -4.8 37.1 -3.7C39.3 -2.5 40.5 0.8 40.2 2.5C40 4.2 38.2 7 35.5 7.5C32.9 8.1 24.2 5.5 22.4 6C20.6 6.4 23.8 9.4 23.4 10.3C23.1 11.2 21 12.8 20 12C19.1 11.3 18.9 6.9 17.3 5.2C15.7 3.4 10.6 2.1 9.4 0.3C8.2 -1.4 8.2 -5.6 9.4 -6.5Z" />
            <path class="nf-vertebra__body" d="M-7.9 -8.6Q0 -8 7.9 -8.6Q11.4 -8.6 11.4 -5.2L11.4 5.2Q11.4 8.6 7.9 8.6Q0 8 -7.9 8.6Q-11.4 8.6 -11.1 5.2Q-9.8 0 -11.1 -5.2Q-11.4 -8.6 -7.9 -8.6Z" />
            <rect class="nf-vertebra__ring" x="-13.9" y="-15.2" width="56.6" height="29.7" rx="4" />
        </g>
    </g>
</g>
<g class="nf-vertebra nf-vertebra--lumbar" data-nf-vertebra data-region="Lumbar">
    <g transform="translate(99.6 262.2) rotate(19.1)">
        <g class="nf-vertebra__bone">
            <rect class="nf-vertebra__hit" x="-18.3" y="-20.4" width="66.6" height="40" />
            <path class="nf-vertebra__arch" d="M9.8 -6.9C11 -7.8 16.7 -5.5 18 -6.1C19.2 -6.7 17.7 -9.7 18.3 -10.8C18.9 -11.9 20.8 -13.8 21.9 -13.4C22.9 -12.9 24.3 -8.7 25 -7.6C25.8 -6.4 24.8 -6.1 26.8 -5.5C28.8 -5 36.3 -5.1 38.5 -3.9C40.8 -2.7 42.1 0.8 41.8 2.6C41.6 4.4 39.6 7.3 36.9 7.9C34.1 8.5 25.1 5.8 23.3 6.3C21.4 6.7 24.7 9.9 24.3 10.8C24 11.8 21.7 13.4 20.8 12.6C19.8 11.8 19.6 7.3 18 5.4C16.3 3.6 11 2.2 9.8 0.4C8.6 -1.5 8.6 -5.9 9.8 -6.9Z" />
            <path class="nf-vertebra__body" d="M-8.2 -9Q0 -8.4 8.2 -9Q11.8 -9 11.8 -5.4L11.8 5.4Q11.8 9 8.2 9Q0 8.4 -8.2 9Q-11.8 9 -11.6 5.4Q-10.2 0 -11.6 -5.4Q-11.8 -9 -8.2 -9Z" />
            <rect class="nf-vertebra__ring" x="-14.3" y="-15.9" width="58.6" height="31" rx="4" />
        </g>
    </g>
</g>
<g class="nf-vertebra nf-vertebra--lumbar" data-nf-vertebra data-region="Lumbar">
    <g transform="translate(94.6 284.9) rotate(2.9)">
        <g class="nf-vertebra__bone">
            <rect class="nf-vertebra__hit" x="-18.7" y="-20.4" width="68.5" height="40" />
            <path class="nf-vertebra__arch" d="M10.2 -7C11.5 -8 17.3 -5.7 18.6 -6.3C19.9 -6.9 18.4 -10 19 -11.1C19.6 -12.2 21.6 -14.2 22.6 -13.7C23.7 -13.2 25.2 -9 26 -7.8C26.7 -6.6 25.7 -6.2 27.8 -5.7C29.9 -5.1 37.6 -5.2 39.9 -4C42.2 -2.7 43.5 0.9 43.3 2.7C43 4.5 41.1 7.5 38.2 8.1C35.3 8.7 26.1 6 24.1 6.4C22.2 6.9 25.6 10.1 25.2 11.1C24.8 12.1 22.5 13.8 21.5 12.9C20.6 12.1 20.3 7.4 18.6 5.5C16.9 3.7 11.5 2.3 10.2 0.4C9 -1.5 9 -6 10.2 -7Z" />
            <path class="nf-vertebra__body" d="M-8.5 -9.2Q0 -8.6 8.5 -9.2Q12.2 -9.2 12.2 -5.5L12.2 5.5Q12.2 9.2 8.5 9.2Q0 8.6 -8.5 9.2Q-12.2 9.2 -12 5.5Q-10.5 0 -12 -5.5Q-12.2 -9.2 -8.5 -9.2Z" />
            <rect class="nf-vertebra__ring" x="-14.7" y="-16.2" width="60.5" height="31.6" rx="4" />
        </g>
    </g>
</g>
<g class="nf-vertebra nf-vertebra--lumbar" data-nf-vertebra data-region="Lumbar">
    <g transform="translate(97 308.5) rotate(-12.3)">
        <g class="nf-vertebra__bone">
            <rect class="nf-vertebra__hit" x="-19" y="-20.4" width="69.4" height="40" />
            <path class="nf-vertebra__arch" d="M10.5 -7C11.7 -8 17.6 -5.7 18.9 -6.3C20.3 -6.9 18.7 -10 19.3 -11.1C19.9 -12.2 22 -14.2 23 -13.7C24.1 -13.2 25.6 -9 26.4 -7.8C27.2 -6.6 26.1 -6.2 28.3 -5.7C30.4 -5.1 38.2 -5.2 40.6 -3.9C42.9 -2.7 44.2 0.9 44 2.7C43.7 4.5 41.8 7.6 38.9 8.1C36 8.7 26.5 6 24.6 6.4C22.6 6.8 26.1 10.1 25.7 11.1C25.3 12.1 22.9 13.8 21.9 12.9C20.9 12.1 20.7 7.4 18.9 5.5C17.2 3.7 11.7 2.3 10.5 0.4C9.2 -1.5 9.2 -6 10.5 -7Z" />
            <path class="nf-vertebra__body" d="M-8.8 -9.2Q0 -8.6 8.8 -9.2Q12.5 -9.2 12.5 -5.5L12.5 5.5Q12.5 9.2 8.8 9.2Q0 8.6 -8.8 9.2Q-12.5 9.2 -12.2 5.5Q-10.7 0 -12.2 -5.5Q-12.5 -9.2 -8.8 -9.2Z" />
            <rect class="nf-vertebra__ring" x="-15" y="-16.2" width="61.4" height="31.6" rx="4" />
        </g>
    </g>
</g>
<g class="nf-vertebra nf-vertebra--lumbar" data-nf-vertebra data-region="Lumbar">
    <g transform="translate(101.8 332) rotate(-11.8)">
        <g class="nf-vertebra__bone">
            <rect class="nf-vertebra__hit" x="-19.2" y="-20.4" width="70.2" height="40" />
            <path class="nf-vertebra__arch" d="M10.7 -6.9C12 -7.8 17.9 -5.5 19.3 -6.1C20.6 -6.7 19 -9.7 19.6 -10.8C20.3 -11.9 22.4 -13.8 23.4 -13.4C24.5 -12.9 26.1 -8.7 26.9 -7.6C27.7 -6.4 26.5 -6.1 28.7 -5.5C30.9 -5 38.9 -5 41.3 -3.8C43.6 -2.5 44.8 0.9 44.6 2.7C44.3 4.5 42.5 7.5 39.6 8C36.7 8.6 27 5.8 25 6.3C23 6.7 26.5 9.9 26.1 10.8C25.7 11.8 23.3 13.4 22.3 12.6C21.3 11.8 21 7.3 19.3 5.4C17.5 3.6 12 2.2 10.7 0.4C9.4 -1.5 9.4 -5.9 10.7 -6.9Z" />
            <path class="nf-vertebra__body" d="M-9.1 -9Q0 -8.4 9.1 -9Q12.7 -9 12.7 -5.4L12.7 5.4Q12.7 9 9.1 9Q0 8.4 -9.1 9Q-12.7 9 -12.4 5.4Q-10.9 0 -12.4 -5.4Q-12.7 -9 -9.1 -9Z" />
            <rect class="nf-vertebra__ring" x="-15.2" y="-15.9" width="62.2" height="31" rx="4" />
        </g>
    </g>
</g>
<g class="nf-sacrum">
<path class="nf-sacrum__bone" d="M95.4 352.3C92.9 354.6 98.4 355.8 99.6 357C100.8 358.3 104.2 361.4 105.6 362.6C107 363.9 110 366.4 111.3 367.5C112.6 368.7 115.5 371 116.7 372.1C117.9 373.2 120.3 375.5 121.4 376.7C122.5 377.8 124.7 380.7 125.7 382C126.7 383.3 128.7 386.2 129.6 387.6C130.4 389 132.2 392.6 132.7 393.6C133.2 394.5 133 395.3 133.5 395.7C134 396 136.1 396.6 136.9 396.5C137.7 396.4 139.6 395.1 140 394.6C140.4 394 140.2 392.5 140.2 391.8C140.3 391.1 140.2 389.7 140.2 389C140.2 388.4 140 386.9 140 386.3C139.9 385.6 139.8 384.2 139.7 383.5C139.6 382.9 139.4 381.5 139.3 380.8C139.2 380.2 139 378.8 138.9 378.1C138.8 377.5 138.5 376.1 138.4 375.5C138.2 374.8 137.9 373.5 137.8 372.8C137.7 372.1 137.7 370.7 137.6 370C137.5 369.2 137.3 367.6 137.1 366.9C137 366.2 136.5 364.6 136.2 363.9C136 363.2 135.4 361.8 135 361.2C134.7 360.6 133.9 359.5 133.6 358.9C133.3 358.3 132.7 357.1 132.4 356.5C132.1 355.9 131.6 354.6 131.4 354C131.2 353.4 130.7 352.1 130.5 351.5C130.2 350.9 129.8 349.7 129.6 349.1C129.4 348.5 128.9 347.3 128.8 346.7C128.6 346.1 128.4 344.8 128.3 344.2C128.3 343.6 128.5 342 128.5 341.4C128.6 340.7 128.6 339.4 128.6 338.9C128.6 338.3 128.6 337.3 128.5 336.9C128.5 336.5 128.3 335.8 128.2 335.5C128.2 335.2 128.8 335.2 128.2 334.6C127.6 334 124.4 330.8 123.3 330.4C122.3 330 120.1 330.3 119.7 331.2C119.4 332.1 123.3 335.1 120.4 337.7C117.4 340.2 97.9 349.9 95.4 352.3Z" />
<path class="nf-sacrum__ridge" d="M107.5 363.5Q111.4 359.7 115.2 358.2" />
<path class="nf-sacrum__ridge" d="M116.8 371.5Q119.9 368.3 123 367.6" />
<path class="nf-sacrum__ridge" d="M123.5 378.2Q126.2 376 128.8 376.2" />
<path class="nf-sacrum__ridge" d="M128.8 385.4Q130.9 383.7 133 384.4" />
<rect class="nf-sacrum__coccyx" x="-3.1" y="-2.5" width="6.2" height="5" rx="2.3" transform="translate(137 399.6) rotate(1.2)" />
<rect class="nf-sacrum__coccyx" x="-2.6" y="-2.1" width="5.2" height="4.2" rx="1.9" transform="translate(136.2 405.2) rotate(14.5)" />
<rect class="nf-sacrum__coccyx" x="-2.1" y="-1.7" width="4.2" height="3.5" rx="1.6" transform="translate(134.7 409.9) rotate(21.5)" />
<rect class="nf-sacrum__coccyx" x="-1.6" y="-1.4" width="3.2" height="2.8" rx="1.3" transform="translate(133 413.8) rotate(24.8)" />
</g>
</g>
</svg>
