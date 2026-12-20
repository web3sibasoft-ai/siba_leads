<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Allowed report tabs (sidebar order).
 *
 * @return string[]
 */
function siba_leads_reports_tabs(): array
{
    return [
        'incoming',
        'sources',
        'failures',
        'conversion',
        'pipeline',
        'stage_time',
        'speed',
        'staff',
        'aging',
        'response',
    ];
}

/**
 * Normalize group-by dimensions from request.
 *
 * @param mixed $raw
 * @return string[] subset of date|assigned|source|status|location|product
 */
function siba_leads_reports_normalize_group_by($raw): array
{
    if (!is_array($raw)) {
        $raw = $raw !== null && $raw !== '' ? [(string) $raw] : [];
    }

    $allowed = ['date', 'assigned', 'source', 'status', 'location', 'product'];
    $out     = [];
    foreach ($raw as $item) {
        $key = strtolower(trim((string) $item));
        if ($key === 'province') {
            $key = 'location';
        }
        if ($key === 'job_group') {
            $key = 'product';
        }
        if (in_array($key, $allowed, true) && !in_array($key, $out, true)) {
            $out[] = $key;
        }
    }

    return $out;
}

/**
 * Normalize a list of positive integer IDs from request (single or array).
 *
 * @param mixed $raw
 * @return int[]
 */
function siba_leads_reports_normalize_id_list($raw): array
{
    if ($raw === null || $raw === '') {
        return [];
    }
    if (!is_array($raw)) {
        $raw = [$raw];
    }

    $out = [];
    foreach ($raw as $item) {
        $id = (int) $item;
        if ($id > 0 && !in_array($id, $out, true)) {
            $out[] = $id;
        }
    }

    return $out;
}

/**
 * Parse GET/POST filters for lead reports (Jalali-aware dates).
 *
 * @param array|object|null $input CI input object or assoc array
 * @return array{
 *   report:string,
 *   assigned:int[],
 *   source:int[],
 *   date_from:string,
 *   date_to:string,
 *   date_from_sql:string,
 *   date_to_sql:string,
 *   date_bucket:string,
 *   group_by:string[]
 * }
 */
function siba_leads_reports_parse_filters($input = null, ?array $allowedTabs = null): array
{
    $CI = &get_instance();
    if ($input === null) {
        $input = $CI->input;
    }

    $get = static function ($key, $default = '') use ($input) {
        if (is_array($input)) {
            return $input[$key] ?? $default;
        }

        return $input->get($key) ?? $default;
    };

    $report = strtolower(trim((string) $get('report', 'incoming')));
    // Backward-compatible aliases from older tabs.
    if ($report === 'registered' || $report === 'analysis') {
        $report = 'incoming';
    }
    $allowedTabs = $allowedTabs ?? siba_leads_reports_tabs();
    if (!in_array($report, $allowedTabs, true)) {
        $report = $allowedTabs[0] ?? 'incoming';
    }

    $dateBucket = strtolower(trim((string) $get('date_bucket', 'day')));
    if (!in_array($dateBucket, ['day', 'week', 'month', 'quarter'], true)) {
        $dateBucket = 'day';
    }

    $dateFromView = trim((string) $get('date_from', ''));
    $dateToView   = trim((string) $get('date_to', ''));

    if (!function_exists('to_sql_date_custom') || !function_exists('to_view_date_custom')) {
        if (function_exists('siba_leads_ensure_jalali_helpers')) {
            siba_leads_ensure_jalali_helpers();
        } else {
            $CI->load->helper('siba_license/siba_license');
        }
    }

    // Always Latinize view values first (query string may contain ۱۴۰۵/…).
    if (function_exists('siba_license_to_latin_digits')) {
        $dateFromView = siba_license_to_latin_digits($dateFromView);
        $dateToView   = siba_license_to_latin_digits($dateToView);
    }

    $dateFromSql = siba_leads_reports_parse_date($dateFromView);
    $dateToSql = siba_leads_reports_parse_date($dateToView);
    $dateError = ($dateFromView !== '' && $dateFromSql === '')
        || ($dateToView !== '' && $dateToSql === '')
        || ($dateFromSql !== '' && $dateToSql !== '' && $dateFromSql > $dateToSql);
    if (function_exists('to_view_date_custom')) {
        $dateFromView = $dateFromSql !== '' ? to_view_date_custom($dateFromSql) : $dateFromView;
        $dateToView = $dateToSql !== '' ? to_view_date_custom($dateToSql) : $dateToView;
    }

    $groupByRaw = is_array($input) ? ($input['group_by'] ?? []) : $input->get('group_by');
    $groupBy    = siba_leads_reports_normalize_group_by($groupByRaw);

    $axis = strtolower(trim((string) $get('axis', '')));
    // Counts only — amount / FX metrics removed from reports UI.
    $metric = 'count';

    // Default weekly buckets for sources chart.
    if ($report === 'sources') {
        if ((string) $get('date_bucket', '') === '') {
            $dateBucket = 'week';
        }
    }

    if ($report === 'conversion') {
        if (!in_array($axis, ['time', 'users'], true)) {
            $axis = in_array('assigned', $groupBy, true) && !in_array('date', $groupBy, true)
                ? 'users'
                : 'time';
        }
        $groupBy = ($axis === 'users') ? ['assigned'] : ['date'];
    } elseif ($report === 'stage_time') {
        // Always one row per pipeline column.
        $axis    = 'status';
        $groupBy = ['status'];
    } elseif ($report === 'pipeline') {
        $axis    = 'status';
        $groupBy = ['status'];
    } elseif ($report === 'speed') {
        if (!in_array($axis, ['time', 'users', 'source'], true)) {
            $axis = 'time';
        }
        if ($axis === 'users') {
            $groupBy = ['assigned'];
        } elseif ($axis === 'source') {
            $groupBy = ['source'];
        } else {
            $groupBy = ['date'];
            $axis    = 'time';
        }
    } elseif ($report === 'staff') {
        $axis    = 'users';
        $groupBy = ['assigned'];
    } elseif ($report === 'aging') {
        $axis    = 'status';
        $groupBy = ['status'];
    } elseif ($report === 'response') {
        if (!in_array($axis, ['time', 'users', 'source'], true)) {
            $axis = 'users';
        }
        if ($axis === 'time') {
            $groupBy = ['date'];
        } elseif ($axis === 'source') {
            $groupBy = ['source'];
        } else {
            $groupBy = ['assigned'];
            $axis    = 'users';
        }
    } elseif ($report === 'sources') {
        if (!in_array($axis, ['time', 'source'], true)) {
            $axis = in_array('source', $groupBy, true) && !in_array('date', $groupBy, true)
                ? 'source'
                : 'time';
        }
        $groupBy = ($axis === 'source') ? ['source'] : ['date', 'source'];
    } elseif ($report === 'failures') {
        // Default weekly buckets for failure reasons chart.
        if ((string) $get('date_bucket', '') === '') {
            $dateBucket = 'week';
        }
        $allowedAxes = ['time', 'reason', 'users', 'status'];
        if (!in_array($axis, $allowedAxes, true)) {
            $axis = 'time';
        }
        if ($axis === 'reason') {
            $groupBy = [];
        } elseif ($axis === 'users') {
            $groupBy = ['assigned'];
        } elseif ($axis === 'status') {
            $groupBy = ['status'];
        } else {
            $groupBy = ['date'];
            $axis    = 'time';
        }
    } else {
        // Incoming stacked chart: time or staff.
        if (!in_array($axis, ['time', 'users'], true)) {
            // Legacy bookmark: location → users.
            if ($axis === 'location' || (in_array('assigned', $groupBy, true) && !in_array('date', $groupBy, true))) {
                $axis = 'users';
            } else {
                $axis = 'time';
            }
        }
        $groupBy = ($axis === 'users') ? ['assigned'] : ['date'];
        if ($axis !== 'users') {
            $axis = 'time';
        }
    }

    $tagNone = false;
    $teams = [];

    return [
        'report'         => $report,
        'assigned'       => siba_leads_reports_normalize_id_list($get('assigned', [])),
        'source'         => siba_leads_reports_normalize_id_list($get('source', [])),
        'tags'           => [],
        'tag_none'       => $tagNone,
        'teams'          => $teams,
        'job_groups'     => siba_leads_reports_normalize_id_list($get('job_groups', [])),
        'org_units'      => siba_leads_reports_normalize_id_list($get('org_units', [])),
        'axis'           => $axis,
        'metric'         => 'count',
        'fx_rate'        => 1.0,
        'date_from'      => $dateFromView,
        'date_to'        => $dateToView,
        'date_from_sql'  => $dateFromSql,
        'date_to_sql'    => $dateToSql,
        'date_error'     => $dateError,
        'date_bucket'    => $dateBucket,
        'group_by'       => $groupBy,
    ];
}

function siba_leads_reports_parse_date(string $value): string
{
    if ($value === '') {
        return '';
    }
    $sql = function_exists('to_sql_date_custom') ? to_sql_date_custom($value) : to_sql_date($value);
    if (!is_string($sql) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $sql, $date)
        || !checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
        return '';
    }
    if (function_exists('to_view_date_custom')
        && preg_match('/^(1[2-5]\d{2})[\/.-](\d{1,2})[\/.-](\d{1,2})$/D', $value, $jalali)
        && to_view_date_custom($sql) !== sprintf('%04d/%02d/%02d', $jalali[1], $jalali[2], $jalali[3])) {
        return '';
    }

    return $sql;
}

/**
 * SQL expression for conversion timestamp.
 */
function siba_leads_reports_sale_date_sql(string $leadsAlias = 'l'): string
{
    $a = $leadsAlias;

    return 'CASE'
        . ' WHEN ' . $a . ".siba_outcome = 'success'"
        . ' AND ' . $a . '.siba_outcome_at IS NOT NULL'
        . ' AND ' . $a . ".siba_outcome_at > '1971-01-01 00:00:00'"
        . ' THEN ' . $a . '.siba_outcome_at'
        . ' WHEN ' . $a . '.date_converted IS NOT NULL'
        . ' AND ' . $a . ".date_converted > '1971-01-01 00:00:00'"
        . ' THEN ' . $a . '.date_converted'
        . ' ELSE NULL END';
}

/**
 * WHERE fragment: lead counts as a sale / conversion.
 * NULL-safe: `col = 'x'` is UNKNOWN when col IS NULL, which breaks NOT(...) open math.
 */
function siba_leads_reports_is_sale_sql(string $leadsAlias = 'l'): string
{
    $a = $leadsAlias;

    return '('
        . 'COALESCE(' . $a . ".siba_outcome, '') = 'success'"
        . ' OR ('
        . $a . '.date_converted IS NOT NULL'
        . ' AND ' . $a . ".date_converted > '1971-01-01 00:00:00')"
        . ')';
}

/**
 * WHERE fragment: failed / lost lead.
 * NULL-safe for siba_outcome (see is_sale_sql).
 */
function siba_leads_reports_is_failed_sql(string $leadsAlias = 'l'): string
{
    $a = $leadsAlias;

    return '(COALESCE(' . $a . '.lost, 0) = 1 OR COALESCE(' . $a . ".siba_outcome, '') = 'failed')";
}

function siba_leads_reports_is_open_sql(string $alias = 'l'): string
{
    return 'NOT ' . siba_leads_reports_is_sale_sql($alias)
        . ' AND NOT ' . siba_leads_reports_is_failed_sql($alias);
}

/**
 * SQL expression for failure event date.
 */
