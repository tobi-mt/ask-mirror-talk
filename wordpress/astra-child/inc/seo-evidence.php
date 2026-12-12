<?php
/**
 * Evidence, index-quality and readiness governance for Mirror Talk SEO.
 *
 * This layer recommends editorial consolidation but never deletes, redirects,
 * merges or rewrites public content. All stored reports are aggregate evidence.
 */
if (!defined('ABSPATH')) exit;

define('MIRRORTALK_SEO_EVIDENCE_VERSION', '1.1.0');

/** A taxonomy archive must be useful on its own before it consumes crawl/index capacity. */
function mirrortalk_taxonomy_profile($term) {
    if (!$term || is_wp_error($term) || empty($term->term_id)) return array('indexable'=>false, 'reasons'=>array('invalid_term'));
    $manual = (string) get_term_meta($term->term_id, '_mirrortalk_index_control', true);
    $description = trim(wp_strip_all_tags((string) term_description($term->term_id, $term->taxonomy)));
    $minimum_posts = $term->taxonomy === 'post_tag' ? 3 : 2;
    $reasons = array();
    if ((int) $term->count < $minimum_posts) $reasons[] = 'too_few_posts';
    if (str_word_count($description) < 12) $reasons[] = 'missing_editorial_description';
    if (preg_match('/^(?:uncategorized|general|miscellaneous)$/i', trim((string) $term->name))) $reasons[] = 'generic_archive';
    if ($manual === 'noindex') $reasons[] = 'manual_noindex';
    $indexable = !$reasons;
    if ($manual === 'index' && !in_array('generic_archive', $reasons, true)) $indexable = true;
    return array(
        'term_id'=>(int)$term->term_id, 'taxonomy'=>$term->taxonomy, 'name'=>$term->name,
        'count'=>(int)$term->count, 'description_words'=>str_word_count($description),
        'indexable'=>$indexable, 'manual'=>$manual, 'reasons'=>$reasons,
    );
}

function mirrortalk_taxonomy_indexable($term) {
    $profile = mirrortalk_taxonomy_profile($term);
    return !empty($profile['indexable']);
}

function mirrortalk_taxonomy_index_field($term = null) {
    $term_id = is_object($term) ? (int)$term->term_id : 0;
    $value = $term_id ? (string)get_term_meta($term_id,'_mirrortalk_index_control',true) : '';
    wp_nonce_field('mirrortalk_taxonomy_index_control','mirrortalk_taxonomy_index_nonce');
    $control='<select id="mirrortalk-index-control" name="mirrortalk_index_control"><option value="" '.selected($value,'',false).'>'.esc_html__('Automatic quality gate','astra-child').'</option><option value="index" '.selected($value,'index',false).'>'.esc_html__('Index after editorial review','astra-child').'</option><option value="noindex" '.selected($value,'noindex',false).'>'.esc_html__('Keep out of search results','astra-child').'</option></select><p class="description">'.esc_html__('Automatic mode requires a useful description and enough published posts. Manual indexing cannot override generic archive protection.','astra-child').'</p>';
    if ($term_id) echo '<tr class="form-field"><th scope="row"><label for="mirrortalk-index-control">'.esc_html__('Search indexing','astra-child').'</label></th><td>'.$control.'</td></tr>';
    else echo '<div class="form-field"><label for="mirrortalk-index-control">'.esc_html__('Search indexing','astra-child').'</label>'.$control.'</div>';
}
foreach(array('category','post_tag') as $taxonomy) {
    add_action($taxonomy.'_add_form_fields','mirrortalk_taxonomy_index_field');
    add_action($taxonomy.'_edit_form_fields','mirrortalk_taxonomy_index_field');
}
function mirrortalk_save_taxonomy_index_control($term_id) {
    if (!current_user_can('manage_categories') || !isset($_POST['mirrortalk_taxonomy_index_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mirrortalk_taxonomy_index_nonce'])),'mirrortalk_taxonomy_index_control')) return;
    $value=sanitize_key((string)($_POST['mirrortalk_index_control']??''));
    if (!in_array($value,array('index','noindex'),true)) delete_term_meta($term_id,'_mirrortalk_index_control');
    else update_term_meta($term_id,'_mirrortalk_index_control',$value);
    if (function_exists('mirrortalk_flush_discovery_documents')) mirrortalk_flush_discovery_documents();
}
add_action('created_term','mirrortalk_save_taxonomy_index_control',95);
add_action('edited_term','mirrortalk_save_taxonomy_index_control',95);

