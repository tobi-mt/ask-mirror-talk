# Mirror Talk 8.45.0 — Responsive Release Gate

This release repairs the intermediate-width mobile failure on the owned
Listen, Reflect & Connect experience and adds systemic containment for legacy
content that could escape narrow viewports.

## Improvements

- makes the link-hub identity grid shrink safely between 320 and 620 pixels;
- bounds the cover, kicker, headline and description inside the viewport;
- reduces mobile title scale without splitting or clipping words;
- gives the listening-platform directory consistent border-box geometry;
- constrains long legacy headings, URLs, tables, embeds and form controls;
- converts legacy Jetpack subscription forms to a single-column mobile layout;
- adds a permanent responsive regression gate for these layouts.

## Verification

- responsive fixtures pass at 320, 360, 390, 430, 540, 620, 621, 768, 820,
  1024 and 1440 pixels;
- Chromium and WebKit/Safari-engine fixture runs pass without horizontal
  overflow;
- the focused WordPress and editorial test suite passes;
- the deterministic release-quality gate passes;
- the package is checked for a root-level `astra-child/style.css` and excludes
  operating-system and development artifacts.