function siba_leads_reports_failure_date_sql(string $leadsAlias = 'l'): string
{
    $a = $leadsAlias;

    return 'CASE'
        . ' WHEN ' . $a . '.siba_outcome_at IS NOT NULL'
        . ' AND ' . $a . ".siba_outcome_at > '1971-01-01 00:00:00'"
        . ' THEN ' . $a . '.siba_outcome_at'
        . ' ELSE ' . $a . '.dateadded END';
}

/**
 * @param string[] $groupBy
 * @param array{status_column?:string} $options
 * @return array{select:string[], group:string[]}
 */
function siba_leads_reports_dimension_sql(
    array $groupBy,
    string $dateExpr,
    string $dateBucket,
    string $leadsAlias = 'l',
    array $options = []
): array
{
    $select = [];
    $labels = [];

    if (in_array('date', $groupBy, true)) {
        if ($dateBucket === 'month') {
            $bucket = 'DATE_FORMAT(' . $dateExpr . ", '%Y-%m')";
        } elseif ($dateBucket === 'week') {
            // Monday start of ISO-like week as Y-m-d key.
            $bucket = 'DATE(DATE_SUB(' . $dateExpr . ', INTERVAL WEEKDAY(' . $dateExpr . ') DAY))';
        } elseif ($dateBucket === 'quarter') {
            // 3-month Gregorian quarter: 2026-Q1
            $bucket = 'CONCAT(YEAR(' . $dateExpr . "), '-Q', QUARTER(" . $dateExpr . '))';
        } else {
            $bucket = 'DATE(' . $dateExpr . ')';
        }
        $select[] = $bucket . ' AS dim_date';
        $labels[] = 'dim_date';
    }

    if (in_array('assigned', $groupBy, true)) {
        $select[] = $leadsAlias . '.assigned AS dim_assigned';
        $labels[] = 'dim_assigned';
    }

    if (in_array('source', $groupBy, true)) {
        $select[] = $leadsAlias . '.source AS dim_source';
        $labels[] = 'dim_source';
    }

    if (in_array('status', $groupBy, true)) {
        // Failures report uses the stage captured at mark-failed time.
        $statusCol = $leadsAlias . '.status';
        if (!empty($options['status_column'])) {
            $statusCol = $leadsAlias . '.' . preg_replace('/[^a-z0-9_]/i', '', (string) $options['status_column']);
        }
        $select[] = $statusCol . ' AS dim_status';
        $labels[] = 'dim_status';
    }

    if (in_array('location', $groupBy, true)) {
        $select[] = $leadsAlias . '.province_id AS dim_location';
        $labels[] = 'dim_location';
    }

    if (in_array('product', $groupBy, true)) {
        $select[] = $leadsAlias . '.job_group_id AS dim_product';
        $labels[] = 'dim_product';
    }

    return [
        'select' => $select,
        // Group by aliases so the query builder does not reparse date expressions.
        'group'  => $labels,
    ];
}

/**
 * Apply shared filters to CI query builder for leads alias `l`.
 */
function siba_leads_reports_apply_common_filters($CI, array $filters, string $dateExpr): void
{
    if (!siba_leads_can_view_all()) {
        $CI->db->where('l.assigned', (int) get_staff_user_id());
    } else {
        $assignedIds = !empty($filters['assigned'])
            ? siba_leads_reports_normalize_id_list($filters['assigned'])
            : [];

        // Team filter → staff IDs (intersect with explicit assigned filter when both set).
        if (!empty($filters['teams']) && function_exists('siba_leads_get_team_member_ids')) {
            $teamStaff = [];
            foreach ((array) $filters['teams'] as $teamKey) {
                $teamStaff = array_merge($teamStaff, siba_leads_get_team_member_ids((string) $teamKey, true));
            }
            $teamStaff = array_values(array_unique(array_map('intval', $teamStaff)));
            if ($teamStaff === []) {
                $CI->db->where('1 = 0', null, false);
            } elseif ($assignedIds !== []) {
                $assignedIds = array_values(array_intersect($assignedIds, $teamStaff));
                if ($assignedIds === []) {
                    $CI->db->where('1 = 0', null, false);
                }
            } else {
                $assignedIds = $teamStaff;
            }
        }

        // Org-unit filter → staff in those units (incl. descendants); intersect with above.
        if (!empty($filters['org_units']) && function_exists('siba_webkit_org_get_unit_members')) {
            $unitStaff = [];
            foreach (siba_leads_reports_normalize_id_list($filters['org_units']) as $unitId) {
                foreach (siba_webkit_org_get_unit_members((int) $unitId, true, true) as $member) {
                    $sid = (int) ($member['staffid'] ?? $member['staff_id'] ?? 0);
                    if ($sid > 0) {
                        $unitStaff[$sid] = $sid;
                    }
                }
            }
            $unitStaff = array_values($unitStaff);
            if ($unitStaff === []) {
                $CI->db->where('1 = 0', null, false);
            } elseif ($assignedIds !== []) {
                $assignedIds = array_values(array_intersect($assignedIds, $unitStaff));
                if ($assignedIds === []) {
                    $CI->db->where('1 = 0', null, false);
                }
            } else {
                $assignedIds = $unitStaff;
            }
        }

        if (count($assignedIds) === 1) {
            $CI->db->where('l.assigned', $assignedIds[0]);
        } elseif ($assignedIds !== []) {
            $CI->db->where_in('l.assigned', $assignedIds);
        }
    }

    if (!empty($filters['source'])) {
        $sourceIds = siba_leads_reports_normalize_id_list($filters['source']);
        if (count($sourceIds) === 1) {
            $CI->db->where('l.source', $sourceIds[0]);
        } elseif ($sourceIds !== []) {
            $CI->db->where_in('l.source', $sourceIds);
        }
    }

    if (!empty($filters['job_groups'])) {
        $jobGroupIds = siba_leads_reports_normalize_id_list($filters['job_groups']);
        if (count($jobGroupIds) === 1) {
            $CI->db->where('l.job_group_id', $jobGroupIds[0]);
        } elseif ($jobGroupIds !== []) {
            $CI->db->where_in('l.job_group_id', $jobGroupIds);
        }
    }

    foreach (siba_leads_reports_date_conditions($CI->db, $filters, $dateExpr) as $condition) {
        $CI->db->where($condition, null, false);
    }

    $taggables = db_prefix() . 'taggables';
    if (!empty($filters['tag_none'])) {
        $CI->db->where(
            'l.id NOT IN (SELECT rel_id FROM ' . $taggables . " WHERE rel_type = 'lead')",
            null,
            false
        );
    } elseif (!empty($filters['tags'])) {
        $tagIds = siba_leads_reports_normalize_id_list($filters['tags']);
        if ($tagIds !== []) {
            $CI->db->where(
                'l.id IN (SELECT rel_id FROM ' . $taggables
                . " WHERE rel_type = 'lead' AND tag_id IN (" . implode(',', array_map('intval', $tagIds)) . '))',
                null,
                false
            );
        }
    }
}

function siba_leads_reports_date_conditions($db, array $filters, string $dateExpr): array
{
    $conditions = [];
    if (!empty($filters['date_from_sql'])) {
        $conditions[] = $dateExpr . ' >= ' . $db->escape($filters['date_from_sql'] . ' 00:00:00');
    }
    if (!empty($filters['date_to_sql'])) {
        $conditions[] = $dateExpr . ' < DATE_ADD(' . $db->escape($filters['date_to_sql']) . ', INTERVAL 1 DAY)';
    }

    return $conditions;
}

/**
 * Human labels for dimension values on a row.
 *
 * @param string $dateBucket day|week|month|quarter
 */
function siba_leads_reports_enrich_row(array $row, array $groupBy, string $dateBucket = 'day'): array
{
    if (in_array('assigned', $groupBy, true)) {
        $aid = (int) ($row['dim_assigned'] ?? 0);
        $row['dim_assigned_label'] = $aid > 0
            ? get_staff_full_name($aid)
            : _l('siba_leads_unassigned');
    }

    if (in_array('source', $groupBy, true)) {
        $sid = (int) ($row['dim_source'] ?? 0);
        if ($sid > 0) {
            $CI = &get_instance();
            $src = $CI->db->select('name')
                ->where('id', $sid)
                ->get(db_prefix() . 'leads_sources')
                ->row();
            $row['dim_source_label'] = $src->name ?? ('#' . $sid);
        } else {
            $row['dim_source_label'] = _l('siba_leads_reports_source_none');
        }
    }

    if (in_array('status', $groupBy, true)) {
        $stid = (int) ($row['dim_status'] ?? 0);
        $lost = (int) ($row['dim_lost'] ?? ($row['lost'] ?? 0));
        if ($lost === 1 || (!empty($row['is_lost_bucket']))) {
            $row['dim_status_label'] = _l('lost_leads');
            $row['dim_status_color'] = '#fc2d42';
        } elseif ($stid > 0) {
            $CI = &get_instance();
            $st = $CI->db->select('name, color')
                ->where('id', $stid)
                ->get(db_prefix() . 'leads_status')
                ->row();
            $row['dim_status_label'] = $st->name ?? ('#' . $stid);
            $row['dim_status_color'] = $st->color ?? '#6b7280';
        } else {
            $row['dim_status_label'] = _l('siba_leads_reports_status_none');
            $row['dim_status_color'] = '#9ca3af';
        }
    }

    if (in_array('location', $groupBy, true)) {
        $pid = (int) ($row['dim_location'] ?? 0);
        if ($pid > 0 && function_exists('siba_leads_get_province_name')) {
            $name = siba_leads_get_province_name($pid);
            $row['dim_location_label'] = $name !== '' ? $name : ('#' . $pid);
        } else {
            $row['dim_location_label'] = _l('siba_leads_reports_location_none');
        }
    }

    if (in_array('product', $groupBy, true)) {
        $jid = (int) ($row['dim_product'] ?? 0);
        if ($jid > 0 && function_exists('siba_leads_get_job_group_name')) {
            $name = siba_leads_get_job_group_name($jid);
            $row['dim_product_label'] = $name !== '' ? $name : ('#' . $jid);
        } else {
            $row['dim_product_label'] = _l('siba_leads_reports_product_none');
        }
    }

    if (in_array('date', $groupBy, true)) {
        $raw = trim((string) ($row['dim_date'] ?? ''));
        $dateBucket = strtolower(trim($dateBucket));
        if ($raw === '') {
            $row['dim_date_label'] = '—';
        } elseif (preg_match('/^\d{4}-Q[1-4]$/i', $raw) || $dateBucket === 'quarter') {
            $row['dim_date_label'] = siba_leads_reports_quarter_label($raw);
        } elseif ($dateBucket === 'week' && preg_match('/^\d{4}-\d{2}-\d{2}/', $raw)) {
            $start = new DateTimeImmutable(substr($raw, 0, 10));
            $row['dim_date_label'] = siba_leads_reports_date_range_label($start, $start->modify('+6 days'));
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}/', $raw)) {
            $row['dim_date_label'] = siba_leads_jalali_date(substr($raw, 0, 10)) ?: $raw;
        } elseif (preg_match('/^\d{4}-\d{2}$/', $raw)) {
            $start = new DateTimeImmutable($raw . '-01');
            $row['dim_date_label'] = siba_leads_reports_date_range_label($start, $start->modify('last day of this month'));
        } else {
            $row['dim_date_label'] = siba_leads_jalali_date($raw) ?: $raw;
        }
    }

    return $row;
}

function siba_leads_reports_date_range_label(DateTimeImmutable $start, DateTimeImmutable $end): string
{
    $from = $start->format('Y-m-d');
    $to = $end->format('Y-m-d');

    return (siba_leads_jalali_date($from) ?: $from) . ' – ' . (siba_leads_jalali_date($to) ?: $to);
}

