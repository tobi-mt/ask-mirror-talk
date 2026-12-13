<?php
/**
 * Contextual discovery and reflection journey helpers.
 *
 * These features connect editorial content to Ask Mirror Talk without loading
 * the heavy Ask application outside its dedicated page.
 */

if (!defined('ABSPATH')) {
    exit;
}

function mirrortalk_topic_map() {
    return array(
        'purpose' => array(
            'label' => __('Purpose', 'astra-child'),
            'description' => __('Direction, calling and the work of living with intention. Explore conversations about meaning, purpose and the next step that fits your life.', 'astra-child'),
            'keywords' => array('purpose', 'calling', 'meaning', 'direction', 'career'),
            'prompt' => __('What is this season teaching me about purpose and my next meaningful step?', 'astra-child'),
        ),
        'resilience' => array(
            'label' => __('Resilience', 'astra-child'),
            'description' => __('Courage, recovery and steadiness through difficult seasons. Explore grounded conversations about adversity, strength and finding a way through.', 'astra-child'),
            'keywords' => array('resilience', 'courage', 'adversity', 'recovery', 'strength'),
            'prompt' => __('How can I meet this difficult season with courage without ignoring what I feel?', 'astra-child'),
        ),
        'relationships' => array(
            'label' => __('Relationships', 'astra-child'),
            'description' => __('Honest connection, communication, trust and healthy boundaries. Explore thoughtful conversations about love, family, friendship and self-respect.', 'astra-child'),
            'keywords' => array('relationship', 'relationships', 'love', 'communication', 'boundaries'),
            'prompt' => __('What would a healthier and more honest way of relating look like here?', 'astra-child'),
        ),
        'faith' => array(
            'label' => __('Faith & spirituality', 'astra-child'),
            'description' => __('Spiritual grounding, surrender, hope and inner formation. Explore conversations about faith, doubt, prayer and living with deeper trust.', 'astra-child'),
            'keywords' => array('faith', 'spiritual', 'spirituality', 'god', 'surrender'),
            'prompt' => __('How might faith and honest reflection help me see this situation differently?', 'astra-child'),
        ),
        'healing' => array(
            'label' => __('Healing', 'astra-child'),
            'description' => __('Gentle conversations about grief, change, forgiveness and wholeness. Explore grounded reflections on trauma, recovery and caring for yourself.', 'astra-child'),
            'keywords' => array('healing', 'grief', 'trauma', 'forgiveness', 'change'),
            'prompt' => __('What might healing ask me to acknowledge, release or approach with more compassion?', 'astra-child'),
        ),
        'leadership' => array(
            'label' => __('Leadership', 'astra-child'),
            'description' => __('Leading with clarity, service, integrity and humanity. Explore conversations about leadership, work, influence and building something that lasts.', 'astra-child'),
            'keywords' => array('leadership', 'leader', 'business', 'success', 'work'),
            'prompt' => __('What would it mean to lead this next step with clarity, integrity and care?', 'astra-child'),
        ),
    );
}

function mirrortalk_resolve_topic_context($post_id = 0) {
    $post_id = $post_id ?: (is_singular() ? get_queried_object_id() : 0);
    $searchable = '';

    if ($post_id) {
        $post = get_post($post_id);
        $searchable .= ' ' . get_the_title($post_id);
        // Read the stored excerpt directly. Filtered excerpt helpers may apply
        // the_content, which contains this feature and caused recursion.
        $searchable .= ' ' . ($post ? (string)$post->post_excerpt : '');
        $post_content = $post ? (string)$post->post_content : '';
        $searchable .= ' ' . wp_trim_words(wp_strip_all_tags((string) $post_content), 120, '');
        $categories = get_the_category($post_id);
        foreach ($categories as $category) {
            $searchable .= ' ' . $category->slug . ' ' . $category->name;
        }
    }

    $searchable = strtolower($searchable);
    foreach (mirrortalk_topic_map() as $slug => $topic) {
        foreach ($topic['keywords'] as $keyword) {
            if (strpos($searchable, strtolower($keyword)) !== false) {
                return array_merge(array('slug' => $slug), $topic);
            }
        }
    }

    return array(
        'slug' => 'reflection',
        'label' => __('Reflection', 'astra-child'),
        'description' => __('A quiet invitation to notice what matters and choose a grounded next step.', 'astra-child'),
        'prompt' => __('What is this conversation inviting me to notice about my life and my next step?', 'astra-child'),
    );
}

function mirrortalk_topic_rewrite_rules() {
    add_rewrite_rule(
        '^explore/(purpose|resilience|relationships|faith|healing|leadership)/page/([0-9]{1,})/?$',
        'index.php?mirror_topic=$matches[1]&paged=$matches[2]',
        'top'
    );
    add_rewrite_rule(
        '^explore/(purpose|resilience|relationships|faith|healing|leadership)/?$',
        'index.php?mirror_topic=$matches[1]',
        'top'
    );
}
add_action('init', 'mirrortalk_topic_rewrite_rules');

function mirrortalk_topic_query_var($query_vars) {
    $query_vars[] = 'mirror_topic';
    return $query_vars;
}
add_filter('query_vars', 'mirrortalk_topic_query_var');

