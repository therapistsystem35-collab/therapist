(function () {
    'use strict';

    window.TheraLinkWorkspace = window.TheraLinkWorkspace || {};

    window.TheraLinkWorkspace.createHomepageConfig = function createHomepageConfig(viewportWidth) {
        const isMobile = viewportWidth < 768;
        const isTablet = viewportWidth >= 768 && viewportWidth < 1120;

        const camera = isMobile
            ? {
                start: { pos: { x: -2.5, y: 2.45, z: 6.3 }, target: { x: 1.05, y: 1.45, z: 0.05 } },
                wall: { pos: { x: -0.35, y: 2.34, z: 4.75 }, target: { x: 1.95, y: 2.0, z: -3.2 } },
                workspace: { pos: { x: 1.26, y: 1.86, z: 3.82 }, target: { x: 2.46, y: 1.48, z: -0.56 } },
                contact: { pos: { x: 3.22, y: 1.86, z: 3.18 }, target: { x: 3.05, y: 1.28, z: 0.4 } },
                connection: { pos: { x: 1.18, y: 2.18, z: 4.58 }, target: { x: 2.25, y: 1.56, z: -0.52 } },
                final: { pos: { x: -2.52, y: 2.6, z: 6.42 }, target: { x: 1.14, y: 1.48, z: 0.08 } }
            }
            : isTablet
                ? {
                    start: { pos: { x: -3.18, y: 2.42, z: 6.66 }, target: { x: 1.16, y: 1.48, z: 0.02 } },
                    wall: { pos: { x: -0.72, y: 2.34, z: 4.92 }, target: { x: 2.08, y: 2.02, z: -3.2 } },
                    workspace: { pos: { x: 1.48, y: 1.9, z: 3.94 }, target: { x: 2.54, y: 1.5, z: -0.62 } },
                    contact: { pos: { x: 3.46, y: 1.92, z: 3.08 }, target: { x: 3.18, y: 1.3, z: 0.38 } },
                    connection: { pos: { x: 1.28, y: 2.24, z: 4.72 }, target: { x: 2.28, y: 1.58, z: -0.62 } },
                    final: { pos: { x: -3.2, y: 2.56, z: 6.78 }, target: { x: 1.18, y: 1.5, z: 0.06 } }
                }
                : {
                    start: { pos: { x: -3.52, y: 2.48, z: 6.84 }, target: { x: 1.22, y: 1.5, z: -0.04 } },
                    wall: { pos: { x: -0.88, y: 2.36, z: 5.06 }, target: { x: 2.12, y: 2.04, z: -3.18 } },
                    workspace: { pos: { x: 1.54, y: 1.94, z: 3.98 }, target: { x: 2.58, y: 1.52, z: -0.66 } },
                    contact: { pos: { x: 3.66, y: 1.96, z: 3.04 }, target: { x: 3.2, y: 1.3, z: 0.36 } },
                    connection: { pos: { x: 1.34, y: 2.28, z: 4.82 }, target: { x: 2.32, y: 1.58, z: -0.7 } },
                    final: { pos: { x: -3.56, y: 2.66, z: 6.94 }, target: { x: 1.24, y: 1.52, z: 0.02 } }
                };

        return {
            isMobile: isMobile,
            isTablet: isTablet,
            pixelRatioCap: isMobile ? 1.2 : (isTablet ? 1.35 : 1.5),
            cameraFov: isMobile ? 47 : (isTablet ? 42 : 39),
            scrollLength: isMobile ? '+=430%' : (isTablet ? '+=500%' : '+=560%'),
            camera: camera,
            phases: [
                { key: 'enter', start: 0, end: 0.18 },
                { key: 'wall', start: 0.18, end: 0.38 },
                { key: 'workspace', start: 0.38, end: 0.6 },
                { key: 'contact', start: 0.6, end: 0.8 },
                { key: 'connection', start: 0.8, end: 0.92 },
                { key: 'final', start: 0.92, end: 1 }
            ],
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
                // Room shell: walls sit exactly on the ivory anchor; floor and shade steps
                // are warmed off it into greige so the room reads warm, never cold grey.
                ivory: 0xEBF5EE,
                wall: 0xEBF5EE,
                wallShade: 0xDEE3DA,
                floor: 0xD3CBBD,
                floorDark: 0xC2B9AA,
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
                glass: 0xF7FCFF,
                lamp: 0xF1D7B8,
                leaf: 0x6EA88C,
                slate: 0x55697A
            }
        };
    };
})();
