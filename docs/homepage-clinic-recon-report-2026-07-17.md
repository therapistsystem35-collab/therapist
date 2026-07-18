# TheraLink Homepage Clinic Recon Report

Date: July 17, 2026

## Scope

This report documents the changes made to the existing TheraLink public homepage cinematic without rebuilding the project from scratch.

The work preserved:

- existing public homepage route and Blade view
- existing navbar links
- existing CTA buttons
- pricing section
- sign-in flow
- general TheraLink identity
- Three.js + GSAP cinematic approach

The work changed:

- 3D clinic structure and room readability
- hero overlay structure and copy
- navbar spacing and readability
- scene code organization
- responsive behavior and reduced-motion fallback behavior

## Files Controlling The Homepage Scene

### Primary entrypoints

- [resources/views/public/home.blade.php](/home/user/myproject/resources/views/public/home.blade.php)
  - public homepage markup
  - fixed navbar
  - hero canvas container
  - hero overlay text
  - skip intro button
  - pricing and feature sections
  - script includes

- [public/css/filament/public/home.css](/home/user/myproject/public/css/filament/public/home.css)
  - homepage layout styling
  - navbar styling
  - button styling
  - hero overlay placement
  - responsive behavior
  - reduced-motion static fallback styling

- [public/js/filament/public/home-cinematic.js](/home/user/myproject/public/js/filament/public/home-cinematic.js)
  - runtime orchestration
  - reduced-motion gate
  - WebGL capability gate
  - GSAP scroll timeline
  - camera stage sequencing
  - caption and final hero timing
  - skip intro behavior
  - resize handling

### New support modules

- [public/js/filament/public/home-clinic-config.js](/home/user/myproject/public/js/filament/public/home-clinic-config.js)
  - viewport-specific scene config
  - device class flags
  - pixel ratio caps
  - stage metadata
  - shared palette

- [public/js/filament/public/home-clinic-scene.js](/home/user/myproject/public/js/filament/public/home-clinic-scene.js)
  - Three.js scene construction
  - reusable prop builders
  - architecture
  - room dressing
  - reception
  - lighting
  - materials
  - signage
  - render-loop updates

## Requested Recon Mapping

### Main 3D scene component

There is no React component in this implementation. The main scene runtime is now:

- `window.TheraLinkClinic.createClinicSceneRuntime(...)`
  - file: [public/js/filament/public/home-clinic-scene.js](/home/user/myproject/public/js/filament/public/home-clinic-scene.js)

This replaces the previous single-file monolith with a structured scene factory.

### Room components

Logical room builders now live in:

- `buildConsultationRoom()`
- `buildTreatmentRoom()`
- `buildRehabilitationRoom()`
- `buildBrandingAndReception()`
- `buildArchitecture()`

All are defined in:

- [public/js/filament/public/home-clinic-scene.js](/home/user/myproject/public/js/filament/public/home-clinic-scene.js)

### Camera animation logic

Camera state is maintained via:

- `runtime.state.camPos`
- `runtime.state.camTarget`

Camera animation sequencing is controlled in:

- [public/js/filament/public/home-cinematic.js](/home/user/myproject/public/js/filament/public/home-cinematic.js)

The GSAP timeline now moves through:

1. wide establishing view
2. consultation room
3. treatment room
4. rehabilitation area
5. final wide hero view

Mobile uses a shorter sequence.

### Scroll animation logic

Scroll logic is controlled by `ScrollTrigger` in:

- [public/js/filament/public/home-cinematic.js](/home/user/myproject/public/js/filament/public/home-cinematic.js)

This includes:

- pinned hero section
- scrubbed timeline
- caption timing
- final text reveal
- skip intro jump
- stage switching via `data-stage`

### Lighting setup

Lighting is defined in:

- [public/js/filament/public/home-clinic-scene.js](/home/user/myproject/public/js/filament/public/home-clinic-scene.js)

Current setup includes:

- hemisphere ambient light
- warm directional sunlight
- cool fill directional light
- side wash directional light
- warm consultation practical light
- warm psychology practical light
- reception practical light
- animated ceiling panel glow

### Materials and color variables

Shared palette is stored in:

- [public/js/filament/public/home-clinic-config.js](/home/user/myproject/public/js/filament/public/home-clinic-config.js)

Homepage CSS variables are stored in:

- [public/css/filament/public/home.css](/home/user/myproject/public/css/filament/public/home.css)

Scene materials are created in:

- [public/js/filament/public/home-clinic-scene.js](/home/user/myproject/public/js/filament/public/home-clinic-scene.js)

Key palette used:

- primary blue `#168FD2`
- deep navy `#10233F`
- teal `#2BA99A`
- soft green `#76B99A`
- pale blue `#DCEEF7`
- off-white `#F7FAFC`
- light gray `#E8EEF2`
- light oak tones

### Hero text overlays

Overlay markup lives in:

