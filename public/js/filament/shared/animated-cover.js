/**
 * Frozen first-frame poster for animated WebP/GIF covers; play only while hovered/focused.
 *
 * Usage: x-data="tmAnimatedCover(ex.cover_url)"
 */
window.tmAnimatedCover = function (src) {
    return {
        src: typeof src === 'string' ? src : '',
        playing: false,
        posterReady: false,

        init() {
            this.capturePoster();
        },

        capturePoster() {
            if (! this.src) {
                return;
            }

            const probe = new Image();
            probe.decoding = 'async';
            probe.onload = () => {
                const canvas = this.$refs.poster;
                if (! canvas) {
                    return;
                }

                const width = probe.naturalWidth || 1;
                const height = probe.naturalHeight || 1;
                canvas.width = width;
                canvas.height = height;

                const ctx = canvas.getContext('2d');
                if (! ctx) {
                    return;
                }

                ctx.drawImage(probe, 0, 0);
                this.posterReady = true;
            };
            probe.onerror = () => {
                this.posterReady = false;
            };
            probe.src = this.src;
        },

        play() {
            if (! this.src || this.playing) {
                return;
            }

            this.playing = true;
            const live = this.$refs.live;
            if (live) {
                live.src = this.src;
            }
        },

        pause() {
            if (! this.playing) {
                return;
            }

            this.playing = false;
            const live = this.$refs.live;
            if (live) {
                live.removeAttribute('src');
                live.src = '';
            }
        },
    };
};
