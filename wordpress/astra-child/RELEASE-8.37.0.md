# Mirror Talk 8.37.0 — Production health closure

- Recovers legacy external domains accidentally stored as Mirror Talk paths,
  but only after an independent healthy response; otherwise repeated dead
  links are unlinked with revisions and an audit record.
- Re-runs the crawler and deterministic repair worker after activation.
- Recovers an overdue crawler continuation through one rate-limited,
  non-blocking WP-Cron dispatch instead of leaving Site Health stale.
- Makes the quality guardian understand public related-conversation links and
  intentionally concise trust pages, reducing false orphan/thin-content work.
- Throttles synchronous audio-state persistence and skips empty transcript and
  chapter work to reduce interaction latency on episode pages.
- Compacts the persistent homepage player on laptop-height viewports and
  reduces oversized article/blog hero spacing without changing content.
- Explains provider-blocked listening-directory checks such as Goodpods while
  preserving manually confirmed public destinations.

Production Memcached object caching was enabled separately through LiteSpeed
and passed its connection test. Host follow-up remains explicit: `WP_DEBUG`
and `WP_DEBUG_LOG` must be disabled in `wp-config.php`, and unused plugins
should be removed after confirmation.
