from pathlib import Path


THEME_DIR = Path(__file__).parents[1] / "wordpress" / "astra-child"


def test_retirement_layer_replaces_legacy_form_plugins():
    php = (THEME_DIR / "inc" / "plugin-retirement.php").read_text()
    functions = (THEME_DIR / "functions.php").read_text()

    assert "inc/plugin-retirement.php" in functions
    assert "mirrortalk_replace_legacy_mailchimp_shortcodes" in php
    assert "[mirror_talk_newsletter]" in php
    assert "mirrortalk_replace_sureforms_blocks" in php
    assert "[mirror_talk_guest_application]" in php
    assert "render_block" in php
    assert "mirrortalk_dequeue_retired_form_assets" in php


def test_owned_guest_form_has_privacy_and_abuse_controls():
    php = (THEME_DIR / "inc" / "contact-forms.php").read_text()

    assert "mirrortalk_register_guest_inquiry_type" in php
    assert "'public' => false" in php
    assert "check_ajax_referer('mirrortalk_guest_submit'" in php
    assert "mirrortalk_guest_rate_limit" in php
    assert "hash_hmac('sha256'" in php
    assert "company_website" in php
    assert "wp_http_validate_url" in php
    assert "guest_application_sent" in php
    assert "data-mt-guest-form" in php


def test_owned_forms_share_one_small_deferred_runtime():
    php = (THEME_DIR / "inc" / "contact-forms.php").read_text()
    js = (THEME_DIR / "contact-form.js").read_text()

    assert "wp_script_add_data('mirror-talk-contact', 'strategy', 'defer')" in php
    assert "MirrorTalkContact" in php and "MirrorTalkGuest" in php
    assert "document.querySelectorAll(selector)" in js
    assert "mirrortalk_contact_submit" in js
    assert "mirrortalk_guest_submit" in js
    assert "form.reportValidity()" in js


def test_release_version_includes_plugin_independence_work():
    style = (THEME_DIR / "style.css").read_text()
    functions = (THEME_DIR / "functions.php").read_text()

    assert "Version:      8.49.2" in style
    assert "$version = '8.49.0';" in functions
