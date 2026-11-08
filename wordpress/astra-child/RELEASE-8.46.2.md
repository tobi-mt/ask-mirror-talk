# Mirror Talk 8.46.2

## Full-site audit corrections

- Includes the 8.46.1 mobile Listen-page collision and headline corrections.
- Replaces browser-incompatible legacy inline TIFF images at render time with
  stable branded artwork while retaining the editor-authored alternative text.
- Leaves stored WordPress content unchanged, making the compatibility repair
  reversible.
- Adds a reusable full-site browser-rendering audit covering desktop and mobile
  overflow, broken visible images, console failures and first-party requests.
- Restores the mobile content gutter and safe-area containment on the custom
  404 page so its headline and eyebrow cannot be clipped.

The audit inventory covers every canonical URL emitted by the Mirror Talk
sitemap, not only selected marketing routes.
