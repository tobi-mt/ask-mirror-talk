#!/usr/bin/env python3
"""Deterministic release gate for the Mirror Talk WordPress theme."""
from pathlib import Path
import argparse
import json
import re
import sys
import urllib.request
from html.parser import HTMLParser

ROOT = Path(__file__).resolve().parents[1]
THEME = ROOT / "wordpress" / "astra-child"


class PublicPageAudit(HTMLParser):
    def __init__(self):
        super().__init__()
        self.main_count = 0
        self.h1_count = 0
        self.canonical_count = 0
        self.description_count = 0
        self.jsonld_count = 0
        self.images_missing_alt = 0
        self.external_scripts = 0
        self.stylesheets = 0

    def handle_starttag(self, tag, attrs):
        values = dict(attrs)
        tag = tag.lower()
        if tag == "main":
            self.main_count += 1
        elif tag == "h1":
            self.h1_count += 1
        elif tag == "link" and "canonical" in values.get("rel", "").lower().split():
            self.canonical_count += 1
        elif tag == "meta" and values.get("name", "").lower() == "description":
            self.description_count += 1
        elif tag == "script" and values.get("type", "").lower() == "application/ld+json":
            self.jsonld_count += 1
        elif tag == "img" and "alt" not in values:
            self.images_missing_alt += 1
        if tag == "script" and values.get("src"):
            self.external_scripts += 1
        elif tag == "link" and "stylesheet" in values.get("rel", "").lower().split():
            self.stylesheets += 1


def local_checks():
    failures = []
    required = ["header.php", "footer.php", "single.php", "page.php", "archive.php", "404.php", "listen.php", "listen-everywhere.js", "link-hub.php", "link-hub.css", "link-hub.js", "inc/link-hub.php", "inc/listen-everywhere.php", "inc/knowledge-quality.php", "inc/intelligence-pipeline.php", "inc/health-autopilot.php", "inc/editorial-composer.php", "inc/rss-editorial-ingestion.php", "inc/editorial-presentations.php", "inc/page-one-growth.php", "inc/seo-evidence.php"]
    for name in required:
        if not (THEME / name).exists():
            failures.append(f"missing {name}")
    css = (THEME / "mirror-talk-site.css").read_text()
    single = (THEME / "single.php").read_text()
    functions = (THEME / "functions.php").read_text()
    expectations = {
        "visible keyboard focus": ":focus-visible" in css,
        "reduced motion": "prefers-reduced-motion" in css,
        "mobile reflow": "@media (max-width:" in css,
        "44px controls": "min-block-size: 44px" in css,
        "semantic main": '<main id="primary"' in single,
        "knowledge engine loaded": "inc/knowledge-quality.php" in functions,
        "resilient intelligence pipeline loaded": "inc/intelligence-pipeline.php" in functions,
        "editorial composer loaded": "inc/editorial-composer.php" in functions,
        "citation brief rendered": "mirrortalk_render_citation_brief" in single,
        "listen route loaded": "inc/listen-everywhere.php" in functions,
        "listen route canonical": "mirror_listen" in (THEME / "inc" / "intelligence-seo.php").read_text(),
        "owned link hub loaded": "inc/link-hub.php" in functions,
        "owned link hub route": "mirror_links" in (THEME / "inc" / "link-hub.php").read_text(),
        "owned link hub canonical": "mirror_links" in (THEME / "inc" / "intelligence-seo.php").read_text(),
        "owned link hub measured": "link_hub_action" in (THEME / "inc" / "intelligence-dashboard.php").read_text(),
        "unverified platforms hidden": "'enabled'=>0" in (THEME / "inc" / "listen-everywhere.php").read_text(),
        "pipeline stages isolated": all(marker in (THEME / "inc" / "intelligence-pipeline.php").read_text() for marker in ("intelligence_quality_stage", "intelligence_recommendations_stage", "intelligence_knowledge_stage")),
        "pipeline watchdog enabled": "mirrortalk_pipeline_watchdog" in (THEME / "inc" / "intelligence-pipeline.php").read_text(),
        "pipeline requires corrective stage": "'quality','repairs','recommendations','knowledge'" in (THEME / "inc" / "intelligence-pipeline.php").read_text(),
        "health repairs are reversible": "_mirrortalk_health_autopilot_snapshot_" in (THEME / "inc" / "health-autopilot.php").read_text(),
        "health repair batches are bounded": "max(1, min(3" in (THEME / "inc" / "health-autopilot.php").read_text(),
        "RSS editorial pipeline loaded": "inc/rss-editorial-ingestion.php" in functions,
        "RSS drafts stay unpublished": "'post_status'=>'draft'" in (THEME / "inc" / "rss-editorial-ingestion.php").read_text(),
        "RSS background batches bounded": "MIRRORTALK_RSS_INGESTION_BATCH" in (THEME / "inc" / "rss-editorial-ingestion.php").read_text(),
        "RSS source evidence protected": "editorial-review-required" in (THEME / "inc" / "rss-editorial-ingestion.php").read_text(),
        "RSS workflow runs automatically": "mirrortalk_rss_ingestion_daily" in (THEME / "inc" / "rss-editorial-ingestion.php").read_text(),
        "RSS publication has quality gate": "mirrortalk_rss_ingestion_publish_if_ready" in (THEME / "inc" / "rss-editorial-ingestion.php").read_text(),
        "editorial presentations loaded": "inc/editorial-presentations.php" in functions,
        "content-led archive profiles": "mirrortalk_editorial_profile" in (THEME / "inc" / "editorial-presentations.php").read_text(),
        "cinematic major-conversation gate": "mirrortalk_is_major_conversation" in (THEME / "inc" / "editorial-presentations.php").read_text(),
        "legacy semantic formatter loaded": "inc/content-normalizer.php" in functions,
        "semantic headings repaired": "mirrortalk_semantic_heading_candidate" in (THEME / "inc" / "content-normalizer.php").read_text(),
        "semantic lists repaired": "mirrortalk_semantic_repair_paragraph_runs" in (THEME / "inc" / "content-normalizer.php").read_text(),
        "semantic chapters accessible": "mt-semantic-chapters" in css and "Episode chapters" in (THEME / "inc" / "content-normalizer.php").read_text(),
        "semantic repair runs before composer": "'mirrortalk_normalize_editorial_content', 20" in (THEME / "inc" / "content-normalizer.php").read_text(),
        "plain URLs are safely linkified": all(marker in (THEME / "inc" / "content-normalizer.php").read_text() for marker in ("mirrortalk_autolink_plain_urls", "wp_http_validate_url", "noopener noreferrer external", "mirrortalk_autolink_is_known_broken")),
        "URL whitespace entities stay outside links": "(?:nbsp|#160|#x0*a0)" in (THEME / "inc" / "content-normalizer.php").read_text(),
        "automatic links are reversible": "'automatic_links'" in (THEME / "inc" / "editorial-composer-v2.php").read_text(),
        "page-one growth loaded": "inc/page-one-growth.php" in functions,
        "page-one opportunities prioritize positions 4-20": "$position >= 4 && $position <= 20" in (THEME / "inc" / "page-one-growth.php").read_text(),
        "page-one changes are reversible": "mirrortalk_page_one_restore" in (THEME / "inc" / "page-one-growth.php").read_text(),
        "thin taxonomies are excluded safely": "mirrortalk_taxonomy_indexable" in (THEME / "inc" / "seo-evidence.php").read_text() and "noindex" in (THEME / "inc" / "seo-evidence.php").read_text(),
        "ranking readiness uses evidence": all(marker in (THEME / "inc" / "seo-evidence.php").read_text() for marker in ("minimum_90_day_evidence", "nonbrand_growth", "top10_query_growth", "organic_listens", "field_core_web_vitals")),
        "governance covers query ownership and portfolio review": all(marker in (THEME / "inc" / "seo-evidence.php").read_text() for marker in ("mirrortalk_query_ownership_map", "mirrortalk_content_portfolio_audit", "review_before_canonical_change")),
        "operations alert on stale evidence and privacy": all(marker in (THEME / "inc" / "seo-evidence.php").read_text() for marker in ("search_data_stale", "indexnow_failed", "sitemap_count_shift", "private_key_in_public_graph")),
        "duplicates remain review-led": "editorial_review_only" in (THEME / "inc" / "seo-evidence.php").read_text(),
        "cannibalization stays review-led": "editorial_review" in (THEME / "inc" / "page-one-growth.php").read_text(),
        "broken links require GET confirmation": "mirrortalk_seo_confirm_link" in (THEME / "inc" / "seo-platform.php").read_text(),
        "broken links are cleaned per source": "md5($post->ID . '|' . $url)" in (THEME / "inc" / "seo-platform.php").read_text(),
        "broken-link cleanup is bounded": "mirrortalk_seo_cleanup_broken_links_continue" in (THEME / "inc" / "seo-platform.php").read_text(),
        "public security headers": all(marker in (THEME / "inc" / "production-hardening.php").read_text() for marker in ("X-Content-Type-Options", "X-Frame-Options", "Referrer-Policy", "Permissions-Policy", "Strict-Transport-Security")),
    }
    failures.extend(label for label, passed in expectations.items() if not passed)
    return failures


