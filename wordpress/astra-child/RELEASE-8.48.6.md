# Mirror Talk 8.48.6

## Definitive repair reconciliation and generation-safe pipeline

Stored hrefs and crawler URLs now compare after valid percent-decoding, allowing
legacy whitespace-corrupted anchors to be repaired without broad or fuzzy text
replacement. A stale broken-link inventory entry is marked resolved only when
the exact normalized href is absent from its verified source document.

Standalone content-autopilot continuations no longer rewrite Intelligence stage
checkpoints. Stale stage events stop after a run is healthy, and every active
stage validates its predecessor. This prevents Repairs from returning to
Running after Recommendations and Knowledge have completed.

Knowledge counts are persisted as a compact durable summary, so the dashboard
continues to display the verified episode, entity and relationship totals even
when the full graph is too large for the transient backend. Search-growth gates
remain controlled only by observed search evidence.
