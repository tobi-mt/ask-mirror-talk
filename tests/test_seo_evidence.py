from pathlib import Path


THEME = Path(__file__).parents[1] / "wordpress" / "astra-child"


def test_thin_taxonomies_are_noindexed_and_removed_from_sitemap():
    core = (THEME / "inc" / "intelligence-seo.php").read_text()
    evidence = (THEME / "inc" / "seo-evidence.php").read_text()
    assert "mirrortalk_taxonomy_indexable(get_queried_object())" in core
    assert "mirrortalk_taxonomy_indexable($term)" in core
    assert "$robots['noindex'] = true" in core and "$robots['follow'] = true" in core
    assert "missing_editorial_description" in evidence
    assert "too_few_posts" in evidence
    assert "_mirrortalk_index_control" in evidence
    assert "mirrortalk_taxonomy_index_nonce" in evidence
    assert "current_user_can('manage_categories')" in evidence
    assert "mirrortalk_flush_discovery_documents" in evidence


def test_performance_claims_require_real_longitudinal_evidence():
    evidence = (THEME / "inc" / "seo-evidence.php").read_text()
    for marker in (
        "google_connected", "bing_connected", "minimum_90_day_evidence",
        "search_click_growth", "nonbrand_growth", "top10_query_growth",
        "field_core_web_vitals", "no_high_severity_quality_issues",
    ):
        assert marker in evidence
    assert "mirrortalk_search_performance" in evidence
    assert "mirrortalk_organic_listen_conversions" in evidence
    assert "mirrortalk_cwv_p75" in evidence and "ceil(count($items)*.75)" in evidence
    assert "!in_array(false,$gates,true)" in evidence


def test_duplicate_governance_and_scorecards_are_bounded_and_reversible():
    evidence = (THEME / "inc" / "seo-evidence.php").read_text()
    assert "editorial_review_only" in evidence
    assert "distinct_intent_no_shared_query" in evidence
    assert "requires_review" in evidence
    assert "numberposts'=>250" in evidence
    assert "array_slice($queue,0,100)" in evidence
    assert "mirrortalk_seo_weekly_scorecards" in evidence
    assert "mirrortalk_seo_monthly_scorecards" in evidence
    assert "never deletes, redirects, canonicalizes or merges" in evidence


def test_evidence_layer_is_loaded_and_visible_in_intelligence_dashboard():
    functions = (THEME / "functions.php").read_text()
    dashboard = (THEME / "inc" / "intelligence-dashboard.php").read_text()
    assert "inc/seo-evidence.php" in functions
    assert "mirrortalk_seo_evidence_panel" in dashboard
    assert "#seo-evidence" not in dashboard  # rendered by the dedicated module


def test_search_surfaces_have_complete_metadata_and_noindex_controls():
    core = (THEME / "inc" / "intelligence-seo.php").read_text()
    assert "is_page('insights')" in core
    assert "is_page('podcast-episodes')" in core
    assert "$request_path === '/podcast-episodes'" in core
    assert "if (is_404() || is_search())" in core
    assert "$robots['noindex'] = true" in core
    assert "$robots['follow'] = true" in core


def test_governance_cycle_covers_all_review_only_growth_controls():
    evidence = (THEME / "inc" / "seo-evidence.php").read_text()
    assert "mirrortalk_query_ownership_map" in evidence
    assert "review_before_canonical_change" in evidence
    assert "mirrortalk_content_portfolio_audit" in evidence
    assert "review_noindex" in evidence and "review_consolidation" in evidence
    assert "recommendation_only" in evidence
    assert "'numberposts'=>1000" in evidence and "'bounded_limit'=>1000" in evidence
    assert "mirrortalk_seo_governance_cycle" in evidence


def test_operational_health_detects_stale_jobs_and_private_graph_fields():
    evidence = (THEME / "inc" / "seo-evidence.php").read_text()
    for marker in (
        "search_data_stale", "indexnow_failed",
        "runtime_failure", "sitemap_count_shift", "private_key_in_public_graph",
        "mirrortalk_weekly_seo_report", "mirrortalk_quality_guardian_daily",
    ):
        assert marker in evidence
    assert "visitor_hash|remote_addr|email|private_reflection|question_text" in evidence
    assert "severity'=>'critical'" in evidence


def test_public_redirects_use_a_read_only_autoloaded_map():
    hardening = (THEME / "inc" / "production-hardening.php").read_text()
    assert "function mirrortalk_redirect_map_build" in hardening
    assert "update_option('mirrortalk_redirect_map', $map, true)" in hardening
    assert "remove_action('template_redirect', 'mirrortalk_redirect_request', 1)" in hardening
    assert "add_action('template_redirect', function () {" in hardening
    assert "}, 0);" in hardening
    assert "pre_update_option_mirrortalk_redirects" in hardening