- [resources/views/public/home.blade.php](/home/user/myproject/resources/views/public/home.blade.php)

Overlay styling lives in:

- [public/css/filament/public/home.css](/home/user/myproject/public/css/filament/public/home.css)

Overlay timing lives in:

- [public/js/filament/public/home-cinematic.js](/home/user/myproject/public/js/filament/public/home-cinematic.js)

### Navbar

Navbar markup:

- [resources/views/public/home.blade.php](/home/user/myproject/resources/views/public/home.blade.php)

Navbar styling:

- [public/css/filament/public/home.css](/home/user/myproject/public/css/filament/public/home.css)

Preserved links:

- Features
- Pricing
- Sign in

### Responsive behavior

Responsive configuration is split across:

- [public/js/filament/public/home-clinic-config.js](/home/user/myproject/public/js/filament/public/home-clinic-config.js)
- [public/css/filament/public/home.css](/home/user/myproject/public/css/filament/public/home.css)
- [public/js/filament/public/home-cinematic.js](/home/user/myproject/public/js/filament/public/home-cinematic.js)

Current handling includes:

- mobile stage shortening
- mobile overlay repositioning
- capped device pixel ratio
- resize-driven stage refresh
- reduced-motion static fallback
- simplified mobile sequence

## Architecture Changes

The original three-room concept was preserved, but the clinic now reads as one connected facility.

Implemented architectural changes:

- thicker walls
- wide door openings between rooms
- visible door frames
- glass partitions
- baseboards
- unified ceiling plane
- connected floor layout
- visible reception relationship to the center room
- framed windows with depth
- exterior window treatment

The scene now reads as:

- left: consultation
- center: assessment and treatment
- right: multidisciplinary rehabilitation

## Room-by-Room Change Summary

### Left room: consultation office

Added or refined:

- therapist desk
- ergonomic therapist chair
- exactly two patient chairs
- monitor
- laptop
- keyboard-like desk accessory
- notebook
- pen holder
- tissue box
- desk plant
- stacked files
- bookshelf
- diplomas and certificates
- framed artwork
- cabinet
- rug
- floor lamp
- extra plant
- consultation signage

### Center room: assessment and treatment

Added or refined:

- adjustable treatment bed
- pillow and folded sheet forms
- rolling stool
- trolley
- storage cabinets
- sink and sanitizer station
- anatomical skeleton
- spine poster
- muscle poster
- joint poster
- height scale
- blood pressure monitor
- diagnostic monitor stand
- portable therapy machine stand
- hot and cold pack shelf
- privacy screen
- clock
- waste bin
- indoor plants
- treatment signage

### Right room: rehabilitation and multidisciplinary therapy

Implemented as coordinated sub-zones.

Physiotherapy zone:

- parallel bars
- step platform
- foam roller rack
- balance board
- therapy balls
- dumbbells
- therapy mat surface
- walker
- crutches
- shoulder pulley
- rehab monitor stand

Speech-language therapy zone:

- therapy table
- two chairs
- mirror
- communication board
- block-like language tools
- bookshelf
- speech therapy signage

Nutrition zone:

- consultation desk
- body-composition scale
- food model display
- nutrition poster
- meal-planning board
- nutrition books
- nutrition signage

Psychology zone:

- sofa
- therapist chair
- coffee table
- tissue box object
- notebook/journal object
- rug
- warm practical lamp
- calming artwork
- bookshelf
- plants
- psychology signage

### Reception area

Refined to a functional reception desk with:

- proper counter massing
- monitor
- keyboard-like device
- appointment tablet/screen
- printer-like block
- document tray forms
- brochure holder form
- blue accent panel
- illuminated TheraLink sign

## Hero Copy Changes

Updated intro copy:

1. `Care, recovery and communication — connected in one space.`
2. `Every recovery starts with a calm consultation.`
3. `Designed for assessment, treatment and hands-on care.`
4. `Physiotherapy, speech, nutrition and psychology — under one roof.`

Updated final hero copy:

- heading: `The link between therapist and patient.`
- supporting text: `Manage sessions, follow progress and keep communication clear in one connected platform.`

CTA buttons preserved:

- Start free
- See plans

## Accessibility Changes

Implemented or improved:

- reduced-motion gate
- static fallback mode when WebGL is unavailable
- skip intro `aria-label`
- visible focus styles in CSS
- semantic hero text outside canvas
- preserved accessible CTA links

## Code Organization Changes

The main code quality improvement was splitting the old single scene script into clearer units:

- config module
- scene module
- cinematic controller module

This does not fully convert the scene into a component framework, but it materially improves maintainability while preserving the current tech stack.

Reusable scene helpers now cover:

- desks
- chairs
- shelves
- signage
- posters
- plants
- medical props
- rehab props
- clocks
- treatment equipment
- reception desk elements

## Files Added

