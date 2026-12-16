<?php

defined('BASEPATH') or exit('No direct script access allowed');
require_once __DIR__.'/siba_leads_intro_sms_queue_helper.php';

if (!defined('SIBA_LEADS_SMS_PATTERN_AGENT_INTRO')) {
    define('SIBA_LEADS_SMS_PATTERN_AGENT_INTRO', 'siba_leads_agent_intro');
}

/**
 * @return string manual|automated
 */
function siba_leads_intro_sms_mode(): string
{
    $mode = strtolower(trim((string) get_option('siba_sms_lead_intro_mode')));

    return $mode === 'automated' ? 'automated' : 'manual';
}

function siba_leads_intro_sms_is_automated(): bool
{
    return siba_leads_intro_sms_mode() === 'automated';
}

/**
 * @param object|array|null $lead
 */
function siba_leads_intro_sms_is_sent($lead): bool
{
    return $lead !== null && siba_leads_intro_sms_tracking($lead)['status'] === 'sent';
}

/**
 * Resolve staff fields used in the introduction SMS.
 *
 * @return array{id:int,agent_name:string,agent_phone:string,agent_extension:string}|null
 */
function siba_leads_intro_sms_staff_payload(?int $staffId = null, ?string $extension = null): ?array
{
    $CI = &get_instance();
    $table = db_prefix() . 'staff';

    if ($staffId === null || $staffId < 1) {
        $staffId = (int) get_staff_user_id();
    }

    $row = null;
    if ($staffId > 0) {
        $row = $CI->db->select('staffid, firstname, lastname, phonenumber, agent_extension')
            ->where('staffid', $staffId)
            ->get($table)
            ->row_array();
    }

    if (!$row && $extension !== null && $extension !== '') {
        if ($CI->db->field_exists('agent_extension', $table)) {
            $row = $CI->db->select('staffid, firstname, lastname, phonenumber, agent_extension')
                ->where('agent_extension', $extension)
                ->limit(1)
                ->get($table)
                ->row_array();
        }
    }

    if (!$row) {
        return null;
    }

    $name = trim((string) ($row['firstname'] ?? '') . ' ' . (string) ($row['lastname'] ?? ''));
    $phone = trim((string) ($row['phonenumber'] ?? ''));
    $ext = trim((string) ($row['agent_extension'] ?? ''));
    if ($ext === '' && $extension !== null) {
        $ext = trim($extension);
    }

    return [
        'id'              => (int) $row['staffid'],
        'agent_name'      => $name !== '' ? $name : ('#' . (int) $row['staffid']),
        'agent_phone'     => $phone,
        'agent_extension' => $ext,
    ];
}

/**
 * @return object|null
 */
function siba_leads_intro_sms_get_lead(int $leadId)
{
    if ($leadId < 1) {
        return null;
    }

    $CI = &get_instance();
    if (function_exists('siba_leads_ensure_lead_columns')) {
        siba_leads_ensure_lead_columns();
    }

    return $CI->db->where('id', $leadId)->get(db_prefix() . 'leads')->row();
}

/**
 * Prefer primary phone, then phonenumber2.
 */
function siba_leads_intro_sms_lead_phone($lead): string
{
    if (!$lead) {
        return '';
    }

    $phone = trim((string) (is_object($lead) ? ($lead->phonenumber ?? '') : ($lead['phonenumber'] ?? '')));
    if ($phone === '') {
        $phone = trim((string) (is_object($lead) ? ($lead->phonenumber2 ?? '') : ($lead['phonenumber2'] ?? '')));
    }

    if ($phone !== '' && function_exists('siba_sms_normalize_phone')) {
        return (string) siba_sms_normalize_phone($phone);
    }

    return $phone;
}

/**
 * Send the sale-agent introduction SMS for a lead.
 *
 * @param array{
 *   staff_id?:int,
 *   extension?:string,
 *   trigger?:string,
 *   call_id?:int,
 * } $opts
 * @return array{success:bool,message:string,already_sent?:bool,sent_at?:string}
 */
