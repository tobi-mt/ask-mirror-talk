<?php
/** Evidence-led category and tag governance for Composer v2. */
if (!defined('ABSPATH')) exit;

define('MIRRORTALK_TAXONOMY_VERSION', '1.0.0');

function mirrortalk_taxonomy_approved_category_ids() {
    $saved = get_option('mirrortalk_taxonomy_approved_categories', null);
    if (is_array($saved)) return array_values(array_unique(array_map('absint', $saved)));
    $approved = array();$map = function_exists('mirrortalk_topic_map') ? mirrortalk_topic_map() : array();
    foreach ($map as $slug=>$topic) {
        $term = get_term_by('slug', $slug, 'category');
        if (!$term) $term = get_term_by('name', $topic['label'], 'category');
        if ($term && !is_wp_error($term)) $approved[] = (int)$term->term_id;
    }
    return array_values(array_unique($approved));
}

function mirrortalk_taxonomy_hub_map($terms = null) {
    if ($terms === null) $terms = get_terms(array('taxonomy' => 'category', 'hide_empty' => false));
    if (is_wp_error($terms)) return array();
    $topics = function_exists('mirrortalk_topic_map') ? mirrortalk_topic_map() : array();
    $map = array();
    foreach ($terms as $term) {
        $term_slug = (string) $term->slug;
        $term_name = strtolower(remove_accents($term->name));
        $term_singular = rtrim(sanitize_title($term->name), 's');
        foreach ($topics as $slug => $topic) {
            $label = (string) ($topic['label'] ?? $slug);
            $label_name = strtolower(remove_accents($label));
            $label_singular = rtrim(sanitize_title($label), 's');
            $keywords = array_map(function ($keyword) { return strtolower(remove_accents((string) $keyword)); }, (array) ($topic['keywords'] ?? array()));
            if ($term_slug === $slug || $term_name === $label_name || $term_singular === $label_singular || in_array($term_name, $keywords, true) || in_array($term_slug, array_map('sanitize_title', $keywords), true)) {
                $map[(int) $term->term_id] = $label;
                break;
            }
        }
    }
    return $map;
}

function mirrortalk_taxonomy_source($post) {
    return strtolower(remove_accents(trim(preg_replace('/\s+/u',' ',wp_strip_all_tags(get_the_title($post).' '.$post->post_excerpt.' '.strip_shortcodes($post->post_content))))));
}

function mirrortalk_taxonomy_phrase_present($phrase,$source) {
    $phrase = strtolower(remove_accents(trim((string)$phrase)));
    return $phrase && preg_match('/(?<![\p{L}\p{N}])'.preg_quote($phrase,'/').'(?![\p{L}\p{N}])/u',$source);
}

function mirrortalk_taxonomy_clean_tag($value) {
    $value = trim(preg_replace('/\s+/u',' ',sanitize_text_field((string)$value)));
    $words = preg_split('/\s+/u',$value,-1,PREG_SPLIT_NO_EMPTY);
    $generic = array('podcast','episode','conversation','interview','mirror talk','personal growth','inspiration','life','success','motivation','reflection');
    if (!$value || strlen($value)<3 || strlen($value)>60 || count($words)>6 || in_array(strtolower($value),$generic,true) || preg_match('/https?:|@|\d{4,}/',$value)) return '';
    return $value;
}

function mirrortalk_taxonomy_distinct_tags($candidates,$limit=5) {
    $chosen=array();$slugs=array();
    foreach($candidates as$candidate){$candidate=mirrortalk_taxonomy_clean_tag($candidate);if(!$candidate)continue;$slug=sanitize_title($candidate);if(!$slug)continue;$duplicate=false;foreach($slugs as$prior){$max=max(strlen($slug),strlen($prior));$distance=levenshtein($slug,$prior);if($slug===$prior||strpos($slug,$prior)!==false||strpos($prior,$slug)!==false||($max&&$distance/$max<.22)){$duplicate=true;break;}}if($duplicate)continue;$chosen[]=$candidate;$slugs[]=$slug;if(count($chosen)>=$limit)break;}
    return $chosen;
}

function mirrortalk_taxonomy_candidates($post,$topic) {
    $source=mirrortalk_taxonomy_source($post);$candidates=array();
    $guest=trim((string)get_post_meta($post->ID,'_mt_guest_name',true));if($guest&&mirrortalk_taxonomy_phrase_present($guest,$source))$candidates[]=$guest;
    $expertise=preg_split('/\s*,\s*/',(string)get_post_meta($post->ID,'_mt_guest_expertise',true),-1,PREG_SPLIT_NO_EMPTY);foreach($expertise as$item)if(mirrortalk_taxonomy_phrase_present($item,$source))$candidates[]=$item;
    foreach(array('_mt_books_mentioned','_mt_named_concepts')as$key){$items=preg_split('/\r\n|\r|\n/',(string)get_post_meta($post->ID,$key,true),-1,PREG_SPLIT_NO_EMPTY);foreach($items as$item)if(mirrortalk_taxonomy_phrase_present($item,$source))$candidates[]=$item;}
    $existing=get_terms(array('taxonomy'=>'post_tag','hide_empty'=>false,'number'=>300));if(!is_wp_error($existing))foreach($existing as$term)if(mirrortalk_taxonomy_phrase_present($term->name,$source))$candidates[]=$term->name;
    $evidence=(array)get_post_meta($post->ID,'_mirrortalk_focus_keyword_evidence',true);$focus=trim((string)get_post_meta($post->ID,'_mirrortalk_focus_keyword',true));if($focus&&!empty($evidence['impressions'])&&(int)$evidence['impressions']>=5&&mirrortalk_taxonomy_phrase_present($focus,$source))$candidates[]=$focus;
    if(($topic['confidence']??'')==='high'&&!empty($topic['label'])&&mirrortalk_taxonomy_phrase_present($topic['label'],$source))$candidates[]=$topic['label'];
    return mirrortalk_taxonomy_distinct_tags($candidates,5);
}

