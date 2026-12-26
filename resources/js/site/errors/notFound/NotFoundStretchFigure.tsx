/**
 * Head, neck and shoulders for the 404 neck stretch, facing the viewer (P:resources/views/errors/partials/not-found-stretch-figure.blade.php).
 * Decorative: the active step's text beside it carries the instructions. Its parts are moved by not-found.css from the
 * svg's data-step attribute: .nf-figure__neck (pivots at C7), __head (pivots at C1), __features, __hairline.
 */
export function NotFoundStretchFigure() {
  return (
    <svg className="nf-figure" viewBox="0 0 240 250" aria-hidden="true" focusable="false" data-nf-figure="">
        <defs>
            <radialGradient id="nf-skin-face" cx="0.46" cy="0.4" r="0.66">
                <stop offset="0" className="nf-stop-f8efe8" />
                <stop offset="0.55" className="nf-stop-f3e6dc" />
                <stop offset="1" className="nf-stop-e5cdbd" />
            </radialGradient>
            <linearGradient id="nf-skin-neck" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" className="nf-stop-e2c8b6" />
                <stop offset="0.4" className="nf-stop-ecdacd" />
                <stop offset="1" className="nf-stop-f2e4d9" />
            </linearGradient>
            <linearGradient id="nf-skin-ear" x1="0" y1="0" x2="1" y2="0">
                <stop offset="0" className="nf-stop-e8d3c4" />
                <stop offset="1" className="nf-stop-f1e2d7" />
            </linearGradient>
            <linearGradient id="nf-hair" x1="0.2" y1="0" x2="0.6" y2="1">
                <stop offset="0" className="nf-stop-1f5480" />
                <stop offset="0.6" className="nf-stop-0f3a5e" />
                <stop offset="1" className="nf-stop-0a304f" />
            </linearGradient>
            <linearGradient id="nf-shirt" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" className="nf-stop-f7fbfe" />
                <stop offset="0.55" className="nf-stop-e3eff8" />
                <stop offset="1" className="nf-stop-cde2f1" />
            </linearGradient>
            <linearGradient id="nf-shirt-shade" x1="0" y1="0" x2="1" y2="0">
                <stop offset="0" className="nf-stop-2080be" stopOpacity="0.16" />
                <stop offset="0.25" className="nf-stop-2080be" stopOpacity="0" />
                <stop offset="0.75" className="nf-stop-2080be" stopOpacity="0" />
                <stop offset="1" className="nf-stop-2080be" stopOpacity="0.16" />
            </linearGradient>
        </defs>

        <circle className="nf-figure__roll-guide" cx="120" cy="80" r="70" />

        {/* Upper chest inside the neckline; the shirt covers everything outside the scoop. */}
        <path className="nf-figure__chest" d="M93 156H147C146 180 134 194 120 194C106 194 94 180 93 156Z" />
        <path className="nf-figure__detail" d="M115.5 171.5Q120 175.5 124.5 171.5" />
        <path className="nf-figure__detail" d="M117 176C109 172.5 99 171 87 172.5M123 176C131 172.5 141 171 153 172.5" />

        <g className="nf-figure__neck">
            <path className="nf-figure__neck-skin" d="M97 100C98 124 97 146 91 167H149C143 146 142 124 143 100Z" />
            {/* Shadow the jaw casts on the neck. */}
            <path className="nf-figure__jaw-shadow" d="M97.5 110C107 126 133 126 142.5 110L142.6 129C132 138 108 138 97.4 129Z" />
            <path className="nf-figure__line" d="M98 114C98.5 132 96.5 151 91 167M142 114C141.5 132 143.5 151 149 167" />
            {/* Sternocleidomastoid, from behind each ear down to the notch between the collar bones. */}
            <path className="nf-figure__muscle" d="M101.5 121C106 138 112 154 117.5 170M138.5 121C134 138 128 154 122.5 170" />

            <g className="nf-figure__head">
                <path className="nf-figure__hair-back" d="M76 88C68 50 88 16 121 16C154 16 172 50 164 88C162.5 80 161 73 158 66H82C79 73 77.5 80 76 88Z" />

                <path className="nf-figure__ear" d="M82 82C73 76 67.5 85 69.5 95C71 104 76.5 111 85 109Z" />
                <path className="nf-figure__ear" d="M158 82C167 76 172.5 85 170.5 95C169 104 163.5 111 155 109Z" />
                <path className="nf-figure__detail" d="M80 88C75.5 89.5 75 98 79.5 102.5M160 88C164.5 89.5 165 98 160.5 102.5" />

                <path className="nf-figure__face" d="M120 28C147 28 162 46 162 72C162 88 160 99 155 108.5C149 119.5 136 130.5 120 132C104 130.5 91 119.5 85 108.5C80 99 78 88 78 72C78 46 93 28 120 28Z" />
                {/* Soft shade down each side of the face and under the cheekbones. */}
                <path className="nf-figure__shade" d="M81 80C82 96 88 110 99 121C92 110 88.5 98 88 84Z" />
                <path className="nf-figure__shade" d="M159 80C158 96 152 110 141 121C148 110 151.5 98 152 84Z" />

                <g className="nf-figure__hairline">
                    <path className="nf-figure__hair" d="M77.5 79C73.5 46 92 20 121 20C150 20 167 44 162.5 79C161 69 158 61 153 55.5C146 58.5 136 58 126.5 54C116.5 50 109 45.5 104.5 41C100.5 49.5 93 56.5 85 61C81.5 66.5 79 72.5 77.5 79Z" />
                    <path className="nf-figure__hair-strand" d="M104.5 41C117 34 137 35 153 47M108 30C124 25 144 30 157 42M104.5 41C97 35 89 40 84.5 50M112 46.5C124 44 138 47 148 52" />
                </g>

                <g className="nf-figure__features">
                    <path className="nf-figure__brow" d="M96.5 72.5C101.5 69.2 108.5 68.8 114 70.8M126 70.8C131.5 68.8 138.5 69.2 143.5 72.5" />
                    <path className="nf-figure__lid" d="M100 82.5C104 85.6 109 85.6 113 82.5M127 82.5C131 85.6 136 85.6 140 82.5" />
                    <path className="nf-figure__nose-shade" d="M117.5 79C116.5 88 114.5 95 112 99.5C115 101.5 118 102 120 101.5C117.8 95 117.5 87 117.5 79Z" />
                    <path className="nf-figure__nose" d="M113.5 101.2C115.8 103.2 118 103.4 120 102.8C122 103.4 124.2 103.2 126.5 101.2" />
                    <path className="nf-figure__mouth" d="M111 114.6C115.5 115.3 124.5 115.3 129 114.6" />
                    <path className="nf-figure__detail" d="M115.5 119C118.5 119.6 121.5 119.6 124.5 119" />
                </g>
            </g>
        </g>

        <path className="nf-figure__shirt" d="M92 157.5C78 163.5 62 168 46 174C30 179.5 20 194 18 214L16 250H224L222 214C220 194 210 179.5 194 174C178 168 162 163.5 148 157.5C146 172 134 182 120 182C106 182 94 172 92 157.5Z" />
        <path className="nf-figure__shirt-shade" d="M92 157.5C78 163.5 62 168 46 174C30 179.5 20 194 18 214L16 250H224L222 214C220 194 210 179.5 194 174C178 168 162 163.5 148 157.5C146 172 134 182 120 182C106 182 94 172 92 157.5Z" />
        <path className="nf-figure__detail" d="M87.5 160C90 178 104 188 120 188C136 188 150 178 152.5 160" />
        <path className="nf-figure__detail" d="M47 176C37 186 33 201 35 224M193 176C203 186 207 201 205 224" />
    </svg>
  );
}
