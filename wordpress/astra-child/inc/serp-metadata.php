<?php
/**
 * Search-result metadata intelligence.
 *
 * Earlier automation trimmed titles and descriptions to a fixed character
 * budget, which produced broken SERP snippets such as "How to Find Peace by
 * Letting Go of What You | Mirror Talk" and descriptions ending mid-sentence
 * with an ellipsis. This module derives complete, human-readable metadata from
 * the document itself and repairs historic values in bounded, reversible
 * batches. It never invents facts and never changes a URL, canonical or
 * editorial body.
 */
if (!defined('ABSPATH')) exit;

define('MIRRORTALK_SERP_VERSION', '1.0.0');
define('MIRRORTALK_SERP_TITLE_SUFFIX', ' | Mirror Talk');
define('MIRRORTALK_SERP_TITLE_LIMIT', 60);
define('MIRRORTALK_SERP_DESC_MAX', 158);
define('MIRRORTALK_SERP_DESC_MIN', 105);

function mirrortalk_serp_strlen($value) {
    return function_exists('mb_strlen') ? mb_strlen((string) $value, 'UTF-8') : strlen((string) $value);
}

function mirrortalk_serp_substr($value, $start, $length = null) {
    if (function_exists('mb_substr')) return mb_substr((string) $value, $start, $length, 'UTF-8');
    return $length === null ? substr((string) $value, $start) : substr((string) $value, $start, $length);
}

function mirrortalk_serp_strrpos($haystack, $needle) {
    return function_exists('mb_strrpos') ? mb_strrpos((string) $haystack, (string) $needle, 0, 'UTF-8') : strrpos((string) $haystack, (string) $needle);
}

