<?php
/**
 * Mirror Talk community-support experience.
 *
 * Payments remain on verified hosted destinations. WordPress never receives
 * card details and this module deliberately has no Stripe webhook handler.
 */
if (!defined('ABSPATH')) { exit; }

function mirrortalk_support_settings() {
    $saved = get_option('mirrortalk_community_support', array());
    $saved = is_array($saved) ? $saved : array();
    return wp_parse_args($saved, array(
        'feed_children_url' => 'https://buy.stripe.com/00w00kfmuf9G6Dqgdpf3a01',
        'mirror_talk_url'   => 'https://www.patreon.com/MirrorTalk',
    ));
}

function mirrortalk_support_safe_destination($url) {
    $url = esc_url_raw(trim((string) $url), array('https'));
    if (!$url || strtolower((string) wp_parse_url($url, PHP_URL_SCHEME)) !== 'https') return '';
    return $url;
}

function mirrortalk_support_admin_menu() {
    add_submenu_page(
        'mirror-talk-intelligence',
        __('Community support', 'astra-child'),
        __('Community support', 'astra-child'),
        'manage_options',
        'mirror-talk-community-support',
        'mirrortalk_support_admin_page'
    );
}
add_action('admin_menu', 'mirrortalk_support_admin_menu', 40);

function mirrortalk_support_save_settings() {
    if (!current_user_can('manage_options')) wp_die(esc_html__('You cannot manage support destinations.', 'astra-child'));
    check_admin_referer('mirrortalk_support_save');
    update_option('mirrortalk_community_support', array(
        'feed_children_url' => mirrortalk_support_safe_destination(wp_unslash($_POST['feed_children_url'] ?? '')),
        'mirror_talk_url'   => mirrortalk_support_safe_destination(wp_unslash($_POST['mirror_talk_url'] ?? '')),
    ), false);
    wp_safe_redirect(add_query_arg(array('page' => 'mirror-talk-community-support', 'updated' => '1'), admin_url('admin.php')));
    exit;
}
add_action('admin_post_mirrortalk_support_save', 'mirrortalk_support_save_settings');

function mirrortalk_support_admin_page() {
    if (!current_user_can('manage_options')) return;
    $settings = mirrortalk_support_settings();
    ?>
    <div class="wrap">
      <h1><?php esc_html_e('Mirror Talk community support', 'astra-child'); ?></h1>
      <p><?php esc_html_e('Keep outreach contributions and general podcast support distinct. Use verified HTTPS hosted-checkout destinations; card data must never pass through WordPress.', 'astra-child'); ?></p>
      <?php if (!empty($_GET['updated'])) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e('Support destinations saved.', 'astra-child'); ?></p></div><?php endif; ?>
      <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="mirrortalk_support_save">
        <?php wp_nonce_field('mirrortalk_support_save'); ?>
        <table class="form-table" role="presentation">
          <tr><th scope="row"><label for="mt-feed-support-url"><?php esc_html_e('Feed the Children contribution URL', 'astra-child'); ?></label></th><td><input class="regular-text code" id="mt-feed-support-url" name="feed_children_url" type="url" inputmode="url" value="<?php echo esc_attr($settings['feed_children_url']); ?>" placeholder="https://buy.stripe.com/…"><p class="description"><?php esc_html_e('A dedicated hosted link for the voluntary outreach initiative. Leave empty until the destination has been verified.', 'astra-child'); ?></p></td></tr>
          <tr><th scope="row"><label for="mt-general-support-url"><?php esc_html_e('Support Mirror Talk URL', 'astra-child'); ?></label></th><td><input class="regular-text code" id="mt-general-support-url" name="mirror_talk_url" type="url" inputmode="url" value="<?php echo esc_attr($settings['mirror_talk_url']); ?>"><p class="description"><?php esc_html_e('General support for podcast production and community resources. This remains separate from outreach contributions.', 'astra-child'); ?></p></td></tr>
        </table>
        <?php submit_button(__('Save verified destinations', 'astra-child')); ?>
      </form>
    </div>
    <?php
}

function mirrortalk_support_trackable_url($url, $initiative) {
    if (!$url) return '';
    return add_query_arg(array(
        'utm_source'   => 'mirrortalkpodcast.com',
        'utm_medium'   => 'owned_support',
        'utm_campaign' => $initiative,
    ), $url);
}

