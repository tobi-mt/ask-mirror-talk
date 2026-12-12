<?php
/**
 * Growth Studio — verified guest outreach kits and review-ready content briefs.
 *
 * Everything on this page is derived from published episode metadata and the
 * existing topic map. It never invents a quote, credential or claim, and it
 * never publishes content. Editors copy, review and send.
 */
if (!defined('ABSPATH')) exit;

function mirrortalk_growth_menu() {
    add_submenu_page(
        'mirror-talk-intelligence',
        __('Growth Studio', 'astra-child'),
        __('Growth Studio', 'astra-child'),
        'manage_mirrortalk_seo',
        'mirror-talk-growth',
        'mirrortalk_growth_studio_page'
    );
}
add_action('admin_menu', 'mirrortalk_growth_menu', 25);

function mirrortalk_growth_guest($post_id) {
    $guest = trim((string) get_post_meta($post_id, '_mt_guest_name', true));
    if ($guest !== '') return $guest;
    $title = get_the_title($post_id);
    if (preg_match('/\((?:with|featuring|ft\.?)\s+([^)]+)\)\s*$/iu', $title, $matches)) return trim($matches[1]);
    if (preg_match('/\b(?:with|featuring|ft\.?)\s+([A-Z][^\(\),]{2,60})\s*$/u', $title, $matches)) return trim($matches[1]);
    if (preg_match('/^([A-Z][^:]{2,60}):/u', $title, $matches)) return trim($matches[1]);
    return '';
}

function mirrortalk_growth_first_name($guest) {
    $parts = preg_split('/\s+/u', trim((string) $guest));
    if (!$parts) return '';
    $titles = array('dr.', 'dr', 'mr.', 'mr', 'mrs.', 'mrs', 'ms.', 'ms', 'prof.', 'prof', 'sir', 'rev.', 'rev');
    foreach ($parts as $part) {
        if (in_array(strtolower($part), $titles, true)) continue;
        return $part;
    }
    return $parts[0];
}

function mirrortalk_growth_short_title($title, $limit = 68) {
    $title = wp_strip_all_tags((string) $title);
    return wp_html_excerpt($title, $limit, '…');
}

function mirrortalk_growth_outreach_kit($post_id) {
    $post_id = absint($post_id);
    if (!$post_id || get_post_status($post_id) !== 'publish') return array();
    $title = get_the_title($post_id);
    $guest = mirrortalk_growth_guest($post_id);
    $first = mirrortalk_growth_first_name($guest);
    $topic = function_exists('mirrortalk_resolve_topic_context') ? mirrortalk_resolve_topic_context($post_id) : array('label' => __('Reflection', 'astra-child'));
    $topic_label = (string) ($topic['label'] ?? __('Reflection', 'astra-child'));
    $link = get_permalink($post_id);
    $short = mirrortalk_growth_short_title($title);
    $greeting = $first ? sprintf(__('Hi %s,', 'astra-child'), $first) : __('Hi there,', 'astra-child');
    $guest_phrase = $guest ? $guest : __('your guest', 'astra-child');

    $email = $greeting . "\n\n" .
        sprintf(__('Your conversation with Tobi is now live on Mirror Talk: %s', 'astra-child'), $title) . "\n" .
        $link . "\n\n" .
        __('The episode page includes the full conversation, the ideas we explored, and a place for listeners to reflect on what stayed with them. We have kept your words and meaning intact; if anything needs a correction, reply and we will review it with care.', 'astra-child') . "\n\n" .
        __('If it feels aligned, would you share the episode with your audience this week? A short post, a newsletter mention or a story link all help the conversation reach the people who need it. I can also send a quote card using your own words from the transcript.', 'astra-child') . "\n\n" .
        __('With appreciation,', 'astra-child') . "\nTobi\nMirror Talk";

    $linkedin = sprintf(
        __('A new Mirror Talk conversation with %1$s is live: %2$s. We explored %3$s — the kind of honest ground that can change how someone sees their next step. Listen here: %4$s', 'astra-child'),
        $guest_phrase,
        $title,
        strtolower($topic_label),
        $link
    );

    $social_one = sprintf(
        __('“%1$s” — a new Mirror Talk conversation with %2$s on %3$s. Listen: %4$s', 'astra-child'),
        $short,
        $guest_phrase,
        strtolower($topic_label),
        $link
    );
    $social_two = sprintf(
        __('What stayed with you from this conversation? %1$s and Tobi explore %2$s on Mirror Talk: %3$s', 'astra-child'),
        $guest_phrase,
        strtolower($topic_label),
        $link
    );

    $newsletter = sprintf(
        __('This week on Mirror Talk: %1$s with %2$s. A conversation about %3$s and the small shifts that make a real difference. Listen: %4$s', 'astra-child'),
        $title,
        $guest_phrase,
        strtolower($topic_label),
        $link
    );

    return array(
        'post_id' => $post_id,
        'title' => $title,
        'guest' => $guest,
        'topic' => $topic_label,
        'link' => $link,
        'subject' => sprintf(__('Your Mirror Talk conversation is live — %s', 'astra-child'), $short),
        'email' => $email,
        'linkedin' => $linkedin,
        'social_one' => $social_one,
        'social_two' => $social_two,
        'newsletter' => $newsletter,
        'quote_prompt' => __('Use only a sentence the guest actually said in the transcript. Do not paraphrase or invent. Suggested design: guest name, episode title, the Mirror Talk mark and the quote, with the episode link in the caption.', 'astra-child'),
        'checklist' => array(
            __('Open the episode page and confirm the guest name, title and topic.', 'astra-child'),
            __('Send the email or LinkedIn message from this kit.', 'astra-child'),
            __('Share one social caption from the guest’s own account or yours.', 'astra-child'),
            __('Add the episode to the relevant topic hub and one related episode.', 'astra-child'),
            __('Record the outreach date and response in the growth log.', 'astra-child'),
        ),
    );
}

