from pathlib import Path


THEME = Path(__file__).parents[1] / "wordpress" / "astra-child"


def test_serp_metadata_module_is_loaded_before_seo_output():
    functions = (THEME / "functions.php").read_text()
    assert "inc/serp-metadata.php" in functions
    assert functions.index("inc/serp-metadata.php") < functions.index("inc/intelligence-seo.php")
    module = (THEME / "inc" / "serp-metadata.php").read_text()
    assert "function mirrortalk_serp_title" in module
    assert "function mirrortalk_serp_description" in module
    assert "function mirrortalk_serp_description_output" in module
    assert "function mirrortalk_serp_title_output" in module


def test_descriptions_are_complete_and_never_ellipsis_trimmed():
    module = (THEME / "inc" / "serp-metadata.php").read_text()
    platform = (THEME / "inc" / "seo-platform.php").read_text()
    core = (THEME / "inc" / "intelligence-seo.php").read_text()
    # The legacy 158-character cut and its ellipsis tail must not come back.
    assert "MIRRORTALK_SERP_DESC_MAX" in module
    assert "rtrim($candidate" in platform
    assert "…" not in platform.split("function mirrortalk_seo_description_candidate", 1)[1].split("function ", 1)[0]
    assert "wp_trim_words(mirrortalk_seo_description($post_id), 30" not in core
    assert "mirrortalk_serp_description_output($custom, $post_id)" in core
    assert "mirrortalk_serp_description_output($excerpt, $post_id)" in core


def test_titles_reject_dangling_endings_and_double_branding():
    module = (THEME / "inc" / "serp-metadata.php").read_text()
    assert "mirrortalk_serp_stopwords" in module
    assert "mirrortalk_serp_dangling" in module
    assert "Never produce \"Mirror Talk ... | Mirror Talk\"" in module
    assert "MIRRORTALK_SERP_TITLE_LIMIT" in module
    assert "mirrortalk_serp_title_output($candidate" in (THEME / "inc" / "intelligence-seo.php").read_text()


def test_repair_is_bounded_reversible_and_capability_checked():
    module = (THEME / "inc" / "serp-metadata.php").read_text()
    assert "current_user_can('manage_mirrortalk_seo')" in module
    assert "check_admin_referer('mirrortalk_serp_repair_start')" in module
    assert "_mirrortalk_seo_auto_lock" in module
    assert "_mirrortalk_serp_previous" in module
    assert "array_slice((array) $queue['ids'], $offset, max(1, min(80, (int) $limit)))" in module
    assert "mirrortalk_runtime_queue('mirrortalk_serp_repair_batch'" in module
    assert "mirrortalk_indexnow_queue_url" in module
    assert "function mirrortalk_serp_restore_post" in module


def test_quality_guardian_reports_metadata_and_duplicate_titles():
    quality = (THEME / "inc" / "knowledge-quality.php").read_text()
    evidence = (THEME / "inc" / "seo-evidence.php").read_text()
    assert "mirrortalk_serp_quality_issues" in quality
    assert "duplicate_title" in quality
    assert "truncated_description" in (THEME / "inc" / "serp-metadata.php").read_text()
    assert "dangling_title" in (THEME / "inc" / "serp-metadata.php").read_text()
    assert "'identical_title'" in evidence
    assert "mirrortalk_serp_title_key" in evidence
    assert "editorial_review_only" in evidence


def test_discovery_surfaces_include_blog_hub_and_search_action():
    core = (THEME / "inc" / "intelligence-seo.php").read_text()
    assert "home_url('/blog/')" in core
    assert "SearchAction" in core and "query-input" in core
    assert "'webFeed'" in core
    assert "numberOfEpisodes" in core


def test_dashboard_exposes_search_metadata_panel():
    dashboard = (THEME / "inc" / "intelligence-dashboard.php").read_text()
    assert "mirrortalk_serp_metadata_panel" in dashboard
    assert 'href="#search-metadata"' in dashboard
    assert 'id="search-metadata"' in (THEME / "inc" / "serp-metadata.php").read_text()


