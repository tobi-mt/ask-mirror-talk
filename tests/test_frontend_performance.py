from pathlib import Path


THEME = Path(__file__).parents[1] / "wordpress" / "astra-child"


def test_minified_assets_exist_and_are_used():
    for name in ("ask-mirror-talk.min.js", "ask-mirror-talk.min.css",
                 "mirror-talk-site.min.js", "mirror-talk-site.min.css",
                 "listen-connect.min.js", "intelligence.min.js",
                 "analytics-addon.min.js", "ask-mirror-talk-premium.min.js"):
        assert (THEME / name).exists(), name
    functions = (THEME / "functions.php").read_text()
    assert "function mirrortalk_asset_relative" in functions
    assert "function mirrortalk_asset_uri" in functions
    assert "mirrortalk_asset_uri('mirror-talk-site.css')" in functions
    assert "mirrortalk_asset_uri('mirror-talk-site.js')" in functions
    ask = (THEME / "ask-mirror-talk.php").read_text()
    assert "mirrortalk_asset_uri('ask-mirror-talk.js')" in ask
    assert "mirrortalk_asset_uri('analytics-addon.js')" in ask


def test_analytics_has_no_poll_or_global_fetch_patch():
    script = (THEME / "analytics-addon.js").read_text()
    assert "setInterval(checkGlobal" not in script
    assert "window.fetch = function" not in script
    assert "listenForQALogId" in script
    assert "mt:qa-log-id" in script


def test_widget_publishes_qa_log_event_without_polling():
    script = (THEME / "ask-mirror-talk.js").read_text()
    assert "function publishQALogId" in script
    assert "new CustomEvent('mt:qa-log-id'" in script
    assert "publishQALogId(event.qa_log_id)" in script
    assert "publishQALogId(data.qa_log_id || null)" in script


def test_qotd_never_blocks_a_visitor_on_the_remote_api():
    qotd = (THEME / "inc" / "question-of-the-day.php").read_text()
    start = qotd.index("function mirrortalk_get_question_of_the_day")
    end = qotd.index("add_action('mirrortalk_refresh_qotd'", start)
    assert "wp_remote_get" not in qotd[start:end]
    assert "wp_schedule_single_event" in qotd[start:end]
    assert "function mirrortalk_qotd_fetch_api" in qotd


def test_carousel_has_accessible_controls_and_lazy_slides():
    template = (THEME / "page-templates" / "mirror-talk-home.php").read_text()
    script = (THEME / "mirror-talk-site.js").read_text()
    assert "data-mt-slider-prev" in template
    assert "data-mt-slider-next" in template
    assert "data-mt-slider-current" in template
    assert "data-mt-slider-toggle" in template
    assert "data-mt-slide-image" in template
    assert "applySlideImage" in script
    assert "syncToggle" in script


def test_header_logo_requests_a_small_source():
    header = (THEME / "header.php").read_text()
    assert "'thumbnail'" in header
    assert "'sizes' => '48px'" in header


def test_legacy_enhanced_css_is_not_enqueued():
    ask = (THEME / "ask-mirror-talk.php").read_text()
    assert "wp_enqueue_style(\n        'ask-mirror-talk-enhanced'" not in ask


def test_fixed_player_does_not_cover_footer_or_ask_surface():
    css = (THEME / "mirror-talk-site.css").read_text()
    listen = (THEME / "inc" / "listen-and-connect.php").read_text()
    assert "padding-bottom: clamp(128px, 10vw, 140px)" in css
    assert "@media (max-width: 900px)" in css
    assert "text-shadow: 0 2px 18px rgba(0,0,0,.55)" in css
    assert "is_page('ask-mirror-talk')" in listen
    assert "@media (max-width: 400px)" in css
    assert ".mt-ask-dock { display: none !important; }" in css
    assert ".mt-listen { left: auto !important; right: 12px !important; }" in css


def test_carousel_controls_live_with_the_heading_and_count_all_slides():
    template = (THEME / "page-templates" / "mirror-talk-home.php").read_text()
    assert "$feature_total = max(1, count($featured_conversations->posts))" in template
    assert "&larr;" in template and "&rarr;" in template
    assert template.index("mt-feature__heading") < template.index("mt-feature__controls") < template.index("mt-feature__viewport")
    assert 'echo esc_html((string) $feature_total)' in template


def test_archive_cards_use_one_uniform_grid_rhythm():
    css = (THEME / "mirror-talk-site.css").read_text()
    assert ".mt-library__grid > .mt-editorial-card" in css
    assert "grid-column: span 4 !important" in css
    assert "-webkit-line-clamp: 3" in css
    assert ".mt-feature__controls [data-mt-slider-toggle]" in css


def test_homepage_template_uses_ascii_safe_arrow_entities():
    template = (THEME / "page-templates" / "mirror-talk-home.php").read_text()
    assert "&nearr;" in template
    assert "↗" not in template
    assert "Today\\'s question from Ask Mirror Talk" in template