- [public/js/filament/public/home-clinic-config.js](/home/user/myproject/public/js/filament/public/home-clinic-config.js)
- [public/js/filament/public/home-clinic-scene.js](/home/user/myproject/public/js/filament/public/home-clinic-scene.js)
- [docs/homepage-clinic-recon-report-2026-07-17.md](/home/user/myproject/docs/homepage-clinic-recon-report-2026-07-17.md)

## Files Modified

- [resources/views/public/home.blade.php](/home/user/myproject/resources/views/public/home.blade.php)
- [public/css/filament/public/home.css](/home/user/myproject/public/css/filament/public/home.css)
- [public/js/filament/public/home-cinematic.js](/home/user/myproject/public/js/filament/public/home-cinematic.js)

## Verification Status

What was verified by source inspection:

- homepage files were updated consistently
- overlay copy matches requested messaging
- TheraLink capitalization is consistent in the edited files
- requested room signage exists in the scene source
- reduced-motion handling exists
- skip intro handling exists
- navbar links remain preserved

What could not be verified in this sandbox:

- `npm` build
- JavaScript syntax check via `node`
- Laravel/Blade rendering via `php`
- browser console warnings
- actual WebGL runtime output
- desktop/tablet/mobile visual QA in-browser
- camera clipping through geometry during runtime

Reason:

- the current sandbox session does not have `node`, `npm`, or `php` available

## Residual Risks

- runtime-only JS issues may still exist because browser execution was not available
- some object placements may need small visual tuning after first live render
- mobile camera framing may need iteration on a real device
- static fallback messaging may need UX review in the final browser context
- because the scene remains primitive-built at runtime, further performance tuning may still be useful after live testing

## Recommended Next Checks

1. Run the homepage in a browser and inspect the cinematic at desktop width.
2. Verify camera path does not clip through door frames, partitions, or furniture.
3. Test tablet and mobile widths for text overlap and CTA accessibility.
4. Check browser console for runtime errors or warnings.
5. Validate reduced-motion behavior with OS reduced motion enabled.
6. Confirm reception and final hero composition still align with product branding expectations.

---

## Addendum — Cinematic Immersion Polish Pass (July 17, 2026)

This pass polished the existing single therapist-room cinematic. Nothing was
rebuilt: the tech stack (Blade + Three.js + GSAP/ScrollTrigger), the navbar,
hero, CTA buttons, feature and pricing sections, and sign-in flow are all
preserved. Skip intro still works.

### 1. Room starts close (no empty white space)

- Landing camera moved from `z ≈ 11.6` (well outside the room) to `z ≈ 8.6`
  (desktop) / `z ≈ 8.4` (mobile), sitting at the room's open front.
- Camera FOV tightened to `38°` desktop / `46°` tablet / `52°` mobile
  (`cameraFov` in the config) so the room fills the frame from first paint.
- Hero landing `state.camPos` / `state.camTarget` in the scene now match the
  first GSAP keyframe exactly, so there is no jump when scrolling begins.
- Canvas/veil are now full-bleed (`inset: 0`) and extend under the translucent
  nav, removing the dead band across the top.
- Hero backdrop retinted to the room's wall tone with a soft edge vignette, and
  the veil softened, so the room reads embedded rather than floating in white.

### 2. Longer, smoother scroll cinematic (push deeper)

- Scroll track lengthened (`+=430%` desktop, `+=280%` mobile) for a calmer push.
- Camera path rebuilt so it only ever moves **deeper** into the room (z
  decreases, height drops) across four keyframes — landing → threshold → desk
  focus → seated final composition. It no longer pulls back out at the end.
- Captions remain scrubbed per stage; final hero copy still reveals before the
  transition.

### 3–4. Interior polish

- Daylight: added a soft interior daylight point light at the window plus an
  additive haze plane and brighter exterior glazing, so the window glows instead
  of reading as a flat white cut-out. Tone-mapping exposure nudged up slightly.
- Desk focal point: added a mouse, a closed folder and a thin file to the desk.
- Plants reduced to two intentional plants (one small desk-side, one medium
  corner); the third (snake) plant was removed.
- Floor cleaned: the loose foam roller lying on the floor was removed.
- Certificates unified to a single consistent frame and evenly aligned.

### 6. Transition to feature section

- The 3D scene + hero copy now dissolve into a calm light field at the tail of
  the pin, and each page section rises + fades in on scroll — a soft, continuous
  hand-off with no hard cut or white gap.

### Files changed in this pass

- [public/js/filament/public/home-clinic-config.js](/home/user/myproject/public/js/filament/public/home-clinic-config.js)
- [public/js/filament/public/home-clinic-scene.js](/home/user/myproject/public/js/filament/public/home-clinic-scene.js)
- [public/js/filament/public/home-cinematic.js](/home/user/myproject/public/js/filament/public/home-cinematic.js)
- [public/css/filament/public/home.css](/home/user/myproject/public/css/filament/public/home.css)

All three JS files pass `node --check`. Live browser QA (WebGL render, camera
clipping, desktop/tablet/mobile framing) is still recommended.