function mirrortalk_topic_template($template) {
    $topic_slug = get_query_var('mirror_topic');
    if ($topic_slug && isset(mirrortalk_topic_map()[$topic_slug])) {
        return get_stylesheet_directory() . '/topic.php';
    }
    return $template;
}
add_filter('template_include', 'mirrortalk_topic_template');

function mirrortalk_refresh_topic_routes_once() {
    $route_version = function_exists('mirrortalk_release_version') ? mirrortalk_release_version() : '2';
    if (get_option('mirrortalk_topic_routes_version') !== $route_version) {
        flush_rewrite_rules(false);
        update_option('mirrortalk_topic_routes_version', $route_version, false);
    }
}
// Keep public requests read-only; activation and wp-admin provide a safe
// recovery path if the rewrite table is stale after deployment.
add_action('after_switch_theme', 'mirrortalk_refresh_topic_routes_once', 61);
add_action('admin_init', 'mirrortalk_refresh_topic_routes_once', 61);

function mirrortalk_build_ask_url($post_id = 0, $context = array()) {
    $post_id = $post_id ?: (is_singular() ? get_queried_object_id() : 0);
    $topic = array_merge(mirrortalk_resolve_topic_context($post_id), $context);
    $post = $post_id ? get_post($post_id) : null;

    return add_query_arg(
        array(
            'intent' => 'content_reflection',
            'theme' => sanitize_title($topic['slug']),
            'ref' => $post ? sanitize_title($post->post_name) : 'site_journey',
            'prefill' => $topic['prompt'],
        ),
        home_url('/ask-mirror-talk/')
    );
}

function mirrortalk_append_reflection_bridge($content) {
    static $rendering = false;
    if (!is_singular('post') || !in_the_loop() || !is_main_query()) {
        return $content;
    }
    if ($rendering) return $content;
    $rendering = true;

    $post_id = get_the_ID();
    $topic = mirrortalk_resolve_topic_context($post_id);
    $ask_url = mirrortalk_build_ask_url($post_id, $topic);

    ob_start();
    ?>
    <aside class="mt-reflection-bridge" aria-labelledby="mt-reflection-title-<?php echo esc_attr($post_id); ?>">
        <p class="mt-reflection-bridge__kicker"><?php esc_html_e('Reflect on this conversation', 'astra-child'); ?></p>
        <h2 id="mt-reflection-title-<?php echo esc_attr($post_id); ?>"><?php echo esc_html($topic['prompt']); ?></h2>
        <p><?php esc_html_e('Take this question into Ask Mirror Talk and receive a response grounded in related moments from the podcast archive.', 'astra-child'); ?></p>
        <a class="mt-button" href="<?php echo esc_url($ask_url); ?>"><?php esc_html_e('Reflect with Ask Mirror Talk', 'astra-child'); ?></a>
        <small><?php esc_html_e('You will be able to edit the question before sending it.', 'astra-child'); ?></small>
    </aside>
    <?php
    $result = $content . ob_get_clean();
    $rendering = false;
    return $result;
}
add_filter('the_content', 'mirrortalk_append_reflection_bridge', 24);

function mirrortalk_render_ask_dock() {
    if (is_admin() || is_page('ask-mirror-talk') || get_query_var('mirror_listen') || get_query_var('mirror_links') || is_404() || isset($_GET['mirror_player']) || (function_exists('mirrortalk_is_editor_preview_request') && mirrortalk_is_editor_preview_request())) {
        return;
    }

    $post_id = is_singular() ? get_queried_object_id() : 0;
    $topic = mirrortalk_resolve_topic_context($post_id);
    $label = is_singular('post')
        ? __('Reflect on this episode', 'astra-child')
        : __('Ask Mirror Talk', 'astra-child');
    ?>
    <a class="mt-ask-dock" href="<?php echo esc_url(mirrortalk_build_ask_url($post_id, $topic)); ?>" aria-label="<?php echo esc_attr($label); ?>" data-mt-open-dialog="mt-ask-invite">
        <span class="mt-ask-dock__mark" aria-hidden="true">✦</span>
        <span><?php echo esc_html($label); ?></span>
    </a>
    <?php
}
add_action('wp_footer', 'mirrortalk_render_ask_dock', 20);