/**
 * Label for quarter key YYYY-Qn.
 */
function siba_leads_reports_quarter_label(string $key): string
{
    $key = trim($key);
    if (!preg_match('/^(\d{4})-Q([1-4])$/i', $key, $m)) {
        return $key;
    }
    $year = (int) $m[1];
    $q    = (int) $m[2];
    $startMonth = ($q - 1) * 3 + 1;
    $start = sprintf('%04d-%02d-01', $year, $startMonth);
    $endMonth = $startMonth + 2;
    $endDay = (int) date('t', strtotime(sprintf('%04d-%02d-01', $year, $endMonth)));
    $end = sprintf('%04d-%02d-%02d', $year, $endMonth, $endDay);
    $jStart = siba_leads_jalali_date($start);
    $jEnd   = siba_leads_jalali_date($end);
    if ($jStart !== '' && $jEnd !== '') {
        return _l('siba_leads_reports_quarter_range', $q . ' (' . $jStart . ' – ' . $jEnd . ')');
    }

    return _l('siba_leads_reports_quarter_n', (string) $q) . ' ' . $year;
}

/**
 * Registered / incoming leads: stacked open / success / failed by dimension.
 *
 * @return array{rows:array, summary:array}
 */
function siba_leads_reports_registered(array $filters, array $groupBy): array
{
    return siba_leads_reports_analysis($filters, $groupBy);
}

/**
 * Count wins by win date, split by whether registration was inside the full filter range.
 */
function siba_leads_reports_wins_by_date(array $filters, array $groupBy): array
{
    $CI = &get_instance();
    $saleDate = siba_leads_reports_sale_date_sql();
    $bucket = $filters['date_bucket'] ?? 'day';
    // When the main chart stacks sources over time, group the wins by time alone.
    $groupBy = in_array('date', $groupBy, true) ? ['date'] : $groupBy;
    $dims = siba_leads_reports_dimension_sql($groupBy, $saleDate, $bucket);
    $registrationDates = siba_leads_reports_date_conditions($CI->db, $filters, 'l.dateadded');
    $outside = $registrationDates === [] ? '0'
        : 'COUNT(CASE WHEN NOT (' . implode(' AND ', $registrationDates) . ') THEN 1 END)';

    $CI->db->select(array_merge($dims['select'], [
        'COUNT(*) AS won_in_period',
        $outside . ' AS won_from_outside_period',
    ]), false);
    $CI->db->from(db_prefix() . 'leads l');
    $CI->db->where('l.junk', 0);
    $CI->db->where('TIMESTAMPDIFF(SECOND, l.dateadded, ' . $saleDate . ') >= 0', null, false);
    siba_leads_reports_apply_common_filters($CI, $filters, $saleDate);
    if ($dims['group'] !== []) {
        $CI->db->group_by($dims['group']);
        if ($groupBy === ['date']) {
            $CI->db->order_by('dim_date', 'ASC');
        } else {
            $CI->db->order_by('won_in_period', 'DESC')->order_by($dims['group'][0], 'ASC');
        }
    }

    $summary = ['won_from_inside_period' => 0, 'won_from_outside_period' => 0, 'won_in_period' => 0];
    $rows = [];
    foreach ($CI->db->get()->result_array() as $row) {
        $total = (int) $row['won_in_period'];
        $outside = (int) $row['won_from_outside_period'];
        $counts = [
            'won_from_inside_period' => $total - $outside,
            'won_from_outside_period' => $outside,
            'won_in_period' => $total,
        ];
        foreach ($counts as $key => $count) {
            $summary[$key] += $count;
        }
        $rows[] = siba_leads_reports_enrich_row($counts + $row, $groupBy, $bucket);
    }

    return ['summary' => $summary, 'rows' => $rows];
}

/**
 * Failure reasons report.
 *
 * @return array{rows:array, summary:array}
 */
function siba_leads_reports_failures(array $filters, array $groupBy): array
{
    $CI      = &get_instance();
    $leadsT  = db_prefix() . 'leads';
    $reasonT = db_prefix() . 'siba_leads_failure_reasons';
    // Screenshot axis title: «تاریخ ایجاد معامله» → bucket by lead creation date.
    $dateExpr = 'l.dateadded';
    $dims    = siba_leads_reports_dimension_sql(
        $groupBy,
        $dateExpr,
        $filters['date_bucket'] ?? 'week',
        'l',
        [
            // Current status is cleared to 0 on mark-failed; use captured stage.
            'status_column' => 'siba_failed_from_status',
        ]
    );

    $select = $dims['select'];
    $select[] = 'l.siba_failure_reason_id AS reason_id';
    $select[] = 'MAX(r.title) AS reason_title';
    $select[] = 'MAX(r.color) AS reason_color';
    $select[] = 'COUNT(*) AS fail_count';
    $select[] = 'SUM(COALESCE(l.lead_value, 0)) AS lead_value';

    $CI->db->select(implode(', ', $select), false);
    $CI->db->from($leadsT . ' l');
    $CI->db->join($reasonT . ' r', 'r.id = l.siba_failure_reason_id', 'left');
    $CI->db->where('l.junk', 0);
    $CI->db->where('NOT ' . siba_leads_reports_is_sale_sql() . ' AND ' . siba_leads_reports_is_failed_sql(), null, false);
    siba_leads_reports_apply_common_filters($CI, $filters, $dateExpr);

    $groupCols = $dims['group'];
    $groupCols[] = 'l.siba_failure_reason_id';
    $CI->db->group_by($groupCols);

    if (in_array('date', $groupBy, true)) {
        $CI->db->order_by('dim_date', 'ASC');
    } else {
        $CI->db->order_by('fail_count', 'DESC');
    }

    $rows = $CI->db->get()->result_array();
    $total = 0;
    $totalValue = 0.0;
    foreach ($rows as &$row) {
        $row = siba_leads_reports_enrich_row($row, $groupBy, $filters['date_bucket'] ?? 'week');
        if (empty($row['reason_title'])) {
            $row['reason_title'] = _l('siba_leads_reports_reason_unknown');
            $row['reason_color'] = '#9ca3af';
        }
        $row['fail_count'] = (int) ($row['fail_count'] ?? 0);
        $row['lead_value'] = (float) ($row['lead_value'] ?? 0);
        $total += $row['fail_count'];
        $totalValue += $row['lead_value'];
    }
    unset($row);

    return [
        'rows'    => $rows,
        'summary' => [
            'fail_count' => $total,
            'lead_value' => $totalValue,
        ],
    ];
}

/**
 * Shared Highcharts shell (CRM-style full chart pane).
 */
function siba_leads_reports_hc_shell(string $type = 'column', bool $showLegend = true): array
{
    return [
        'chart' => [
            'type'            => $type,
            'height'          => 550,
            'backgroundColor' => 'transparent',
            'spacing'         => [16, 16, 16, 16],
            'style'           => ['fontFamily' => 'Tahoma, Vazirmatn, sans-serif'],
        ],
        'title'    => ['text' => null],
        'subtitle' => ['text' => null],
        'credits'  => ['enabled' => false],
        'exporting'=> ['enabled' => false],
        'legend'   => [
            'enabled'       => $showLegend,
            'align'         => 'center',
            'verticalAlign' => 'bottom',
            'layout'        => 'horizontal',
            'itemStyle'     => ['fontWeight' => 'normal', 'fontSize' => '12px'],
        ],
        'tooltip' => [
            'shared'      => true,
            'useHTML'     => true,
            'borderWidth' => 0,
            'shadow'      => true,
            'backgroundColor' => 'rgba(255,255,255,0.96)',
        ],
        'plotOptions' => [
            'column' => [
                'borderWidth'  => 0,
                'borderRadius' => 3,
                'groupPadding' => 0.12,
                'pointPadding' => 0.08,
            ],
            'bar' => [
                'borderWidth'  => 0,
                'borderRadius' => 3,
            ],
            'pie' => [
                'allowPointSelect' => true,
                'cursor'           => 'pointer',
                'innerSize'        => '52%',
                'dataLabels'       => [
                    'enabled' => true,
                    'format'  => '{point.name}: {point.y}',
                    'style'   => ['fontSize' => '11px', 'fontWeight' => 'normal', 'textOutline' => 'none'],
                ],
                'showInLegend' => true,
            ],
            'series' => [
                'animation' => ['duration' => 450],
            ],
        ],
        'xAxis' => [
            'crosshair'   => true,
            'lineColor'   => '#e5e7eb',
            'tickColor'   => '#e5e7eb',
            'labels'      => [
                'style'        => ['fontSize' => '11px', 'color' => '#6b7280'],
                'autoRotation' => [-35, -45],
            ],
        ],
        'yAxis' => [
            'title'      => ['text' => null],
            'min'        => 0,
            'gridLineColor' => '#f3f4f6',
            'lineWidth'  => 0,
            'labels'     => ['style' => ['fontSize' => '11px', 'color' => '#6b7280']],
            'allowDecimals' => false,
        ],
    ];
}

/**
 * Column series with optional per-point colors.
 *
 * @param float[]|int[] $values
 * @param string[]|null $colors
 */
function siba_leads_reports_hc_column_points(array $values, ?array $colors = null): array
{
    $points = [];
    foreach (array_values($values) as $i => $v) {
        $point = ['y' => is_numeric($v) ? (0 + $v) : 0];
        if (is_array($colors) && isset($colors[$i]) && $colors[$i] !== '') {
            $point['color'] = $colors[$i];
        }
        $points[] = $point;
    }

    return $points;
}

function siba_leads_reports_wins_chart(array $rows): ?array
{
    if ($rows === []) {
        return null;
    }

    $options = siba_leads_reports_hc_shell();
    $options['chart']['height'] = 340;
    $options['tooltip']['useHTML'] = false;
    $options['plotOptions']['column']['stacking'] = 'normal';
    $options['xAxis']['categories'] = array_map(static function (array $row): string {
        return $row['dim_date_label'] ?? $row['dim_assigned_label'] ?? $row['dim_source_label'] ?? _l('siba_leads_reports_won_in_period');
    }, $rows);
    $options['series'] = [
        [
            'name' => _l('siba_leads_reports_won_from_inside_period'),
            'data' => array_column($rows, 'won_from_inside_period'),
            'color' => '#0f766e',
        ],
        [
            'name' => _l('siba_leads_reports_won_from_outside_period'),
            'data' => array_column($rows, 'won_from_outside_period'),
            'color' => '#7c3aed',
        ],
        [
            'name' => _l('siba_leads_reports_won_in_period'),
            'data' => array_column($rows, 'won_in_period'),
            'type' => 'line',
            'color' => '#1d4ed8',
            'marker' => ['enabled' => true],
        ],
    ];

    return $options;
}

/**
 * Build Highcharts options from report rows (CRM-style large pane).
 *
 * @param string   $report
 * @param array    $rows
 * @param string[] $groupBy
 * @param array    $filters optional (metric, axis, …)
 * @return array|null Highcharts.Options
 */
