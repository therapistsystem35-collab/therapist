(function () {
    'use strict';

    window.TheraLinkWorkspace = window.TheraLinkWorkspace || {};

    window.TheraLinkWorkspace.createHomepageConfig = function createHomepageConfig(viewportWidth) {
        const isMobile = viewportWidth < 768;
        const isTablet = viewportWidth >= 768 && viewportWidth < 1120;

        // Desktop/tablet examine the wall as a physical composition. The camera stays far enough
        // back to retain all three frames and some room context; each selected frame supplies the
        // remaining emphasis by pulling away from the wall. Mobile keeps a calm opening → reveal
        // move and exposes the destinations as normal HTML below the cinematic.
        const camera = isMobile
            ? {
                start: { pos: { x: -2.5, y: 2.45, z: 6.3 }, target: { x: 1.05, y: 1.45, z: 0.05 } },
                frame1: { pos: { x: -0.35, y: 2.34, z: 4.75 }, target: { x: 1.92, y: 2.08, z: -3.2 } },
                frame2: { pos: { x: 1.0, y: 2.3, z: 4.6 }, target: { x: 3.12, y: 2.08, z: -3.2 } },
                frame3: { pos: { x: 2.4, y: 2.3, z: 4.5 }, target: { x: 4.32, y: 2.08, z: -3.2 } },
                reveal: { pos: { x: -2.66, y: 2.64, z: 6.76 }, target: { x: 1.2, y: 1.48, z: 0.06 } }
            }
            : isTablet
                ? {
                    start: { pos: { x: -3.18, y: 2.42, z: 6.66 }, target: { x: 1.16, y: 1.48, z: 0.02 } },
                    frame1: { pos: { x: 2.50, y: 2.22, z: 1.20 }, target: { x: 2.50, y: 2.08, z: -3.3 } },
                    frame2: { pos: { x: 3.30, y: 2.22, z: 1.20 }, target: { x: 3.30, y: 2.08, z: -3.3 } },
                    frame3: { pos: { x: 4.10, y: 2.22, z: 1.20 }, target: { x: 4.10, y: 2.08, z: -3.3 } },
                    reveal: { pos: { x: -3.24, y: 2.62, z: 6.9 }, target: { x: 1.28, y: 1.47, z: 0.08 } }
                }
                : {
                    start: { pos: { x: -3.52, y: 2.48, z: 6.84 }, target: { x: 1.22, y: 1.5, z: -0.04 } },
                    frame1: { pos: { x: 2.50, y: 2.22, z: 1.40 }, target: { x: 2.50, y: 2.08, z: -3.3 } },
                    frame2: { pos: { x: 3.30, y: 2.22, z: 1.40 }, target: { x: 3.30, y: 2.08, z: -3.3 } },
                    frame3: { pos: { x: 4.10, y: 2.22, z: 1.40 }, target: { x: 4.10, y: 2.08, z: -3.3 } },
                    reveal: { pos: { x: -3.58, y: 2.68, z: 7.05 }, target: { x: 1.32, y: 1.48, z: 0.06 } }
                };

        // Desktop/tablet run the five-beat physical frame-inspection map; mobile runs a two-beat
        // calm move (opening → reveal) and keeps destinations in normal HTML below the scene.
        const phases = isMobile
            ? [
                { key: 'enter', start: 0, end: 0.5 },
                { key: 'reveal', start: 0.5, end: 1 }
            ]
            : [
                { key: 'enter', start: 0, end: 0.14 },
                { key: 'frame1', start: 0.14, end: 0.36 },
                { key: 'frame2', start: 0.36, end: 0.58 },
                { key: 'frame3', start: 0.58, end: 0.8 },
                { key: 'reveal', start: 0.8, end: 1 }
            ];

        return {
            isMobile: isMobile,
            isTablet: isTablet,
            pixelRatioCap: isMobile ? 1.2 : (isTablet ? 1.35 : 1.5),
            cameraFov: isMobile ? 47 : (isTablet ? 42 : 39),
            scrollLength: isMobile ? '+=320%' : (isTablet ? '+=520%' : '+=580%'),
            framePullDistance: isMobile ? 0 : 0.62,
            frameActiveScale: 1.075,
            camera: camera,
            phases: phases,
            layout: {
                rootX: isMobile ? 0.9 : 1.08,
                roomWidth: isMobile ? 7.5 : (isTablet ? 8.8 : 9.2),
                roomDepth: isMobile ? 6.1 : (isTablet ? 6.8 : 7.2),
                roomHeight: isMobile ? 4.7 : 5.0
            },
            colors: {
                // Care-path gradient — the only saturated, emissive element in the room.
                blue: 0x207FBF,
                blueDeep: 0x0284C7,
                blueDeeper: 0x0369A1,
                green: 0x4CAF93,
                // Anchor navy — every dark element in the room resolves to one of these two.
                navy: 0x1F2A37,
                navyDeep: 0x0F172A,
                neutral: 0x6B7280,
                // Room shell: walls sit exactly on the ivory anchor; floor and shade steps
                // are warmed off it into greige so the room reads warm, never cold grey.
                ivory: 0xEBF5EE,
                wall: 0xEBF5EE,
                wallShade: 0xDEE3DA,
                floor: 0xD3CBBD,
                surface: 0xFFFFFF,
                paleBlue: 0xE3EDF1,
                paleGreen: 0xE4F0EA,
                softGray: 0xD5E0DA,
                oak: 0xB78961,
                walnut: 0x8B6548,
                metal: 0x9AA7AB,
                patientFabric: 0xE0E8E4,
                therapistFabric: 0xA8B5B4,
                therapistDark: 0x6E7D80,
                // Matte seated-figure tones — clothing (cool, on-token) + muted, low-chroma skin so
                // the head/hands read as a person without adding a second saturated element.
                avatarPatient: 0x8A97A0,
                avatarTherapist: 0x64757F,
                avatarSkin: 0xC2A891,
                avatarSkinDeep: 0xAD9077,
                skirting: 0xCBD3CA,
                glass: 0xF7FCFF,
                lamp: 0xF1D7B8,
                leaf: 0x6EA88C,
                slate: 0x55697A
            }
        };
    };
})();
