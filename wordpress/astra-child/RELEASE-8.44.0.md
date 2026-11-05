# Mirror Talk 8.44.0 — Outreach Editorial Repair

This release repairs the remaining legacy-content presentation problems found on the Feed the Children page without altering the stored editorial source.

## Repairs

- Separates the owned video from the legacy bank-details quote block.
- Presents factual bank details as a readable, high-contrast information card.
- Aligns legacy H4, H5 and H6 section headings with the article column.
- Normalizes list rhythm and indentation.
- Removes the false 16:9 spacer from unresolved legacy YouTube oEmbeds.
- Turns a valid bare YouTube URL into a compact, accessible outbound card when an iframe is unavailable.
- Tightens the outreach hero title on small screens.

## Safety

- All corrections are render-time transformations; the source post remains untouched and reversible.
- No payment handling, webhook or card-data logic is introduced.
- Existing native video facades and working iframes remain supported.
