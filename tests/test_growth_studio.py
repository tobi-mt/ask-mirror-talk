from pathlib import Path


THEME = Path(__file__).parents[1] / "wordpress" / "astra-child"


def test_growth_studio_is_loaded_and_registered():
    functions = (THEME / "functions.php").read_text()
    studio = (THEME / "inc" / "growth-studio.php").read_text()
    assert "inc/growth-studio.php" in functions
    assert "add_submenu_page(" in studio
    assert "mirror-talk-growth" in studio
    assert "manage_mirrortalk_seo" in studio


def test_outreach_kit_uses_only_verified_metadata():
    studio = (THEME / "inc" / "growth-studio.php").read_text()
    assert "_mt_guest_name" in studio
    assert "mirrortalk_resolve_topic_context" in studio
    assert "get_permalink($post_id)" in studio
    assert "wp_remote" not in studio
    assert "wp_insert_post" not in studio
    assert "wp_update_post" not in studio
    assert "Do not paraphrase or invent" in studio


def test_twelve_cornerstone_briefs_exist_with_required_fields():
    studio = (THEME / "inc" / "growth-studio.php").read_text()
    assert studio.count("'query' =>") == 12
    for marker in ("'intent' =>", "'outline' =>", "'questions' =>", "'hub' =>"):
        assert marker in studio
    assert "Article + FAQPage + BreadcrumbList" in studio
    assert "Download all briefs" in studio


def test_growth_export_is_capability_and_nonce_checked():
    studio = (THEME / "inc" / "growth-studio.php").read_text()
    assert "check_admin_referer('mirrortalk_growth_export')" in studio
    assert "current_user_can('manage_mirrortalk_seo')" in studio
    assert "Content-Disposition: attachment" in studio
