# Mirror Talk 8.50.6 — Search-result intelligence

## Complete titles and descriptions

A production crawl found that 611 of 769 public documents ended their search
description mid-sentence with an ellipsis, 68 lost the space between sentences,
and 58 search titles ended on an unfinished word (for example “How to Find
Peace by Letting Go of What You”). Those fragments suppress click-through even
when a page already ranks on page one.

This release adds a deterministic search-metadata engine that derives complete
copy from the document itself:

- Descriptions select whole sentences up to the search-result limit, repair
  missing sentence spacing, remove generic episode lead-ins, and never append a
  truncation ellipsis.
- Titles keep the writer’s complete phrasing, prefer a natural clause boundary,
  reject dangling function words, avoid a doubled “| Mirror Talk” brand, and
  never exceed one search-result line.
- Render-time safety nets correct any still-broken stored value immediately.
- A bounded, snapshot-backed batch repairs historic values (40 documents per
  pass) and submits changed URLs to IndexNow.
- Every change can be restored per document from the Intelligence dashboard.

## Truthful quality and duplication signals

- The quality guardian now reports truncated descriptions, dangling titles,
  long titles and duplicate title clusters instead of showing “0 issues”.
- Exact-title duplication is detected across the full published catalogue, not
  only the 250 most recently modified posts. Consolidation remains review-only;
  nothing is merged, redirected or canonicalized automatically.
- The new **Search metadata** panel shows counts, examples, duplicate clusters,
  repair progress and a reversible restore control.

## Discovery and routing corrections

- `/blog/` is included in the XML sitemap even when it is a virtual route.
- `WebSite` gains a `SearchAction`; `PodcastSeries` gains `webFeed` and a
  verified episode count.
- Topic-hub pagination (`/explore/{topic}/page/2/`) resolves correctly and its
  canonical URL follows the page number.

## Frontend and experience corrections

- The article listen invitation now plays the article’s own episode audio
  instead of the latest feed episode.
- The Living Mirror context banner uses accessible contrast on the light Ask
  surface.
- Answer text is HTML-escaped before the trusted markdown subset runs.
- The duplicate viewport tag is removed; PWA colours match the dark site.
- The Ask page drops an unused jQuery dependency.
- Empty archives, search results and topic hubs receive real styling; native
  controls follow the dark colour scheme; articles gain print styles.
- The WordPress answer proxy forwards a validated visitor address so the
  response service can apply fair per-visitor limits, and it preserves safe
  crisis or rate-limit guidance instead of replacing every error.
- `?preview=1` now requires an authenticated editor.

## Corrective build

- A title that already fit the character budget but ended on a function word
  (“…of What You”) is now shortened below the dangling word instead of being
  returned unchanged.
- Manually saved SEO titles and descriptions are marked and excluded from
  automatic repair; the front page keeps its brand title and description unless
  an editor explicitly saves a replacement.
- Source, editorial, production and transcript notes are excluded from generated
  search descriptions so page furniture never becomes the snippet.
- A stored excerpt that already ends in an ellipsis is treated as truncated and
  replaced with the complete sentence from the document body.
- Title audits evaluate the title before the brand suffix, so “… of What You |
  Mirror Talk” is correctly reported and repaired.

## Safety

No URL, canonical, quotation, transcript, claim, credential or editorial body is
changed by the metadata repair. Every automated copy change is snapshotted and
reversible.
