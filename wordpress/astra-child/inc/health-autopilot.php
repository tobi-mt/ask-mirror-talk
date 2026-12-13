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
    // The Intelligence repair stage reconciles content and link work in one
    // checkpoint. Standalone autopilot continuations still queue link cleanup.
    if (!doing_action('mirrortalk_intelligence_repairs_stage')) mirrortalk_runtime_queue('mirrortalk_seo_cleanup_broken_links', array(), 20);
    return array('checked'=>$checked,'remaining'=>$remaining,'counts'=>array('repaired'=>$repaired));
}

add_action('mirrortalk_health_autopilot_continue', function () {
    $result = mirrortalk_runtime_run('health_autopilot_continue', 'mirrortalk_health_autopilot_batch', 10 * MINUTE_IN_SECONDS);
    // Standalone continuation work must never rewrite a completed Intelligence
    // run. The checkpointed Repairs stage owns pipeline state and reconciliation.
    return $result;
});

function mirrortalk_health_autopilot_bootstrap() {
    $release = function_exists('mirrortalk_release_version') ? mirrortalk_release_version() : MIRRORTALK_HEALTH_AUTOPILOT_VERSION;
    if (get_option('mirrortalk_health_autopilot_release') === $release) return;
    update_option('mirrortalk_health_autopilot_release', $release, false);
    mirrortalk_runtime_queue('mirrortalk_health_autopilot_continue', array(), 0);
    mirrortalk_runtime_queue('mirrortalk_seo_cleanup_broken_links', array(), 0);
    mirrortalk_runtime_request_dispatch();
}
add_action('admin_init', 'mirrortalk_health_autopilot_bootstrap', 80);


/* -------------------------------------------------------------------------
 * Mirror Talk Learning Loop.
 *
 * Evidence in, safe actions out:
 * - imports the daily Spotify streams/downloads CSV
 * - computes baseline, bursts and release-lift signals
 * - combines Google/Bing opportunities, Spotify-proven episodes and quality
 *   findings into one ranked, de-duplicated queue
 * - auto-applies only reversible search-metadata/taxonomy refreshes for pages
 *   with verified search evidence, snapshots every change and measures the
 *   outcome after 30 days
 * - pauses an action type when its measured success rate falls below 40%
 * - never publishes, deletes, rewrites body copy or changes redirects
 * ---------------------------------------------------------------------- */
if (!defined('ABSPATH')) exit;

define('MIRRORTALK_AUTONOMY_VERSION', '1.0.0');

function mirrortalk_autonomy_settings() {
    return array_merge(array(
        'auto_safe' => 0,
        'dry_run' => 0,
        'max_actions' => 3,
        'min_impressions' => 50,
        'cooldown_days' => 90,
    ), (array) get_option('mirrortalk_autonomy_settings', array()));
}

function mirrortalk_autonomy_save_settings($patch) {
    $settings = mirrortalk_autonomy_settings();
    foreach ((array) $patch as $key => $value) {
        if ($key === 'auto_safe' || $key === 'dry_run') $settings[$key] = $value ? 1 : 0;
        elseif ($key === 'max_actions') $settings[$key] = max(1, min(10, absint($value)));
        elseif ($key === 'min_impressions') $settings[$key] = max(1, min(1000, absint($value)));
    }
    update_option('mirrortalk_autonomy_settings', $settings, false);
    return $settings;
}

function mirrortalk_autonomy_median($values) {
    $values = array_values(array_filter(array_map('floatval', (array) $values), function ($value) { return is_finite($value); }));
    if (!$values) return 0;
    sort($values);
    $count = count($values);
    $middle = (int) floor($count / 2);
    return $count % 2 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
}

function mirrortalk_autonomy_change($current, $previous) {
    if (!$previous) return null;
    return round((($current - $previous) / $previous) * 100, 1);
}

function mirrortalk_autonomy_spotify() {
    $data = get_option('mirrortalk_autonomy_spotify', array());
    if (!is_array($data) || empty($data['dates']) || empty($data['values'])) {
        return array('dates' => array(), 'values' => array(), 'updated' => 0, 'rows' => 0);
    }
    return $data;
}

