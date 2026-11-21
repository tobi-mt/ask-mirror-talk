<?php
/** Resilient, observable Intelligence aggregation pipeline. */
if (!defined('ABSPATH')) exit;

define('MIRRORTALK_PIPELINE_VERSION', '2.0.0');

/**
 * Queue the next stage only after the current stage has checkpointed.
 *
 * Scheduling every expensive callback in one cron batch is unsafe: WordPress
 * removes a due single event before invoking it. If an earlier callback then
 * exhausts the worker, later events can disappear without recording a state.
 */
function mirrortalk_pipeline_queue_stage($stage, $delay = 0, $run_id = '') {
    $stage=sanitize_key($stage);
    if(!in_array($stage,array('quality','repairs','recommendations','knowledge'),true))return false;
    if(!$run_id)$run_id=(string)(mirrortalk_pipeline_state()['run_id']??'');
    if(!$run_id)return false;
    $queued=mirrortalk_runtime_queue('mirrortalk_intelligence_'.$stage.'_stage',array($run_id),$delay);
    mirrortalk_runtime_request_dispatch();
    return $queued;
}

function mirrortalk_pipeline_state() {
    return wp_parse_args((array) get_option('mirrortalk_intelligence_pipeline', array()), array(
        'version'=>MIRRORTALK_PIPELINE_VERSION,'requested_at'=>0,'completed_at'=>0,
        'status'=>'waiting','run_id'=>'','stages'=>array(),'message'=>'',
    ));
}

function mirrortalk_pipeline_set_stage($stage, $status, $detail = '', $run_id = '') {
    $state=mirrortalk_pipeline_state();
    if($run_id&&$run_id!==($state['run_id']??''))return false;
    $state['version']=MIRRORTALK_PIPELINE_VERSION;
    $state['stages'][sanitize_key($stage)]=array('status'=>sanitize_key($status),'time'=>time(),'detail'=>substr(sanitize_text_field((string)$detail),0,300));
    $states=wp_list_pluck($state['stages'],'status');
    $required=array('quality','repairs','recommendations','knowledge');
    if(in_array('failed',$states,true))$state['status']='attention';
    else {
        $complete=true;
        foreach($required as $required_stage)if(($state['stages'][$required_stage]['status']??'')!=='complete'){$complete=false;break;}
        if($complete){$state['status']='healthy';$state['completed_at']=time();}
        else $state['status']='running';
    }
    update_option('mirrortalk_intelligence_pipeline',$state,false);
    return true;
}

/** Reject obsolete cron callbacks before they can mutate current state. */
function mirrortalk_pipeline_accept_stage($stage,$run_id,$predecessor='') {
    $state=mirrortalk_pipeline_state();
    if(!$run_id||$run_id!==($state['run_id']??'')||($state['version']??'')!==MIRRORTALK_PIPELINE_VERSION||($state['status']??'')==='healthy')return false;
    if($predecessor&&($state['stages'][$predecessor]['status']??'')!=='complete'){mirrortalk_pipeline_queue_stage($predecessor,0,$run_id);return false;}
    return true;
}

function mirrortalk_pipeline_request($source='scheduled') {
    $current=mirrortalk_pipeline_state();
    if(($current['version']??'')===MIRRORTALK_PIPELINE_VERSION&&in_array($current['status'],array('queued','running'),true)&&(int)($current['requested_at']??0)>time()-30*MINUTE_IN_SECONDS){
        // Coalesce overlapping release, crawler and link-repair requests. The
        // active checkpointed run will refresh every downstream artifact.
        mirrortalk_pipeline_watchdog(true);
        return $current;
    }
    $run_id=wp_generate_uuid4();
    foreach(array('quality','repairs','recommendations','knowledge')as$stage)wp_clear_scheduled_hook('mirrortalk_intelligence_'.$stage.'_stage');
    $state=array('version'=>MIRRORTALK_PIPELINE_VERSION,'run_id'=>$run_id,'requested_at'=>time(),'completed_at'=>0,'status'=>'queued','source'=>sanitize_key($source),'stages'=>array(),'message'=>'');
    update_option('mirrortalk_intelligence_pipeline',$state,false);
    mirrortalk_pipeline_queue_stage('quality',0,$run_id);
    return $state;
}

function mirrortalk_pipeline_run_stage($stage,$callback,$run_id) {
    if(!mirrortalk_pipeline_set_stage($stage,'running','',$run_id))return new WP_Error('obsolete_pipeline_run',__('This pipeline run has been superseded.','astra-child'));
    $result=mirrortalk_runtime_run('intelligence_'.$stage,$callback,20*MINUTE_IN_SECONDS);
    if(is_wp_error($result)){mirrortalk_pipeline_set_stage($stage,'failed',$result->get_error_message(),$run_id);return $result;}
    if (is_array($result) && array_values($result)===$result) $result=array('checked'=>count($result),'counts'=>array('recommendations'=>count($result)));
    $detail=is_array($result)?wp_json_encode(array_intersect_key($result,array_flip(array('checked','remaining','counts')))):'';
    if(!mirrortalk_pipeline_set_stage($stage,'complete',$detail?:__('Artifact refreshed.','astra-child'),$run_id))return new WP_Error('obsolete_pipeline_run',__('This pipeline run was superseded before checkpointing.','astra-child'));
    return $result;
}

