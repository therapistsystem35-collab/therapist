(function () {
    'use strict';

    window.TheraLinkWorkspace = window.TheraLinkWorkspace || {};

    window.TheraLinkWorkspace.createSceneRuntime = function createSceneRuntime(options) {
        const THREE = options.THREE;
        const hero = options.hero;
        const canvas = options.canvas;
        let config = options.config;
        let colors = config.colors;

        const ownedGeometries = new Set();
        const ownedMaterials = new Set();
        const ownedTextures = new Set();
        let sceneReady = false;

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

        const renderer = new THREE.WebGLRenderer({
            canvas: canvas,
            antialias: !config.isMobile,
            alpha: true,
            powerPreference: 'high-performance'
        });

        if ('outputColorSpace' in renderer) renderer.outputColorSpace = THREE.SRGBColorSpace;
        renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, config.pixelRatioCap));
        renderer.setSize(hero.clientWidth, hero.clientHeight, false);
        renderer.toneMapping = THREE.ACESFilmicToneMapping;
        // Exposure pulled back so the ivory/greige shell reads as a warm tone instead of
        // clipping to cold flat white, and the navy darks keep their value (Phase 3 grade;
        // full key/fill/rim + AO + bloom is Phase 4).
        renderer.toneMappingExposure = config.isMobile ? 0.86 : 0.88;
        renderer.shadowMap.enabled = !config.isMobile;
        renderer.shadowMap.type = THREE.PCFSoftShadowMap;

        const scene = new THREE.Scene();
        scene.fog = new THREE.Fog(colors.ivory, 8.2, 18.4);

        const camera = new THREE.PerspectiveCamera(
            config.cameraFov,
            hero.clientWidth / hero.clientHeight,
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
            monitorPower: 0,
            chairReveal: 0,
            patientAccent: 0,
            therapistAccent: 0,
            connectionProgress: 0,
            finalGlow: 0,
            // 0 = cool/crisp (workspace/system beats), 1 = warm/soft (human-connection beats).
            // Modulates the Phase 4 key/fill/rim rig only — it does not replace it.
            temperature: 0.5,
            // Scroll-driven travel of the care-path glow highlight along its length.
            pathTravel: 0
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
            return ownTexture(new THREE.CanvasTexture(textureCanvas));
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
            return ownTexture(new THREE.CanvasTexture(glowCanvas));
        }

        function createShadowTexture() {
            const shadowCanvas = document.createElement('canvas');
            shadowCanvas.width = 128;
            shadowCanvas.height = 128;
            const context = shadowCanvas.getContext('2d');
            const gradient = context.createRadialGradient(64, 64, 12, 64, 64, 64);
            gradient.addColorStop(0, rgba(colors.navyDeep, 0.34));
            gradient.addColorStop(0.5, rgba(colors.navyDeep, 0.16));
            gradient.addColorStop(1, rgba(colors.navyDeep, 0));
            context.fillStyle = gradient;
            context.fillRect(0, 0, 128, 128);
            return ownTexture(new THREE.CanvasTexture(shadowCanvas));
        }

        function createPanelTexture(title, body, accentColor) {
            const panelCanvas = document.createElement('canvas');
            panelCanvas.width = 512;
            panelCanvas.height = 760;
            const context = panelCanvas.getContext('2d');

            context.fillStyle = rgba(colors.surface, 0.94);
            context.fillRect(0, 0, panelCanvas.width, panelCanvas.height);

            context.fillStyle = rgba(accentColor, 0.92);
            context.fillRect(24, 24, 12, panelCanvas.height - 48);

            context.fillStyle = rgba(colors.navy, 0.16);
            context.fillRect(68, 104, 220, 16);

            context.fillStyle = rgba(colors.navy, 0.9);
            context.font = '700 64px Inter';
            context.fillText(title, 68, 200);

            context.fillStyle = rgba(colors.navy, 0.68);
            context.font = '500 32px Inter';

            function wrapText(text, x, y, maxWidth, lineHeight) {
                const words = text.split(' ');
                let line = '';
                let cursorY = y;

                words.forEach(function (word) {
                    const testLine = line + word + ' ';
                    if (context.measureText(testLine).width > maxWidth && line !== '') {
                        context.fillText(line.trim(), x, cursorY);
                        line = word + ' ';
                        cursorY += lineHeight;
                    } else {
                        line = testLine;
                    }
                });

                if (line) context.fillText(line.trim(), x, cursorY);
            }

            wrapText(body, 68, 276, 360, 48);

            context.fillStyle = rgba(colors.blue, 0.92);
            context.fillRect(68, 540, 180, 20);
            context.fillStyle = rgba(colors.green, 0.78);
            context.fillRect(68, 582, 132, 18);
            context.fillStyle = rgba(colors.navy, 0.2);
            context.fillRect(68, 628, 236, 12);
            context.fillRect(68, 660, 198, 12);

            return ownTexture(new THREE.CanvasTexture(panelCanvas));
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
            return ownTexture(new THREE.CanvasTexture(certificateCanvas));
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
            context.fillText('Patient messages', 56, 312);
            context.fillText('Contact', 316, 312);
            context.fillText('Secure', 546, 312);

            context.fillStyle = rgba(colors.navy, 0.56);
            context.font = '500 16px Inter';
            context.fillText('09:00 Intake review', 56, 200);
            context.fillText('11:30 Follow-up call', 56, 226);
            context.fillText('3 active care journeys', 348, 200);
            context.fillText('2 milestones updated', 348, 226);
            context.fillText('2 unread check-ins', 56, 392);
            context.fillText('Reach out now', 338, 390);
            context.fillText('Connection protected', 546, 390);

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

        function carePathColor(t) {
            const clamped = Math.max(0, Math.min(1, t));
            for (let index = 1; index < carePathStops.length; index += 1) {
                const previous = carePathStops[index - 1];
                const current = carePathStops[index];
                if (clamped <= current.at) {
                    const span = current.at - previous.at;
                    const local = span <= 0 ? 0 : (clamped - previous.at) / span;
                    return new THREE.Color(previous.color).lerp(new THREE.Color(current.color), local);
                }
            }
            return new THREE.Color(colors.green);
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
            sphere: ownGeometry(new THREE.SphereGeometry(0.5, 24, 18)),
            cylinder: ownGeometry(new THREE.CylinderGeometry(0.5, 0.5, 1, 24)),
            plane: ownGeometry(new THREE.PlaneGeometry(1, 1)),
            ring: ownGeometry(new THREE.TorusGeometry(1, 0.036, 12, 90))
        };

        // Matte-dominant across the board: the only specular surfaces in the room are
        // the monitor glass and the care-path.
        const materials = {
            wall: standardMaterial(colors.wall, 0.96, 0.02),
            wallShade: standardMaterial(colors.wallShade, 0.95, 0.02),
            floor: standardMaterial(colors.floor, 0.94, 0.03),
            floorDark: standardMaterial(colors.floorDark, 0.92, 0.02),
            oak: standardMaterial(colors.oak, 0.86, 0.02),
            walnut: standardMaterial(colors.walnut, 0.84, 0.02),
            metal: standardMaterial(colors.metal, 0.82, 0.08),
            patientFabric: standardMaterial(colors.patientFabric, 0.94, 0.02),
            therapistFabric: standardMaterial(colors.therapistFabric, 0.92, 0.02),
            therapistDark: standardMaterial(colors.therapistDark, 0.9, 0.02),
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
            blueGlow: ownMaterial(new THREE.MeshBasicMaterial({
                map: createGlowTexture(colors.blue),
                transparent: true,
                opacity: 0.5,
                depthWrite: false
            })),
            greenGlow: ownMaterial(new THREE.MeshBasicMaterial({
                map: createGlowTexture(colors.green),
                transparent: true,
                opacity: 0.5,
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
            addMesh(parent, geometries.box, materials.floor, { x: 1.6, y: -0.06, z: 0 }, { x: config.layout.roomWidth, y: 0.12, z: config.layout.roomDepth });
            addMesh(parent, geometries.box, materials.floorDark, { x: 1.68, y: -0.01, z: -0.06 }, { x: 4.1, y: 0.02, z: 2.32 });
            addMesh(parent, geometries.box, materials.wall, { x: 1.62, y: 2.46, z: -3.42 }, { x: config.layout.roomWidth, y: config.layout.roomHeight, z: 0.16 });
            addMesh(parent, geometries.box, materials.wallShade, { x: 6.1, y: 2.42, z: -0.1 }, { x: 0.16, y: config.layout.roomHeight, z: config.layout.roomDepth });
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
            addMesh(
                parent,
                geometries.plane,
                ownMaterial(new THREE.MeshStandardMaterial({
                    map: createGradientTexture([
                        { at: 0, color: rgba(colors.blue, 0.2) },
                        { at: 0.55, color: rgba(colors.green, 0.14) },
                        { at: 1, color: rgba(colors.surface, 0.96) }
                    ], 256, 320, true),
                    roughness: 0.9,
                    metalness: 0.02
                })),
                { x: 4.72, y: 2.4, z: -3.34 },
                { x: 1.05, y: 1.36, z: 1 }
            );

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
            for (let index = 0; index < 5; index += 1) {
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
        addHazePlane({ x: 2.1, y: 2.7, z: -3.44 }, 9.2, 0.16);
        addHazePlane({ x: 4.6, y: 2.4, z: -1.4 }, 6.0, 0.09);

        const ambientLight = new THREE.HemisphereLight(0xffffff, colors.wallShade, 0.64);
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
            sunLight.shadow.mapSize.width = 1024;
            sunLight.shadow.mapSize.height = 1024;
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
        addShadow(root, { x: 2.4, y: 0.014, z: -0.08 }, { x: 3.08, y: 1.8, z: 1 }, 0.28);

        const monitorCanvas = document.createElement('canvas');
        monitorCanvas.width = 768;
        monitorCanvas.height = 480;
        const monitorContext = monitorCanvas.getContext('2d');
        const screenTexture = ownTexture(new THREE.CanvasTexture(monitorCanvas));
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
            // Angled to clearly address the therapist chair across the room (care-relationship beat)
            const group = addGroup(parent, { x: 0.92, y: 0, z: 1.18 }, { x: 0, y: 1.5, z: 0 });

            // Four tapered walnut legs — tops sit flush under the seat (y≈0.34)
            [[-0.32, 0.34], [0.32, 0.34], [-0.32, -0.30], [0.32, -0.30]].forEach(function (p) {
                addMesh(group, geometries.box, materials.walnut, { x: p[0], y: 0.17, z: p[1] }, { x: 0.07, y: 0.34, z: 0.07 });
            });

            // Seat cushion — bottom at y≈0.35, rests naturally on legs
            addMesh(group, geometries.box, materials.patientFabric, { x: 0, y: 0.44, z: 0.04 }, { x: 0.82, y: 0.16, z: 0.86 });

            // Backrest — taller with gentle recline
            addMesh(group, geometries.box, materials.patientFabric, { x: 0, y: 1.0, z: -0.22 }, { x: 0.74, y: 0.82, z: 0.16 }, { x: -0.14, y: 0, z: 0 });

            // Armrests (horizontal pads)
            addMesh(group, geometries.box, materials.patientFabric, { x: -0.46, y: 0.62, z: 0.06 }, { x: 0.1, y: 0.08, z: 0.74 });
            addMesh(group, geometries.box, materials.patientFabric, { x:  0.46, y: 0.62, z: 0.06 }, { x: 0.1, y: 0.08, z: 0.74 });

            // Armrest vertical supports
            addMesh(group, geometries.box, materials.walnut, { x: -0.46, y: 0.36, z: 0.06 }, { x: 0.06, y: 0.40, z: 0.06 });
            addMesh(group, geometries.box, materials.walnut, { x:  0.46, y: 0.36, z: 0.06 }, { x: 0.06, y: 0.40, z: 0.06 });

            addShadow(parent, { x: 0.92, y: 0.012, z: 1.16 }, { x: 1.34, y: 1.08, z: 1 }, 0.22);
            return group;
        }

        function createTherapistChair(parent) {
            // Turned toward the patient chair so the two clearly face each other
            const group = addGroup(parent, { x: 3.14, y: 0, z: 0.5 }, { x: 0, y: -1.15, z: 0 });

            // 5-star base — five radiating arms with castors at their tips
            for (let si = 0; si < 5; si++) {
                const angle = (si / 5) * Math.PI * 2;
                addMesh(group, geometries.box, materials.metal,
                    { x: Math.cos(angle) * 0.32, y: 0.03, z: Math.sin(angle) * 0.32 },
                    { x: 0.06, y: 0.05, z: 0.60 },
                    { x: 0, y: -angle, z: 0 }
                );
                addMesh(group, geometries.cylinder, materials.navyDeep,
                    { x: Math.cos(angle) * 0.60, y: 0.04, z: Math.sin(angle) * 0.60 },
                    { x: 0.07, y: 0.04, z: 0.07 },
                    { x: Math.PI / 2, y: 0, z: 0 }
                );
            }

            // Central gas-lift post — top at y≈0.54, seat bottom at y≈0.49
            addMesh(group, geometries.cylinder, materials.metal, { x: 0, y: 0.27, z: 0 }, { x: 0.08, y: 0.54, z: 0.08 });

            // Seat cushion
            addMesh(group, geometries.box, materials.therapistFabric, { x: 0, y: 0.56, z: 0.04 }, { x: 0.92, y: 0.14, z: 0.92 });

            // Lumbar support bulge
            addMesh(group, geometries.box, materials.therapistFabric, { x: 0, y: 0.78, z: -0.20 }, { x: 0.72, y: 0.20, z: 0.10 }, { x: -0.10, y: 0, z: 0 });

            // Tall backrest
            addMesh(group, geometries.box, materials.therapistDark, { x: 0, y: 1.18, z: -0.26 }, { x: 0.82, y: 1.06, z: 0.18 }, { x: -0.10, y: 0, z: 0 });

            // Flat horizontal armrests (no tilt)
            addMesh(group, geometries.box, materials.therapistDark, { x: -0.54, y: 0.74, z: 0.12 }, { x: 0.08, y: 0.05, z: 0.60 });
            addMesh(group, geometries.box, materials.therapistDark, { x:  0.54, y: 0.74, z: 0.12 }, { x: 0.08, y: 0.05, z: 0.60 });

            // Armrest vertical supports
            addMesh(group, geometries.box, materials.metal, { x: -0.54, y: 0.52, z: 0.14 }, { x: 0.05, y: 0.38, z: 0.05 });
            addMesh(group, geometries.box, materials.metal, { x:  0.54, y: 0.52, z: 0.14 }, { x: 0.05, y: 0.38, z: 0.05 });

            addShadow(parent, { x: 3.12, y: 0.012, z: 0.48 }, { x: 1.44, y: 1.20, z: 1 }, 0.26);
            return group;
        }

        const patientChair = createPatientChair(root);
        const therapistChair = createTherapistChair(root);

        const patientGlow = addMesh(root, geometries.plane, ownMaterial(materials.blueGlow.clone()), { x: 0.7, y: 0.82, z: 1.08 }, { x: 1.36, y: 1.16, z: 1 }, { x: 0, y: Math.PI / 4, z: 0 });
        const therapistGlow = addMesh(root, geometries.plane, ownMaterial(materials.greenGlow.clone()), { x: 3.42, y: 1.12, z: 0.64 }, { x: 1.6, y: 1.46, z: 1 }, { x: 0, y: -Math.PI / 3, z: 0 });

        const patientLight = new THREE.PointLight(colors.blue, 0.08, 4.8, 2);
        patientLight.position.set(config.layout.rootX + 0.74, 1.02, 1.08);
        scene.add(patientLight);

        const therapistLight = new THREE.PointLight(colors.green, 0.08, 5.1, 2);
        therapistLight.position.set(config.layout.rootX + 3.4, 1.32, 0.58);
        scene.add(therapistLight);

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

        const plantGroup = addGroup(root, { x: -1.95, y: 0, z: 1.62 });
        addMesh(plantGroup, geometries.cylinder, materials.walnut, { x: 0, y: 0.13, z: 0 }, { x: 0.17, y: 0.26, z: 0.17 });
        addMesh(plantGroup, geometries.cylinder, materials.navyDeep, { x: 0, y: 0.27, z: 0 }, { x: 0.145, y: 0.03, z: 0.145 });
        for (let index = 0; index < 7; index += 1) {
            const leafMaterial = ownMaterial(new THREE.MeshStandardMaterial({
                color: colors.leaf,
                roughness: 0.88,
                metalness: 0.02
            }));
            addMesh(
                plantGroup,
                geometries.sphere,
                leafMaterial,
                {
                    x: Math.cos(index * 0.9) * 0.1,
                    y: 0.34 + index * 0.05,
                    z: Math.sin(index * 1.05) * 0.09
                },
                { x: 0.3, y: 0.12, z: 0.2 },
                { x: 0.16, y: index * 0.5, z: index * 0.07 }
            );
        }
        addShadow(root, { x: -1.95, y: 0.012, z: 1.6 }, { x: 0.78, y: 0.68, z: 1 }, 0.18);

        function createTreatmentPlinth(parent) {
            const group = addGroup(parent, { x: 0.55, y: 0, z: -1.55 }, { x: 0, y: 0.35, z: 0 });

            [[-0.82, -0.24], [0.82, -0.24], [-0.82, 0.24], [0.82, 0.24]].forEach(function (p) {
                addMesh(group, geometries.box, materials.navy, { x: p[0], y: 0.3, z: p[1] }, { x: 0.09, y: 0.6, z: 0.09 });
            });

            addMesh(group, geometries.box, materials.navy, { x: 0, y: 0.18, z: 0 }, { x: 1.66, y: 0.05, z: 0.46 });
            addMesh(group, geometries.box, materials.navy, { x: 0, y: 0.6, z: 0 }, { x: 1.98, y: 0.09, z: 0.68 });

            addMesh(group, geometries.box, materials.patientFabric, { x: -0.26, y: 0.72, z: 0 }, { x: 1.46, y: 0.16, z: 0.66 });
            addMesh(group, geometries.box, materials.patientFabric, { x: 0.78, y: 0.82, z: 0 }, { x: 0.62, y: 0.15, z: 0.66 }, { x: 0, y: 0, z: 0.34 });

            const paperMaterial = standardMaterial(colors.surface, 0.9, 0.02);
            addMesh(group, geometries.cylinder, paperMaterial, { x: 1.04, y: 1.02, z: 0 }, { x: 0.07, y: 0.56, z: 0.07 }, { x: Math.PI / 2, y: 0, z: 0 });
            addMesh(group, geometries.box, paperMaterial, { x: -0.3, y: 0.81, z: 0 }, { x: 1.34, y: 0.012, z: 0.5 });
            addMesh(group, geometries.box, paperMaterial, { x: -0.72, y: 0.83, z: 0 }, { x: 0.34, y: 0.07, z: 0.44 });

            addShadow(group, { x: 0, y: 0.012, z: 0 }, { x: 2.5, y: 1.05, z: 1 }, 0.26);
            return group;
        }

        createTreatmentPlinth(root);

        addMesh(root, geometries.sphere, standardMaterial(colors.slate, 0.88, 0.02), { x: -1.85, y: 0.29, z: 0.35 }, { x: 0.58, y: 0.58, z: 0.58 });
        addShadow(root, { x: -1.85, y: 0.013, z: 0.35 }, { x: 0.68, y: 0.58, z: 1 }, 0.2);

        addMesh(root, geometries.cylinder, standardMaterial(colors.paleBlue, 0.9, 0.02), { x: -1.52, y: 0.115, z: 1.28 }, { x: 0.23, y: 0.76, z: 0.23 }, { x: 0, y: 0.5, z: Math.PI / 2 });
        addShadow(root, { x: -1.52, y: 0.012, z: 1.28 }, { x: 0.92, y: 0.4, z: 1 }, 0.18);

        function createPanel(position, accent, title, body) {
            // Wall-mounted framed panel: solid navy frame + matte face, no floating-paper look.
            // Accent is painted matte, never emissive — the care-path stays the only jewel.
            const group = addGroup(root, { x: position, y: 2.08, z: -3.3 });
            const frame = addMesh(group, geometries.box, materials.navyDeep, { x: 0, y: 0, z: 0 }, { x: 0.94, y: 1.44, z: 0.05 });
            const accentLine = addMesh(group, geometries.box, ownMaterial(new THREE.MeshStandardMaterial({
                color: accent,
                roughness: 0.9,
                metalness: 0.02,
                transparent: true,
                opacity: 0.82
            })), { x: -0.36, y: 0, z: 0.036 }, { x: 0.035, y: 1.24, z: 0.012 });
            const panelTexture = createPanelTexture(title, body, accent);
            const face = addMesh(group, geometries.plane, ownMaterial(new THREE.MeshStandardMaterial({
                map: panelTexture,
                roughness: 0.58,
                metalness: 0,
                transparent: false
            })), { x: 0, y: 0, z: 0.032 }, { x: 0.84, y: 1.32, z: 1 });
            return {
                group: group,
                frame: frame,
                accentLine: accentLine,
                face: face
            };
        }

        const panels = [
            createPanel(1.02, colors.blue, 'Connect', 'Stay close to the people who matter.'),
            createPanel(2.22, colors.green, 'Organize', 'Keep sessions, messages, and care information together.'),
            createPanel(3.42, colors.blue, 'Support', 'Move forward with a clearer care journey.')
        ];

        // Care-path route in root-local space (same frame as chairs/desk/panels — not world).
        // root is already offset by config.layout.rootX; do not bake rootX into these anchors.
        // Raised so it arcs above desk/chair/plinth silhouettes and can stay depth-tested —
        // it occludes correctly behind nearer furniture. Endpoints still dip toward each chair
        // so the path reads as physically linking the two people.
        const panelAnchor = new THREE.Vector3(2.32, 2.12, -2.86);
        const patientAnchor = new THREE.Vector3(0.84, 1.34, 1.04);
        const monitorAnchor = new THREE.Vector3(2.44, 1.94, -0.2);
        const therapistAnchor = new THREE.Vector3(3.22, 1.56, 0.5);
        const connectionCurve = new THREE.CatmullRomCurve3([
            patientAnchor,
            new THREE.Vector3(1.46, 1.9, 0.56),
            monitorAnchor,
            new THREE.Vector3(2.94, 1.9, -0.04),
            therapistAnchor,
            new THREE.Vector3(2.86, 2.0, -1.08),
            panelAnchor
        ]);
        const connectionPoints = connectionCurve.getPoints(180);
        const connectionGeometry = ownGeometry(new THREE.BufferGeometry().setFromPoints(connectionPoints));
        const lineColors = [];
        for (let index = 0; index < connectionPoints.length; index += 1) {
            const color = carePathColor(index / (connectionPoints.length - 1));
            lineColors.push(color.r, color.g, color.b);
        }
        connectionGeometry.setAttribute('color', new THREE.Float32BufferAttribute(lineColors, 3));
        connectionGeometry.setDrawRange(0, 0);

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
            ownGeometry(new THREE.TubeGeometry(connectionCurve, 160, config.isMobile ? 0.032 : 0.04, 12, false)),
            materials.ribbon,
            { x: 0, y: 0, z: 0 }
        );
        connectionTube.renderOrder = 5;

        const connectionPulse = addMesh(root, geometries.sphere, ownMaterial(new THREE.MeshBasicMaterial({
            color: colors.blue,
            transparent: true,
            opacity: 0.9
        })), patientAnchor, { x: 0.08, y: 0.08, z: 0.08 });
        const patientEndpointGlow = addMesh(root, geometries.plane, ownMaterial(materials.blueGlow.clone()), patientAnchor, { x: 0.7, y: 0.7, z: 1 });
        const therapistEndpointGlow = addMesh(root, geometries.plane, ownMaterial(materials.greenGlow.clone()), therapistAnchor, { x: 0.72, y: 0.72, z: 1 });
        const connectionRing = addMesh(root, geometries.ring, ownMaterial(new THREE.MeshBasicMaterial({
            color: colors.green,
            transparent: true,
            opacity: 0,
            depthWrite: false
        })), { x: 2.42, y: 1.58, z: -0.28 }, { x: 0.34, y: 0.34, z: 0.34 }, { x: Math.PI / 2, y: 0, z: 0 });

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
            patientEndpointGlow, therapistEndpointGlow, connectionRing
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
            if (postEnabled || config.isMobile || config.isTablet) return;
            if (!passes || !passes.EffectComposer) return;
            // QA / low-tier escape hatch: ?nopost forces the direct-render path.
            if (typeof window !== 'undefined' && window.location
                && /[?&]nopost\b/.test(window.location.search)) return;
            try {
                const w = hero.clientWidth;
                const h = hero.clientHeight;

                // Bloom-only pass: render the care-path layer on black, bloom it, keep off-screen.
                bloomComposer = new passes.EffectComposer(renderer);
                bloomComposer.renderToScreen = false;
                bloomComposer.addPass(new passes.RenderPass(scene, camera));
                bloomPass = new passes.UnrealBloomPass(new THREE.Vector2(w, h), 0.55, 0.6, 0.0);
                bloomComposer.addPass(bloomPass);

                // Final chain: beauty → SAO → additive care-path bloom → vignette → tone-map/sRGB.
                finalComposer = new passes.EffectComposer(renderer);
                finalComposer.addPass(new passes.RenderPass(scene, camera));

                // AO at half resolution (blurred anyway) to keep the pass cheap on mid GPUs.
                saoPass = new passes.SAOPass(scene, camera, new THREE.Vector2(Math.round(w * 0.5), Math.round(h * 0.5)));
                saoPass.params.saoIntensity = 0.035;
                saoPass.params.saoScale = 8;
                saoPass.params.saoKernelRadius = 42;
                saoPass.params.saoBias = 0.4;
                saoPass.params.saoBlur = true;
                saoPass.params.saoBlurRadius = 6;
                finalComposer.addPass(saoPass);

                const mixPass = new passes.ShaderPass(bloomMixShader, 'tDiffuse');
                mixPass.uniforms.bloomTexture.value = bloomComposer.renderTarget2.texture;
                finalComposer.addPass(mixPass);

                finalComposer.addPass(new passes.ShaderPass(vignetteShader, 'tDiffuse'));
                finalComposer.addPass(new passes.OutputPass());

                postEnabled = true;
            } catch (error) {
                postEnabled = false;
                bloomComposer = null;
                finalComposer = null;
                if (window.console && window.console.warn) {
                    window.console.warn('[TheraLink] post-processing unavailable, using direct render:', error);
                }
            }
        }

        function renderFrame() {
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
            const w = hero.clientWidth;
            const h = hero.clientHeight;
            bloomComposer.setSize(w, h);
            finalComposer.setSize(w, h);
        }

        const dampedPos = new THREE.Vector3(state.cameraPos.x, state.cameraPos.y, state.cameraPos.z);
        const dampedTarget = new THREE.Vector3(state.cameraTarget.x, state.cameraTarget.y, state.cameraTarget.z);
        const scrubPos = new THREE.Vector3();
        const scrubLook = new THREE.Vector3();

        // Snap dampers to the scrubbed keyframe immediately (band-change rebuild, initial sync).
        // Without this, a fresh runtime starts damping from config.camera.start and lerps toward
        // the mid-timeline pose — a visible camera snap/jank after resize.
        function snapCamera() {
            dampedPos.set(state.cameraPos.x, state.cameraPos.y, state.cameraPos.z);
            dampedTarget.set(state.cameraTarget.x, state.cameraTarget.y, state.cameraTarget.z);
            camera.position.copy(dampedPos);
            camera.lookAt(dampedTarget);
        }

        function setCamera() {
            // Camera damping (no smooth-scroll dependency): lerp the rendered camera toward the
            // scrubbed keyframe each frame so moves carry weight and raw scroll jitter is filtered.
            // It keeps easing for a few frames after scroll stops — that settle is intended, not jank.
            const damp = config.isMobile ? 0.16 : 0.11;
            scrubPos.set(state.cameraPos.x, state.cameraPos.y, state.cameraPos.z);
            scrubLook.set(state.cameraTarget.x, state.cameraTarget.y, state.cameraTarget.z);
            dampedPos.lerp(scrubPos, damp);
            dampedTarget.lerp(scrubLook, damp);
            camera.position.copy(dampedPos);
            camera.lookAt(dampedTarget);
        }

        function updatePanels() {
            [state.panel1, state.panel2, state.panel3].forEach(function (value, index) {
                const panel = panels[index];
                panel.group.position.z = -3.3 + value * 0.16;
                panel.group.position.y = 2.08 + value * 0.03;
                panel.accentLine.material.opacity = 0.22 + value * 0.7;
            });
        }

        function updateMonitor() {
            updateMonitorTexture(state.monitorPower);
            screenMaterial.emissiveIntensity = state.monitorPower * 0.82;
            monitorLight.intensity = 0.08 + state.monitorPower * 0.95;
            deskReflection.material.opacity = state.monitorPower * 0.28;
        }

        function updateChairs(time) {
            const chairOffset = 1 - state.chairReveal;
            therapistChair.position.x = 3.14 + chairOffset * 0.38;
            therapistChair.position.z = 0.5 + chairOffset * 0.22;
            therapistChair.position.y = chairOffset * 0.05;
            therapistChair.rotation.y = -1.15 - chairOffset * 0.08;
            therapistChair.scale.setScalar(0.94 + state.chairReveal * 0.08);

            patientGlow.material.opacity = 0.06 + state.patientAccent * 0.18 + Math.sin(time * 1.32) * 0.012;
            therapistGlow.material.opacity = 0.05 + state.therapistAccent * 0.2 + Math.sin(time * 1.24 + 0.4) * 0.012;
            patientLight.intensity = 0.06 + state.patientAccent * 0.42 + state.connectionProgress * 0.14;
            therapistLight.intensity = 0.06 + state.therapistAccent * 0.48 + state.connectionProgress * 0.16;
        }

        function updateConnection(time) {
            const progress = state.connectionProgress;
            const drawCount = Math.max(0, Math.floor(connectionPoints.length * progress));
            connectionLine.geometry.setDrawRange(0, drawCount);
            // Tier-aware opacity: on the desktop composer path the selective-bloom pass lifts the
            // care-path into a glow, so it's kept pulled down to avoid clipping to a white smear;
            // on the tablet/mobile direct-render path there's no bloom, so it holds the fuller
            // Phase-3 matte presence to stay the readable jewel.
            const tubeGain = postEnabled ? 0.42 : 0.58;
            const lineCap = postEnabled ? 0.78 : 0.92;
            connectionLine.material.opacity = Math.min(lineCap, progress * (lineCap + 0.02));
            connectionTube.material.opacity = progress * tubeGain + state.finalGlow * 0.1;

            // The glow node travels along the path's length with scroll (state.pathTravel), taking
            // the local care-path colour as it goes; it only shows once the path has been drawn.
            const travel = Math.max(progress, state.pathTravel);
            const travelAt = Math.min(0.99, travel * 0.99);
            const pulsePoint = connectionCurve.getPoint(travelAt);
            connectionPulse.position.copy(pulsePoint);
            connectionPulse.material.color.copy(carePathColor(travelAt));
            connectionPulse.scale.setScalar(0.08 + progress * 0.05 + Math.sin(time * 2.1) * 0.004);
            connectionPulse.material.opacity = 0.4 + progress * 0.46;

            patientEndpointGlow.material.opacity = 0.18 + progress * 0.22;
            therapistEndpointGlow.material.opacity = 0.16 + progress * 0.26;
            connectionRing.material.opacity = state.finalGlow * 0.42;
            connectionRing.rotation.z = time * 0.26;
            connectionRing.scale.setScalar(0.32 + state.finalGlow * 0.08);
        }

        function updateEnvironment(time) {
            architecture.windowGlow.material.opacity = 0.34 + state.roomIntro * 0.1 + state.finalGlow * 0.06;

            lampHalo.material.opacity = 0.16 + state.monitorPower * 0.08 + Math.sin(time * 1.08) * 0.01;
            lampLight.intensity = 0.68 + state.finalGlow * 0.14;
            // Softer hemisphere fill keeps the shell off the cold-white ceiling and lets the
            // navy anchors read as true darks; the directional key carries the modelling.
            ambientLight.intensity = 0.64 + state.finalGlow * 0.12;
            sunLight.intensity = 0.92 + state.finalGlow * 0.16;

            // Per-chapter light temperature: shift the existing key/fill colours only. Warm beats
            // soften the key toward amber; workspace/system beats crisp it toward cool-neutral.
            const temp = state.temperature;
            sunLight.color.copy(keyCoolColor).lerp(keyWarmColor, temp);
            fillLight.color.copy(fillCoolColor).lerp(fillWarmColor, temp);

            root.rotation.y = Math.sin(time * 0.08) * 0.008;
            plantGroup.rotation.y = Math.sin(time * 0.45) * 0.03;
        }

        function update() {
            const time = clock.getElapsedTime();
            setCamera();
            updatePanels();
            updateMonitor();
            updateChairs(time);
            updateConnection(time);
            updateEnvironment(time);
            renderFrame();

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
            camera.aspect = hero.clientWidth / hero.clientHeight;
            camera.fov = config.cameraFov;
            camera.updateProjectionMatrix();
            renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, config.pixelRatioCap));
            renderer.setSize(hero.clientWidth, hero.clientHeight, false);
            resizePost();
        }

        function destroy() {
            renderer.dispose();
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
            enablePostProcessing: enablePostProcessing
        };
    };
})();