function mirrortalk_autonomy_parse_spotify_csv($text) {
    $text = (string) $text;
    if (strlen($text) > 2 * MB_IN_BYTES) return new WP_Error('too_large', __('The CSV is larger than 2 MB.', 'astra-child'));
    $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
    $lines = preg_split('/\r\n|\r|\n/', trim($text));
    if (!$lines) return new WP_Error('empty', __('No CSV rows were found.', 'astra-child'));
    $rows = array();
    $errors = 0;
    foreach ($lines as $index => $line) {
        if ($index === 0 && preg_match('/\bdate\b/i', $line) && preg_match('/stream|download/i', $line)) continue;
        $columns = str_getcsv($line);
        if (count($columns) < 2) { $errors++; continue; }
        $date_text = trim((string) $columns[0]);
        $value_text = str_replace(array(',', ' ', "\xc2\xa0"), '', trim((string) $columns[1]));
        $date = DateTime::createFromFormat('n/j/Y', $date_text);
        if (!$date) $date = DateTime::createFromFormat('Y-m-d', $date_text);
        if (!$date || !is_numeric($value_text)) { $errors++; continue; }
        $key = $date->format('Y-m-d');
        $rows[$key] = max(0, (int) round((float) $value_text));
    }
    ksort($rows);
    if (!$rows) return new WP_Error('no_rows', __('No valid date/value rows were found.', 'astra-child'));
    return array('dates' => array_keys($rows), 'values' => array_values($rows), 'errors' => $errors, 'rows' => count($rows));
}

function mirrortalk_autonomy_import_spotify($text, $source = 'upload') {
    $parsed = mirrortalk_autonomy_parse_spotify_csv($text);
    if (is_wp_error($parsed)) return $parsed;
    $parsed['updated'] = time();
    $parsed['source'] = sanitize_key($source);
    update_option('mirrortalk_autonomy_spotify', $parsed, false);
    delete_transient('mirrortalk_autonomy_spotify_summary');
    delete_transient('mirrortalk_autonomy_queue');
    update_option('mirrortalk_autonomy_queue', array('generated' => 0, 'items' => array()), false);
    return $parsed;
}

function mirrortalk_autonomy_window($pairs, $days, $offset = 0) {
    $dates = array_keys($pairs);
    if (!$dates) return array('total' => 0, 'days' => 0, 'mean' => 0, 'median' => 0);
    $end = strtotime(end($dates) . ' -' . max(0, (int) $offset) . ' days');
    $start = strtotime('-' . max(0, (int) $days - 1) . ' days', $end);
    $values = array();
    foreach ($pairs as $date => $value) {
        $time = strtotime($date);
        if ($time >= $start && $time <= $end) $values[] = $value;
    }
    return array(
        'total' => array_sum($values),
        'days' => count($values),
        'mean' => $values ? round(array_sum($values) / count($values), 1) : 0,
        'median' => mirrortalk_autonomy_median($values),
    );
}

function mirrortalk_autonomy_spotify_summary($series = null, $force = false) {
    $cached = get_transient('mirrortalk_autonomy_spotify_summary');
    if (!$force && is_array($cached)) return $cached;
    $series = is_array($series) ? $series : mirrortalk_autonomy_spotify();
    if (empty($series['dates'])) {
        $summary = array('rows' => 0, 'total' => 0, 'median' => 0, 'mean' => 0, 'updated' => 0);
        set_transient('mirrortalk_autonomy_spotify_summary', $summary, 30 * MINUTE_IN_SECONDS);
        return $summary;
    }
    $pairs = array();
    $today = current_time('Y-m-d');
    foreach ((array) $series['dates'] as $index => $date) {
        // Today's export is normally partial. Keep it out of the baseline so
        // the loop does not over-react to an incomplete day.
        if ($date >= $today) continue;
        $pairs[$date] = (int) ($series['values'][$index] ?? 0);
    }
    ksort($pairs);
    if (!$pairs) return array('rows' => 0, 'total' => 0, 'median' => 0, 'mean' => 0, 'updated' => (int) ($series['updated'] ?? 0));
    $values = array_values($pairs);
    $w30 = mirrortalk_autonomy_window($pairs, 30);
    $w30p = mirrortalk_autonomy_window($pairs, 30, 30);
    $w90 = mirrortalk_autonomy_window($pairs, 90);
    $w90p = mirrortalk_autonomy_window($pairs, 90, 90);
    $w365 = mirrortalk_autonomy_window($pairs, 365);
    $w365p = mirrortalk_autonomy_window($pairs, 365, 365);
    $median30 = $w30['median'] ?: 1;
    $bursts = array();
    foreach ($pairs as $date => $value) {
        if ($value >= max(500, $median30 * 3)) $bursts[] = array('date' => $date, 'value' => $value);
    }
    usort($bursts, function ($a, $b) { return $b['value'] <=> $a['value']; });
    $top = $pairs;
    arsort($top);
    $top_days = array();
    foreach (array_slice($top, 0, 6, true) as $date => $value) $top_days[] = array('date' => $date, 'value' => $value);
    $summary = array(
        'rows' => count($pairs),
        'first' => array_key_first($pairs),
        'last' => array_key_last($pairs),
        'total' => array_sum($values),
        'median' => mirrortalk_autonomy_median($values),
        'mean' => round(array_sum($values) / count($values), 1),
        'last30' => $w30,
        'prev30' => $w30p,
        'last90' => $w90,
        'prev90' => $w90p,
        'last365' => $w365,
        'prev365' => $w365p,
        'change30' => mirrortalk_autonomy_change($w30['median'], $w30p['median']),
        'change90' => mirrortalk_autonomy_change($w90['median'], $w90p['median']),
        'change365' => mirrortalk_autonomy_change($w365['median'], $w365p['median']),
        'bursts' => array_slice($bursts, 0, 6),
        'top_days' => $top_days,
        'updated' => (int) ($series['updated'] ?? 0),
        'source' => (string) ($series['source'] ?? ''),
    );
    set_transient('mirrortalk_autonomy_spotify_summary', $summary, 30 * MINUTE_IN_SECONDS);
    update_option('mirrortalk_autonomy_spotify_summary', $summary, false);
    return $summary;
}