function siba_leads_reports_chart_payload(string $report, array $rows, array $groupBy, array $filters = []): ?array
{
    if ($rows === []) {
        return null;
    }

    $metric = 'count';
    $valueKey = 'lead_count';
    $yTitle   = _l('siba_leads_reports_metric_count');

    $palette = [
        '#7dd3fc', '#4b5563', '#86efac', '#fb923c', '#c084fc',
        '#f472b6', '#facc15', '#14b8a6', '#f87171', '#a5f3fc',
        '#0f766e', '#1d4ed8', '#b45309', '#be123c', '#7c3aed',
    ];

    $labelFor = static function (array $row) use ($groupBy): string {
        $parts = [];
        if (in_array('date', $groupBy, true)) {
            $parts[] = (string) ($row['dim_date_label'] ?? $row['dim_date'] ?? '');
        }
        if (in_array('location', $groupBy, true)) {
            $parts[] = (string) ($row['dim_location_label'] ?? '');
        }
        if (in_array('assigned', $groupBy, true)) {
            $parts[] = (string) ($row['dim_assigned_label'] ?? '');
        }
        if (in_array('source', $groupBy, true)) {
            $parts[] = (string) ($row['dim_source_label'] ?? '');
        }
        if (in_array('status', $groupBy, true)) {
            $parts[] = (string) ($row['dim_status_label'] ?? '');
        }
        if (in_array('product', $groupBy, true)) {
            $parts[] = (string) ($row['dim_product_label'] ?? '');
        }
        $parts = array_values(array_filter($parts, static function ($p) {
            return $p !== '' && $p !== '—';
        }));

        return $parts !== [] ? implode(' · ', $parts) : _l('siba_leads_reports_chart_total');
    };

    $hcPie = static function (array $labels, array $values, array $colors) {
        $data = [];
        foreach ($labels as $i => $name) {
            $data[] = [
                'name'  => (string) $name,
                'y'     => (float) ($values[$i] ?? 0),
                'color' => $colors[$i] ?? '#9ca3af',
            ];
        }
        $opts = siba_leads_reports_hc_shell('pie', true);
        unset($opts['xAxis'], $opts['yAxis']);
        $opts['series'] = [[
            'name' => _l('siba_leads_reports_chart_total'),
            'data' => $data,
        ]];

        return $opts;
    };

    $hcColumns = static function (
        array $categories,
        array $seriesDefs,
        bool $showLegend = true,
        ?array $yAxes = null
    ) {
        $opts = siba_leads_reports_hc_shell('column', $showLegend);
        $opts['xAxis']['categories'] = array_values($categories);
        if ($yAxes !== null) {
            $opts['yAxis'] = $yAxes;
        }
        $opts['series'] = $seriesDefs;

        return $opts;
    };

    if ($report === 'registered' || $report === 'incoming') {
        $categories = [];
        $openData   = [];
        $saleData   = [];
        $failData   = [];

        foreach ($rows as $row) {
            if (in_array('assigned', $groupBy, true)) {
                $cat = (string) ($row['dim_assigned_label'] ?? '');
            } else {
                $cat = (string) ($row['dim_date_label'] ?? $row['dim_date'] ?? '');
            }
            if ($cat === '') {
                $cat = '—';
            }
            $categories[] = $cat;
            $openData[]   = (int) ($row['open_count'] ?? 0);
            $saleData[]   = (int) ($row['sale_count'] ?? 0);
            $failData[]   = (int) ($row['fail_count'] ?? 0);
        }

        // Stack bottom→top: failed (red), success (green), open/current (gold).
        $opts = $hcColumns($categories, [
            [
                'name'  => _l('siba_leads_reports_stack_failed'),
                'data'  => $failData,
                'color' => '#ef4444',
                'stack' => 'status',
            ],
            [
                'name'  => _l('siba_leads_reports_stack_success'),
                'data'  => $saleData,
                'color' => '#22c55e',
                'stack' => 'status',
            ],
            [
                'name'  => _l('siba_leads_reports_stack_open'),
                'data'  => $openData,
                'color' => '#eab308',
                'stack' => 'status',
            ],
        ], true);

        $opts['plotOptions']['column']['stacking'] = 'normal';
        $opts['yAxis']['stackLabels'] = [
            'enabled' => true,
            'style'   => [
                'fontWeight'   => '600',
                'color'        => '#374151',
                'textOutline'  => 'none',
                'fontSize'     => '11px',
            ],
        ];
        $opts['xAxis']['title'] = [
            'text'  => in_array('assigned', $groupBy, true)
                ? _l('leads_dt_assigned')
                : _l('siba_leads_reports_date_axis_title'),
            'style' => ['fontSize' => '12px', 'color' => '#6b7280'],
        ];

        return $opts;
    }

    if ($report === 'sources') {
        $stackLabels = [
            'enabled' => true,
            'style'   => [
                'fontWeight'  => '600',
                'color'       => '#374151',
                'textOutline' => 'none',
                'fontSize'    => '11px',
            ],
        ];

        // Sources × time: stacked columns (one series per acquisition source).
        if (
            in_array('date', $groupBy, true)
            && in_array('source', $groupBy, true)
        ) {
            $categories = [];
            $catIndex   = [];
            $seriesMap  = [];

            foreach ($rows as $row) {
                $cat = (string) ($row['dim_date_label'] ?? $row['dim_date'] ?? '');
                if ($cat === '') {
                    $cat = '—';
                }
                if (!isset($catIndex[$cat])) {
                    $catIndex[$cat] = count($categories);
                    $categories[]   = $cat;
                }

                $src = trim((string) ($row['dim_source_label'] ?? ''));
                if ($src === '' || $src === '—') {
                    $src = _l('siba_leads_reports_source_none');
                }
                if (!isset($seriesMap[$src])) {
                    $seriesMap[$src] = [];
                }
                $idx = $catIndex[$cat];
                $seriesMap[$src][$idx] = ($seriesMap[$src][$idx] ?? 0)
                    + (float) ($row[$valueKey] ?? 0);
            }

            $seriesDefs = [];
            $si = 0;
            foreach ($seriesMap as $name => $vals) {
                $data = [];
                for ($i = 0, $n = count($categories); $i < $n; $i++) {
                    $v = (float) ($vals[$i] ?? 0);
                    $data[] = $metric === 'amount' ? round($v, 0) : (int) $v;
                }
                $seriesDefs[] = [
                    'name'  => $name,
                    'data'  => $data,
                    'color' => $palette[$si % count($palette)],
                    'stack' => 'sources',
                ];
                $si++;
            }

            $opts = $hcColumns($categories, $seriesDefs, true);
            $opts['chart']['height'] = 550;
            $opts['plotOptions']['column']['stacking'] = 'normal';
            $opts['yAxis']['title'] = [
                'text'  => $yTitle,
                'align' => 'high',
                'offset' => 0,
                'rotation' => 0,
                'y' => -10,
                'style' => ['fontSize' => '12px', 'color' => '#6b7280'],
            ];
            $opts['yAxis']['stackLabels'] = $stackLabels;
            $opts['yAxis']['allowDecimals'] = $metric === 'amount';
            $opts['xAxis']['title'] = [
                'text'  => _l('siba_leads_reports_date_axis_title'),
                'style' => ['fontSize' => '12px', 'color' => '#6b7280'],
            ];
            $opts['tooltip'] = [
                'shared' => false,
                'useHTML' => true,
                'headerFormat' => '<span style="font-size:12px">{point.key}</span><br/>',
                'pointFormat'  => '<b>{series.name}</b>: {point.y}<br/>',
            ];
            $opts['legend']['maxHeight'] = 80;

            return $opts;
        }

        // By acquisition source only.
        $labels = [];
        $data   = [];
        $colors = [];
        foreach ($rows as $i => $row) {
            $labels[] = (string) ($row['dim_source_label'] ?? $labelFor($row));
            $v = (float) ($row[$valueKey] ?? 0);
            $data[]   = $metric === 'amount' ? round($v, 0) : (int) $v;
            $colors[] = $palette[$i % count($palette)];
        }

        $opts = $hcColumns($labels, [[
            'name'         => $yTitle,
            'data'         => siba_leads_reports_hc_column_points($data, $colors),
            'colorByPoint' => true,
            'showInLegend' => false,
        ]], false);
        $opts['yAxis']['title'] = [
            'text'  => $yTitle,
            'align' => 'high',
            'offset' => 0,
            'rotation' => 0,
            'y' => -10,
            'style' => ['fontSize' => '12px', 'color' => '#6b7280'],
        ];
        $opts['plotOptions']['column']['dataLabels'] = ['enabled' => true];

        return $opts;
    }

    if ($report === 'failures') {
        $failValueKey = $metric === 'amount' ? 'lead_value' : 'fail_count';

        $stackLabels = [
            'enabled' => true,
            'style'   => [
                'fontWeight' => 'bold',
                'fontSize'   => '12px',
                'color'      => '#111827',
                'textOutline'=> 'none',
            ],
            'formatter' => null,
        ];

        // By reasons only → pie.
        if ($groupBy === [] || (($filters['axis'] ?? '') === 'reason')) {
            $byReason = [];
            foreach ($rows as $row) {
                $title = trim((string) ($row['reason_title'] ?? ''));
                if ($title === '') {
                    $title = _l('siba_leads_reports_reason_unknown');
                }
                $color = trim((string) ($row['reason_color'] ?? ''));
                if ($color === '') {
                    $color = '#9ca3af';
                }
                if (!isset($byReason[$title])) {
                    $byReason[$title] = ['value' => 0.0, 'color' => $color];
                }
                $byReason[$title]['value'] += (float) ($row[$failValueKey] ?? 0);
            }

            $labels = array_keys($byReason);
            $values = [];
            $colors = [];
            foreach ($byReason as $meta) {
                $values[] = $metric === 'amount' ? round($meta['value'], 0) : (int) $meta['value'];
                $colors[] = $meta['color'];
            }

            $opts = $hcPie($labels, $values, $colors);
            $opts['plotOptions']['pie']['dataLabels'] = [
                'enabled' => true,
                'format'  => '{point.name}: {point.y}',
            ];

            return $opts;
        }

        // Stacked columns: category axis × failure reasons.
        $categories = [];
        $catIndex   = [];
        $seriesMap  = [];
        $seriesColor = [];

        foreach ($rows as $row) {
            $cat = $labelFor($row);
            if ($cat === '' || $cat === _l('siba_leads_reports_chart_total')) {
                $cat = '—';
            }
            if (!isset($catIndex[$cat])) {
                $catIndex[$cat] = count($categories);
                $categories[]   = $cat;
            }

            $reason = trim((string) ($row['reason_title'] ?? ''));
            if ($reason === '') {
                $reason = _l('siba_leads_reports_reason_unknown');
            }
            $color = trim((string) ($row['reason_color'] ?? ''));
            if ($color === '') {
                $color = '#9ca3af';
            }
            if (!isset($seriesMap[$reason])) {
                $seriesMap[$reason] = [];
                $seriesColor[$reason] = $color;
            }
            $idx = $catIndex[$cat];
            $seriesMap[$reason][$idx] = ($seriesMap[$reason][$idx] ?? 0)
                + (float) ($row[$failValueKey] ?? 0);
        }

        $seriesDefs = [];
        $si = 0;
        foreach ($seriesMap as $name => $vals) {
            $data = [];
            for ($i = 0, $n = count($categories); $i < $n; $i++) {
                $v = (float) ($vals[$i] ?? 0);
                $data[] = $metric === 'amount' ? round($v, 0) : (int) $v;
            }
            $seriesDefs[] = [
                'name'  => $name,
                'data'  => $data,
                'color' => $seriesColor[$name] ?? $palette[$si % count($palette)],
                'stack' => 'failures',
            ];
            $si++;
        }

        $xTitle = _l('siba_leads_reports_date_axis_title');
        if (in_array('assigned', $groupBy, true)) {
            $xTitle = _l('leads_dt_assigned');
        } elseif (in_array('status', $groupBy, true)) {
            $xTitle = _l('siba_leads_reports_dim_status');
        } elseif (in_array('product', $groupBy, true)) {
            $xTitle = _l('siba_leads_reports_dim_product');
        }

        $opts = $hcColumns($categories, $seriesDefs, true);
        $opts['chart']['height'] = 550;
        $opts['plotOptions']['column']['stacking'] = 'normal';
        $opts['xAxis']['title'] = [
            'text'  => $xTitle,
            'style' => ['fontSize' => '12px', 'color' => '#6b7280'],
        ];
        $opts['yAxis']['title'] = [
            'text'     => $yTitle,
            'align'    => 'high',
            'offset'   => 0,
            'rotation' => 0,
            'y'        => -10,
            'style'    => ['fontSize' => '12px', 'color' => '#6b7280'],
        ];
        $opts['yAxis']['stackLabels'] = [
            'enabled' => true,
            'style'   => [
                'fontWeight'  => 'bold',
                'fontSize'    => '12px',
                'color'       => '#111827',
                'textOutline' => 'none',
            ],
        ];
        $opts['yAxis']['allowDecimals'] = $metric === 'amount';
        $opts['yAxis']['min'] = 0;
        $opts['yAxis']['gridLineColor'] = '#e5e7eb';
        $opts['legend'] = [
            'enabled'       => true,
            'align'         => 'center',
            'verticalAlign' => 'bottom',
            'layout'        => 'horizontal',
            'maxHeight'     => 120,
            'itemStyle'     => ['fontWeight' => 'normal', 'fontSize' => '12px'],
        ];
        $opts['tooltip'] = [
            'shared'      => true,
            'useHTML'     => true,
            'headerFormat'=> '<span style="font-size:12px">{point.key}</span><br/>',
            'pointFormat' => '<span style="color:{point.color}">●</span> {series.name}: <b>{point.y}</b><br/>',
        ];

        return $opts;
    }

    if ($report === 'conversion') {
        $categories = [];
        $rates      = [];
        foreach ($rows as $row) {
            if (in_array('assigned', $groupBy, true)) {
                $cat = (string) ($row['dim_assigned_label'] ?? '');
            } else {
                $cat = (string) ($row['dim_date_label'] ?? $row['dim_date'] ?? '');
            }
            if ($cat === '') {
                $cat = '—';
            }
            $categories[] = $cat;
            $rates[]      = (float) ($row['conversion_rate'] ?? 0);
        }

        $opts = siba_leads_reports_hc_shell('line', false);
        $opts['xAxis']['categories'] = array_values($categories);
        $opts['xAxis']['title'] = [
            'text'  => in_array('assigned', $groupBy, true)
                ? _l('leads_dt_assigned')
                : _l('siba_leads_reports_date_axis_title'),
            'style' => ['fontSize' => '12px', 'color' => '#6b7280'],
        ];
        $opts['yAxis'] = [
            'title' => [
                'text'  => _l('siba_leads_reports_conversion_rate'),
                'style' => ['fontSize' => '12px', 'color' => '#6b7280'],
            ],
            'min'           => 0,
            'gridLineColor' => '#e5e7eb',
            'lineWidth'     => 0,
            'labels'        => [
                'style' => ['fontSize' => '11px', 'color' => '#6b7280'],
            ],
            'allowDecimals' => true,
        ];
        $opts['plotOptions']['line'] = [
            'marker' => [
                'enabled' => true,
                'radius'  => 5,
                'symbol'  => 'circle',
                'fillColor' => '#7dd3fc',
                'lineWidth' => 0,
            ],
            'lineWidth' => 2,
            'color'     => '#7dd3fc',
        ];
        $opts['tooltip']['valueSuffix'] = '%';
        $opts['series'] = [[
            'name'  => _l('siba_leads_reports_conversion_rate'),
            'data'  => $rates,
            'color' => '#7dd3fc',
            'showInLegend' => false,
        ]];

        return $opts;
    }

    if ($report === 'pipeline') {
        $labels = [];
        $data   = [];
        $colors = [];
        foreach ($rows as $i => $row) {
            $labels[] = (string) ($row['dim_status_label'] ?? $labelFor($row));
            $data[]   = (int) ($row['lead_count'] ?? 0);
            $colors[] = !empty($row['dim_status_color'])
                ? $row['dim_status_color']
                : $palette[$i % count($palette)];
        }

        return $hcPie($labels, $data, $colors);
    }

    if ($report === 'speed') {
        $labels = [];
        $avgs   = [];
        foreach ($rows as $row) {
            $labels[] = $labelFor($row);
            $avgs[]   = (float) ($row['avg_days'] ?? 0);
        }

        return $hcColumns($labels, [[
            'name'  => _l('siba_leads_reports_col_avg_days'),
            'data'  => $avgs,
            'color' => '#0369a1',
            'showInLegend' => false,
        ]], false);
    }

    if ($report === 'sales') {
        $labels = [];
        $values = [];
        $counts = [];
        foreach ($rows as $row) {
            $labels[] = $labelFor($row);
            $values[] = (float) ($row['sale_value'] ?? 0);
            $counts[] = (int) ($row['sale_count'] ?? 0);
        }

        return $hcColumns($labels, [
            [
                'name'  => _l('siba_leads_reports_col_sale_value'),
                'data'  => $values,
                'color' => '#047857',
                'yAxis' => 0,
            ],
            [
                'name'  => _l('siba_leads_reports_col_sales'),
                'data'  => $counts,
                'color' => '#1d4ed8',
                'yAxis' => 1,
            ],
        ], true, [
            [
                'title'         => ['text' => null],
                'min'           => 0,
                'gridLineColor' => '#f3f4f6',
                'labels'        => ['style' => ['color' => '#6b7280']],
            ],
            [
                'title'         => ['text' => null],
                'opposite'      => true,
                'min'           => 0,
                'allowDecimals' => false,
                'gridLineWidth' => 0,
                'labels'        => ['style' => ['color' => '#1d4ed8']],
            ],
        ]);
    }

    if ($report === 'analysis') {
        $labels = [];
        $leads  = [];
        $sales  = [];
        $fails  = [];
        foreach ($rows as $row) {
            $labels[] = $labelFor($row);
            $leads[]  = (int) ($row['lead_count'] ?? 0);
            $sales[]  = (int) ($row['sale_count'] ?? 0);
            $fails[]  = (int) ($row['fail_count'] ?? 0);
        }

        return $hcColumns($labels, [
            [
                'name'  => _l('siba_leads_reports_col_leads'),
                'data'  => $leads,
                'color' => '#0f766e',
            ],
            [
                'name'  => _l('siba_leads_reports_col_sales'),
                'data'  => $sales,
                'color' => '#1d4ed8',
            ],
            [
                'name'  => _l('siba_leads_reports_col_failures'),
                'data'  => $fails,
                'color' => '#be123c',
            ],
        ], true);
    }

    if ($report === 'stage_time') {
        $categories = [];
        $avgData    = [];
        $colors     = [];
        foreach ($rows as $row) {
            $categories[] = (string) ($row['status_name'] ?? $row['dim_status_label'] ?? '—');
            $avgData[]    = (float) ($row['avg_days'] ?? 0);
            $color        = trim((string) ($row['status_color'] ?? ''));
            $colors[]     = $color !== '' ? $color : '#1d4ed8';
        }

        $opts = siba_leads_reports_hc_shell('column', false);
        $opts['xAxis']['categories'] = $categories;
        $opts['yAxis']['title'] = [
            'text'  => _l('siba_leads_reports_col_avg_days_in_column'),
            'align' => 'high',
            'offset'=> 0,
            'rotation' => 0,
            'y' => -10,
            'style' => ['fontSize' => '12px', 'color' => '#6b7280'],
        ];
        $opts['yAxis']['min'] = 0;
        $opts['series'] = [[
            'name' => _l('siba_leads_reports_col_avg_days_in_column'),
            'data' => siba_leads_reports_hc_column_points($avgData, $colors),
            'colorByPoint' => true,
        ]];
        $opts['plotOptions']['column']['dataLabels'] = [
            'enabled' => true,
            'format'  => '{y}',
        ];

        return $opts;
    }

    if ($report === 'staff') {
        $categories = [];
        $leadsData  = [];
        $salesData  = [];
        $rateData   = [];
        foreach ($rows as $row) {
            $categories[] = (string) ($row['dim_assigned_label'] ?? '—');
            $leadsData[]  = (int) ($row['lead_count'] ?? 0);
            $salesData[]  = (int) ($row['sale_count'] ?? 0);
            $rateData[]   = (float) ($row['conversion_rate'] ?? 0);
        }

        return $hcColumns($categories, [
            [
                'name'  => _l('siba_leads_reports_col_leads'),
                'data'  => $leadsData,
                'color' => '#64748b',
                'yAxis' => 0,
            ],
            [
                'name'  => _l('siba_leads_reports_col_sales'),
                'data'  => $salesData,
                'color' => '#22c55e',
                'yAxis' => 0,
            ],
            [
                'name'  => _l('siba_leads_reports_conversion_rate'),
                'data'  => $rateData,
                'type'  => 'spline',
                'color' => '#1d4ed8',
                'yAxis' => 1,
            ],
        ], true, [
            [
                'title' => ['text' => _l('siba_leads_reports_metric_count')],
                'min'   => 0,
            ],
            [
                'title'    => ['text' => '%'],
                'opposite' => true,
                'min'      => 0,
                'max'      => 100,
            ],
        ]);
    }

    if ($report === 'aging') {
        $categories = [];
        $bucketKeys = ['b0_2', 'b3_7', 'b8_14', 'b15_30', 'b31'];
        $bucketLang = [
            'b0_2'   => _l('siba_leads_reports_aging_0_2'),
            'b3_7'   => _l('siba_leads_reports_aging_3_7'),
            'b8_14'  => _l('siba_leads_reports_aging_8_14'),
            'b15_30' => _l('siba_leads_reports_aging_15_30'),
            'b31'    => _l('siba_leads_reports_aging_31'),
        ];
        $seriesMap = [];
        foreach ($bucketKeys as $bk) {
            $seriesMap[$bk] = [];
        }
        foreach ($rows as $row) {
            $categories[] = (string) ($row['status_name'] ?? $row['dim_status_label'] ?? '—');
            foreach ($bucketKeys as $bk) {
                $seriesMap[$bk][] = (int) ($row[$bk] ?? 0);
            }
        }
        $paletteAging = ['#86efac', '#facc15', '#fb923c', '#f87171', '#be123c'];
        $seriesDefs = [];
        foreach ($bucketKeys as $i => $bk) {
            $seriesDefs[] = [
                'name'  => $bucketLang[$bk],
                'data'  => $seriesMap[$bk],
                'color' => $paletteAging[$i],
                'stack' => 'aging',
            ];
        }
        $opts = $hcColumns($categories, $seriesDefs, true);
        $opts['plotOptions']['column']['stacking'] = 'normal';

        return $opts;
    }

    if ($report === 'response') {
        $categories = [];
        $avgData    = [];
        $pctData    = [];
        foreach ($rows as $row) {
            $categories[] = $labelFor($row);
            $avgData[]    = $row['avg_days'];
            $pctData[]    = (float) ($row['contacted_rate'] ?? 0);
        }

        return $hcColumns($categories, [
            [
                'name'  => _l('siba_leads_reports_col_avg_response_days'),
                'data'  => $avgData,
                'color' => '#7c3aed',
                'yAxis' => 0,
            ],
            [
                'name'  => _l('siba_leads_reports_col_contacted_rate'),
                'data'  => $pctData,
                'type'  => 'spline',
                'color' => '#0f766e',
                'yAxis' => 1,
            ],
        ], true, [
            [
                'title' => ['text' => _l('siba_leads_reports_col_avg_response_days')],
                'min'   => 0,
            ],
            [
                'title'    => ['text' => '%'],
                'opposite' => true,
                'min'      => 0,
                'max'      => 100,
            ],
        ]);
    }

    return null;
}