def test_topic_pagination_route_and_canonical_are_paged_aware():
    journey = (THEME / "inc" / "journey.php").read_text()
    core = (THEME / "inc" / "intelligence-seo.php").read_text()
    assert "page/([0-9]{1,})" in journey
    assert "&paged=$matches[2]" in journey
    assert "trailingslashit($topic_base) . 'page/'" in core


def test_episode_invitation_uses_the_current_episode_audio():
    listen = (THEME / "inc" / "listen-everywhere.php").read_text()
    single = (THEME / "single.php").read_text()
    assert "function mirrortalk_render_listen_invitation($context = 'home', $post_id = 0)" in listen
    assert "_mt_rss_audio_url" in listen
    assert "mirrortalk_render_listen_invitation('episode', get_the_ID())" in single


def test_public_ajax_preview_and_answer_output_are_hardened():
    functions = (THEME / "functions.php").read_text()
    widget = (THEME / "ask-mirror-talk.php").read_text()
    script = (THEME / "ask-mirror-talk.js").read_text()
    # Preview mode must require an authenticated editor.
    assert "is_user_logged_in() && current_user_can('edit_posts')" in functions
    # The proxy forwards a validated client address.
    assert "HTTP_CF_CONNECTING_IP" in widget and "FILTER_VALIDATE_IP" in widget
    assert "$headers['X-Forwarded-For'] = $client_ip" in widget
    assert "MIRROR_TALK_PROXY_SECRET" in widget
    assert "$headers['X-Mirror-Visitor-IP'] = $client_ip" in widget
    assert "$headers['X-Mirror-Proxy-Secret'] = $proxy_secret" in widget
    # Remote answer text is escaped before the markdown subset runs.
    assert "text = escapeHtml(text);" in script


def test_title_truncation_detects_true_fragments_only():
    module = (THEME / "inc" / "serp-metadata.php").read_text()
    assert "function mirrortalk_serp_title_is_truncated" in module
    assert "mirrortalk_serp_unmatched_open($core)" in module
    assert "$weak = array(" in module
    assert "unmatched opening bracket" in module


def test_duplicate_consolidation_is_reversible_and_redirect_source_aware():
    module = (THEME / "inc" / "serp-metadata.php").read_text()
    assert "function mirrortalk_serp_consolidate_duplicates" in module
    assert "duplicate_title_consolidation" in module
    assert "function mirrortalk_serp_is_redirect_source" in module
    assert "check_admin_referer('mirrortalk_serp_consolidate_duplicates')" in module
    assert "update_option('mirrortalk_redirects'" in module
    assert "mirrortalk_duplicate_consolidation_log" in module


def test_topic_titles_fit_and_sitemap_skips_redirect_sources():
    core = (THEME / "inc" / "intelligence-seo.php").read_text()
    journey = (THEME / "inc" / "journey.php").read_text()
    assert "%s Conversations | Mirror Talk" in core
    assert "isset($redirects[$path])" in core
    assert "Explore conversations about meaning" in journey
    assert "Explore grounded reflections on trauma" in journey


def test_audit_measures_rendered_output_and_reports_collisions():
    module = (THEME / "inc" / "serp-metadata.php").read_text()
    assert "Measure what visitors and crawlers actually receive" in module
    assert "$title = mirrortalk_serp_title_output(" in module
    assert "$description = mirrortalk_serp_description_output(" in module
    assert "$summary['rendered_collisions']" in module
    assert "Rendered title collisions for editorial review" in module
    assert "They are not exact duplicates, so they are left untouched for editorial review." in module


def test_truncation_ignores_deliberate_parenthetical_drops():
    module = (THEME / "inc" / "serp-metadata.php").read_text()
    assert "$remainder = trim((string) substr($post_title" in module
    assert "$remainder[0] === '('" in module