function siba_leads_intro_sms_send(int $leadId, array $opts = []): array
{
    $trigger = (($opts['trigger'] ?? 'manual') === 'auto') ? 'auto' : 'manual';
    $callId = isset($opts['call_id']) ? (int) $opts['call_id'] : null;

    if (!function_exists('siba_sms_send_pattern')) {
        return ['success' => false, 'message' => _l('siba_leads_intro_sms_core_missing')];
    }

    if (!siba_sms_is_pattern_configured(SIBA_LEADS_SMS_PATTERN_AGENT_INTRO)) {
        return ['success' => false, 'message' => _l('siba_leads_intro_sms_pattern_not_configured')];
    }

    $lead = siba_leads_intro_sms_get_lead($leadId);
    if (!$lead) {
        return ['success' => false, 'message' => _l('siba_leads_intro_sms_invalid_lead')];
    }

    if (siba_leads_intro_sms_is_sent($lead)) {
        return siba_leads_intro_sms_queue_result($lead);
    }

    $staffId = isset($opts['staff_id']) ? (int) $opts['staff_id'] : 0;
    $extension = isset($opts['extension']) ? trim((string) $opts['extension']) : null;
    if ($staffId < 1 && !empty($lead->assigned)) {
        $staffId = (int) $lead->assigned;
    }

    $agent = siba_leads_intro_sms_staff_payload($staffId > 0 ? $staffId : null, $extension);
    if (!$agent) {
        return ['success' => false, 'message' => _l('siba_leads_intro_sms_no_agent')];
    }

    if ($agent['agent_phone'] === '' || $agent['agent_extension'] === '') {
        return ['success' => false, 'message' => _l('siba_leads_intro_sms_agent_incomplete')];
    }

    $phone = siba_leads_intro_sms_lead_phone($lead);
    if ($phone === '') {
        return ['success' => false, 'message' => _l('siba_leads_intro_sms_no_lead_phone')];
    }

    $CI = &get_instance();
    $CI->load->library('siba_sms/siba_sms_manager');
    $CI->load->model('siba_sms/siba_sms_model');
    try {
        $queueId=siba_leads_intro_sms_enqueue($leadId,$agent,$phone,$trigger,$callId);
        $item=$queueId?$CI->siba_sms_model->get_queue($queueId):null;
        if($item && $item->status==='failed' && $trigger==='manual') {
            $CI->siba_sms_manager->retry_queue_item($queueId);
        }elseif($item && $item->status==='pending' && (get_option('siba_sms_queue_enabled')==='0'||get_option('siba_sms_queue_try_immediate')!=='0')){
            $CI->siba_sms_manager->process_queue_item($queueId);
        }
        return siba_leads_intro_sms_queue_result(siba_leads_intro_sms_get_lead($leadId));
    } catch (Throwable $e) {
        // Never create another row after a dispatch error: the linked queue is authoritative.
        log_message('error','Introduction SMS operation failed: '.get_class($e));
        $fresh=siba_leads_intro_sms_get_lead($leadId);
        if(!empty($fresh->siba_intro_sms_queue_id))return siba_leads_intro_sms_queue_result($fresh);
        return ['success'=>false,'message'=>_l('siba_leads_intro_sms_send_failed')];
    }
}

/**
 * Process queued automated intro SMS jobs (pending_call_id).
 *
 * @return int number of attempts
 */
function siba_leads_process_pending_intro_sms(int $limit = 20): int
{
    if (!siba_leads_intro_sms_is_automated()) {
        return 0;
    }

    if (!function_exists('siba_sms_send_pattern')) {
        return 0;
    }

    $CI = &get_instance();
    if (function_exists('siba_leads_ensure_lead_columns')) {
        siba_leads_ensure_lead_columns();
    }

    $leadsTable = db_prefix() . 'leads';
    $callsTable = db_prefix() . 'customer_calls';
    if (!$CI->db->field_exists('siba_intro_sms_pending_call_id', $leadsTable)) {
        return 0;
    }
    if (!$CI->db->table_exists($callsTable)) {
        return 0;
    }

    $rows = $CI->db->select('id, siba_intro_sms_pending_call_id, assigned')
        ->where('siba_intro_sms_pending_call_id IS NOT NULL', null, false)
        ->where('siba_intro_sms_pending_call_id >', 0)
        ->group_start()
        ->where('siba_intro_sms_sent_at IS NULL', null, false)
        ->or_where("CAST(siba_intro_sms_sent_at AS CHAR) IN ('','0000-00-00 00:00:00')",null,false)
        ->group_end()
        ->order_by('id', 'ASC')
        ->limit(max(1, $limit))
        ->get($leadsTable)
        ->result_array();

    $attempts = 0;
    foreach ($rows as $row) {
        $attempts++;
        $leadId = (int) $row['id'];
        $callId = (int) $row['siba_intro_sms_pending_call_id'];
        $call = $CI->db->where('id', $callId)->get($callsTable)->row_array();
        if (!$call) {
            $CI->db->where('id', $leadId)->update($leadsTable, ['siba_intro_sms_pending_call_id' => null]);
            continue;
        }

        if ((string) ($call['direction'] ?? '') !== 'outgoing' || (int) ($call['answered'] ?? 0) === 1) {
            $CI->db->where('id', $leadId)->update($leadsTable, ['siba_intro_sms_pending_call_id' => null]);
            continue;
        }

        $extension = trim((string) ($call['agent_extension'] ?? ''));
        $staffId = 0;
        // Prefer the agent who placed the failed call (extension), else lead assignee.
        if ($extension !== '') {
            $agent = siba_leads_intro_sms_staff_payload(null, $extension);
            if ($agent) {
                $staffId = (int) $agent['id'];
            }
        }
        if ($staffId < 1) {
            $staffId = (int) ($row['assigned'] ?? 0);
        }
        $result = siba_leads_intro_sms_send($leadId, [
            'staff_id'  => $staffId,
            'extension' => $extension !== '' ? $extension : null,
            'trigger'   => 'auto',
            'call_id'   => $callId,
        ]);

        if (empty($result['success']) && empty($result['already_sent'])) {
            // Keep pending for a later cron pass unless the pattern/agent data is permanently broken.
            $msg = (string) ($result['message'] ?? '');
            if ($msg === _l('siba_leads_intro_sms_pattern_not_configured')
                || $msg === _l('siba_leads_intro_sms_no_agent')
                || $msg === _l('siba_leads_intro_sms_agent_incomplete')
                || $msg === _l('siba_leads_intro_sms_no_lead_phone')
            ) {
                $CI->db->where('id', $leadId)->update($leadsTable, ['siba_intro_sms_pending_call_id' => null]);
            }
        }
    }

    return $attempts;
}

/**
 * Cron entry: flush automated intro SMS queue.
 */
function siba_leads_cron_auto_intro_sms(): void
{
    if (!function_exists('get_instance')) {
        return;
    }

    $CI = &get_instance();
    if (!isset($CI->app_modules) || !$CI->app_modules->is_active('siba_leads')) {
        return;
    }

    siba_leads_process_pending_intro_sms(30);
}