add_action('mirrortalk_intelligence_quality_stage',function($run_id=''){
    if(!mirrortalk_pipeline_accept_stage('quality',$run_id))return;
    $result=mirrortalk_pipeline_run_stage('quality',function(){return mirrortalk_quality_scan(true);},$run_id);
    if(!is_wp_error($result))mirrortalk_pipeline_queue_stage('repairs',0,$run_id);
},10,1);
add_action('mirrortalk_intelligence_repairs_stage',function($run_id=''){
    if(!mirrortalk_pipeline_accept_stage('repairs',$run_id,'quality'))return;
    mirrortalk_pipeline_set_stage('repairs','running','',$run_id);
    $result=mirrortalk_runtime_run('intelligence_repairs',function(){
        $content=function_exists('mirrortalk_health_autopilot_batch')?mirrortalk_health_autopilot_batch():array('checked'=>0,'remaining'=>0,'counts'=>array('repaired'=>0));
        $links=function_exists('mirrortalk_seo_cleanup_broken_links')?mirrortalk_seo_cleanup_broken_links():array('checked'=>0,'remaining'=>0,'counts'=>array('repaired'=>0));
        return array('checked'=>(int)($content['checked']??0)+(int)($links['checked']??0),'remaining'=>(int)($content['remaining']??0)+(int)($links['remaining']??0),'counts'=>array('content_repaired'=>(int)($content['counts']['repaired']??0),'links_repaired'=>(int)($links['counts']['repaired']??0),'links_reconciled'=>(int)($links['counts']['resolved']??0)));
    },20*MINUTE_IN_SECONDS);
    if(is_wp_error($result)){mirrortalk_pipeline_set_stage('repairs','failed',$result->get_error_message(),$run_id);return;}
    $remaining=(int)($result['remaining']??0);$detail=wp_json_encode(array_intersect_key((array)$result,array_flip(array('checked','remaining','counts'))));
    mirrortalk_pipeline_set_stage('repairs',$remaining>0?'running':'complete',$detail,$run_id);
    if($remaining===0){
        mirrortalk_quality_scan(true);
        // Refresh the persisted readiness snapshot after Quality has observed
        // the repaired inventory; never leave a cleared gate displaying stale.
        mirrortalk_runtime_queue('mirrortalk_seo_evidence_refresh',array(),0);
        mirrortalk_pipeline_queue_stage('recommendations',0,$run_id);
    }
    else mirrortalk_pipeline_queue_stage('repairs',45,$run_id);
},10,1);
add_action('mirrortalk_intelligence_recommendations_stage',function($run_id=''){
    if(!mirrortalk_pipeline_accept_stage('recommendations',$run_id,'repairs'))return;
    $result=mirrortalk_pipeline_run_stage('recommendations',function(){return mirrortalk_command_recommendations(30,true);},$run_id);
    if(!is_wp_error($result))mirrortalk_pipeline_queue_stage('knowledge',0,$run_id);
},10,1);
add_action('mirrortalk_intelligence_knowledge_stage',function($run_id=''){
    if(!mirrortalk_pipeline_accept_stage('knowledge',$run_id,'recommendations'))return;
    mirrortalk_pipeline_run_stage('knowledge',function(){$graph=mirrortalk_knowledge_graph();$summary=array('time'=>time(),'episodes'=>count($graph['episodes']),'entities'=>count($graph['entities']),'relationships'=>count($graph['relationships']));update_option('mirrortalk_knowledge_graph_summary',$summary,false);set_transient('mirrortalk_knowledge_graph_cache',$graph,12*HOUR_IN_SECONDS);return array('checked'=>$summary['episodes'],'counts'=>array('entities'=>$summary['entities'],'relationships'=>$summary['relationships']));},$run_id);
},10,1);

