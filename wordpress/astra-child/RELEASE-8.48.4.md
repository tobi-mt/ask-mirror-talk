# Mirror Talk 8.48.4

## Link remediation and pipeline convergence

The link guardian now resolves stored relative anchors using the same source URL
semantics as the crawler, including legacy links that accidentally embedded an
external hostname beneath an article URL. Source posts have a safe slug-based
fallback when WordPress rewrite resolution is unavailable. Repairs retain the
existing revision, audit-log and IndexNow rollback trail.

The Intelligence repairs checkpoint now reconciles both the content autopilot
and broken-link inventory. It cannot report zero remaining while confirmed
broken links still exist. Recommendations and Knowledge enforce predecessor
completion, preventing an old cron event from marking a downstream stage
complete out of order. Search-click and non-brand gates remain exclusively
controlled by observed search evidence.