function mirrortalk_growth_topics() {
    return array(
        array('query' => 'how to find peace when everything feels uncertain', 'title' => 'How to Find Peace When Everything Feels Uncertain', 'hub' => 'resilience', 'intent' => 'Seeking steadiness during a season of change, worry or transition.', 'outline' => array('Why uncertainty feels so destabilising', 'What peace is not', 'Three grounding practices you can use today', 'When to ask for support', 'A gentler next step'), 'questions' => array('How do I stop spiralling about the future?', 'What does healthy surrender look like?', 'How can I feel safe in my body again?')),
        array('query' => 'how to set boundaries without losing yourself', 'title' => 'How to Set Boundaries Without Losing Yourself', 'hub' => 'relationships', 'intent' => 'Wanting honest limits without abandoning love, family or opportunity.', 'outline' => array('Why boundaries feel selfish — and why they are not', 'The difference between a wall and a boundary', 'Scripts for family, work and friendships', 'Repairing the guilt that follows', 'A first boundary to practise this week'), 'questions' => array('What do I say when someone ignores my limit?', 'How do I hold a boundary without an argument?', 'When is distance the healthiest choice?')),
        array('query' => 'how to heal from burnout', 'title' => 'How to Heal From Burnout Without Quitting Everything', 'hub' => 'healing', 'intent' => 'Exhausted, overextended or numb and looking for a sustainable way back.', 'outline' => array('What burnout is trying to tell you', 'The difference between rest and recovery', 'Rebuilding capacity without shame', 'Boundaries, support and realistic pacing', 'A 30-day recovery rhythm'), 'questions' => array('How do I know if I am burnt out or just tired?', 'Should I change jobs or change my pace?', 'How do I recover when I cannot stop working?')),
        array('query' => 'how to stop people pleasing', 'title' => 'How to Stop People-Pleasing Without Becoming Hard', 'hub' => 'relationships', 'intent' => 'Tired of abandoning yourself to keep the peace and wanting a kinder way forward.', 'outline' => array('Where the pattern began', 'The hidden cost of constant agreement', 'How to pause before saying yes', 'Repairing relationships after the shift', 'Practising honest warmth'), 'questions' => array('Why do I feel responsible for everyone’s feelings?', 'How do I say no without explaining myself?', 'What if people leave when I change?')),
        array('query' => 'how to rebuild self worth after failure', 'title' => 'How to Rebuild Self-Worth After Failure', 'hub' => 'purpose', 'intent' => 'Recovering identity and confidence after a setback, rejection or public mistake.', 'outline' => array('Separating the failure from the self', 'The story you are telling about what happened', 'Evidence, repair and recommitment', 'Asking for help without shrinking', 'A next step that restores agency'), 'questions' => array('How do I stop replaying the mistake?', 'What do I say to people who saw me fail?', 'How do I trust my judgment again?')),
        array('query' => 'how to navigate grief without rushing it', 'title' => 'How to Navigate Grief Without Rushing It', 'hub' => 'healing', 'intent' => 'Living with loss and looking for permission, language and practical steadiness.', 'outline' => array('Why grief has no fixed timetable', 'The myth of moving on', 'Carrying love and loss together', 'Support that actually helps', 'Small rituals for hard days'), 'questions' => array('How long should grief last?', 'How do I support someone who is grieving?', 'Is it normal to feel angry and relieved?')),
        array('query' => 'how to build a healthy relationship with money', 'title' => 'How to Build a Healthy Relationship With Money', 'hub' => 'purpose', 'intent' => 'Wanting less anxiety, clearer decisions and a values-aligned financial life.', 'outline' => array('The money story you inherited', 'Security, freedom and enough', 'Practical first steps for cash flow and debt', 'Talking about money with a partner', 'A values-based money plan'), 'questions' => array('Why does money make me anxious?', 'How do I stop comparing my finances?', 'How do we talk about money without fighting?')),
        array('query' => 'how to lead with calm confidence', 'title' => 'How to Lead With Calm Confidence', 'hub' => 'leadership', 'intent' => 'Leading a team or family through pressure without losing yourself.', 'outline' => array('What calm leadership looks like in practice', 'The difference between control and clarity', 'Difficult conversations without dread', 'Protecting your own capacity', 'A leadership rhythm you can sustain'), 'questions' => array('How do I lead when I feel unsure?', 'How do I give feedback without damaging trust?', 'How do I stop carrying everyone else’s stress?')),
        array('query' => 'how to forgive without returning to harm', 'title' => 'How to Forgive Without Returning to Harm', 'hub' => 'faith', 'intent' => 'Wanting freedom from resentment without reopening the door to someone unsafe.', 'outline' => array('What forgiveness is and is not', 'Forgiveness versus reconciliation', 'Releasing the debt without excusing the harm', 'Boundaries that protect the work', 'A prayer or practice for the hard days'), 'questions' => array('Do I have to reconcile to forgive?', 'How do I forgive someone who never apologised?', 'What if I still feel angry?')),
        array('query' => 'how to hear your own inner voice', 'title' => 'How to Hear Your Own Inner Voice Again', 'hub' => 'purpose', 'intent' => 'Feeling disconnected from intuition, desire or direction after noise and other people’s expectations.', 'outline' => array('Why the inner voice gets buried', 'Doubt, fear and intuition are not the same', 'Practices for listening again', 'Testing an inner nudge with one small action', 'Building a rhythm of reflection'), 'questions' => array('How do I tell intuition from anxiety?', 'What if I do not know what I want?', 'How do I trust myself after a bad decision?')),
        array('query' => 'how to stay consistent when motivation fades', 'title' => 'How to Stay Consistent When Motivation Fades', 'hub' => 'resilience', 'intent' => 'Starting again after broken streaks and wanting a system that survives real life.', 'outline' => array('Why motivation is a poor manager', 'Designing the smallest viable habit', 'Recovering after a missed day', 'Environment, accountability and identity', 'A 14-day consistency experiment'), 'questions' => array('How do I restart after quitting?', 'Why do I sabotage myself when I am close?', 'How do I build discipline without shame?')),
        array('query' => 'how to turn pain into purpose', 'title' => 'How to Turn Pain Into Purpose', 'hub' => 'purpose', 'intent' => 'Wanting meaning and direction after a wound, loss or difficult chapter.', 'outline' => array('Meaning is not the same as glamorising pain', 'What the wound taught you', 'The people you are uniquely placed to help', 'Building a next step without overclaiming', 'A purpose statement you can test'), 'questions' => array('Does everything happen for a reason?', 'How do I help others without reliving my pain?', 'What if my purpose changes?')),
    );
}