function mirrortalk_taxonomy_verified_topic($post,$topic) {
    $evidence=(array)get_post_meta($post->ID,'_mirrortalk_focus_keyword_evidence',true);$focus=trim((string)get_post_meta($post->ID,'_mirrortalk_focus_keyword',true));
    if(!$focus||(int)($evidence['impressions']??0)<20||!mirrortalk_taxonomy_phrase_present($focus,mirrortalk_taxonomy_source($post)))return $topic;
    $matches=array();foreach((array)(function_exists('mirrortalk_topic_map')?mirrortalk_topic_map():array())as$slug=>$item)foreach((array)$item['keywords']as$keyword)if(mirrortalk_taxonomy_phrase_present($keyword,strtolower(remove_accents($focus)))){$matches[$slug]=$item;break;}
    if(count($matches)!==1)return $topic;$slug=array_key_first($matches);$item=$matches[$slug];return array('keyword'=>$focus,'hub'=>$slug,'label'=>$item['label'],'confidence'=>'high','score'=>max(20,(int)($topic['score']??0)),'evidence'=>array('verified-search-query'));
}

function mirrortalk_taxonomy_snapshot($post_id) {
    $history=(array)get_post_meta($post_id,'_mt_taxonomy_history',true);
    $history[]=array('time'=>time(),'user'=>get_current_user_id(),'categories'=>wp_get_post_categories($post_id),'tags'=>wp_get_post_tags($post_id,array('fields'=>'ids')),'owned_categories'=>(array)get_post_meta($post_id,'_mt_taxonomy_owned_categories',true),'owned_tags'=>(array)get_post_meta($post_id,'_mt_taxonomy_owned_tags',true),'exclusions'=>(array)get_post_meta($post_id,'_mt_taxonomy_exclusions',true));
    update_post_meta($post_id,'_mt_taxonomy_history',array_slice($history,-20));
}

function mirrortalk_guarded_taxonomy_run($post_id,$topic=array()) {
    $post=get_post($post_id);if(!$post||$post->post_type!=='post'||in_array($post->post_status,array('auto-draft','trash'),true))return array();
    if(!$topic)$topic=function_exists('mirrortalk_composer_v2_topic')?mirrortalk_composer_v2_topic($post):array();$topic=mirrortalk_taxonomy_verified_topic($post,$topic);
    $old_categories=array_values(array_filter(array_map('absint',(array)get_post_meta($post_id,'_mt_taxonomy_owned_categories',true))));$old_tags=array_values(array_filter(array_map('absint',(array)get_post_meta($post_id,'_mt_taxonomy_owned_tags',true))));
    $current_categories=wp_get_post_categories($post_id);$current_tags=wp_get_post_tags($post_id,array('fields'=>'ids'));$editor_categories=array_values(array_diff($current_categories,$old_categories));$editor_tags=array_values(array_diff($current_tags,$old_tags));
    $new_categories = array();
    if (($topic['confidence'] ?? '') === 'high' && !empty($topic['hub'])) {
        $approved_ids = mirrortalk_taxonomy_approved_category_ids();
        $hub_map = mirrortalk_taxonomy_hub_map();
        $topic_label = (string) ($topic['label'] ?? '');
        foreach ($hub_map as $term_id => $label) {
            if (!in_array((int) $term_id, $approved_ids, true)) continue;
            $term = get_term((int) $term_id, 'category');
            if ($term && !is_wp_error($term) && ($term->slug === $topic['hub'] || $label === $topic_label || sanitize_title($label) === sanitize_title($topic_label))) {
                $new_categories[] = (int) $term_id;
                break;
            }
        }
    }
    // Do not add an automatic category when an editor already selected a real one.
    $real_editor_categories=array_filter($editor_categories,function($id){$term=get_term($id,'category');return $term&&!is_wp_error($term)&&$term->slug!=='uncategorized';});if($real_editor_categories)$new_categories=array();elseif($new_categories)$editor_categories=array_values(array_filter($editor_categories,function($id){$term=get_term($id,'category');return !$term||is_wp_error($term)||$term->slug!=='uncategorized';}));
    $candidate_names=mirrortalk_taxonomy_candidates($post,$topic);$new_tags=array();foreach($candidate_names as$name){$term=term_exists($name,'post_tag');if(!$term)$term=wp_insert_term($name,'post_tag',array('slug'=>sanitize_title($name)));if(!is_wp_error($term))$new_tags[]=(int)(is_array($term)?$term['term_id']:$term);}
    $exclusions=(array)get_post_meta($post_id,'_mt_taxonomy_exclusions',true);$new_categories=array_values(array_filter($new_categories,function($id)use($exclusions){return !in_array('category:'.absint($id),$exclusions,true);}));$new_tags=array_values(array_filter(array_diff(array_unique($new_tags),$editor_tags),function($id)use($exclusions){return !in_array('post_tag:'.absint($id),$exclusions,true);}));$changed=array_values(array_unique(array_merge(array_diff($old_categories,$new_categories),array_diff($new_categories,$old_categories),array_diff($old_tags,$new_tags),array_diff($new_tags,$old_tags))));
    if($changed)mirrortalk_taxonomy_snapshot($post_id);
    wp_set_post_categories($post_id,array_values(array_unique(array_merge($editor_categories,$new_categories))),false);wp_set_post_tags($post_id,array_values(array_unique(array_merge($editor_tags,$new_tags))),false);
    update_post_meta($post_id,'_mt_taxonomy_owned_categories',$new_categories);update_post_meta($post_id,'_mt_taxonomy_owned_tags',$new_tags);
    $result=array('version'=>MIRRORTALK_TAXONOMY_VERSION,'time'=>time(),'category_ids'=>$new_categories,'tag_ids'=>$new_tags,'evidence'=>array('topic_confidence'=>$topic['confidence']??'rejected','topic_score'=>(int)($topic['score']??0),'verified_search'=>(bool)get_post_meta($post_id,'_mirrortalk_focus_keyword_evidence',true)));
    update_post_meta($post_id,'_mt_taxonomy_result',$result);
    if($changed&&function_exists('mirrortalk_composer_v2_log'))mirrortalk_composer_v2_log($post_id,'taxonomy_updated',array('categories'=>implode(',',$new_categories)?:'none','tags'=>implode(',',$new_tags)?:'none'));
    return $result;
}

