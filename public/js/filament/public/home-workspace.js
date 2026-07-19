(function () {
    'use strict';

    const hero = document.getElementById('tl-hero');
    const stage = hero ? hero.querySelector('[data-cinematic-stage]') : null;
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
    const phaseNav = hero ? hero.querySelector('.tl-phase-nav') : null;
    const skipControls = Array.prototype.slice.call(document.querySelectorAll('[data-skip-intro]'));

    if (!hero || !stage || !canvas || !copyCard) return;

    const reducedMotionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
    const chapterEase = 'power3.inOut';
    const finalSettleEase = 'power2.inOut';

    // Opening and reveal carry DOM narrative copy. During frame beats the card clears the view;
    // the visible destination copy is printed directly into each Three.js board texture.
    const messages = {
        enter: {
            label: 'Enter',
            kicker: 'For modern therapy practices',
            title: 'Run your practice. Keep care connected.',
            titleLines: ['Run your practice.', 'Keep care connected.'],
            support: 'TheraLink brings appointments, patient records, sessions, reports, and progress into one calm workspace for therapy practices.',
            body: 'Launching first with physiotherapy, with more therapy disciplines to follow.',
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
            support: 'TheraLink keeps appointments, patient records, sessions, reports, and progress connected in one workspace for therapy practices.',
            body: 'Launching first with physiotherapy, with more therapy disciplines to follow.',
            position: 'final',
            showPrimary: true,
            showSecondary: true
        }
    };

    const frameIndexByPhase = { frame1: 0, frame2: 1, frame3: 2 };

    function hasWebGL() {
        try {
            const testCanvas = document.createElement('canvas');
            if (!window.WebGLRenderingContext) return false;
            const context = testCanvas.getContext('webgl') || testCanvas.getContext('experimental-webgl');
            if (!context) return false;
            const loseContext = context.getExtension('WEBGL_lose_context');
            if (loseContext) loseContext.loseContext();
            return true;
        } catch (error) {
            return false;
        }
    }

    function currentBand(width) {
        if (width < 768) return 'mobile';
        if (width < 1120) return 'tablet';
        return 'desktop';
    }

    function resolveQualityTier(width) {
        const connection = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
        const saveData = !!(connection && connection.saveData);
        const deviceMemory = Number(navigator.deviceMemory || 0);
        const hardwareConcurrency = Number(navigator.hardwareConcurrency || 0);
        const band = currentBand(width);
        const constrainedPhone = band === 'mobile'
            && ((deviceMemory > 0 && deviceMemory <= 2) || (hardwareConcurrency > 0 && hardwareConcurrency <= 2));
        const constrainedTablet = band === 'tablet' && deviceMemory > 0 && deviceMemory <= 2;

        if (reducedMotionQuery.matches) return { tier: 'static', reason: 'reduced-motion', constrained: false };
        if (saveData) return { tier: 'static', reason: 'save-data', constrained: false };
        if (!hasWebGL()) return { tier: 'static', reason: 'webgl-unavailable', constrained: false };

        return {
            tier: band,
            reason: constrainedPhone || constrainedTablet ? 'constrained-device' : 'capable',
            constrained: constrainedPhone || constrainedTablet
        };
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
        heading.replaceChildren();
        if (message.titleLines) {
            message.titleLines.forEach(function (line) {
                const lineElement = document.createElement('span');
                lineElement.className = 'tl-copy-card__headline-line';
                lineElement.textContent = line;
                heading.appendChild(lineElement);
            });
        } else {
            heading.textContent = message.title;
        }
        support.textContent = message.support;
        body.textContent = message.body;
        setCardButtons(message);
    }

    function setStaticMode(reason) {
        document.body.classList.add('tl-static');
        hero.style.removeProperty('--tl-cinematic-track-height');
        hero.dataset.scene = 'static';
        hero.dataset.phase = 'enter';
        hero.dataset.qualityTier = 'static';
        hero.dataset.staticReason = reason || 'unavailable';
        hero.dataset.rendering = 'false';
        canvas.dataset.qualityTier = 'static';
        canvas.dataset.postProcessing = 'disabled';
        canvas.dataset.shadows = 'disabled';
        renderMessage('enter');
        if (progressFill) progressFill.style.transform = 'scaleX(0)';
        phaseButtons.forEach(function (button) {
            const active = button.getAttribute('data-phase-dot') === 'enter';
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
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

    function activePhase(config, progress) {
        for (let index = 0; index < config.phases.length; index += 1) {
            const phase = config.phases[index];
            if (progress >= phase.start && progress < phase.end) return phase.key;
        }
        return config.phases[config.phases.length - 1].key;
    }

    function init(initialProfile) {
        let config = window.TheraLinkWorkspace.createHomepageConfig(
            window.innerWidth,
            initialProfile.tier,
            window.innerHeight,
            initialProfile
        );
        let band = currentBand(window.innerWidth);
        let runtime = window.TheraLinkWorkspace.createSceneRuntime({
            THREE: THREE,
            hero: hero,
            stage: stage,
            canvas: canvas,
            config: config
        });
        hero.dataset.qualityTier = config.qualityTier;
        hero.dataset.qualityReason = initialProfile.reason;
        if (config.scrollTrackHeight) {
            hero.style.setProperty('--tl-cinematic-track-height', config.scrollTrackHeight);
        } else {
            hero.style.removeProperty('--tl-cinematic-track-height');
        }
        delete hero.dataset.staticReason;
        let timeline = null;
        let observer = null;
        let resizeTimer = null;
        let rafId = null;
        let running = false;
        let renderDirty = true;
        let renderUntil = 0;
        let heroVisible = true;
        let sceneReadyTimer = null;
        let sceneFailed = false;
        let visibilityHandler = null;
        let resizeHandler = null;
        let pageHideHandler = null;
        let skipHandler = null;
        let phaseNavHandler = null;
        let contextLostHandler = null;
        let currentMessageKey = 'enter';
        let currentPhaseKey = null;
        let currentHudPhaseKey = null;
        let lastViewportWidth = window.innerWidth;
        let lastViewportHeight = window.innerHeight;
        let landscapeOrientation = window.innerWidth > window.innerHeight;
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

        contextLostHandler = function (event) {
            // A lost WebGL context is a rendering failure, not a reason to leave an empty canvas.
            // Cancelling the browser's automatic restore lets the intentional semantic fallback
            // replace the destroyed runtime deterministically.
            event.preventDefault();
            failToStatic('webgl-context-lost');
        };
        canvas.addEventListener('webglcontextlost', contextLostHandler, false);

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
            if (progressFill) progressFill.style.transform = 'scaleX(' + progress + ')';
            hero.dataset.finalHold = phase === 'reveal' && progress >= 0.90 ? 'true' : 'false';
            const phaseChanged = currentPhaseKey !== phase;
            if (!phaseChanged && !immediate) return;

            currentPhaseKey = phase;
            hero.dataset.phase = phase;
            const activePanel = Object.prototype.hasOwnProperty.call(frameIndexByPhase, phase)
                ? frameIndexByPhase[phase]
                : -1;
            if (runtime.state.activePanel !== activePanel) {
                clearPortalHover();
                runtime.state.activePanel = activePanel;
            }

            let activeButton = null;
            phaseButtons.forEach(function (button) {
                const active = button.getAttribute('data-phase-dot') === phase;
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-pressed', active ? 'true' : 'false');
                if (active) activeButton = button;
            });
            currentHudPhaseKey = phase;

            if (phaseChanged && config.usesStickyTrack && phaseNav && activeButton) {
                const centeredLeft = activeButton.offsetLeft
                    - ((phaseNav.clientWidth - activeButton.offsetWidth) * 0.5);
                phaseNav.scrollTo({ left: Math.max(0, centeredLeft), behavior: 'auto' });
            }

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

        function resetRuntimeStateForTimeline() {
            const state = runtime.state;
            const startCamera = config.camera.start;
            state.cameraPos.x = startCamera.pos.x;
            state.cameraPos.y = startCamera.pos.y;
            state.cameraPos.z = startCamera.pos.z;
            state.cameraTarget.x = startCamera.target.x;
            state.cameraTarget.y = startCamera.target.y;
            state.cameraTarget.z = startCamera.target.z;
            state.roomIntro = 0;
            state.panel1 = 0;
            state.panel2 = 0;
            state.panel3 = 0;
            state.frameFocus1 = 0;
            state.frameFocus2 = 0;
            state.frameFocus3 = 0;
            state.activePanel = -1;
            state.monitorPower = 0;
            state.chairReveal = 0;
            state.patientAccent = 0;
            state.therapistAccent = 0;
            state.connectionProgress = 0;
            state.finalGlow = 0;
            state.finalHold = 0;
            state.temperature = 0.5;
            state.portalHover[0] = 0;
            state.portalHover[1] = 0;
            state.portalHover[2] = 0;
        }

        function buildTimeline() {
            resetRuntimeStateForTimeline();
            timeline = gsap.timeline({
                // Camera keyframes stay linear so the renderer's damping lerp is their sole ease.
                // Copy fades and temperature crossfades opt into power3.inOut independently.
                defaults: { ease: 'none' },
                scrollTrigger: {
                    trigger: hero,
                    start: 'top top',
                    end: function () {
                        if (config.usesStickyTrack) {
                            return '+=' + Math.max(stage.clientHeight, hero.offsetHeight - stage.clientHeight);
                        }
                        return config.scrollLength;
                    },
                    pin: !config.usesStickyTrack,
                    scrub: config.usesStickyTrack ? true : 0.68,
                    anticipatePin: config.usesStickyTrack ? 0 : 1,
                    invalidateOnRefresh: true,
                    onToggle: function (self) {
                        // A pinned element can briefly report as non-intersecting while its
                        // spacer is being transformed. ScrollTrigger is the authoritative
                        // visibility signal during the cinematic itself.
                        heroVisible = self.isActive;
                        hero.dataset.cinematicActive = self.isActive ? 'true' : 'false';
                        if (self.isActive && !document.hidden) requestRender(500);
                        else if (!self.isActive) stop();
                    },
                    onUpdate: function (self) {
                        setPhase(self.progress);
                        if (self.isActive && !document.hidden) requestRender(320);
                    }
                }
            });

            if (config.usesStickyTrack) {
                // Phone: five deterministic beats with real hold ranges. The physical
                // boards remain mounted until their own focus interval, then return exactly to
                // their stored base transforms before the next board pulls forward.
                timeline.to(runtime.state, { roomIntro: 1, duration: 0.09 }, 0);
                timeline.to(runtime.state, { panel1: 1, duration: 0.04 }, 0.07);
                timeline.to(runtime.state, { panel2: 1, duration: 0.04 }, 0.08);
                timeline.to(runtime.state, { panel3: 1, duration: 0.04 }, 0.09);
                timeline.to(runtime.state, { temperature: 0.30, duration: 0.08, ease: chapterEase }, 0.07);

                moveCameraTo('frame1', 0.09, 0.07, chapterEase);
                timeline.to(runtime.state, { frameFocus1: 1, duration: 0.03, ease: 'power2.inOut' }, 0.13);
                timeline.to(runtime.state, { frameFocus1: 0, duration: 0.04, ease: 'sine.inOut' }, 0.30);

                moveCameraTo('frame2', 0.31, 0.06, chapterEase);
                timeline.to(runtime.state, { frameFocus2: 1, duration: 0.04, ease: 'power2.inOut' }, 0.34);
                timeline.to(runtime.state, { frameFocus2: 0, duration: 0.04, ease: 'sine.inOut' }, 0.51);

                moveCameraTo('frame3', 0.52, 0.06, chapterEase);
                timeline.to(runtime.state, { frameFocus3: 1, duration: 0.04, ease: 'power2.inOut' }, 0.55);
                timeline.to(runtime.state, { frameFocus3: 0, duration: 0.05, ease: 'sine.inOut' }, 0.72);

                moveCameraTo('reveal', 0.73, 0.08, finalSettleEase);
                timeline.to(runtime.state, {
                    chairReveal: 1, patientAccent: 1, therapistAccent: 1, duration: 0.05
                }, 0.75);
                timeline.to(runtime.state, { connectionProgress: 1, duration: 0.025 }, 0.80);
                timeline.to(runtime.state, { monitorPower: 0.42, duration: 0.08 }, 0.78);
                timeline.to(runtime.state, { temperature: 0.84, duration: 0.10, ease: chapterEase }, 0.76);
                timeline.to(runtime.state, { finalGlow: 1, duration: 0.06 }, 0.84);
                timeline.to(runtime.state, { finalHold: 1, duration: 0.10 }, 0.90);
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
            moveCameraTo('reveal', 0.72, 0.08, finalSettleEase);
            timeline.to(runtime.state, {
                chairReveal: 1, patientAccent: 1, therapistAccent: 1, duration: 0.04
            }, 0.72);
            // Reveal begins at 0.80: the stable base path starts at 6% of that phase, reaches full
            // visibility at 13%, and remains visible throughout the settled final hold.
            timeline.to(runtime.state, { connectionProgress: 1, duration: 0.014 }, 0.812);
            timeline.to(runtime.state, { monitorPower: 0.45, duration: 0.08 }, 0.80);
            // Human-connection beat: warm, softer light for the reveal.
            timeline.to(runtime.state, { temperature: 0.85, duration: 0.10, ease: chapterEase }, 0.78);
            timeline.to(runtime.state, { finalGlow: 1, duration: 0.06 }, 0.87);
            timeline.to(runtime.state, { finalHold: 1, duration: 0.07 }, 0.93);
        }

        function frame(timestamp) {
            if (!running) return;
            rafId = null;
            renderDirty = false;

            try {
                runtime.update();
            } catch (error) {
                failToStatic('render-failure', error);
                return;
            }

            const pulseActive = config.animateCarePulse && runtime.state.connectionProgress > 0.55;
            const visualSettling = typeof runtime.visualsAreSettled === 'function'
                ? !runtime.visualsAreSettled()
                : (typeof runtime.cameraIsSettled === 'function' && !runtime.cameraIsSettled());
            const interfaceSettling = currentMessageKey !== currentPhaseKey
                || currentHudPhaseKey !== currentPhaseKey;
            const shouldContinue = heroVisible
                && !document.hidden
                && (renderDirty || timestamp < renderUntil || visualSettling || interfaceSettling || pulseActive);

            if (shouldContinue) {
                rafId = requestAnimationFrame(frame);
                return;
            }

            running = false;
            hero.dataset.rendering = 'false';
        }

        function start() {
            if (running || sceneFailed || !runtime) return;
            running = true;
            hero.dataset.rendering = 'true';
            rafId = requestAnimationFrame(frame);
        }

        function requestRender(settleMilliseconds) {
            if (sceneFailed || !runtime) return;
            renderDirty = true;
            renderUntil = Math.max(renderUntil, performance.now() + (settleMilliseconds || 0));
            if (heroVisible && !document.hidden) start();
        }

        function stop() {
            running = false;
            hero.dataset.rendering = 'false';
            if (rafId) {
                cancelAnimationFrame(rafId);
                rafId = null;
            }
        }

        function armSceneReadyTimeout() {
            window.clearTimeout(sceneReadyTimer);
            sceneReadyTimer = window.setTimeout(function () {
                if (hero.dataset.scene !== 'ready') {
                    failToStatic('initialization-timeout');
                }
            }, 5000);
        }

        function failToStatic(reason, error) {
            if (sceneFailed) return;
            sceneFailed = true;
            window.clearTimeout(sceneReadyTimer);
            stop();
            if (contextLostHandler) {
                canvas.removeEventListener('webglcontextlost', contextLostHandler, false);
                contextLostHandler = null;
            }
            disconnectPortalInteraction();
            if (timeline) {
                if (timeline.scrollTrigger) timeline.scrollTrigger.kill();
                timeline.kill();
                timeline = null;
            }
            if (runtime) {
                runtime.destroy();
                runtime = null;
            }
            if (observer) observer.disconnect();
            setStaticMode(reason);
            if (error && window.console && window.console.warn) {
                window.console.warn('[TheraLink] cinematic unavailable; retaining static fallback.', error);
            }
        }

        function connectObservers() {
            observer = new IntersectionObserver(function (entries) {
                const cinematicActive = !!(timeline
                    && timeline.scrollTrigger
                    && timeline.scrollTrigger.isActive);
                heroVisible = (!!entries[0] && entries[0].isIntersecting) || cinematicActive;
                if (heroVisible && !document.hidden) requestRender(420);
                else stop();
            }, { threshold: 0 });

            observer.observe(hero);

            visibilityHandler = function () {
                if (document.hidden) stop();
                else if (heroVisible) requestRender(420);
            };

            pageHideHandler = function () {
                stop();
            };

            document.addEventListener('visibilitychange', visibilityHandler);
            window.addEventListener('pagehide', pageHideHandler);
        }

        function destroySceneOnly() {
            stop();
            window.clearTimeout(sceneReadyTimer);
            if (timeline) {
                if (timeline.scrollTrigger) timeline.scrollTrigger.kill();
                timeline.kill();
                timeline = null;
            }
            if (runtime) runtime.destroy();
        }

        function applyConfigMetadata(qualityReason) {
            hero.dataset.qualityTier = config.qualityTier;
            hero.dataset.qualityReason = qualityReason || 'capable';
            if (config.scrollTrackHeight) {
                hero.style.setProperty('--tl-cinematic-track-height', config.scrollTrackHeight);
            } else {
                hero.style.removeProperty('--tl-cinematic-track-height');
            }
        }

        function timelineProgress() {
            if (timeline && timeline.scrollTrigger) return timeline.scrollTrigger.progress;
            return timeline ? timeline.progress() : 0;
        }

        function restoreTimelineProgress(progress) {
            const safeProgress = Math.min(1, Math.max(0, Number(progress) || 0));
            ScrollTrigger.refresh();
            if (timeline && timeline.scrollTrigger) {
                const trigger = timeline.scrollTrigger;
                const destination = trigger.start + ((trigger.end - trigger.start) * safeProgress);
                window.scrollTo({ top: destination, behavior: 'auto' });
                ScrollTrigger.update();
            }
            timeline.progress(safeProgress, false);
            if (typeof runtime.snapCamera === 'function') runtime.snapCamera();
            currentPhaseKey = null;
            setPhase(safeProgress, true);
        }

        function rebuildScene() {
            if (sceneFailed) return;
            const previousProgress = timelineProgress();
            const capability = resolveQualityTier(window.innerWidth);
            if (capability.tier === 'static') {
                failToStatic(capability.reason);
                return;
            }
            const nextConfig = window.TheraLinkWorkspace.createHomepageConfig(
                window.innerWidth,
                capability.tier,
                window.innerHeight,
                capability
            );
            const nextBand = currentBand(window.innerWidth);
            const nextLandscapeOrientation = window.innerWidth > window.innerHeight;
            const compositionChanged = nextBand !== band
                || nextLandscapeOrientation !== landscapeOrientation
                || Math.abs(window.innerWidth - lastViewportWidth) > 40;
            lastViewportWidth = window.innerWidth;
            lastViewportHeight = window.innerHeight;
            landscapeOrientation = nextLandscapeOrientation;

            if (nextBand !== band) {
                disconnectPortalInteraction();
                destroySceneOnly();
                hero.dataset.scene = 'loading';
                config = nextConfig;
                band = nextBand;
                runtime = window.TheraLinkWorkspace.createSceneRuntime({
                    THREE: THREE,
                    hero: hero,
                    stage: stage,
                    canvas: canvas,
                    config: config
                });
                applyConfigMetadata(capability.reason);
                buildTimeline();
                restoreTimelineProgress(previousProgress);
                applyPostProcessing();
                connectPortalInteraction();
                armSceneReadyTimeout();
                if (heroVisible && !document.hidden) requestRender(800);
                return;
            }

            config = nextConfig;
            applyConfigMetadata(capability.reason);
            runtime.resize(config);
            if (compositionChanged) {
                if (timeline) {
                    if (timeline.scrollTrigger) timeline.scrollTrigger.kill();
                    timeline.kill();
                    timeline = null;
                }
                buildTimeline();
                restoreTimelineProgress(previousProgress);
            } else {
                // Dynamic mobile browser bars change the usable stage height without changing the
                // narrative. Refresh its physical scroll range and restore the same beat/progress.
                restoreTimelineProgress(previousProgress);
            }
            requestRender(500);
        }

        resizeHandler = function () {
            window.clearTimeout(resizeTimer);
            resizeTimer = window.setTimeout(rebuildScene, 140);
        };

        function applyPostProcessing() {
            if (config.postProcessing && !window.TheraLinkPost
                && typeof window.TheraLinkLoadPostProcessing === 'function') {
                window.TheraLinkLoadPostProcessing();
            }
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
        armSceneReadyTimeout();
        requestRender(900);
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

            const phaseTarget = phase.key === 'reveal'
                ? phase.end - 0.01
                : Object.prototype.hasOwnProperty.call(frameIndexByPhase, phase.key)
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
            debug: function () {
                const renderer = runtime && typeof runtime.diagnostics === 'function'
                    ? runtime.diagnostics()
                    : null;

                return {
                    qualityTier: hero.dataset.qualityTier || null,
                    qualityReason: hero.dataset.qualityReason || null,
                    scene: hero.dataset.scene || null,
                    phase: hero.dataset.phase || null,
                    rendering: running,
                    heroVisible: heroVisible,
                    scrollProgress: timeline && timeline.scrollTrigger
                        ? timeline.scrollTrigger.progress
                        : 0,
                    scrollStart: timeline && timeline.scrollTrigger
                        ? timeline.scrollTrigger.start
                        : null,
                    scrollEnd: timeline && timeline.scrollTrigger
                        ? timeline.scrollTrigger.end
                        : null,
                    stickyTrack: config.usesStickyTrack,
                    phaseCount: config.phases.length,
                    phaseKeys: config.phases.map(function (phase) { return phase.key; }),
                    interfaceSettled: currentMessageKey === currentPhaseKey
                        && currentHudPhaseKey === currentPhaseKey,
                    canvasCount: hero.querySelectorAll('canvas#tl-canvas').length,
                    renderer: renderer
                };
            },
            destroy: function () {
                window.removeEventListener('resize', resizeHandler);
                window.removeEventListener('theralink:webgl-ready', applyPostProcessing);
                if (contextLostHandler) {
                    canvas.removeEventListener('webglcontextlost', contextLostHandler, false);
                    contextLostHandler = null;
                }
                window.clearTimeout(resizeTimer);
                window.clearTimeout(sceneReadyTimer);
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
                hero.dataset.rendering = 'false';
                if (progressFill) progressFill.style.transform = 'scaleX(0)';
            }
        };
    }

    let instance = null;
    let idleHandle = null;
    let paintRaf = null;
    let fallbackTimer = null;
    let cancelled = false;

    function boot() {
        if (cancelled) return;

        const capability = resolveQualityTier(window.innerWidth);
        if (!dependenciesReady) {
            setStaticMode('dependencies-unavailable');
            return;
        }
        if (capability.tier === 'static') {
            setStaticMode(capability.reason);
            return;
        }

        try {
            gsap.registerPlugin(ScrollTrigger);
            document.body.classList.remove('tl-static');
            instance = init(capability);
        } catch (error) {
            setStaticMode('renderer-creation-failure');
            if (window.console && window.console.warn) {
                window.console.warn('[TheraLink] cinematic initialization failed; retaining static fallback.', error);
            }
        }
    }

    function scheduleBoot() {
        paintRaf = window.requestAnimationFrame(function () {
            paintRaf = null;
            if (cancelled) return;

            if (typeof window.requestIdleCallback === 'function') {
                idleHandle = window.requestIdleCallback(boot, { timeout: 700 });
            } else {
                fallbackTimer = window.setTimeout(boot, 60);
            }
        });
    }

    function onReducedMotionChange(event) {
        if (!event.matches) return;
        if (instance && typeof instance.destroy === 'function') instance.destroy();
        instance = null;
        setStaticMode('reduced-motion');
    }

    if (typeof reducedMotionQuery.addEventListener === 'function') {
        reducedMotionQuery.addEventListener('change', onReducedMotionChange);
    } else {
        reducedMotionQuery.addListener(onReducedMotionChange);
    }

    window.__TheraLinkWorkspaceHomepage = {
        debug: function () {
            if (instance && typeof instance.debug === 'function') return instance.debug();
            return {
                qualityTier: hero.dataset.qualityTier || null,
                qualityReason: hero.dataset.qualityReason || null,
                scene: hero.dataset.scene || null,
                phase: hero.dataset.phase || null,
                rendering: false,
                heroVisible: true,
                canvasCount: hero.querySelectorAll('canvas#tl-canvas').length,
                renderer: null,
                staticReason: hero.dataset.staticReason || null
            };
        },
        destroy: function () {
            cancelled = true;
            if (paintRaf) window.cancelAnimationFrame(paintRaf);
            if (idleHandle !== null && typeof window.cancelIdleCallback === 'function') {
                window.cancelIdleCallback(idleHandle);
            }
            window.clearTimeout(fallbackTimer);
            if (instance && typeof instance.destroy === 'function') instance.destroy();
            instance = null;
            if (typeof reducedMotionQuery.removeEventListener === 'function') {
                reducedMotionQuery.removeEventListener('change', onReducedMotionChange);
            } else {
                reducedMotionQuery.removeListener(onReducedMotionChange);
            }
        }
    };

    scheduleBoot();
})();