function mirrortalk_autonomy_apply_post($post_id, $evidence = '', $queue_id = '', $mode = 'auto') {
    $post_id = absint($post_id);
    if (!$post_id || get_post_status($post_id) !== 'publish') return array('changed' => false, 'reason' => 'not_published');
    if (mirrortalk_autonomy_post_locked($post_id)) return array('changed' => false, 'reason' => 'editorial_lock');
    if (!function_exists('mirrortalk_composer_v2_run')) return array('changed' => false, 'reason' => 'composer_missing');
    $before = mirrortalk_autonomy_post_metrics($post_id);
    $before['title'] = (string) get_post_meta($post_id, '_mirrortalk_meta_title', true);
    $before['description'] = (string) get_post_meta($post_id, '_mirrortalk_meta_description', true);
    $before['owned_categories'] = (array) get_post_meta($post_id, '_mt_taxonomy_owned_categories', true);
    $before['owned_tags'] = (array) get_post_meta($post_id, '_mt_taxonomy_owned_tags', true);
    if (function_exists('mirrortalk_composer_v2_snapshot')) mirrortalk_composer_v2_snapshot($post_id);
    mirrortalk_composer_v2_run($post_id, true);
    if (function_exists('mirrortalk_guarded_taxonomy_run')) mirrortalk_guarded_taxonomy_run($post_id);
    $after_title = (string) get_post_meta($post_id, '_mirrortalk_meta_title', true);
    $after_description = (string) get_post_meta($post_id, '_mirrortalk_meta_description', true);
    $after_categories = (array) get_post_meta($post_id, '_mt_taxonomy_owned_categories', true);
    $after_tags = (array) get_post_meta($post_id, '_mt_taxonomy_owned_tags', true);
    $metadata_changed = $after_title !== $before['title'] || $after_description !== $before['description'];
    $taxonomy_changed = $after_categories !== $before['owned_categories'] || $after_tags !== $before['owned_tags'];
    if (!$metadata_changed && !$taxonomy_changed) return array('changed' => false, 'reason' => 'no_change', 'before' => $before);
    if (function_exists('mirrortalk_indexnow_queue_url')) mirrortalk_indexnow_queue_url(get_permalink($post_id));
    clean_post_cache($post_id);
    do_action('litespeed_purge_url', get_permalink($post_id));
    delete_transient('mirrortalk_autonomy_queue');
    $action = array(
        'id' => uniqid('mtl_', true),
        'time' => time(),
        'type' => 'composer',
        'mode' => sanitize_key($mode),
        'post_id' => $post_id,
        'title' => get_the_title($post_id),
        'queue_id' => (string) $queue_id,
        'evidence' => (string) $evidence,
        'before' => $before,
        'metadata_changed' => $metadata_changed ? 1 : 0,
        'taxonomy_changed' => $taxonomy_changed ? 1 : 0,
        'due' => time() + 30 * DAY_IN_SECONDS,
        'status' => 'applied',
    );
    mirrortalk_autonomy_save_action($action);
    delete_transient('mirrortalk_autonomy_stats');
    return array('changed' => true, 'action' => $action);
}

function mirrortalk_autonomy_run_cycle($dry_run = true) {
    if (get_transient('mirrortalk_autonomy_lock')) return array('locked' => true, 'applied' => array(), 'skipped' => array());
    set_transient('mirrortalk_autonomy_lock', 1, 15 * MINUTE_IN_SECONDS);
    $settings = mirrortalk_autonomy_settings();
    $max = max(1, min(10, (int) $settings['max_actions']));
    mirrortalk_autonomy_measure_actions();
    $queue = mirrortalk_autonomy_build_queue(true);
    $candidates = array_slice(array_values(array_filter((array) ($queue['items'] ?? array()), function ($item) { return !empty($item['auto']); })), 0, $max);
    $applied = array();
    $skipped = array();
    foreach ($candidates as $item) {
        $post_id = (int) ($item['post_id'] ?? 0);
        if (!$post_id || get_post_status($post_id) !== 'publish') { $skipped[] = array('post_id' => $post_id, 'reason' => 'not_published'); continue; }
        if (!function_exists('mirrortalk_composer_v2_run')) { $skipped[] = array('post_id' => $post_id, 'reason' => 'composer_missing'); continue; }
        if (mirrortalk_autonomy_post_locked($post_id)) { $skipped[] = array('post_id' => $post_id, 'reason' => 'editorial_lock'); continue; }
        if (mirrortalk_autonomy_recent_action($post_id, 'composer')) { $skipped[] = array('post_id' => $post_id, 'reason' => 'cooldown'); continue; }
        $before = mirrortalk_autonomy_post_metrics($post_id);
        if (($before['impressions'] ?? 0) < max(1, (int) $settings['min_impressions'])) { $skipped[] = array('post_id' => $post_id, 'reason' => 'insufficient_search_evidence'); continue; }
        if ($dry_run) {
            $applied[] = array('post_id' => $post_id, 'title' => get_the_title($post_id), 'dry_run' => true);
            continue;
        }
        $result = mirrortalk_autonomy_apply_post($post_id, (string) ($item['evidence'] ?? ''), (string) ($item['id'] ?? ''), 'auto');
        if (!empty($result['changed'])) $applied[] = $result['action'];
        else $skipped[] = array('post_id' => $post_id, 'reason' => $result['reason'] ?? 'no_change');
    }
    update_option('mirrortalk_autonomy_last_run', array('time' => time(), 'dry_run' => $dry_run ? 1 : 0, 'applied' => count($applied), 'skipped' => count($skipped)), false);
    delete_transient('mirrortalk_autonomy_stats');
    delete_transient('mirrortalk_autonomy_lock');
    return array('dry_run' => $dry_run, 'applied' => $applied, 'skipped' => $skipped);
}

