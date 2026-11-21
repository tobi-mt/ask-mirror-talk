# Mirror Talk 8.49.0

## Intelligence state-machine stabilization

This release replaces unscoped Intelligence cron callbacks with generation-
scoped events. Every run receives a unique identifier; callbacks, checkpoints,
watchdog recovery and predecessor validation reject obsolete work. A pipeline
schema upgrade clears only superseded stage events and starts a clean run, so
already-corrupted production state cannot be silently reused.

Link remediation now covers the actual production fixtures: relative external
hosts, literal whitespace versus percent-encoded crawler URLs, historical source
slugs and stale inventory records whose exact href is no longer present. Content
changes remain revisioned and logged; stale-record reconciliation performs no
editorial write. Repair output distinguishes changed links from reconciled rows.

Knowledge totals use a compact durable summary rather than depending on storage
of a multi-megabyte transient graph. Readiness refreshes only after the current
run's Quality and Repairs stages complete. Ranking-growth gates remain governed
exclusively by observed Google and Bing evidence.
