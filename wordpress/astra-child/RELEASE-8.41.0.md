# Mirror Talk 8.41.0 — Community Support Foundation

## Outcome

- Strengthens the existing Feed the Children page without replacing its historical outreach record.
- Clearly identifies Feed the Children as a voluntary Mirror Talk community initiative rather than a registered charity.
- Keeps outreach contributions separate from general support for Mirror Talk.
- Adds a responsive, accessible support experience and a reusable `[mirror_talk_support]` block.
- Keeps all card data on verified hosted-checkout providers; WordPress receives no payment details and registers no Stripe webhook.
- Adds a Community support settings screen under Mirror Talk Intelligence for two independently verified HTTPS destinations.
- Records outbound support intent in first-party Mirror Talk Intelligence without recording financial information.
- Publishes truthful Project structured data for the outreach page.
- Includes the independently verified, dedicated Stripe-hosted Feed the Children contribution link (`00w00kfmuf9G6Dqgdpf3a01`) as the safe default.

## Stripe incident closure

The obsolete Checkout Plugins Stripe and SureForms webhook destinations were confirmed to return HTTP 404 and were retired in Stripe. Active Stripe products, customers and subscriptions were not changed.

## Verification

- 252 tests passed, 3 skipped.
- Five pre-existing pytest return-value warnings remain unrelated to this release.
- PHP CLI is not installed in the local workstation environment, so deploy-time WordPress parsing remains part of staging validation.