function mirrortalk_growth_brief_episodes($query, $hub) {
    $episodes = get_posts(array(
        'post_type' => 'post',
        'post_status' => 'publish',
        'numberposts' => 3,
        's' => $query,
        'orderby' => 'relevance',
    ));
    if (count($episodes) < 3 && function_exists('mirrortalk_topic_map')) {
        $map = mirrortalk_topic_map();
        $label = $map[$hub]['label'] ?? $hub;
        $episodes = array_merge($episodes, get_posts(array(
            'post_type' => 'post',
            'post_status' => 'publish',
            'numberposts' => 3 - count($episodes),
            's' => $label,
            'orderby' => 'date',
            'order' => 'DESC',
        )));
    }
    $seen = array();
    $out = array();
    foreach ($episodes as $episode) {
        if (isset($seen[$episode->ID])) continue;
        $seen[$episode->ID] = true;
        $out[] = $episode;
        if (count($out) >= 3) break;
    }
    return $out;
}

function mirrortalk_growth_briefs() {
    $briefs = array();
    foreach (mirrortalk_growth_topics() as $topic) {
        $episodes = mirrortalk_growth_brief_episodes($topic['query'], $topic['hub']);
        $links = array();
        foreach ($episodes as $episode) {
            $links[] = array('title' => get_the_title($episode), 'url' => get_permalink($episode));
        }
        $topic['episodes'] = $links;
        $topic['hub_url'] = home_url('/explore/' . sanitize_title($topic['hub']) . '/');
        $topic['ask_url'] = home_url('/ask-mirror-talk/');
        $topic['schema'] = 'Article + FAQPage + BreadcrumbList';
        $topic['cta'] = __('Listen to one source episode, then bring your own question to Ask Mirror Talk.', 'astra-child');
        $briefs[] = $topic;
    }
    return $briefs;
}