/**
 * Build a map key from dimension values.
 */
function siba_leads_reports_row_key(array $row, array $groupBy): string
{
    $parts = [];
    foreach ($groupBy as $dim) {
        $parts[] = (string) ($row['dim_' . $dim] ?? '');
    }

    return implode('|', $parts);
}

/**
 * Conversion rate by registration cohort (same axes as incoming analysis).
 *
 * @return array{rows:array, summary:array}
 */
function siba_leads_reports_conversion(array $filters, array $groupBy): array
{
    $result = siba_leads_reports_analysis($filters, $groupBy);

    // Keep only conversion-focused summary fields.
    $result['summary'] = [
        'lead_count'      => (int) ($result['summary']['lead_count'] ?? 0),
        'sale_count'      => (int) ($result['summary']['sale_count'] ?? 0),
        'conversion_rate' => (float) ($result['summary']['conversion_rate'] ?? 0),
    ];

    return $result;
}

/**
 * Dispatch report runner by tab key.
 *
 * @return array{rows:array, summary:array, win_rows?:array}
 */
function siba_leads_reports_run(array $filters, array $groupBy): array
{
    $report = (string) ($filters['report'] ?? 'analysis');
    if ($report === 'registered') {
        $report = 'incoming';
    }

    switch ($report) {
        case 'failures':
            $result = siba_leads_reports_failures($filters, $groupBy);
            break;
        case 'conversion':
            $result = siba_leads_reports_conversion($filters, $groupBy);
            break;
        case 'pipeline':
            $result = siba_leads_reports_pipeline($filters, $groupBy);
            break;
        case 'speed':
            $result = siba_leads_reports_speed($filters, $groupBy);
            break;
        case 'stage_time':
            $result = siba_leads_reports_stage_time($filters, $groupBy);
            break;
        case 'staff':
            $result = siba_leads_reports_staff($filters, $groupBy);
            break;
        case 'aging':
            $result = siba_leads_reports_aging($filters, $groupBy);
            break;
        case 'response':
            $result = siba_leads_reports_response($filters, $groupBy);
            break;
        case 'sources':
            $result = siba_leads_reports_sources($filters, $groupBy);
            break;
        case 'sales':
            $result = siba_leads_reports_sales($filters, $groupBy);
            break;
        case 'analysis':
            $result = siba_leads_reports_analysis($filters, $groupBy);
            break;
        case 'incoming':
        default:
            $result = siba_leads_reports_registered($filters, $groupBy);
            break;
    }

    if (in_array($report, ['incoming', 'conversion', 'sources', 'speed', 'staff'], true)) {
        $wins = siba_leads_reports_wins_by_date($filters, $groupBy);
        $result['summary'] += $wins['summary'];
        $result['win_rows'] = $wins['rows'];
    }

    return $result;
}