/** Produce a bounded review queue; this never changes a taxonomy or published post. */
function mirrortalk_index_quality_audit() {
    $terms = get_terms(array('taxonomy'=>array('category','post_tag'), 'hide_empty'=>true));
    $result = array('time'=>time(), 'total'=>0, 'indexable'=>0, 'excluded'=>0, 'review'=>array());
    if (!is_wp_error($terms)) foreach ($terms as $term) {
        $profile = mirrortalk_taxonomy_profile($term); $result['total']++;
        if ($profile['indexable']) $result['indexable']++;
        else { $result['excluded']++; if (count($result['review']) < 200) $result['review'][] = $profile; }
    }
    update_option('mirrortalk_index_quality_latest', $result, false);
    return $result;
}

function mirrortalk_evidence_tokens($value) {
    $stop = array('a','an','and','are','for','from','how','in','of','on','the','to','with','your','mirror','talk');
    $tokens = preg_split('/[^a-z0-9]+/', strtolower(remove_accents(wp_strip_all_tags((string)$value))), -1, PREG_SPLIT_NO_EMPTY);
    return array_values(array_unique(array_diff($tokens, $stop)));
}

/** Title/content overlap is evidence for human review, never an automatic canonical decision. */
function mirrortalk_duplicate_review_queue() {
    $posts = get_posts(array('post_type'=>'post','post_status'=>'publish','numberposts'=>250,'orderby'=>'modified','order'=>'DESC'));
    $profiles = array();
    foreach ($posts as $post) $profiles[] = array('id'=>$post->ID,'title'=>$post->post_title,'tokens'=>mirrortalk_evidence_tokens($post->post_title));
    $search_queries=array();
    foreach((array)get_option('mirrortalk_search_performance',array())as$row){
        $id=url_to_postid((string)($row['page']??''));$query=mirrortalk_page_one_normalize_query($row['query']??'');
        if($id&&$query&&!empty($row['impressions']))$search_queries[$id][$query]=true;
    }
    $queue = array(); $count = count($profiles);
    for ($i=0; $i<$count; $i++) for ($j=$i+1; $j<$count; $j++) {
        $union = array_unique(array_merge($profiles[$i]['tokens'], $profiles[$j]['tokens']));
        if (count($union) < 4) continue;
        $overlap = count(array_intersect($profiles[$i]['tokens'], $profiles[$j]['tokens'])) / count($union);
        if ($overlap < .58) continue;
        $left=(array)($search_queries[$profiles[$i]['id']]??array());$right=(array)($search_queries[$profiles[$j]['id']]??array());
        $shared=array_keys(array_intersect_key($left,$right));$needs_review=!empty($shared);
        $queue[] = array('score'=>round($overlap,3),'primary_candidate'=>$profiles[$i]['id'],'comparison'=>$profiles[$j]['id'],'shared_queries'=>array_slice($shared,0,10),'requires_review'=>$needs_review,'recommendation'=>$needs_review?'editorial_review_only':'distinct_intent_no_shared_query');
    }
    // Identical titles across the full catalogue are always review candidates,
    // even when Search Console has not yet observed a shared query.
    $all_ids = get_posts(array('post_type'=>'post','post_status'=>'publish','numberposts'=>1000,'orderby'=>'ID','order'=>'ASC','fields'=>'ids'));
    $title_groups = array();
    foreach ($all_ids as $id) {
        $key = function_exists('mirrortalk_serp_title_key') ? mirrortalk_serp_title_key(get_the_title($id)) : '';
        if ($key !== '' && strlen($key) >= 12) $title_groups[$key][] = $id;
    }
    foreach ($title_groups as $ids) {
        if (count($ids) < 2) continue;
        $primary = (int) $ids[0];
        foreach (array_slice($ids, 1) as $comparison) {
            $queue[] = array('score'=>1.0,'primary_candidate'=>$primary,'comparison'=>(int)$comparison,'shared_queries'=>array(),'requires_review'=>true,'recommendation'=>'editorial_review_only','reason'=>'identical_title');
        }
    }
    $seen = array(); $unique = array();
    foreach ($queue as $row) {
        $pair = (int) $row['primary_candidate'] . '-' . (int) $row['comparison'];
        if (isset($seen[$pair])) continue;
        $seen[$pair] = true; $unique[] = $row;
    }
    $queue = $unique;
    usort($queue, function($a,$b){ return $b['score'] <=> $a['score']; });
    $queue = array_slice($queue,0,100);
    update_option('mirrortalk_duplicate_review_queue', array('time'=>time(),'items'=>$queue), false);
    return $queue;
}

