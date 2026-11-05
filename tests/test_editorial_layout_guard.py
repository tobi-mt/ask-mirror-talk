from pathlib import Path


THEME = Path(__file__).resolve().parents[1] / "wordpress" / "astra-child"


def test_standard_pages_receive_owned_editorial_layout_without_special_flow_regression():
    page = (THEME / "page.php").read_text()
    assert "$is_editorial_page" in page
    assert "!$is_ask_page && !$is_contact_page && !$is_trust_page && !$is_outreach_page" in page
    assert "mt-page--editorial" in page


def test_mobile_titles_are_bounded_and_long_form_rhythm_is_compact():
    css = (THEME / "style.css").read_text()
    assert ".mt-page--editorial .mt-page__hero" in css
    assert ".mt-reading__hero h1" in css
    assert "overflow-wrap: anywhere" in css
    assert "font-size: clamp(1.85rem, 7.6vw, 2.45rem)" in css
    assert ".mt-reading .mt-reading__image { width: 100%" in css
    assert ":where(h4, h5, h6)" in css
    assert "font-size: clamp(2.35rem, 10.5vw, 3.6rem)" in css


def test_mobile_release_gate_covers_link_hub_listen_page_and_legacy_blocks():
    hub_css = (THEME / "link-hub.css").read_text()
    site_css = (THEME / "mirror-talk-site.css").read_text()
    theme_css = (THEME / "style.css").read_text()

    # A fractional grid track must be allowed to shrink at intermediate phone
    # widths (not only at the smallest breakpoint).
    assert "grid-template-columns:clamp(76px,20vw,96px) minmax(0,1fr)" in hub_css
    assert ".mt-link-hub__identity>div{min-width:0}" in hub_css
    assert "font-size:clamp(27px,7.8vw,38px)" in hub_css
    assert "width:100%;max-width:100%" in hub_css

    # The listening directory uses border-box geometry and a bounded mobile
    # shell so cards and headings cannot add padding beyond the viewport.
    assert ".mt-listen-page,.mt-listen-page *{box-sizing:border-box}" in site_css
    assert ".mt-listen-page__shell{width:min(100% - clamp(24px,6vw,96px),1480px);max-width:100%" in site_css
    assert ".mt-listen-page__shell{width:calc(100% - 32px)}" in site_css
    assert ".mt-listen-page__hero .mt-listen-page__shell>div{min-width:0}" in site_css

    # Imported legacy documents frequently contain long URL headings and old
    # Jetpack forms. Both must be contained without rewriting stored content.
    assert ".mt-editorial-content :where(h2, h3, h4, h5, h6)" in theme_css
    assert ".wp-block-jetpack-subscriptions form" in theme_css
    assert "grid-template-columns: minmax(0, 1fr) !important" in theme_css
    assert ".wp-block-jetpack-subscriptions :where(input, button, .wp-block-button__link)" in theme_css


def test_duplicate_media_cleanup_is_render_only_and_guarded():
    normalizer = (THEME / "inc" / "content-normalizer.php").read_text()
    assert "parse_blocks((string) $content)" in normalizer
    assert "serialize_blocks" in normalizer
    assert "update_post" not in normalizer.split("function mirrortalk_remove_duplicate_editorial_blocks", 1)[1].split("add_filter", 1)[0]
    assert "_mt_composer_v2_result" in normalizer
    assert "jetpack/podcast-player" in normalizer
    assert "add_filter('render_block', 'mirrortalk_retire_owned_legacy_podcast_block', 20, 2)" in normalizer
