<?php
/** Production recovery, attribution and low-risk content hygiene. */
if (!defined('ABSPATH')) { exit; }

/**
 * Add conservative response protections that are safe for the public WordPress
 * experience.  A restrictive Content-Security-Policy is deliberately not
 * emitted here: the site contains approved podcast, video, analytics and
 * payment integrations, and an incomplete policy would be a functional
 * regression.  CSP remains a host-level, report-first rollout.
 */
function mirrortalk_public_security_headers($headers) {
    if (is_admin() || (defined('REST_REQUEST') && REST_REQUEST)) return $headers;

    $headers['X-Content-Type-Options'] = 'nosniff';
    $headers['X-Frame-Options'] = 'SAMEORIGIN';
    $headers['Referrer-Policy'] = 'strict-origin-when-cross-origin';
    $headers['Permissions-Policy'] = 'camera=(), microphone=(), geolocation=(), browsing-topics=()';

    if (is_ssl() && (!function_exists('wp_get_environment_type') || wp_get_environment_type() === 'production')) {
        $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
    }
    return $headers;
}
add_filter('wp_headers', 'mirrortalk_public_security_headers', 900);
add_action('send_headers', function () { header_remove('X-Powered-By'); }, PHP_INT_MAX);

function mirrortalk_campaign_url($url, $surface = 'website', $content = '') {
    $url = esc_url_raw((string) $url);
    if (!$url || !in_array(wp_parse_url($url, PHP_URL_SCHEME), array('http', 'https'), true)) return $url;
    return add_query_arg(array_filter(array(
        'utm_source' => 'mirrortalk',
        'utm_medium' => 'website',
        'utm_campaign' => sanitize_key($surface),
        'utm_content' => sanitize_key($content),
    )), $url);
}

/* Debug output must never leak into public responses. WP_DEBUG_LOG itself is a
 * wp-config concern; the admin notice below gives the exact remaining action. */
add_action('init', function () {
    if (!is_admin()) @ini_set('display_errors', '0');
}, PHP_INT_MAX);

/**
 * Close production debug logging at its source instead of merely hiding the
 * warning.  Hostinger keeps wp-config.php outside some document roots, so both
 * supported locations are inspected.  The write is intentionally narrow:
 * only existing boolean WP_DEBUG / WP_DEBUG_LOG definitions are changed, the
 * complete candidate is validated before an atomic same-directory rename, and
 * no database credentials or config contents are copied into WordPress.
 */
function mirrortalk_harden_production_debug_config() {
    if (!is_admin() || !current_user_can('manage_options')) return;
    if (function_exists('wp_get_environment_type') && wp_get_environment_type() !== 'production') return;
    if (get_option('mirrortalk_debug_config_hardened') === '8.39.0') return;

    $paths = array(ABSPATH . 'wp-config.php', dirname(rtrim(ABSPATH, '/\\')) . '/wp-config.php');
    $status = array('time' => time(), 'state' => 'not_writable');
    foreach (array_unique($paths) as $path) {
        if (!is_file($path) || !is_readable($path) || !is_writable($path)) continue;
        $original = file_get_contents($path);
        if (!is_string($original) || strpos($original, '<?php') === false || strpos($original, 'DB_NAME') === false) continue;

        $updated = $original; $replacements = 0;
        foreach (array('WP_DEBUG', 'WP_DEBUG_LOG', 'WP_DEBUG_DISPLAY') as $constant) {
            $pattern = '/define\s*\(\s*([\'\"])' . preg_quote($constant, '/') . '\\1\s*,\s*(?:true|1|([\'\"])1\\2)\s*\)\s*;/i';
            $updated = preg_replace($pattern, "define( '" . $constant . "', false );", $updated, -1, $count);
            $replacements += (int) $count;
        }
        if ($updated === $original) {
            if (defined('WP_DEBUG') && !WP_DEBUG && (!defined('WP_DEBUG_LOG') || !WP_DEBUG_LOG)) {
                $status = array('time'=>time(),'state'=>'already_hardened','path'=>basename($path));
                update_option('mirrortalk_debug_config_hardened', '8.39.0', false);
            }
            break;
        }
        if ($replacements < 1 || strlen($updated) < strlen($original) - 120 || strpos($updated, 'DB_NAME') === false) {
            $status = array('time'=>time(),'state'=>'validation_failed','path'=>basename($path));
            break;
        }

        $temporary = $path . '.mirrortalk-' . wp_generate_password(12, false, false) . '.tmp';
        $permissions = fileperms($path) & 0777;
        $written = file_put_contents($temporary, $updated, LOCK_EX);
        if ($written !== strlen($updated)) { @unlink($temporary); continue; }
        @chmod($temporary, $permissions ?: 0640);
        if (!@rename($temporary, $path)) { @unlink($temporary); continue; }
        clearstatcache(true, $path);
        $verified = file_get_contents($path);
        if (!is_string($verified) || hash('sha256', $verified) !== hash('sha256', $updated)) {
            $status = array('time'=>time(),'state'=>'verification_failed','path'=>basename($path));
            break;
        }
        $status = array('time'=>time(),'state'=>'hardened','path'=>basename($path),'replacements'=>$replacements);
        update_option('mirrortalk_debug_config_hardened', '8.39.0', false);
        break;
    }
    update_option('mirrortalk_debug_config_status', $status, false);
}
add_action('admin_init', 'mirrortalk_harden_production_debug_config', 2);