function mirrortalk_evidence_search_period($start, $end) {
    $out = array('clicks'=>0,'impressions'=>0,'nonbrand_clicks'=>0,'nonbrand_impressions'=>0,'top10'=>array());
    foreach ((array)get_option('mirrortalk_search_performance',array()) as $row) {
        $date=(string)($row['date']??''); if ($date<$start || $date>=$end) continue;
        $clicks=max(0,(int)($row['clicks']??0)); $impressions=max(0,(int)($row['impressions']??0));
        $out['clicks']+=$clicks; $out['impressions']+=$impressions;
        $query=strtolower((string)($row['query']??'')); $brand=(bool)preg_match('/mirror\s*talk|mirrortalk|tobi\s*ojekunle/i',$query);
        if (!$brand) { $out['nonbrand_clicks']+=$clicks; $out['nonbrand_impressions']+=$impressions; }
        if (!$brand && (float)($row['position']??100)<=10 && $impressions>0) $out['top10'][$query]=true;
    }
    $out['top10_queries']=count($out['top10']); unset($out['top10']);
    $out['ctr']=$out['impressions'] ? $out['clicks']/$out['impressions'] : 0;
    return $out;
}

function mirrortalk_organic_listen_conversions($days=90) {
    global $wpdb; $table=mirrortalk_intelligence_table();
    $start=gmdate('Y-m-d H:i:s',time()-absint($days)*DAY_IN_SECONDS);
    $hosts="referrer_host REGEXP '(^|\\.)(google|bing|yahoo|duckduckgo|ecosia)\\.'";
    $visits=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE occurred_at >= %s AND event_name='site_page_view' AND {$hosts}",$start));
    $listens=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE occurred_at >= %s AND event_name IN ('podcast_engaged','podcast_complete') AND visitor_hash<>'' AND visitor_hash IN (SELECT DISTINCT visitor_hash FROM {$table} WHERE occurred_at >= %s AND event_name='site_page_view' AND {$hosts})",$start,$start));
    return array('organic_visits'=>$visits,'meaningful_listens'=>$listens,'conversion_rate'=>$visits?$listens/$visits:0);
}

