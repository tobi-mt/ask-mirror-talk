from pathlib import Path


THEME = Path(__file__).parents[1] / "wordpress" / "astra-child"


def read(path):
    return (THEME / path).read_text()


def test_composer_has_archive_search_and_public_url_controls():
    hardening = read("inc/production-hardening.php")
    assert "posts_where" in hardening
    assert "post_title LIKE %s" in hardening
    assert "No content matches this search." in hardening
    assert "Public URL" in hardening
    assert "Search " in hardening
    assert "mt-composer-admin" in hardening


def test_composer_mobile_controls_stay_reachable():
    hardening = read("inc/production-hardening.php")
    assert "position: sticky" in hardening
    assert "mt-composer-admin table td:last-child" in hardening
    assert "mirror-talk-intelligence_page_mirror-talk-composer" in hardening
    assert "flex-wrap: wrap" in hardening


def test_story_studio_uses_the_full_episode_inventory_with_search():
    story = read("inc/editorial-story-studio.php")
    assert "mirrortalk_rss_ingestion_inventory" in story
    assert "array_slice($episodes, 0, 600)" in story
    assert "$seen_audio" in story
    assert "Find an episode" in story
    assert "mt-story-episode-search" in story
    assert "add_action('admin_footer-post.php'" in story
    assert "add_action('admin_footer-post-new.php'" in story


def test_growth_studio_archive_search_dedupe_and_copy_feedback():
    growth = read("inc/growth-studio.php")
    assert "mirrortalk_growth_pick_episodes" in growth
    assert "mirrortalk_growth_episode_similar" in growth
    assert "episode_search" in growth
    assert "Find an episode" in growth
    assert "Copy %s" in growth
    assert "setTimeout(function () { if (!settled) fallback(); }, 800)" in growth
    assert "mt-growth-picker select" in growth


def test_rss_admin_is_paginated_searchable_and_truthful():
    rss = read("inc/rss-editorial-ingestion.php")
    assert "Search episodes" in rss
    assert "Showing %1$d–%2$d of %3$d inventory records." in rss
    assert "$matched" in rss
    assert "array($matched, __('Matched', 'astra-child'))" in rss
    assert "Progress:" in rss
    assert "This run:" in rss
    assert "paginate_links" in rss
    assert "Refresh status" in rss


def test_seo_admin_hides_duplicate_setup_and_guards_disconnect():
    hardening = read("inc/production-hardening.php")
    assert "mt-admin-jump" in hardening
    assert "Disconnect this search engine and erase its stored credentials?" in hardening
    assert "Google Search Console" in hardening
    assert "Bing Webmaster Tools" in hardening
    assert "mt-seo-section-" in hardening
    assert "Restore false-positive titles" in hardening
    assert "Remove assignment" in hardening


def test_listening_platform_fields_have_accessible_names():
    hardening = read("inc/production-hardening.php")
    assert "Platform name" in hardening
    assert "Destination URL" in hardening
    assert "Verification evidence" in hardening
    assert "fieldLabels" in hardening


def test_mobile_admin_tables_and_navigation_are_scoped():
    hardening = read("inc/production-hardening.php")
    assert 'body[class*="mirror-talk"] #wpbody-content table.widefat' in hardening
    assert "overflow-x: auto" in hardening
    assert "body.toplevel_page_mirror-talk-intelligence .mti-tabs" in hardening
    assert "grid-template-columns: repeat(auto-fit, minmax(110px, 1fr))" in hardening


def test_reviewed_collision_tool_is_complete_and_reversible():
    hardening = read("inc/production-hardening.php")
    assert "function mirrortalk_reviewed_collision_plan" in hardening
    assert "reviewed_rendered_title_collision" in hardening
    assert "mirror-talk-collisions" in hardening
    assert "Sometimes Life Shakes You Up (3D Sound)" in hardening
    assert "Eric Winters: Courage & Self-Leadership, Pt 1" in hardening
    assert "Overcoming Porn Addiction: J.K. Emezi" in hardening
    assert "/why-manifestation-isnt-working-resistance-self-love-divine-timing-kelsey-aida/" in hardening
    assert "update_option('mirrortalk_redirects'" in hardening
    assert "No posts will be deleted" in hardening


def test_permanent_redirects_are_edge_cacheable():
    hardening = read("inc/production-hardening.php")
    assert "Cache-Control: public, max-age=3600" in hardening
    assert "CDN-Cache-Control: public, max-age=3600" in hardening
    assert "X-LiteSpeed-Cache-Control: public,max-age=3600" in hardening


def test_growth_picker_excludes_redirect_sources():
    growth = read("inc/growth-studio.php")
    assert "mirrortalk_serp_is_redirect_source" in growth


def test_knowledge_trust_box_is_grouped_and_guided():
    taxonomy = read("inc/guarded-taxonomy.php")
    assert "mt-knowledge-summary" in taxonomy
    assert "Guest & sources" in taxonomy
    assert "Editorial knowledge" in taxonomy
    assert "Trust & review" in taxonomy
    assert "Mark reviewed today" in taxonomy
    assert "data-mt-knowledge-trust" in taxonomy
    assert "Only verified facts" in taxonomy


def test_taxonomy_hub_mapping_surfaces_coverage_gaps():
    taxonomy = read("inc/guarded-taxonomy.php")
    assert "function mirrortalk_taxonomy_hub_map" in taxonomy
    assert "topic-map categories approved" in taxonomy
    assert "Select topic hubs" in taxonomy
    assert "No existing category matches these topic hubs" in taxonomy


def test_composer_report_groups_and_filters_decisions():
    taxonomy = read("inc/guarded-taxonomy.php")
    assert "mt-composer-summary" in taxonomy
    assert "data-mt-composer-filter" in taxonomy
    assert "No decisions match this view." in taxonomy
    assert "data-mt-group-header" in taxonomy
    assert "Approve current decisions|Recompose|Preview composed page" in taxonomy


def test_quality_issues_measure_rendered_output():
    serp = read("inc/serp-metadata.php")
    assert "$stored_title" in serp
    assert "$stored_description" in serp
    assert "Measure the public output" in serp
    assert "mirrortalk_serp_title_output($stored_title" in serp