/**
 * Multiply monetary fields by exchange rate (نرخ تسعیر).
 *
 * @param array{rows:array, summary:array} $result
 * @return array{rows:array, summary:array}
 */
function siba_leads_reports_apply_fx_rate(array $result, float $fxRate): array
{
    if ($fxRate <= 0 || abs($fxRate - 1.0) < 0.0000001) {
        return $result;
    }

    $moneyKeys = ['sale_value', 'lead_value', 'avg_value'];

    foreach ($result['rows'] as &$row) {
        foreach ($moneyKeys as $key) {
            if (isset($row[$key]) && is_numeric($row[$key])) {
                $row[$key] = round((float) $row[$key] * $fxRate, 2);
            }
        }
    }
    unset($row);

    if (!empty($result['summary']) && is_array($result['summary'])) {
        foreach ($moneyKeys as $key) {
            if (isset($result['summary'][$key]) && is_numeric($result['summary'][$key])) {
                $result['summary'][$key] = round((float) $result['summary'][$key] * $fxRate, 2);
            }
        }
    }

    return $result;
}

/**
 * Deal analysis: leads / sales / failures / rate (+ optional value) by dimensions.
 *
 * @return array{rows:array, summary:array}
 */
function siba_leads_reports_analysis(array $filters, array $groupBy): array
{
    $CI      = &get_instance();
    $leadsT  = db_prefix() . 'leads';
    $bucket  = $filters['date_bucket'] ?? 'day';
    $dateExpr = 'l.dateadded';
    $dims    = siba_leads_reports_dimension_sql($groupBy, $dateExpr, $bucket, 'l');
    $saleSql = siba_leads_reports_is_sale_sql('l');
    $failSql = siba_leads_reports_is_failed_sql('l');

    $select = $dims['select'];
    $select[] = 'COUNT(*) AS lead_count';
    $select[] = 'SUM(CASE WHEN ' . $saleSql . ' THEN 1 ELSE 0 END) AS sale_count';
    $select[] = 'SUM(CASE WHEN NOT (' . $saleSql . ') AND ' . $failSql . ' THEN 1 ELSE 0 END) AS fail_count';
    $select[] = 'SUM(CASE WHEN ' . $saleSql . ' THEN COALESCE(l.lead_value, 0) ELSE 0 END) AS sale_value';
    $select[] = 'SUM(CASE WHEN ' . siba_leads_reports_is_open_sql() . ' THEN 1 ELSE 0 END) AS open_count';

    $CI->db->select(implode(', ', $select), false);
    $CI->db->from($leadsT . ' l');
    $CI->db->where('l.junk', 0);
    siba_leads_reports_apply_common_filters($CI, $filters, $dateExpr);

    if (!empty($dims['group'])) {
        $CI->db->group_by($dims['group']);
        if (in_array('date', $groupBy, true)) {
            $CI->db->order_by('dim_date', 'ASC');
        } elseif (in_array('location', $groupBy, true)) {
            $CI->db->order_by('lead_count', 'DESC');
        } elseif (in_array('assigned', $groupBy, true)) {
            $CI->db->order_by('lead_count', 'DESC');
        }
    }

    $rows = $CI->db->get()->result_array();
    $sumLeads = 0;
    $sumSales = 0;
    $sumFails = 0;
    $sumOpen  = 0;
    $sumValue = 0.0;

    foreach ($rows as &$row) {
        $leads = (int) ($row['lead_count'] ?? 0);
        $sales = (int) ($row['sale_count'] ?? 0);
        $fails = (int) ($row['fail_count'] ?? 0);
        $open  = (int) ($row['open_count'] ?? 0);
        $value = (float) ($row['sale_value'] ?? 0);
        $row['lead_count'] = $leads;
        $row['sale_count'] = $sales;
        $row['fail_count'] = $fails;
        $row['open_count'] = $open;
        $row['sale_value'] = $value;
        $row['conversion_rate'] = $leads > 0 ? round(($sales / $leads) * 100, 2) : 0.0;
        $row = siba_leads_reports_enrich_row($row, $groupBy, $bucket);
        $sumLeads += $leads;
        $sumSales += $sales;
        $sumFails += $fails;
        $sumOpen  += $open;
        $sumValue += $value;
    }
    unset($row);

    if (empty($groupBy) && empty($rows)) {
        $rows = [[
            'lead_count' => 0, 'sale_count' => 0, 'fail_count' => 0,
            'open_count' => 0, 'sale_value' => 0, 'conversion_rate' => 0,
        ]];
    }

    return [
        'rows'    => $rows,
        'summary' => [
            'lead_count'      => $sumLeads,
            'sale_count'      => $sumSales,
            'fail_count'      => $sumFails,
            'open_count'      => $sumOpen,
            'sale_value'      => $sumValue,
            'conversion_rate' => $sumLeads > 0 ? round(($sumSales / $sumLeads) * 100, 2) : 0.0,
        ],
    ];
}

/**
 * Open leads in each current pipeline stage.
 *
 * @return array{rows:array, summary:array}
 */
function siba_leads_reports_pipeline(array $filters, array $groupBy): array
{
    $CI     = &get_instance();
    $leadsT = db_prefix() . 'leads';
    $dateExpr = 'l.dateadded';

    // Always break down by stage; allow extra dims.
    if (!in_array('status', $groupBy, true)) {
        $groupBy[] = 'status';
    }

    $dims = siba_leads_reports_dimension_sql(
        $groupBy,
        $dateExpr,
        $filters['date_bucket'] ?? 'day',
        'l'
    );

    $select = $dims['select'];
    $select[] = 'COUNT(*) AS lead_count';
    $select[] = 'SUM(COALESCE(l.lead_value, 0)) AS lead_value';

    $CI->db->select(implode(', ', $select), false);
    $CI->db->from($leadsT . ' l');
    $CI->db->join(db_prefix() . 'leads_status st', 'st.id = l.status', 'inner');
    $CI->db->where('l.junk', 0);
    $CI->db->where(siba_leads_reports_is_open_sql(), null, false);
    siba_leads_reports_apply_common_filters($CI, $filters, $dateExpr);

    $CI->db->group_by($dims['group']);
    $CI->db->order_by('lead_count', 'DESC');

    $rows = $CI->db->get()->result_array();
    $total = 0;
    $totalValue = 0.0;
    foreach ($rows as &$row) {
        $row = siba_leads_reports_enrich_row($row, $groupBy, $filters['date_bucket'] ?? 'day');
        $total += (int) ($row['lead_count'] ?? 0);
        $totalValue += (float) ($row['lead_value'] ?? 0);
    }
    unset($row);

    return [
        'rows'    => $rows,
        'summary' => [
            'lead_count' => $total,
            'lead_value' => $totalValue,
        ],
    ];
}

/**
 * Incoming deals by acquisition source — stacked by time × source (or source-only).
 *
 * @return array{rows:array, summary:array}
 */
function siba_leads_reports_sources(array $filters, array $groupBy): array
{
    $CI       = &get_instance();
    $leadsT   = db_prefix() . 'leads';
    $dateExpr = 'l.dateadded';
    $bucket   = $filters['date_bucket'] ?? 'week';

    if (!in_array('source', $groupBy, true)) {
        $groupBy[] = 'source';
    }

    $dims   = siba_leads_reports_dimension_sql($groupBy, $dateExpr, $bucket, 'l');
    $select = $dims['select'];
    $select[] = 'COUNT(*) AS lead_count';
    $select[] = 'SUM(COALESCE(l.lead_value, 0)) AS lead_value';

    $CI->db->select(implode(', ', $select), false);
    $CI->db->from($leadsT . ' l');
    $CI->db->where('l.junk', 0);
    siba_leads_reports_apply_common_filters($CI, $filters, $dateExpr);

    if (!empty($dims['group'])) {
        $CI->db->group_by($dims['group']);
        if (in_array('date', $groupBy, true)) {
            $CI->db->order_by('dim_date', 'ASC');
        } else {
            $CI->db->order_by('lead_count', 'DESC');
        }
    }

    $rows = $CI->db->get()->result_array();
    $totalCount = 0;
    $totalValue = 0.0;
    foreach ($rows as &$row) {
        $row = siba_leads_reports_enrich_row($row, $groupBy, $bucket);
        $totalCount += (int) ($row['lead_count'] ?? 0);
        $totalValue += (float) ($row['lead_value'] ?? 0);
    }
    unset($row);

    return [
        'rows'    => $rows,
        'summary' => [
            'lead_count' => $totalCount,
            'lead_value' => $totalValue,
        ],
    ];
}