/** Field Core Web Vitals gate using the 75th percentile, not misleading averages. */
function mirrortalk_cwv_p75($days=28) {
    global $wpdb; $table=mirrortalk_intelligence_table();
    $start=gmdate('Y-m-d H:i:s',time()-absint($days)*DAY_IN_SECONDS);
    $rows=$wpdb->get_results($wpdb->prepare("SELECT metric, metric_value FROM {$table} WHERE occurred_at >= %s AND event_name='web_vital' AND metric IN ('LCP','INP','CLS') ORDER BY occurred_at DESC LIMIT 5000",$start),ARRAY_A);
    $values=array('LCP'=>array(),'INP'=>array(),'CLS'=>array());
    foreach($rows as $row) if(isset($values[$row['metric']])) $values[$row['metric']][]=(float)$row['metric_value'];
    $limits=array('LCP'=>2500,'INP'=>200,'CLS'=>100); $result=array('samples'=>count($rows),'metrics'=>array(),'passes'=>false);
    foreach($values as $metric=>$items) { sort($items,SORT_NUMERIC); $index=$items?(int)ceil(count($items)*.75)-1:0; $p75=$items?$items[max(0,$index)]:null; $result['metrics'][$metric]=array('p75'=>$p75,'samples'=>count($items),'good'=>$p75!==null&&$p75<=$limits[$metric]); }
    $result['passes']=$result['samples']>=75&&!in_array(false,array_column($result['metrics'],'good'),true);
    return $result;
}

function mirrortalk_seo_evidence_snapshot() {
    $end=gmdate('Y-m-d'); $current_start=gmdate('Y-m-d',time()-90*DAY_IN_SECONDS); $previous_start=gmdate('Y-m-d',time()-180*DAY_IN_SECONDS);
    $current=mirrortalk_evidence_search_period($current_start,$end); $previous=mirrortalk_evidence_search_period($previous_start,$current_start);
    $rows=(array)get_option('mirrortalk_search_performance',array()); $dates=array_values(array_filter(array_column($rows,'date'))); sort($dates);
    $span=$dates ? (int)floor((strtotime(end($dates))-strtotime(reset($dates)))/DAY_IN_SECONDS) : 0;
    $index=mirrortalk_index_quality_audit(); $duplicates=mirrortalk_duplicate_review_queue(); $cwv=mirrortalk_cwv_p75(28);
    $google=(array)get_option('mirrortalk_google_status',array()); $bing=(array)get_option('mirrortalk_bing_status',array());
    $quality=(array)get_option('mirrortalk_quality_guardian',array()); $high=(int)(($quality['counts']??array())['high']??0);
    $gates=array(
        'google_connected'=>!empty($google['connected']), 'bing_connected'=>!empty($bing['connected']),
        'minimum_90_day_evidence'=>$span>=84, 'search_click_growth'=>$previous['clicks']>0&&$current['clicks']>$previous['clicks'],
        'nonbrand_growth'=>$previous['nonbrand_clicks']>0&&$current['nonbrand_clicks']>$previous['nonbrand_clicks'],
        'top10_query_growth'=>$previous['top10_queries']>0&&$current['top10_queries']>$previous['top10_queries'],
        // A fully noindexed thin-taxonomy set is healthy index governance. It
        // must not fail merely because editors correctly chose no archives.
        'curated_taxonomy_index'=>$index['total']===($index['indexable']+$index['excluded']),
        'duplicate_review_operational'=>is_array($duplicates),
        'field_core_web_vitals'=>$cwv['passes'], 'no_high_severity_quality_issues'=>$high===0,
    );
    $actionable_duplicates=count(array_filter($duplicates,function($row){return !empty($row['requires_review']);}));
    $snapshot=array('time'=>time(),'evidence_days'=>$span,'current'=>$current,'previous'=>$previous,'organic_listens'=>mirrortalk_organic_listen_conversions(90),'core_web_vitals'=>$cwv,'index_quality'=>$index,'duplicate_candidates'=>$actionable_duplicates,'duplicate_title_overlaps'=>count($duplicates),'gates'=>$gates,'ready'=>!in_array(false,$gates,true));
    update_option('mirrortalk_seo_evidence_latest',$snapshot,false);
    return $snapshot;
}

