# Mirror Talk 8.48.3

## Due-now recovery and archive canonical closure

Critical release, Intelligence and link-remediation jobs are now due before the
shutdown dispatcher calls WP-Cron. The watchdog dispatches an existing due event
during the startup grace window, coalesces overlapping refresh requests, and
preserves strict stage order. Link cleanup processes up to twelve confirmed
failures in one bounded run with the existing revision and audit safeguards.

`/podcast-episodes/` now has an explicit self-canonical before WordPress's blog
condition is evaluated, aligning metadata with navigation, sitemaps and llms.txt.
Performance-growth gates remain controlled exclusively by observed search data.
