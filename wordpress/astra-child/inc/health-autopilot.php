<?php
/** Meaning-preserving, reversible repairs run only in bounded background work. */
if (!defined('ABSPATH')) exit;

// Retain the 8.36.0 marker so this corrective release resumes the existing
// queue instead of needlessly reprocessing documents that already passed.
define('MIRRORTALK_HEALTH_AUTOPILOT_VERSION', '1.0.0');

function mirrortalk_health_autopilot_remaining() {
    global $wpdb;
    $version = MIRRORTALK_HEALTH_AUTOPILOT_VERSION;
    return (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
         LEFT JOIN {$wpdb->postmeta} done ON done.post_id=p.ID AND done.meta_key='_mirrortalk_health_autopilot_version'
         LEFT JOIN {$wpdb->postmeta} elementor ON elementor.post_id=p.ID AND elementor.meta_key='_elementor_data' AND LENGTH(TRIM(elementor.meta_value))>4 AND TRIM(elementor.meta_value) NOT IN ('[]','null','{}')
         LEFT JOIN {$wpdb->postmeta} migrated ON migrated.post_id=p.ID AND migrated.meta_key='_mirrortalk_elementor_migrated'
         WHERE p.post_type IN ('post','page') AND p.post_status IN ('publish','future','draft')
           AND (done.meta_value IS NULL OR done.meta_value<>%s)
           AND (elementor.post_id IS NULL OR migrated.post_id IS NOT NULL)", $version
    ));
}

function mirrortalk_health_autopilot_repair_content($post_id, $content) {
    $content = (string) $content;
    $content = preg_replace('/<h1(\s[^>]*)?>/i', '<h2$1>', $content);
    $content = preg_replace('/<\/h1>/i', '</h2>', $content);
    $content = preg_replace_callback('/<iframe\b([^>]*)>/i', function ($match) {
        if (preg_match('/\btitle\s*=/i', $match[1])) return $match[0];
        $label = stripos($match[1], 'youtu') !== false ? __('Mirror Talk video player', 'astra-child') : __('Embedded media', 'astra-child');
        return '<iframe title="' . esc_attr($label) . '"' . $match[1] . '>';
    }, $content);
    // Empty alt is the truthful accessible treatment when no factual
    // description exists; the system never guesses a person or identity.
    $content = preg_replace('/<img\b(?![^>]*\balt=)([^>]*)>/i', '<img alt=""$1>', $content);
    $content = preg_replace_callback('/<(table|iframe)\b([^>]*)>/i', function ($match) {
        $attributes = preg_replace('/\swidth\s*=\s*["\']?\d{4,}["\']?/i', '', $match[2]);
        $attributes = preg_replace('/\sstyle\s*=\s*(["\'])([^"\']*\bwidth\s*:\s*\d{4,}px[^"\']*)\1/i', '', $attributes);
        return '<' . strtolower($match[1]) . $attributes . '>';
    }, $content);
    if (function_exists('mirrortalk_semantic_repair_content')) $content = mirrortalk_semantic_repair_content($content);
    if (function_exists('mirrortalk_autolink_plain_urls')) $content = mirrortalk_autolink_plain_urls($content);
    return $content;
}

