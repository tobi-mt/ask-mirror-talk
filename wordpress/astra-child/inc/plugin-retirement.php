<?php
/**
 * Compatibility layer for retiring superseded third-party presentation and
 * form plugins without exposing raw shortcodes or losing reader journeys.
 */
if (!defined('ABSPATH')) { exit; }

function mirrortalk_owned_newsletter_card() {
    return do_shortcode('[mirror_talk_newsletter]');
}

function mirrortalk_replace_legacy_mailchimp_shortcodes($content) {
    if (stripos((string) $content, '[mc4wp_form') === false) return $content;
    return (string) preg_replace_callback('/\[mc4wp_form\b[^\]]*\]/i', function () {
        return '[mirror_talk_newsletter]';
    }, (string) $content);
}
add_filter('the_content', 'mirrortalk_replace_legacy_mailchimp_shortcodes', 8);

function mirrortalk_owned_form_for_document($post_id = 0) {
    $post_id = $post_id ? absint($post_id) : get_queried_object_id();
    $slug = $post_id ? (string) get_post_field('post_name', $post_id) : '';
    if ($slug === 'be-our-next-guest') return do_shortcode('[mirror_talk_guest_application]');
    if (in_array($slug, array('join-our-family', 'vision-and-mission'), true)) {
        return do_shortcode('[mirror_talk_contact][mirror_talk_newsletter]');
    }
    if ($slug === 'ask-mirror-talk') return mirrortalk_owned_newsletter_card();
    return do_shortcode('[mirror_talk_contact]');
}

function mirrortalk_replace_sureforms_blocks($block_content, $block) {
    $name = isset($block['blockName']) ? (string) $block['blockName'] : '';
    if (strpos($name, 'sureforms/') !== 0) return $block_content;
    static $rendered = array();
    $post_id = get_queried_object_id();
    $key = $post_id . ':' . $name;
    if (isset($rendered[$key])) return '';
    $rendered[$key] = true;
    return mirrortalk_owned_form_for_document($post_id);
}
add_filter('render_block', 'mirrortalk_replace_sureforms_blocks', 8, 2);

function mirrortalk_replace_sureforms_shortcodes($content) {
    if (stripos((string) $content, '[sureforms') === false) return $content;
    $replacement = mirrortalk_owned_form_for_document();
    return (string) preg_replace('/\[sureforms\b[^\]]*\]/i', $replacement, (string) $content);
}
add_filter('the_content', 'mirrortalk_replace_sureforms_shortcodes', 9);

function mirrortalk_dequeue_retired_form_assets() {
    if (!is_singular(array('post', 'page'))) return;
    $content = (string) get_post_field('post_content', get_queried_object_id());
    $replaces_sureforms = stripos($content, 'wp:sureforms/') !== false || stripos($content, '[sureforms') !== false;
    $replaces_mailchimp = stripos($content, '[mc4wp_form') !== false;
    if ($replaces_sureforms) {
        foreach (array('srfm-frontend-default', 'srfm-common', 'srfm-form', 'srfm-tom-select', 'srfm-intl-tel-input') as $handle) wp_dequeue_style($handle);
        foreach (array('srfm-form-submit', 'srfm-frontend', 'srfm-input', 'srfm-dropdown', 'srfm-tom-select') as $handle) wp_dequeue_script($handle);
    }
    if ($replaces_mailchimp) {
        wp_dequeue_style('mailchimp-for-wp-form');
        wp_dequeue_script('mc4wp-forms-api');
    }
}
add_action('wp_enqueue_scripts', 'mirrortalk_dequeue_retired_form_assets', PHP_INT_MAX);

function mirrortalk_plugin_retirement_snapshot() {
    return array(
        'mailchimp' => array(
            'replacement' => 'mirror_talk_newsletter',
            'ready' => shortcode_exists('mirror_talk_newsletter'),
        ),
        'sureforms' => array(
            'replacement' => 'owned contact and guest application forms',
            'ready' => shortcode_exists('mirror_talk_contact') && shortcode_exists('mirror_talk_guest_application'),
        ),
        'contact_form_7' => array('ready' => true, 'replacement' => 'mirror_talk_contact'),
        'metricool' => array('ready' => true, 'replacement' => 'Mirror Talk Intelligence'),
        'hostinger_reach' => array('ready' => true, 'replacement' => 'first-party double opt-in newsletter'),
    );
}