function mirrortalk_autonomy_measure_actions() {
    $actions = mirrortalk_autonomy_actions();
    $changed = false;
    foreach ($actions as &$action) {
        if (($action['status'] ?? '') !== 'applied' || (int) ($action['due'] ?? 0) > time()) continue;
        $post_id = (int) ($action['post_id'] ?? 0);
        $before = (array) ($action['before'] ?? array());
        $after = mirrortalk_autonomy_post_metrics($post_id);
        if (!$post_id || empty($after['impressions']) || empty($before['impressions'])) {
            $action['status'] = 'unverified';
            $action['measured'] = time();
            $changed = true;
            continue;
        }
        $outcome = 'neutral';
        $click_delta = ($after['clicks'] - (int) $before['clicks']) / max(1, (int) $before['clicks']);
        $ctr_delta = ($after['ctr'] - (float) $before['ctr']) / max(0.0001, (float) $before['ctr']);
        $position_gain = (float) $before['position'] - (float) $after['position'];
        if ($click_delta >= 0.1 || $ctr_delta >= 0.1 || $position_gain >= 2) $outcome = 'improved';
        elseif ($click_delta <= -0.15 || (int) $after['impressions'] < (int) $before['impressions'] * 0.8) $outcome = 'declined';
        $action['status'] = 'measured';
        $action['measured'] = time();
        $action['after'] = $after;
        $action['outcome'] = $outcome;
        $changed = true;
    }
    unset($action);
    if ($changed) {
        update_option('mirrortalk_autonomy_actions', array_slice($actions, 0, 200), false);
        delete_transient('mirrortalk_autonomy_stats');
        $stats = mirrortalk_autonomy_stats(true);
        $paused = mirrortalk_autonomy_paused_types();
        foreach ($stats as $type => $row) {
            $measured = (int) $row['improved'] + (int) $row['neutral'] + (int) $row['declined'];
            if ($measured >= 5 && ((int) $row['improved'] / $measured) < 0.4) $paused[$type] = time() + 30 * DAY_IN_SECONDS;
        }
        update_option('mirrortalk_autonomy_paused', $paused, false);
    }
    return $changed;
}

function mirrortalk_autonomy_schedule_weekly($schedules) {
    if (!isset($schedules['weekly'])) $schedules['weekly'] = array('interval' => WEEK_IN_SECONDS, 'display' => __('Once Weekly', 'astra-child'));
    return $schedules;
}
add_filter('cron_schedules', 'mirrortalk_autonomy_schedule_weekly');

add_action('admin_init', function () {
    if (!wp_next_scheduled('mirrortalk_autonomy_weekly')) wp_schedule_event(time() + HOUR_IN_SECONDS, 'weekly', 'mirrortalk_autonomy_weekly');
}, 70);

add_action('mirrortalk_autonomy_weekly', function () {
    if (get_transient('mirrortalk_autonomy_lock')) return;
    mirrortalk_autonomy_measure_actions();
    mirrortalk_autonomy_build_queue(true);
    $settings = mirrortalk_autonomy_settings();
    if (!empty($settings['auto_safe']) && empty($settings['dry_run'])) mirrortalk_autonomy_run_cycle(false);
});

add_action('admin_post_mirrortalk_autonomy_import', function () {
    if (!current_user_can('manage_mirrortalk_seo')) wp_die(esc_html__('You cannot import this data.', 'astra-child'));
    check_admin_referer('mirrortalk_autonomy_import');
    $text = '';
    if (!empty($_FILES['spotify_csv']['tmp_name']) && is_uploaded_file($_FILES['spotify_csv']['tmp_name'])) {
        if ((int) $_FILES['spotify_csv']['size'] <= 2 * MB_IN_BYTES) $text = (string) file_get_contents($_FILES['spotify_csv']['tmp_name']);
    }
    if ($text === '' && !empty($_POST['spotify_csv_text'])) $text = (string) wp_unslash($_POST['spotify_csv_text']);
    $result = mirrortalk_autonomy_import_spotify($text, 'manual');
    if (is_wp_error($result)) {
        wp_safe_redirect(add_query_arg(array('page' => 'mirror-talk-learning', 'mtl_error' => rawurlencode($result->get_error_message())), admin_url('admin.php')));
    } else {
        wp_safe_redirect(add_query_arg(array('page' => 'mirror-talk-learning', 'mtl_imported' => (int) $result['rows'], 'mtl_errors' => (int) $result['errors']), admin_url('admin.php')));
    }
    exit;
});

add_action('admin_post_mirrortalk_autonomy_settings', function () {
    if (!current_user_can('manage_mirrortalk_seo')) wp_die(esc_html__('You cannot change these settings.', 'astra-child'));
    check_admin_referer('mirrortalk_autonomy_settings');
    mirrortalk_autonomy_save_settings(array(
        'auto_safe' => !empty($_POST['auto_safe']),
        'dry_run' => !empty($_POST['dry_run']),
        'max_actions' => $_POST['max_actions'] ?? 3,
        'min_impressions' => $_POST['min_impressions'] ?? 50,
    ));
    wp_safe_redirect(add_query_arg(array('page' => 'mirror-talk-learning', 'mtl_settings' => 1), admin_url('admin.php')));
    exit;
});

add_action('admin_post_mirrortalk_autonomy_refresh', function () {
    if (!current_user_can('manage_mirrortalk_seo')) wp_die(esc_html__('You cannot refresh this analysis.', 'astra-child'));
    check_admin_referer('mirrortalk_autonomy_refresh');
    mirrortalk_autonomy_measure_actions();
    mirrortalk_autonomy_spotify_summary(null, true);
    mirrortalk_autonomy_build_queue(true);
    wp_safe_redirect(add_query_arg(array('page' => 'mirror-talk-learning', 'mtl_refreshed' => 1), admin_url('admin.php')));
    exit;
});