def remote_checks(base):
    failures = []
    for path in ("/", "/listen/", "/listen-connect/", "/podcast-episodes/", "/blog/", "/ask-mirror-talk/", "/contact/", "/llms.txt", "/mirror-talk-sitemap/"):
        url = base.rstrip("/") + path
        try:
            request = urllib.request.Request(url, headers={"User-Agent": "MirrorTalkReleaseGate/1.0"})
            with urllib.request.urlopen(request, timeout=20) as response:
                body = response.read(2_000_000).decode("utf-8", "replace")
                if response.status != 200:
                    failures.append(f"{path}: HTTP {response.status}")
                if path in ("/", "/listen/", "/listen-connect/", "/podcast-episodes/", "/blog/", "/ask-mirror-talk/", "/contact/"):
                    audit = PublicPageAudit()
                    audit.feed(body)
                    owned_surface = path in ("/", "/listen/", "/listen-connect/", "/podcast-episodes/", "/blog/")
                    script_budget = 12 if owned_surface else 20
                    style_budget = 6 if owned_surface else 12
                    for label, valid in (
                        ("one main landmark", audit.main_count == 1),
                        ("one H1", audit.h1_count == 1),
                        ("one canonical", audit.canonical_count == 1),
                        ("one meta description", audit.description_count == 1),
                        ("JSON-LD graph", audit.jsonld_count >= 1),
                        ("image alt attributes", audit.images_missing_alt == 0),
                        (f"{script_budget} or fewer external scripts", audit.external_scripts <= script_budget),
                        (f"{style_budget} or fewer stylesheets", audit.stylesheets <= style_budget),
                        ("HTML below 250 KB", len(body.encode("utf-8")) <= 250_000),
                    ):
                        if not valid:
                            failures.append(f"{path}: expected {label}")
        except Exception as error:
            failures.append(f"{path}: {error}")
    return failures


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--url", help="Optional staging or production origin")
    args = parser.parse_args()
    failures = local_checks() + (remote_checks(args.url) if args.url else [])
    print(json.dumps({"passed": not failures, "failures": failures}, indent=2))
    return 1 if failures else 0


if __name__ == "__main__":
    sys.exit(main())