function mirrortalk_community_support_cards($context = 'feed-children') {
    $settings = mirrortalk_support_settings();
    $feed_url = mirrortalk_support_trackable_url($settings['feed_children_url'], 'feed_the_children');
    $general_url = mirrortalk_support_trackable_url($settings['mirror_talk_url'], 'support_mirror_talk');
    $feed_fallback = home_url('/contact/?topic=partnership');
    ob_start();
    ?>
    <aside class="mt-community-support" data-mt-support-context="<?php echo esc_attr($context); ?>" aria-labelledby="mt-community-support-title">
      <div class="mt-community-support__intro">
        <p class="mt-community-support__eyebrow"><?php esc_html_e('Giving back through Mirror Talk', 'astra-child'); ?></p>
        <h2 id="mt-community-support-title"><?php esc_html_e('Help thoughtful conversations become practical care.', 'astra-child'); ?></h2>
        <p><?php esc_html_e('Choose where your support goes. Outreach contributions and support for the podcast are kept as two clearly distinct purposes.', 'astra-child'); ?></p>
      </div>
      <div class="mt-community-support__grid">
        <article class="mt-community-support__card mt-community-support__card--outreach">
          <span class="mt-community-support__number" aria-hidden="true">01</span>
          <h3><?php esc_html_e('Feed the Children outreach', 'astra-child'); ?></h3>
          <p><?php esc_html_e('Help provide food, essential supplies and moments of dignity through Mirror Talk’s voluntary community outreach in Nigeria.', 'astra-child'); ?></p>
          <a class="mt-community-support__button" href="<?php echo esc_url($feed_url ?: $feed_fallback); ?>"<?php echo $feed_url ? ' target="_blank" rel="noopener noreferrer" data-mt-support-action="feed_the_children"' : ''; ?>><?php echo esc_html($feed_url ? __('Contribute securely', 'astra-child') : __('Ask how to contribute', 'astra-child')); ?><span aria-hidden="true">↗</span></a>
        </article>
        <article class="mt-community-support__card">
          <span class="mt-community-support__number" aria-hidden="true">02</span>
          <h3><?php esc_html_e('Support Mirror Talk', 'astra-child'); ?></h3>
          <p><?php esc_html_e('Support the production of original conversations, editorial resources and reflective tools for the wider community.', 'astra-child'); ?></p>
          <?php if ($general_url) : ?><a class="mt-community-support__button mt-community-support__button--quiet" href="<?php echo esc_url($general_url); ?>" target="_blank" rel="noopener noreferrer" data-mt-support-action="mirror_talk"><?php esc_html_e('Support our work', 'astra-child'); ?><span aria-hidden="true">↗</span></a><?php endif; ?>
        </article>
      </div>
      <p class="mt-community-support__note"><?php esc_html_e('Feed the Children is a voluntary Mirror Talk outreach initiative, not a registered charity. Contributions are voluntary and are not presented as tax-deductible donations. Secure payments are completed on the named external provider; Mirror Talk does not receive card details.', 'astra-child'); ?></p>
    </aside>
    <?php
    return (string) ob_get_clean();
}

function mirrortalk_support_shortcode($atts) {
    $atts = shortcode_atts(array('context' => 'embedded'), $atts, 'mirror_talk_support');
    return mirrortalk_community_support_cards(sanitize_key($atts['context']));
}
add_shortcode('mirror_talk_support', 'mirrortalk_support_shortcode');

function mirrortalk_support_assets() {
    if (!is_singular(array('post', 'page'))) return;
    $post_id = get_queried_object_id();
    $content = $post_id ? (string) get_post_field('post_content', $post_id) : '';
    $is_outreach = $post_id && get_post_field('post_name', $post_id) === 'feed-the-children';
    if (!$is_outreach && !has_shortcode($content, 'mirror_talk_support')) return;
    wp_enqueue_script(
        'mirror-talk-community-support',
        get_stylesheet_directory_uri() . '/community-support.js',
        array(),
        mirrortalk_asset_version('community-support.js'),
        true
    );
    wp_script_add_data('mirror-talk-community-support', 'strategy', 'defer');
}
add_action('wp_enqueue_scripts', 'mirrortalk_support_assets', 30);

