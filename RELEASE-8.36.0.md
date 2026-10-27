# Mirror Talk 8.36.0 — Health Autopilot

This release turns Intelligence findings into bounded, reversible corrective work.

- Adds a required **Repairs** stage to the Intelligence pipeline. The pipeline cannot report healthy merely because reports refreshed.
- Repairs deterministic source defects in background batches of at most two documents: duplicate body H1s, missing iframe titles, missing image alt attributes, fixed-width overflow risks, semantic structure and valid plain-text URLs.
- Preserves a full per-document source snapshot, WordPress revision, action report and audit log before any mutation.
- Requeues remaining documents without slowing editor saves or public requests.
- Re-runs the quality scan after repairs and submits materially updated public URLs through IndexNow.
- Keeps broken-link cleanup running until confirmed dead destinations are replaced or safely unlinked.
- Populates the Content Command Centre from verified quality findings even when search/engagement samples are still sparse.
- Treats the existing branded public/social artwork fallback as a valid visual rather than a false missing-image defect.
- Adds a truthful **Meaningful listens** measure at 60 seconds or 25% progress; completion remains strictly 95% or playback ended.
- Uses `sendBeacon` when a page is leaving so final listening and performance events are not silently lost.
- Removes the global audio MutationObserver and instruments dynamic players lazily, reducing avoidable main-thread work and improving INP.
- Retries the single quarantined Elementor heading repair under migration engine 2.2.0 and resumes residual cleanup only after successful verification.

No URLs, quotations, transcript text, factual statements, credentials or editorial meaning are changed automatically.