/**
 * Conversion speed: average days from dateadded to sale.
 *
 * @return array{rows:array, summary:array}
 */
function siba_leads_reports_speed(array $filters, array $groupBy, bool $byRegistration = false): array
{
    $CI       = &get_instance();
    $leadsT   = db_prefix() . 'leads';
    $saleDate = siba_leads_reports_sale_date_sql('l');
    $dateExpr = $byRegistration ? 'l.dateadded' : $saleDate;
    $bucket   = $filters['date_bucket'] ?? 'day';
    $dims     = siba_leads_reports_dimension_sql($groupBy, $dateExpr, $bucket, 'l');

    $dayExpr = '(TIMESTAMPDIFF(SECOND, l.dateadded, ' . $saleDate . ') / 86400)';
    $select  = $dims['select'];
    $select[] = 'COUNT(*) AS sale_count';
    $select[] = 'AVG(' . $dayExpr . ') AS avg_days';
    $select[] = 'MIN(' . $dayExpr . ') AS min_days';
    $select[] = 'MAX(' . $dayExpr . ') AS max_days';

    $CI->db->select(implode(', ', $select), false);
    $CI->db->from($leadsT . ' l');
    $CI->db->where('l.junk', 0);
    $CI->db->where($saleDate . ' IS NOT NULL', null, false);
    $CI->db->where($dayExpr . ' IS NOT NULL', null, false);
    $CI->db->where($dayExpr . ' >= 0', null, false);
    siba_leads_reports_apply_common_filters($CI, $filters, $dateExpr);

    if (!empty($dims['group'])) {
        $CI->db->group_by($dims['group']);
        if (in_array('date', $groupBy, true)) {
            $CI->db->order_by('dim_date', 'ASC');
        }
    }

    $rows = $CI->db->get()->result_array();
    $sumCount = 0;
    $weighted = 0.0;
    $minAll = null;
    $maxAll = null;

    foreach ($rows as &$row) {
        $count = (int) ($row['sale_count'] ?? 0);
        $avg   = (float) ($row['avg_days'] ?? 0);
        $min   = (float) ($row['min_days'] ?? 0);
        $max   = (float) ($row['max_days'] ?? 0);
        $row['sale_count'] = $count;
        $row['avg_days']   = round($avg, 1);
        $row['min_days']   = $min;
        $row['max_days']   = $max;
        $row = siba_leads_reports_enrich_row($row, $groupBy, $bucket);
        $sumCount += $count;
        $weighted += $avg * $count;
        if ($count > 0) {
            $minAll = $minAll === null ? $min : min($minAll, $min);
            $maxAll = $maxAll === null ? $max : max($maxAll, $max);
        }
    }
    unset($row);

    if (empty($groupBy) && empty($rows)) {
        $rows = [['sale_count' => 0, 'avg_days' => 0, 'min_days' => 0, 'max_days' => 0]];
    }

    return [
        'rows'    => $rows,
        'summary' => [
            'sale_count' => $sumCount,
            'avg_days'   => $sumCount > 0 ? round($weighted / $sumCount, 1) : 0.0,
            'min_days'   => $minAll !== null ? $minAll : 0,
            'max_days'   => $maxAll !== null ? $maxAll : 0,
        ],
    ];
}

/**
 * Sales analysis: converted lead count + lead_value.
 *
 * @return array{rows:array, summary:array}
 */
function siba_leads_reports_sales(array $filters, array $groupBy): array
{
    $CI       = &get_instance();
    $leadsT   = db_prefix() . 'leads';
    $saleDate = siba_leads_reports_sale_date_sql('l');
    $bucket   = $filters['date_bucket'] ?? 'day';
    $dims     = siba_leads_reports_dimension_sql($groupBy, $saleDate, $bucket, 'l');

    $select = $dims['select'];
    $select[] = 'COUNT(*) AS sale_count';
    $select[] = 'SUM(COALESCE(l.lead_value, 0)) AS sale_value';
    $select[] = 'AVG(COALESCE(l.lead_value, 0)) AS avg_value';

    $CI->db->select(implode(', ', $select), false);
    $CI->db->from($leadsT . ' l');
    $CI->db->where($saleDate . ' IS NOT NULL', null, false);
    siba_leads_reports_apply_common_filters($CI, $filters, $saleDate);
    if (!empty($dims['group'])) {
        $CI->db->group_by($dims['group']);
        if (in_array('date', $groupBy, true)) {
            $CI->db->order_by('dim_date', 'ASC');
        }
    }

    $rows = $CI->db->get()->result_array();
    $sumCount = 0;
    $sumValue = 0.0;
    foreach ($rows as &$row) {
        $count = (int) ($row['sale_count'] ?? 0);
        $value = (float) ($row['sale_value'] ?? 0);
        $row['sale_count'] = $count;
        $row['sale_value'] = $value;
        $row['avg_value']  = round((float) ($row['avg_value'] ?? 0), 0);
        $row = siba_leads_reports_enrich_row($row, $groupBy, $bucket);
        $sumCount += $count;
        $sumValue += $value;
    }
    unset($row);

    if (empty($groupBy) && empty($rows)) {
        $rows = [['sale_count' => 0, 'sale_value' => 0, 'avg_value' => 0]];
    }

    return [
        'rows'    => $rows,
        'summary' => [
            'sale_count' => $sumCount,
            'sale_value' => $sumValue,
            'avg_value'  => $sumCount > 0 ? round($sumValue / $sumCount, 0) : 0.0,
        ],
    ];
}

function siba_leads_reports_stage_entry_sql(): string
{
    return 'CASE WHEN l.last_status_change >= l.dateadded AND l.last_status_change <= NOW()'
        . ' THEN l.last_status_change ELSE l.dateadded END';
}

/**
 * Average time leads remain in each kanban column (pipeline status).
 *
 * Ongoing: open cards → now − COALESCE(last_status_change, dateadded).
 * Completed: status-change activity log segments (name → status id).
 *
 * @return array{rows:array, summary:array}
 */
function siba_leads_reports_stage_time(array $filters, array $groupBy): array
{
    $CI       = &get_instance();
    $leadsT   = db_prefix() . 'leads';
    $statusT  = db_prefix() . 'leads_status';
    $logT     = db_prefix() . 'lead_activity_log';

    $statuses = $CI->db->order_by('statusorder', 'ASC')->get($statusT)->result_array();
    $byId     = [];
    $nameToId = [];
    foreach ($statuses as $st) {
        $id = (int) ($st['id'] ?? 0);
        if ($id < 1) {
            continue;
        }
        $name = trim((string) ($st['name'] ?? ''));
        $byId[$id] = [
            'status_id'    => $id,
            'status_name'  => $name !== '' ? $name : ('#' . $id),
            'status_color' => (string) ($st['color'] ?? '#9ca3af'),
            'statusorder'  => (int) ($st['statusorder'] ?? 0),
            'open_count'   => 0,
            'sum_open_days'=> 0.0,
            'min_open_days'=> null,
            'max_open_days'=> null,
            'done_count'   => 0,
            'sum_done_days'=> 0.0,
            'min_done_days'=> null,
            'max_done_days'=> null,
        ];
        if ($name !== '') {
            $key = mb_strtolower($name, 'UTF-8');
            $nameToId[$key] = isset($nameToId[$key]) ? 0 : $id;
        }
    }

    $enteredExpr = siba_leads_reports_stage_entry_sql();
    $daysExpr    = '(TIMESTAMPDIFF(SECOND, ' . $enteredExpr . ', NOW()) / 86400)';

    $CI->db->select('l.status AS status_id, ' . $daysExpr . ' AS days_in_status, l.id', false);
    $CI->db->from($leadsT . ' l');
    $CI->db->where('l.junk', 0);
    $CI->db->where(siba_leads_reports_is_open_sql(), null, false);
    $CI->db->where($enteredExpr . ' IS NOT NULL', null, false);
    $CI->db->where($daysExpr . ' IS NOT NULL', null, false);
    $CI->db->where($daysExpr . ' >= 0', null, false);
    siba_leads_reports_apply_common_filters($CI, $filters, 'l.dateadded');

    foreach ($CI->db->get()->result_array() as $row) {
        $sid = (int) ($row['status_id'] ?? 0);
        if ($sid < 1 || !isset($byId[$sid])) {
            continue;
        }
        $days = max(0.0, (float) ($row['days_in_status'] ?? 0));
        $byId[$sid]['open_count']++;
        $byId[$sid]['sum_open_days'] += $days;
        $byId[$sid]['min_open_days'] = $byId[$sid]['min_open_days'] === null
            ? $days
            : min($byId[$sid]['min_open_days'], $days);
        $byId[$sid]['max_open_days'] = $byId[$sid]['max_open_days'] === null
            ? $days
            : max($byId[$sid]['max_open_days'], $days);
    }

    // Find the previous move independently of the exit-date filter.
    if ($CI->db->table_exists($logT) && $nameToId !== []) {
        $previousMove = '(SELECT p.id FROM ' . $logT . ' p'
            . " WHERE p.leadid = a.leadid AND p.description = 'not_lead_activity_status_updated'"
            . ' AND (p.date < a.date OR (p.date = a.date AND p.id < a.id))'
            . ' ORDER BY p.date DESC, p.id DESC LIMIT 1)';
        $lastId = 0;
        $batchSize = 1000;
        do {
            $CI->db->select('a.id, a.additional_data, prev.additional_data AS previous_move', false);
            $CI->db->select('TIMESTAMPDIFF(SECOND, COALESCE(prev.date, l.dateadded), a.date) / 86400 AS days', false);
            $CI->db->from($logT . ' a');
            $CI->db->join($leadsT . ' l', 'l.id = a.leadid', 'inner');
            $CI->db->join($logT . ' prev', 'prev.id = ' . $previousMove, 'left', false);
            $CI->db->where('a.description', 'not_lead_activity_status_updated');
            $CI->db->where('a.id >', $lastId);
            $CI->db->where('l.junk', 0);
            siba_leads_reports_apply_common_filters($CI, $filters, 'a.date');
            $logs = $CI->db->order_by('a.id', 'ASC')->limit($batchSize)->get()->result_array();
            foreach ($logs as $log) {
                $lastId = (int) $log['id'];
                $payload = @unserialize((string) $log['additional_data'], ['allowed_classes' => false]);
                if (!is_array($payload) || !is_string($payload[1] ?? null) || $log['days'] === null || (float) $log['days'] < 0) {
                    continue;
                }
                $fromName = mb_strtolower(trim($payload[1]), 'UTF-8');
                $fromId = $nameToId[$fromName] ?? 0;
                if ($fromId < 1) {
                    continue;
                }
                if ($log['previous_move'] !== null) {
                    $previous = @unserialize((string) $log['previous_move'], ['allowed_classes' => false]);
                    if (!is_array($previous) || !is_string($previous[2] ?? null)
                        || mb_strtolower(trim($previous[2]), 'UTF-8') !== $fromName) {
                        continue;
                    }
                }

                $days = (float) $log['days'];
                $stage = &$byId[$fromId];
                $stage['done_count']++;
                $stage['sum_done_days'] += $days;
                $stage['min_done_days'] = min($stage['min_done_days'] ?? $days, $days);
                $stage['max_done_days'] = max($stage['max_done_days'] ?? $days, $days);
                unset($stage);
            }
        } while (count($logs) === $batchSize);
    }

    $rows = [];
    $totalOpen = 0;
    $weightedOpen = 0.0;
    $totalDone = 0;
    $weightedDone = 0.0;

    foreach ($byId as $row) {
        $openCount = (int) $row['open_count'];
        $doneCount = (int) $row['done_count'];
        $avgOpen = $openCount > 0 ? round($row['sum_open_days'] / $openCount, 1) : 0.0;
        $avgDone = $doneCount > 0 ? round($row['sum_done_days'] / $doneCount, 1) : 0.0;

        $sampleCount = $doneCount + $openCount;
        $sumDays = $row['sum_done_days'] + $row['sum_open_days'];
        $avgCombined = $sampleCount > 0 ? round($sumDays / $sampleCount, 1) : 0.0;
        $minDays = array_filter([$row['min_open_days'], $row['min_done_days']], static function ($value) {
            return $value !== null;
        });

        $rows[] = [
            'status_id'       => $row['status_id'],
            'status_name'     => $row['status_name'],
            'status_color'    => $row['status_color'],
            'dim_status'      => $row['status_id'],
            'dim_status_label'=> $row['status_name'],
            'open_count'      => $openCount,
            'done_count'      => $doneCount,
            'avg_open_days'   => $avgOpen,
            'avg_done_days'   => $avgDone,
            'avg_days'        => $avgCombined,
            'min_days'        => $minDays !== [] ? round(min($minDays), 1) : 0.0,
            'max_days'        => max(
                $row['max_open_days'] !== null ? (float) $row['max_open_days'] : 0.0,
                $row['max_done_days'] !== null ? (float) $row['max_done_days'] : 0.0
            ),
            'lead_count'      => $openCount,
        ];

        $totalOpen += $openCount;
        $weightedOpen += $row['sum_open_days'];
        $totalDone += $doneCount;
        $weightedDone += $row['sum_done_days'];
    }

    $overallSamples = $totalOpen + $totalDone;
    $overallAvg = 0.0;
    if ($overallSamples > 0) {
        $overallAvg = round(
            (($weightedDone) + ($weightedOpen)) / $overallSamples,
            1
        );
    }

    return [
        'rows'    => $rows,
        'summary' => [
            'lead_count'   => $totalOpen,
            'open_count'   => $totalOpen,
            'done_count'   => $totalDone,
            'avg_days'     => $overallAvg,
            'avg_open_days'=> $totalOpen > 0 ? round($weightedOpen / $totalOpen, 1) : 0.0,
            'avg_done_days'=> $totalDone > 0 ? round($weightedDone / $totalDone, 1) : 0.0,
        ],
    ];
}