function mirrortalk_autonomy_episode_lifts($limit = 20) {
    if (!function_exists('mirrortalk_rss_ingestion_inventory')) return array();
    $series = mirrortalk_autonomy_spotify();
    if (empty($series['dates'])) return array();
    $daily = array();
    foreach ((array) $series['dates'] as $index => $date) $daily[$date] = (int) ($series['values'][$index] ?? 0);
    $items = array();
    foreach ((array) mirrortalk_rss_ingestion_inventory() as $record) {
        $published = (int) ($record['published_gmt'] ?? 0);
        if (!$published) continue;
        $date = gmdate('Y-m-d', $published);
        $post_id = (int) ($record['post_id'] ?? 0);
        if (!$post_id && !empty($record['permalink'])) $post_id = (int) url_to_postid($record['permalink']);
        $post = 0;
        for ($i = 0; $i < 4; $i++) $post += (int) ($daily[date('Y-m-d', strtotime($date . ' +' . $i . ' days'))] ?? 0);
        $prior = 0;
        for ($i = 1; $i <= 7; $i++) $prior += (int) ($daily[date('Y-m-d', strtotime($date . ' -' . $i . ' days'))] ?? 0);
        $base = $prior / 7;
        $items[] = array(
            'date' => $date,
            'title' => (string) ($record['title'] ?? ''),
            'post_id' => $post_id,
            'permalink' => (string) ($record['permalink'] ?? ''),
            'post' => $post,
            'base' => round($base, 1),
            'lift' => round($post / max(1, $base), 2),
        );
    }
    usort($items, function ($a, $b) { return $b['post'] <=> $a['post']; });
    return array_slice($items, 0, max(1, (int) $limit));
}

function mirrortalk_autonomy_post_locked($post_id) {
    $post_id = absint($post_id);
    if (!$post_id) return true;
    if (get_post_meta($post_id, '_mirrortalk_seo_auto_lock', true)) return true;
    if (get_post_meta($post_id, '_mirrortalk_meta_title_manual', true)) return true;
    if (get_post_meta($post_id, '_mirrortalk_meta_description_manual', true)) return true;
    $decisions = (array) get_post_meta($post_id, '_mt_composer_decisions', true);
    foreach (array('search_title', 'description') as $key) {
        if (($decisions[$key]['status'] ?? '') === 'editorial') return true;
    }
    if (function_exists('mirrortalk_serp_is_redirect_source') && mirrortalk_serp_is_redirect_source($post_id)) return true;
    return false;
}

function mirrortalk_autonomy_post_metrics($post_id, $days = 28) {
    $post_id = absint($post_id);
    static $cache = array();
    $cache_key = $post_id . '|' . (int) $days;
    if (isset($cache[$cache_key])) return $cache[$cache_key];
    $url = $post_id ? get_permalink($post_id) : '';
    if (!$url || !function_exists('mirrortalk_page_one_search_rows')) return array();
    $target = untrailingslashit($url);
    $impressions = 0; $clicks = 0; $position_sum = 0; $weight = 0;
    foreach ((array) mirrortalk_page_one_search_rows($days) as $row) {
        if (untrailingslashit((string) ($row['page'] ?? '')) !== $target) continue;
        $row_impressions = max(0, (int) ($row['impressions'] ?? 0));
        $row_clicks = max(0, (int) ($row['clicks'] ?? 0));
        $impressions += $row_impressions;
        $clicks += $row_clicks;
        $position_sum += max(0, (float) ($row['position'] ?? 0)) * max(1, $row_impressions);
        $weight += max(1, $row_impressions);
    }
    $result = array(
        'impressions' => $impressions,
        'clicks' => $clicks,
        'ctr' => $impressions ? round($clicks / $impressions, 4) : 0,
        'position' => $weight ? round($position_sum / $weight, 1) : 0,
    );
    $cache[$cache_key] = $result;
    return $result;
}