function mirrortalk_enhance_feed_children_page($content) {
    if (is_admin() || !is_singular('page') || !in_the_loop() || !is_main_query()) return $content;
    $post_id = get_queried_object_id();
    if (!$post_id || get_post_field('post_name', $post_id) !== 'feed-the-children') return $content;
    if (strpos((string) $content, 'data-mt-support-context=') !== false) return $content;
    // Retain the historical account while removing wording that could imply
    // registered-charity status. This is presentation-only and reversible.
    $content = str_ireplace(
        array('our charity FEED THE CHILDREN', 'charity is not a one-time act'),
        array('our voluntary FEED THE CHILDREN outreach', 'giving back is not a one-time act'),
        (string) $content
    );
    // Legacy pages sometimes wrap FEED THE CHILDREN in an anchor, so the
    // words are not contiguous in post_content. Limit the broader correction
    // to wording immediately followed by that link/name.
    $content = preg_replace(
        '/our charity(?=\s*(?:<[^>]+>\s*){0,4}FEED THE CHILDREN)/i',
        'our voluntary outreach',
        $content
    );
    // The outreach page already has the persistent site player. Do not place
    // an unrelated latest episode or stale playlist inside its mission story.
    $content = preg_replace('/<aside\b[^>]*class="[^"]*mt-story-podcast[^"]*"[^>]*>.*?<\/aside>/is', '', $content, 1);
    $content = preg_replace('/<li>\s*<a\b[^>]*href="#jetpack-podcast-player[^>]*>.*?<\/a>\s*<\/li>/is', '', $content);
    // A legacy quote block wrapped both the owned video and the bank details,
    // causing a dark inherited text colour and invalid visual grouping. Move
    // the video outside and turn the factual payment details into a clear card.
    $content = preg_replace_callback('/<blockquote\b[^>]*>(?P<body>.*?id="revolut-bank-uab".*?)<\/blockquote>/is', function ($match) {
        $body = (string) $match['body'];
        $video = '';
        if (preg_match('/^\s*(<aside\b[^>]*class="[^"]*mt-story-video[^"]*"[^>]*>.*?<\/aside>)/is', $body, $video_match)) {
            $video = $video_match[1];
            $body = substr($body, strlen($video_match[0]));
        }
        return $video . '<section class="mt-outreach-bank" aria-labelledby="revolut-bank-uab">' . $body . '</section>';
    }, $content, 1);
    $notice = '<section class="mt-outreach-identity" aria-label="' . esc_attr__('About this initiative', 'astra-child') . '"><p><strong>' . esc_html__('A Mirror Talk voluntary outreach initiative', 'astra-child') . '</strong> ' . esc_html__('Established in 2022 to turn compassion into practical support for children and community homes in Nigeria.', 'astra-child') . '</p></section>';
    $support = mirrortalk_community_support_cards('feed-children');
    $takeaways = strpos($content, 'mt-composer-takeaways');
    $position = $takeaways !== false ? strpos($content, '</aside>', $takeaways) : false;
    if ($position !== false) {
        $position += strlen('</aside>');
        $content = substr($content, 0, $position) . $support . substr($content, $position);
    } else {
        $content = $support . $content;
    }
    return $notice . $content;
}
add_filter('the_content', 'mirrortalk_enhance_feed_children_page', 35);

function mirrortalk_support_schema($schema) {
    if (!is_page('feed-the-children') || empty($schema['@graph'])) return $schema;
    $schema['@graph'][] = array(
        '@type' => 'Project',
        '@id' => home_url('/feed-the-children/#project'),
        'name' => 'Mirror Talk Feed the Children',
        'description' => 'A voluntary Mirror Talk community outreach initiative established in 2022 to provide food and essential supplies to children and community homes in Nigeria.',
        'url' => get_permalink(get_queried_object_id()),
        'foundingDate' => '2022',
        'parentOrganization' => array('@id' => home_url('/#organization')),
    );
    return $schema;
}
add_filter('mirrortalk_schema_graph', 'mirrortalk_support_schema', 35);
