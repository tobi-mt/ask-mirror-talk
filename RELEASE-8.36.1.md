# Mirror Talk 8.36.1 — Truthful Health Completion

This corrective release follows a signed-in production audit of 8.36.0.

- Keeps the Intelligence pipeline in **Repairing** state until every eligible document has passed the bounded repair worker.
- Shows the exact remaining repair count and includes repair/cleanup workers in the Recovery status.
- Re-scans quality and refreshes recommendations when the final repair batch finishes.
- Reports recommendation counts instead of an ambiguous empty array.
- Includes already verified Elementor migrations in safe source hygiene, while continuing to exclude active, unmigrated Elementor documents.
- Regenerates expired Elementor preview tokens and candidate previews automatically; this targets the remaining quarantined “Vision and Mission” page.
- Preserves bounded batches, snapshots, revisions, IndexNow submission, rollback data and public-request isolation.

This release does not change URLs, quotations, transcripts, claims, credentials or editorial meaning.