function mirrortalk_autonomy_actions() {
    return array_values((array) get_option('mirrortalk_autonomy_actions', array()));
}

function mirrortalk_autonomy_save_action($action) {
    $actions = mirrortalk_autonomy_actions();
    array_unshift($actions, $action);
    update_option('mirrortalk_autonomy_actions', array_slice($actions, 0, 200), false);
}

function mirrortalk_autonomy_recent_action($post_id, $type) {
    $cooldown = max(1, (int) mirrortalk_autonomy_settings()['cooldown_days']) * DAY_IN_SECONDS;
    foreach (mirrortalk_autonomy_actions() as $action) {
        if ((int) ($action['post_id'] ?? 0) !== (int) $post_id || (string) ($action['type'] ?? '') !== (string) $type) continue;
        if ((int) ($action['time'] ?? 0) > time() - $cooldown) return true;
    }
    return false;
}

function mirrortalk_autonomy_stats($force = false) {
    if (!$force) {
        $cached = get_transient('mirrortalk_autonomy_stats');
        if (is_array($cached)) return $cached;
    }
    $stats = array();
    foreach (mirrortalk_autonomy_actions() as $action) {
        if (($action['status'] ?? '') !== 'measured') continue;
        $type = sanitize_key((string) ($action['type'] ?? 'composer'));
        if (!isset($stats[$type])) $stats[$type] = array('attempts' => 0, 'improved' => 0, 'neutral' => 0, 'declined' => 0);
        $stats[$type]['attempts']++;
        $outcome = in_array(($action['outcome'] ?? ''), array('improved', 'neutral', 'declined'), true) ? $action['outcome'] : 'neutral';
        $stats[$type][$outcome]++;
    }
    set_transient('mirrortalk_autonomy_stats', $stats, 15 * MINUTE_IN_SECONDS);
    return $stats;
}

function mirrortalk_autonomy_success_rate($type) {
    $stats = mirrortalk_autonomy_stats();
    $row = (array) ($stats[$type] ?? array());
    $measured = (int) ($row['improved'] ?? 0) + (int) ($row['neutral'] ?? 0) + (int) ($row['declined'] ?? 0);
    return $measured ? (int) $row['improved'] / $measured : null;
}

function mirrortalk_autonomy_paused_types() {
    $paused = (array) get_option('mirrortalk_autonomy_paused', array());
    foreach ($paused as $type => $until) if ((int) $until <= time()) unset($paused[$type]);
    update_option('mirrortalk_autonomy_paused', $paused, false);
    return $paused;
}

