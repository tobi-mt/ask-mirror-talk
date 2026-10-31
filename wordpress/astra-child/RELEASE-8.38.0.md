# Mirror Talk 8.38.0 — Plugin Independence

## Owned replacements

- Converts legacy MC4WP shortcodes into the first-party double-opt-in newsletter experience.
- Converts SureForms blocks into owned contact, newsletter or guest-application experiences according to page intent.
- Adds a dedicated private guest-application workflow with consent, rate limits, signed timing proof, a honeypot, URL and link validation, private WordPress storage, email notification and Intelligence events.
- Removes superseded SureForms and Mailchimp assets wherever the owned compatibility layer renders.

## Production audit

- Metricool was not connected and has been deactivated.
- Contact Form 7 and its Mirror Talk bridge had no published dependency and have been deactivated.
- Hostinger Reach had no rendered public dependency and has been deactivated.
- Akismet duplicated the configured Antispam Bee protection and has been deactivated.
- SureMail remains the verified outbound delivery layer.
- Jetpack, Spectra and Astra Pro remain until their confirmed content or presentation dependencies are migrated.

## Deployment sequence

1. Deploy and activate 8.38.0 on staging.
2. Verify the guest application, contact form and newsletter confirmation flow.
3. Verify a representative legacy post that previously contained `[mc4wp_form]`.
4. Deactivate MC4WP and SureForms on staging and repeat the checks.
5. Deploy to production, repeat the smoke tests, then deactivate MC4WP and SureForms.
6. Preserve historical SureForms entries until they have been exported and archived; delete plugin files only after explicit approval.
