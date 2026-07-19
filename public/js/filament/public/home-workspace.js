(function () {
    'use strict';

    const hero = document.getElementById('tl-hero');
    const canvas = document.getElementById('tl-canvas');
    const progressFill = document.getElementById('tl-progress-fill');
    const progressCurrent = document.getElementById('tl-progress-current');
    const copyCard = document.getElementById('tl-copy-card');
    const kicker = document.getElementById('tl-hero-kicker');
    const heading = document.getElementById('tl-hero-heading');
    const support = document.getElementById('tl-hero-support');
    const body = document.getElementById('tl-hero-body');
    const primaryAction = document.getElementById('tl-copy-primary');
    const secondaryAction = document.getElementById('tl-copy-secondary');
    const skipAction = document.getElementById('tl-copy-skip');
    const phaseButtons = Array.prototype.slice.call(document.querySelectorAll('[data-phase-dot]'));
    const skipControls = Array.prototype.slice.call(document.querySelectorAll('[data-skip-intro]'));

    if (!hero || !canvas || !copyCard) return;

    const reducedMotionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
    const chapterEase = 'power3.inOut';
    const finalSettleEase = 'back.out(0.65)';
    const copyExitDuration = 0.14;
    const copyEnterDuration = 0.28;
    const copyEnterDelay = 0.035;

    const messages = {
        enter: {
            label: 'Enter',
            kicker: 'Inside the Therapist\'s Workspace',
            title: 'A better space for care.',
            support: 'TheraLink connects therapists and patients through one trusted system.',
            body: 'Step into a calm therapist room where sessions, messages, progress, and support stay connected without losing the human side of care.',
            position: 'lead',
            showPrimary: true,
            showSecondary: false,
            showSkip: true
        },
        wall: {
            label: 'Wall',
            kicker: 'Chapter 2',
            title: 'Connect, organize, support.',
            support: 'Keep relationships close, information orderly, and care easier to follow.',
            body: 'Architectural panels emerge from the wall with clear blue and green structure instead of floating placeholder cards.',
            position: 'wall',
            showPrimary: false,
            showSecondary: false,
            showSkip: false
        },
        workspace: {
            label: 'Workspace',
            kicker: 'Chapter 3',
            title: 'Everything your practice needs, in one connected space.',
            support: 'Sessions, patient messages, progress, and direct contact stay organized in one therapist workspace.',
            body: 'The monitor becomes a focal point with a readable TheraLink interface, stronger desk lighting, and clear clinical tools around it.',
            position: 'workspace',
            showPrimary: false,
            showSecondary: false,
            showSkip: false
        },
        contact: {
            label: 'Contact',
            kicker: 'Chapter 4',
            title: 'Contact your therapist.',
            support: 'Reach out when support matters.',
            body: 'The patient chair receives a calmer blue accent while the therapist chair gains a richer green rim light and a stronger professional silhouette behind the desk.',
            position: 'contact',
            showPrimary: false,
            showSecondary: false,
            showSkip: false
        },
        connection: {
            label: 'Connection',
            kicker: 'Chapter 5',
            title: 'Care works better when it stays connected.',
            support: 'TheraLink brings therapists and patients into one trusted care journey.',
            body: 'A controlled blue-green path links the patient chair, workspace, therapist chair, and care panels without turning the room into an effects demo.',
            position: 'connection',
            showPrimary: false,
            showSecondary: false,
            showSkip: false
        },
        final: {
            label: 'TheraLink',
            kicker: 'TheraLink',
            title: 'Where care finds connection.',
            support: 'A trusted space for therapists and patients to move forward together.',
            body: 'The complete room settles into one bright, balanced composition with the full care relationship visible at a glance.',
            position: 'final',
            showPrimary: true,
            showSecondary: true,
            showSkip: true
        }
    };

    function hasWebGL() {
        try {
            const testCanvas = document.createElement('canvas');
            return !!(window.WebGLRenderingContext
                && (testCanvas.getContext('webgl') || testCanvas.getContext('experimental-webgl')));
        } catch (error) {
            return false;
        }
    }

    function currentBand(width) {
        if (width < 768) return 'mobile';
        if (width < 1120) return 'tablet';
        return 'desktop';
    }

    function setCardButtons(message) {
        primaryAction.classList.toggle('tl-hidden', !message.showPrimary);
        secondaryAction.classList.toggle('tl-hidden', !message.showSecondary);
        skipAction.classList.toggle('tl-hidden', !message.showSkip);
    }

    function renderMessage(key) {
        const message = messages[key] || messages.enter;
        hero.dataset.cardPosition = message.position;
        copyCard.dataset.position = message.position;
        kicker.textContent = message.kicker;
        heading.textContent = message.title;
        support.textContent = message.support;
        body.textContent = message.body;
        if (progressCurrent) progressCurrent.textContent = message.label;
        setCardButtons(message);
    }

    function setStaticMode() {
        document.body.classList.add('tl-static');
        hero.dataset.scene = 'static';
        hero.dataset.phase = 'final';
        renderMessage('final');
        if (progressFill) progressFill.style.transform = 'scaleX(1)';
        phaseButtons.forEach(function (button) {
            button.classList.toggle('is-active', button.getAttribute('data-phase-dot') === 'final');
        });
    }

    if (window.__TheraLinkWorkspaceHomepage && typeof window.__TheraLinkWorkspaceHomepage.destroy === 'function') {
        window.__TheraLinkWorkspaceHomepage.destroy();
    }

    const dependenciesReady = typeof THREE !== 'undefined'
        && typeof gsap !== 'undefined'
        && typeof ScrollTrigger !== 'undefined'
        && window.TheraLinkWorkspace
        && typeof window.TheraLinkWorkspace.createHomepageConfig === 'function'
        && typeof window.TheraLinkWorkspace.createSceneRuntime === 'function';

    if (reducedMotionQuery.matches || !dependenciesReady || !hasWebGL()) {
        setStaticMode();
        return;
    }

    gsap.registerPlugin(ScrollTrigger);
    document.body.classList.remove('tl-static');

    function activePhase(config, progress) {
        for (let index = 0; index < config.phases.length; index += 1) {
            const phase = config.phases[index];
            if (progress >= phase.start && progress < phase.end) return phase.key;
        }
        return config.phases[config.phases.length - 1].key;
    }

    function init() {
        let config = window.TheraLinkWorkspace.createHomepageConfig(window.innerWidth);
        let band = currentBand(window.innerWidth);
        let runtime = window.TheraLinkWorkspace.createSceneRuntime({
            THREE: THREE,
            hero: hero,
            canvas: canvas,
            config: config
        });
        let timeline = null;
        let observer = null;
        let resizeTimer = null;
        let rafId = null;
        let running = false;
        let heroVisible = true;
        let visibilityHandler = null;
        let resizeHandler = null;
        let pageHideHandler = null;
        let skipHandler = null;
        let phaseNavHandler = null;
        let currentMessageKey = 'enter';
        const sectionAnimations = [];

        function animateMessageTo(key, immediate) {
            if (currentMessageKey === key && !immediate) return;
            currentMessageKey = key;
            gsap.killTweensOf(copyCard);

            if (immediate) {
                renderMessage(key);
                gsap.set(copyCard, { autoAlpha: 1, y: 0 });
                return;
            }

            gsap.to(copyCard, {
                autoAlpha: 0,
                y: -14,
                duration: copyExitDuration,
                ease: chapterEase,
                onComplete: function () {
                    renderMessage(key);
                    gsap.fromTo(copyCard, {
                        autoAlpha: 0,
                        y: 18
                    }, {
                        autoAlpha: 1,
                        y: 0,
                        duration: copyEnterDuration,
                        delay: copyEnterDelay,
                        ease: chapterEase
                    });
                }
            });
        }

        function setPhase(progress, immediate) {
            const phase = activePhase(config, progress);
            hero.dataset.phase = phase;
            if (progressFill) progressFill.style.transform = 'scaleX(' + progress + ')';
            phaseButtons.forEach(function (button) {
                button.classList.toggle('is-active', button.getAttribute('data-phase-dot') === phase);
            });
            animateMessageTo(phase, !!immediate);
        }

        function buildTimeline() {
            timeline = gsap.timeline({
                // Camera keyframes stay linear so the renderer's damping lerp is their sole ease.
                // Copy fades and temperature crossfades opt into power3.inOut independently.
                defaults: { ease: 'none' },
                scrollTrigger: {
                    trigger: hero,
                    start: 'top top',
                    end: function () {
                        return config.scrollLength;
                    },
                    pin: true,
                    scrub: 0.68,
                    anticipatePin: 1,
                    invalidateOnRefresh: true,
                    onUpdate: function (self) {
                        setPhase(self.progress);
                    }
                }
            });

            timeline.to(runtime.state.cameraPos, {
                x: config.camera.wall.pos.x,
                y: config.camera.wall.pos.y,
                z: config.camera.wall.pos.z,
                duration: 0.18
            }, 0);
            timeline.to(runtime.state.cameraTarget, {
                x: config.camera.wall.target.x,
                y: config.camera.wall.target.y,
                z: config.camera.wall.target.z,
                duration: 0.18
            }, 0);
            timeline.to(runtime.state, { roomIntro: 1, duration: 0.18 }, 0);

            timeline.to(runtime.state, { panel1: 1, duration: 0.08 }, 0.22);
            timeline.to(runtime.state, { panel2: 1, duration: 0.08 }, 0.28);
            timeline.to(runtime.state, { panel3: 1, duration: 0.08 }, 0.34);

            timeline.to(runtime.state.cameraPos, {
                x: config.camera.workspace.pos.x,
                y: config.camera.workspace.pos.y,
                z: config.camera.workspace.pos.z,
                duration: 0.22
            }, 0.38);
            timeline.to(runtime.state.cameraTarget, {
                x: config.camera.workspace.target.x,
                y: config.camera.workspace.target.y,
                z: config.camera.workspace.target.z,
                duration: 0.22
            }, 0.38);
            timeline.to(runtime.state, { monitorPower: 1, duration: 0.16 }, 0.42);
            // Workspace/system beat: crisp cool light.
            timeline.to(runtime.state, {
                temperature: 0.12,
                duration: 0.2,
                ease: chapterEase
            }, 0.4);

            timeline.to(runtime.state.cameraPos, {
                x: config.camera.contact.pos.x,
                y: config.camera.contact.pos.y,
                z: config.camera.contact.pos.z,
                duration: 0.2
            }, 0.6);
            timeline.to(runtime.state.cameraTarget, {
                x: config.camera.contact.target.x,
                y: config.camera.contact.target.y,
                z: config.camera.contact.target.z,
                duration: 0.2
            }, 0.6);
            timeline.to(runtime.state, {
                chairReveal: 1,
                patientAccent: 1,
                therapistAccent: 1,
                duration: 0.18
            }, 0.62);
            // Human-connection beat: warm, softer light.
            timeline.to(runtime.state, {
                temperature: 0.9,
                duration: 0.2,
                ease: chapterEase
            }, 0.6);

            timeline.to(runtime.state.cameraPos, {
                x: config.camera.connection.pos.x,
                y: config.camera.connection.pos.y,
                z: config.camera.connection.pos.z,
                duration: 0.12
            }, 0.8);
            timeline.to(runtime.state.cameraTarget, {
                x: config.camera.connection.target.x,
                y: config.camera.connection.target.y,
                z: config.camera.connection.target.z,
                duration: 0.12
            }, 0.8);
            timeline.to(runtime.state, { connectionProgress: 1, duration: 0.12 }, 0.8);
            // Care-path glow travels patient → panel along its length as the path completes.
            // Its longer, earlier pass deliberately trails at a different rate than the camera.
            timeline.to(runtime.state, { pathTravel: 1, duration: 0.24 }, 0.78);
            timeline.to(runtime.state, {
                temperature: 0.82,
                duration: 0.12,
                ease: chapterEase
            }, 0.8);

            timeline.to(runtime.state.cameraPos, {
                x: config.camera.final.pos.x,
                y: config.camera.final.pos.y,
                z: config.camera.final.pos.z,
                duration: 0.08,
                ease: finalSettleEase
            }, 0.92);
            timeline.to(runtime.state.cameraTarget, {
                x: config.camera.final.target.x,
                y: config.camera.final.target.y,
                z: config.camera.final.target.z,
                duration: 0.08,
                ease: finalSettleEase
            }, 0.92);
            timeline.to(runtime.state, { finalGlow: 1, duration: 0.08 }, 0.92);
            // Settled beat: light temperature relaxes back toward balanced, and the monitor calms
            // so it stops competing with the plinth — the plinth leads the settled wide composition.
            timeline.to(runtime.state, {
                temperature: 0.52,
                duration: 0.08,
                ease: chapterEase
            }, 0.92);
            timeline.to(runtime.state, { monitorPower: 0.42, duration: 0.1 }, 0.9);

            timeline.to('.tl-scroll-indicator', {
                autoAlpha: 0,
                duration: 0.08
            }, 0.16);
        }

        function frame() {
            if (!running) return;
            rafId = requestAnimationFrame(frame);
            runtime.update();
        }

        function start() {
            if (running) return;
            running = true;
            rafId = requestAnimationFrame(frame);
        }

        function stop() {
            running = false;
            if (rafId) {
                cancelAnimationFrame(rafId);
                rafId = null;
            }
        }

        function connectObservers() {
            observer = new IntersectionObserver(function (entries) {
                heroVisible = !!entries[0] && entries[0].isIntersecting;
                if (heroVisible && !document.hidden) start();
                else stop();
            }, { threshold: 0 });

            observer.observe(hero);

            visibilityHandler = function () {
                if (document.hidden) stop();
                else if (heroVisible) start();
            };

            pageHideHandler = function () {
                stop();
            };

            document.addEventListener('visibilitychange', visibilityHandler);
            window.addEventListener('pagehide', pageHideHandler);
        }

        function destroySceneOnly() {
            stop();
            if (timeline) {
                if (timeline.scrollTrigger) timeline.scrollTrigger.kill();
                timeline.kill();
                timeline = null;
            }
            runtime.destroy();
        }

        function rebuildScene() {
            const nextConfig = window.TheraLinkWorkspace.createHomepageConfig(window.innerWidth);
            const nextBand = currentBand(window.innerWidth);

            if (nextBand !== band) {
                destroySceneOnly();
                hero.dataset.scene = 'loading';
                config = nextConfig;
                band = nextBand;
                runtime = window.TheraLinkWorkspace.createSceneRuntime({
                    THREE: THREE,
                    hero: hero,
                    canvas: canvas,
                    config: config
                });
                buildTimeline();
                // Refresh applies current scroll progress into the new timeline/state before we
                // snap dampers — otherwise the camera lerps from start and visibly jumps.
                ScrollTrigger.refresh();
                if (typeof runtime.snapCamera === 'function') runtime.snapCamera();
                setPhase(timeline && timeline.scrollTrigger ? timeline.scrollTrigger.progress : 0, true);
                applyPostProcessing();
                if (heroVisible && !document.hidden) start();
                return;
            }

            config = nextConfig;
            runtime.resize(config);
            ScrollTrigger.refresh();
        }

        resizeHandler = function () {
            window.clearTimeout(resizeTimer);
            resizeTimer = window.setTimeout(rebuildScene, 90);
        };

        function applyPostProcessing() {
            if (window.TheraLinkPost && runtime && typeof runtime.enablePostProcessing === 'function') {
                runtime.enablePostProcessing(window.TheraLinkPost);
            }
        }

        // The composer passes load after first paint; upgrade whenever they become available,
        // and re-apply after a band-change rebuild creates a fresh runtime.
        window.addEventListener('theralink:webgl-ready', applyPostProcessing);

        animateMessageTo('enter', true);
        buildTimeline();
        connectObservers();
        setPhase(0);
        applyPostProcessing();
        start();

        skipHandler = function () {
            const mainContent = document.getElementById('main-content');
            if (!mainContent) return;
            mainContent.scrollIntoView({
                behavior: reducedMotionQuery.matches ? 'auto' : 'smooth',
                block: 'start'
            });
        };

        phaseNavHandler = function (event) {
            const targetPhase = event.currentTarget.getAttribute('data-phase-dot');
            if (!timeline || !timeline.scrollTrigger) return;

            const trigger = timeline.scrollTrigger;
            const phase = config.phases.find(function (entry) {
                return entry.key === targetPhase;
            });

            if (!phase) return;

            const destination = trigger.start + ((trigger.end - trigger.start) * phase.start);
            window.scrollTo({
                top: destination,
                behavior: reducedMotionQuery.matches ? 'auto' : 'smooth'
            });
        };

        skipControls.forEach(function (control) {
            control.addEventListener('click', skipHandler);
        });

        phaseButtons.forEach(function (button) {
            button.addEventListener('click', phaseNavHandler);
        });

        window.addEventListener('resize', resizeHandler);

        gsap.utils.toArray('.tl-section').forEach(function (section) {
            sectionAnimations.push(gsap.from(section, {
                autoAlpha: 0,
                y: 28,
                duration: 0.78,
                ease: 'power2.out',
                scrollTrigger: {
                    trigger: section,
                    start: 'top 86%',
                    once: true
                }
            }));
        });

        return {
            destroy: function () {
                window.removeEventListener('resize', resizeHandler);
                window.removeEventListener('theralink:webgl-ready', applyPostProcessing);
                window.clearTimeout(resizeTimer);
                if (observer) observer.disconnect();
                if (visibilityHandler) document.removeEventListener('visibilitychange', visibilityHandler);
                if (pageHideHandler) window.removeEventListener('pagehide', pageHideHandler);
                if (skipHandler) {
                    skipControls.forEach(function (control) {
                        control.removeEventListener('click', skipHandler);
                    });
                }
                if (phaseNavHandler) {
                    phaseButtons.forEach(function (button) {
                        button.removeEventListener('click', phaseNavHandler);
                    });
                }
                sectionAnimations.forEach(function (animation) {
                    if (animation.scrollTrigger) animation.scrollTrigger.kill();
                    animation.kill();
                });
                destroySceneOnly();
                runtime = null;
                if (progressFill) progressFill.style.transform = 'scaleX(0)';
            }
        };
    }

    window.__TheraLinkWorkspaceHomepage = init();
})();