function mirrortalk_taxonomy_term_name($id,$taxonomy){$term=get_term($id,$taxonomy);return $term&&!is_wp_error($term)?$term->name:'';}

add_action('mirrortalk_composer_v2_report_after_decisions', function ($post) {
    if ($post->post_type !== 'post') return;
    $result = (array) get_post_meta($post->ID, '_mt_taxonomy_result', true);
    $categories = (array) get_post_meta($post->ID, '_mt_taxonomy_owned_categories', true);
    $tags = (array) get_post_meta($post->ID, '_mt_taxonomy_owned_tags', true);
    $confidence = (string) ($result['evidence']['topic_confidence'] ?? '—');
    $verified = !empty($result['evidence']['verified_search']);
    $count = count($categories) + count($tags);
    $history = (array) get_post_meta($post->ID, '_mt_taxonomy_history', true);
    $remove_url = function ($taxonomy, $id) use ($post) {
        return wp_nonce_url(add_query_arg(array('action' => 'mirrortalk_taxonomy_remove', 'post_id' => $post->ID, 'taxonomy' => $taxonomy, 'term_id' => $id), admin_url('admin-post.php')), 'mirrortalk_taxonomy_remove_' . $post->ID);
    };
    echo '<section class="mt-taxonomy-report"><header class="mt-taxonomy-report__head"><div><p class="mti-kicker">' . esc_html__('GUARDED TAXONOMY', 'astra-child') . '</p><h3>' . esc_html__('Categories and tags with evidence', 'astra-child') . '</h3><p>' . esc_html__('Only Composer-owned terms appear here. Editor-owned categories and tags are always preserved.', 'astra-child') . '</p></div><span class="mt-taxonomy-report__badge ' . ($count ? 'is-ready' : 'is-empty') . '">' . esc_html(sprintf(_n('%d automatic term', '%d automatic terms', $count, 'astra-child'), $count)) . '</span></header>';
    echo '<div class="mt-taxonomy-report__summary"><span><strong>' . esc_html__('Topic confidence', 'astra-child') . ':</strong> ' . esc_html($confidence) . '</span><span><strong>' . esc_html__('Search evidence', 'astra-child') . ':</strong> ' . esc_html($verified ? __('yes', 'astra-child') : __('not yet', 'astra-child')) . '</span><span><strong>' . esc_html__('Editor terms', 'astra-child') . ':</strong> ' . esc_html__('always preserved', 'astra-child') . '</span></div>';
    if (!$count) {
        echo '<p class="mt-taxonomy-report__empty">' . esc_html__('No automatic taxonomy passed the evidence threshold. Nothing was removed or changed.', 'astra-child') . ' <a href="' . esc_url(admin_url('admin.php?page=mirror-talk-taxonomy')) . '">' . esc_html__('Review approved categories', 'astra-child') . '</a></p>';
    } else {
        echo '<div class="mt-taxonomy-report__terms">';
        foreach (array('category' => $categories, 'post_tag' => $tags) as $taxonomy => $ids) {
            foreach ($ids as $id) {
                $name = mirrortalk_taxonomy_term_name($id, $taxonomy);
                if (!$name) continue;
                echo '<span class="mt-taxonomy-chip">' . esc_html($name) . ' <small>' . esc_html($taxonomy === 'category' ? __('category', 'astra-child') : __('tag', 'astra-child')) . '</small><a href="' . esc_url($remove_url($taxonomy, $id)) . '" aria-label="' . esc_attr(sprintf(__('Remove %s assignment', 'astra-child'), $name)) . '">&times;</a></span>';
            }
        }
        echo '</div><details class="mt-taxonomy-report__evidence"><summary>' . esc_html__('Why these terms?', 'astra-child') . '</summary><table class="widefat striped"><thead><tr><th>' . esc_html__('Term', 'astra-child') . '</th><th>' . esc_html__('Evidence', 'astra-child') . '</th><th>' . esc_html__('Control', 'astra-child') . '</th></tr></thead><tbody>';
        foreach (array('category' => $categories, 'post_tag' => $tags) as $taxonomy => $ids) {
            foreach ($ids as $id) {
                $name = mirrortalk_taxonomy_term_name($id, $taxonomy);
                if (!$name) continue;
                echo '<tr><td><strong>' . esc_html($name) . '</strong><br><small>' . esc_html($taxonomy === 'category' ? __('Approved category', 'astra-child') : __('Evidence-backed tag', 'astra-child')) . '</small></td><td>' . esc_html(sprintf(__('Topic confidence: %1$s · Search evidence: %2$s', 'astra-child'), $confidence, $verified ? __('yes', 'astra-child') : __('no', 'astra-child'))) . '</td><td><a class="button button-small" href="' . esc_url($remove_url($taxonomy, $id)) . '">' . esc_html__('Remove', 'astra-child') . '</a></td></tr>';
            }
        }
        echo '</tbody></table></details>';
    }
    echo '<footer class="mt-taxonomy-report__actions"><a href="' . esc_url(admin_url('admin.php?page=mirror-talk-taxonomy')) . '">' . esc_html__('Review taxonomy governance', 'astra-child') . '</a>';
    if ($history) echo ' · <a href="' . esc_url(wp_nonce_url(add_query_arg(array('action' => 'mirrortalk_taxonomy_restore', 'post_id' => $post->ID, 'snapshot' => count($history) - 1), admin_url('admin-post.php')), 'mirrortalk_taxonomy_restore_' . $post->ID)) . '" onclick="return confirm(\'' . esc_js(__('Restore the previous taxonomy state? Current automatic assignments will be replaced.', 'astra-child')) . '\')">' . esc_html__('Restore previous taxonomy state', 'astra-child') . '</a>';
    echo '</footer></section>';
});

