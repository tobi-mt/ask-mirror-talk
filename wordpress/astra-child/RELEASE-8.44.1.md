# Mirror Talk 8.44.1 — Outreach Gallery Closure

Live verification of 8.44.0 exposed a legacy WordPress gallery interaction: a broad outreach-image rule was also sizing every nested gallery item as a full-width editorial image, producing large empty regions between years.

This release:

- scopes the large-image treatment to direct article figures only;
- turns legacy nested galleries into a compact three-column editorial grid;
- uses a two-column grid on mobile;
- bounds every gallery tile to a consistent 4:3 frame;
- prevents slow or unavailable legacy images from expanding the document;
- preserves source content and the 8.44.0 bank, heading and YouTube repairs.
