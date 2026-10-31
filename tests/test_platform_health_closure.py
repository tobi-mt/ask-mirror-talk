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
    assert "mirrortalk_clean_link_guardian_version', '1.3.0'" in seo


def test_transcript_following_does_not_add_smooth_scroll_inp_work():
    player = (THEME_DIR / "listen-connect.js").read_text()

    assert "requestAnimationFrame" in player
    assert "behavior: 'auto'" in player
    assert "behavior: 'smooth'" not in player