/** Preserve Jetpack's recurrence while moving a genuinely overdue event. */
function mirrortalk_recover_overdue_jetpack_scan() {
    if (!function_exists('wp_get_scheduled_event')) return;
    $event = wp_get_scheduled_event('jetpack_scan_refresh_states_event');
    if (!$event || (int) $event->timestamp >= time() - 15 * MINUTE_IN_SECONDS) return;
    $args = isset($event->args) ? (array) $event->args : array();
    wp_unschedule_event((int) $event->timestamp, 'jetpack_scan_refresh_states_event', $args);
    $scheduled = !empty($event->schedule)
        ? wp_schedule_event(time() + MINUTE_IN_SECONDS, $event->schedule, 'jetpack_scan_refresh_states_event', $args)
        : wp_schedule_single_event(time() + MINUTE_IN_SECONDS, 'jetpack_scan_refresh_states_event', $args);
    update_option('mirrortalk_jetpack_cron_recovery', array(
        'time'=>time(),'previous'=>(int)$event->timestamp,'schedule'=>(string)($event->schedule ?? ''),'scheduled'=>!is_wp_error($scheduled),
    ), false);
}
add_action('admin_init', 'mirrortalk_recover_overdue_jetpack_scan', 3);

function mirrortalk_recover_cron_runner() {
    if (get_transient('mirrortalk_cron_recovery_lock')) return;
    $next = wp_next_scheduled('action_scheduler_run_queue');
    $elementor = get_option('mirrortalk_elementor_auto_migration') && !wp_next_scheduled('mirrortalk_elementor_auto_batch');
    $seo_continue = wp_next_scheduled('mirrortalk_seo_crawl_continue');
    $seo_overdue = $seo_continue && $seo_continue < time() - 5 * MINUTE_IN_SECONDS;
    if ((!$next || $next > time() - 10 * MINUTE_IN_SECONDS) && !$elementor && !$seo_overdue) return;
    set_transient('mirrortalk_cron_recovery_lock', 1, 5 * MINUTE_IN_SECONDS);
    if ($elementor) wp_schedule_single_event(time() + 30, 'mirrortalk_elementor_auto_batch');
    wp_remote_post(site_url('wp-cron.php?doing_wp_cron=' . rawurlencode(sprintf('%.22F', microtime(true)))), array(
        'timeout' => 0.01, 'blocking' => false, 'sslverify' => apply_filters('https_local_ssl_verify', false),
    ));
}
add_action('shutdown', 'mirrortalk_recover_cron_runner', 999);

function mirrortalk_disable_blanket_404_plugin() {
    if (!is_admin() || !current_user_can('activate_plugins')) return;
    if (!function_exists('deactivate_plugins')) require_once ABSPATH . 'wp-admin/includes/plugin.php';
    foreach ((array) get_option('active_plugins', array()) as $plugin) {
        if (!preg_match('#^all-404-redirect-to-homepage/#i', (string) $plugin)) continue;
        deactivate_plugins($plugin, false, false);
        update_option('mirrortalk_404_plugin_disabled', array('plugin' => $plugin, 'time' => time()), false);
    }
}

function mirrortalk_source_hygiene_batch() {
    if (get_transient('mirrortalk_source_hygiene_lock')) return;
    set_transient('mirrortalk_source_hygiene_lock', 1, 5 * MINUTE_IN_SECONDS);
    $ids = get_posts(array(
        'post_type' => array('post', 'page'), 'post_status' => array('publish', 'draft', 'future'),
        'posts_per_page' => 5, 'fields' => 'ids', 'orderby' => 'modified', 'order' => 'DESC',
        'meta_query' => array('relation' => 'AND',
            array('key' => '_mirrortalk_source_hygiene_v1', 'compare' => 'NOT EXISTS'),
            array('key' => '_elementor_data', 'compare' => 'NOT EXISTS'),
        ),
    ));
    foreach ($ids as $post_id) {
        $post = get_post($post_id); $original = (string) $post->post_content; $content = $original;
        $content = preg_replace('/<h1(\s[^>]*)?>/i', '<h2$1>', $content);
        $content = preg_replace('/<\/h1>/i', '</h2>', $content);
        $content = preg_replace_callback('/<iframe\b([^>]*)>/i', function ($match) {
            if (preg_match('/\btitle\s*=/i', $match[1])) return $match[0];
            $label = stripos($match[1], 'youtube') !== false ? __('Mirror Talk video player', 'astra-child') : __('Embedded media', 'astra-child');
            return '<iframe title="' . esc_attr($label) . '"' . $match[1] . '>';
        }, $content);
        if ($content !== $original) {
            update_post_meta($post_id, '_mirrortalk_source_hygiene_snapshot_v1', $original);
            wp_update_post(wp_slash(array('ID' => $post_id, 'post_content' => $content)));
        }
        update_post_meta($post_id, '_mirrortalk_source_hygiene_v1', $content !== $original ? 'repaired' : 'clean');
    }
    delete_transient('mirrortalk_source_hygiene_lock');
    if (count($ids) === 5) wp_schedule_single_event(time() + 5 * MINUTE_IN_SECONDS, 'mirrortalk_source_hygiene_batch');
}
add_action('mirrortalk_source_hygiene_batch', 'mirrortalk_source_hygiene_batch');