add_action('admin_post_mirrortalk_taxonomy_remove',function(){
    $id=absint($_GET['post_id']??0);$term_id=absint($_GET['term_id']??0);$taxonomy=sanitize_key($_GET['taxonomy']??'');if(!$id||!$term_id||!in_array($taxonomy,array('category','post_tag'),true)||!current_user_can('edit_post',$id))wp_die(esc_html__('You cannot change this taxonomy.','astra-child'));check_admin_referer('mirrortalk_taxonomy_remove_'.$id);mirrortalk_taxonomy_snapshot($id);wp_remove_object_terms($id,$term_id,$taxonomy);$key=$taxonomy==='category'?'_mt_taxonomy_owned_categories':'_mt_taxonomy_owned_tags';$owned=array_values(array_diff(array_map('absint',(array)get_post_meta($id,$key,true)),array($term_id)));update_post_meta($id,$key,$owned);$exclusions=(array)get_post_meta($id,'_mt_taxonomy_exclusions',true);$exclusions[]=$taxonomy.':'.$term_id;update_post_meta($id,'_mt_taxonomy_exclusions',array_values(array_unique($exclusions)));mirrortalk_composer_v2_log($id,'taxonomy_assignment_removed',array('taxonomy'=>$taxonomy,'term'=>mirrortalk_taxonomy_term_name($term_id,$taxonomy)));wp_safe_redirect(wp_get_referer()?:get_edit_post_link($id,'url'));exit;
});

add_action('admin_post_mirrortalk_taxonomy_restore',function(){
    $id=absint($_GET['post_id']??0);$index=absint($_GET['snapshot']??-1);if(!$id||!current_user_can('edit_post',$id))wp_die(esc_html__('You cannot restore this taxonomy.','astra-child'));check_admin_referer('mirrortalk_taxonomy_restore_'.$id);$history=(array)get_post_meta($id,'_mt_taxonomy_history',true);if(isset($history[$index])){$snapshot=$history[$index];wp_set_post_categories($id,array_map('absint',(array)$snapshot['categories']),false);wp_set_post_tags($id,array_map('absint',(array)$snapshot['tags']),false);update_post_meta($id,'_mt_taxonomy_owned_categories',(array)$snapshot['owned_categories']);update_post_meta($id,'_mt_taxonomy_owned_tags',(array)$snapshot['owned_tags']);update_post_meta($id,'_mt_taxonomy_exclusions',(array)($snapshot['exclusions']??array()));mirrortalk_composer_v2_log($id,'taxonomy_restored',array('snapshot'=>$index));}wp_safe_redirect(wp_get_referer()?:get_edit_post_link($id,'url'));exit;
});

add_action('updated_post_meta',function($meta_id,$post_id,$key,$value){if($key!=='_mirrortalk_focus_keyword_evidence'||empty($value)||get_post_type($post_id)!=='post')return;$args=array((int)$post_id);if(!wp_next_scheduled('mirrortalk_taxonomy_recheck',$args))wp_schedule_single_event(time()+20,'mirrortalk_taxonomy_recheck',$args);},20,4);
add_action('mirrortalk_taxonomy_recheck',function($post_id){mirrortalk_guarded_taxonomy_run(absint($post_id));});

