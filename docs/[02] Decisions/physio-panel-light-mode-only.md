# Decision: Light mode only for therapist (physio) panel

**Status:** Accepted  

We disabled the theme toggle for therapist users: the physio Filament panel always appears in light mode, with no option to switch to dark mode (`PhysioPanelProvider` uses `darkMode(false)`).
