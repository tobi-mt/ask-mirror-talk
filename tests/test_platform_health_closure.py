from pathlib import Path


THEME_DIR = Path(__file__).parents[1] / "wordpress" / "astra-child"


def test_production_debug_and_overdue_cron_are_repaired_at_source():
    hardening = (THEME_DIR / "inc" / "production-hardening.php").read_text()

    assert "mirrortalk_harden_production_debug_config" in hardening
    assert "WP_DEBUG_LOG" in hardening and "WP_DEBUG_DISPLAY" in hardening
    assert "wp_get_environment_type() !== 'production'" in hardening
    assert "file_put_contents($temporary, $updated, LOCK_EX)" in hardening
    assert "hash('sha256', $verified)" in hardening
    assert "mirrortalk_recover_overdue_jetpack_scan" in hardening
    assert "jetpack_scan_refresh_states_event" in hardening
    assert "wp_unschedule_event" in hardening


def test_link_cleanup_handles_retired_routes_and_nested_external_hosts():
    seo = (THEME_DIR / "inc" / "seo-platform.php").read_text()

    assert "home_url('/mt-podcast-episodes/')" in seo
    assert "home_url('/podcast-episodes/')" in seo
    assert "PREG_OFFSET_CAPTURE" in seo
    assert "mirrortalk_broken_cleanup_completed" in seo
    assert "mirrortalk_pipeline_request('link-repair')" in seo
    assert "mirrortalk_clean_link_guardian_version', '2.0.0'" in seo
    assert "mirrortalk_seo_link_matches_crawl_url" in seo
    assert "'_wp_old_slug'" in seo
    assert "rawurldecode($value)" in seo
    assert "resolved_at_source" in seo
    assert "'resolved'=>$resolved" in seo


def test_transcript_following_does_not_add_smooth_scroll_inp_work():
    player = (THEME_DIR / "listen-connect.js").read_text()

    assert "requestAnimationFrame" in player
    assert "behavior: 'auto'" in player
    assert "behavior: 'smooth'" not in player


def test_public_security_headers_are_conservative_and_complete():
    hardening = (THEME_DIR / "inc" / "production-hardening.php").read_text()

    assert "mirrortalk_public_security_headers" in hardening
    for header in (
        "X-Content-Type-Options",
        "X-Frame-Options",
        "Referrer-Policy",
        "Permissions-Policy",
        "Strict-Transport-Security",
    ):
        assert header in hardening
    assert "Content-Security-Policy']" not in hardening
    assert "is_ssl()" in hardening
    assert "header_remove('X-Powered-By')" in hardening


def test_owned_surfaces_drop_legacy_runtime_cost_and_preload_responsive_lcp_art():
    functions = (THEME_DIR / "functions.php").read_text()

    assert "'jquery', 'jquery-core', 'jquery-migrate', 'astra-theme-js'" in functions
    assert "'/astra-addon/'" in functions
    assert "'/themes/astra/assets/js/'" in functions
    assert "mirror-talk-hero-atmosphere-900.avif" in functions
    assert "media=\"(max-width: 900px)\"" in functions
    assert "mirror-talk-hero-atmosphere-1600.avif" in functions


def test_listen_route_owns_mobile_controls_without_floating_collisions():
    player = (THEME_DIR / "inc" / "listen-and-connect.php").read_text()
    journey = (THEME_DIR / "inc" / "journey.php").read_text()
    css = (THEME_DIR / "mirror-talk-site.css").read_text()

    assert "get_query_var('mirror_listen')" in player
    assert "get_query_var('mirror_listen')" in journey
    assert "font-size:clamp(2.65rem,13vw,3.65rem)" in css
    assert "overflow-wrap:anywhere" in css


def test_not_found_page_preserves_mobile_safe_area_and_width():
    css = (THEME_DIR / "mirror-talk-site.css").read_text()

    assert ".mt-not-found { display: grid; box-sizing: border-box; width: 100%; max-width: 100%" in css
    assert "env(safe-area-inset-left)" in css
    assert ".mt-not-found * { box-sizing: border-box; }" in css