function mirrortalk_seo_evidence_archive($period='weekly') {
    $snapshot=mirrortalk_seo_evidence_snapshot(); $key=$period==='monthly'?'mirrortalk_seo_monthly_scorecards':'mirrortalk_seo_weekly_scorecards';
    $history=(array)get_option($key,array());$bucket=$period==='monthly'?gmdate('Y-m') : gmdate('o-\WW');
    $snapshot['period_key']=$bucket;$deduped=array();
    foreach($history as$row){$row_key=(string)($row['period_key']??($period==='monthly'?gmdate('Y-m',(int)($row['time']??0)):gmdate('o-\WW',(int)($row['time']??0))));$deduped[$row_key]=$row;}
    $deduped[$bucket]=$snapshot;$history=array_values($deduped);
    update_option($key,array_slice($history,-($period==='monthly'?36:104)),false);
    return $snapshot;
}
add_action('mirrortalk_weekly_seo_report',function(){mirrortalk_runtime_queue('mirrortalk_seo_evidence_weekly',array(),20);},20);
add_action('mirrortalk_seo_evidence_weekly',function(){mirrortalk_runtime_run('seo_evidence_weekly',function(){return mirrortalk_seo_evidence_archive('weekly');},15*MINUTE_IN_SECONDS);});
add_action('mirrortalk_seo_evidence_refresh',function(){mirrortalk_runtime_run('seo_evidence_refresh','mirrortalk_seo_evidence_snapshot',15*MINUTE_IN_SECONDS);});

function mirrortalk_seo_evidence_schedule() {
    if (!wp_next_scheduled('mirrortalk_seo_evidence_monthly')) wp_schedule_event(time()+2*HOUR_IN_SECONDS,'monthly','mirrortalk_seo_evidence_monthly');
}
add_filter('cron_schedules',function($s){$s['monthly']=array('interval'=>30*DAY_IN_SECONDS,'display'=>__('Every 30 days','astra-child'));return $s;});
add_action('after_switch_theme','mirrortalk_seo_evidence_schedule',60); add_action('admin_init','mirrortalk_seo_evidence_schedule',60);
add_action('mirrortalk_seo_evidence_monthly',function(){mirrortalk_runtime_queue('mirrortalk_seo_evidence_monthly_job');});
add_action('mirrortalk_seo_evidence_monthly_job',function(){mirrortalk_runtime_run('seo_evidence_monthly',function(){return mirrortalk_seo_evidence_archive('monthly');},15*MINUTE_IN_SECONDS);});

/** Build one evidence-backed primary URL per query; never changes canonicals. */
function mirrortalk_query_ownership_map() {
    $groups=array(); foreach(mirrortalk_page_one_aggregate(180) as $row){$q=mirrortalk_page_one_normalize_query($row['query']??'');if($q&&!empty($row['post_id']))$groups[$q][]=$row;}
    $map=array(); foreach($groups as $query=>$rows){usort($rows,function($a,$b){if(($a['clicks']??0)!==($b['clicks']??0))return ($b['clicks']??0)<=>($a['clicks']??0);if(($a['impressions']??0)!==($b['impressions']??0))return ($b['impressions']??0)<=>($a['impressions']??0);return ($a['position']??999)<=>($b['position']??999);});$map[$query]=array('owner'=>(int)$rows[0]['post_id'],'candidates'=>array_values(array_unique(array_map(function($r){return (int)$r['post_id'];},$rows))),'evidence'=>array('clicks'=>(int)$rows[0]['clicks'],'impressions'=>(int)$rows[0]['impressions'],'position'=>round((float)$rows[0]['position'],2)),'decision'=>'review_before_canonical_change');}
    update_option('mirrortalk_query_ownership_map',array('time'=>time(),'queries'=>$map),false);return $map;
}