/** Requeue only missing/failed stages; completed artifacts remain available. */
function mirrortalk_pipeline_watchdog($force=false) {
    if(!$force&&get_transient('mirrortalk_pipeline_watchdog_lock'))return;
    set_transient('mirrortalk_pipeline_watchdog_lock',1,MINUTE_IN_SECONDS);
    $state=mirrortalk_pipeline_state();$requested=(int)($state['requested_at']??0);$run_id=(string)($state['run_id']??'');
    if(!$requested||$state['status']==='healthy')return;
    foreach(array('quality','repairs','recommendations','knowledge') as $index=>$stage){
        $row=(array)($state['stages'][$stage]??array());
        if(($row['status']??'')==='complete')continue;
        // Preserve stage ordering: never start a downstream artifact while its
        // predecessor is incomplete or still inside its execution window.
        if(($row['status']??'')==='running'&&(int)($row['time']??0)>time()-20*MINUTE_IN_SECONDS)break;
        $hook='mirrortalk_intelligence_'.$stage.'_stage';$args=array($run_id);$next=wp_next_scheduled($hook,$args);
        // A past-due single event is not proof of runnable work. Replace only
        // that exact stale event so recovery remains bounded and auditable.
        if($next&&$next<time()-5*MINUTE_IN_SECONDS){
            wp_unschedule_event($next,$hook,$args);
            mirrortalk_runtime_record('pipeline_watchdog','recovered',$stage.' stale event');
            $next=false;
        }
        if(!$next)mirrortalk_pipeline_queue_stage($stage,0,$run_id);
        elseif($next<=time())mirrortalk_runtime_request_dispatch();
        break;
    }
}
add_action('admin_init','mirrortalk_pipeline_watchdog',95);

function mirrortalk_pipeline_health() {
    global $wpdb;$state=mirrortalk_pipeline_state();$table=function_exists('mirrortalk_intelligence_table')?mirrortalk_intelligence_table():'';
    $table_ok=$table&&$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$table))===$table;
    $last_event=$table_ok?(string)$wpdb->get_var("SELECT MAX(occurred_at) FROM {$table}"):'';$cron=array();
    foreach(array('mirrortalk_intelligence_quality_stage','mirrortalk_intelligence_repairs_stage','mirrortalk_intelligence_recommendations_stage','mirrortalk_intelligence_knowledge_stage','mirrortalk_health_autopilot_continue','mirrortalk_seo_cleanup_broken_links','mirrortalk_seo_cleanup_broken_links_continue') as $hook){$next=wp_next_scheduled($hook);if($next)$cron[$hook]=$next;}
    $quality=(array)get_option('mirrortalk_quality_guardian',array());$high=(int)(($quality['counts']['high']??0));
    $autopilot=(array)get_option('mirrortalk_health_autopilot_last',array());$remaining=(int)($autopilot['remaining']??0);
    return array('state'=>$state,'table_ok'=>$table_ok,'last_event'=>$last_event,'scheduled'=>$cron,'fresh'=>!empty($state['completed_at'])&&(int)$state['completed_at']>time()-DAY_IN_SECONDS,'high'=>$high,'remaining'=>$remaining);
}

function mirrortalk_pipeline_health_panel() {
    $health=mirrortalk_pipeline_health();$state=$health['state'];$unfinished=$health['remaining']>0||$health['high']>0;
    $label=$state['status']==='healthy'&&$health['fresh']&&$health['table_ok']&&!$unfinished?'Healthy':($health['remaining']>0?'Repairing':($health['high']>0?'Attention':ucfirst((string)$state['status'])));
    echo '<section class="mti-panel" id="pipeline"><header><div><p class="mti-kicker">SYSTEM HEALTH</p><h2>'.esc_html__('Intelligence pipeline','astra-child').'</h2><p>'.esc_html__('Collection, aggregation and derived artifacts are monitored independently so one failed stage cannot hide or block the others.','astra-child').'</p></div></header>';
    $pipeline_note=$health['remaining']>0?sprintf(_n('%d document remains in the safe repair queue.','%d documents remain in the safe repair queue.',$health['remaining'],'astra-child'),$health['remaining']):(!empty($state['completed_at'])?sprintf(__('Completed %s','astra-child'),wp_date('j M Y H:i',$state['completed_at'])):__('Awaiting a complete run','astra-child'));
    echo '<div class="mti-cards mti-cards--compact"><article><small>Pipeline</small><strong>'.esc_html($label).'</strong><span>'.esc_html($pipeline_note).'</span></article><article><small>Event storage</small><strong>'.esc_html($health['table_ok']?'Ready':'Attention').'</strong><span>'.esc_html($health['last_event']?sprintf(__('Last event %s UTC','astra-child'),$health['last_event']):__('No event recorded yet','astra-child')).'</span></article><article><small>Recovery</small><strong>'.esc_html($health['scheduled']?'Scheduled':'Standing by').'</strong><span>'.esc_html__('Failed, stale and unfinished work retries without blocking admin requests.','astra-child').'</span></article></div>';
    $rows=array();foreach(array('quality','repairs','recommendations','knowledge') as $stage){$row=(array)($state['stages'][$stage]??array());$rows[]=array('stage'=>ucfirst($stage),'status'=>ucfirst($row['status']??'waiting'),'updated'=>!empty($row['time'])?wp_date('j M Y H:i',$row['time']):'—','detail'=>$row['detail']??'');}
    mirrortalk_intelligence_table_view($rows,array('stage'=>'Stage','status'=>'Status','updated'=>'Updated','detail'=>'Detail'));echo '</section>';
}
