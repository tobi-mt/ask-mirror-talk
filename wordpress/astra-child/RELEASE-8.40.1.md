# Mirror Talk 8.40.1 — Live Media Verification Corrections

Production verification of 8.40.0 revealed two presentation gaps that are closed here.

- RSS durations returned as raw seconds are formatted for people (`353` becomes `5:53`); conventional `HH:MM:SS` feed values are normalized as well.
- A dedicated one-time feed-refresh hook bypasses the existing recurring-event collision and backfills the new factual RSS hook promptly after activation.
- The YouTube Studio no longer displays “Preparing video…” while it remains off-screen. Preparation starts only when at least half of the media surface is visible, then retains the existing muted autoplay and fallback behavior.

All intentional-media coordination and production-health work from 8.40.0 remains included.