/** Classify the catalogue into review queues without changing visibility. */
function mirrortalk_content_portfolio_audit() {
    $ids=get_posts(array('post_type'=>mirrortalk_seo_public_post_types(),'post_status'=>'publish','numberposts'=>1000,'orderby'=>'modified','order'=>'DESC','fields'=>'ids'));$out=array('priority'=>array(),'enrich'=>array(),'review_noindex'=>array(),'review_consolidation'=>array());
    $duplicate=(array)(((array)get_option('mirrortalk_duplicate_review_queue',array()))['items']??array());$duplicate_ids=array();foreach($duplicate as $r){$duplicate_ids[]=(int)($r['primary_candidate']??0);$duplicate_ids[]=(int)($r['comparison']??0);}
    foreach($ids as $id){$plain=trim(wp_strip_all_tags(strip_shortcodes((string)get_post_field('post_content',$id))));$words=str_word_count($plain);$profile=function_exists('mirrortalk_knowledge_profile')?mirrortalk_knowledge_profile($id):array();if(in_array($id,$duplicate_ids,true))$bucket='review_consolidation';elseif($words<180&&!get_post_meta($id,'_mirrortalk_meta_description',true))$bucket='review_noindex';elseif($words<650||empty($profile['questions'])||empty($profile['sources']))$bucket='enrich';else$bucket='priority';$out[$bucket][]=array('post_id'=>(int)$id,'url'=>get_permalink($id),'words'=>$words,'recommendation_only'=>true);}
    $result=array('time'=>time(),'checked'=>count($ids),'bounded_limit'=>1000,'counts'=>array_map('count',$out),'items'=>array_map(function($v){return array_slice($v,0,200);},$out));update_option('mirrortalk_content_portfolio_audit',$result,false);return $result;
}

function mirrortalk_private_key_detected($value,$path='') {
    if(!is_array($value))return false;$blocked='/visitor_hash|remote_addr|email|private_reflection|question_text|form_submission|subscriber/i';foreach($value as $key=>$child){$next=$path.'.'.$key;if(preg_match($blocked,(string)$key))return $next;if(is_array($child)&&($found=mirrortalk_private_key_detected($child,$next)))return $found;}return false;
}

/** Private operational alerts for stale data, jobs, crawl signals and privacy. */
function mirrortalk_seo_operational_health() {
    $now=time();$alerts=array();$google=(array)get_option('mirrortalk_google_status',array());$bing=(array)get_option('mirrortalk_bing_status',array());$indexnow=(array)get_option('mirrortalk_indexnow_last',array());
    foreach(array('google'=>$google,'bing'=>$bing) as $name=>$status){if(empty($status['connected']))$alerts[]=array('severity'=>'high','code'=>$name.'_not_connected');elseif(empty($status['last_sync'])||$status['last_sync']<$now-7*DAY_IN_SECONDS)$alerts[]=array('severity'=>'high','code'=>$name.'_search_data_stale');if(!empty($status['error']))$alerts[]=array('severity'=>'high','code'=>$name.'_connector_error');}
    if(!empty($indexnow['status'])&&((int)$indexnow['status']>=300||!is_numeric($indexnow['status'])))$alerts[]=array('severity'=>'medium','code'=>'indexnow_failed');
    foreach(array('mirrortalk_weekly_seo_report','mirrortalk_seo_evidence_monthly','mirrortalk_quality_guardian_daily') as $hook)if(!wp_next_scheduled($hook))$alerts[]=array('severity'=>'high','code'=>$hook.'_unscheduled');
    foreach(array_slice((array)get_option('mirrortalk_runtime_log',array()),-20) as $row)if(($row['status']??'')==='failed'&&($row['time']??0)>$now-7*DAY_IN_SECONDS)$alerts[]=array('severity'=>'high','code'=>'runtime_failure','job'=>$row['job']??'');
    $latest=(array)get_option('mirrortalk_index_quality_latest',array());$previous=(array)get_option('mirrortalk_sitemap_count_baseline',array());$count=(int)($latest['indexable']??0);if(!empty($previous['count'])&&abs($count-(int)$previous['count'])>max(25,(int)ceil($previous['count']*.15)))$alerts[]=array('severity'=>'medium','code'=>'sitemap_count_shift');update_option('mirrortalk_sitemap_count_baseline',array('time'=>$now,'count'=>$count),false);
    $graph=function_exists('mirrortalk_knowledge_graph')?mirrortalk_knowledge_graph():array();if($found=mirrortalk_private_key_detected($graph))$alerts[]=array('severity'=>'critical','code'=>'private_key_in_public_graph','path'=>$found);
    $result=array('time'=>$now,'alerts'=>array_slice($alerts,0,100),'healthy'=>!array_filter($alerts,function($a){return in_array($a['severity'],array('critical','high'),true);}));update_option('mirrortalk_seo_operational_health',$result,false);return $result;
}

