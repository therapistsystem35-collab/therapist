(function () {
    'use strict';

    window.TheraLinkWorkspace = window.TheraLinkWorkspace || {};

    window.TheraLinkWorkspace.createHomepageConfig = function createHomepageConfig(viewportWidth, requestedTier, viewportHeight, deviceProfile) {
        const viewportTier = viewportWidth < 768 ? 'mobile' : (viewportWidth < 1120 ? 'tablet' : 'desktop');
        const qualityTier = ['desktop', 'tablet', 'mobile'].includes(requestedTier)
            ? requestedTier
            : viewportTier;
        const isMobile = qualityTier === 'mobile';
        const isTablet = qualityTier === 'tablet';
        const isPortraitTablet = isTablet && Number(viewportHeight || 0) > viewportWidth;
        const tabletFrameCameraZ = isPortraitTablet ? 0.30 : 0.75;
        const isConstrained = !!(deviceProfile && deviceProfile.constrained);
        const geometryDetail = isMobile
            ? { sphereWidth: 12, sphereHeight: 8, cylinder: 12, ringTube: 8, ring: 40 }
            : isTablet
                ? { sphereWidth: 16, sphereHeight: 12, cylinder: 16, ringTube: 10, ring: 64 }
                : { sphereWidth: 24, sphereHeight: 18, cylinder: 24, ringTube: 12, ring: 90 };

        // Phones and tablets use dedicated, moderate-lens compositions. Each frame camera moves
        // toward the physical board instead of widening the lens until the clinic becomes a
        // miniature overview. Desktop values remain the approved cinematic baseline.
        const camera = isMobile
            ? {
                start: { pos: { x: -1.25, y: 2.34, z: 5.35 }, target: { x: 2.05, y: 1.45, z: -0.45 } },
                frame1: { pos: { x: 1.92, y: 2.40, z: 0.65 }, target: { x: 1.92, y: 2.08, z: -2.86 } },
                frame2: { pos: { x: 3.12, y: 2.40, z: 0.65 }, target: { x: 3.12, y: 2.08, z: -2.86 } },
                frame3: { pos: { x: 4.32, y: 2.40, z: 0.65 }, target: { x: 4.32, y: 2.08, z: -2.86 } },
                reveal: { pos: { x: -1.10, y: 2.38, z: 5.18 }, target: { x: 2.88, y: 1.18, z: 0.88 } }
            }
            : isTablet
                ? {
                    start: { pos: { x: -2.25, y: 2.45, z: 5.90 }, target: { x: 2.0, y: 1.5, z: -0.25 } },
                    frame1: { pos: { x: 2.10, y: 2.22, z: tabletFrameCameraZ }, target: { x: 2.10, y: 2.08, z: -3.0 } },
                    frame2: { pos: { x: 3.30, y: 2.22, z: tabletFrameCameraZ }, target: { x: 3.30, y: 2.08, z: -3.0 } },
                    frame3: { pos: { x: 4.50, y: 2.22, z: tabletFrameCameraZ }, target: { x: 4.50, y: 2.08, z: -3.0 } },
                    reveal: { pos: { x: -1.10, y: 2.42, z: 5.35 }, target: { x: 3.0, y: 1.2, z: 0.88 } }
                }
                : {
                    start: { pos: { x: -3.52, y: 2.48, z: 6.84 }, target: { x: 1.22, y: 1.5, z: -0.04 } },
                    frame1: { pos: { x: 2.50, y: 2.22, z: 1.40 }, target: { x: 2.50, y: 2.08, z: -3.3 } },
                    frame2: { pos: { x: 3.30, y: 2.22, z: 1.40 }, target: { x: 3.30, y: 2.08, z: -3.3 } },
                    frame3: { pos: { x: 4.10, y: 2.22, z: 1.40 }, target: { x: 4.10, y: 2.08, z: -3.3 } },
                    reveal: { pos: { x: -3.58, y: 2.68, z: 7.05 }, target: { x: 1.32, y: 1.48, z: 0.06 } }
                };

        const phases = isMobile || isTablet
            ? [
                { key: 'enter', start: 0, end: 0.13 },
                { key: 'frame1', start: 0.13, end: 0.34 },
                { key: 'frame2', start: 0.34, end: 0.55 },
                { key: 'frame3', start: 0.55, end: 0.77 },
                { key: 'reveal', start: 0.77, end: 1 }
            ]
            : [
                { key: 'enter', start: 0, end: 0.14 },
                { key: 'frame1', start: 0.14, end: 0.36 },
                { key: 'frame2', start: 0.36, end: 0.58 },
                { key: 'frame3', start: 0.58, end: 0.8 },
                { key: 'reveal', start: 0.8, end: 1 }
            ];

        return {
            qualityTier: qualityTier,
            isMobile: isMobile,
            isTablet: isTablet,
            pixelRatioCap: isMobile
                ? (isConstrained ? 1 : 1.35)
                : (isTablet ? (isConstrained ? 1.2 : 1.5) : 1.75),
            cameraFov: isMobile ? 44 : (isTablet ? (isPortraitTablet ? 42 : 40) : 39),
            scrollLength: isMobile ? '+=460%' : (isTablet ? '+=420%' : '+=580%'),
            scrollTrackHeight: isMobile ? '560svh' : (isTablet ? '520svh' : null),
            usesStickyTrack: isMobile || isTablet,
            framePullDistance: isMobile ? 0.66 : 0.62,
            frameActiveScale: isMobile ? 1.08 : 1.075,
            antialias: !isMobile,
            alpha: !isMobile,
            powerPreference: isMobile || isTablet ? 'low-power' : 'high-performance',
            shadows: !isMobile,
            shadowMapSize: isTablet ? 512 : 1024,
            postProcessing: qualityTier === 'desktop',
            geometryDetail: geometryDetail,
            decorationBookCount: isMobile ? 2 : (isTablet ? 3 : 5),
            hazePlaneCount: isMobile ? 1 : 2,
            animateCarePulse: qualityTier === 'desktop',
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
                blueDeep: 0x207FBF,
                blueDeeper: 0x1B6EA5,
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
                therapistCoat: 0xE7EEEB,
                therapistCoatShadow: 0xCDD9D5,
                therapistScrub: 0x5F7880,
                // Matte seated-figure tones — clothing (cool, on-token) + muted, low-chroma skin so
                // the head/hands read as a person without adding a second saturated element.
                avatarPatient: 0x8A97A0,
                avatarTherapist: 0x64757F,
                avatarSkin: 0xC2A891,
                avatarSkinDeep: 0xAD9077,
                skirting: 0xCBD3CA,
                glass: 0xF7FCFF,
                lamp: 0xF1D7B8,
                leaf: 0x4CAF93,
                slate: 0x55697A
            }
        };
    };
})();
