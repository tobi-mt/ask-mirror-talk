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
    // Permanent rewrites are safe to cache at the edge. This keeps crawler
    // bursts on HCDN/LiteSpeed instead of consuming PHP workers and DB
    // connections. Rule changes are rare and are followed by a cache purge.
    header('Cache-Control: public, max-age=3600');
    header('CDN-Cache-Control: public, max-age=3600');
    header('X-LiteSpeed-Cache-Control: public,max-age=3600');
    exit;
}, 0);

/* -------------------------------------------------------------------------
 * Admin studio polish: searchable composer list, safer actions, mobile tables.
 * ---------------------------------------------------------------------- */
add_action('admin_head', function () {
    echo '<style>
    @media (max-width: 782px) {
        body[class*="mirror-talk"] #wpbody-content table.widefat,
        body[class*="mirror-talk"] .mt-composer-admin table {
            display: block; width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch;
        }
        body[class*="mirror-talk"] #wpbody-content table.widefat thead,
        body[class*="mirror-talk"] #wpbody-content table.widefat tbody { min-width: 720px; }
        body[class*="mirror-talk"] .mti-head,
        body[class*="mirror-talk"] .mti-panel > header { flex-wrap: wrap; }
        body[class*="mirror-talk"] .mti-head > div,
        body[class*="mirror-talk"] .mti-panel > header > div { min-width: 0; }
        body[class*="mirror-talk"] .card { min-width: 0; }
        body[class*="mirror-talk"] .card h2,
        body[class*="mirror-talk"] .card p { overflow-wrap: anywhere; }
        body[class*="mirror-talk"] .mt-growth-picker select { width: 100%; max-width: 100%; min-width: 0; }
        body[class*="mirror-talk"] .mt-composer-admin table th:last-child,
        body[class*="mirror-talk"] .mt-composer-admin table td:last-child {
            position: sticky; right: 0; z-index: 1; background: #fff; box-shadow: -6px 0 12px rgba(0, 0, 0, .06);
        }
        body[class*="mirror-talk"] .mt-composer-admin table tr:nth-child(odd) td:last-child { background: #f6f7f7; }
        body.toplevel_page_mirror-talk-intelligence .mti-tabs { display: grid; grid-template-columns: repeat(auto-fit, minmax(110px, 1fr)); gap: 6px 10px; }
        body.toplevel_page_mirror-talk-intelligence .mti-tabs a { padding: 6px 8px; font-size: 12px; line-height: 1.35; }
        body.mirror-talk-intelligence_page_mirror-talk-composer #wpbody-content table.widefat th:last-child,
        body.mirror-talk-intelligence_page_mirror-talk-composer #wpbody-content table.widefat td:last-child {
            position: sticky; right: 0; z-index: 1; background: #fff; box-shadow: -6px 0 12px rgba(0, 0, 0, .06);
        }
        body.mirror-talk-intelligence_page_mirror-talk-composer #wpbody-content table.widefat tr:nth-child(odd) td:last-child { background: #f6f7f7; }
        body.mirror-talk-intelligence_page_mirror-talk-rss-ingestion #wpbody-content table.widefat th:last-child,
        body.mirror-talk-intelligence_page_mirror-talk-rss-ingestion #wpbody-content table.widefat td:last-child {
            position: sticky; right: 0; z-index: 1; background: #fff; box-shadow: -6px 0 12px rgba(0, 0, 0, .06);
        }
        body.mirror-talk-intelligence_page_mirror-talk-rss-ingestion #wpbody-content table.widefat tr:nth-child(odd) td:last-child { background: #f6f7f7; }
    }
    .mti-tabs { display: flex; flex-wrap: wrap; gap: 8px 18px; }
    .mt-admin-jump { display: flex; flex-wrap: wrap; gap: 6px 14px; margin: 0 0 18px; padding: 10px 12px; border: 1px solid #dcdcde; border-radius: 10px; background: #fff; }
    .mt-admin-jump a { text-decoration: none; font-weight: 600; }
    .mt-admin-note { margin: 8px 0 0; color: #50575e; }
    .mt-admin-counter { display: block; margin-top: 4px; color: #646970; font-size: 11px; text-align: right; }
    </style>';
});

add_filter('posts_where', function ($where, $query) {
    if (!is_admin()) return $where;
    if (($_GET['page'] ?? '') !== 'mirror-talk-composer' || !empty($_GET['post_id'])) return $where;
    $search = isset($_GET['s']) && is_string($_GET['s']) ? trim(wp_unslash($_GET['s'])) : '';
    if ($search === '') return $where;
    if ((int) $query->get('posts_per_page') !== 50) return $where;
    global $wpdb;
    return $where . $wpdb->prepare(" AND {$wpdb->posts}.post_title LIKE %s", '%' . $wpdb->esc_like($search) . '%');
}, 10, 2);

add_action('admin_footer', function () {
    $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    if ($page === 'mirror-talk-composer') {
        ?>
        <script>
        (function () {
            var params = new URLSearchParams(location.search);
            var postId = params.get('post_id');
            if (!postId) {
                var select = document.querySelector('form select[name="content_type"]');
                var form = select ? select.closest('form') : null;
                var search = params.get('s') || '';
                if (form) {
                    select.value = params.get('content_type') || '';
                    var label = document.createElement('label');
                    label.appendChild(document.createTextNode('Search '));
                    var input = document.createElement('input');
                    input.type = 'search'; input.name = 's'; input.value = search; input.placeholder = 'Post or page title…';
                    label.appendChild(input);
                    form.appendChild(document.createTextNode(' '));
                    form.appendChild(label);
                    var button = document.createElement('button');
                    button.className = 'button'; button.type = 'submit'; button.textContent = 'Search';
                    form.appendChild(document.createTextNode(' '));
                    form.appendChild(button);
                    if (search) {
                        var clear = document.createElement('a');
                        clear.href = <?php echo wp_json_encode(admin_url('admin.php?page=mirror-talk-composer')); ?>;
                        clear.textContent = 'Clear search';
                        form.appendChild(document.createTextNode(' '));
                        form.appendChild(clear);
                    }
                }
                document.querySelectorAll('#wpbody-content th').forEach(function (th) {
                    if (th.textContent.trim() === 'Protected URL') th.textContent = 'Public URL';
                });
                document.querySelectorAll('#wpbody-content tbody tr').forEach(function (tr) {
                    var td = tr.children[4];
                    if (!td) return;
                    var path = td.textContent.trim();
                    if (path.charAt(0) !== '/') return;
                    td.textContent = '';
                    var link = document.createElement('a');
                    link.href = location.origin + path;
                    link.target = '_blank'; link.rel = 'noopener'; link.textContent = path;
                    td.appendChild(link);
                });
                var tbody = document.querySelector('#wpbody-content tbody');
                if (tbody && !tbody.querySelector('tr') && search) {
                    var row = document.createElement('tr');
                    var cell = document.createElement('td');
                    cell.colSpan = 6;
                    cell.textContent = 'No content matches this search.';
                    row.appendChild(cell);
                    tbody.appendChild(row);
                }
                document.querySelectorAll('#wpbody-content th').forEach(function (th) {
                    if (th.textContent.trim() === 'Report') th.textContent = 'Review';
                });
                document.querySelectorAll('#wpbody-content tbody tr').forEach(function (row) {
                    var link = Array.prototype.find.call(row.querySelectorAll('a'), function (anchor) {
                        return /Review, correct or restore/.test(anchor.textContent);
                    });
                    if (!link) return;
                    var title = row.querySelector('td strong');
                    title = title ? title.textContent.trim() : '';
                    link.textContent = 'Review';
                    if (title) link.setAttribute('aria-label', 'Review, correct or restore ' + title);
                });
            } else {
                document.querySelectorAll('.mt-composer-admin > p').forEach(function (p) {
                    if (p.textContent.indexOf('Protected URL:') !== -1) p.innerHTML = p.innerHTML.replace('Protected URL:', 'Public URL:');
                    var next = p.nextElementSibling;
                    if (p.textContent.indexOf('Source changed since composition') !== -1 && (!next || !next.classList.contains('mt-admin-note'))) {
                        var note = document.createElement('p');
                        note.className = 'description mt-admin-note';
                        note.textContent = 'The source changed after composition. Choose Recompose to rebuild generated decisions from the current text, or review each decision below.';
                        p.insertAdjacentElement('afterend', note);
                    }
                });
                document.querySelectorAll('.mt-composer-admin table tbody tr').forEach(function (tr) {
                    var label = tr.querySelector('td strong');
                    var control = tr.querySelector('td:last-child a.button');
                    if (label && control) control.setAttribute('aria-label', control.textContent.trim() + ' ' + label.textContent.trim());
                });
                [['search_title', 70], ['description', 320]].forEach(function (pair) {
                    var field = document.querySelector('.mt-composer-corrections [name="' + pair[0] + '"]');
                    if (!field) return;
                    var counter = document.createElement('small');
                    counter.className = 'mt-admin-counter';
                    var update = function () { counter.textContent = field.value.length + ' / ' + pair[1] + ' characters'; };
                    field.addEventListener('input', update); field.insertAdjacentElement('afterend', counter); update();
                });
            }
        })();
        </script>
        <?php
    }
    if ($page === 'mirror-talk-seo') {
        ?>
        <script>
        (function () {
            document.querySelectorAll('a[href*="mirrortalk_connector_disconnect"]').forEach(function (link) {
                link.addEventListener('click', function (event) {
                    if (!window.confirm('Disconnect this search engine and erase its stored credentials? You can reconnect later.')) event.preventDefault();
                });
            });
            ['Google Search Console', 'Bing Webmaster Tools'].forEach(function (title) {
                var connected = Array.prototype.some.call(document.querySelectorAll('.card'), function (card) {
                    var heading = card.querySelector('h3');
                    return heading && heading.textContent.trim() === title && /Connected/i.test(card.innerText);
                });
                if (!connected) return;
                var setup = Array.prototype.find.call(document.querySelectorAll('#wpbody-content h3'), function (heading) {
                    return heading.textContent.trim() === title && !heading.closest('.card');
                });
                if (!setup) return;
                var node = setup;
                while (node) {
                    var next = node.nextElementSibling;
                    node.style.display = 'none';
                    if (!next || next.matches('h2,h3')) break;
                    node = next;
                }
            });
            var headings = Array.prototype.filter.call(document.querySelectorAll('#wpbody-content h2'), function (heading) {
                return /IndexNow|Search data connections|Redirect manager|Full-site link crawler|AI visibility|Readiness checks/.test(heading.textContent);
            });
            if (headings.length) {
                var nav = document.createElement('nav');
                nav.className = 'mt-admin-jump';
                nav.setAttribute('aria-label', 'SEO sections');
                headings.forEach(function (heading, index) {
                    heading.id = heading.id || 'mt-seo-section-' + index;
                    var link = document.createElement('a');
                    link.href = '#' + heading.id;
                    link.textContent = heading.textContent.trim();
                    nav.appendChild(link);
                });
                var wrap = document.querySelector('#wpbody-content .wrap');
                if (wrap) {
                    var title = wrap.querySelector('h1');
                    if (title && title.nextSibling) wrap.insertBefore(nav, title.nextSibling);
                    else wrap.insertBefore(nav, wrap.firstChild);
                }
            }
        })();
        </script>
        <?php
    }
});

add_action('admin_footer', function () {
    ?>
    <script>
    (function () {
        if (document.body.className.indexOf('mirror-talk') === -1) return;
        var confirmations = [
            ['a[href*="mirrortalk_serp_restore_post"]', 'Restore the previous title and description for this document? The current values will be replaced.'],
            ['a[href*="mt_elementor_action=restore"]', 'Restore the original Elementor version? The current content will be replaced.'],
            ['a[href*="mt_elementor_action=auto_start"]', 'Start automatic migration now? Confirm the staging snapshot and backup are ready.'],
            ['a[href*="mt_delete_redirect"]', 'Delete this redirect rule?'],
            ['a[href*="mirrortalk_composer_v2_restore"]', 'Restore the previous Composer state? The current generated decisions will be replaced.']
        ];
        confirmations.forEach(function (pair) {
            document.querySelectorAll(pair[0]).forEach(function (link) {
                if (link.dataset.mtConfirm) return;
                link.dataset.mtConfirm = '1';
                link.addEventListener('click', function (event) {
                    if (!window.confirm(pair[1])) event.preventDefault();
                });
            });
        });
        document.querySelectorAll('button, input[type="submit"]').forEach(function (button) {
            var text = (button.textContent || button.value || '').trim();
            if (text === 'Restore false-positive titles' && button.form && !button.dataset.mtConfirm) {
                button.dataset.mtConfirm = '1';
                button.form.addEventListener('submit', function (event) {
                    if (!window.confirm('Restore titles that were incorrectly flagged? Review the queue first.')) event.preventDefault();
                });
            }
            if (text === 'Remove assignment' && !button.dataset.mtConfirm) {
                button.dataset.mtConfirm = '1';
                button.addEventListener('click', function (event) {
                    if (!window.confirm('Remove this assignment?')) event.preventDefault();
                });
            }
        });
        var fieldLabels = { name: 'Platform name', url: 'Destination URL', description: 'Short public description', icon_url: 'Approved icon URL', status: 'Verification status', method: 'Verification evidence', last_checked: 'Last checked date', enabled: 'Show publicly', order: 'Display order', category: 'Destination category' };
        document.querySelectorAll('#wpbody-content input[name^="platforms["], #wpbody-content select[name^="platforms["]').forEach(function (field) {
            var match = field.name.match(/\[([a-z_]+)\](?:\[\])?$/);
            if (!match || !fieldLabels[match[1]] || field.getAttribute('aria-label')) return;
            field.setAttribute('aria-label', fieldLabels[match[1]]);
        });
        document.querySelectorAll('table tbody tr').forEach(function (row) {
            var first = row.querySelector('td');
            var title = first ? first.textContent.trim().replace(/\s+/g, ' ').slice(0, 90) : '';
            row.querySelectorAll('a, button').forEach(function (control) {
                var text = control.textContent.trim();
                if (!title || text.length > 24 || control.getAttribute('aria-label')) return;
                if (/^(Restore|Revert|Remove|Delete|Enable|Disable|Approve)\b/i.test(text)) control.setAttribute('aria-label', text + ' ' + title);
            });
        });
    })();
    </script>
    <?php
});


/* -------------------------------------------------------------------------
 * Reviewed rendered-title collisions.
 *
 * 33 pairs are the same episode published twice; the richer article is kept
 * and the thinner page receives a reversible 301. Four groups are genuinely
 * different (a 3D audio version, a Part 1, two different guests, and a general
 * article versus a guest journey), so they stay published with distinct titles.
 * ---------------------------------------------------------------------- */
function mirrortalk_reviewed_collision_plan() {
    return array(
        'redirects' => array(
            '/becoming-flawesome-with-kristina-mand-lakhiani-the-key-to-living-an-imperfectly-authentic-life/' => '/becoming-flawesome-with-kristina-mand-lakhiani/',
            '/breaking-free-from-self-deception-and-repetitive-patterns-with-bizzie-gold/' => '/breaking-free-from-self-deception-and-repetitive-patterns/',
            '/cathy-nesbitt-on-the-medicine-of-laughter-part-1-2/' => '/cathy-nesbitt-on-the-medicine-of-laughter-part-1/',
            '/creating-the-life-of-your-dreams-with-chris-jankulovski-near-death-lessons/' => '/creating-the-life-of-your-dreams-with-chris-jankulovski/',
            '/even-death-will-die-for-good-living-with-eternal-hope/' => '/even-death-will-die-for-good/',
            '/freedom-requires-structure-build-success-on-your-own-terms-with-moe-choice/' => '/freedom-requires-structure/',
            '/from-pain-to-purpose-red-light-therapy-resilience-recovery-john-graham-harper/' => '/from-pain-to-purpose-red-light-therapy-resilience-recovery-with-john-graham-harper/',
            '/from-working-class-to-wealth-craig-cecilios-journey-to-financial-freedom/' => '/from-working-class-to-wealth/',
            '/healing-the-body-by-awakening-the-kingdom-within-with-dr-moshe-daniel-block/' => '/healing-the-body-by-awakening-the-kingdom-within/',
            '/hello-fear-my-old-friend-embracing-overcoming-fear-with-vulnerability/' => '/hello-fear-my-old-friend/',
            '/how-to-align-your-purpose-with-your-profession-before-burnout-with-florian-kemmerich/' => '/how-to-align-your-purpose-with-your-profession-before-burnout/',
            '/how-to-break-up-with-the-toxic-weight-loss-culture-with-katie-bramlett/' => '/how-to-break-up-with-the-toxic-weight-loss-culture/',
            '/how-to-get-unstuck-and-gain-freedom-with-michael-jaquith/' => '/how-to-get-unstuck-and-gain-freedom/',
            '/how-to-live-courageously-in-a-risky-world-with-clint-hatton-big-bold-brave/' => '/how-to-live-courageously-in-a-risky-world/',
            '/how-to-unlock-your-best-self-andrew-dewars-guide-to-personal-growth-and-resilience/' => '/how-to-unlock-your-best-self/',
            '/intentional-living-and-lifestyle-stewardship-how-to-become-an-authorised-wealth-distributor-with-larry-onan/' => '/intentional-living-lifestyle-stewardship-larry-onan/',
            '/listening-to-your-body-for-self-healing-with-diane-cherico/' => '/listening-to-your-body-for-self-healing/',
            '/living-the-life-your-soul-intended-soul-truths-on-healing-purpose-faith-and-becoming/' => '/living-the-life-your-soul-intended/',
            '/loving-and-living-your-way-through-grief-with-emily-thiroux-threatt/' => '/loving-and-living-your-way-through-grief/',
            '/overcoming-fear-and-negative-thoughts-effectively-with-maria-mantoudakis/' => '/overcoming-fear-and-negative-thoughts-effectively/',
            '/paul-shepherd-on-soul-inspired-transformation-understanding-your-spirituality-genetic-code-to-obtain-purpose-fulfilment-flow-and-success/' => '/paul-shepherd-on-soul-inspired-transformation-understanding-your-spirituality-genetics-code-to-obtain-purpose-fulfilment-flow-and-success/',
            '/reinvent-yourself-neuroscience-spirituality-the-power-of-possibility-with-dr-srini-pillay/' => '/reinvent-yourself-neuroscience-spirituality-the-power-of-possibility/',
            '/revolutionizing-education-with-edtech-a-conversation-with-chris-hull/' => '/revolutionizing-education-with-edtech-with-chris-hull/',
            '/revolutionizing-mens-health-exploring-the-power-of-telehealth-with-joshua-whalen/' => '/revolutionizing-mens-health-with-joshua-whalen/',
            '/tapping-into-emotional-intelligence-and-a-powerful-culture-with-dr-shahrzad-nooravi/' => '/tapping-into-emotional-intelligence-and-a-powerful-culture/',
            '/the-key-to-trauma-healing-uncovering-the-root-cause-with-andrew-hahn/' => '/the-key-to-trauma-healing/',
            '/the-simple-path-to-becoming-your-best-self-with-constantin-morun/' => '/the-simple-path-to-becoming-your-best-self/',
            '/triumphing-beyond-incarceration-with-jonathan-greene-from-bars-to-breakthroughs/' => '/triumphing-beyond-incarceration/',
            '/unlocking-lasting-happiness-7-paths-to-joy-emotional-intelligence-and-thriving-through-crisis-with-dr-elia-gourgouris/' => '/unlocking-lasting-happiness/',
            '/unveiling-your-radiance-with-joy-johnson-empowering-faith-career-and-purpose-with-unshakeable-confidence/' => '/unveiling-your-radiance-with-joy-johnson/',
            '/what-happened-to-us-understanding-lifes-phases-decisions-destiny/' => '/what-happened-to-us-understanding-the-times-seasons-and-our-decisions/',
            '/why-manifestation-isnt-working-resistance-self-love-divine-timing-kelsey-aida/' => '/why-manifestation-isnt-working-resistance-self-love-divine-timing-with-kelsey-aida/',
            '/why-so-many-kids-feel-lost-and-how-to-raise-confident-purpose-driven-children-with-margot-machol-bisnow/' => '/why-so-many-kids-feel-lost-and-how-to-raise-confident-purpose-driven-children/',
        ),
        'titles' => array(
            25111 => 'Sometimes Life Shakes You Up (3D Sound) | Mirror Talk',
            25029 => 'Eric Winters: Courage & Self-Leadership, Pt 1 | Mirror Talk',
            25138 => 'Dr. Kelechukwu Onwukamike: Mentorship | Mirror Talk',
            24898 => 'Dr. Kelechukwu Onwukamike: Till We All Win | Mirror Talk',
            24730 => 'Overcoming Porn Addiction: J.K. Emezi | Mirror Talk',
        ),
        'kept' => array(
            __('Sometimes Life Shakes You Up - the original and the 3D Sound version', 'astra-child'),
            __('Eric Winters - the full conversation and Part 1', 'astra-child'),
            __('Dr. Kelechukwu Onwukamike - two different conversations', 'astra-child'),
            __('Overcoming Porn Addiction - the general article and J.K. Emezi\'s personal journey', 'astra-child'),
        ),
    );
}

function mirrortalk_collision_post_label($path) {
    $post_id = url_to_postid(home_url($path));
    return $post_id ? get_the_title($post_id) : $path;
}

function mirrortalk_apply_reviewed_collision_redirects() {
    $plan = mirrortalk_reviewed_collision_plan();
    $rules = (array) get_option('mirrortalk_redirects', array());
    $applied = 0;
    foreach ($plan['redirects'] as $source => $target) {
        $target_url = home_url($target);
        if (!$target_url) continue;
        $rules[$source] = array(
            'target' => $target_url,
            'code' => 301,
            'hits' => (int) ($rules[$source]['hits'] ?? 0),
            'created' => time(),
            'automatic' => true,
            'reason' => 'reviewed_rendered_title_collision',
        );
        $applied++;
        do_action('litespeed_purge_url', home_url($source));
    }
    update_option('mirrortalk_redirects', $rules, false);
    if (function_exists('mirrortalk_redirect_map_build')) mirrortalk_redirect_map_build($rules);
    if (function_exists('mirrortalk_flush_discovery_documents')) mirrortalk_flush_discovery_documents();
    update_option('mirrortalk_reviewed_collisions_applied', time(), false);
    return $applied;
}

function mirrortalk_apply_reviewed_collision_titles() {
    $plan = mirrortalk_reviewed_collision_plan();
    $applied = 0;
    foreach ($plan['titles'] as $post_id => $title) {
        if (!get_post($post_id)) continue;
        if (function_exists('mirrortalk_composer_v2_snapshot')) mirrortalk_composer_v2_snapshot($post_id);
        update_post_meta($post_id, '_mirrortalk_meta_title', $title);
        update_post_meta($post_id, '_mirrortalk_meta_title_manual', 1);
        $decisions = (array) get_post_meta($post_id, '_mt_composer_decisions', true);
        if (isset($decisions['search_title'])) {
            $decisions['search_title']['status'] = 'editorial';
            $decisions['search_title']['enabled'] = true;
            update_post_meta($post_id, '_mt_composer_decisions', $decisions);
        }
        if (function_exists('mirrortalk_composer_v2_log')) mirrortalk_composer_v2_log($post_id, 'reviewed_title_collision', array('title' => $title));
        if (function_exists('mirrortalk_indexnow_queue_url')) mirrortalk_indexnow_queue_url(get_permalink($post_id));
        $applied++;
    }
    update_option('mirrortalk_reviewed_titles_applied', time(), false);
    return $applied;
}

function mirrortalk_collision_review_page() {
    if (!current_user_can('manage_mirrortalk_seo')) return;
    $plan = mirrortalk_reviewed_collision_plan();
    $redirects_done = (int) get_option('mirrortalk_reviewed_collisions_applied', 0);
    $titles_done = (int) get_option('mirrortalk_reviewed_titles_applied', 0);
    echo '<div class="wrap"><h1>' . esc_html__('Title collision review', 'astra-child') . '</h1>';
    echo '<p>' . esc_html__('The 37 rendered-title collisions have been reviewed. 33 pairs are the same episode published twice: the richer article is kept and the thinner page receives a reversible 301. Four groups are genuinely different and stay published with distinct titles.', 'astra-child') . '</p>';
    if (isset($_GET['mt_collisions'])) {
        $count = absint($_GET['count'] ?? 0);
        echo '<div class="notice notice-success"><p>' . esc_html(sprintf(__('%d reviewed redirects applied. No posts were deleted. Purge the CDN cache, then verify the old URLs.', 'astra-child'), $count)) . '</p></div>';
    }
    if (isset($_GET['mt_titles'])) {
        $count = absint($_GET['count'] ?? 0);
        echo '<div class="notice notice-success"><p>' . esc_html(sprintf(__('%d reviewed titles applied. The composer will not overwrite these manual titles.', 'astra-child'), $count)) . '</p></div>';
    }
    echo '<p><strong>' . esc_html__('Redirect status:', 'astra-child') . '</strong> ' . ($redirects_done ? esc_html(wp_date('j M Y H:i', $redirects_done)) : esc_html__('not applied yet', 'astra-child')) . ' · <strong>' . esc_html__('Title status:', 'astra-child') . '</strong> ' . ($titles_done ? esc_html(wp_date('j M Y H:i', $titles_done)) : esc_html__('not applied yet', 'astra-child')) . '</p>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block;margin-right:10px" onsubmit="return confirm(\'Apply the 33 reviewed 301 redirects? No posts will be deleted, and the rules can be removed in the redirect manager.\')"><input type="hidden" name="action" value="mirrortalk_apply_reviewed_collisions">';
    wp_nonce_field('mirrortalk_apply_reviewed_collisions');
    echo '<button class="button button-primary" type="submit">' . esc_html(sprintf(__('Apply %d reviewed redirects', 'astra-child'), count($plan['redirects']))) . '</button></form>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block" onsubmit="return confirm(\'Apply the 5 distinct titles? The Composer snapshots the previous values first.\')"><input type="hidden" name="action" value="mirrortalk_apply_reviewed_titles">';
    wp_nonce_field('mirrortalk_apply_reviewed_titles');
    echo '<button class="button" type="submit">' . esc_html(sprintf(__('Apply %d distinct titles', 'astra-child'), count($plan['titles']))) . '</button></form>';
    echo '<p class="description">' . esc_html__('Rules can be removed in the SEO redirect manager. Posts are never deleted, and title changes are snapshotted by the Composer.', 'astra-child') . ' <a href="' . esc_url(admin_url('admin.php?page=mirror-talk-seo')) . '">' . esc_html__('Open redirect manager', 'astra-child') . '</a></p>';

    echo '<h2>' . esc_html__('Same episode: 301 to the richer article', 'astra-child') . '</h2><div class="mti-table-wrap"><table class="widefat striped"><thead><tr><th>' . esc_html__('Duplicate page', 'astra-child') . '</th><th>' . esc_html__('Canonical article', 'astra-child') . '</th></tr></thead><tbody>';
    foreach ($plan['redirects'] as $source => $target) {
        echo '<tr><td><strong>' . esc_html(mirrortalk_collision_post_label($source)) . '</strong><br><code>' . esc_html($source) . '</code></td><td><strong>' . esc_html(mirrortalk_collision_post_label($target)) . '</strong><br><code>' . esc_html($target) . '</code></td></tr>';
    }
    echo '</tbody></table></div>';

    echo '<h2>' . esc_html__('Genuinely different: keep both and distinguish the titles', 'astra-child') . '</h2><ul>';
    foreach ($plan['kept'] as $item) echo '<li>' . esc_html($item) . '</li>';
    echo '</ul><div class="mti-table-wrap"><table class="widefat striped"><thead><tr><th>' . esc_html__('Document', 'astra-child') . '</th><th>' . esc_html__('New public title', 'astra-child') . '</th></tr></thead><tbody>';
    foreach ($plan['titles'] as $post_id => $title) {
        echo '<tr><td><strong>' . esc_html(get_the_title($post_id)) . '</strong><br><code>#' . esc_html((string) $post_id) . '</code></td><td>' . esc_html($title) . '</td></tr>';
    }
    echo '</tbody></table></div></div>';
}

add_action('admin_menu', function () {
    add_submenu_page('mirror-talk-intelligence', __('Title collision review', 'astra-child'), __('Title collision review', 'astra-child'), 'manage_mirrortalk_seo', 'mirror-talk-collisions', 'mirrortalk_collision_review_page');
}, 26);

add_action('admin_post_mirrortalk_apply_reviewed_collisions', function () {
    if (!current_user_can('manage_mirrortalk_seo')) wp_die(esc_html__('You cannot apply these redirects.', 'astra-child'));
    check_admin_referer('mirrortalk_apply_reviewed_collisions');
    $count = mirrortalk_apply_reviewed_collision_redirects();
    wp_safe_redirect(add_query_arg(array('page' => 'mirror-talk-collisions', 'mt_collisions' => 'redirects', 'count' => $count), admin_url('admin.php')));
    exit;
});

add_action('admin_post_mirrortalk_apply_reviewed_titles', function () {
    if (!current_user_can('manage_mirrortalk_seo')) wp_die(esc_html__('You cannot apply these titles.', 'astra-child'));
    check_admin_referer('mirrortalk_apply_reviewed_titles');
    $count = mirrortalk_apply_reviewed_collision_titles();
    wp_safe_redirect(add_query_arg(array('page' => 'mirror-talk-collisions', 'mt_titles' => 'titles', 'count' => $count), admin_url('admin.php')));
    exit;
});