/** Normalise stored copy without changing its meaning. */
function mirrortalk_serp_plain($value) {
    $value = html_entity_decode(wp_strip_all_tags(strip_shortcodes((string) $value)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $value = str_replace(array("\xC2\xA0", '&nbsp;'), ' ', (string) $value);
    // Restore the sentence space that HTML stripping removes at block edges.
    $value = preg_replace('/([.!?])(?=[A-Z0-9"\x{201C}\x{201D}])/u', '$1 ', (string) $value);
    $value = preg_replace('/\s+/u', ' ', (string) $value);
    return trim((string) $value);
}

function mirrortalk_serp_stopwords() {
    return array(
        // Strong function words that almost never complete a title. Particles
        // such as "up" and "out" are deliberately excluded because they
        // complete valid phrasal verbs ("Shakes You Up").
        'a','an','and','are','at','be','been','being','but','by','can','could','did','do','does',
        'for','from','had','has','have','he','her','him','his','how','if','in','into','is','it',
        'its','may','might','must','my','of','on','or','our','shall','she','should',
        'that','the','their','them','they','this','to','was','we','were','what','when','where',
        'which','while','who','why','will','with','would','you','your',
    );
}

function mirrortalk_serp_unmatched_open($text) {
    return substr_count((string) $text, '(') > substr_count((string) $text, ')');
}

/** Remove trailing separators, quotes and dangling open brackets. */
function mirrortalk_serp_trim_end($text) {
    $text = rtrim((string) $text, " \t\n\r\0\x0B,;:—–-|/");
    while ($text !== '' && mirrortalk_serp_unmatched_open($text)) {
        $position = mirrortalk_serp_strrpos($text, '(');
        if ($position === false) break;
        $text = rtrim(mirrortalk_serp_substr($text, 0, $position), " \t\n\r\0\x0B,;:—–-|/");
    }
    return trim((string) $text);
}

/** True when a fragment ends on a function word and reads as unfinished. */
function mirrortalk_serp_dangling($text) {
    // A complete question or exclamation is never an unfinished fragment.
    if (preg_match('/[?!]\s*$/u', trim((string) $text))) return false;
    $text = strtolower(mirrortalk_serp_trim_end($text));
    if ($text === '') return true;
    $text = preg_replace('/[\.,;:!?—–]+$/u', '', $text);
    $words = preg_split('/\s+/u', (string) $text);
    if (count($words) < 2) return false; // "About", "Resilience" are complete.
    $last = end($words);
    return $last === false || in_array($last, mirrortalk_serp_stopwords(), true);
}

/** Longest complete word-boundary prefix that does not dangle. */
function mirrortalk_serp_trim_words($text, $max) {
    $text = mirrortalk_serp_trim_end($text);
    // A fragment can fit the character budget and still end on a function
    // word ("...of What You"). Shorten it until it reads as a complete phrase.
    if (mirrortalk_serp_strlen($text) <= $max && !mirrortalk_serp_dangling($text)) return $text;
    $slice = mirrortalk_serp_strlen($text) > $max ? mirrortalk_serp_substr($text, 0, $max) : $text;
    $slice = preg_replace('/\s+\S*$/u', '', $slice);
    $slice = mirrortalk_serp_trim_end($slice);
    $words = preg_split('/\s+/u', (string) $slice);
    while (count($words) > 4 && mirrortalk_serp_dangling(implode(' ', $words))) array_pop($words);
    // A clipped title/description should not stop on a preposition. This also
    // catches fragments such as "Rebuilding Your Life After" that the core
    // stopword list cannot safely classify on its own.
    $prepositions = array('after','before','over','under','through','between','against','without','within','during','across','beyond','toward','upon','from','with','into','onto','about','for','of','to','in','on','at','by');
    while (count($words) > 3 && in_array(strtolower(end($words)), $prepositions, true)) array_pop($words);
    return mirrortalk_serp_trim_end(implode(' ', $words));
}

/** Prefer a natural clause boundary over an arbitrary word cut. */
function mirrortalk_serp_clause_trim($text, $max) {
    $slice = mirrortalk_serp_substr(mirrortalk_serp_trim_end($text), 0, $max);
    $best = '';
    foreach (array(' — ', ' – ', ' - ', '; ', ', ', ': ') as $separator) {
        $position = mirrortalk_serp_strrpos($slice, $separator);
        if ($position === false || $position < (int) ($max * 0.55)) continue;
        $candidate = mirrortalk_serp_trim_end(mirrortalk_serp_substr($slice, 0, $position));
        if (mirrortalk_serp_strlen($candidate) >= 80 && !mirrortalk_serp_dangling($candidate) && mirrortalk_serp_strlen($candidate) > mirrortalk_serp_strlen($best)) $best = $candidate;
    }
    // The budget may end exactly on a comma/semicolon with no trailing space.
    $trimmed = rtrim($slice);
    $last = substr($trimmed, -1);
    if (in_array($last, array(',', ';', '—', '–', '-'), true) && strlen($trimmed) >= (int) ($max * 0.55)) {
        $candidate = mirrortalk_serp_trim_end(substr($trimmed, 0, -1));
        if (mirrortalk_serp_strlen($candidate) >= 80 && !mirrortalk_serp_dangling($candidate) && mirrortalk_serp_strlen($candidate) > mirrortalk_serp_strlen($best)) $best = $candidate;
    }
    return $best;
}

/** Remove episode lead-ins that waste scarce search-result characters. */
function mirrortalk_serp_strip_lead_in($text) {
    $patterns = array(
        '/^(?:in this (?:[\p{L}\-]+ ){0,3}episode(?: of [^,\.]{0,90})?[,:]?\s*)/iu',
        '/^(?:in (?:today|this)\'?s (?:conversation|episode)[,:]?\s*)/iu',
        '/^(?:welcome (?:back )?to (?:the )?mirror talk[^\.]{0,140}\.\s*)/iu',
        '/^(?:this episode (?:of [^,\.]{0,90} )?(?:is|was) (?:inspired|recorded|created)[^\.]{0,180}\.\s*)/iu',
    );
    foreach ($patterns as $pattern) {
        $text = preg_replace($pattern, '', (string) $text);
    }
    return trim((string) $text);
}

function mirrortalk_serp_post_text($post) {
    $post = get_post($post);
    if (!$post) return '';
    $sources = array();
    $excerpt = mirrortalk_serp_plain((string) $post->post_excerpt);
    // A stored excerpt that already ends in an ellipsis is truncated; prefer
    // the full paragraphs from the document instead.
    if ($excerpt !== '' && !preg_match('/…\s*$/u', $excerpt)) $sources[] = $excerpt;
    $content = (string) $post->post_content;
    $content = preg_replace('/<(blockquote|figure|pre|code|script|style|iframe|audio|video)\b[^>]*>.*?<\/\1>/is', ' ', $content);
    if (preg_match_all('/<p\b[^>]*>(.*?)<\/p>/is', (string) $content, $matches)) {
        foreach ($matches[1] as $paragraph) {
            $plain = mirrortalk_serp_plain($paragraph);
            $plain = trim((string) preg_replace('/^(?:what this conversation explores|episode at a glance)\s*/i', '', $plain));
            if (str_word_count($plain) < 6) continue;
            if (preg_match('/^(?:source|editorial|production|transcript|listen|subscribe|share|watch|published|episode length|original audio)\b/i', $plain)) continue;
            $sources[] = $plain;
            if (count($sources) >= 5) break;
        }
    }
    // Some editorial layouts keep the substantive summary in a list rather
    // than a paragraph. Use substantial list items only when prose is thin.
    if (strlen(implode(' ', $sources)) < 400 && preg_match_all('/<li\b[^>]*>(.*?)<\/li>/is', (string) $content, $items)) {
        foreach ($items[1] as $item) {
            $plain = mirrortalk_serp_plain($item);
            if (str_word_count($plain) < 8) continue;
            if (preg_match('/^(?:published|episode length|original audio|listen|subscribe|share|source note|editorial note)\b/i', $plain)) continue;
            $sources[] = $plain;
            if (count($sources) >= 6) break;
        }
    }
    if (!$sources) $sources[] = mirrortalk_serp_plain($content);
    foreach ($sources as $index => $source) $sources[$index] = trim((string) preg_replace('/…+\s*$/u', '', mirrortalk_serp_strip_lead_in($source)));
    $sources = array_values(array_unique(array_filter($sources, 'strlen')));
    $text = trim(implode(' ', $sources));
    // Production/source notes are page furniture, not a search summary.
    return trim((string) preg_replace('/\b(?:Source|Editorial|Production|Transcript)\s+note\s*:.*$/is', '', $text));
}

/** Build a complete, non-truncated description from existing document copy. */
function mirrortalk_serp_description($post) {
    $post = get_post($post);
    if (!$post) return '';
    if (in_array($post->post_name, array('blog', 'podcast-episodes'), true)) return __('Ideas, podcast conversations and grounded reflections for navigating purpose, relationships, healing, faith and meaningful growth.', 'astra-child');
    if ($post->post_name === 'insights') return __('Explore curated Mirror Talk questions and reflections while keeping your personal saved insights private on your own device.', 'astra-child');
    $text = mirrortalk_serp_post_text($post);
    if ($text === '' || mirrortalk_serp_strlen($text) < 40) return '';
    // A removed lead-in can leave a lower-case clause at the start.
    $text = preg_replace_callback('/^(\p{Ll})/u', function ($match) {
        return function_exists('mb_strtoupper') ? mb_strtoupper($match[1], 'UTF-8') : strtoupper($match[1]);
    }, $text);
    $sentences = preg_split('/(?<=[.!?])\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
    $out = '';
    $index = 0;
    foreach ((array) $sentences as $position => $sentence) {
        $sentence = trim((string) $sentence);
        if ($sentence === '') continue;
        $candidate = $out === '' ? $sentence : $out . ' ' . $sentence;
        if (mirrortalk_serp_strlen($candidate) <= MIRRORTALK_SERP_DESC_MAX) {
            $out = $candidate;
            $index = $position + 1;
            continue;
        }
        if ($out === '') {
            $clipped = mirrortalk_serp_clause_trim($sentence, MIRRORTALK_SERP_DESC_MAX - 1);
            if ($clipped === '') $clipped = mirrortalk_serp_trim_words($sentence, MIRRORTALK_SERP_DESC_MAX - 1);
            $out = $clipped;
            $index = $position + 1;
        }
        break;
    }
    // A very short first sentence should not waste the available snippet.
    if (mirrortalk_serp_strlen($out) < MIRRORTALK_SERP_DESC_MIN && isset($sentences[$index])) {
        $remaining = MIRRORTALK_SERP_DESC_MAX - mirrortalk_serp_strlen($out) - 1;
        if ($remaining >= 40) {
            $tail = mirrortalk_serp_clause_trim((string) $sentences[$index], $remaining);
            if ($tail === '') $tail = mirrortalk_serp_trim_words((string) $sentences[$index], $remaining);
            if ($tail !== '') $out = trim($out . ' ' . $tail);
        }
    }
    $out = rtrim(mirrortalk_serp_trim_end($out), "… \t");
    if ($out === '') $out = mirrortalk_serp_trim_words($text, MIRRORTALK_SERP_DESC_MAX - 1);
    if ($out !== '' && !preg_match('/[.!?]$/u', $out)) $out .= '.';
    if (mirrortalk_serp_strlen($out) > MIRRORTALK_SERP_DESC_MAX) $out = mirrortalk_serp_trim_words($out, MIRRORTALK_SERP_DESC_MAX - 1) . '.';
    return $out;
}

/** Build a title that fits one search-result line and never dangles. */
function mirrortalk_serp_title($title) {
    $title = mirrortalk_serp_trim_end(mirrortalk_serp_plain($title));
    if ($title === '') return '';
    $suffix = MIRRORTALK_SERP_TITLE_SUFFIX;
    $budget = MIRRORTALK_SERP_TITLE_LIMIT - mirrortalk_serp_strlen($suffix);
    // A complete title between the brand-suffix budget and the full search
    // limit is better shown intact; search engines append the site name.
    if (mirrortalk_serp_strlen($title) <= MIRRORTALK_SERP_TITLE_LIMIT && mirrortalk_serp_strlen($title) > $budget && !mirrortalk_serp_dangling($title)) return $title;
    $candidates = array($title);

    $without_parenthetical = preg_replace('/\s*\((?:with|featuring|ft\.?|interview with|guest)[^)]*\)\s*$/iu', '', $title);
    if ($without_parenthetical && $without_parenthetical !== $title) $candidates[] = mirrortalk_serp_trim_end($without_parenthetical);

    $parts = preg_split('/\s*[:—–]\s*/u', $title, 2, PREG_SPLIT_NO_EMPTY);
    if (count($parts) > 1 && mirrortalk_serp_strlen($parts[0]) >= 18) $candidates[] = mirrortalk_serp_trim_end($parts[0]);

    $best = '';
    $best_score = -1;
    foreach ($candidates as $candidate) {
        $candidate = mirrortalk_serp_trim_end($candidate);
        if ($candidate === '') continue;
        if (mirrortalk_serp_strlen($candidate) <= $budget && !mirrortalk_serp_dangling($candidate)) {
            // Complete candidates win ties because they preserve the writer's phrasing.
            $score = mirrortalk_serp_strlen($candidate) + 10;
            if ($score > $best_score) { $best = $candidate; $best_score = $score; }
            continue;
        }
        $clipped = mirrortalk_serp_trim_words($candidate, $budget);
        if ($clipped !== '' && mirrortalk_serp_strlen($clipped) >= 18 && !mirrortalk_serp_dangling($clipped)) {
            $score = mirrortalk_serp_strlen($clipped);
            if ($score > $best_score) { $best = $clipped; $best_score = $score; }
        }
    }
    if ($best === '') $best = mirrortalk_serp_trim_words($title, $budget);
    $best = mirrortalk_serp_trim_end($best);
    // Never produce "Mirror Talk ... | Mirror Talk".
    if (stripos($best, 'Mirror Talk') !== false) return $best;
    return $best . $suffix;
}

/** Render-time safety net for a stored description. */
function mirrortalk_serp_description_output($value, $post_id = 0) {
    $raw = (string) $value;
    $plain = mirrortalk_serp_plain($raw);
    $broken = $plain === ''
        || preg_match('/…\s*$/u', $raw)
        || preg_match('/[a-z][.!?][A-Z]/', $raw)
        || mirrortalk_serp_strlen($plain) > 165
        || preg_match('/^(?:listen to|in this episode|this episode|subscribe|share this|episode at a glance|what this conversation explores)\b/i', $plain);
    if ($broken && $post_id) {
        $fresh = mirrortalk_serp_description($post_id);
        if ($fresh !== '') return $fresh;
    }
    if (mirrortalk_serp_strlen($plain) > 165) {
        $clipped = mirrortalk_serp_clause_trim($plain, MIRRORTALK_SERP_DESC_MAX - 1);
        if ($clipped === '') $clipped = mirrortalk_serp_trim_words($plain, MIRRORTALK_SERP_DESC_MAX - 1);
        $clipped = rtrim($clipped, " \t\n\r\0\x0B,;:—–-");
        if ($clipped !== '' && !preg_match('/[.!?]$/u', $clipped)) $clipped .= '.';
        if ($clipped !== '') return $clipped;
    }
    return $plain;
}

/** Render-time safety net for a stored title. */
function mirrortalk_serp_title_output($value, $post_id = 0) {
    $value = trim((string) $value);
    if ($value === '') return $value;
    $suffix = MIRRORTALK_SERP_TITLE_SUFFIX;
    $has_suffix = substr($value, -strlen($suffix)) === $suffix;
    $core = $has_suffix ? substr($value, 0, -strlen($suffix)) : $value;
    $core = mirrortalk_serp_trim_end($core);
    if (mirrortalk_serp_title_is_truncated($value, $post_id)) {
        $source = $post_id ? get_the_title($post_id) : $core;
        $fresh = mirrortalk_serp_title($source);
        if ($fresh !== '') return $fresh;
    }
    $budget = MIRRORTALK_SERP_TITLE_LIMIT - mirrortalk_serp_strlen($suffix);
    if ($has_suffix && mirrortalk_serp_strlen($value) <= MIRRORTALK_SERP_TITLE_LIMIT && !mirrortalk_serp_dangling($core)) return $value;
    if (stripos($core, 'Mirror Talk') !== false && !mirrortalk_serp_dangling($core)) return mirrortalk_serp_strlen($core) <= MIRRORTALK_SERP_TITLE_LIMIT ? $core : mirrortalk_serp_trim_words($core, MIRRORTALK_SERP_TITLE_LIMIT);
    if (!$has_suffix && mirrortalk_serp_strlen($core) <= $budget && !mirrortalk_serp_dangling($core)) return $core . $suffix;
    $fresh = mirrortalk_serp_title($core);
    return $fresh !== '' ? $fresh : $value;
}

function mirrortalk_serp_title_is_truncated($title, $post_id = 0) {
    $title = trim((string) $title);
    if ($title === '') return false;
    $suffix = MIRRORTALK_SERP_TITLE_SUFFIX;
    $core = $title;
    if (substr($core, -strlen($suffix)) === $suffix) $core = substr($core, 0, -strlen($suffix));
    // Check the raw value before trim_end removes an unmatched opening bracket.
    if (mirrortalk_serp_unmatched_open($core)) return true;
    $core = mirrortalk_serp_trim_end($core);
    if ($post_id) {
        $post_title = mirrortalk_serp_trim_end(get_the_title($post_id));
        if ($post_title !== '' && mirrortalk_serp_strlen($core) < mirrortalk_serp_strlen($post_title) && stripos($post_title, $core) === 0) {
            // Dropping a trailing guest attribution ("... (with Name)") is a
            // deliberate editorial choice, not a clipped sentence.
            $remainder = trim((string) substr($post_title, mirrortalk_serp_strlen($core)));
            if ($remainder !== '' && $remainder[0] === '(') return false;
            $words = preg_split('/\s+/u', $core);
            $last = strtolower(preg_replace('/[^\p{L}\p{N}]+$/u', '', (string) end($words)));
            $weak = array('after','before','over','under','through','between','against','without','within','during','across','beyond','toward','upon','from','with','into','onto','about','for','of','to','in','on','at','by','and','or','the','a','an','your','my','our','their','this','that','what','how','why','when','where','who');
            if (in_array($last, $weak, true)) return true;
        }
    }
    return false;
}

function mirrortalk_serp_title_key($title) {
    $title = strtolower(remove_accents(mirrortalk_serp_plain($title)));
    $title = preg_replace('/[^a-z0-9 ]+/', ' ', (string) $title);
    return trim(preg_replace('/\s+/', ' ', (string) $title));
}

/** Exact-title clusters across the full published catalogue. */
function mirrortalk_serp_is_redirect_source($post_id) {
    $path = wp_make_link_relative((string) get_permalink($post_id));
    if (!$path) return false;
    $redirects = (array) get_option('mirrortalk_redirects', array());
    return isset($redirects[$path]) || isset($redirects[trailingslashit($path)]);
}

function mirrortalk_serp_duplicate_clusters($limit = 100) {
    $posts = get_posts(array(
        'post_type' => 'post',
        'post_status' => 'publish',
        'numberposts' => 2000,
        'orderby' => 'ID',
        'order' => 'ASC',
        'fields' => 'ids',
    ));
    $groups = array();
    $redirects = (array) get_option('mirrortalk_redirects', array());
    foreach ($posts as $post_id) {
        if (get_post_meta($post_id, '_mirrortalk_noindex', true)) continue;
        if (mirrortalk_serp_is_redirect_source($post_id)) continue;
        $key = mirrortalk_serp_title_key(get_the_title($post_id));
        if ($key === '' || strlen($key) < 12) continue;
        $groups[$key][] = (int) $post_id;
    }
    $clusters = array();
    foreach ($groups as $key => $ids) {
        if (count($ids) < 2) continue;
        $clusters[] = array('key' => $key, 'post_ids' => $ids, 'count' => count($ids));
    }
    usort($clusters, function ($a, $b) { return $b['count'] <=> $a['count']; });
    return array_slice($clusters, 0, $limit);
}

/** One bounded database read powers the admin audit and quality scan. */
function mirrortalk_serp_catalogue() {
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT p.ID, p.post_title, p.post_type, d.meta_value AS description, t.meta_value AS title
         FROM {$wpdb->posts} p
         LEFT JOIN {$wpdb->postmeta} d ON d.post_id = p.ID AND d.meta_key = %s
         LEFT JOIN {$wpdb->postmeta} t ON t.post_id = p.ID AND t.meta_key = %s
         WHERE p.post_status = 'publish' AND p.post_type IN ('post','page')",
        '_mirrortalk_meta_description',
        '_mirrortalk_meta_title'
    ), ARRAY_A);
    return is_array($rows) ? $rows : array();
}

function mirrortalk_serp_audit_summary($fresh = false) {
    if (!$fresh) {
        $cached = get_transient('mirrortalk_serp_audit');
        if (is_array($cached)) return $cached;
    }
    $rows = mirrortalk_serp_catalogue();
    $summary = array(
        'time' => time(),
        'checked' => 0,
        'description_issues' => 0,
        'title_issues' => 0,
        'samples' => array(),
        'rendered_collisions' => array(),
    );
    $rendered = array();
    foreach ($rows as $row) {
        if (mirrortalk_serp_is_redirect_source((int) $row['ID'])) continue;
        $summary['checked']++;
        // Measure what visitors and crawlers actually receive, not the raw stored
        // fragment. Render-time repair already completes clipped titles and
        // rebuilds unfinished descriptions, so the audit must see that output.
        $stored_title = (string) ($row['title'] ?? '');
        $title = mirrortalk_serp_title_output($stored_title !== '' ? $stored_title : (string) $row['post_title'], (int) $row['ID']);
        $description = mirrortalk_serp_description_output((string) ($row['description'] ?? ''), (int) $row['ID']);
        $description_bad = $description === ''
            || preg_match('/…\s*$/u', $description)
            || preg_match('/[a-z][.!?][A-Z]/', $description)
            || mirrortalk_serp_strlen($description) > 165;
        $title_core = $title;
        $suffix = MIRRORTALK_SERP_TITLE_SUFFIX;
        if (substr($title_core, -strlen($suffix)) === $suffix) $title_core = substr($title_core, 0, -strlen($suffix));
        $title_bad = $title !== '' && (mirrortalk_serp_strlen($title) > MIRRORTALK_SERP_TITLE_LIMIT || mirrortalk_serp_title_is_truncated($title, (int) $row['ID']));
        if ($description_bad) $summary['description_issues']++;
        if ($title_bad) $summary['title_issues']++;
        // Track titles that collide after render-time repair. Distinct source
        // titles can shorten to the same public title; those are editorial
        // review items, never auto-merged.
        $title_key = mirrortalk_serp_title_key($title);
        if ($title_key !== '') {
            if (!isset($rendered[$title_key])) $rendered[$title_key] = array('title' => $title, 'items' => array());
            $rendered[$title_key]['items'][] = array(
                'id' => (int) $row['ID'],
                'title' => (string) $row['post_title'],
                'url' => (string) get_permalink((int) $row['ID']),
            );
        }
        if (($description_bad || $title_bad) && count($summary['samples']) < 25) {
            $summary['samples'][] = array(
                'post_id' => (int) $row['ID'],
                'title' => (string) $row['post_title'],
                'description' => $description,
                'title_bad' => $title_bad,
                'description_bad' => $description_bad,
            );
        }
    }
    $summary['duplicate_clusters'] = mirrortalk_serp_duplicate_clusters(500);
    $summary['duplicates'] = count($summary['duplicate_clusters']);
    $summary['rendered_collisions'] = array_values(array_filter($rendered, function ($group) {
        return count($group['items']) > 1;
    }));
    usort($summary['rendered_collisions'], function ($a, $b) {
        return count($b['items']) <=> count($a['items']);
    });
    $summary['rendered_collisions'] = array_slice($summary['rendered_collisions'], 0, 100);
    set_transient('mirrortalk_serp_audit', $summary, 10 * MINUTE_IN_SECONDS);
    return $summary;
}

/** Issues consumed by the continuous quality guardian. */
function mirrortalk_serp_quality_issues($post) {
    if (mirrortalk_serp_is_redirect_source($post->ID)) return array();
    $issues = array();
    $stored_title = (string) get_post_meta($post->ID, '_mirrortalk_meta_title', true);
    $stored_description = (string) get_post_meta($post->ID, '_mirrortalk_meta_description', true);
    // Measure the public output. Stored fragments are already repaired by the
    // renderer; flagging them here created false release-gate warnings.
    $title = mirrortalk_serp_title_output($stored_title !== '' ? $stored_title : get_the_title($post), $post->ID);
    $description = mirrortalk_serp_description_output($stored_description, $post->ID);
    if ($description === '') {
        $issues[] = array('severity' => 'medium', 'type' => 'missing_description', 'content' => get_the_title($post), 'detail' => __('No search description is stored for this document.', 'astra-child'), 'post_id' => $post->ID);
    } elseif (preg_match('/…\s*$/u', $description) || preg_match('/[a-z][.!?][A-Z]/', $description)) {
        $issues[] = array('severity' => 'medium', 'type' => 'truncated_description', 'content' => get_the_title($post), 'detail' => __('The search description was cut mid-sentence and should read as a complete thought.', 'astra-child'), 'post_id' => $post->ID);
    }
    $title_core = $title;
    $suffix = MIRRORTALK_SERP_TITLE_SUFFIX;
    if (substr($title_core, -strlen($suffix)) === $suffix) $title_core = substr($title_core, 0, -strlen($suffix));
    if ($title !== '' && (mirrortalk_serp_dangling($title_core) || mirrortalk_serp_title_is_truncated($title, $post->ID))) {
        $issues[] = array('severity' => 'medium', 'type' => 'dangling_title', 'content' => get_the_title($post), 'detail' => sprintf(__('The search title ends on an unfinished word: “%s”.', 'astra-child'), $title), 'post_id' => $post->ID);
    } elseif ($title !== '' && mirrortalk_serp_strlen($title) > MIRRORTALK_SERP_TITLE_LIMIT) {
        $issues[] = array('severity' => 'low', 'type' => 'long_title', 'content' => get_the_title($post), 'detail' => sprintf(__('The search title is %d characters and may truncate.', 'astra-child'), mirrortalk_serp_strlen($title)), 'post_id' => $post->ID);
    }
    return $issues;
}

/** One reversible repair pass for a single document. */
function mirrortalk_serp_repair_post($post_id) {
    $post = get_post($post_id);
    if (!$post || $post->post_status !== 'publish' || !in_array($post->post_type, array('post', 'page'), true)) return 'skipped';
    if (mirrortalk_serp_is_redirect_source($post_id)) return 'skipped';
    if (get_post_meta($post_id, '_mirrortalk_seo_auto_lock', true)) return 'locked';
    $decisions = (array) get_post_meta($post_id, '_mt_composer_decisions', true);
    $changed = array();
    $previous = array(
        'time' => time(),
        'title' => (string) get_post_meta($post_id, '_mirrortalk_meta_title', true),
        'description' => (string) get_post_meta($post_id, '_mirrortalk_meta_description', true),
    );

    $title = $previous['title'];
    $title_core = $title;
    $suffix = MIRRORTALK_SERP_TITLE_SUFFIX;
    if (substr($title_core, -strlen($suffix)) === $suffix) $title_core = substr($title_core, 0, -strlen($suffix));
    $title_editorial = (($decisions['search_title']['status'] ?? '') === 'editorial') || get_post_meta($post_id, '_mirrortalk_meta_title_manual', true);
    $title_bad = $title === '' || mirrortalk_serp_dangling($title_core) || mirrortalk_serp_strlen($title) > MIRRORTALK_SERP_TITLE_LIMIT || mirrortalk_serp_title_is_truncated($title, $post_id);
    $fresh_title = '';
    if ($title_bad && !$title_editorial) {
        $candidate = mirrortalk_serp_title($title !== '' ? $title_core : get_the_title($post));
        if ($candidate !== '' && $candidate !== $title) $fresh_title = $candidate;
    }

    $description = $previous['description'];
    $description_editorial = (($decisions['description']['status'] ?? '') === 'editorial') || get_post_meta($post_id, '_mirrortalk_meta_description_manual', true);
    $description_bad = $description === ''
        || preg_match('/…\s*$/u', $description)
        || preg_match('/[a-z][.!?][A-Z]/', $description)
        || mirrortalk_serp_strlen($description) > 165;
    $fresh_description = '';
    if ($description_bad && !$description_editorial) {
        $candidate = mirrortalk_serp_description($post);
        if ($candidate !== '' && $candidate !== $description) $fresh_description = $candidate;
    }

    if (!$changed && $fresh_title === '' && $fresh_description === '') return 'unchanged';
    // Snapshot first so the SEO history always records the value that was live.
    if (function_exists('mirrortalk_seo_snapshot')) mirrortalk_seo_snapshot($post_id);
    if ($fresh_title !== '') {
        $changed[] = 'title';
        update_post_meta($post_id, '_mirrortalk_meta_title', $fresh_title);
        update_post_meta($post_id, '_mt_composer_generated_title', $fresh_title);
    }
    if ($fresh_description !== '') {
        $changed[] = 'description';
        update_post_meta($post_id, '_mirrortalk_meta_description', $fresh_description);
        update_post_meta($post_id, '_mt_composer_generated_description', $fresh_description);
    }
    if (!$changed) return 'unchanged';
    $history = (array) get_post_meta($post_id, '_mirrortalk_serp_previous', true);
    $history[] = $previous;
    update_post_meta($post_id, '_mirrortalk_serp_previous', array_slice($history, -10));
    $log = (array) get_option('mirrortalk_serp_repair_log', array());
    $log[] = array('time' => time(), 'post_id' => (int) $post_id, 'title' => $previous['title'], 'description' => $previous['description'], 'changed' => $changed);
    update_option('mirrortalk_serp_repair_log', array_slice($log, -300), false);
    if (function_exists('mirrortalk_indexnow_queue_url')) mirrortalk_indexnow_queue_url(get_permalink($post_id));
    return 'repaired';
}

/* -------------------------------------------------------------------------
 * Bounded repair queue
 * ---------------------------------------------------------------------- */

function mirrortalk_serp_queue_next($delay = 5) {
    if (function_exists('mirrortalk_runtime_queue')) return mirrortalk_runtime_queue('mirrortalk_serp_repair_batch', array(), $delay);
    if (!wp_next_scheduled('mirrortalk_serp_repair_batch')) return wp_schedule_single_event(time() + max(0, (int) $delay), 'mirrortalk_serp_repair_batch');
    return true;
}

function mirrortalk_serp_repair_batch($limit = 40) {
    $queue = (array) get_option('mirrortalk_serp_repair_queue', array());
    if (empty($queue['ids'])) return array('checked' => 0, 'repaired' => 0, 'remaining' => 0);
    $offset = max(0, (int) ($queue['offset'] ?? 0));
    $batch = array_slice((array) $queue['ids'], $offset, max(1, min(80, (int) $limit)));
    $counts = array('checked' => 0, 'repaired' => 0, 'unchanged' => 0, 'skipped' => 0, 'locked' => 0);
    foreach ($batch as $post_id) {
        $result = mirrortalk_serp_repair_post((int) $post_id);
        $counts['checked']++;
        $counts[$result] = ($counts[$result] ?? 0) + 1;
    }
    $queue['offset'] = $offset + count($batch);
    $queue['repaired'] = (int) ($queue['repaired'] ?? 0) + (int) $counts['repaired'];
    $queue['updated'] = time();
    $remaining = max(0, count((array) $queue['ids']) - (int) $queue['offset']);
    if ($remaining > 0) {
        update_option('mirrortalk_serp_repair_queue', $queue, false);
        delete_transient('mirrortalk_serp_audit');
        mirrortalk_serp_queue_next(20);
        if (!is_admin() && function_exists('mirrortalk_runtime_request_dispatch')) mirrortalk_runtime_request_dispatch();
    } else {
        $queue['completed'] = time();
        update_option('mirrortalk_serp_repair_queue', $queue, false);
        update_option('mirrortalk_serp_repair_last', array('time' => time(), 'repaired' => (int) $queue['repaired'], 'checked' => count((array) $queue['ids'])), false);
        delete_transient('mirrortalk_serp_audit');
        if (function_exists('mirrortalk_runtime_queue')) mirrortalk_runtime_queue('mirrortalk_serp_quality_refresh', array(), 30);
    }
    return array('checked' => $counts['checked'], 'repaired' => $counts['repaired'], 'remaining' => $remaining);
}
add_action('mirrortalk_serp_quality_refresh', function () {
    $callback = function () { return function_exists('mirrortalk_quality_scan') ? mirrortalk_quality_scan(true) : array(); };
    if (function_exists('mirrortalk_runtime_run')) mirrortalk_runtime_run('serp_quality_refresh', $callback, 15 * MINUTE_IN_SECONDS);
    else $callback();
});
add_action('mirrortalk_serp_repair_batch', function () {
    if (function_exists('mirrortalk_runtime_run')) mirrortalk_runtime_run('serp_repair', 'mirrortalk_serp_repair_batch', 15 * MINUTE_IN_SECONDS);
    else mirrortalk_serp_repair_batch();
});

function mirrortalk_serp_repair_start() {
    if (!current_user_can('manage_mirrortalk_seo')) wp_die(esc_html__('You cannot repair search metadata.', 'astra-child'));
    check_admin_referer('mirrortalk_serp_repair_start');
    $ids = get_posts(array(
        'post_type' => array('post', 'page'),
        'post_status' => 'publish',
        'numberposts' => 2000,
        'orderby' => 'ID',
        'order' => 'ASC',
        'fields' => 'ids',
    ));
    update_option('mirrortalk_serp_repair_queue', array('ids' => array_map('intval', $ids), 'offset' => 0, 'repaired' => 0, 'started' => time(), 'updated' => time()), false);
    delete_transient('mirrortalk_serp_audit');
    // Make visible progress immediately, then continue in the background.
    mirrortalk_serp_repair_run_budget(20);
    wp_safe_redirect(add_query_arg(array('page' => 'mirror-talk-intelligence', 'mt_serp' => 'queued'), admin_url('admin.php')) . '#search-metadata');
    exit;
}
add_action('admin_post_mirrortalk_serp_repair_start', 'mirrortalk_serp_repair_start');

/** Process the saved queue in short slices without ever resetting its offset. */
function mirrortalk_serp_repair_run_budget($seconds = 20) {
    $started = microtime(true);
    do {
        $result = mirrortalk_serp_repair_batch(20);
        $remaining = (int) ($result['remaining'] ?? 0);
    } while ($remaining > 0 && (microtime(true) - $started) < max(5, (int) $seconds));
    return $result ?? array('checked' => 0, 'repaired' => 0, 'remaining' => 0);
}

function mirrortalk_serp_repair_continue() {
    if (!current_user_can('manage_mirrortalk_seo')) wp_die(esc_html__('You cannot repair search metadata.', 'astra-child'));
    check_admin_referer('mirrortalk_serp_repair_continue');
    mirrortalk_serp_repair_run_budget(20);
    wp_safe_redirect(add_query_arg(array('page' => 'mirror-talk-intelligence', 'mt_serp' => 'continued'), admin_url('admin.php')) . '#search-metadata');
    exit;
}
add_action('admin_post_mirrortalk_serp_repair_continue', 'mirrortalk_serp_repair_continue');

/**
 * Undo title shortenings caused by a false-positive dangling word. Only the
 * title is restored, and only when the previous value is complete under the
 * current rules.
 */
function mirrortalk_serp_restore_false_positive_titles() {
    $ids = get_posts(array('post_type' => array('post', 'page'), 'post_status' => 'publish', 'numberposts' => 2000, 'fields' => 'ids'));
    $restored = 0;
    foreach ($ids as $post_id) {
        $history = (array) get_post_meta($post_id, '_mirrortalk_serp_previous', true);
        if (!$history) continue;
        $current = (string) get_post_meta($post_id, '_mirrortalk_meta_title', true);
        $best = '';
        foreach ($history as $snapshot) {
            if (!is_array($snapshot) || empty($snapshot['title'])) continue;
            $candidate = (string) $snapshot['title'];
            if (mirrortalk_serp_strlen($candidate) > MIRRORTALK_SERP_TITLE_LIMIT) continue;
            $core = $candidate;
            $suffix = MIRRORTALK_SERP_TITLE_SUFFIX;
            if (substr($core, -strlen($suffix)) === $suffix) $core = substr($core, 0, -strlen($suffix));
            if (mirrortalk_serp_dangling($core)) continue;
            if (mirrortalk_serp_strlen($candidate) > mirrortalk_serp_strlen($best)) $best = $candidate;
        }
        if ($best === '' || $best === $current) continue;
        update_post_meta($post_id, '_mirrortalk_meta_title', $best);
        // The title is now the best complete value; do not let a later pass
        // re-apply a shorter fragment from the same history.
        delete_post_meta($post_id, '_mirrortalk_serp_previous');
        $restored++;
    }
    delete_transient('mirrortalk_serp_audit');
    return $restored;
}

function mirrortalk_serp_restore_false_positives() {
    if (!current_user_can('manage_mirrortalk_seo')) wp_die(esc_html__('You cannot restore search metadata.', 'astra-child'));
    check_admin_referer('mirrortalk_serp_restore_false_positives');
    mirrortalk_serp_restore_false_positive_titles();
    wp_safe_redirect(add_query_arg(array('page' => 'mirror-talk-intelligence', 'mt_serp' => 'restored'), admin_url('admin.php')) . '#search-metadata');
    exit;
}
add_action('admin_post_mirrortalk_serp_restore_false_positives', 'mirrortalk_serp_restore_false_positives');

function mirrortalk_serp_restore_post() {
    $post_id = absint($_GET['post_id'] ?? 0);
    if (!$post_id || !current_user_can('edit_post', $post_id)) wp_die(esc_html__('You cannot restore this metadata.', 'astra-child'));
    check_admin_referer('mirrortalk_serp_restore_' . $post_id);
    $history = (array) get_post_meta($post_id, '_mirrortalk_serp_previous', true);
    $snapshot = end($history);
    if (is_array($snapshot)) {
        if (array_key_exists('title', $snapshot)) update_post_meta($post_id, '_mirrortalk_meta_title', (string) $snapshot['title']);
        if (array_key_exists('description', $snapshot)) update_post_meta($post_id, '_mirrortalk_meta_description', (string) $snapshot['description']);
        array_pop($history);
        update_post_meta($post_id, '_mirrortalk_serp_previous', $history);
        $log = (array) get_option('mirrortalk_serp_repair_log', array());
        $log[] = array('time' => time(), 'post_id' => $post_id, 'restored' => true);
        update_option('mirrortalk_serp_repair_log', array_slice($log, -300), false);
        delete_transient('mirrortalk_serp_audit');
    }
    wp_safe_redirect(add_query_arg(array('page' => 'mirror-talk-intelligence', 'mt_serp' => 'restored'), admin_url('admin.php')) . '#search-metadata');
    exit;
}
add_action('admin_post_mirrortalk_serp_restore_post', 'mirrortalk_serp_restore_post');

/* -------------------------------------------------------------------------
 * Admin panel
 * ---------------------------------------------------------------------- */

/** Create reversible 301 rewrites for exact-title duplicate posts. */
function mirrortalk_serp_consolidate_duplicates($dry_run = false) {
    $clusters = mirrortalk_serp_duplicate_clusters(500);
    $redirects = (array) get_option('mirrortalk_redirects', array());
    $log = (array) get_option('mirrortalk_duplicate_consolidation_log', array());
    $created = 0; $skipped = 0; $details = array();
    foreach ($clusters as $cluster) {
        $ids = array_map('intval', (array) ($cluster['post_ids'] ?? array()));
        if (count($ids) < 2) continue;
        $primary = 0;
        foreach ($ids as $id) {
            if (substr((string) get_post_field('post_name', $id), -2) === '-2') { $primary = $id; break; }
        }
        if (!$primary) {
            usort($ids, function ($a, $b) { return strtotime((string) get_post_field('post_date', $a)) <=> strtotime((string) get_post_field('post_date', $b)); });
            $primary = $ids[0];
        }
        $target = get_permalink($primary);
        if (!$target) continue;
        foreach ($ids as $id) {
            if ($id === $primary) continue;
            $path = wp_make_link_relative((string) get_permalink($id));
            if (!$path || isset($redirects[$path]) || isset($redirects[trailingslashit($path)])) { $skipped++; continue; }
            if (!$dry_run) {
                $redirects[$path] = array('target' => $target, 'code' => 301, 'hits' => 0, 'created' => time(), 'automatic' => true, 'reason' => 'duplicate_title_consolidation');
            }
            $created++;
            $details[] = $path . ' -> ' . $target;
        }
    }
    if (!$dry_run && $created) {
        update_option('mirrortalk_redirects', $redirects, false);
        $log[] = array('time' => time(), 'created' => $created, 'skipped' => $skipped, 'details' => array_slice($details, 0, 500));
        update_option('mirrortalk_duplicate_consolidation_log', array_slice($log, -20), false);
        if (function_exists('mirrortalk_flush_discovery_documents')) mirrortalk_flush_discovery_documents();
        if (function_exists('mirrortalk_quality_scan')) mirrortalk_quality_scan(true);
    }
    return array('created' => $created, 'skipped' => $skipped, 'dry_run' => $dry_run);
}

function mirrortalk_serp_consolidate_action() {
    if (!current_user_can('manage_mirrortalk_seo')) wp_die(esc_html__('You cannot consolidate duplicates.', 'astra-child'));
    check_admin_referer('mirrortalk_serp_consolidate_duplicates');
    mirrortalk_serp_consolidate_duplicates(false);
    wp_safe_redirect(add_query_arg(array('page' => 'mirror-talk-intelligence', 'mt_serp' => 'consolidated'), admin_url('admin.php')) . '#search-metadata');
    exit;
}
add_action('admin_post_mirrortalk_serp_consolidate_duplicates', 'mirrortalk_serp_consolidate_action');

function mirrortalk_serp_metadata_panel() {
    if (!current_user_can('manage_mirrortalk_seo')) return;
    $audit = mirrortalk_serp_audit_summary();
    $queue = (array) get_option('mirrortalk_serp_repair_queue', array());
    $last = (array) get_option('mirrortalk_serp_repair_last', array());
    $remaining = empty($queue['ids']) ? 0 : max(0, count((array) $queue['ids']) - (int) ($queue['offset'] ?? 0));
    $log = array_reverse((array) get_option('mirrortalk_serp_repair_log', array()));
    echo '<section id="search-metadata" class="mti-panel"><header><div><p class="mti-kicker">SEARCH METADATA</p><h2>' . esc_html__('Complete titles and descriptions', 'astra-child') . '</h2><p>' . esc_html__('Search-result copy is rebuilt from the document itself when an earlier trim left a sentence unfinished. Every change is snapshotted and reversible; URLs, canonicals, quotations and body copy are never changed.', 'astra-child') . '</p></div><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="mirrortalk_serp_repair_start">' . wp_nonce_field('mirrortalk_serp_repair_start', '_wpnonce', true, false) . '<button type="submit" class="button button-secondary">' . esc_html__('Repair search metadata', 'astra-child') . '</button>' . '</form>' . ($remaining > 0 ? '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="mirrortalk_serp_repair_continue">' . wp_nonce_field('mirrortalk_serp_repair_continue', '_wpnonce', true, false) . '<button type="submit" class="button">' . esc_html__('Continue repair', 'astra-child') . '</button></form>' : '') . '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="mirrortalk_serp_restore_false_positives">' . wp_nonce_field('mirrortalk_serp_restore_false_positives', '_wpnonce', true, false) . '<button type="submit" class="button">' . esc_html__('Restore false-positive titles', 'astra-child') . '</button></form>' . '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="return confirm(\'Create reversible 301 rewrites from duplicate exact-title URLs to the -2 canonical page? Posts are not deleted and rules can be removed in the redirect manager.\');"><input type="hidden" name="action" value="mirrortalk_serp_consolidate_duplicates">' . wp_nonce_field('mirrortalk_serp_consolidate_duplicates', '_wpnonce', true, false) . '<button type="submit" class="button button-primary">' . esc_html__('Consolidate exact-title duplicates', 'astra-child') . '</button></form>' . '</header>';
    echo '<div class="mti-cards mti-cards--compact"><article><small>' . esc_html__('Descriptions to repair', 'astra-child') . '</small><strong>' . esc_html(number_format_i18n((int) $audit['description_issues'])) . '</strong><span>' . esc_html__('of ' . number_format_i18n((int) $audit['checked']) . ' published documents', 'astra-child') . '</span></article>';
    echo '<article><small>' . esc_html__('Titles to repair', 'astra-child') . '</small><strong>' . esc_html(number_format_i18n((int) $audit['title_issues'])) . '</strong><span>' . esc_html__('unfinished or over 60 characters', 'astra-child') . '</span></article>';
    $rendered_collisions = count($audit['rendered_collisions'] ?? array());
    echo '<article><small>' . esc_html__('Duplicate title clusters', 'astra-child') . '</small><strong>' . esc_html(number_format_i18n($rendered_collisions ?: (int) $audit['duplicates'])) . '</strong><span>' . esc_html(sprintf(__('%d exact, %d rendered collisions, review only', 'astra-child'), (int) $audit['duplicates'], $rendered_collisions)) . '</span></article>';
    echo '<article><small>' . esc_html__('Repair queue', 'astra-child') . '</small><strong>' . esc_html($remaining > 0 ? number_format_i18n($remaining) . ' ' . __('remaining', 'astra-child') : __('Idle', 'astra-child')) . '</strong><span>' . esc_html(!empty($last['time']) ? sprintf(__('Last run %s · %s repaired', 'astra-child'), wp_date('j M Y H:i', (int) $last['time']), number_format_i18n((int) ($last['repaired'] ?? 0))) : __('No repair run yet', 'astra-child')) . '</span></article></div>';
    if (!empty($queue['ids']) && $remaining > 0) {
        echo '<p class="description">' . esc_html(sprintf(__('Batch repair is running in the background. %d documents already processed.', 'astra-child'), (int) ($queue['offset'] ?? 0))) . '</p>';
    }
    if (!empty($audit['samples'])) {
        echo '<h3>' . esc_html__('Examples to repair', 'astra-child') . '</h3><div class="mti-table-wrap"><table class="widefat striped mti-filterable"><thead><tr><th>' . esc_html__('Document', 'astra-child') . '</th><th>' . esc_html__('Current description', 'astra-child') . '</th><th>' . esc_html__('Signals', 'astra-child') . '</th></tr></thead><tbody>';
        foreach ($audit['samples'] as $sample) {
            $signals = array();
            if (!empty($sample['description_bad'])) $signals[] = __('description', 'astra-child');
            if (!empty($sample['title_bad'])) $signals[] = __('title', 'astra-child');
            echo '<tr><td><a href="' . esc_url(get_edit_post_link((int) $sample['post_id'])) . '">' . esc_html((string) $sample['title']) . '</a></td><td>' . esc_html((string) ($sample['description'] ?: __('—', 'astra-child'))) . '</td><td>' . esc_html(implode(', ', $signals)) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    if (!empty($audit['duplicate_clusters'])) {
        echo '<h3>' . esc_html__('Duplicate title clusters for editorial review', 'astra-child') . '</h3><div class="mti-table-wrap"><table class="widefat striped mti-filterable"><thead><tr><th>' . esc_html__('Shared title', 'astra-child') . '</th><th>' . esc_html__('Documents', 'astra-child') . '</th></tr></thead><tbody>';
        foreach (array_slice($audit['duplicate_clusters'], 0, 12) as $cluster) {
            $links = array();
            foreach ($cluster['post_ids'] as $post_id) $links[] = '<a href="' . esc_url(get_edit_post_link((int) $post_id)) . '">' . esc_html(get_the_title((int) $post_id)) . '</a>';
            echo '<tr><td>' . esc_html((string) $cluster['key']) . '</td><td>' . wp_kses_post(implode('<br>', $links)) . '</td></tr>';
        }
        echo '</tbody></table></div><p class="description">' . esc_html__('Consolidation and canonical decisions remain editorial. This panel never merges, redirects or deletes a document.', 'astra-child') . '</p>';
    }
    if (!empty($audit['rendered_collisions'])) {
        echo '<h3>' . esc_html__('Rendered title collisions for editorial review', 'astra-child') . '</h3><div class="mti-table-wrap"><table class="widefat striped mti-filterable"><thead><tr><th>' . esc_html__('Public title', 'astra-child') . '</th><th>' . esc_html__('Distinct documents', 'astra-child') . '</th></tr></thead><tbody>';
        foreach (array_slice($audit['rendered_collisions'], 0, 12) as $collision) {
            $items = array();
            foreach ((array) $collision['items'] as $item) {
                $items[] = '<a href="' . esc_url(get_edit_post_link((int) $item['id'])) . '">' . esc_html((string) $item['title']) . '</a> <a href="' . esc_url((string) $item['url']) . '" target="_blank" rel="noopener">' . esc_html__('View', 'astra-child') . '</a>';
            }
            echo '<tr><td>' . esc_html((string) $collision['title']) . '</td><td>' . wp_kses_post(implode('<br>', $items)) . '</td></tr>';
        }
        echo '</tbody></table></div><p class="description">' . esc_html__('These documents have different source titles that shorten to the same public title. They are not exact duplicates, so they are left untouched for editorial review.', 'astra-child') . '</p>';
    }
    if (!empty($log)) {
        echo '<h3>' . esc_html__('Recent repairs', 'astra-child') . '</h3><div class="mti-table-wrap"><table class="widefat striped mti-filterable"><thead><tr><th>' . esc_html__('When', 'astra-child') . '</th><th>' . esc_html__('Document', 'astra-child') . '</th><th>' . esc_html__('Previous copy', 'astra-child') . '</th><th>' . esc_html__('Control', 'astra-child') . '</th></tr></thead><tbody>';
        foreach (array_slice($log, 0, 15) as $row) {
            if (empty($row['post_id'])) continue;
            $restore = wp_nonce_url(add_query_arg(array('action' => 'mirrortalk_serp_restore_post', 'post_id' => (int) $row['post_id']), admin_url('admin-post.php')), 'mirrortalk_serp_restore_' . (int) $row['post_id']);
            $previous = trim((string) ($row['title'] ?? '') . ' — ' . (string) ($row['description'] ?? ''));
            echo '<tr><td>' . esc_html(wp_date('j M Y H:i', (int) ($row['time'] ?? 0))) . '</td><td>' . esc_html(get_the_title((int) $row['post_id'])) . '</td><td>' . esc_html(wp_html_excerpt($previous, 140, '…')) . '</td><td><a class="button button-small" href="' . esc_url($restore) . '">' . esc_html__('Restore', 'astra-child') . '</a></td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</section>';
}

/** Keep future generations clean at the source. */
add_filter('mirrortalk_serp_title_candidate', function ($title) { return mirrortalk_serp_title($title); });
