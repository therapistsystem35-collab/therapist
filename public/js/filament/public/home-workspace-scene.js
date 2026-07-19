(function () {
    'use strict';

    window.TheraLinkWorkspace = window.TheraLinkWorkspace || {};

    window.TheraLinkWorkspace.createSceneRuntime = function createSceneRuntime(options) {
        const THREE = options.THREE;
        const hero = options.hero;
        const stage = options.stage || hero;
        const canvas = options.canvas;
        let config = options.config;
        let colors = config.colors;

        const ownedGeometries = new Set();
        const ownedMaterials = new Set();
        const ownedTextures = new Set();
        let sceneReady = false;
        let destroyed = false;

        function ownGeometry(geometry) {
            ownedGeometries.add(geometry);
            return geometry;
        }

        function ownMaterial(material) {
            ownedMaterials.add(material);
            return material;
        }

        function ownTexture(texture) {
            ownedTextures.add(texture);
            return texture;
        }

        function rgba(hexValue, alpha) {
            const r = (hexValue >> 16) & 255;
            const g = (hexValue >> 8) & 255;
            const b = hexValue & 255;
            return 'rgba(' + r + ',' + g + ',' + b + ',' + alpha + ')';
        }

        function configureCanvasTexture(texture) {
            if ('colorSpace' in texture && THREE.SRGBColorSpace) {
                texture.colorSpace = THREE.SRGBColorSpace;
            } else if ('encoding' in texture && THREE.sRGBEncoding) {
                texture.encoding = THREE.sRGBEncoding;
            }
            const anisotropyCap = config.isMobile ? 2 : (config.isTablet ? 4 : 8);
            texture.anisotropy = Math.min(anisotropyCap, renderer.capabilities.getMaxAnisotropy());
            texture.needsUpdate = true;
            return texture;
        }

        const renderer = new THREE.WebGLRenderer({
            canvas: canvas,
            antialias: config.antialias,
            alpha: config.alpha,
            powerPreference: config.powerPreference
        });

        if ('outputColorSpace' in renderer) renderer.outputColorSpace = THREE.SRGBColorSpace;
        renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, config.pixelRatioCap));
        renderer.setSize(stage.clientWidth, stage.clientHeight, false);
        if (!config.alpha) renderer.setClearColor(colors.ivory, 1);
        renderer.toneMapping = THREE.ACESFilmicToneMapping;
        // Exposure pulled back so the ivory/greige shell reads as a warm tone instead of
        // clipping to cold flat white, and the navy darks keep their value (Phase 3 grade;
        // full key/fill/rim + AO + bloom is Phase 4).
        renderer.toneMappingExposure = config.isMobile ? 0.9 : 0.93;
        renderer.shadowMap.enabled = config.shadows;
        renderer.shadowMap.type = THREE.PCFSoftShadowMap;

        canvas.dataset.qualityTier = config.qualityTier;
        canvas.dataset.pixelRatioCap = String(config.pixelRatioCap);
        canvas.dataset.pixelRatio = String(renderer.getPixelRatio());
        canvas.dataset.shadows = renderer.shadowMap.enabled ? 'enabled' : 'disabled';
        canvas.dataset.postProcessing = 'disabled';

        const scene = new THREE.Scene();
        scene.fog = new THREE.Fog(colors.ivory, 12, 25);

        const camera = new THREE.PerspectiveCamera(
            config.cameraFov,
            stage.clientWidth / stage.clientHeight,
            0.1,
            42
        );

        const state = {
            cameraPos: {
                x: config.camera.start.pos.x,
                y: config.camera.start.pos.y,
                z: config.camera.start.pos.z
            },
            cameraTarget: {
                x: config.camera.start.target.x,
                y: config.camera.start.target.y,
                z: config.camera.start.target.z
            },
            roomIntro: 0,
            panel1: 0,
            panel2: 0,
            panel3: 0,
            frameFocus1: 0,
            frameFocus2: 0,
            frameFocus3: 0,
            activePanel: -1,
            monitorPower: 0,
            chairReveal: 0,
            patientAccent: 0,
            therapistAccent: 0,
            connectionProgress: 0,
            finalGlow: 0,
            // Timeline sentinel: it gives the final composition a real 0.93 → 1.0 hold without
            // changing any rendered property during that interval.
            finalHold: 0,
            // 0 = cool/crisp (workspace/system beats), 1 = warm/soft (human-connection beats).
            // Modulates the Phase 4 key/fill/rim rig only — it does not replace it.
            temperature: 0.5,
            portalHover: [0, 0, 0]
        };

        function standardMaterial(color, roughness, metalness) {
            return ownMaterial(new THREE.MeshStandardMaterial({
                color: color,
                roughness: roughness == null ? 0.9 : roughness,
                metalness: metalness == null ? 0.02 : metalness
            }));
        }

        function createGradientTexture(stops, width, height, vertical) {
            const textureCanvas = document.createElement('canvas');
            textureCanvas.width = width;
            textureCanvas.height = height;
            const context = textureCanvas.getContext('2d');
            const gradient = vertical
                ? context.createLinearGradient(0, 0, 0, height)
                : context.createLinearGradient(0, 0, width, 0);

            stops.forEach(function (stop) {
                gradient.addColorStop(stop.at, stop.color);
            });

            context.fillStyle = gradient;
            context.fillRect(0, 0, width, height);
            return ownTexture(configureCanvasTexture(new THREE.CanvasTexture(textureCanvas)));
        }

        function createGlowTexture(color) {
            const glowCanvas = document.createElement('canvas');
            glowCanvas.width = 128;
            glowCanvas.height = 128;
            const context = glowCanvas.getContext('2d');
            const gradient = context.createRadialGradient(64, 64, 0, 64, 64, 64);
            gradient.addColorStop(0, rgba(color, 0.95));
            gradient.addColorStop(0.38, rgba(color, 0.38));
            gradient.addColorStop(1, rgba(color, 0));
            context.fillStyle = gradient;
            context.fillRect(0, 0, 128, 128);
            return ownTexture(configureCanvasTexture(new THREE.CanvasTexture(glowCanvas)));
        }

        function createShadowTexture() {
            const shadowCanvas = document.createElement('canvas');
            shadowCanvas.width = 128;
            shadowCanvas.height = 128;
            const context = shadowCanvas.getContext('2d');
            const gradient = context.createRadialGradient(64, 64, 12, 64, 64, 64);
            gradient.addColorStop(0, rgba(colors.navyDeep, 0.42));
            gradient.addColorStop(0.5, rgba(colors.navyDeep, 0.22));
            gradient.addColorStop(1, rgba(colors.navyDeep, 0));
            context.fillStyle = gradient;
            context.fillRect(0, 0, 128, 128);
            return ownTexture(configureCanvasTexture(new THREE.CanvasTexture(shadowCanvas)));
        }

        function createFloorFalloffTexture() {
            const falloffCanvas = document.createElement('canvas');
            falloffCanvas.width = 512;
            falloffCanvas.height = 512;
            const context = falloffCanvas.getContext('2d');
            const gradient = context.createRadialGradient(256, 256, 0, 256, 256, 256);
            gradient.addColorStop(0, rgba(colors.neutral, 0));
            gradient.addColorStop(0.62, rgba(colors.neutral, 0));
            gradient.addColorStop(0.82, rgba(colors.neutral, 0.11));
            gradient.addColorStop(1, rgba(colors.neutral, 0.24));
            context.fillStyle = gradient;
            context.fillRect(0, 0, 512, 512);
            return ownTexture(configureCanvasTexture(new THREE.CanvasTexture(falloffCanvas)));
        }

        function wrapCanvasText(context, text, maxWidth) {
            const words = text.trim().split(/\s+/);
            const lines = [];
            let line = '';
            words.forEach(function (word) {
                const testLine = line ? line + ' ' + word : word;
                if (line && context.measureText(testLine).width > maxWidth) {
                    lines.push(line);
                    line = word;
                } else {
                    line = testLine;
                }
            });
            if (line) lines.push(line);
            return lines;
        }

        function drawPanelTexture(panelCanvas, spec) {
            const context = panelCanvas.getContext('2d');
            const width = panelCanvas.width;
            const height = panelCanvas.height;
            const contentX = 150;
            const contentWidth = width - contentX - 96;
            const paper = context.createLinearGradient(0, 0, width, height);
            paper.addColorStop(0, '#fffefa');
            paper.addColorStop(1, '#f8fbfa');
            context.fillStyle = paper;
            context.fillRect(0, 0, width, height);

            context.fillStyle = rgba(spec.accent, 0.96);
            context.fillRect(48, 58, 40, height - 116);

            context.fillStyle = rgba(spec.accent, 0.96);
            context.font = '700 50px Inter, Arial, sans-serif';
            context.textBaseline = 'alphabetic';
            context.letterSpacing = '6px';
            context.fillText(spec.category.toUpperCase(), contentX, 244);

            context.fillStyle = rgba(colors.navyDeep, 0.95);
            context.font = '700 132px Inter, Arial, sans-serif';
            context.letterSpacing = '-3px';
            const headingLines = wrapCanvasText(context, spec.title, contentWidth);
            let cursorY = 438;
            headingLines.forEach(function (line) {
                context.fillText(line, contentX, cursorY);
                cursorY += 144;
            });

            cursorY += 68;
            context.fillStyle = rgba(colors.navy, 0.16);
            context.fillRect(contentX, cursorY, contentWidth, 3);
            cursorY += 100;

            context.fillStyle = rgba(colors.navyDeep, 0.94);
            context.font = '500 80px Inter, Arial, sans-serif';
            context.letterSpacing = '0px';
            wrapCanvasText(context, spec.body, contentWidth).slice(0, 4).forEach(function (line) {
                context.fillText(line, contentX, cursorY);
                cursorY += 104;
            });

            const actionY = height - 196;
            context.fillStyle = rgba(spec.accent, 0.98);
            context.font = '700 64px Inter, Arial, sans-serif';
            context.fillText(spec.action, contentX, actionY);
            const actionWidth = context.measureText(spec.action).width;
            context.lineWidth = 9;
            context.lineCap = 'round';
            context.lineJoin = 'round';
            context.strokeStyle = rgba(spec.accent, 0.98);
            context.beginPath();
            context.moveTo(contentX + actionWidth + 44, actionY - 18);
            context.lineTo(contentX + actionWidth + 116, actionY - 18);
            context.lineTo(contentX + actionWidth + 86, actionY - 48);
            context.moveTo(contentX + actionWidth + 116, actionY - 18);
            context.lineTo(contentX + actionWidth + 86, actionY + 12);
            context.stroke();
        }

        function createPanelTexture(spec) {
            const panelCanvas = document.createElement('canvas');
            panelCanvas.width = 1280;
            panelCanvas.height = 2012;
            drawPanelTexture(panelCanvas, spec);
            return {
                canvas: panelCanvas,
                texture: ownTexture(configureCanvasTexture(new THREE.CanvasTexture(panelCanvas)))
            };
        }

        function createCertificateTexture() {
            const certificateCanvas = document.createElement('canvas');
            certificateCanvas.width = 256;
            certificateCanvas.height = 320;
            const context = certificateCanvas.getContext('2d');

            context.fillStyle = rgba(colors.surface, 0.98);
            context.fillRect(0, 0, 256, 320);
            context.fillStyle = rgba(colors.blue, 0.92);
            context.fillRect(18, 18, 220, 18);
            context.fillStyle = rgba(colors.navy, 0.18);
            context.fillRect(32, 74, 144, 14);
            context.fillRect(32, 106, 190, 10);
            context.fillRect(32, 132, 176, 10);
            context.fillStyle = rgba(colors.green, 0.72);
            context.beginPath();
            context.arc(196, 232, 34, 0, Math.PI * 2);
            context.fill();
            return ownTexture(configureCanvasTexture(new THREE.CanvasTexture(certificateCanvas)));
        }

        function drawMonitorTexture(context, width, height, power) {
            const gradient = context.createLinearGradient(0, 0, 0, height);
            gradient.addColorStop(0, rgba(colors.surface, 0.98));
            gradient.addColorStop(1, rgba(colors.paleBlue, 0.96));
            context.fillStyle = gradient;
            context.fillRect(0, 0, width, height);

            context.fillStyle = rgba(colors.blue, 0.96);
            context.fillRect(0, 0, width, 72);
            context.fillStyle = rgba(colors.surface, 0.96);
            context.font = '700 34px Inter';
            context.fillText('TheraLink workspace', 34, 46);

            context.fillStyle = rgba(colors.surface, 0.92);
            context.fillRect(34, 102, 270, 150);
            context.fillRect(326, 102, 408, 150);
            context.fillRect(34, 274, 240, 160);
            context.fillRect(296, 274, 208, 160);
            context.fillRect(526, 274, 208, 160);

            context.fillStyle = rgba(colors.navy, 0.88);
            context.font = '700 24px Inter';
            context.fillText('Today\'s sessions', 56, 138);
            context.fillText('Progress overview', 348, 138);
            context.fillText('Patient records', 56, 312);
            context.fillText('Appointments', 316, 312);
            context.fillText('Access', 546, 312);

            context.fillStyle = rgba(colors.navy, 0.56);
            context.font = '500 16px Inter';
            context.fillText('09:00 Intake review', 56, 200);
            context.fillText('11:30 Follow-up call', 56, 226);
            context.fillText('3 active care journeys', 348, 200);
            context.fillText('2 milestones updated', 348, 226);
            context.fillText('2 reports ready', 56, 392);
            context.fillText('Schedule overview', 316, 390);
            context.fillText('Limited patient access', 546, 390);

            context.fillStyle = rgba(colors.blue, 0.92);
            context.fillRect(56, 156, 176, 12);
            context.fillRect(348, 156, 216, 12);
            context.fillRect(56, 340, 120, 10);
            context.fillRect(338, 340, 112, 38);

            context.fillStyle = rgba(colors.green, 0.92);
            context.fillRect(56, 174, 136, 12);
            context.fillRect(348, 174, 162, 12);
            context.fillRect(546, 340, 146, 38);

            context.fillStyle = rgba(colors.navy, 0.16);
            context.fillRect(348, 202, 256, 10);
            context.fillRect(348, 228, 224, 10);
            context.fillRect(56, 360, 158, 8);
            context.fillRect(56, 376, 136, 8);
            context.fillRect(546, 406, 124, 8);

            context.fillStyle = rgba(colors.green, power * 0.16);
            context.fillRect(0, 0, width, height);
        }

        const shadowTexture = createShadowTexture();

        // The care-path ramp: primary blue at the patient chair, deepening through the
        // workspace, resolving to success green at the therapist chair.
        const carePathStops = [
            { at: 0, color: colors.blue },
            { at: 0.34, color: colors.blueDeep },
            { at: 0.58, color: colors.blueDeeper },
            { at: 0.82, color: colors.green },
            { at: 1, color: colors.green }
        ];

        const carePathBlendEnd = new THREE.Color();
        function carePathColor(t, target) {
            const output = target || new THREE.Color();
            const clamped = Math.max(0, Math.min(1, t));
            for (let index = 1; index < carePathStops.length; index += 1) {
                const previous = carePathStops[index - 1];
                const current = carePathStops[index];
                if (clamped <= current.at) {
                    const span = current.at - previous.at;
                    const local = span <= 0 ? 0 : (clamped - previous.at) / span;
                    return output.set(previous.color).lerp(carePathBlendEnd.set(current.color), local);
                }
            }
            return output.set(colors.green);
        }

        const ribbonTexture = createGradientTexture(carePathStops.map(function (stop) {
            return { at: stop.at, color: rgba(stop.color, 0.92) };
        }), 512, 32, false);
        const windowTexture = createGradientTexture([
            { at: 0, color: 'rgba(255,255,255,0.98)' },
            { at: 0.35, color: rgba(colors.paleBlue, 0.88) },
            { at: 1, color: 'rgba(255,255,255,0)' }
        ], 256, 512, true);

        const geometries = {
            box: ownGeometry(new THREE.BoxGeometry(1, 1, 1)),
            sphere: ownGeometry(new THREE.SphereGeometry(
                0.5,
                config.geometryDetail.sphereWidth,
                config.geometryDetail.sphereHeight
            )),
            cylinder: ownGeometry(new THREE.CylinderGeometry(0.5, 0.5, 1, config.geometryDetail.cylinder)),
            plane: ownGeometry(new THREE.PlaneGeometry(1, 1)),
            ring: ownGeometry(new THREE.TorusGeometry(
                1,
                0.036,
                config.geometryDetail.ringTube,
                config.geometryDetail.ring
            ))
        };

        // Matte-dominant across the board: the only specular surfaces in the room are
        // the monitor glass and the care-path.
        const materials = {
            wall: standardMaterial(colors.wall, 0.96, 0.02),
            wallShade: standardMaterial(colors.wallShade, 0.95, 0.02),
            floor: standardMaterial(colors.floor, 0.94, 0.03),
            rug: ownMaterial(new THREE.MeshStandardMaterial({
                color: colors.neutral,
                roughness: 1,
                metalness: 0,
                transparent: true,
                opacity: 0.20
            })),
            floorFalloff: ownMaterial(new THREE.MeshBasicMaterial({
                map: createFloorFalloffTexture(),
                transparent: true,
                depthWrite: false
            })),
            wallVeil: ownMaterial(new THREE.MeshStandardMaterial({
                color: colors.neutral,
                roughness: 0.98,
                metalness: 0,
                transparent: true,
                opacity: 0.16,
                depthWrite: false
            })),
            oak: standardMaterial(colors.oak, 0.86, 0.02),
            walnut: standardMaterial(colors.walnut, 0.84, 0.02),
            metal: standardMaterial(colors.metal, 0.82, 0.08),
            patientFabric: standardMaterial(colors.patientFabric, 0.94, 0.02),
            therapistFabric: standardMaterial(colors.therapistFabric, 0.92, 0.02),
            therapistDark: standardMaterial(colors.therapistDark, 0.9, 0.02),
            therapistCoat: standardMaterial(colors.therapistCoat, 0.96, 0),
            therapistCoatShadow: standardMaterial(colors.therapistCoatShadow, 0.96, 0),
            therapistScrub: standardMaterial(colors.therapistScrub, 0.95, 0),
            // Seated-figure tones — matte clothing + muted low-chroma skin, no emissive.
            avatarPatient: standardMaterial(colors.avatarPatient, 0.95, 0.02),
            avatarTherapist: standardMaterial(colors.avatarTherapist, 0.94, 0.02),
            avatarSkin: standardMaterial(colors.avatarSkin, 0.86, 0.02),
            avatarSkinDeep: standardMaterial(colors.avatarSkinDeep, 0.86, 0.02),
            avatarHair: standardMaterial(colors.navyDeep, 0.96, 0.01),
            chairFrame: standardMaterial(colors.navy, 0.84, 0.02),
            patientChair: standardMaterial(colors.neutral, 0.94, 0.01),
            therapistChair: standardMaterial(colors.ivory, 0.96, 0.01),
            patientTrim: ownMaterial(new THREE.MeshStandardMaterial({
                color: colors.blue,
                roughness: 0.92,
                metalness: 0,
                transparent: true,
                opacity: 0.36,
                depthWrite: false
            })),
            therapistTrim: ownMaterial(new THREE.MeshStandardMaterial({
                color: colors.green,
                roughness: 0.92,
                metalness: 0,
                transparent: true,
                opacity: 0.36,
                depthWrite: false
            })),
            plinthFrame: standardMaterial(colors.navy, 0.72, 0.02),
            plinthPadding: standardMaterial(colors.ivory, 0.98, 0.01),
            navy: standardMaterial(colors.navy, 0.88, 0.03),
            navyDeep: standardMaterial(colors.navyDeep, 0.86, 0.03),
            slate: standardMaterial(colors.slate, 0.88, 0.02),
            glass: ownMaterial(new THREE.MeshPhysicalMaterial({
                color: colors.glass,
                roughness: 0.12,
                metalness: 0,
                transparent: true,
                opacity: 0.46,
                transmission: 0,
                depthWrite: false
            })),
            shadow: ownMaterial(new THREE.MeshBasicMaterial({
                map: shadowTexture,
                transparent: true,
                opacity: 0.3,
                depthWrite: false
            })),
            warmGlow: ownMaterial(new THREE.MeshBasicMaterial({
                map: createGlowTexture(colors.lamp),
                transparent: true,
                opacity: 0.24,
                depthWrite: false
            })),
            windowGlow: ownMaterial(new THREE.MeshBasicMaterial({
                map: windowTexture,
                transparent: true,
                opacity: 0.46,
                depthWrite: false
            })),
            ribbon: ownMaterial(new THREE.MeshBasicMaterial({
                map: ribbonTexture,
                transparent: true,
                opacity: 0,
                depthWrite: false,
                // Depth-tested: the raised route keeps the care-path readable as the single jewel
                // while still being occluded correctly by any furniture genuinely in front of it,
                // so it no longer floats over the plinth/desk/chairs.
                polygonOffset: true,
                polygonOffsetFactor: -1,
                polygonOffsetUnits: -1
            }))
        };

        function addGroup(parent, position, rotation) {
            const group = new THREE.Group();
            group.position.set(position && position.x || 0, position && position.y || 0, position && position.z || 0);
            if (rotation) group.rotation.set(rotation.x || 0, rotation.y || 0, rotation.z || 0);
            parent.add(group);
            return group;
        }

        function addMesh(parent, geometry, material, position, scale, rotation) {
            const mesh = new THREE.Mesh(geometry, material);
            mesh.position.set(position && position.x || 0, position && position.y || 0, position && position.z || 0);
            if (scale) mesh.scale.set(scale.x || 1, scale.y || 1, scale.z || 1);
            if (rotation) mesh.rotation.set(rotation.x || 0, rotation.y || 0, rotation.z || 0);
            mesh.castShadow = renderer.shadowMap.enabled && material.type !== 'MeshBasicMaterial' && !material.transparent;
            mesh.receiveShadow = true;
            parent.add(mesh);
            return mesh;
        }

        function addShadow(parent, position, scale, opacity) {
            const shadowMaterial = ownMaterial(materials.shadow.clone());
            shadowMaterial.opacity = opacity == null ? 0.24 : opacity;
            const shadow = addMesh(
                parent,
                geometries.plane,
                shadowMaterial,
                position,
                scale,
                { x: -Math.PI / 2, y: 0, z: 0 }
            );
            shadow.renderOrder = 2;
            return shadow;
        }

        const root = addGroup(scene, { x: config.layout.rootX, y: 0, z: 0 });

        function buildArchitecture(parent) {
            addMesh(parent, geometries.box, materials.floor, { x: 1.6, y: -0.06, z: 0 }, { x: config.layout.roomWidth + 1.2, y: 0.12, z: config.layout.roomDepth + 1.2 });
            addMesh(parent, geometries.box, materials.rug, { x: 1.68, y: 0.012, z: -0.12 }, { x: 4.55, y: 0.024, z: 3.3 });
            const floorFalloff = addMesh(
                parent,
                geometries.plane,
                materials.floorFalloff,
                { x: 1.6, y: 0.006, z: 0 },
                { x: config.layout.roomWidth + 1.2, y: config.layout.roomDepth + 1.2, z: 1 },
                { x: -Math.PI / 2, y: 0, z: 0 }
            );
            floorFalloff.renderOrder = 1;
            addMesh(parent, geometries.box, materials.wall, { x: 1.62, y: 2.46, z: -3.42 }, { x: config.layout.roomWidth, y: config.layout.roomHeight, z: 0.16 });
            addMesh(parent, geometries.box, materials.wallShade, { x: 5.65, y: 2.42, z: -0.1 }, { x: 0.16, y: config.layout.roomHeight, z: config.layout.roomDepth });
            addMesh(
                parent,
                geometries.plane,
                materials.wallVeil,
                { x: 5.56, y: 2.42, z: -0.1 },
                { x: config.layout.roomDepth, y: config.layout.roomHeight, z: 1 },
                { x: 0, y: -Math.PI / 2, z: 0 }
            );
            addMesh(parent, geometries.box, materials.wallShade, { x: -2.74, y: 2.4, z: 0.24 }, { x: 0.16, y: 4.7, z: 2.5 });
            addMesh(parent, geometries.box, materials.wallShade, { x: -1.88, y: 4.6, z: 0.26 }, { x: 1.9, y: 0.16, z: 2.5 });

            addMesh(parent, geometries.box, materials.navy, { x: -3.56, y: 2.2, z: 1.86 }, { x: 0.18, y: 4.42, z: 0.24 });
            addMesh(parent, geometries.box, materials.navy, { x: -2.86, y: 4.36, z: 1.86 }, { x: 1.6, y: 0.18, z: 0.24 });

            const windowGlow = addMesh(
                parent,
                geometries.plane,
                materials.windowGlow,
                { x: -2.7, y: 2.36, z: -0.44 },
                { x: 2.18, y: 2.98, z: 1 },
                { x: 0, y: Math.PI / 2, z: 0 }
            );
            windowGlow.renderOrder = 1;

            // Wall art and certificate are matte painted surfaces — they take room light
            // like everything else rather than self-lighting.
            addMesh(parent, geometries.box, materials.navyDeep, { x: 4.72, y: 2.4, z: -3.36 }, { x: 1.13, y: 1.44, z: 0.03 });
            // Three opaque, low-poly painted bands replace the artifact-prone CanvasTexture.
            // They read as a restrained blue-to-green connection study on every renderer.
            [
                { x: 4.38, color: 0x2F86B4 },
                { x: 4.72, color: 0x4C9EA7 },
                { x: 5.06, color: 0x63AE99 }
            ].forEach(function (band) {
                addMesh(
                    parent,
                    geometries.box,
                    standardMaterial(band.color, 0.94, 0),
                    { x: band.x, y: 2.4, z: -3.335 },
                    { x: 0.33, y: 1.34, z: 0.018 }
                );
            });

            addMesh(parent, geometries.box, materials.navyDeep, { x: 0.02, y: 2.62, z: -3.32 }, { x: 0.84, y: 1.02, z: 0.03 });
            addMesh(
                parent,
                geometries.plane,
                ownMaterial(new THREE.MeshStandardMaterial({
                    map: createCertificateTexture(),
                    roughness: 0.9,
                    metalness: 0.02
                })),
                { x: 0.02, y: 2.62, z: -3.3 },
                { x: 0.76, y: 0.94, z: 1 }
            );

            const shelf = addGroup(parent, { x: 4.02, y: 3.18, z: -3.2 });
            addMesh(shelf, geometries.box, materials.walnut, { x: 0, y: 0, z: 0 }, { x: 1.68, y: 0.06, z: 0.18 });
            addMesh(shelf, geometries.box, materials.navy, { x: -0.6, y: 0.12, z: 0.04 }, { x: 0.1, y: 0.18, z: 0.1 });
            for (let index = 0; index < config.decorationBookCount; index += 1) {
                const bookMaterial = ownMaterial(new THREE.MeshStandardMaterial({
                    color: [colors.blue, colors.green, colors.navy, colors.softGray, colors.navyDeep][index],
                    roughness: 0.9,
                    metalness: 0.02
                }));
                addMesh(shelf, geometries.box, bookMaterial, { x: -0.44 + index * 0.22, y: 0.18, z: 0 }, { x: 0.12, y: 0.34, z: 0.18 });
            }

            // Ceiling coves read as quiet architectural trim — no emissive, no accent duty.
            addMesh(parent, geometries.box, standardMaterial(colors.paleBlue, 0.92, 0.02), { x: 4.24, y: 4.72, z: -0.84 }, { x: 3.5, y: 0.08, z: 0.2 });
            addMesh(parent, geometries.box, standardMaterial(colors.paleGreen, 0.92, 0.02), { x: 2.1, y: 4.72, z: -3.02 }, { x: 4.8, y: 0.08, z: 0.2 });

            // Hero v2 room detail: matte skirting along the back and right walls grounds the shell
            // and gives the key light a low horizontal edge to catch. On-token greige, no glow.
            const skirtingMaterial = standardMaterial(colors.skirting, 0.95, 0.02);
            addMesh(parent, geometries.box, skirtingMaterial, { x: 1.62, y: 0.13, z: -3.33 }, { x: config.layout.roomWidth, y: 0.26, z: 0.07 });
            addMesh(parent, geometries.box, skirtingMaterial, { x: 5.55, y: 0.13, z: -0.1 }, { x: 0.07, y: 0.26, z: config.layout.roomDepth });

            return {
                windowGlow: windowGlow
            };
        }

        const architecture = buildArchitecture(root);

        // Atmospheric haze: faint ivory veils in the deep field so distant geometry reads lighter
        // and softer (aerial perspective). Depth-tested, so nearer objects stay crisp — depth here
        // comes from the real camera move, these only tint the far plane, they are not parallax fakes.
        const hazeTexture = createGlowTexture(colors.ivory);
        function addHazePlane(position, scale, opacity) {
            const haze = addMesh(root, geometries.plane, ownMaterial(new THREE.MeshBasicMaterial({
                map: hazeTexture,
                color: colors.ivory,
                transparent: true,
                opacity: opacity,
                depthWrite: false,
                fog: false
            })), position, { x: scale, y: scale * 0.72, z: 1 });
            haze.renderOrder = -2;
            return haze;
        }
        addHazePlane({ x: 2.1, y: 2.7, z: -3.44 }, 9.2, 0.055);
        if (config.hazePlaneCount > 1) {
            addHazePlane({ x: 4.6, y: 2.4, z: -1.4 }, 6.0, 0.015);
        }

        const ambientLight = new THREE.HemisphereLight(0xffffff, colors.wallShade, 0.56);
        scene.add(ambientLight);

        // Three-point rig. These hex values are light *temperatures* (warm key / cool fill /
        // cool rim), not palette surface tokens — the master brief calls for a warm key and a
        // slightly cool fill, which a flat neutral palette can't express.
        const KEY_WARM = 0xFFEEDA;
        const FILL_COOL = 0xDBE7F4;
        const RIM_COOL = 0xCBDDEC;

        // Key: clear direction from the upper-left window side, warm, carries the modelling + shadow.
        const sunLight = new THREE.DirectionalLight(KEY_WARM, 0.98);
        sunLight.position.set(-4.2, 6.4, 4.2);
        sunLight.target.position.set(config.layout.rootX + 1.6, 1.5, -0.24);
        sunLight.castShadow = renderer.shadowMap.enabled;
        if (renderer.shadowMap.enabled) {
            sunLight.shadow.mapSize.width = config.shadowMapSize;
            sunLight.shadow.mapSize.height = config.shadowMapSize;
            sunLight.shadow.camera.near = 0.5;
            sunLight.shadow.camera.far = 18;
            sunLight.shadow.camera.left = -6.5;
            sunLight.shadow.camera.right = 6.5;
            sunLight.shadow.camera.top = 6.5;
            sunLight.shadow.camera.bottom = -6.5;
            sunLight.shadow.bias = -0.00025;
        }
        scene.add(sunLight);
        scene.add(sunLight.target);

        // Fill: gentle, cool, from the opposite (right) side — lifts the shadow side without
        // flattening. No shadow, low intensity so the key stays dominant.
        const fillLight = new THREE.DirectionalLight(FILL_COOL, 0.32);
        fillLight.position.set(5.6, 3.6, 3.4);
        fillLight.target.position.set(config.layout.rootX + 1.4, 1.3, -0.4);
        scene.add(fillLight);
        scene.add(fillLight.target);

        // Rim: cool edge light raking from behind the plinth toward camera so the hero object's
        // silhouette separates from the wall. Aimed at the plinth, low intensity, no shadow.
        const rimLight = new THREE.DirectionalLight(RIM_COOL, 0.66);
        rimLight.position.set(-0.4, 3.0, -5.2);
        rimLight.target.position.set(config.layout.rootX + 0.55, 0.7, -1.55);
        scene.add(rimLight);
        scene.add(rimLight.target);

        // Per-chapter temperature endpoints for the key/fill (modulated in updateEnvironment via
        // state.temperature). Crisp cool-neutral key on the workspace/system beats; warm key on
        // the human-connection beats. Intensities are left alone so exposure never blows the shell.
        const keyWarmColor = new THREE.Color(KEY_WARM);
        const keyCoolColor = new THREE.Color(0xEFF3F6);
        const fillCoolColor = new THREE.Color(FILL_COOL);
        const fillWarmColor = new THREE.Color(0xEDE4D5);

        const deskGroup = addGroup(root, { x: 2.4, y: 0, z: -0.18 });
        addMesh(deskGroup, geometries.box, materials.oak, { x: 0, y: 0.78, z: 0 }, { x: 2.38, y: 0.14, z: 1.1 });
        addMesh(deskGroup, geometries.box, materials.walnut, { x: -1.0, y: 0.38, z: 0.02 }, { x: 0.12, y: 0.72, z: 0.12 });
        addMesh(deskGroup, geometries.box, materials.walnut, { x: 1.0, y: 0.38, z: 0.02 }, { x: 0.12, y: 0.72, z: 0.12 });
        addMesh(deskGroup, geometries.box, materials.walnut, { x: 0, y: 0.42, z: -0.46 }, { x: 1.92, y: 0.54, z: 0.1 });
        addShadow(root, { x: 2.4, y: 0.028, z: -0.08 }, { x: 3.08, y: 1.8, z: 1 }, 0.36);

        const monitorCanvas = document.createElement('canvas');
        monitorCanvas.width = 768;
        monitorCanvas.height = 480;
        const monitorContext = monitorCanvas.getContext('2d');
        const screenTexture = ownTexture(configureCanvasTexture(new THREE.CanvasTexture(monitorCanvas)));
        drawMonitorTexture(monitorContext, monitorCanvas.width, monitorCanvas.height, 0);
        screenTexture.needsUpdate = true;
        // Monitor glass: the one permitted specular surface besides the care-path.
        // Emission is neutral near-white (paleBlue), never a saturated colored glow —
        // the care-path stays the single saturated jewel in the room.
        const screenMaterial = ownMaterial(new THREE.MeshStandardMaterial({
            color: colors.surface,
            map: screenTexture,
            emissive: colors.paleBlue,
            emissiveMap: screenTexture,
            emissiveIntensity: 0,
            roughness: 0.28,
            metalness: 0
        }));
        let lastMonitorPower = -1;

        function updateMonitorTexture(power) {
            if (Math.abs(power - lastMonitorPower) < 0.02 && sceneReady) return;
            drawMonitorTexture(monitorContext, monitorCanvas.width, monitorCanvas.height, power);
            screenTexture.needsUpdate = true;
            lastMonitorPower = power;
        }

        const monitorGroup = addGroup(deskGroup, { x: 0.28, y: 0.86, z: -0.18 }, { x: 0, y: -0.08, z: 0 });
        addMesh(monitorGroup, geometries.box, materials.navyDeep, { x: 0, y: 0.44, z: 0 }, { x: 1.18, y: 0.74, z: 0.08 });
        addMesh(monitorGroup, geometries.box, screenMaterial, { x: 0, y: 0.44, z: 0.05 }, { x: 1.04, y: 0.6, z: 0.01 });
        addMesh(monitorGroup, geometries.cylinder, materials.metal, { x: 0, y: 0.1, z: 0.02 }, { x: 0.06, y: 0.28, z: 0.06 });
        addMesh(monitorGroup, geometries.box, materials.metal, { x: 0, y: -0.1, z: 0.04 }, { x: 0.34, y: 0.03, z: 0.18 });

        addMesh(deskGroup, geometries.box, standardMaterial(colors.surface, 0.86, 0.02), { x: -0.08, y: 0.84, z: 0.24 }, { x: 0.54, y: 0.04, z: 0.2 }, { x: 0.12, y: -0.04, z: 0 });
        addMesh(deskGroup, geometries.box, standardMaterial(colors.surface, 0.86, 0.02), { x: 0.38, y: 0.84, z: 0.26 }, { x: 0.08, y: 0.03, z: 0.12 }, { x: 0.1, y: 0.06, z: 0 });
        addMesh(deskGroup, geometries.box, materials.navy, { x: -0.68, y: 0.82, z: 0.08 }, { x: 0.34, y: 0.02, z: 0.24 }, { x: -0.06, y: -0.18, z: 0.02 });
        const notebook = addMesh(deskGroup, geometries.box, standardMaterial(colors.surface, 0.74, 0.02), { x: -0.64, y: 0.82, z: -0.2 }, { x: 0.42, y: 0.03, z: 0.28 }, { x: 0, y: -0.22, z: 0 });
        addMesh(deskGroup, geometries.box, standardMaterial(colors.oak, 0.86, 0.02), { x: 0.82, y: 0.82, z: 0.14 }, { x: 0.2, y: 0.03, z: 0.28 }, { x: 0, y: 0.3, z: 0 });
        addMesh(deskGroup, geometries.box, standardMaterial(colors.metal, 0.8, 0.08), { x: 0.82, y: 0.84, z: 0.22 }, { x: 0.06, y: 0.02, z: 0.08 }, { x: 0, y: 0.3, z: 0 });
        const penHolder = addGroup(deskGroup, { x: 1.0, y: 0.78, z: -0.22 });
        addMesh(penHolder, geometries.cylinder, materials.metal, { x: 0, y: 0.08, z: 0 }, { x: 0.1, y: 0.16, z: 0.1 });
        addMesh(penHolder, geometries.box, standardMaterial(colors.blue, 0.72, 0.02), { x: -0.02, y: 0.22, z: 0 }, { x: 0.02, y: 0.14, z: 0.02 });
        addMesh(penHolder, geometries.box, standardMaterial(colors.green, 0.72, 0.02), { x: 0.02, y: 0.24, z: 0 }, { x: 0.02, y: 0.16, z: 0.02 });

        addMesh(deskGroup, geometries.box, standardMaterial(colors.softGray, 0.92, 0.02), { x: -1.02, y: 0.84, z: 0.02 }, { x: 0.26, y: 0.08, z: 0.14 });
        addMesh(deskGroup, geometries.box, standardMaterial(colors.surface, 0.92, 0.02), { x: -1.02, y: 0.9, z: 0.02 }, { x: 0.08, y: 0.03, z: 0.04 });

        const waterGlass = addMesh(deskGroup, geometries.cylinder, materials.glass, { x: 0.62, y: 0.88, z: -0.18 }, { x: 0.06, y: 0.14, z: 0.06 });
        waterGlass.material = ownMaterial(waterGlass.material.clone());
        waterGlass.material.opacity = 0.32;

        const headphones = addGroup(deskGroup, { x: -0.4, y: 0.82, z: -0.42 }, { x: 0, y: 0.2, z: 0 });
        addMesh(headphones, geometries.ring, materials.navyDeep, { x: 0, y: 0.06, z: 0 }, { x: 0.12, y: 0.12, z: 0.12 }, { x: Math.PI / 2, y: 0, z: 0 });
        addMesh(headphones, geometries.box, materials.navyDeep, { x: -0.08, y: 0.02, z: 0 }, { x: 0.04, y: 0.08, z: 0.04 });
        addMesh(headphones, geometries.box, materials.navyDeep, { x: 0.08, y: 0.02, z: 0 }, { x: 0.04, y: 0.08, z: 0.04 });

        addMesh(deskGroup, geometries.box, materials.navy, { x: 1.02, y: 0.84, z: -0.44 }, { x: 0.2, y: 0.1, z: 0.18 });
        addMesh(deskGroup, geometries.box, standardMaterial(colors.green, 0.7, 0.02), { x: 1.02, y: 0.88, z: -0.34 }, { x: 0.05, y: 0.02, z: 0.02 });

        const deskReflection = addMesh(
            deskGroup,
            geometries.plane,
            ownMaterial(new THREE.MeshBasicMaterial({
                map: createGradientTexture([
                    { at: 0, color: 'rgba(255,255,255,0)' },
                    { at: 1, color: rgba(colors.paleBlue, 0.42) }
                ], 64, 256, true),
                transparent: true,
                opacity: 0,
                depthWrite: false
            })),
            { x: 0.22, y: 0.85, z: 0.02 },
            { x: 0.9, y: 0.6, z: 1 },
            { x: -Math.PI / 2, y: 0, z: 0.06 }
        );
        deskReflection.renderOrder = 3;

        function createPatientChair(parent) {
            // Angled to clearly address the therapist chair across the room (care-relationship beat).
            // Hero v2 chair-fix: pulled out from the desk/plinth so the seat no longer intersects
            // the desk geometry; the care-path patient endpoint was moved with it so the path still
            // dips to this chair.
            const group = addGroup(parent, { x: 0.80, y: 0, z: 1.34 }, { x: 0, y: 1.5, z: 0 });

            // Four tapered navy frame legs — tops sit flush under the seat (y≈0.34)
            [[-0.32, 0.34], [0.32, 0.34], [-0.32, -0.30], [0.32, -0.30]].forEach(function (p) {
                addMesh(group, geometries.box, materials.chairFrame, { x: p[0], y: 0.17, z: p[1] }, { x: 0.07, y: 0.34, z: 0.07 });
            });

            // Seat cushion — bottom at y≈0.35, rests naturally on legs
            addMesh(group, geometries.box, materials.patientChair, { x: 0, y: 0.44, z: 0.04 }, { x: 0.82, y: 0.16, z: 0.86 });

            // Backrest — taller with gentle recline
            addMesh(group, geometries.box, materials.patientChair, { x: 0, y: 1.0, z: -0.22 }, { x: 0.74, y: 0.82, z: 0.16 }, { x: -0.14, y: 0, z: 0 });

            // Armrests (horizontal pads)
            addMesh(group, geometries.box, materials.patientChair, { x: -0.46, y: 0.62, z: 0.06 }, { x: 0.1, y: 0.08, z: 0.74 });
            addMesh(group, geometries.box, materials.patientChair, { x:  0.46, y: 0.62, z: 0.06 }, { x: 0.1, y: 0.08, z: 0.74 });

            // Armrest vertical supports
            addMesh(group, geometries.box, materials.chairFrame, { x: -0.46, y: 0.36, z: 0.06 }, { x: 0.06, y: 0.40, z: 0.06 });
            addMesh(group, geometries.box, materials.chairFrame, { x:  0.46, y: 0.36, z: 0.06 }, { x: 0.06, y: 0.40, z: 0.06 });

            // Restrained painted accents: matte trim, never emissive.
            addMesh(group, geometries.box, materials.patientTrim, { x: 0, y: 0.44, z: 0.48 }, { x: 0.74, y: 0.035, z: 0.018 });
            addMesh(group, geometries.box, materials.patientTrim, { x: 0, y: 1.39, z: -0.16 }, { x: 0.68, y: 0.035, z: 0.018 }, { x: -0.14, y: 0, z: 0 });

            addShadow(parent, { x: 0.80, y: 0.028, z: 1.32 }, { x: 1.34, y: 1.08, z: 1 }, 0.30);
            return group;
        }

        function createTherapistChair(parent) {
            // Turned toward the patient chair so the two clearly face each other. Hero v2 chair-fix:
            // nudged out so the 5-star base clears the desk front edge instead of intersecting it.
            const group = addGroup(parent, { x: 3.24, y: 0, z: 0.62 }, { x: 0, y: -1.15, z: 0 });

            // 5-star base — five radiating arms with castors at their tips
            for (let si = 0; si < 5; si++) {
                const angle = (si / 5) * Math.PI * 2;
                addMesh(group, geometries.box, materials.chairFrame,
                    { x: Math.cos(angle) * 0.32, y: 0.03, z: Math.sin(angle) * 0.32 },
                    { x: 0.06, y: 0.05, z: 0.60 },
                    { x: 0, y: -angle, z: 0 }
                );
                addMesh(group, geometries.cylinder, materials.chairFrame,
                    { x: Math.cos(angle) * 0.60, y: 0.04, z: Math.sin(angle) * 0.60 },
                    { x: 0.07, y: 0.04, z: 0.07 },
                    { x: Math.PI / 2, y: 0, z: 0 }
                );
            }

            // Central gas-lift post — top at y≈0.54, seat bottom at y≈0.49
            addMesh(group, geometries.cylinder, materials.chairFrame, { x: 0, y: 0.27, z: 0 }, { x: 0.08, y: 0.54, z: 0.08 });

            // Seat cushion
            addMesh(group, geometries.box, materials.therapistChair, { x: 0, y: 0.56, z: 0.04 }, { x: 0.92, y: 0.14, z: 0.92 });

            // Lumbar support bulge
            addMesh(group, geometries.box, materials.therapistChair, { x: 0, y: 0.78, z: -0.20 }, { x: 0.72, y: 0.20, z: 0.10 }, { x: -0.10, y: 0, z: 0 });

            // Tall backrest
            addMesh(group, geometries.box, materials.therapistChair, { x: 0, y: 1.18, z: -0.26 }, { x: 0.82, y: 1.06, z: 0.18 }, { x: -0.10, y: 0, z: 0 });

            // Flat horizontal armrests (no tilt)
            addMesh(group, geometries.box, materials.chairFrame, { x: -0.54, y: 0.74, z: 0.12 }, { x: 0.08, y: 0.05, z: 0.60 });
            addMesh(group, geometries.box, materials.chairFrame, { x:  0.54, y: 0.74, z: 0.12 }, { x: 0.08, y: 0.05, z: 0.60 });

            // Armrest vertical supports
            addMesh(group, geometries.box, materials.chairFrame, { x: -0.54, y: 0.52, z: 0.14 }, { x: 0.05, y: 0.38, z: 0.05 });
            addMesh(group, geometries.box, materials.chairFrame, { x:  0.54, y: 0.52, z: 0.14 }, { x: 0.05, y: 0.38, z: 0.05 });

            // Green professional rim: painted matte strips on the backrest face.
            addMesh(group, geometries.box, materials.therapistTrim, { x: -0.37, y: 1.18, z: -0.16 }, { x: 0.025, y: 0.94, z: 0.018 }, { x: -0.10, y: 0, z: 0 });
            addMesh(group, geometries.box, materials.therapistTrim, { x:  0.37, y: 1.18, z: -0.16 }, { x: 0.025, y: 0.94, z: 0.018 }, { x: -0.10, y: 0, z: 0 });

            addShadow(parent, { x: 3.22, y: 0.028, z: 0.60 }, { x: 1.44, y: 1.20, z: 1 }, 0.34);
            return group;
        }

        const segmentUp = new THREE.Vector3(0, 1, 0);
        const segmentDirection = new THREE.Vector3();
        const segmentMidpoint = new THREE.Vector3();

        function createLimbBetween(parent, name, start, end, radius, material) {
            const group = addGroup(parent, { x: 0, y: 0, z: 0 });
            group.name = name;
            segmentDirection.copy(end).sub(start);
            const distance = segmentDirection.length();
            const geometry = ownGeometry(new THREE.CapsuleGeometry(
                radius,
                Math.max(0.01, distance - radius * 2),
                4,
                8
            ));
            addMesh(group, geometry, material, { x: 0, y: 0, z: 0 });
            segmentMidpoint.copy(start).add(end).multiplyScalar(0.5);
            group.position.copy(segmentMidpoint);
            group.quaternion.setFromUnitVectors(segmentUp, segmentDirection.normalize());
            return group;
        }

        function createBodyPart(parent, name) {
            const group = addGroup(parent, { x: 0, y: 0, z: 0 });
            group.name = name;
            return group;
        }

        // A chair-local, joint-driven low-poly figure. Capsules and tapered forms join at shared
        // points, so arms and legs remain anatomically anchored when the chair is transformed.
        function createSeatedAvatar(chairGroup, material, skinMaterial, spec) {
            const avatar = addGroup(chairGroup, { x: 0, y: 0, z: 0 });
            avatar.name = spec.name;
            const seatY = spec.seatY;
            const chest = new THREE.Vector3(0, seatY + 0.70, spec.forwardLean);
            const hipCenter = new THREE.Vector3(0, seatY + 0.15, 0.01);
            const shoulderY = chest.y;
            const headCenter = new THREE.Vector3(0, seatY + 0.99 + (spec.headOffsetY || 0), spec.forwardLean + 0.02);
            const parts = {};
            const clinicalCoat = !!spec.clinicalCoat;
            const shoulderMaterial = clinicalCoat ? materials.therapistCoat : material;
            const sleeveMaterial = clinicalCoat ? materials.therapistCoat : material;

            parts.pelvis = createBodyPart(avatar, 'pelvis');
            addMesh(parts.pelvis, geometries.sphere, material, { x: 0, y: seatY + 0.09, z: 0.02 }, { x: 0.25, y: 0.15, z: 0.23 });

            parts.torso = createBodyPart(avatar, 'torso');
            const torsoGeometry = ownGeometry(new THREE.CylinderGeometry(0.29, 0.20, chest.distanceTo(hipCenter), 10, 2, false));
            addMesh(parts.torso, torsoGeometry, material, { x: 0, y: 0, z: 0 });
            segmentDirection.copy(chest).sub(hipCenter);
            segmentMidpoint.copy(chest).add(hipCenter).multiplyScalar(0.5);
            parts.torso.position.copy(segmentMidpoint);
            parts.torso.quaternion.setFromUnitVectors(segmentUp, segmentDirection.normalize());

            // A shallow rounded shoulder/chest mass removes the rectangular mannequin silhouette
            // while preserving the restrained low-poly construction and tapered torso below.
            parts.shoulders = createBodyPart(avatar, 'shoulders');
            addMesh(
                parts.shoulders,
                geometries.sphere,
                shoulderMaterial,
                { x: 0, y: chest.y - 0.09, z: spec.forwardLean },
                clinicalCoat
                    ? { x: 0.30, y: 0.15, z: 0.23 }
                    : { x: 0.31, y: 0.18, z: 0.22 }
            );

            const leftShoulder = new THREE.Vector3(-0.285, shoulderY - 0.01, spec.forwardLean);
            const rightShoulder = new THREE.Vector3(0.285, shoulderY - 0.01, spec.forwardLean);

            // A short tapered neck overlaps both torso and head. Keeping it vertical and narrow
            // avoids the detached ball silhouette produced by a near-zero-length capsule.
            const neckBaseY = shoulderY - 0.015 + (spec.neckBaseOffsetY || 0);
            const neckTopY = headCenter.y - 0.105;
            const neckHeight = neckTopY - neckBaseY;
            parts.neck = createBodyPart(avatar, 'neck');
            addMesh(
                parts.neck,
                ownGeometry(new THREE.CylinderGeometry(
                    clinicalCoat ? 0.043 : 0.048,
                    clinicalCoat ? 0.048 : 0.055,
                    neckHeight,
                    8,
                    1,
                    false
                )),
                skinMaterial,
                { x: 0, y: (neckBaseY + neckTopY) * 0.5, z: spec.forwardLean + 0.01 }
            );

            parts.head = createBodyPart(avatar, 'head');
            parts.head.position.copy(headCenter);
            parts.head.rotation.y = spec.headTurn;
            addMesh(parts.head, geometries.sphere, skinMaterial, { x: 0, y: 0, z: 0 }, { x: 0.20, y: 0.25, z: 0.21 });
            addMesh(parts.head, geometries.sphere, materials.avatarHair, { x: 0, y: 0.09, z: -0.025 }, { x: 0.205, y: 0.15, z: 0.215 });

            if (clinicalCoat) {
                // The coat is a lightweight therapist-root hierarchy: a tapered matte shell sits
                // clear of the scrub torso, while separate front details make the garment read as
                // clinical clothing without a floating fabric simulation.
                parts.coat = addGroup(avatar, { x: 0, y: 0, z: 0 });
                parts.coat.name = 'clinicalCoat';
                const coatHeight = 0.68;
                const coatCenterY = seatY + 0.39;
                const coatBody = addMesh(
                    parts.coat,
                    ownGeometry(new THREE.CylinderGeometry(0.315, 0.235, coatHeight, 10, 2, false)),
                    materials.therapistCoat,
                    { x: 0, y: coatCenterY, z: spec.forwardLean + 0.012 }
                );
                coatBody.name = 'clinicalCoatBody';

                // Muted scrub top remains visible through the open neckline and front opening.
                addMesh(
                    parts.coat,
                    geometries.box,
                    materials.therapistScrub,
                    { x: 0, y: chest.y - 0.17, z: spec.forwardLean + 0.238 },
                    { x: 0.135, y: 0.30, z: 0.018 }
                );

                // Restrained lapels, open seam, and shallow pockets are offset from the coat face
                // enough to avoid z-fighting while staying clear of the chair and thighs.
                [-1, 1].forEach(function (side) {
                    addMesh(
                        parts.coat,
                        geometries.box,
                        materials.therapistCoatShadow,
                        { x: side * 0.095, y: chest.y - 0.12, z: spec.forwardLean + 0.252 },
                        { x: 0.105, y: 0.28, z: 0.020 },
                        { x: 0, y: 0, z: side * 0.34 }
                    );
                    addMesh(
                        parts.coat,
                        geometries.box,
                        materials.therapistCoatShadow,
                        { x: side * 0.17, y: seatY + 0.20, z: spec.forwardLean + 0.228 },
                        { x: 0.14, y: 0.09, z: 0.018 }
                    );
                });
                addMesh(
                    parts.coat,
                    geometries.box,
                    materials.therapistCoatShadow,
                    { x: 0, y: seatY + 0.30, z: spec.forwardLean + 0.247 },
                    { x: 0.014, y: 0.36, z: 0.015 }
                );
            }

            [-1, 1].forEach(function (side, sideIndex) {
                const sideName = side < 0 ? 'left' : 'right';
                const shoulder = side < 0 ? leftShoulder : rightShoulder;
                const elbow = new THREE.Vector3(side * spec.elbowX, spec.armrestY + spec.elbowLift, spec.elbowZ[sideIndex]);
                const hand = new THREE.Vector3(side * spec.handX, spec.armrestY + 0.045, spec.handZ[sideIndex]);
                parts[sideName + 'UpperArm'] = createLimbBetween(
                    avatar,
                    sideName + 'UpperArm',
                    shoulder,
                    elbow,
                    clinicalCoat ? 0.082 : 0.072,
                    sleeveMaterial
                );
                parts[sideName + 'Forearm'] = createLimbBetween(
                    avatar,
                    sideName + 'Forearm',
                    elbow,
                    hand,
                    clinicalCoat ? 0.069 : 0.061,
                    sleeveMaterial
                );
                parts[sideName + 'Hand'] = createBodyPart(avatar, sideName + 'Hand');
                addMesh(parts[sideName + 'Hand'], geometries.sphere, skinMaterial, hand, { x: 0.075, y: 0.06, z: 0.10 });

                const kneeX = Array.isArray(spec.kneeX) ? spec.kneeX[sideIndex] : spec.kneeX;
                const hip = new THREE.Vector3(side * 0.15, seatY + 0.08, 0.1);
                const knee = new THREE.Vector3(side * kneeX, seatY - 0.015, spec.kneeZ[sideIndex]);
                const ankle = new THREE.Vector3(side * kneeX, 0.095, spec.ankleZ[sideIndex]);
                const toe = new THREE.Vector3(side * kneeX, 0.075, spec.toeZ[sideIndex]);
                parts[sideName + 'Thigh'] = createLimbBetween(avatar, sideName + 'Thigh', hip, knee, 0.095, material);
                parts[sideName + 'Shin'] = createLimbBetween(avatar, sideName + 'Shin', knee, ankle, 0.075, material);
                parts[sideName + 'Foot'] = createLimbBetween(avatar, sideName + 'Foot', ankle, toe, 0.06, material);
            });

            const connectionAnchor = new THREE.Object3D();
            connectionAnchor.name = 'connectionAnchor';
            connectionAnchor.position.set(
                spec.connectionX || 0,
                chest.y + (spec.connectionYOffset == null ? -0.03 : spec.connectionYOffset),
                chest.z + (spec.connectionZOffset == null ? 0.22 : spec.connectionZOffset)
            );
            // The therapist endpoint lives in the coat/root hierarchy, so any future seated-pose
            // adjustment carries the visible chest node with the clinical garment.
            (parts.coat || avatar).add(connectionAnchor);
            avatar.userData.parts = parts;
            avatar.userData.connectionAnchor = connectionAnchor;
            return avatar;
        }

        const patientChair = createPatientChair(root);
        const therapistChair = createTherapistChair(root);

        const patientAvatar = createSeatedAvatar(patientChair, materials.avatarPatient, materials.avatarSkin, {
            name: 'patientAvatar',
            seatY: 0.52,
            forwardLean: 0.13,
            headTurn: 0.09,
            elbowX: 0.36,
            elbowLift: 0.19,
            elbowZ: [0.08, 0.02],
            handX: 0.39,
            handZ: [0.30, 0.23],
            armrestY: 0.62,
            // Bring the near leg just outside the chair silhouette so the shin visibly joins the
            // floor-planted foot in the settled camera, without changing the seated pose.
            kneeX: [0.30, 0.18],
            kneeZ: [0.62, 0.50],
            ankleZ: [0.69, 0.54],
            toeZ: [0.91, 0.77],
            connectionX: -0.11
        });
        const therapistAvatar = createSeatedAvatar(therapistChair, materials.therapistScrub, materials.avatarSkinDeep, {
            name: 'therapistAvatar',
            seatY: 0.63,
            forwardLean: 0.015,
            headTurn: -0.07,
            // A 0.06-unit head drop shortens the visible 0.20-unit neck to 0.14 (30%).
            headOffsetY: -0.06,
            clinicalCoat: true,
            elbowX: 0.39,
            elbowLift: 0.18,
            elbowZ: [0.04, 0.08],
            handX: 0.43,
            handZ: [0.25, 0.31],
            armrestY: 0.74,
            kneeX: 0.17,
            kneeZ: [0.56, 0.51],
            ankleZ: [0.59, 0.55],
            toeZ: [0.84, 0.79],
            connectionX: -0.06,
            connectionYOffset: -0.045,
            connectionZOffset: 0.285
        });

        // Screen spill is near-white cool, not saturated blue — the UI it emits is mostly white.
        const monitorLight = new THREE.PointLight(colors.paleBlue, 0.08, 5.4, 2);
        monitorLight.position.set(config.layout.rootX + 2.42, 1.86, -0.34);
        scene.add(monitorLight);

        const lampGroup = addGroup(root, { x: 4.98, y: 0, z: -0.62 });
        addMesh(lampGroup, geometries.cylinder, materials.metal, { x: 0, y: 0.98, z: 0 }, { x: 0.04, y: 1.96, z: 0.04 });
        addMesh(lampGroup, geometries.cylinder, materials.patientFabric, { x: 0, y: 2.08, z: 0 }, { x: 0.22, y: 0.44, z: 0.22 });
        const lampHalo = addMesh(lampGroup, geometries.plane, ownMaterial(materials.warmGlow.clone()), { x: 0, y: 2.12, z: 0 }, { x: 1.52, y: 1.52, z: 1 });
        const lampLight = new THREE.PointLight(colors.lamp, 0.72, 6.4, 2);
        lampLight.position.set(0, 2.02, 0);
        lampGroup.add(lampLight);

        function createTreatmentPlinth(parent) {
            const group = addGroup(parent, { x: 0.55, y: 0, z: -1.55 }, { x: 0, y: 0.35, z: 0 });

            [[-0.82, -0.24], [0.82, -0.24], [-0.82, 0.24], [0.82, 0.24]].forEach(function (p) {
                addMesh(group, geometries.box, materials.plinthFrame, { x: p[0], y: 0.3, z: p[1] }, { x: 0.09, y: 0.6, z: 0.09 });
            });

            addMesh(group, geometries.box, materials.plinthFrame, { x: 0, y: 0.18, z: 0 }, { x: 1.66, y: 0.05, z: 0.46 });
            addMesh(group, geometries.box, materials.plinthFrame, { x: 0, y: 0.6, z: 0 }, { x: 1.98, y: 0.09, z: 0.68 });

            addMesh(group, geometries.box, materials.plinthPadding, { x: -0.26, y: 0.72, z: 0 }, { x: 1.46, y: 0.16, z: 0.66 });
            addMesh(group, geometries.box, materials.plinthPadding, { x: 0.78, y: 0.82, z: 0 }, { x: 0.62, y: 0.15, z: 0.66 }, { x: 0, y: 0, z: 0.34 });

            const paperMaterial = standardMaterial(colors.ivory, 0.98, 0.01);
            addMesh(group, geometries.cylinder, paperMaterial, { x: 1.04, y: 1.02, z: 0 }, { x: 0.07, y: 0.56, z: 0.07 }, { x: Math.PI / 2, y: 0, z: 0 });
            addMesh(group, geometries.box, paperMaterial, { x: -0.3, y: 0.81, z: 0 }, { x: 1.34, y: 0.012, z: 0.5 });
            addMesh(group, geometries.box, paperMaterial, { x: -0.72, y: 0.83, z: 0 }, { x: 0.34, y: 0.07, z: 0.44 });

            addShadow(group, { x: 0, y: 0.028, z: 0 }, { x: 2.5, y: 1.05, z: 1 }, 0.36);
            return group;
        }

        createTreatmentPlinth(root);

        function createPanel(position, spec) {
            // The full group is the physical object: backing, border, and printed inner board move
            // together. A separate wall-plane shadow stays mounted to the wall to reveal the gap.
            const group = addGroup(root, { x: position, y: 2.08, z: -3.3 });
            const frameMaterial = ownMaterial(materials.navy.clone());
            const frame = addMesh(group, geometries.box, frameMaterial, { x: 0, y: 0, z: 0 }, { x: 0.94, y: 1.44, z: 0.06 });
            addMesh(group, geometries.box, standardMaterial(colors.wallShade, 0.96, 0), { x: 0, y: 0, z: -0.028 }, { x: 0.88, y: 1.38, z: 0.035 });
            const panelTexture = createPanelTexture(spec);
            const faceMaterial = ownMaterial(new THREE.MeshStandardMaterial({
                map: panelTexture.texture,
                emissive: colors.surface,
                emissiveMap: panelTexture.texture,
                emissiveIntensity: 0.015,
                roughness: 0.82,
                metalness: 0,
                transparent: false
            }));
            const face = addMesh(group, geometries.plane, faceMaterial, { x: 0, y: 0, z: 0.034 }, { x: 0.84, y: 1.32, z: 1 });
            face.castShadow = false;
            face.receiveShadow = false;
            const shadowMaterial = ownMaterial(materials.shadow.clone());
            shadowMaterial.opacity = 0.14;
            const wallShadow = addMesh(root, geometries.plane, shadowMaterial, { x: position, y: 2.08, z: -3.327 }, { x: 1.04, y: 1.54, z: 1 });
            wallShadow.renderOrder = 1;

            const basePosition = group.position.clone();
            const baseRotation = group.quaternion.clone();
            const baseScale = group.scale.clone();
            const baseNormal = new THREE.Vector3(0, 0, 1).applyQuaternion(baseRotation).normalize();
            group.userData.basePosition = basePosition;
            group.userData.baseRotation = baseRotation;
            group.userData.baseScale = baseScale;
            group.userData.baseNormal = baseNormal;
            return {
                group: group,
                frame: frame,
                face: face,
                faceMaterial: faceMaterial,
                frameMaterial: frameMaterial,
                wallShadow: wallShadow,
                textureCanvas: panelTexture.canvas,
                texture: panelTexture.texture,
                spec: spec
            };
        }

        // Left → right: Policies, About Us, Contact. The CanvasTextures are the only visible copy;
        // semantic equivalents live outside WebGL in home.blade.php.
        const panels = [
            createPanel(1.02, {
                accent: colors.blue,
                category: 'Trust & privacy',
                title: 'Policies',
                body: 'Clear privacy, terms, and trust guidance for everyone using TheraLink.',
                action: 'Read policies'
            }),
            createPanel(2.22, {
                accent: colors.green,
                category: 'Our purpose',
                title: 'About Us',
                body: 'The purpose and principles behind a calmer, more connected care workspace.',
                action: 'Discover our story'
            }),
            createPanel(3.42, {
                accent: colors.blue,
                category: 'Let\'s talk',
                title: 'Contact',
                body: 'Questions about TheraLink? Start a clear conversation with our team.',
                action: 'Contact our team'
            })
        ];

        panels.forEach(function (panel, index) {
            panel.face.userData = { isPortal: true, portalIndex: index };
        });

        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(function () {
                if (destroyed) return;
                panels.forEach(function (panel) {
                    drawPanelTexture(panel.textureCanvas, panel.spec);
                    panel.texture.needsUpdate = true;
                });
            });
        }

        // Resolve the named chest anchors after chair transforms are established, then bring them
        // back into root-local space. The control points keep the curve in front of the monitor and
        // above the desk, with enough lateral clearance to avoid both heads.
        scene.updateMatrixWorld(true);
        const patientAnchor = patientAvatar.userData.connectionAnchor.getWorldPosition(new THREE.Vector3());
        const therapistAnchor = therapistAvatar.userData.connectionAnchor.getWorldPosition(new THREE.Vector3());
        root.worldToLocal(patientAnchor);
        root.worldToLocal(therapistAnchor);
        const connectionSpan = therapistAnchor.clone().sub(patientAnchor);
        const clearanceY = Math.max(patientAnchor.y, therapistAnchor.y) + 0.52;
        const clearanceZ = Math.max(patientAnchor.z, therapistAnchor.z) + 0.40;
        const connectionControlOne = patientAnchor.clone().addScaledVector(connectionSpan, 0.18);
        connectionControlOne.y = clearanceY;
        connectionControlOne.z = clearanceZ;
        const connectionControlTwo = patientAnchor.clone().addScaledVector(connectionSpan, 0.68);
        // Approach the therapist across the upper chest rather than dropping from above; that
        // keeps the final segment below the head and clear of the chair back.
        connectionControlTwo.y = therapistAnchor.y + 0.10;
        connectionControlTwo.z = clearanceZ - 0.04;
        const connectionCurve = new THREE.CubicBezierCurve3(
            patientAnchor,
            connectionControlOne,
            connectionControlTwo,
            therapistAnchor
        );
        const connectionPoints = connectionCurve.getPoints(180);
        const connectionGeometry = ownGeometry(new THREE.BufferGeometry().setFromPoints(connectionPoints));
        const lineColors = [];
        for (let index = 0; index < connectionPoints.length; index += 1) {
            const color = carePathColor(index / (connectionPoints.length - 1));
            lineColors.push(color.r, color.g, color.b);
        }
        connectionGeometry.setAttribute('color', new THREE.Float32BufferAttribute(lineColors, 3));
        connectionGeometry.setDrawRange(0, connectionPoints.length);

        const connectionLine = new THREE.Line(connectionGeometry, ownMaterial(new THREE.LineBasicMaterial({
            vertexColors: true,
            transparent: true,
            opacity: 0,
            depthWrite: false,
            // Depth-tested (no global depthTest:false); polygonOffset keeps the core line off the
            // tube surface so the two don't z-fight along the raised route.
            polygonOffset: true,
            polygonOffsetFactor: -2,
            polygonOffsetUnits: -2
        })));
        connectionLine.renderOrder = 6;
        root.add(connectionLine);

        const connectionTube = addMesh(
            root,
            ownGeometry(new THREE.TubeGeometry(connectionCurve, 160, config.isMobile ? 0.019 : 0.0245, 8, false)),
            materials.ribbon,
            { x: 0, y: 0, z: 0 }
        );
        connectionTube.renderOrder = 5;

        const connectionPulse = addMesh(root, geometries.sphere, ownMaterial(new THREE.MeshBasicMaterial({
            color: colors.blue,
            transparent: true,
            opacity: 0
        })), patientAnchor, { x: 0.062, y: 0.062, z: 0.062 });

        function createEndpointGlow(anchor, color) {
            const material = ownMaterial(new THREE.MeshBasicMaterial({
                color: color,
                transparent: true,
                opacity: 0,
                depthTest: true,
                depthWrite: false
            }));
            return addMesh(
                anchor,
                geometries.sphere,
                material,
                { x: 0, y: 0, z: 0 },
                { x: 0.11, y: 0.11, z: 0.11 }
            );
        }

        // These small nodes are genuinely avatar-local, so the visible endpoints remain attached
        // to the upper chest if either seated hierarchy moves.
        const patientEndpointGlow = createEndpointGlow(patientAvatar.userData.connectionAnchor, colors.blue);
        const therapistEndpointGlow = createEndpointGlow(therapistAvatar.userData.connectionAnchor, colors.green);

        const clock = new THREE.Clock();

        // --- Phase 4 post-processing (desktop/high tier only) --------------------------------
        // SAO ambient occlusion + selective bloom on the care-path only + vignette, composited
        // through EffectComposer. The passes arrive lazily (home-workspace-post.js, after first
        // paint); until then — and on tablet/mobile — the scene renders straight through
        // renderer.render with identical tone mapping. DOF is intentionally omitted (first to cut
        // for fps). Bloom is layer-selective: only the care-path meshes sit on BLOOM_LAYER, so
        // nothing else in the matte room can glow.
        const BLOOM_LAYER = 1;
        const carePathMeshes = [
            connectionTube, connectionLine, connectionPulse,
            patientEndpointGlow, therapistEndpointGlow
        ];
        carePathMeshes.forEach(function (mesh) {
            mesh.layers.enable(BLOOM_LAYER);
            if (mesh.material) mesh.material.fog = false;
        });

        let bloomComposer = null;
        let finalComposer = null;
        let bloomPass = null;
        let saoPass = null;
        let postEnabled = false;
        let renderCount = 0;
        const ownedPostPasses = [];
        const postClearColor = new THREE.Color();

        const bloomMixShader = {
            uniforms: {
                tDiffuse: { value: null },
                bloomTexture: { value: null },
                bloomStrength: { value: 1.0 }
            },
            vertexShader: [
                'varying vec2 vUv;',
                'void main() {',
                '  vUv = uv;',
                '  gl_Position = projectionMatrix * modelViewMatrix * vec4( position, 1.0 );',
                '}'
            ].join('\n'),
            fragmentShader: [
                'uniform sampler2D tDiffuse;',
                'uniform sampler2D bloomTexture;',
                'uniform float bloomStrength;',
                'varying vec2 vUv;',
                'void main() {',
                '  vec4 base = texture2D( tDiffuse, vUv );',
                '  vec4 glow = texture2D( bloomTexture, vUv );',
                '  gl_FragColor = base + bloomStrength * glow;',
                '}'
            ].join('\n')
        };

        const vignetteShader = {
            uniforms: {
                tDiffuse: { value: null },
                offset: { value: 1.0 },
                darkness: { value: 0.32 }
            },
            vertexShader: [
                'varying vec2 vUv;',
                'void main() {',
                '  vUv = uv;',
                '  gl_Position = projectionMatrix * modelViewMatrix * vec4( position, 1.0 );',
                '}'
            ].join('\n'),
            fragmentShader: [
                'uniform sampler2D tDiffuse;',
                'uniform float offset;',
                'uniform float darkness;',
                'varying vec2 vUv;',
                'void main() {',
                '  vec4 color = texture2D( tDiffuse, vUv );',
                '  float d = distance( vUv, vec2( 0.5 ) ) * offset;',
                '  float vig = clamp( 1.0 - darkness * d * d, 0.0, 1.0 );',
                '  color.rgb *= vig;',
                '  gl_FragColor = color;',
                '}'
            ].join('\n')
        };

        function enablePostProcessing(passes) {
            if (postEnabled || !config.postProcessing) return;
            if (!passes || !passes.EffectComposer) return;
            // QA / low-tier escape hatch: ?nopost forces the direct-render path.
            if (typeof window !== 'undefined' && window.location
                && /[?&]nopost\b/.test(window.location.search)) return;
            try {
                const w = stage.clientWidth;
                const h = stage.clientHeight;

                // Bloom-only pass: render the care-path layer on black, bloom it, keep off-screen.
                bloomComposer = new passes.EffectComposer(renderer);
                bloomComposer.renderToScreen = false;
                bloomComposer.addPass(new passes.RenderPass(scene, camera));
                bloomPass = new passes.UnrealBloomPass(new THREE.Vector2(w, h), 0.30, 0.46, 0.09);
                bloomComposer.addPass(bloomPass);
                ownedPostPasses.push(bloomPass);

                // Final chain: beauty → SAO → additive care-path bloom → vignette → tone-map/sRGB.
                finalComposer = new passes.EffectComposer(renderer);
                finalComposer.addPass(new passes.RenderPass(scene, camera));

                // AO at half resolution (blurred anyway) to keep the pass cheap on mid GPUs.
                saoPass = new passes.SAOPass(scene, camera, new THREE.Vector2(Math.round(w * 0.5), Math.round(h * 0.5)));
                saoPass.params.saoIntensity = 0.05;
                saoPass.params.saoScale = 8;
                saoPass.params.saoKernelRadius = 42;
                saoPass.params.saoBias = 0.4;
                saoPass.params.saoBlur = true;
                saoPass.params.saoBlurRadius = 6;
                finalComposer.addPass(saoPass);
                ownedPostPasses.push(saoPass);

                const mixPass = new passes.ShaderPass(bloomMixShader, 'tDiffuse');
                mixPass.uniforms.bloomTexture.value = bloomComposer.renderTarget2.texture;
                finalComposer.addPass(mixPass);
                ownedPostPasses.push(mixPass);

                const vignettePass = new passes.ShaderPass(vignetteShader, 'tDiffuse');
                const outputPass = new passes.OutputPass();
                finalComposer.addPass(vignettePass);
                finalComposer.addPass(outputPass);
                ownedPostPasses.push(vignettePass, outputPass);

                postEnabled = true;
                canvas.dataset.postProcessing = 'enabled';
            } catch (error) {
                disposePostProcessing();
                if (window.console && window.console.warn) {
                    window.console.warn('[TheraLink] post-processing unavailable, using direct render:', error);
                }
            }
        }

        function disposePostProcessing() {
            ownedPostPasses.forEach(function (pass) {
                if (pass && typeof pass.dispose === 'function') pass.dispose();
            });
            ownedPostPasses.length = 0;
            if (bloomComposer && typeof bloomComposer.dispose === 'function') bloomComposer.dispose();
            if (finalComposer && typeof finalComposer.dispose === 'function') finalComposer.dispose();
            bloomComposer = null;
            finalComposer = null;
            bloomPass = null;
            saoPass = null;
            postEnabled = false;
            canvas.dataset.postProcessing = 'disabled';
        }

        function renderFrame() {
            renderCount += 1;
            if (postEnabled && finalComposer) {
                const savedAlpha = renderer.getClearAlpha();
                renderer.getClearColor(postClearColor);
                // Care-path-only bloom render on black.
                camera.layers.set(BLOOM_LAYER);
                renderer.setClearColor(0x000000, 1);
                bloomComposer.render();
                // Full beauty + composite.
                camera.layers.set(0);
                renderer.setClearColor(postClearColor, savedAlpha);
                finalComposer.render();
            } else {
                renderer.render(scene, camera);
            }
        }

        function resizePost() {
            if (!postEnabled || !finalComposer) return;
            const w = stage.clientWidth;
            const h = stage.clientHeight;
            bloomComposer.setSize(w, h);
            finalComposer.setSize(w, h);
        }

        const dampedPos = new THREE.Vector3(state.cameraPos.x, state.cameraPos.y, state.cameraPos.z);
        const dampedTarget = new THREE.Vector3(state.cameraTarget.x, state.cameraTarget.y, state.cameraTarget.z);
        const scrubPos = new THREE.Vector3();
        const scrubLook = new THREE.Vector3();
        let previousCameraTime = null;

        // Snap dampers to the scrubbed keyframe immediately (band-change rebuild, initial sync).
        // Without this, a fresh runtime starts damping from config.camera.start and lerps toward
        // the mid-timeline pose — a visible camera snap/jank after resize.
        function snapCamera() {
            dampedPos.set(state.cameraPos.x, state.cameraPos.y, state.cameraPos.z);
            dampedTarget.set(state.cameraTarget.x, state.cameraTarget.y, state.cameraTarget.z);
            camera.position.copy(dampedPos);
            camera.lookAt(dampedTarget);
        }

        function cameraIsSettled() {
            scrubPos.set(state.cameraPos.x, state.cameraPos.y, state.cameraPos.z);
            scrubLook.set(state.cameraTarget.x, state.cameraTarget.y, state.cameraTarget.z);
            return dampedPos.distanceToSquared(scrubPos) < 0.00005
                && dampedTarget.distanceToSquared(scrubLook) < 0.00005;
        }

        function setCamera(time) {
            // Camera damping (no smooth-scroll dependency): lerp the rendered camera toward the
            // scrubbed keyframe so moves carry weight and raw scroll jitter is filtered. Convert
            // the 60fps damping value to elapsed time so slow GPUs do not trail the scroll state
            // for several seconds while fast displays settle almost immediately.
            const baseDamp = config.isMobile ? 0.26 : (config.isTablet ? 0.22 : 0.11);
            const delta = previousCameraTime == null
                ? (1 / 60)
                : Math.min(0.1, Math.max(1 / 240, time - previousCameraTime));
            const damp = 1 - Math.pow(1 - baseDamp, delta * 60);
            previousCameraTime = time;
            scrubPos.set(state.cameraPos.x, state.cameraPos.y, state.cameraPos.z);
            scrubLook.set(state.cameraTarget.x, state.cameraTarget.y, state.cameraTarget.z);
            dampedPos.lerp(scrubPos, damp);
            dampedTarget.lerp(scrubLook, damp);
            camera.position.copy(dampedPos);
            camera.lookAt(dampedTarget);
        }

        const panelFocusValues = [0, 0, 0];
        const panelVisibilityValues = [0, 0, 0];
        const expectedPanelPosition = new THREE.Vector3();
        const expectedPanelScale = new THREE.Vector3();
        function updatePanels() {
            panelFocusValues[0] = state.frameFocus1;
            panelFocusValues[1] = state.frameFocus2;
            panelFocusValues[2] = state.frameFocus3;
            panelVisibilityValues[0] = state.panel1;
            panelVisibilityValues[1] = state.panel2;
            panelVisibilityValues[2] = state.panel3;

            for (let index = 0; index < panels.length; index += 1) {
                const value = panelVisibilityValues[index];
                const panel = panels[index];
                const focus = panelFocusValues[index];
                const hover = state.activePanel === index ? (state.portalHover[index] || 0) : 0;
                const pullDistance = focus * config.framePullDistance + hover * 0.02;
                const basePosition = panel.group.userData.basePosition;
                const baseScale = panel.group.userData.baseScale;
                panel.group.position.copy(basePosition).addScaledVector(panel.group.userData.baseNormal, pullDistance);
                panel.group.quaternion.copy(panel.group.userData.baseRotation);
                panel.group.scale.copy(baseScale).multiplyScalar(1 + focus * (config.frameActiveScale - 1) + hover * 0.006);

                const brightness = 0.87 + value * 0.04 + focus * 0.09 + hover * 0.02;
                panel.faceMaterial.color.setScalar(brightness);
                panel.faceMaterial.emissiveIntensity = 0.018 + focus * 0.052;
                panel.frameMaterial.color.set(colors.navy).multiplyScalar(0.90 + focus * 0.10 + hover * 0.02);
                const shadowGain = config.isMobile ? 0.40 : 0.30;
                panel.wallShadow.material.opacity = 0.12 + focus * shadowGain;
                panel.wallShadow.scale.set(1.04 + focus * 0.22, 1.54 + focus * 0.22, 1);
            }
        }

        function panelTransformsAreSettled() {
            for (let index = 0; index < panels.length; index += 1) {
                const panel = panels[index];
                const focus = panelFocusValues[index];
                const hover = state.activePanel === index ? (state.portalHover[index] || 0) : 0;
                const pullDistance = focus * config.framePullDistance + hover * 0.02;
                expectedPanelPosition.copy(panel.group.userData.basePosition)
                    .addScaledVector(panel.group.userData.baseNormal, pullDistance);
                expectedPanelScale.copy(panel.group.userData.baseScale)
                    .multiplyScalar(1 + focus * (config.frameActiveScale - 1) + hover * 0.006);
                if (panel.group.position.distanceToSquared(expectedPanelPosition) > 0.000001
                    || panel.group.scale.distanceToSquared(expectedPanelScale) > 0.000001
                    || panel.group.quaternion.angleTo(panel.group.userData.baseRotation) > 0.00001) {
                    return false;
                }
            }
            return true;
        }

        function updateMonitor() {
            updateMonitorTexture(state.monitorPower);
            screenMaterial.emissiveIntensity = state.monitorPower * 0.82;
            monitorLight.intensity = 0.08 + state.monitorPower * 0.95;
            deskReflection.material.opacity = state.monitorPower * 0.28;
        }

        function updateChairs() {
            const chairOffset = 1 - state.chairReveal;
            therapistChair.position.x = 3.24 + chairOffset * 0.38;
            therapistChair.position.z = 0.62 + chairOffset * 0.22;
            therapistChair.position.y = chairOffset * 0.05;
            therapistChair.rotation.y = -1.15 - chairOffset * 0.08;
            // Settle at the exact base scale used when the chest anchors and care curve are
            // resolved; the hidden state alone carries the restrained scale-down.
            therapistChair.scale.setScalar(0.94 + state.chairReveal * 0.06);

            materials.patientTrim.opacity = 0.36 + state.patientAccent * 0.52;
            materials.therapistTrim.opacity = 0.36 + state.therapistAccent * 0.52;
        }

        const pulsePoint = new THREE.Vector3();
        const pulseColor = new THREE.Color();
        function updateConnection(time) {
            const progress = state.connectionProgress;
            // The complete base path fades in as one stable object. It never becomes an empty
            // draw range between pulse cycles, so final visibility is deterministic at any fps.
            connectionLine.geometry.setDrawRange(0, connectionPoints.length);
            // Tier-aware opacity: on the desktop composer path the selective-bloom pass lifts the
            // care-path into a glow, so it's kept pulled down to avoid clipping to a white smear;
            // on the tablet/mobile direct-render path there's no bloom, so it holds the fuller
            // Phase-3 matte presence to stay the readable jewel.
            const tubeGain = postEnabled ? 0.38 : 0.52;
            const lineCap = postEnabled ? 0.72 : 0.86;
            connectionLine.visible = progress > 0.001;
            connectionTube.visible = progress > 0.001;
            connectionLine.material.opacity = Math.min(lineCap, progress * (lineCap + 0.02));
            connectionTube.material.opacity = progress * tubeGain + state.finalGlow * 0.08;

            // Once revealed, one small time-based pulse moves calmly patient → therapist. It is
            // independent of scroll direction, so reversing the camera never jumps the pulse.
            if (config.animateCarePulse) {
                const travelAt = (time * 0.055) % 1;
                connectionCurve.getPoint(travelAt, pulsePoint);
                connectionPulse.position.copy(pulsePoint);
                connectionPulse.material.color.copy(carePathColor(travelAt, pulseColor));
                connectionPulse.scale.setScalar(0.066 + Math.sin(time * 1.8) * 0.0025);
                connectionPulse.visible = progress > 0.55;
                connectionPulse.material.opacity = progress > 0.55 ? progress * 0.72 : 0;
            } else {
                connectionPulse.visible = false;
                connectionPulse.material.opacity = 0;
            }

            patientEndpointGlow.material.opacity = progress * 0.30;
            therapistEndpointGlow.material.opacity = progress * 0.30;
        }

        function updateEnvironment(time) {
            architecture.windowGlow.material.opacity = 0.34 + state.roomIntro * 0.1 + state.finalGlow * 0.06;

            const ambientPulse = config.qualityTier === 'desktop' ? Math.sin(time * 1.08) * 0.01 : 0;
            lampHalo.material.opacity = 0.16 + state.monitorPower * 0.08 + ambientPulse;
            lampLight.intensity = 0.68 + state.finalGlow * 0.14;
            // Softer hemisphere fill keeps the shell off the cold-white ceiling and lets the
            // navy anchors read as true darks; the directional key carries the modelling.
            ambientLight.intensity = 0.56 + state.finalGlow * 0.10;
            // Hero v2: key nudged up for a clearer warm directional falloff across the shell; the
            // slightly lower hemisphere fill keeps the shadow side reading so modelling stays crisp.
            sunLight.intensity = 1.0 + state.finalGlow * 0.16;

            // Per-chapter light temperature: shift the existing key/fill colours only. Warm beats
            // soften the key toward amber; workspace/system beats crisp it toward cool-neutral.
            const temp = state.temperature;
            sunLight.color.copy(keyCoolColor).lerp(keyWarmColor, temp);
            fillLight.color.copy(fillCoolColor).lerp(fillWarmColor, temp);

            root.rotation.y = config.qualityTier === 'desktop' ? Math.sin(time * 0.08) * 0.008 : 0;
        }

        const renderedState = {
            frameFocus1: NaN,
            frameFocus2: NaN,
            frameFocus3: NaN,
            chairReveal: NaN,
            connectionProgress: NaN,
            finalGlow: NaN,
            monitorPower: NaN
        };

        function rememberRenderedState() {
            renderedState.frameFocus1 = state.frameFocus1;
            renderedState.frameFocus2 = state.frameFocus2;
            renderedState.frameFocus3 = state.frameFocus3;
            renderedState.chairReveal = state.chairReveal;
            renderedState.connectionProgress = state.connectionProgress;
            renderedState.finalGlow = state.finalGlow;
            renderedState.monitorPower = state.monitorPower;
        }

        function visualsAreSettled() {
            const epsilon = 0.00001;
            return cameraIsSettled()
                && panelTransformsAreSettled()
                && Math.abs(renderedState.frameFocus1 - state.frameFocus1) < epsilon
                && Math.abs(renderedState.frameFocus2 - state.frameFocus2) < epsilon
                && Math.abs(renderedState.frameFocus3 - state.frameFocus3) < epsilon
                && Math.abs(renderedState.chairReveal - state.chairReveal) < epsilon
                && Math.abs(renderedState.connectionProgress - state.connectionProgress) < epsilon
                && Math.abs(renderedState.finalGlow - state.finalGlow) < epsilon
                && Math.abs(renderedState.monitorPower - state.monitorPower) < epsilon;
        }

        function update() {
            const time = clock.getElapsedTime();
            setCamera(time);
            updatePanels();
            updateMonitor();
            updateChairs();
            updateConnection(time);
            updateEnvironment(time);
            renderFrame();
            rememberRenderedState();

            if (!sceneReady) {
                hero.dataset.scene = 'ready';
                sceneReady = true;
            }
        }

        function resize(nextConfig) {
            if (nextConfig) {
                config = nextConfig;
                colors = config.colors;
            }
            camera.aspect = stage.clientWidth / stage.clientHeight;
            camera.fov = config.cameraFov;
            camera.updateProjectionMatrix();
            renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, config.pixelRatioCap));
            renderer.setSize(stage.clientWidth, stage.clientHeight, false);
            canvas.dataset.pixelRatio = String(renderer.getPixelRatio());
            resizePost();
        }

        function destroy() {
            destroyed = true;
            disposePostProcessing();
            renderer.dispose();
            if (renderer.renderLists && typeof renderer.renderLists.dispose === 'function') {
                renderer.renderLists.dispose();
            }
            ownedGeometries.forEach(function (geometry) {
                geometry.dispose();
            });
            ownedMaterials.forEach(function (material) {
                material.dispose();
            });
            ownedTextures.forEach(function (texture) {
                texture.dispose();
            });
        }

        return {
            state: state,
            update: update,
            resize: resize,
            destroy: destroy,
            snapCamera: snapCamera,
            cameraIsSettled: cameraIsSettled,
            visualsAreSettled: visualsAreSettled,
            enablePostProcessing: enablePostProcessing,
            camera: camera,
            panels: panels,
            portalDestinations: ['/policies', '/about', '/contact'],
            diagnostics: function () {
                scene.updateMatrixWorld(true);
                camera.updateMatrixWorld(true);
                const focusValues = [state.frameFocus1, state.frameFocus2, state.frameFocus3];
                const frameDiagnostics = panels.map(function (panel, index) {
                    const basePosition = panel.group.userData.basePosition;
                    const baseScale = panel.group.userData.baseScale;
                    const corners = [
                        new THREE.Vector3(-0.47, -0.72, 0.04),
                        new THREE.Vector3(0.47, -0.72, 0.04),
                        new THREE.Vector3(0.47, 0.72, 0.04),
                        new THREE.Vector3(-0.47, 0.72, 0.04)
                    ];
                    let minX = Infinity;
                    let minY = Infinity;
                    let maxX = -Infinity;
                    let maxY = -Infinity;
                    corners.forEach(function (corner) {
                        panel.group.localToWorld(corner);
                        corner.project(camera);
                        const x = (corner.x + 1) * 0.5 * stage.clientWidth;
                        const y = (1 - corner.y) * 0.5 * stage.clientHeight;
                        minX = Math.min(minX, x);
                        minY = Math.min(minY, y);
                        maxX = Math.max(maxX, x);
                        maxY = Math.max(maxY, y);
                    });

                    return {
                        index: index,
                        focus: focusValues[index],
                        displacement: panel.group.position.distanceTo(basePosition),
                        scaleRatio: baseScale.x === 0 ? 1 : panel.group.scale.x / baseScale.x,
                        rotationDelta: panel.group.quaternion.angleTo(panel.group.userData.baseRotation),
                        screenBounds: {
                            left: minX,
                            top: minY,
                            right: maxX,
                            bottom: maxY,
                            width: maxX - minX,
                            height: maxY - minY
                        }
                    };
                });
                const patientAnchor = patientAvatar.userData.connectionAnchor.getWorldPosition(new THREE.Vector3());
                const therapistAnchor = therapistAvatar.userData.connectionAnchor.getWorldPosition(new THREE.Vector3());

                return {
                    qualityTier: config.qualityTier,
                    pixelRatio: renderer.getPixelRatio(),
                    pixelRatioCap: config.pixelRatioCap,
                    width: stage.clientWidth,
                    height: stage.clientHeight,
                    shadows: renderer.shadowMap.enabled,
                    shadowMapSize: renderer.shadowMap.enabled ? config.shadowMapSize : 0,
                    postProcessing: postEnabled,
                    animateCarePulse: config.animateCarePulse,
                    renderCount: renderCount,
                    connectionProgress: state.connectionProgress,
                    chairReveal: state.chairReveal,
                    cameraSettled: cameraIsSettled(),
                    visualSettled: visualsAreSettled(),
                    activePanel: state.activePanel,
                    frameFocus: [state.frameFocus1, state.frameFocus2, state.frameFocus3],
                    frames: frameDiagnostics,
                    camera: {
                        fov: camera.fov,
                        position: { x: camera.position.x, y: camera.position.y, z: camera.position.z },
                        target: { x: state.cameraTarget.x, y: state.cameraTarget.y, z: state.cameraTarget.z }
                    },
                    connectionAnchors: {
                        patient: { x: patientAnchor.x, y: patientAnchor.y, z: patientAnchor.z },
                        therapist: { x: therapistAnchor.x, y: therapistAnchor.y, z: therapistAnchor.z }
                    },
                    memory: {
                        geometries: renderer.info.memory.geometries,
                        textures: renderer.info.memory.textures
                    },
                    destroyed: destroyed
                };
            }
        };
    };
})();