add_action('admin_post_mirrortalk_autonomy_apply', function () {
    if (!current_user_can('manage_mirrortalk_seo')) wp_die(esc_html__('You cannot apply this refresh.', 'astra-child'));
    $post_id = absint($_GET['post_id'] ?? 0);
    check_admin_referer('mirrortalk_autonomy_apply_' . $post_id);
    $result = mirrortalk_autonomy_apply_post($post_id, __('Manual approval from the learning loop', 'astra-child'), 'manual', 'manual');
    $flag = !empty($result['changed']) ? 'applied' : 'skipped';
    $reason = sanitize_key($result['reason'] ?? '');
    wp_safe_redirect(add_query_arg(array('page' => 'mirror-talk-learning', 'mtl_manual' => $flag, 'mtl_reason' => $reason), admin_url('admin.php')));
    exit;
});

add_action('admin_post_mirrortalk_autonomy_cycle', function () {
    if (!current_user_can('manage_mirrortalk_seo')) wp_die(esc_html__('You cannot run this cycle.', 'astra-child'));
    check_admin_referer('mirrortalk_autonomy_cycle');
    $mode = sanitize_key($_POST['mode'] ?? 'dry');
    $result = mirrortalk_autonomy_run_cycle($mode !== 'live');
    $count = is_array($result['applied'] ?? null) ? count($result['applied']) : 0;
    wp_safe_redirect(add_query_arg(array('page' => 'mirror-talk-learning', 'mtl_cycle' => $mode === 'live' ? 'live' : 'dry', 'mtl_applied' => $count), admin_url('admin.php')));
    exit;
});

add_action('admin_menu', function () {
    add_submenu_page('mirror-talk-intelligence', __('Learning loop', 'astra-child'), __('Learning loop', 'astra-child'), 'manage_mirrortalk_seo', 'mirror-talk-learning', 'mirrortalk_autonomy_page');
}, 28);