function mirrortalk_health_autopilot_batch($limit = 2) {
    global $wpdb;
    $limit = max(1, min(3, absint($limit))); $version = MIRRORTALK_HEALTH_AUTOPILOT_VERSION;
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT p.ID FROM {$wpdb->posts} p
         LEFT JOIN {$wpdb->postmeta} done ON done.post_id=p.ID AND done.meta_key='_mirrortalk_health_autopilot_version'
         LEFT JOIN {$wpdb->postmeta} elementor ON elementor.post_id=p.ID AND elementor.meta_key='_elementor_data' AND LENGTH(TRIM(elementor.meta_value))>4 AND TRIM(elementor.meta_value) NOT IN ('[]','null','{}')
         LEFT JOIN {$wpdb->postmeta} migrated ON migrated.post_id=p.ID AND migrated.meta_key='_mirrortalk_elementor_migrated'
         WHERE p.post_type IN ('post','page') AND p.post_status IN ('publish','future','draft')
           AND (done.meta_value IS NULL OR done.meta_value<>%s)
           AND (elementor.post_id IS NULL OR migrated.post_id IS NOT NULL)
         ORDER BY p.post_modified_gmt DESC LIMIT %d", $version, $limit
    ));
    $checked = 0; $repaired = 0; $log = (array) get_option('mirrortalk_health_autopilot_log', array());
    foreach ((array) $ids as $post_id) {
        $post_id = absint($post_id); $post = get_post($post_id);
        if (!$post || (function_exists('mirrortalk_is_trust_page') && mirrortalk_is_trust_page($post_id))) {
            update_post_meta($post_id, '_mirrortalk_health_autopilot_version', $version); continue;
        }
        $checked++; $before = (string) $post->post_content;
        $after = mirrortalk_health_autopilot_repair_content($post_id, $before); $actions = array();
        if ($after !== $before) {
            if (stripos($before, '<h1') !== false) $actions[] = 'heading_hierarchy';
            if (preg_match('/<iframe\b(?![^>]*\btitle=)/i', $before)) $actions[] = 'embed_title';
            if (preg_match('/<img\b(?![^>]*\balt=)/i', $before)) $actions[] = 'image_alt';
            update_post_meta($post_id, '_mirrortalk_health_autopilot_snapshot_' . $version, array('time'=>time(),'content'=>$before,'hash'=>hash('sha256',$before),'actions'=>$actions));
            $updated = wp_update_post(wp_slash(array('ID'=>$post_id,'post_content'=>$after)), true);
            if (!is_wp_error($updated)) {
                $repaired++;
                if (function_exists('mirrortalk_indexnow_queue_url') && get_post_status($post_id) === 'publish') mirrortalk_indexnow_queue_url(get_permalink($post_id));
            } else {
                $log[] = array('time'=>time(),'post_id'=>$post_id,'changed'=>false,'actions'=>array(),'error'=>$updated->get_error_message());
                continue;
            }
        }
        update_post_meta($post_id, '_mirrortalk_health_autopilot_version', $version);
        update_post_meta($post_id, '_mirrortalk_health_autopilot_report', array('time'=>time(),'changed'=>$after!==$before,'actions'=>$actions));
        $log[] = array('time'=>time(),'post_id'=>$post_id,'changed'=>$after!==$before,'actions'=>$actions);
    }
    update_option('mirrortalk_health_autopilot_log', array_slice($log, -200), false);
    $remaining = mirrortalk_health_autopilot_remaining();
    update_option('mirrortalk_health_autopilot_last', array('time'=>time(),'checked'=>$checked,'repaired'=>$repaired,'remaining'=>$remaining), false);
    if ($remaining > 0) mirrortalk_runtime_queue('mirrortalk_health_autopilot_continue', array(), 90);
    mirrortalk_runtime_queue('mirrortalk_seo_cleanup_broken_links', array(), 20);
    return array('checked'=>$checked,'remaining'=>$remaining,'counts'=>array('repaired'=>$repaired));
}

add_action('mirrortalk_health_autopilot_continue', function () {
    $result = mirrortalk_runtime_run('health_autopilot_continue', 'mirrortalk_health_autopilot_batch', 10 * MINUTE_IN_SECONDS);
    if (function_exists('mirrortalk_pipeline_set_stage') && !is_wp_error($result)) {
        $remaining = (int) ($result['remaining'] ?? 0);
        $detail = wp_json_encode(array_intersect_key((array) $result, array_flip(array('checked','remaining','counts'))));
        mirrortalk_pipeline_set_stage('repairs', $remaining > 0 ? 'running' : 'complete', $detail);
        if ($remaining === 0) {
            if (function_exists('mirrortalk_quality_scan')) mirrortalk_quality_scan(true);
            mirrortalk_runtime_queue('mirrortalk_intelligence_recommendations_stage', array(), 5);
        }
    }
    return $result;
});

function mirrortalk_health_autopilot_bootstrap() {
    $release = function_exists('mirrortalk_release_version') ? mirrortalk_release_version() : MIRRORTALK_HEALTH_AUTOPILOT_VERSION;
    if (get_option('mirrortalk_health_autopilot_release') === $release) return;
    update_option('mirrortalk_health_autopilot_release', $release, false);
    mirrortalk_runtime_queue('mirrortalk_health_autopilot_continue', array(), 45);
    mirrortalk_runtime_queue('mirrortalk_seo_cleanup_broken_links', array(), 75);
}
add_action('admin_init', 'mirrortalk_health_autopilot_bootstrap', 80);