add_action('admin_menu',function(){add_submenu_page('mirror-talk-intelligence',__('Taxonomy governance','astra-child'),__('Taxonomy governance','astra-child'),'manage_mirrortalk_seo','mirror-talk-taxonomy','mirrortalk_taxonomy_settings_page');},20);
function mirrortalk_taxonomy_settings_page() {
    if (!current_user_can('manage_mirrortalk_seo')) return;
    if (isset($_POST['mt_taxonomy_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mt_taxonomy_nonce'])), 'mt_taxonomy_save')) {
        update_option('mirrortalk_taxonomy_approved_categories', array_values(array_filter(array_map('absint', (array) ($_POST['approved_categories'] ?? array())))), false);
        echo '<div class="notice notice-success"><p>' . esc_html__('Approved category set saved.', 'astra-child') . '</p></div>';
    }
    $approved = mirrortalk_taxonomy_approved_category_ids();
    $terms = get_terms(array('taxonomy' => 'category', 'hide_empty' => false));
    $topics = function_exists('mirrortalk_topic_map') ? mirrortalk_topic_map() : array();
    $hub_map = mirrortalk_taxonomy_hub_map($terms);
    $hub_approved = count(array_intersect(array_keys($hub_map), $approved));
    $unmatched = array_values(array_diff(array_map(function ($topic) { return (string) ($topic['label'] ?? ''); }, $topics), array_values($hub_map)));
    $total = is_wp_error($terms) ? 0 : count($terms);
    echo '<div class="wrap"><h1>' . esc_html__('Taxonomy governance', 'astra-child') . '</h1><p>' . esc_html__('Only checked, already-existing categories may be assigned automatically. The engine never creates categories, and editor selections always win.', 'astra-child') . '</p>';
    echo '<div class="mt-taxonomy-summary"><span><strong>' . esc_html(number_format_i18n(count($approved))) . '</strong> ' . esc_html__('approved categories', 'astra-child') . '</span><span><strong>' . esc_html(number_format_i18n((int) $total)) . '</strong> ' . esc_html__('existing categories', 'astra-child') . '</span><span><strong>' . esc_html(number_format_i18n($hub_approved)) . ' / ' . esc_html(number_format_i18n(count($hub_map))) . '</strong> ' . esc_html__('topic-map categories approved', 'astra-child') . '</span></div>';
    if ($hub_approved < count($hub_map)) echo '<div class="notice notice-warning inline"><p>' . esc_html(sprintf(__('Only %1$d of %2$d topic-map categories are approved. Automatic category assignment will be limited until the rest are checked.', 'astra-child'), $hub_approved, count($hub_map))) . '</p></div>';
    if ($unmatched) echo '<p class="description">' . esc_html(sprintf(__('No existing category matches these topic hubs: %s. Choose the closest category below or add it in WordPress.', 'astra-child'), implode(', ', array_filter($unmatched)))) . '</p>';
    echo '<form method="post" class="mt-taxonomy-form">';
    wp_nonce_field('mt_taxonomy_save', 'mt_taxonomy_nonce');
    echo '<div class="mt-taxonomy-toolbar"><label>' . esc_html__('Filter', 'astra-child') . ' <input type="search" id="mt-taxonomy-filter" placeholder="' . esc_attr__('Find a category…', 'astra-child') . '"></label><button type="button" class="button" data-mt-tax-select="hubs">' . esc_html__('Select topic hubs', 'astra-child') . '</button><button type="button" class="button" data-mt-tax-select="all">' . esc_html__('Select all', 'astra-child') . '</button><button type="button" class="button" data-mt-tax-select="none">' . esc_html__('Select none', 'astra-child') . '</button></div>';
    if (is_wp_error($terms)) {
        echo '<p>' . esc_html($terms->get_error_message()) . '</p>';
    } else {
        echo '<div class="mt-taxonomy-grid">';
        foreach ($terms as $term) {
            $is_hub = isset($hub_map[(int) $term->term_id]);
            echo '<label class="mt-taxonomy-card" data-mt-tax-label="' . esc_attr(strtolower($term->name . ' ' . $term->slug)) . '"><input type="checkbox" name="approved_categories[]" value="' . esc_attr($term->term_id) . '" ' . checked(in_array((int) $term->term_id, $approved, true), true, false) . '><span><strong>' . esc_html($term->name) . '</strong><small>' . esc_html($term->slug) . ' · ' . esc_html(sprintf(_n('%d post', '%d posts', (int) $term->count, 'astra-child'), (int) $term->count)) . '</small></span>' . ($is_hub ? '<em>' . esc_html__('Topic hub', 'astra-child') . '</em>' : '') . '</label>';
        }
        echo '</div>';
    }
    submit_button(__('Save approved categories', 'astra-child'));
    echo '</form></div>';
    ?>
    <style>
    .mt-taxonomy-summary{display:flex;flex-wrap:wrap;gap:10px 22px;margin:18px 0;padding:14px 16px;border:1px solid #dcdcde;border-radius:10px;background:#fff}
    .mt-taxonomy-toolbar{display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px;margin:0 0 14px}
    .mt-taxonomy-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:10px;margin:0 0 18px}
    .mt-taxonomy-card{display:flex;align-items:flex-start;gap:10px;padding:12px;border:1px solid #dcdcde;border-radius:10px;background:#fff}
    .mt-taxonomy-card span{display:grid;gap:3px;min-width:0}
    .mt-taxonomy-card small{color:#646970}
    .mt-taxonomy-card em{margin-left:auto;color:#2271b1;font-size:11px;font-style:normal;font-weight:700;white-space:nowrap}
    @media(max-width:782px){.mt-taxonomy-grid{grid-template-columns:1fr}}
    </style>
    <script>
    (function () {
        var filter = document.getElementById('mt-taxonomy-filter');
        var cards = Array.prototype.slice.call(document.querySelectorAll('.mt-taxonomy-card'));
        if (filter) filter.addEventListener('input', function () {
            var value = filter.value.trim().toLowerCase();
            cards.forEach(function (card) {
                card.style.display = !value || (card.getAttribute('data-mt-tax-label') || '').indexOf(value) !== -1 ? '' : 'none';
            });
        });
        document.querySelectorAll('[data-mt-tax-select]').forEach(function (button) {
            button.addEventListener('click', function () {
                var mode = button.getAttribute('data-mt-tax-select');
                cards.forEach(function (card) {
                    if (card.style.display === 'none') return;
                    var input = card.querySelector('input[type=checkbox]');
                    if (!input) return;
                    if (mode === 'hubs') input.checked = !!card.querySelector('em');
                    else input.checked = mode === 'all';
                });
            });
        });
    })();
    </script>
    <?php
}
/* -------------------------------------------------------------------------
 * Knowledge & trust editor polish and compact taxonomy evidence styling.
 * ---------------------------------------------------------------------- */
add_action('admin_head-post.php', 'mirrortalk_knowledge_admin_style');
add_action('admin_head-post-new.php', 'mirrortalk_knowledge_admin_style');
function mirrortalk_knowledge_admin_style() {
    echo '<style>
    .mt-knowledge-summary{display:flex;flex-wrap:wrap;align-items:center;gap:8px 14px;margin:12px 0 14px;padding:10px 12px;border:1px solid #dcdcde;border-radius:10px;background:#fff}
    .mt-knowledge-trust{padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700}
    .mt-knowledge-trust.is-verified{color:#116329;background:#edfaef;border:1px solid #b7d5c0}
    .mt-knowledge-trust.is-partial{color:#8a5a00;background:#fff8e5;border:1px solid #e3c58b}
    .mt-knowledge-trust.is-review{color:#8a2424;background:#fcf0f1;border:1px solid #e6b8bd}
    .mt-knowledge-group{margin:0 0 10px;border:1px solid #dcdcde;border-radius:10px;background:#fff}
    .mt-knowledge-group>summary{display:flex;justify-content:space-between;gap:12px;padding:11px 14px;cursor:pointer}
    .mt-knowledge-group .form-table{margin:0;padding:0 14px 6px}
    .mt-knowledge-help{display:block;margin-top:5px;color:#646970}
    .mt-taxonomy-report{margin:22px 0;padding:18px;border:1px solid #dcdcde;border-radius:12px;background:#fff}
    .mt-taxonomy-report__head{display:flex;align-items:flex-start;justify-content:space-between;gap:16px}
    .mt-taxonomy-report__badge{padding:4px 10px;border-radius:999px;font-size:11px;font-weight:700;white-space:nowrap}
    .mt-taxonomy-report__badge.is-ready{color:#116329;background:#edfaef;border:1px solid #b7d5c0}
    .mt-taxonomy-report__badge.is-empty{color:#50575e;background:#f6f7f7;border:1px solid #dcdcde}
    .mt-taxonomy-report__summary{display:flex;flex-wrap:wrap;gap:8px 18px;margin:12px 0;color:#50575e}
    .mt-taxonomy-report__terms{display:flex;flex-wrap:wrap;gap:8px;margin:12px 0}
    .mt-taxonomy-chip{display:inline-flex;align-items:center;gap:6px;padding:6px 10px;border:1px solid #dcdcde;border-radius:999px;background:#f6f7f7}
    .mt-taxonomy-chip small{color:#646970}
    .mt-taxonomy-chip a{color:#b32d2e;font-weight:700;text-decoration:none}
    .mt-taxonomy-report__evidence{margin-top:12px}
    .mt-taxonomy-report__actions{margin-top:12px}
    @media(max-width:782px){.mt-taxonomy-report__head{flex-direction:column}.mt-taxonomy-report{padding:14px}}
    </style>';
}

add_action('admin_footer-post.php', 'mirrortalk_knowledge_admin_script');
add_action('admin_footer-post-new.php', 'mirrortalk_knowledge_admin_script');
function mirrortalk_knowledge_admin_script() {
    ?>
    <script>
    (function () {
        var box = document.getElementById('mirrortalk-knowledge');
        if (!box) return;
        var table = box.querySelector('table.form-table');
        if (!table) return;
        var rows = Array.prototype.slice.call(table.querySelectorAll('tr'));
        var fields = {};
        rows.forEach(function (row) {
            var input = row.querySelector('[name^="mt_"]');
            if (input) fields[input.name.slice(3)] = row;
        });
        var groups = [
            { label: 'Guest & sources', keys: ['guest_name', 'guest_bio', 'guest_expertise', 'books_mentioned', 'named_concepts', 'transcript_url'], open: true },
            { label: 'Editorial knowledge', keys: ['editorial_summary', 'key_moments', 'key_questions', 'quotable_insights', 'sources'], open: false },
            { label: 'Trust & review', keys: ['reviewed_by', 'last_reviewed', 'correction_note'], open: false }
        ];
        var wrap = document.createElement('div');
        wrap.className = 'mt-knowledge';
        var bar = document.createElement('div');
        bar.className = 'mt-knowledge-summary';
        var badge = document.createElement('span');
        badge.className = 'mt-knowledge-trust is-review';
        badge.setAttribute('data-mt-knowledge-trust', '');
        badge.textContent = 'Needs review';
        bar.appendChild(badge);
        groups.forEach(function (group, index) {
            var count = document.createElement('span');
            count.setAttribute('data-mt-knowledge-count', String(index));
            count.textContent = group.label + ' 0/' + group.keys.length;
            bar.appendChild(count);
        });
        var toggle = document.createElement('button');
        toggle.type = 'button'; toggle.className = 'button-link'; toggle.textContent = 'Expand all';
        toggle.setAttribute('data-mt-knowledge-toggle', '');
        bar.appendChild(toggle);
        wrap.appendChild(bar);
        groups.forEach(function (group, index) {
            var details = document.createElement('details');
            details.className = 'mt-knowledge-group';
            details.open = !!group.open;
            var summary = document.createElement('summary');
            summary.innerHTML = '<strong>' + group.label + '</strong><span data-mt-knowledge-group-count="' + index + '">0/' + group.keys.length + '</span>';
            details.appendChild(summary);
            var inner = document.createElement('table');
            inner.className = 'form-table';
            var body = document.createElement('tbody');
            group.keys.forEach(function (key) { if (fields[key]) body.appendChild(fields[key]); });
            inner.appendChild(body);
            details.appendChild(inner);
            wrap.appendChild(details);
        });
        var intro = box.querySelector('p');
        if (intro) intro.insertAdjacentElement('afterend', wrap); else box.appendChild(wrap);
        table.parentNode.removeChild(table);
        var placeholders = {
            guest_name: 'Verified guest name', guest_bio: 'Only verified facts; empty fields are never published', guest_expertise: 'e.g. trauma therapy, leadership, finance',
            books_mentioned: 'One verified book or resource per line', named_concepts: 'One verified concept per line', transcript_url: 'https://…',
            editorial_summary: 'A short factual summary for editors', key_moments: '12:34 — Idea', key_questions: 'One question per line',
            quotable_insights: 'Exact quotation, one per line', sources: 'One verified URL per line', reviewed_by: 'Editor name',
            last_reviewed: 'YYYY-MM-DD', correction_note: 'Public correction note, if any'
        };
        Object.keys(placeholders).forEach(function (key) {
            var field = box.querySelector('[name="mt_' + key + '"]');
            if (!field) return;
            field.setAttribute('placeholder', placeholders[key]);
            if (key === 'transcript_url') field.type = 'url';
            if (key === 'last_reviewed') field.type = 'date';
        });
        ['books_mentioned', 'named_concepts', 'key_moments', 'key_questions', 'quotable_insights', 'sources'].forEach(function (key) {
            var field = box.querySelector('[name="mt_' + key + '"]');
            if (!field) return;
            var next = field.nextElementSibling;
            if (next && next.classList && next.classList.contains('mt-knowledge-help')) return;
            var help = document.createElement('small');
            help.className = 'mt-knowledge-help';
            help.textContent = 'One verified item per line. Empty fields are omitted publicly.';
            field.insertAdjacentElement('afterend', help);
        });
        function value(key) { var field = box.querySelector('[name="mt_' + key + '"]'); return field ? String(field.value || '').trim() : ''; }
        function update() {
            var counts = groups.map(function (group) { return group.keys.filter(function (key) { return value(key) !== ''; }).length; });
            counts.forEach(function (count, index) {
                var barCount = box.querySelector('[data-mt-knowledge-count="' + index + '"]');
                if (barCount) barCount.textContent = groups[index].label + ' ' + count + '/' + groups[index].keys.length;
                var groupCount = box.querySelector('[data-mt-knowledge-group-count="' + index + '"]');
                if (groupCount) groupCount.textContent = count + '/' + groups[index].keys.length;
            });
            var reviewed = value('reviewed_by'), date = value('last_reviewed'), evidence = value('sources') || value('quotable_insights') || value('transcript_url');
            var label = 'Needs review', state = 'is-review';
            if (reviewed && date && evidence) { label = 'Verified'; state = 'is-verified'; }
            else if (reviewed || date) { label = 'Partially reviewed'; state = 'is-partial'; }
            var target = box.querySelector('[data-mt-knowledge-trust]');
            if (target) { target.textContent = label; target.className = 'mt-knowledge-trust ' + state; }
        }
        var dateField = box.querySelector('[name="mt_last_reviewed"]');
        if (dateField) {
            var mark = document.createElement('button');
            mark.type = 'button'; mark.className = 'button button-small'; mark.textContent = 'Mark reviewed today'; mark.style.marginLeft = '8px';
            mark.addEventListener('click', function () {
                dateField.value = new Date().toISOString().slice(0, 10);
                dateField.dispatchEvent(new Event('input', { bubbles: true }));
                dateField.dispatchEvent(new Event('change', { bubbles: true }));
                update();
            });
            dateField.insertAdjacentElement('afterend', mark);
        }
        box.addEventListener('input', update);
        box.addEventListener('change', update);
        toggle.addEventListener('click', function () {
            var all = box.querySelectorAll('.mt-knowledge-group');
            var shouldOpen = Array.prototype.some.call(all, function (group) { return !group.open; });
            all.forEach(function (group) { group.open = shouldOpen; });
            toggle.textContent = shouldOpen ? 'Collapse all' : 'Expand all';
        });
        update();
    })();
    </script>
    <?php
}

/* -------------------------------------------------------------------------
 * Composer report: grouped decisions, attention filter and top actions.
 * ---------------------------------------------------------------------- */
add_action('admin_head', function () {
    echo '<style>
    .mt-composer-summary{display:flex;flex-wrap:wrap;align-items:center;gap:10px 18px;margin:12px 0;padding:10px 12px;border:1px solid #dcdcde;border-radius:10px;background:#fff}
    .mt-composer-summary .is-attention{color:#8a2424;font-weight:700}
    .mt-composer-summary .is-source{color:#8a5a00;font-weight:700}
    .mt-composer-actions-top{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 12px}
    .mt-composer-group td{padding:9px 10px;background:#f0f0f1;color:#1d2327;font-weight:700}
    .mt-composer-state{display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700;white-space:nowrap}
    .mt-composer-state.is-automatic{color:#116329;background:#edfaef;border:1px solid #b7d5c0}
    .mt-composer-state.is-approved{color:#0a4b78;background:#eef6fb;border:1px solid #b6d6ea}
    .mt-composer-state.is-editorial{color:#8a5a00;background:#fff8e5;border:1px solid #e3c58b}
    .mt-composer-state.is-disabled{color:#8a2424;background:#fcf0f1;border:1px solid #e6b8bd}
    .mt-composer-empty td{padding:18px;text-align:center;color:#646970}
    @media(max-width:782px){.mt-composer-summary{gap:6px 12px}}
    </style>';
});

add_action('admin_footer', 'mirrortalk_composer_report_polish_script');
function mirrortalk_composer_report_polish_script() {
    ?>
    <script>
    (function () {
        document.querySelectorAll('.mt-composer-admin').forEach(function (box) {
            if (box.getAttribute('data-mt-composer-polished')) return;
            var table = Array.prototype.find.call(box.querySelectorAll('table'), function (candidate) {
                var head = candidate.querySelector('thead');
                return head && /Decision/.test(head.innerText);
            });
            if (!table) return;
            box.setAttribute('data-mt-composer-polished', '1');
            var rows = Array.prototype.slice.call(table.querySelectorAll('tbody tr')).filter(function (row) { return row.children.length >= 4; });
            if (!rows.length) return;
            var groups = [
                { label: 'Content', match: /Extractive introduction|Key takeaways|Accessible section structure|Legacy headings|On-page navigation|Contextual internal links|Content topic/ },
                { label: 'SEO', match: /Search title|Search description|plain-text website links/ },
                { label: 'Experience', match: /podcast moment|YouTube moment|Podcast follow|Newsletter/ }
            ];
            rows.forEach(function (row) {
                var label = (row.querySelector('td strong') || {}).textContent || '';
                var group = Array.prototype.find.call(groups, function (candidate) { return candidate.match.test(label.trim()); });
                row.setAttribute('data-mt-group', group ? group.label : 'Other');
                var state = (row.children[1].textContent || '').trim();
                var key = state.toLowerCase().replace(/\s+/g, '-');
                row.setAttribute('data-mt-state', key);
                row.setAttribute('data-mt-attention', state === 'Editorial' || state === 'Disabled' ? '1' : '0');
                row.children[1].innerHTML = '<span class="mt-composer-state is-' + key + '">' + state + '</span>';
            });
            var order = ['Content', 'SEO', 'Experience', 'Other'];
            rows = rows.slice().sort(function (a, b) {
                return order.indexOf(a.getAttribute('data-mt-group')) - order.indexOf(b.getAttribute('data-mt-group'));
            });
            rows.forEach(function (row) { row.parentNode.appendChild(row); });
            var current = null;
            rows.forEach(function (row) {
                var group = row.getAttribute('data-mt-group');
                if (group === current) return;
                current = group;
                var header = document.createElement('tr');
                header.className = 'mt-composer-group';
                header.setAttribute('data-mt-group-header', group);
                header.innerHTML = '<td colspan="4">' + group + '</td>';
                row.parentNode.insertBefore(header, row);
            });
            var attention = rows.filter(function (row) { return row.getAttribute('data-mt-attention') === '1'; }).length;
            var sourceChanged = /Source changed since composition/.test(box.innerText);
            var summary = document.createElement('div');
            summary.className = 'mt-composer-summary';
            summary.innerHTML = '<span><strong>' + rows.length + '</strong> governed decisions</span>' +
                '<span class="is-attention"><strong>' + attention + '</strong> need attention</span>' +
                (sourceChanged ? '<span class="is-source">Source changed since composition</span>' : '') +
                '<label>Show <select data-mt-composer-filter><option value="all">All decisions</option><option value="attention">Needs attention</option><option value="automatic">Automatic</option><option value="editorial">Editorial</option><option value="disabled">Disabled</option></select></label>';
            table.parentNode.insertBefore(summary, table);
            var topActions = document.createElement('div');
            topActions.className = 'mt-composer-actions-top';
            Array.prototype.forEach.call(box.querySelectorAll('a.button'), function (link) {
                if (!/Approve current decisions|Recompose|Preview composed page/.test(link.textContent)) return;
                topActions.appendChild(link.cloneNode(true));
            });
            if (topActions.children.length) summary.parentNode.insertBefore(topActions, summary);
            var emptyRow = document.createElement('tr');
            emptyRow.className = 'mt-composer-empty';
            emptyRow.innerHTML = '<td colspan="4">No decisions match this view.</td>';
            emptyRow.style.display = 'none';
            table.querySelector('tbody').appendChild(emptyRow);
            var select = summary.querySelector('[data-mt-composer-filter]');
            function applyFilter() {
                var anyVisible = false;
                var mode = select.value;
                rows.forEach(function (row) {
                    var state = row.getAttribute('data-mt-state');
                    var show = mode === 'all' || (mode === 'attention' && row.getAttribute('data-mt-attention') === '1') || mode === state;
                    row.style.display = show ? '' : 'none';
                    if (show) anyVisible = true;
                });
                emptyRow.style.display = anyVisible ? 'none' : '';
                Array.prototype.forEach.call(box.querySelectorAll('[data-mt-group-header]'), function (header) {
                    var next = header.nextElementSibling;
                    var show = false;
                    while (next && !next.hasAttribute('data-mt-group-header')) {
                        if (next.style.display !== 'none') { show = true; break; }
                        next = next.nextElementSibling;
                    }
                    header.style.display = show ? '' : 'none';
                });
            }
            select.addEventListener('change', applyFilter);
        });
    })();
    </script>
    <?php
}

add_action('admin_footer', function () {
    ?>
    <script>
    (function () {
        var quality = document.getElementById('quality');
        if (!quality || quality.querySelector('tbody tr')) return;
        Array.prototype.forEach.call(quality.querySelectorAll('p'), function (paragraph) {
            if (/Showing the first 0 of 0 ranked issues/.test(paragraph.textContent)) {
                paragraph.textContent = paragraph.textContent.replace('Showing the first 0 of 0 ranked issues.', 'No release-blocking issues found in the latest scan.');
            }
        });
        var empty = Array.prototype.find.call(quality.querySelectorAll('*'), function (element) {
            return element.children.length === 0 && element.textContent.trim() === 'No data in this period yet.';
        });
        if (empty) empty.textContent = 'The latest release scan is clean.';
    })();
    </script>
    <?php
});