function mirrortalk_growth_copy_block($label, $value, $id) {
    echo '<div class="mt-growth-copy"><div class="mt-growth-copy__head"><strong>' . esc_html($label) . '</strong><button type="button" class="button button-small" data-mt-copy="' . esc_attr($id) . '" aria-label="' . esc_attr(sprintf(__('Copy %s', 'astra-child'), $label)) . '">' . esc_html__('Copy', 'astra-child') . '</button></div>';
    echo '<textarea readonly id="' . esc_attr($id) . '" rows="' . (strpos($value, "\n") !== false ? '7' : '3') . '">' . esc_textarea($value) . '</textarea></div>';
}

function mirrortalk_growth_episode_key($episode) {
    $title = strtolower(remove_accents(wp_strip_all_tags(get_the_title($episode))));
    $title = preg_replace('/[^a-z0-9 ]+/', ' ', $title);
    return trim(preg_replace('/\s+/', ' ', (string) $title));
}

function mirrortalk_growth_episode_similar($left, $right) {
    $a = mirrortalk_growth_episode_key($left);
    $b = mirrortalk_growth_episode_key($right);
    if ($a === '' || $b === '') return false;
    if ($a === $b) return true;
    if (strpos($a, $b) === 0 || strpos($b, $a) === 0) return true;
    if (function_exists('mirrortalk_serp_title_output') && function_exists('mirrortalk_serp_title_key')) {
        $title_a = (string) get_post_meta($left->ID, '_mirrortalk_meta_title', true);
        $title_b = (string) get_post_meta($right->ID, '_mirrortalk_meta_title', true);
        if ($title_a === '') $title_a = get_the_title($left);
        if ($title_b === '') $title_b = get_the_title($right);
        $rendered_a = mirrortalk_serp_title_key(mirrortalk_serp_title_output($title_a, $left->ID));
        $rendered_b = mirrortalk_serp_title_key(mirrortalk_serp_title_output($title_b, $right->ID));
        if ($rendered_a !== '' && $rendered_a === $rendered_b) {
            $time_a = (int) get_post_time('U', true, $left);
            $time_b = (int) get_post_time('U', true, $right);
            if (!$time_a || !$time_b || abs($time_a - $time_b) <= 14 * DAY_IN_SECONDS) return true;
        }
    }
    $wa = array_unique(preg_split('/\s+/', $a, -1, PREG_SPLIT_NO_EMPTY));
    $wb = array_unique(preg_split('/\s+/', $b, -1, PREG_SPLIT_NO_EMPTY));
    $union = count(array_unique(array_merge($wa, $wb)));
    if (!$union) return false;
    return (count(array_intersect($wa, $wb)) / $union) >= 0.9;
}

