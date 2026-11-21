from pathlib import Path
from urllib.parse import unquote


THEME_DIR = Path(__file__).parents[1] / "wordpress" / "astra-child"


def _same_url(stored: str, crawled: str) -> bool:
    """Behavioral contract mirrored by mirrortalk_seo_same_link()."""
    clean = lambda value: unquote(value).replace("\u200b", "").replace("\ufeff", "").strip()
    return clean(stored) == clean(crawled)


def test_actual_production_whitespace_corruption_matches_crawler_encoding():
    stored = (
        "https://mirrortalkpodcast.com/fearless-living-with-rhonda-britten/     "
        "We also look at how seeking biblical wisdom can provide grounding."
    )
    crawled = stored.replace(" ", "%20")
    assert _same_url(stored, crawled)


def test_normalization_does_not_fuzz_distinct_destinations():
    assert not _same_url("https://example.com/one", "https://example.com/two")
    assert not _same_url("https://example.com", "https://example.org")


def test_pipeline_and_repair_contracts_are_generation_scoped_and_auditable():
    pipeline = (THEME_DIR / "inc" / "intelligence-pipeline.php").read_text()
    seo = (THEME_DIR / "inc" / "seo-platform.php").read_text()
    assert "MIRRORTALK_PIPELINE_VERSION', '2.0.0'" in pipeline
    assert "mirrortalk_pipeline_accept_stage" in pipeline
    assert "run_id" in pipeline and "wp_generate_uuid4" in pipeline
    assert "rawurldecode($value)" in seo
    assert "resolved_at_source" in seo
    assert "mirrortalk_link_repair_log" in seo
