# Mirror Talk 8.48.5

## Historical source-slug repair closure

The link guardian now resolves a crawler source through WordPress's explicit
`_wp_old_slug` history when the recorded source URL redirects to a renamed
published article. Resolution requires exactly one published match and never
guesses by title. This closes the final malformed-link case while retaining
revisions, repair logs, IndexNow notification and the evidence-driven readiness
rules introduced in 8.48.4.