function mirrortalk_growth_pick_episodes($search = '') {
    $args = array('post_type' => 'post', 'post_status' => 'publish', 'numberposts' => $search !== '' ? 300 : 200, 'orderby' => 'date', 'order' => 'DESC');
    if ($search !== '') $args['s'] = $search;
    $episodes = get_posts($args);
    if ($search !== '') {
        $needle = strtolower(remove_accents($search));
        $episodes = array_values(array_filter($episodes, function ($episode) use ($needle) {
            return strpos(strtolower(remove_accents(wp_strip_all_tags(get_the_title($episode)))), $needle) !== false;
        }));
    }
    $unique = array();
    foreach ($episodes as $episode) {
        if (function_exists('mirrortalk_serp_is_redirect_source') && mirrortalk_serp_is_redirect_source($episode->ID)) continue;
        $replaced = false;
        foreach ($unique as $index => $existing) {
            if (!mirrortalk_growth_episode_similar($episode, $existing)) continue;
            if (str_word_count(wp_strip_all_tags($episode->post_content)) > str_word_count(wp_strip_all_tags($existing->post_content))) $unique[$index] = $episode;
            $replaced = true;
            break;
        }
        if (!$replaced) $unique[] = $episode;
    }
    return array_values($unique);
}

function mirrortalk_growth_studio_page() {
    if (!current_user_can('manage_mirrortalk_seo')) return;
    $kit_id = absint($_GET['kit'] ?? 0);
    $kit = $kit_id ? mirrortalk_growth_outreach_kit($kit_id) : array();
    $episode_search = sanitize_text_field(wp_unslash($_GET['episode_search'] ?? ''));
    $episodes = mirrortalk_growth_pick_episodes($episode_search);
    if ($kit_id && !in_array($kit_id, wp_list_pluck($episodes, 'ID'), true)) {
        $selected = get_post($kit_id);
        if ($selected && $selected->post_status === 'publish' && $selected->post_type === 'post') array_unshift($episodes, $selected);
    }
    $briefs = mirrortalk_growth_briefs();
    ?>
    <div class="wrap mti-wrap">
      <div class="mti-head"><div><p class="mti-kicker">MIRROR TALK</p><h1><?php esc_html_e('Growth Studio', 'astra-child'); ?></h1><p><?php esc_html_e('Verified guest outreach kits and review-ready content briefs. Nothing here is published automatically and no quotation or credential is invented.', 'astra-child'); ?></p></div><a class="button" href="<?php echo esc_url(admin_url('admin-post.php?action=mirrortalk_growth_export&_wpnonce=' . wp_create_nonce('mirrortalk_growth_export'))); ?>"><?php esc_html_e('Download all briefs', 'astra-child'); ?></a></div>
      <nav class="mti-tabs" aria-label="Growth sections"><a href="#outreach">Outreach kits</a><a href="#briefs"><?php echo esc_html(sprintf(__('%d content briefs', 'astra-child'), count($briefs))); ?></a></nav>

      <section id="outreach" class="mti-panel"><header><div><p class="mti-kicker">GUEST OUTREACH</p><h2><?php esc_html_e('A ready-to-send kit for a published conversation', 'astra-child'); ?></h2><p><?php esc_html_e('Choose an episode. The kit uses the published title, verified guest name (when entered), topic and canonical link. Review every line before sending.', 'astra-child'); ?></p></div>
        <form method="get" class="mt-growth-picker"><input type="hidden" name="page" value="mirror-talk-growth">
          <p><label for="mt-growth-episode-search"><strong><?php esc_html_e('Find an episode', 'astra-child'); ?></strong></label><br>
            <input type="search" id="mt-growth-episode-search" name="episode_search" value="<?php echo esc_attr($episode_search); ?>" placeholder="<?php esc_attr_e('Guest name or episode title…', 'astra-child'); ?>">
            <button class="button" type="submit"><?php esc_html_e('Search', 'astra-child'); ?></button>
            <?php if ($episode_search !== '') : ?><a href="<?php echo esc_url(add_query_arg(array('page' => 'mirror-talk-growth'), admin_url('admin.php'))); ?>"><?php esc_html_e('Clear search', 'astra-child'); ?></a><?php endif; ?>
          </p>
          <p><label for="mt-growth-episode-select"><?php esc_html_e('Episode', 'astra-child'); ?></label><br>
            <select id="mt-growth-episode-select" name="kit" onchange="this.form.submit()"><option value=""><?php esc_html_e('Choose an episode…', 'astra-child'); ?></option><?php foreach ($episodes as $episode) : ?><option value="<?php echo esc_attr((string) $episode->ID); ?>" <?php selected($kit_id, $episode->ID); ?>><?php echo esc_html(wp_html_excerpt(get_the_title($episode), 90, '…')); ?></option><?php endforeach; ?></select>
            <span class="description"><?php echo esc_html(sprintf(_n('%d matching episode', '%d matching episodes', count($episodes), 'astra-child'), count($episodes))); ?></span>
          </p>
          <noscript><button class="button" type="submit"><?php esc_html_e('Open kit', 'astra-child'); ?></button></noscript>
        </form></header>
        <?php if ($kit) : ?>
          <p class="description"><?php echo esc_html(sprintf(__('Kit for %1$s · %2$s', 'astra-child'), $kit['title'], $kit['topic'])); ?></p>
          <div class="mt-growth-grid">
            <?php mirrortalk_growth_copy_block(__('Email subject', 'astra-child'), $kit['subject'], 'mt-kit-subject'); ?>
            <?php mirrortalk_growth_copy_block(__('Email', 'astra-child'), $kit['email'], 'mt-kit-email'); ?>
            <?php mirrortalk_growth_copy_block(__('LinkedIn message', 'astra-child'), $kit['linkedin'], 'mt-kit-linkedin'); ?>
            <?php mirrortalk_growth_copy_block(__('Social caption A', 'astra-child'), $kit['social_one'], 'mt-kit-social1'); ?>
            <?php mirrortalk_growth_copy_block(__('Social caption B', 'astra-child'), $kit['social_two'], 'mt-kit-social2'); ?>
            <?php mirrortalk_growth_copy_block(__('Newsletter blurb', 'astra-child'), $kit['newsletter'], 'mt-kit-newsletter'); ?>
            <?php mirrortalk_growth_copy_block(__('Quote-card instruction', 'astra-child'), $kit['quote_prompt'], 'mt-kit-quote'); ?>
          </div>
          <h3><?php esc_html_e('Before you send', 'astra-child'); ?></h3><ol><?php foreach ($kit['checklist'] as $item) echo '<li>' . esc_html($item) . '</li>'; ?></ol>
        <?php else : ?><p class="mti-empty"><?php esc_html_e('Choose an episode above to build its outreach kit.', 'astra-child'); ?></p><?php endif; ?>
      </section>

      <section id="briefs" class="mti-panel"><header><div><p class="mti-kicker">CONTENT BRIEFS</p><h2><?php echo esc_html(sprintf(__('%d cornerstone briefs for non-brand search demand', 'astra-child'), count($briefs))); ?></h2><p><?php esc_html_e('Each brief is a plan, not a published claim. Verify the source episodes, add original editorial judgement, then publish with the listed schema and internal links.', 'astra-child'); ?></p></div></header>
        <?php foreach ($briefs as $index => $brief) : ?>
          <details class="mt-growth-brief"<?php echo $index === 0 ? ' open' : ''; ?>>
            <summary><strong><?php echo esc_html($brief['title']); ?></strong> <span><?php echo esc_html($brief['hub']); ?> · <?php echo esc_html($brief['query']); ?></span></summary>
            <div class="mt-growth-brief__body">
              <p><strong><?php esc_html_e('Search intent:', 'astra-child'); ?></strong> <?php echo esc_html($brief['intent']); ?></p>
              <p><strong><?php esc_html_e('Target query:', 'astra-child'); ?></strong> <?php echo esc_html($brief['query']); ?></p>
              <h4><?php esc_html_e('Recommended outline', 'astra-child'); ?></h4>
              <ol><?php foreach ($brief['outline'] as $heading) echo '<li>' . esc_html($heading) . '</li>'; ?></ol>
              <p><strong><?php esc_html_e('Questions to answer:', 'astra-child'); ?></strong> <?php echo esc_html(implode(' · ', $brief['questions'])); ?></p>
              <p><strong><?php esc_html_e('Source episodes:', 'astra-child'); ?></strong>
                <?php if ($brief['episodes']) : foreach ($brief['episodes'] as $episode) echo '<a href="' . esc_url($episode['url']) . '">' . esc_html($episode['title']) . '</a> · '; else : echo esc_html__('Search the archive for a matching conversation before drafting.', 'astra-child'); endif; ?>
              </p>
              <p><strong><?php esc_html_e('Internal links:', 'astra-child'); ?></strong> <a href="<?php echo esc_url($brief['hub_url']); ?>"><?php esc_html_e('Topic hub', 'astra-child'); ?></a> · <a href="<?php echo esc_url($brief['ask_url']); ?>"><?php esc_html_e('Ask Mirror Talk', 'astra-child'); ?></a><?php foreach ($brief['episodes'] as $episode) echo ' · <a href="' . esc_url($episode['url']) . '">' . esc_html(wp_html_excerpt($episode['title'], 60, '…')) . '</a>'; ?></p>
              <p><strong><?php esc_html_e('Schema:', 'astra-child'); ?></strong> <?php echo esc_html($brief['schema']); ?> · <strong><?php esc_html_e('CTA:', 'astra-child'); ?></strong> <?php echo esc_html($brief['cta']); ?></p>
              <p class="description"><?php esc_html_e('Guardrail: publish only after editorial review; do not invent statistics, diagnoses, quotations or guest credentials.', 'astra-child'); ?></p>
            </div>
          </details>
        <?php endforeach; ?>
      </section>
    </div>
    <style>
      .mt-growth-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;margin:18px 0}.mt-growth-picker input[type=search]{min-width:min(420px,100%);margin:4px 0}.mt-growth-picker select{max-width:100%;width:100%}.mt-growth-picker p{margin:0 0 14px}
      .mt-growth-copy{border:1px solid #dcdcde;border-radius:8px;padding:12px;background:#fff}
      .mt-growth-copy__head{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:8px}
      .mt-growth-copy textarea{width:100%;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px;line-height:1.5;border:1px solid #dcdcde;border-radius:6px;padding:8px;background:#f6f7f7}
      .mt-growth-brief{border:1px solid #dcdcde;border-radius:8px;padding:14px 16px;margin:0 0 12px;background:#fff}
      .mt-growth-brief summary{cursor:pointer;display:grid;gap:3px}
      .mt-growth-brief summary span{color:#646970;font-size:12px}
      .mt-growth-brief__body{margin-top:12px}
      .mt-growth-brief__body h4{margin:12px 0 6px}
    </style>
    <script>
    document.addEventListener('click', function (event) {
      var button = event.target.closest('[data-mt-copy]');
      if (!button) return;
      var field = document.getElementById(button.getAttribute('data-mt-copy'));
      if (!field) return;
      var original = button.textContent;
      var settled = false;
      var done = function () { if (settled) return; settled = true; button.textContent = 'Copied'; setTimeout(function () { button.textContent = original; }, 1400); };
      var fallback = function () { try { field.focus(); field.select(); document.execCommand('copy'); } catch (error) {} done(); };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        try {
          navigator.clipboard.writeText(field.value).then(done).catch(fallback);
          setTimeout(function () { if (!settled) fallback(); }, 800);
        } catch (error) {
          fallback();
        }
      } else {
        fallback();
      }
    });
    </script>
    <?php
}

function mirrortalk_growth_export() {
    if (!current_user_can('manage_mirrortalk_seo')) wp_die(esc_html__('You cannot export these briefs.', 'astra-child'));
    check_admin_referer('mirrortalk_growth_export');
    $lines = array('# Mirror Talk — 12 Cornerstone Content Briefs', '', 'Generated ' . gmdate('Y-m-d') . '. Review every source and claim before publishing.', '');
    foreach (mirrortalk_growth_briefs() as $index => $brief) {
        $lines[] = '## ' . ($index + 1) . '. ' . $brief['title'];
        $lines[] = '- **Target query:** ' . $brief['query'];
        $lines[] = '- **Hub:** ' . $brief['hub_url'];
        $lines[] = '- **Intent:** ' . $brief['intent'];
        $lines[] = '- **Outline:**';
        foreach ($brief['outline'] as $heading) $lines[] = '  - ' . $heading;
        $lines[] = '- **Questions to answer:** ' . implode('; ', $brief['questions']);
        $lines[] = '- **Source episodes:**';
        foreach ($brief['episodes'] as $episode) $lines[] = '  - [' . $episode['title'] . '](' . $episode['url'] . ')';
        $lines[] = '- **Internal links:** ' . $brief['hub_url'] . ' · ' . $brief['ask_url'];
        $lines[] = '- **Schema:** ' . $brief['schema'];
        $lines[] = '- **CTA:** ' . $brief['cta'];
        $lines[] = '';
    }
    $body = implode("\n", $lines);
    nocache_headers();
    header('Content-Type: text/markdown; charset=UTF-8');
    header('Content-Disposition: attachment; filename=mirror-talk-content-briefs.md');
    echo $body;
    exit;
}
add_action('admin_post_mirrortalk_growth_export', 'mirrortalk_growth_export');
