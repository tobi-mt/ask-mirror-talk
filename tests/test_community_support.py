from pathlib import Path


ROOT = Path(__file__).resolve().parents[1] / "wordpress" / "astra-child"


def test_support_module_is_loaded_and_payment_data_stays_hosted():
    functions = (ROOT / "functions.php").read_text()
    module = (ROOT / "inc" / "community-support.php").read_text()
    assert "inc/community-support.php" in functions
    assert "mirror_talk_support" in module
    assert "feed_children_url" in module
    assert "https://buy.stripe.com/00w00kfmuf9G6Dqgdpf3a01" in module
    assert "mirror_talk_url" in module
    assert "type=\"url\"" in module
    assert "wp_nonce_field('mirrortalk_support_save')" in module
    assert "check_admin_referer('mirrortalk_support_save')" in module
    assert "card details" in module
    assert "register_rest_route" not in module
    assert "cpsw" not in module
    assert "whsec_" not in module


def test_feed_children_identity_and_disclosure_are_unambiguous():
    module = (ROOT / "inc" / "community-support.php").read_text()
    assert "voluntary Mirror Talk outreach initiative" in module
    assert "not a registered charity" in module
    assert "not presented as tax-deductible donations" in module
    assert "is_page('feed-the-children')" in module
    assert "'@type' => 'Project'" in module
    assert "foundingDate' => '2022'" in module
    assert "our voluntary FEED THE CHILDREN outreach" in module
    assert "add_filter('mirrortalk_schema_graph', 'mirrortalk_support_schema'" in module
    assert "add_action('wp_head', 'mirrortalk_support_schema'" not in module
    assert "our charity(?=" in module


def test_support_layout_has_mobile_and_accessibility_guards():
    css = (ROOT / "style.css").read_text()
    assert ".mt-community-support__grid" in css
    assert "@media (max-width: 720px)" in css
    assert ".mt-community-support__button:focus-visible" in css
    assert "prefers-reduced-motion" in css
    assert ".mt-page--outreach .mt-page__hero" in css
    assert ".mt-page--outreach .mt-page__body" in css
    assert ".mt-page--outreach .mt-community-support__card" in css
    assert "> figure.wp-block-image" in css
    assert ".wp-block-gallery.has-nested-images" in css
    assert "grid-template-columns: repeat(3" in css


def test_support_outbound_actions_are_first_party_measured():
    module = (ROOT / "inc" / "community-support.php").read_text()
    dashboard = (ROOT / "inc" / "intelligence-dashboard.php").read_text()
    script = (ROOT / "community-support.js").read_text()
    assert "community-support.js" in module
    assert "support_checkout_opened" in dashboard
    assert "support_checkout_opened" in script
    assert "data-mt-support-action" in script


def test_outreach_page_removes_duplicate_presentation_without_mutating_source():
    page = (ROOT / "page.php").read_text()
    module = (ROOT / "inc" / "community-support.php").read_text()
    normalizer = (ROOT / "inc" / "content-normalizer.php").read_text()
    assert "mt-page--outreach" in page
    assert "mirrortalk_remove_duplicate_editorial_blocks" in normalizer
    assert "jetpack/podcast-player" in normalizer
    assert "core/image" in normalizer and "get_post_thumbnail_id" in normalizer
    assert "mt-story-podcast" in module
    assert "mt-composer-takeaways" in module
    assert "add_filter('the_content', 'mirrortalk_remove_duplicate_editorial_blocks', 8)" in normalizer


def test_outreach_legacy_bank_and_embed_layouts_are_repaired_at_render_time():
    module = (ROOT / "inc" / "community-support.php").read_text()
    css = (ROOT / "style.css").read_text()
    assert "preg_replace_callback" in module
    assert "mt-outreach-bank" in module
    assert 'aria-labelledby="revolut-bank-uab"' in module
    assert ".mt-outreach-bank strong" in css
    assert ".wp-block-embed-youtube .wp-block-embed__wrapper::before" in css
    assert "content: none !important" in css
    assert 'content: "Watch on YouTube' in css
