# Mirror Talk 8.46.0

## Production assurance

- Adds conservative public response security headers without risking podcast,
  video, analytics, payment, or WordPress editor integrations.
- Enables one-year HSTS only for HTTPS production responses.
- Expands the remote release gate to verify one main landmark, one H1, one
  canonical, one meta description, JSON-LD, and image alt coverage on every
  primary public route.
- Adds page-weight budgets for HTML, external scripts, and stylesheets.
- Matches the homepage hero preload to mobile and desktop artwork so the LCP
  image is discoverable before CSS evaluation.
- Removes jQuery, Astra front-end JavaScript, Astra Pro assets, and Spectra
  compatibility assets only from fully owned surfaces that do not use them.
- Removes the unnecessary public `X-Powered-By` response disclosure.
- Keeps the existing local accessibility, intelligence, SEO, recovery, and
  reversibility checks as mandatory no-regression gates.

## Deployment note

After installing the child theme, purge the page/CDN cache and run:

```bash
python scripts/release_quality_gate.py --url https://mirrortalkpodcast.com
```

The first post-deployment response should include `X-Mirror-Talk-Release:
8.46.0` and the new security headers.