function mirrortalk_seo_governance_cycle(){mirrortalk_duplicate_review_queue();mirrortalk_query_ownership_map();mirrortalk_content_portfolio_audit();mirrortalk_seo_operational_health();}
add_action('mirrortalk_weekly_seo_report',function(){mirrortalk_runtime_queue('mirrortalk_seo_governance_cycle',array(),40);},40);
add_action('mirrortalk_seo_governance_cycle',function(){mirrortalk_runtime_run('seo_governance','mirrortalk_seo_governance_cycle',20*MINUTE_IN_SECONDS);});

function mirrortalk_seo_evidence_panel() {
    $s=(array)get_option('mirrortalk_seo_evidence_latest',array()); if (!$s) $s=mirrortalk_seo_evidence_snapshot();
    $passed=count(array_filter((array)$s['gates'])); $total=count((array)$s['gates']);
    echo '<section id="seo-evidence" class="mti-panel"><header><div><p class="mti-kicker">PROVEN PERFORMANCE</p><h2>'.esc_html__('SEO evidence and readiness gate','astra-child').'</h2><p>'.esc_html__('A truthful scorecard based on connected search data, index quality and first-party listening outcomes. A crawler visit or installed feature never counts as ranking proof.','astra-child').'</p></div></header>';
    echo '<div class="mti-cards mti-cards--compact"><article><small>'.esc_html__('Evidence window','astra-child').'</small><strong>'.esc_html((int)($s['evidence_days']??0)).'</strong><span>'.esc_html__('days observed','astra-child').'</span></article><article><small>'.esc_html__('Readiness gates','astra-child').'</small><strong>'.esc_html($passed.'/'.$total).'</strong><span>'.esc_html(!empty($s['ready'])?__('proven-performance ready','astra-child'):__('not yet proven','astra-child')).'</span></article><article><small>'.esc_html__('Duplicate candidates','astra-child').'</small><strong>'.esc_html((int)($s['duplicate_candidates']??0)).'</strong><span>'.esc_html__('review only; never auto-merged','astra-child').'</span></article></div><ul>';
    foreach((array)$s['gates'] as $gate=>$ok) echo '<li><strong>'.esc_html($ok?'PASS':'WAIT').'</strong> — '.esc_html(str_replace('_',' ',$gate)).'</li>';
    $health=(array)get_option('mirrortalk_seo_operational_health',array());$portfolio=(array)get_option('mirrortalk_content_portfolio_audit',array());$ownership=(array)get_option('mirrortalk_query_ownership_map',array());
    echo '</ul><h3>'.esc_html__('Governance and alerts','astra-child').'</h3><p>'.esc_html(sprintf(__('%1$d active operational alerts · %2$d query owners · %3$d pages awaiting enrichment.','astra-child'),count((array)($health['alerts']??array())),count((array)($ownership['queries']??array())),(int)(($portfolio['counts']??array())['enrich']??0))).'</p><p class="description">'.esc_html__('Safety: this system never fabricates rankings, backlinks or AI citations and never deletes, redirects, canonicalizes or merges editorial work automatically.','astra-child').'</p></section>';
}
