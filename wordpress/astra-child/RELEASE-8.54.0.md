# Mirror Talk 8.54.0 — Runtime, INP, search intelligence and Growth Studio

> Current release: **8.54.0** (supersedes 8.53.2).

## Growth Studio

- Adds **Mirror Talk Intelligence → Growth Studio** with a verified per-episode
  guest outreach kit: email subject and body, LinkedIn message, two social
  captions, newsletter blurb, quote-card instruction and a pre-send checklist.
- Adds 12 review-ready cornerstone briefs for non-brand queries, each with
  search intent, outline, questions to answer, source episodes, hub and Ask
  links, schema and CTA.
- Adds a Markdown export of all 12 briefs.
- Nothing is published, merged, redirected or canonicalised automatically. The
  studio never invents a quotation, statistic or credential.
- The operating cadence is documented in `GROWTH_PLAYBOOK_2026.md`.

## Layout corrections

- Carousel previous, next and pause controls now sit with the section heading, show the correct slide total, and use reliable arrow glyphs.
- Archive and post grids use one uniform 3 / 2 / 1 column rhythm with consistent image ratios, clamped titles and excerpts, and aligned footers.
- The footer reserves space for the fixed player and dock, and the smallest screens keep the hero clear of floating controls.

## Runtime and Core Web Vitals

- Minifies the six heaviest scripts and five stylesheets, preferring generated
  `.min` assets while keeping readable source files in the theme. The Ask runtime
  drops from 522 KB to 268 KB; the Ask stylesheet from 168 KB to 121 KB.
- Removes the 500 ms analytics poll and the global `fetch` monkey-patch. The
  widget now publishes one `mt:qa-log-id` event after either answer path.
- The Question of the Day never blocks a visitor on the remote API. A
  deterministic fallback renders immediately and the real question refreshes in
  the background.
- Adds accessible previous, next and pause controls to the featured carousel,
  keeps every slide reachable, and freezes the progress bar honestly on pause.
- Loads only the active carousel image instead of five background images.
- Requests a 48 px source for the header logo instead of the full upload.
- Removes the legacy enhanced Ask stylesheet that no template uses.
- Treats the Ask page as an owned surface, removing unused jQuery, Astra,
  Spectra and block-library runtime/CSS that the custom template does not use.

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

## Final whole-site regression pass

- Consolidated 156 exact-title duplicate clusters with reversible 301 rewrites to the
  `-2` canonical pages. No posts were deleted. The sitemap dropped from 940 to 784
  canonical URLs and the duplicate-cluster count is now zero.
- The metadata audit ignores redirect-source posts, so its counts describe canonical
  public pages only.
- Topic-hub titles now fit one search-result line; topic descriptions run 136–141
  characters.
- Repaired seven genuinely truncated titles. Seven manually locked titles remain for
  editorial review rather than being overwritten.
- Replaced the homepage `↗` character with the ASCII-safe `&nearr;` entity to prevent
  editor-encoding mojibake.
- Full crawl: 784/784 canonical URLs healthy, zero PHP errors, missing metadata,
  schema failures, alt-text gaps or encoding artifacts. 331 tests pass; live gate passes.

## Final cross-browser and redirect pass

- 96/96 cross-browser checks pass on Chromium, Firefox and WebKit at 320, 390,
  768 and 1440 px.
- All 155 consolidated redirects return 301 to the correct target; no source
  remains in the 784-URL sitemap. Stale Hostinger HCDN copies were purged.
- Public redirects now use a read-only, autoloaded map and never rewrite the
  full rule set on a visitor request. Rule add/delete round-trip verified.
- 37 rendered title collisions remain review-only in the dashboard; they are
  distinct articles and are not auto-merged.

## Studio and post-generator usability pass

- Editorial Composer: archive-wide title search, public URL links, empty state, source
  change guidance, character counters, accessible actions and mobile sticky controls.
- Story Studio: full 542-episode inventory with search and audio dedupe, so older posts
  resolve the correct episode. 492 unique episode audio URLs verified.
- Growth Studio: archive search, duplicate-pair collapsing, safe copy feedback and a
  responsive episode picker.
- RSS Editorial Pipeline: pagination/search over all 542 records, cumulative stats,
  active-run progress and formatted durations.
- SEO studio: jump navigation, no duplicate connected-account setup forms, and guarded
  disconnect/erase actions.
- All studio pages have zero horizontal overflow at 390 px; 342 tests pass.

## Rendered-title collision resolution and cache hardening

- 33 same-episode duplicate pages now 301 to the richer article; 4 genuinely different
  groups stay published with distinct titles. The dashboard reports zero collisions and
  the sitemap is down to 751 canonical URLs.
- All 33 redirects and 8 kept version URLs verified; final crawl is 751/751 clean.
- 301s are edge-cacheable; 40 concurrent bare redirects return zero 500s. LiteSpeed
  Serve Stale is enabled and object cache is confirmed on.
- 345 tests pass; release gate passes.

## Knowledge, taxonomy and composer intelligence

- Knowledge & Trust is now a guided three-group editor with readiness counts, a trust
  badge, verification hints and a mark-reviewed action.
- Guarded Taxonomy resolves topic hubs by slug, label, singular/plural and keywords,
  surfaces coverage gaps, supports hub selection/filtering, and shows compact term chips.
- Editorial Composer reports now group decisions, show attention counts and state badges,
  provide top actions and a decision filter.
- The quality gate measures rendered SERP output, so repaired titles no longer create
  false warnings. A dead external guest link was removed. The gate reports zero issues.
- 349 tests pass; 751/751 public URLs remain clean.