function mirrortalk_autonomy_page() {
    if (!current_user_can('manage_mirrortalk_seo')) return;
    $settings = mirrortalk_autonomy_settings();
    $summary = mirrortalk_autonomy_spotify_summary();
    $queue = mirrortalk_autonomy_build_queue();
    $actions = mirrortalk_autonomy_actions();
    $stats = mirrortalk_autonomy_stats();
    $paused = mirrortalk_autonomy_paused_types();
    $last = (array) get_option('mirrortalk_autonomy_last_run', array());
    $rate = mirrortalk_autonomy_success_rate('composer');
    echo '<div class="wrap"><h1>' . esc_html__('Learning loop', 'astra-child') . '</h1>';
    echo '<p>' . esc_html__('Evidence in, safe actions out. The loop combines search, Spotify and quality signals, refreshes only reversible metadata for pages with verified search evidence, and measures the outcome after 30 days. It never publishes, deletes, rewrites body copy or changes redirects.', 'astra-child') . '</p>';
    echo '<style>
    .mtl-cards,.mtl-grid,.mtl-box,.mti-table-wrap{min-width:0;max-width:100%}
    .mtl-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin:18px 0}
    .mtl-card{padding:14px;border:1px solid #dcdcde;border-radius:10px;background:#fff}
    .mtl-card strong{display:block;font-size:22px;line-height:1.1}
    .mtl-card small{display:block;margin-top:4px;color:#646970}
    .mtl-badge{display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700;white-space:nowrap}
    .mtl-badge.is-safe{color:#116329;background:#edfaef;border:1px solid #b7d5c0}
    .mtl-badge.is-review{color:#8a5a00;background:#fff8e5;border:1px solid #e3c58b}
    .mtl-badge.is-spotify{color:#0a4b78;background:#eef6fb;border:1px solid #b6d6ea}
    .mtl-badge.is-quality{color:#8a2424;background:#fcf0f1;border:1px solid #e6b8bd}
    .mtl-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;margin:18px 0}
    .mtl-box{padding:16px;border:1px solid #dcdcde;border-radius:10px;background:#fff}
    .mtl-box h2{margin-top:0}
    .mtl-actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:14px 0}
    .mtl-muted{color:#646970}
    @media(max-width:782px){.mtl-grid{grid-template-columns:1fr}}
    </style>';
    if (!empty($_GET['mtl_error'])) echo '<div class="notice notice-error"><p>' . esc_html(rawurldecode((string) $_GET['mtl_error'])) . '</p></div>';
    if (isset($_GET['mtl_imported'])) echo '<div class="notice notice-success"><p>' . esc_html(sprintf(__('Imported %1$d Spotify days (%2$d invalid rows skipped).', 'astra-child'), (int) $_GET['mtl_imported'], (int) ($_GET['mtl_errors'] ?? 0))) . '</p></div>';
    if (!empty($_GET['mtl_settings'])) echo '<div class="notice notice-success"><p>' . esc_html__('Learning-loop settings saved.', 'astra-child') . '</p></div>';
    $cycle = sanitize_key($_GET['mtl_cycle'] ?? '');
    if ($cycle === 'dry') echo '<div class="notice notice-info"><p>' . esc_html(sprintf(__('Dry run complete. %d safe action(s) would run; nothing was changed.', 'astra-child'), (int) ($_GET['mtl_applied'] ?? 0))) . '</p></div>';
    if ($cycle === 'live') echo '<div class="notice notice-success"><p>' . esc_html(sprintf(__('Safe cycle complete. %d reversible action(s) applied and queued for 30-day measurement.', 'astra-child'), (int) ($_GET['mtl_applied'] ?? 0))) . '</p></div>';
    if (!empty($_GET['mtl_refreshed'])) echo '<div class="notice notice-success"><p>' . esc_html__('Analysis and due measurements refreshed.', 'astra-child') . '</p></div>';
    if (!empty($_GET['mtl_manual'])) {
        if ($_GET['mtl_manual'] === 'applied') {
            echo '<div class="notice notice-success"><p>' . esc_html__('Safe refresh applied. The previous values were snapshotted and the result will be measured in 30 days.', 'astra-child') . '</p></div>';
        } else {
            $reason = sanitize_key($_GET['mtl_reason'] ?? '');
            echo '<div class="notice notice-info"><p>' . esc_html__('No change applied. The page is already current, locked, in cooldown, or the composer produced an identical result.', 'astra-child') . ($reason ? ' <code>' . esc_html($reason) . '</code>' : '') . '</p></div>';
        }
    }
    echo '<div class="mtl-cards">';
    $page_one_last = (int) get_option('mirrortalk_page_one_last_run', 0);
    $page_one_audit = array_reverse((array) get_option('mirrortalk_page_one_audit', array()));
    $page_one_applied = (int) ($page_one_audit[0]['applied'] ?? 0);
    $cards = array(
        array(__('Spotify all-time', 'astra-child'), number_format_i18n((int) ($summary['total'] ?? 0)), sprintf(__('%s days · through %s', 'astra-child'), number_format_i18n((int) ($summary['rows'] ?? 0)), (string) ($summary['last'] ?? '—'))),
        array(__('30-day median', 'astra-child'), number_format_i18n((int) round($summary['last30']['median'] ?? 0)) . '/day', isset($summary['change30']) && $summary['change30'] !== null ? sprintf(__('%+.1f%% vs prior 30', 'astra-child'), $summary['change30']) : __('no comparison', 'astra-child')),
        array(__('90-day median', 'astra-child'), number_format_i18n((int) round($summary['last90']['median'] ?? 0)) . '/day', isset($summary['change90']) && $summary['change90'] !== null ? sprintf(__('%+.1f%% vs prior 90', 'astra-child'), $summary['change90']) : __('no comparison', 'astra-child')),
        array(__('Queue', 'astra-child'), number_format_i18n(count((array) ($queue['items'] ?? array()))), sprintf(__('%d safe candidates', 'astra-child'), (int) ($queue['auto_count'] ?? 0))),
        array(__('Safe autonomy', 'astra-child'), !empty($settings['auto_safe']) ? __('On', 'astra-child') : __('Off', 'astra-child'), !empty($settings['dry_run']) ? __('dry-run mode', 'astra-child') : __('live when enabled', 'astra-child')),
        array(__('Composer success', 'astra-child'), $rate === null ? __('Learning', 'astra-child') : round($rate * 100) . '%', $rate === null ? __('needs 30-day outcomes', 'astra-child') : __('measured actions', 'astra-child')),
        array(__('Safe supporting links', 'astra-child'), number_format_i18n($page_one_applied), $page_one_last ? sprintf(__('last page-one run %s', 'astra-child'), wp_date('j M Y H:i', $page_one_last)) : __('not run yet', 'astra-child')),
    );
    foreach ($cards as $card) echo '<div class="mtl-card"><strong>' . esc_html($card[1]) . '</strong><small>' . esc_html($card[0]) . ' · ' . esc_html($card[2]) . '</small></div>';
    echo '</div>';
    if (!empty($summary['top_days'])) {
        echo '<details class="mtl-box" style="margin:0 0 16px"><summary><strong>' . esc_html__('Recent Spotify peaks', 'astra-child') . '</strong></summary><ul>';
        foreach (array_slice((array) $summary['top_days'], 0, 6) as $day) echo '<li>' . esc_html((string) $day['date']) . ' — ' . esc_html(number_format_i18n((int) $day['value'])) . '</li>';
        echo '</ul></details>';
    }
    echo '<div class="mtl-grid">';
    echo '<div class="mtl-box"><h2>' . esc_html__('Import Spotify data', 'astra-child') . '</h2><p class="mtl-muted">' . esc_html__('Upload the daily Spotify for Artists CSV or paste it. Dates and stream counts only; no listener-level data.', 'astra-child') . '</p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" enctype="multipart/form-data"><input type="hidden" name="action" value="mirrortalk_autonomy_import">';
    wp_nonce_field('mirrortalk_autonomy_import');
    echo '<p><input type="file" name="spotify_csv" accept=".csv,text/csv"></p><p><textarea name="spotify_csv_text" rows="5" class="large-text" placeholder="' . esc_attr__('Date,Streams & downloads', 'astra-child') . '"></textarea></p><p><button class="button button-primary" type="submit">' . esc_html__('Import Spotify CSV', 'astra-child') . '</button></p></form>';
    if (!empty($summary['updated'])) echo '<p class="mtl-muted">' . esc_html(sprintf(__('Last import %s · %s to %s', 'astra-child'), wp_date('j M Y H:i', (int) $summary['updated']), (string) ($summary['first'] ?? '—'), (string) ($summary['last'] ?? '—'))) . '</p>';
    echo '</div>';
    echo '<div class="mtl-box"><h2>' . esc_html__('Autonomy settings', 'astra-child') . '</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="mirrortalk_autonomy_settings">';
    wp_nonce_field('mirrortalk_autonomy_settings');
    echo '<p><label><input type="checkbox" name="auto_safe" value="1" ' . checked(!empty($settings['auto_safe']), true, false) . '> <strong>' . esc_html__('Enable safe autonomy', 'astra-child') . '</strong></label></p><p><label><input type="checkbox" name="dry_run" value="1" ' . checked(!empty($settings['dry_run']), true, false) . '> ' . esc_html__('Dry-run only (recommend, do not change)', 'astra-child') . '</label></p><p><label>' . esc_html__('Max actions per weekly cycle', 'astra-child') . ' <input type="number" name="max_actions" min="1" max="10" value="' . esc_attr((string) $settings['max_actions']) . '"></label></p><p><label>' . esc_html__('Minimum impressions before metadata auto-refresh', 'astra-child') . ' <input type="number" name="min_impressions" min="1" max="1000" value="' . esc_attr((string) $settings['min_impressions']) . '"></label></p><p><button class="button" type="submit">' . esc_html__('Save settings', 'astra-child') . '</button></p></form>';
    echo '<p class="mtl-muted">' . esc_html__('Safe autonomy only recomposes search metadata and evidence-backed taxonomy. Manual/locked pages, redirect sources and pages without verified search evidence are skipped. Every change is snapshotted; a type is paused when its 30-day success rate falls below 40%.', 'astra-child') . '</p></div>';
    echo '</div>';
    echo '<div class="mtl-actions"><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="mirrortalk_autonomy_refresh">';
    wp_nonce_field('mirrortalk_autonomy_refresh');
    echo '<button class="button" type="submit">' . esc_html__('Refresh analysis', 'astra-child') . '</button></form><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="mirrortalk_autonomy_cycle"><input type="hidden" name="mode" value="dry">';
    wp_nonce_field('mirrortalk_autonomy_cycle');
    echo '<button class="button" type="submit">' . esc_html__('Run dry run', 'astra-child') . '</button></form><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="return confirm(\'' . esc_js(__('Run the safe cycle now? Only reversible metadata actions for pages with verified search evidence will run.', 'astra-child')) . '\')"><input type="hidden" name="action" value="mirrortalk_autonomy_cycle"><input type="hidden" name="mode" value="live">';
    wp_nonce_field('mirrortalk_autonomy_cycle');
    echo '<button class="button button-primary" type="submit">' . esc_html__('Run safe cycle', 'astra-child') . '</button></form><span class="mtl-muted">' . esc_html(!empty($last['time']) ? sprintf(__('Last cycle %s · %d applied', 'astra-child'), wp_date('j M Y H:i', (int) $last['time']), (int) ($last['applied'] ?? 0)) : __('No cycle run yet', 'astra-child')) . '</span></div>';
    echo '<h2>' . esc_html__('Ranked priorities', 'astra-child') . '</h2><div class="mti-table-wrap"><table class="widefat striped"><thead><tr><th>' . esc_html__('Signal', 'astra-child') . '</th><th>' . esc_html__('Target', 'astra-child') . '</th><th>' . esc_html__('Evidence', 'astra-child') . '</th><th>' . esc_html__('Recommended action', 'astra-child') . '</th><th>' . esc_html__('Safety', 'astra-child') . '</th></tr></thead><tbody>';
    foreach (array_slice((array) ($queue['items'] ?? array()), 0, 15) as $item) {
        $type = sanitize_key((string) ($item['type'] ?? 'search'));
        $badge = $type === 'spotify' ? 'is-spotify' : ($type === 'quality' ? 'is-quality' : 'is-review');
        $target_html = '<strong>' . esc_html((string) ($item['title'] ?? '')) . '</strong>';
        if (!empty($item['url'])) $target_html .= '<br><a href="' . esc_url($item['url']) . '">' . esc_html__('Open', 'astra-child') . '</a>';
        $item_post_id = (int) ($item['post_id'] ?? 0);
        if ($item_post_id && get_post_status($item_post_id) === 'publish' && !mirrortalk_autonomy_post_locked($item_post_id)) {
            $apply_url = wp_nonce_url(add_query_arg(array('action' => 'mirrortalk_autonomy_apply', 'post_id' => $item_post_id), admin_url('admin-post.php')), 'mirrortalk_autonomy_apply_' . $item_post_id);
            $target_html .= ' <a class="button button-small" href="' . esc_url($apply_url) . '" onclick="return confirm(\'' . esc_js(__('Apply a reversible metadata/taxonomy refresh to this page? A snapshot is recorded first.', 'astra-child')) . '\')">' . esc_html__('Apply metadata refresh', 'astra-child') . '</a>';
        }
        echo '<tr><td><span class="mtl-badge ' . esc_attr($badge) . '">' . esc_html(ucfirst($type)) . '</span><br><small>' . esc_html((string) ($item['source'] ?? '')) . '</small></td><td>' . $target_html . '</td><td>' . esc_html((string) ($item['evidence'] ?? '')) . '</td><td>' . esc_html((string) ($item['action'] ?? '')) . '</td><td><span class="mtl-badge ' . (!empty($item['auto']) ? 'is-safe' : 'is-review') . '">' . (!empty($item['auto']) ? esc_html__('Safe auto', 'astra-child') : esc_html__('Review', 'astra-child')) . '</span><br><small>' . esc_html(sprintf(__('%d%% confidence', 'astra-child'), round((float) ($item['confidence'] ?? 0) * 100))) . '</small></td></tr>';
    }
    if (empty($queue['items'])) echo '<tr><td colspan="5">' . esc_html__('No priorities yet. Import search data and/or Spotify data, then refresh.', 'astra-child') . '</td></tr>';
    echo '</tbody></table></div>';
    echo '<h2>' . esc_html__('Applied actions and outcomes', 'astra-child') . '</h2><div class="mti-table-wrap"><table class="widefat striped"><thead><tr><th>' . esc_html__('When', 'astra-child') . '</th><th>' . esc_html__('Action', 'astra-child') . '</th><th>' . esc_html__('Before', 'astra-child') . '</th><th>' . esc_html__('After / outcome', 'astra-child') . '</th></tr></thead><tbody>';
    foreach (array_slice($actions, 0, 12) as $action) {
        $before = (array) ($action['before'] ?? array());
        $after = (array) ($action['after'] ?? array());
        $outcome = (string) ($action['outcome'] ?? $action['status'] ?? '');
        $before_text = sprintf(__('%s impressions · %.1f%% CTR · pos %.1f', 'astra-child'), number_format_i18n((int) ($before['impressions'] ?? 0)), ((float) ($before['ctr'] ?? 0)) * 100, (float) ($before['position'] ?? 0));
        $after_text = $after ? sprintf(__('%s impressions · %.1f%% CTR · pos %.1f', 'astra-child'), number_format_i18n((int) ($after['impressions'] ?? 0)), ((float) ($after['ctr'] ?? 0)) * 100, (float) ($after['position'] ?? 0)) : '';
        $outcome_class = $outcome === 'improved' ? 'is-safe' : ($outcome === 'declined' ? 'is-quality' : 'is-review');
        echo '<tr><td>' . esc_html(wp_date('j M Y H:i', (int) ($action['time'] ?? 0))) . '</td><td><strong>' . esc_html((string) ($action['title'] ?? __('Document', 'astra-child'))) . '</strong><br><small>' . esc_html((string) ($action['type'] ?? '')) . '</small></td><td>' . esc_html($before_text) . '</td><td>' . ($after_text !== '' ? esc_html($after_text) . '<br>' : '') . '<span class="mtl-badge ' . esc_attr($outcome_class) . '">' . esc_html(ucfirst($outcome ?: 'applied')) . '</span></td></tr>';
    }
    if (!$actions) echo '<tr><td colspan="4">' . esc_html__('No actions applied yet.', 'astra-child') . '</td></tr>';
    echo '</tbody></table></div>';
    if ($stats) {
        echo '<h2>' . esc_html__('What the loop has learned', 'astra-child') . '</h2><div class="mti-table-wrap"><table class="widefat striped"><thead><tr><th>' . esc_html__('Action type', 'astra-child') . '</th><th>' . esc_html__('Measured', 'astra-child') . '</th><th>' . esc_html__('Improved', 'astra-child') . '</th><th>' . esc_html__('Neutral', 'astra-child') . '</th><th>' . esc_html__('Declined', 'astra-child') . '</th><th>' . esc_html__('Success rate', 'astra-child') . '</th><th>' . esc_html__('Status', 'astra-child') . '</th></tr></thead><tbody>';
        foreach ($stats as $type => $row) {
            $measured = (int) $row['improved'] + (int) $row['neutral'] + (int) $row['declined'];
            echo '<tr><td>' . esc_html($type) . '</td><td>' . esc_html(number_format_i18n($measured)) . '</td><td>' . esc_html(number_format_i18n((int) $row['improved'])) . '</td><td>' . esc_html(number_format_i18n((int) $row['neutral'])) . '</td><td>' . esc_html(number_format_i18n((int) $row['declined'])) . '</td><td>' . esc_html($measured ? round(((int) $row['improved'] / $measured) * 100) . '%' : '—') . '</td><td>' . (isset($paused[$type]) ? '<span class="mtl-badge is-quality">' . esc_html__('Paused', 'astra-child') . '</span>' : '<span class="mtl-badge is-safe">' . esc_html__('Active', 'astra-child') . '</span>') . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '<details style="margin-top:18px"><summary><strong>' . esc_html__('How the loop learns', 'astra-child') . '</strong></summary><ul><li>' . esc_html__('Safe actions are limited to reversible search metadata and taxonomy refreshes for pages with verified search evidence.', 'astra-child') . '</li><li>' . esc_html__('Manual titles, descriptions, redirect sources and locked pages are never touched.', 'astra-child') . '</li><li>' . esc_html__('Every action is snapshotted and measured after 30 days; a type is paused if its success rate falls below 40% after five measured actions.', 'astra-child') . '</li><li>' . esc_html__('Spotify and quality findings are prioritised for editorial review; the loop does not rewrite body copy, publish, delete or change redirects.', 'astra-child') . '</li><li>' . esc_html__('Supporting internal links and focus evidence are applied by the existing Page-one Growth safe cycle; this panel reports its last applied count.', 'astra-child') . '</li></ul></details>';
    echo '</div>';
}