function mirrortalk_autonomy_build_queue($force = false) {
    if (!$force) {
        $cached = get_transient('mirrortalk_autonomy_queue');
        if (is_array($cached)) return $cached;
    }
    $settings = mirrortalk_autonomy_settings();
    $paused = mirrortalk_autonomy_paused_types();
    $items = array();
    $now = time();
    if (function_exists('mirrortalk_page_one_build_queue')) {
        $page_one = mirrortalk_page_one_build_queue($force);
        foreach (array_slice((array) ($page_one['items'] ?? array()), 0, 40) as $item) {
            $post_id = (int) ($item['post_id'] ?? 0);
            if (!$post_id || get_post_status($post_id) !== 'publish') continue;
            $impressions = (int) ($item['impressions'] ?? 0);
            $ctr = (float) ($item['ctr'] ?? 0);
            $position = (float) ($item['position'] ?? 0);
            $page_metrics = mirrortalk_autonomy_post_metrics($post_id);
            $page_impressions = (int) ($page_metrics['impressions'] ?? 0);
            $page_ctr = (float) ($page_metrics['ctr'] ?? 0);
            $auto = ($item['safety'] ?? '') === 'safe_supporting_links'
                && $page_impressions >= (int) $settings['min_impressions']
                && $page_ctr < 0.03
                && $position >= 4 && $position <= 20
                && !mirrortalk_autonomy_post_locked($post_id)
                && !isset($paused['composer'])
                && !mirrortalk_autonomy_recent_action($post_id, 'composer');
            $confidence = 0.55 + min(0.3, log(1 + max($impressions, $page_impressions)) / 22);
            $rate = mirrortalk_autonomy_success_rate('composer');
            if ($rate !== null) $confidence = $confidence * (0.6 + $rate * 0.8);
            $items[] = array(
                'id' => 'search:' . $post_id . ':' . md5((string) ($item['query'] ?? '')),
                'type' => 'search',
                'post_id' => $post_id,
                'title' => (string) ($item['title'] ?? get_the_title($post_id)),
                'action' => (string) ($item['action'] ?? __('Review the search opportunity.', 'astra-child')),
                'evidence' => sprintf(__('%1$s query impressions · %2$.1f%% query CTR · position %3$.1f · %4$s · %5$s page impressions · %6$.1f%% page CTR', 'astra-child'), number_format_i18n($impressions), $ctr * 100, $position, (string) ($item['query'] ?? ''), number_format_i18n($page_impressions), $page_ctr * 100),
                'score' => (float) ($item['score'] ?? 0) + ($auto ? 10 : 0),
                'confidence' => round(min(0.95, $confidence), 2),
                'safety' => $auto ? 'safe' : 'review',
                'auto' => $auto,
                'url' => get_edit_post_link($post_id, ''),
                'source' => __('Search Console + page-one growth', 'astra-child'),
            );
        }
    }
    foreach (mirrortalk_autonomy_episode_lifts(15) as $episode) {
        $post_id = (int) ($episode['post_id'] ?? 0);
        if (!$post_id || get_post_status($post_id) !== 'publish') continue;
        $profile = function_exists('mirrortalk_page_one_profile') ? mirrortalk_page_one_profile($post_id) : array();
        $gaps = (array) ($profile['gaps'] ?? array());
        $items[] = array(
            'id' => 'spotify:' . $post_id,
            'type' => 'spotify',
            'post_id' => $post_id,
            'title' => get_the_title($post_id),
            'action' => $gaps ? sprintf(__('Refresh this proven-demand episode page: add %s.', 'astra-child'), implode(', ', array_slice($gaps, 0, 3))) : __('Refresh this page with current listener context, clips and internal links.', 'astra-child'),
            'evidence' => sprintf(__('%1$s Spotify streams in the 4 days after release · %2$s/day prior baseline · released %3$s', 'astra-child'), number_format_i18n((int) $episode['post']), number_format_i18n((int) $episode['base']), $episode['date']),
            'score' => 50 + log(1 + (int) $episode['post']) * 6 + count($gaps) * 2,
            'confidence' => 0.7,
            'safety' => 'review',
            'auto' => false,
            'url' => get_edit_post_link($post_id, ''),
            'source' => __('Spotify release lift', 'astra-child'),
        );
    }
    $quality = (array) get_option('mirrortalk_quality_guardian', array());
    foreach (array_slice((array) ($quality['issues'] ?? array()), 0, 20) as $issue) {
        $post_id = (int) ($issue['post_id'] ?? 0);
        $severity = (string) ($issue['severity'] ?? 'medium');
        $items[] = array(
            'id' => 'quality:' . $post_id . ':' . sanitize_key((string) ($issue['type'] ?? 'issue')),
            'type' => 'quality',
            'post_id' => $post_id,
            'title' => (string) ($issue['content'] ?? __('Site quality', 'astra-child')),
            'action' => (string) ($issue['detail'] ?? __('Review the quality finding.', 'astra-child')),
            'evidence' => strtoupper($severity) . ' · ' . sanitize_key((string) ($issue['type'] ?? 'quality')),
            'score' => $severity === 'high' ? 95 : ($severity === 'medium' ? 70 : 45),
            'confidence' => 0.8,
            'safety' => 'review',
            'auto' => false,
            'url' => $post_id ? get_edit_post_link($post_id, '') : admin_url('admin.php?page=mirror-talk-intelligence#quality'),
            'source' => __('Quality Guardian', 'astra-child'),
        );
    }
    $unique = array();
    foreach ($items as $item) {
        $key = $item['type'] . ':' . (int) $item['post_id'];
        if (!isset($unique[$key]) || $item['score'] > $unique[$key]['score']) $unique[$key] = $item;
    }
    $items = array_values($unique);
    usort($items, function ($a, $b) { return $b['score'] <=> $a['score']; });
    $queue = array('generated' => $now, 'items' => array_slice($items, 0, 60), 'auto_count' => count(array_filter($items, function ($item) { return !empty($item['auto']); })));
    update_option('mirrortalk_autonomy_queue', $queue, false);
    set_transient('mirrortalk_autonomy_queue', $queue, 30 * MINUTE_IN_SECONDS);
    return $queue;
}
