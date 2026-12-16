<?php
defined('BASEPATH') or exit('No direct script access allowed');

/** Queue acceptance is distinct from provider acceptance. Legacy sent records stay sent. */
function siba_leads_intro_sms_tracking($lead): array
{
    $row=(array)$lead;$queueId=(int)($row['siba_intro_sms_queue_id']??0);
    $sent=(string)($row['siba_intro_sms_sent_at']??'');
    if(!$queueId)return ['status'=>($sent!==''&&$sent!=='0000-00-00 00:00:00')?'sent':'new','queue_id'=>0,'sent_at'=>$sent];
    $CI=&get_instance();$table=db_prefix().'siba_sms_queue';
    $item=$CI->db->table_exists($table)?$CI->db->where('id',$queueId)->get($table)->row():null;
    if(!$item)return ['status'=>'unknown','queue_id'=>$queueId,'sent_at'=>''];
    return ['status'=>(string)$item->status,'queue_id'=>$queueId,'sent_at'=>$item->status==='sent'?(string)$item->sent_at:''];
}

/** Queue row and lead reference commit together, before any provider request. */
function siba_leads_intro_sms_enqueue(int $leadId,array $agent,string $phone,string $trigger,?int $callId): int
{
    $CI=&get_instance();$db=$CI->db;$leads=db_prefix().'leads';
    if(!$db->field_exists('siba_intro_sms_queue_id',$leads)||!$db->table_exists(db_prefix().'siba_sms_queue'))throw new RuntimeException('intro_sms_schema_missing');
    $db->trans_begin();
    try{
        $lead=$db->query('SELECT id,siba_intro_sms_queue_id,siba_intro_sms_sent_at FROM `'.$leads.'` WHERE id=? FOR UPDATE',[$leadId])->row();
        if(!$lead)throw new RuntimeException('intro_sms_lead_missing');
        $queueId=(int)($lead->siba_intro_sms_queue_id??0);
        $legacySent=(string)($lead->siba_intro_sms_sent_at??'');
        if(!$queueId&&($legacySent===''||$legacySent==='0000-00-00 00:00:00')){
            $queueId=(int)$CI->siba_sms_manager->enqueue(['send_type'=>'pattern','pattern_key'=>SIBA_LEADS_SMS_PATTERN_AGENT_INTRO,'phone'=>$phone,
                'params'=>siba_sms_merge_pattern_params(SIBA_LEADS_SMS_PATTERN_AGENT_INTRO,['agent_name'=>$agent['agent_name'],'agent_phone'=>$agent['agent_phone'],'agent_extension'=>$agent['agent_extension']])]);
            if(!$queueId)throw new RuntimeException('intro_sms_enqueue_failed');
            if(!$db->where('id',$leadId)->update($leads,[
                'siba_intro_sms_queue_id'=>$queueId,'siba_intro_sms_sent_by'=>(int)$agent['id'],
                'siba_intro_sms_trigger'=>$trigger,'siba_intro_sms_call_id'=>$callId,
                'siba_intro_sms_pending_call_id'=>null,
            ]))throw new RuntimeException('intro_sms_link_failed');
        }
        if(!$db->trans_status()||!$db->trans_commit())throw new RuntimeException('intro_sms_commit_failed');
        return $queueId;
    }catch(Throwable $e){$db->trans_rollback();throw $e;}
}

function siba_leads_intro_sms_queue_result($lead): array
{
    $tracking=siba_leads_intro_sms_tracking($lead);$state=$tracking['status'];
    $sent=$state==='sent';$queued=in_array($state,['pending','processing'],true);
    $messages=['sent'=>'siba_leads_intro_sms_sent_success','pending'=>'siba_leads_intro_sms_queued',
        'processing'=>'siba_leads_intro_sms_processing','unknown'=>'siba_leads_intro_sms_unknown'];
    return ['success'=>$sent||$queued,'already_sent'=>$sent,'queued'=>$queued,'status'=>$state,'queue_id'=>$tracking['queue_id'],
        'sent_at'=>$tracking['sent_at'],'message'=>_l($messages[$state]??'siba_leads_intro_sms_send_failed')];
}

/** A queue worker can update the lead only after persisting provider acceptance. */
function siba_leads_intro_sms_queue_changed($queueId,$status): void
{
    if($status!=='sent')return;
    $CI=&get_instance();$table=db_prefix().'leads';
    if(!$CI->db->field_exists('siba_intro_sms_queue_id',$table))return;
    $item=$CI->db->where('id',(int)$queueId)->where('status','sent')->get(db_prefix().'siba_sms_queue')->row();
    if(!$item||$item->pattern_key!==SIBA_LEADS_SMS_PATTERN_AGENT_INTRO)return;
    $CI->db->where('siba_intro_sms_queue_id',(int)$queueId)->update($table,['siba_intro_sms_sent_at'=>$item->sent_at,'siba_intro_sms_pending_call_id'=>null]);
}
