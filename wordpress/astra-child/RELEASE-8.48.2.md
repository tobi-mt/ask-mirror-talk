# Mirror Talk 8.48.2

## Checkpointed Intelligence pipeline

Intelligence stages now execute as a strict checkpointed chain instead of one
shared cron batch. A completed quality stage queues repairs, completed repairs
queue recommendations, and completed recommendations queue the knowledge graph.
This prevents a later single event from disappearing if an earlier expensive
callback exhausts a WordPress cron worker.

The watchdog now recovers only the earliest incomplete stage, replaces an exact
stale cron event after five minutes, records the recovery in the runtime audit
log, and never starts a downstream stage while its predecessor is still active.

## Evidence and quality closure

- Google Search Console now backfills two comparable 90-day windows in bounded
  28-day slices; Bing site-level query rows are retained without inventing a
  landing page. Connected accounts synchronize twice daily and v8.48.2 queues
  one historical backfill followed by an evidence refresh.
- Thin taxonomies that are deliberately excluded now satisfy the index-quality
  gate. Similar titles are separated from real shared-query cannibalization.
- The quality guardian recognizes rendered related-content paths and verified
  episode context, and requires five field samples before a slow-template
  observation becomes a high-severity release blocker.
- The verified broken-link cleanup reruns for this release, preserving revisions
  and its repair audit log.
- Historic and future weekly reports are upserted by ISO week, removing duplicate
  entries while retaining the newest snapshot.