function mirrortalk_hardening_release_bootstrap() {
    $version = function_exists('mirrortalk_release_version') ? mirrortalk_release_version() : '1';
    if (get_option('mirrortalk_hardening_bootstrap') === $version) return;
    mirrortalk_disable_blanket_404_plugin();
    update_option('mirrortalk_elementor_auto_migration', 1, false);
    if (!wp_next_scheduled('mirrortalk_elementor_auto_batch')) wp_schedule_single_event(time() + 2 * MINUTE_IN_SECONDS, 'mirrortalk_elementor_auto_batch');
    if (!wp_next_scheduled('mirrortalk_source_hygiene_batch')) wp_schedule_single_event(time() + 3 * MINUTE_IN_SECONDS, 'mirrortalk_source_hygiene_batch');
    if (!wp_next_scheduled('mirrortalk_seo_crawl_continue')) wp_schedule_single_event(time() + 4 * MINUTE_IN_SECONDS, 'mirrortalk_seo_crawl_continue');
    if (function_exists('mirrortalk_pipeline_request')) {
        mirrortalk_pipeline_request('release');
        if (function_exists('mirrortalk_runtime_request_dispatch')) mirrortalk_runtime_request_dispatch();
    } elseif (!wp_next_scheduled('mirrortalk_intelligence_artifacts_refresh')) wp_schedule_single_event(time() + 8 * MINUTE_IN_SECONDS, 'mirrortalk_intelligence_artifacts_refresh');
    update_option('mirrortalk_hardening_bootstrap', $version, false);
}
add_action('admin_init', 'mirrortalk_hardening_release_bootstrap', 90);


/**
 * A redirect must never depend on a database write. The redirect manager used
 * to persist a "hits" counter by rewriting the full rule set on every public
 * redirect, which caused lock contention and intermittent database-error 500s
 * under crawler bursts. Drop updates whose only change is a hit counter; real
 * rule changes still save normally.
 */
add_filter('pre_update_option_mirrortalk_redirects', function ($value, $old_value) {
    if (!is_array($value) || !is_array($old_value) || count($value) !== count($old_value)) return $value;
    foreach ($value as $key => $rule) {
        if (!isset($old_value[$key]) || !is_array($rule) || !is_array($old_value[$key])) return $value;
        $next = $rule;
        $previous = $old_value[$key];
        unset($next['hits'], $previous['hits']);
        if ($next !== $previous) return $value;
    }
    return $old_value;
}, 10, 2);

/**
 * Build the lightweight, autoloaded lookup used on public requests. The full
 * rule set stays available to the admin manager, but public traffic never has
 * to query or deserialize it.
 */
function mirrortalk_redirect_map_build($rules = null) {
    if ($rules === null) $rules = (array) get_option('mirrortalk_redirects', array());
    $map = array();
    foreach ((array) $rules as $path => $rule) {
        if (empty($rule['target'])) continue;
        $map[(string) $path] = array(
            'target' => (string) $rule['target'],
            'code' => (int) ($rule['code'] ?? 301),
        );
    }
    update_option('mirrortalk_redirect_map', $map, true);
    return $map;
}
add_action('update_option_mirrortalk_redirects', function ($old_value, $value) {
    mirrortalk_redirect_map_build((array) $value);
}, 10, 2);
add_action('init', function () {
    if (!is_array(get_option('mirrortalk_redirect_map', null))) mirrortalk_redirect_map_build();
}, 2);
add_action('admin_init', function () {
    $rules = (array) get_option('mirrortalk_redirects', array());
    $map = (array) get_option('mirrortalk_redirect_map', array());
    if (count($map) !== count($rules)) mirrortalk_redirect_map_build($rules);
}, 5);

/**
 * Serve managed redirects before the older handler can persist a hit counter.
 * A public redirect must be a read-only operation; this handler exits after
 * sending the 301, so no database write can delay or fail the response.
 */
add_action('template_redirect', function () {
    if (is_admin()) return;
    remove_action('template_redirect', 'mirrortalk_redirect_request', 1);
    $path = wp_parse_url(home_url(add_query_arg(array())), PHP_URL_PATH);
    if (!$path) return;
    $map = (array) get_option('mirrortalk_redirect_map', array());
    if (empty($map[$path]['target'])) return;
    $code = (int) ($map[$path]['code'] ?? 301);
    wp_safe_redirect((string) $map[$path]['target'], in_array($code, array(301, 302, 307, 308), true) ? $code : 301, 'Mirror Talk SEO');
    exit;
}, 0);