/**
 * Staff performance: leads / sales / failures / conversion / avg days to sale.
 *
 * @return array{rows:array, summary:array}
 */
function siba_leads_reports_staff(array $filters, array $groupBy): array
{
    $groupBy = ['assigned'];
    $analysis = siba_leads_reports_analysis($filters, $groupBy);
    $speed    = siba_leads_reports_speed($filters, $groupBy, true);

    $speedByAssigned = [];
    foreach ($speed['rows'] as $row) {
        $key = (string) ($row['dim_assigned'] ?? '');
        $speedByAssigned[$key] = $row;
    }

    $rows = [];
    foreach ($analysis['rows'] as $row) {
        $key = (string) ($row['dim_assigned'] ?? '');
        $spd = $speedByAssigned[$key] ?? null;
        $row['avg_days'] = $spd['avg_days'] ?? null;
        $rows[] = $row;
    }

    usort($rows, static function ($a, $b) {
        return ((int) ($b['sale_count'] ?? 0)) <=> ((int) ($a['sale_count'] ?? 0));
    });

    return [
        'rows'    => $rows,
        'summary' => [
            'lead_count'      => (int) ($analysis['summary']['lead_count'] ?? 0),
            'sale_count'      => (int) ($analysis['summary']['sale_count'] ?? 0),
            'fail_count'      => (int) ($analysis['summary']['fail_count'] ?? 0),
            'open_count'      => (int) ($analysis['summary']['open_count'] ?? 0),
            'conversion_rate' => (float) ($analysis['summary']['conversion_rate'] ?? 0),
            'avg_days'        => !empty($speed['summary']['sale_count']) ? $speed['summary']['avg_days'] : null,
        ],
    ];
}

/**
 * Open-lead aging by current column (days since last_status_change / dateadded).
 *
 * @return array{rows:array, summary:array}
 */
function siba_leads_reports_aging(array $filters, array $groupBy): array
{
    $CI      = &get_instance();
    $leadsT  = db_prefix() . 'leads';
    $statusT = db_prefix() . 'leads_status';

    $statuses = $CI->db->order_by('statusorder', 'ASC')->get($statusT)->result_array();
    $byId     = [];
    foreach ($statuses as $st) {
        $id = (int) ($st['id'] ?? 0);
        if ($id < 1) {
            continue;
        }
        $byId[$id] = [
            'status_id'       => $id,
            'status_name'     => trim((string) ($st['name'] ?? '')) ?: ('#' . $id),
            'status_color'    => (string) ($st['color'] ?? '#9ca3af'),
            'dim_status'      => $id,
            'dim_status_label'=> trim((string) ($st['name'] ?? '')) ?: ('#' . $id),
            'b0_2'            => 0,
            'b3_7'            => 0,
            'b8_14'           => 0,
            'b15_30'          => 0,
            'b31'             => 0,
            'lead_count'      => 0,
            'avg_days'        => 0.0,
            '_sum_days'       => 0.0,
        ];
    }

    $enteredExpr = siba_leads_reports_stage_entry_sql();
    $daysExpr = '(TIMESTAMPDIFF(SECOND, ' . $enteredExpr . ', NOW()) / 86400)';

    $CI->db->select('l.status AS status_id, ' . $daysExpr . ' AS days_in_status', false);
    $CI->db->from($leadsT . ' l');
    $CI->db->where('l.junk', 0);
    $CI->db->where(siba_leads_reports_is_open_sql(), null, false);
    $CI->db->where($daysExpr . ' IS NOT NULL', null, false);
    $CI->db->where($daysExpr . ' >= 0', null, false);
    siba_leads_reports_apply_common_filters($CI, $filters, 'l.dateadded');

    $totals = ['b0_2' => 0, 'b3_7' => 0, 'b8_14' => 0, 'b15_30' => 0, 'b31' => 0];
    $sumDays = 0.0;
    $countAll = 0;

    foreach ($CI->db->get()->result_array() as $row) {
        $sid = (int) ($row['status_id'] ?? 0);
        if ($sid < 1 || !isset($byId[$sid])) {
            continue;
        }
        $days = max(0.0, (float) ($row['days_in_status'] ?? 0));
        if ($days < 3) {
            $bucket = 'b0_2';
        } elseif ($days < 8) {
            $bucket = 'b3_7';
        } elseif ($days < 15) {
            $bucket = 'b8_14';
        } elseif ($days < 31) {
            $bucket = 'b15_30';
        } else {
            $bucket = 'b31';
        }
        $byId[$sid][$bucket]++;
        $byId[$sid]['lead_count']++;
        $byId[$sid]['_sum_days'] += $days;
        $totals[$bucket]++;
        $sumDays += $days;
        $countAll++;
    }

    $rows = [];
    foreach ($byId as $row) {
        $n = (int) $row['lead_count'];
        $row['avg_days'] = $n > 0 ? round($row['_sum_days'] / $n, 1) : 0.0;
        unset($row['_sum_days']);
        $rows[] = $row;
    }

    return [
        'rows'    => $rows,
        'summary' => [
            'lead_count' => $countAll,
            'open_count' => $countAll,
            'avg_days'   => $countAll > 0 ? round($sumDays / $countAll, 1) : 0.0,
            'b0_2'       => $totals['b0_2'],
            'b3_7'       => $totals['b3_7'],
            'b8_14'      => $totals['b8_14'],
            'b15_30'     => $totals['b15_30'],
            'b31'        => $totals['b31'],
        ],
    ];
}

/**
 * First recorded contact, with the lead's saved contact date for older records.
 *
 * @return array{rows:array, summary:array}
 */
function siba_leads_reports_response(array $filters, array $groupBy): array
{
    $CI      = &get_instance();
    $leadsT  = db_prefix() . 'leads';
    $bucket  = $filters['date_bucket'] ?? 'day';
    if ($groupBy === []) {
        $groupBy = ['assigned'];
    }

    $dateExpr = 'l.dateadded';
    $dims     = siba_leads_reports_dimension_sql($groupBy, $dateExpr, $bucket, 'l');

    $logTable = db_prefix() . 'lead_activity_log';
    $hasActivity = $CI->db->table_exists($logTable);
    $lastContact = 'CASE WHEN l.lastcontact >= l.dateadded AND l.lastcontact <= NOW() THEN l.lastcontact END';
    $firstContact = $hasActivity
        ? 'COALESCE(LEAST(contact.first_at, (' . $lastContact . ')), contact.first_at, (' . $lastContact . '))'
        : '(' . $lastContact . ')';
    $daysExpr = '(TIMESTAMPDIFF(SECOND, l.dateadded, ' . $firstContact . ') / 86400)';

    $select = $dims['select'];
    $select[] = 'COUNT(*) AS lead_count';
    $select[] = 'COUNT(' . $firstContact . ') AS contacted_count';
    $select[] = 'AVG(' . $daysExpr . ') AS avg_days';
    $select[] = 'MIN(' . $daysExpr . ') AS min_days';
    $select[] = 'MAX(' . $daysExpr . ') AS max_days';

    $CI->db->select(implode(', ', $select), false);
    $CI->db->from($leadsT . ' l');
    if ($hasActivity) {
        $CI->db->join('(SELECT a.leadid, MIN(a.date) AS first_at FROM ' . $logTable . ' a'
            . ' INNER JOIN ' . $leadsT . ' lead ON lead.id = a.leadid'
            . " WHERE a.description = 'not_lead_activity_contacted'"
            . ' AND a.date >= lead.dateadded AND a.date <= NOW() GROUP BY a.leadid) contact',
            'contact.leadid = l.id', 'left', false);
    }
    $CI->db->where('l.junk', 0);
    siba_leads_reports_apply_common_filters($CI, $filters, $dateExpr);
    if (!empty($dims['group'])) {
        $CI->db->group_by($dims['group']);
        if (in_array('date', $groupBy, true)) {
            $CI->db->order_by('dim_date', 'ASC');
        }
    }

    $rows = $CI->db->get()->result_array();
    $sumLeads = 0;
    $sumContacted = 0;
    $weighted = 0.0;

    foreach ($rows as &$row) {
        $leads = (int) ($row['lead_count'] ?? 0);
        $contacted = (int) ($row['contacted_count'] ?? 0);
        $avg = (float) ($row['avg_days'] ?? 0);
        $row['lead_count'] = $leads;
        $row['contacted_count'] = $contacted;
        $row['avg_days'] = $contacted > 0 ? round($avg, 1) : null;
        $row['min_days'] = $contacted > 0 ? (float) $row['min_days'] : null;
        $row['max_days'] = $contacted > 0 ? (float) $row['max_days'] : null;
        $row['contacted_rate'] = $leads > 0 ? round(($contacted / $leads) * 100, 1) : 0.0;
        $row = siba_leads_reports_enrich_row($row, $groupBy, $bucket);
        $sumLeads += $leads;
        $sumContacted += $contacted;
        $weighted += $avg * $contacted;
    }
    unset($row);

    return [
        'rows'    => $rows,
        'summary' => [
            'lead_count'      => $sumLeads,
            'contacted_count' => $sumContacted,
            'contacted_rate'  => $sumLeads > 0 ? round(($sumContacted / $sumLeads) * 100, 1) : 0.0,
            'avg_days'        => $sumContacted > 0 ? round($weighted / $sumContacted, 1) : null,
        ],
    ];
}


