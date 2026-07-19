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
    const phaseButtons = Array.prototype.slice.call(document.querySelectorAll('[data-phase-dot]'));
    const skipControls = Array.prototype.slice.call(document.querySelectorAll('[data-skip-intro]'));

    if (!hero || !canvas || !copyCard) return;

    const reducedMotionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
    const chapterEase = 'power3.inOut';
    const finalSettleEase = 'power2.inOut';

    // Opening and reveal carry DOM narrative copy. During frame beats the card clears the view;
    // the visible destination copy is printed directly into each Three.js board texture.
    const messages = {
        enter: {
            label: 'Enter',
            kicker: 'For physiotherapy practices',
            title: 'Run your practice. Keep care connected.',
            support: 'TheraLink brings appointments, patient records, sessions, reports, and progress into one calm workspace.',
            body: 'Keep every patient connection clear from first contact through ongoing care.',
            position: 'lead',
            showPrimary: true,
            showSecondary: true
        },
        frame1: { label: 'Policies', hideCard: true },
        frame2: { label: 'About', hideCard: true },
        frame3: { label: 'Contact', hideCard: true },
        reveal: {
            label: 'TheraLink',
            kicker: 'TheraLink',
            title: 'Where care finds connection.',
            support: 'TheraLink keeps appointments, patient records, sessions, reports, and progress connected so therapists and patients can move care forward together.',
            body: 'Care stays clear, continuous, and human.',
            position: 'final',
            showPrimary: true,
            showSecondary: true
        }
    };

    const frameIndexByPhase = { frame1: 0, frame2: 1, frame3: 2 };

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
    }

    function renderMessage(key) {
        const message = messages[key] || messages.enter;
        if (progressCurrent) progressCurrent.textContent = message.label;
        // Frame beats hand visible copy to the physical board, so there is no DOM card to update.
        if (message.hideCard) return;
        hero.dataset.cardPosition = message.position;
        copyCard.dataset.position = message.position;
        kicker.textContent = message.kicker;
        heading.textContent = message.title;
        support.textContent = message.support;
        body.textContent = message.body;
        setCardButtons(message);
    }

    function setStaticMode() {
        document.body.classList.add('tl-static');
        hero.dataset.scene = 'static';
        hero.dataset.phase = 'reveal';
        renderMessage('reveal');
        if (progressFill) progressFill.style.transform = 'scaleX(1)';
        phaseButtons.forEach(function (button) {
            button.classList.toggle('is-active', button.getAttribute('data-phase-dot') === 'reveal');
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

        const raycaster = new THREE.Raycaster();
        const pointer = new THREE.Vector2();
        let hoveredPortal = -1;
        let portalDownAt = null;
        let portalMoveHandler = null;
        let portalLeaveHandler = null;
        let portalDownHandler = null;
        let portalUpHandler = null;
        let portalClickAllowed = true;

        function getPortalMeshes() {
            if (!runtime || !runtime.panels) return [];
            const activeIndex = runtime.state.activePanel;
            const activePanel = runtime.panels[activeIndex];
            return activePanel && activePanel.face ? [activePanel.face] : [];
        }

        function setPortalHover(index) {
            if (!runtime || !runtime.state) return;
            hoveredPortal = index;
            runtime.state.portalHover[0] = index === 0 ? 1 : 0;
            runtime.state.portalHover[1] = index === 1 ? 1 : 0;
            runtime.state.portalHover[2] = index === 2 ? 1 : 0;
        }

        function clearPortalHover() {
            if (!runtime || !runtime.state) return;
            hoveredPortal = -1;
            runtime.state.portalHover[0] = 0;
            runtime.state.portalHover[1] = 0;
            runtime.state.portalHover[2] = 0;
            if (canvas) canvas.style.cursor = '';
        }

        function onPortalPointerMove(event) {
            if (config.isMobile || !runtime || !runtime.camera || !canvas) return;
            const rect = canvas.getBoundingClientRect();
            pointer.x = ((event.clientX - rect.left) / rect.width) * 2 - 1;
            pointer.y = -((event.clientY - rect.top) / rect.height) * 2 + 1;
            raycaster.setFromCamera(pointer, runtime.camera);
            const intersects = raycaster.intersectObjects(getPortalMeshes(), false);
            if (intersects.length > 0) {
                const data = intersects[0].object.userData;
                if (typeof data.portalIndex === 'number') {
                    setPortalHover(data.portalIndex);
                    canvas.style.cursor = 'pointer';
                    return;
                }
            }
            clearPortalHover();
        }

        function onPortalPointerDown(event) {
            if (config.isMobile) return;
            portalDownAt = { x: event.clientX, y: event.clientY };
            portalClickAllowed = true;
        }

        function onPortalPointerMoveWindow(event) {
            if (!portalDownAt || config.isMobile) return;
            const dx = event.clientX - portalDownAt.x;
            const dy = event.clientY - portalDownAt.y;
            if (Math.sqrt(dx * dx + dy * dy) > 8) {
                portalClickAllowed = false;
            }
        }

        function onPortalPointerUp(event) {
            if (config.isMobile || !portalDownAt) return;
            portalDownAt = null;
            if (!portalClickAllowed) return;
            // Re-resolve the exact release point so a frame click does not depend on whether a
            // throttled mousemove happened to run immediately before mouseup.
            onPortalPointerMove(event);
            if (hoveredPortal >= 0 && runtime && runtime.portalDestinations) {
                window.location.href = runtime.portalDestinations[hoveredPortal];
            }
        }

        function connectPortalInteraction() {
            if (!canvas || config.isMobile) return;
            canvas.classList.add('tl-hero__canvas--interactive');
            portalMoveHandler = onPortalPointerMove;
            portalLeaveHandler = clearPortalHover;
            portalDownHandler = onPortalPointerDown;
            portalUpHandler = onPortalPointerUp;
            canvas.addEventListener('mousemove', portalMoveHandler);
            canvas.addEventListener('mouseleave', portalLeaveHandler);
            canvas.addEventListener('mousedown', portalDownHandler);
            window.addEventListener('mousemove', onPortalPointerMoveWindow);
            window.addEventListener('mouseup', portalUpHandler);
        }

        function disconnectPortalInteraction() {
            if (!canvas) return;
            canvas.classList.remove('tl-hero__canvas--interactive');
            if (portalMoveHandler) canvas.removeEventListener('mousemove', portalMoveHandler);
            if (portalLeaveHandler) canvas.removeEventListener('mouseleave', portalLeaveHandler);
            if (portalDownHandler) canvas.removeEventListener('mousedown', portalDownHandler);
            window.removeEventListener('mousemove', onPortalPointerMoveWindow);
            if (portalUpHandler) window.removeEventListener('mouseup', portalUpHandler);
            portalMoveHandler = null;
            portalLeaveHandler = null;
            portalDownHandler = null;
            portalUpHandler = null;
        }

        function animateMessageTo(key, immediate) {
            if (currentMessageKey === key && !immediate) return;
            currentMessageKey = key;
            gsap.killTweensOf(copyCard);

            const message = messages[key] || messages.enter;

            // Keep this phase change deterministic. On software WebGL and low-end devices a
            // frame-based opacity tween can lag for seconds behind the already-settled camera,
            // obscuring a physical board or leaving the final card translucent.
            if (message.hideCard) {
                if (progressCurrent) progressCurrent.textContent = message.label;
                gsap.set(copyCard, { autoAlpha: 0, y: -14 });
                return;
            }

            renderMessage(key);
            gsap.set(copyCard, { autoAlpha: 1, y: 0 });
        }

        function setPhase(progress, immediate) {
            const phase = activePhase(config, progress);
            hero.dataset.phase = phase;
            const activePanel = Object.prototype.hasOwnProperty.call(frameIndexByPhase, phase)
                ? frameIndexByPhase[phase]
                : -1;
            if (runtime.state.activePanel !== activePanel) {
                clearPortalHover();
                runtime.state.activePanel = activePanel;
            }
            if (progressFill) progressFill.style.transform = 'scaleX(' + progress + ')';
            phaseButtons.forEach(function (button) {
                button.classList.toggle('is-active', button.getAttribute('data-phase-dot') === phase);
            });
            animateMessageTo(phase, !!immediate);
        }

        function moveCameraTo(key, at, dur, ease) {
            const keyframe = config.camera[key];
            timeline.to(runtime.state.cameraPos, {
                x: keyframe.pos.x, y: keyframe.pos.y, z: keyframe.pos.z,
                duration: dur, ease: ease || 'none'
            }, at);
            timeline.to(runtime.state.cameraTarget, {
                x: keyframe.target.x, y: keyframe.target.y, z: keyframe.target.z,
                duration: dur, ease: ease || 'none'
            }, at);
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
                    onToggle: function (self) {
                        // A pinned element can briefly report as non-intersecting while its
                        // spacer is being transformed. ScrollTrigger is the authoritative
                        // visibility signal during the cinematic itself.
                        heroVisible = self.isActive;
                        hero.dataset.cinematicActive = self.isActive ? 'true' : 'false';
                        if (self.isActive && !document.hidden) start();
                        else if (!self.isActive) stop();
                    },
                    onUpdate: function (self) {
                        if (self.isActive && !document.hidden) start();
                        setPhase(self.progress);
                    }
                }
            });

            if (config.isMobile) {
                // Mobile fallback: calm opening → reveal, with normal destination cards below.
                timeline.to(runtime.state, { roomIntro: 1, duration: 0.3 }, 0);
                timeline.to(runtime.state, { panel1: 1, panel2: 1, panel3: 1, duration: 0.3 }, 0.1);
                moveCameraTo('reveal', 0.44, 0.34, finalSettleEase);
                timeline.to(runtime.state, {
                    chairReveal: 1, patientAccent: 1, therapistAccent: 1, duration: 0.22
                }, 0.48);
                timeline.to(runtime.state, { connectionProgress: 1, duration: 0.18 }, 0.70);
                timeline.to(runtime.state, { monitorPower: 0.4, duration: 0.18 }, 0.52);
                timeline.to(runtime.state, { temperature: 0.82, duration: 0.24, ease: chapterEase }, 0.5);
                timeline.to(runtime.state, { finalGlow: 1, duration: 0.16 }, 0.72);
                timeline.to(runtime.state, { finalHold: 1, duration: 0.12 }, 0.88);
                return;
            }

            // Desktop / tablet — restrained physical frame inspection.
            // Reveal the wall frames early so they read as lit as the camera approaches them.
            timeline.to(runtime.state, { roomIntro: 1, duration: 0.14 }, 0);
            timeline.to(runtime.state, { panel1: 1, duration: 0.06 }, 0.1);
            timeline.to(runtime.state, { panel2: 1, duration: 0.06 }, 0.12);
            timeline.to(runtime.state, { panel3: 1, duration: 0.06 }, 0.14);
            // Frames are nav destinations, not the workspace beat — hold light cool/neutral here.
            timeline.to(runtime.state, { temperature: 0.32, duration: 0.14, ease: chapterEase }, 0.12);

            // Camera retains the wall composition while the selected object supplies emphasis.
            moveCameraTo('frame1', 0.10, 0.08, chapterEase);
            moveCameraTo('frame2', 0.32, 0.08, chapterEase);
            moveCameraTo('frame3', 0.54, 0.08, chapterEase);
            timeline.to(runtime.state, { frameFocus1: 1, duration: 0.05, ease: 'power2.inOut' }, 0.14);
            timeline.to(runtime.state, { frameFocus1: 0, duration: 0.05, ease: 'sine.inOut' }, 0.31);
            timeline.to(runtime.state, { frameFocus2: 1, duration: 0.05, ease: 'power2.inOut' }, 0.36);
            timeline.to(runtime.state, { frameFocus2: 0, duration: 0.05, ease: 'sine.inOut' }, 0.53);
            timeline.to(runtime.state, { frameFocus3: 1, duration: 0.05, ease: 'power2.inOut' }, 0.58);
            timeline.to(runtime.state, { frameFocus3: 0, duration: 0.05, ease: 'sine.inOut' }, 0.75);

            // Final pull-back reveal: chairs + seated avatars + the care-path linking the two people.
            moveCameraTo('reveal', 0.76, 0.09, finalSettleEase);
            timeline.to(runtime.state, {
                chairReveal: 1, patientAccent: 1, therapistAccent: 1, duration: 0.05
            }, 0.78);
            // The care path appears only after both chest anchors reach their settled base pose.
            timeline.to(runtime.state, { connectionProgress: 1, duration: 0.07 }, 0.84);
            timeline.to(runtime.state, { monitorPower: 0.45, duration: 0.08 }, 0.80);
            // Human-connection beat: warm, softer light for the reveal.
            timeline.to(runtime.state, { temperature: 0.85, duration: 0.10, ease: chapterEase }, 0.78);
            timeline.to(runtime.state, { finalGlow: 1, duration: 0.06 }, 0.87);
            timeline.to(runtime.state, { finalHold: 1, duration: 0.07 }, 0.93);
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
                const cinematicActive = !!(timeline
                    && timeline.scrollTrigger
                    && timeline.scrollTrigger.isActive);
                heroVisible = (!!entries[0] && entries[0].isIntersecting) || cinematicActive;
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
                disconnectPortalInteraction();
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
                connectPortalInteraction();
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
        connectPortalInteraction();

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

            const phaseTarget = Object.prototype.hasOwnProperty.call(frameIndexByPhase, phase.key)
                ? phase.start + ((phase.end - phase.start) * 0.5)
                : phase.start;
            const destination = trigger.start + ((trigger.end - trigger.start) * phaseTarget);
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
                disconnectPortalInteraction();
                destroySceneOnly();
                runtime = null;
                delete hero.dataset.cinematicActive;
                if (progressFill) progressFill.style.transform = 'scaleX(0)';
            }
        };
    }

    window.__TheraLinkWorkspaceHomepage = init();
})();
