<?php

/**
 * AMI-listener-safe helper (no CodeIgniter / BASEPATH).
 * Marks a lead for automated sale-agent introduction SMS after the first
 * unsuccessful outgoing call finishes.
 *
 * @param mysqli $mysqli
 * @param array  $call
 * @param string $finalStatus
 */
function siba_leads_listener_mark_intro_sms_pending(mysqli $mysqli, array $call, string $finalStatus): void
{
    $prefix = $GLOBALS['customer_calls_db_prefix'] ?? 'tbl';
    $leadId = isset($call['lead_id']) ? (int) $call['lead_id'] : 0;
    $callId = isset($call['id']) ? (int) $call['id'] : 0;
    $direction = (string) ($call['direction'] ?? '');
    $answered = (int) ($call['answered'] ?? 0);

    if ($callId < 1 || $direction !== 'outgoing' || $answered === 1) {
        return;
    }

    if ($finalStatus === 'completed' || $finalStatus === 'answered') {
        return;
    }

    $optRes = $mysqli->query(
        "SELECT value FROM `{$prefix}options` WHERE name = 'siba_sms_lead_intro_mode' LIMIT 1"
    );
    $mode = 'manual';
    if ($optRes) {
        $optRow = $optRes->fetch_assoc();
        if ($optRow) {
            $mode = strtolower(trim((string) ($optRow['value'] ?? 'manual')));
        }
        $optRes->free();
    }
    if ($mode !== 'automated') {
        return;
    }

    $leadsTable = $prefix . 'leads';
    $colRes = $mysqli->query("SHOW COLUMNS FROM `{$leadsTable}` LIKE 'siba_intro_sms_pending_call_id'");
    $hasPending = $colRes && $colRes->num_rows > 0;
    if ($colRes) {
        $colRes->free();
    }
    if (!$hasPending) {
        return;
    }

    if ($leadId < 1) {
        return;
    }

    $priorSql = "SELECT id FROM `{$prefix}customer_calls`
        WHERE lead_id = ?
          AND direction = 'outgoing'
          AND system_status = 'finished'
          AND id <> ?
        ORDER BY id ASC
        LIMIT 1";
    $stmt = $mysqli->prepare($priorSql);
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('ii', $leadId, $callId);
    $stmt->execute();
    $prior = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($prior) {
        return;
    }

    $stmt = $mysqli->prepare(
        "UPDATE `{$leadsTable}`
         SET siba_intro_sms_pending_call_id = ?
         WHERE id = ?
           AND (siba_intro_sms_sent_at IS NULL OR siba_intro_sms_sent_at = '' OR siba_intro_sms_sent_at = '0000-00-00 00:00:00')
           AND (siba_intro_sms_pending_call_id IS NULL OR siba_intro_sms_pending_call_id = 0)"
    );
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('ii', $callId, $leadId);
    $stmt->execute();
    $stmt->close();
}
