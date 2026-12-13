from pathlib import Path


THEME = Path(__file__).parents[1] / "wordpress" / "astra-child"


def read(path):
    return (THEME / path).read_text()


def test_learning_loop_ingests_spotify_and_excludes_partial_day():
    health = read("inc/health-autopilot.php")
    assert "function mirrortalk_autonomy_parse_spotify_csv" in health
    assert "function mirrortalk_autonomy_import_spotify" in health
    assert "function mirrortalk_autonomy_spotify_summary" in health
    assert "function mirrortalk_autonomy_episode_lifts" in health
    assert "if ($date >= $today) continue;" in health
    assert "current_time('Y-m-d')" in health


def test_learning_loop_has_real_safety_guardrails():
    health = read("inc/health-autopilot.php")
    journey = read("inc/journey.php")
    assert "function mirrortalk_autonomy_post_locked" in health
    assert "_mirrortalk_seo_auto_lock" in health
    assert "_mirrortalk_meta_title_manual" in health
    assert "cooldown_days" in health
    assert "mirrortalk_autonomy_apply_post" in journey
    assert "mirrortalk_composer_v2_snapshot($post_id)" in journey
    assert "mirrortalk_composer_v2_run($post_id, true)" in journey
    assert "max_actions" in journey
    assert "dry_run" in journey
    assert "status' => 'applied'" in journey


def test_learning_loop_measures_and_pauses_underperformers():
    journey = read("inc/journey.php")
    assert "function mirrortalk_autonomy_measure_actions" in journey
    assert "30 * DAY_IN_SECONDS" in journey
    assert "outcome" in journey
    assert "success rate falls below 40%" in journey
    assert "mirrortalk_autonomy_paused" in journey
    assert "mirrortalk_autonomy_stats" in journey


def test_learning_loop_admin_is_nonce_protected():
    journey = read("inc/journey.php")
    assert "add_submenu_page('mirror-talk-intelligence'" in journey
    assert "mirror-talk-learning" in journey
    assert "manage_mirrortalk_seo" in journey
    for action in ("import", "settings", "refresh", "cycle", "apply"):
        assert f"admin_post_mirrortalk_autonomy_{action}" in journey
    assert "check_admin_referer('mirrortalk_autonomy_import')" in journey
    assert "check_admin_referer('mirrortalk_autonomy_cycle')" in journey
    assert "check_admin_referer('mirrortalk_autonomy_apply_'" in journey


def test_learning_loop_never_claims_to_rewrite_body_copy():
    journey = read("inc/journey.php")
    assert "does not rewrite body copy" in journey
    assert "It never publishes, deletes, rewrites body copy or changes redirects." in journey
    assert "Spotify and quality findings are prioritised for editorial review" in journey
    assert "Apply metadata refresh" in journey
