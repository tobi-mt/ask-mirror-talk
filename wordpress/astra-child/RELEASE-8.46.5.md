# Mirror Talk 8.46.5

This release addresses two root causes found by the comprehensive live 8.46.4
audit of all 2,026 sitemap URLs at desktop and mobile viewports.

- Prevents the automatic story-video module from using headings inside forms,
  nested asides, navigation, figures or blockquotes as editorial insertion
  boundaries. This repairs the malformed video placement on “Heavy Is the
  Head” without page-specific CSS.
- Allows genuinely unbroken text such as a raw URL inside an editorial heading
  to wrap at the viewport boundary while preserving normal word wrapping for
  ordinary headings.
- Retains the verified 8.46.4 mobile 404 gutter correction and every earlier
  performance, security and SEO improvement.

