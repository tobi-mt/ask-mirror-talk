# Mirror Talk 8.49.1

## Web-player GA4 measurement

- Self-hosts the native audio measurement runtime at `assets/js/web-player-analytics.js`.
- Emits the exact Podcast Reach events: `audio_play`, `audio_pause`, `audio_progress_25`, `audio_progress_50`, `audio_progress_75`, and `audio_complete`.
- Adds stable, non-personal episode references to the persistent, Listen, link-hub, article, Ask Mirror Talk citation, and pop-out players.
- Resets one-time progress milestones when a visitor chooses another episode or starts a completed episode again.
- Does nothing when the consent-managed site tag has not exposed `window.gtag`; it does not create a second GA property or bypass consent.

## Verification

- Automated contracts cover event names, payload privacy, dynamic-player discovery, milestone de-duplication, episode changes, and template integration.
- Live GA4 Realtime/DebugView acceptance still requires the production GA4 tag/property and a real consented playback after deployment.
