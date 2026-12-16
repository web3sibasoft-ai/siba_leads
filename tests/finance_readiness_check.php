<?php
// Run: php modules/siba_leads/tests/finance_readiness_check.php
if (PHP_SAPI !== 'cli') exit;
define('BASEPATH', __DIR__);
function _l($key) { return $key; }
function db_prefix() { return 'test_'; }
function &get_instance() { return $GLOBALS['financeReadinessCi']; }
$financeReadinessCi = (object)['db' => new class {
    public function table_exists($table) { return true; }
    public function select($fields) { return $this; }
    public function order_by($field, $direction) { return $this; }
    public function get($table) { return $this; }
    public function result_array() { return [['siba_job_sub_group_id' => 2, 'siba_job_group_id' => 1, 'siba_job_sub_group_name' => 'Retail', 'siba_job_sub_group_status' => 1]]; }
}];
require dirname(__DIR__) . '/helpers/siba_leads_profile_helper.php';
$lead = ['name' => 'سیبا', 'company' => 'Test company', 'phonenumber' => '09123456789', 'address' => 'Test address',
    'province_id' => 1, 'city_id' => 1, 'job_group_id' => 1, 'job_sub_group_id' => 2, 'national_code' => '1234567890', 'position_id' => 1];
$checks = 0;
$check = function ($ok, $message) use (&$checks) { if (!$ok) throw new RuntimeException($message); $checks++; };
$check(siba_leads_lead_order_readiness($lead)['ok'], 'A complete lead with a single-part name must be ready');
$check(siba_leads_lead_order_readiness((object)$lead)['ok'], 'Object lead has the same readiness behavior');
foreach (['name','phonenumber','address','company','national_code'] as $field) {
    $result = siba_leads_lead_order_readiness(array_merge($lead, [$field => '']));
    $check(!$result['ok'] && in_array($field, array_column($result['missing'], 'key'), true), 'Other required field remains enforced: ' . $field);
}
$mismatch = siba_leads_lead_order_readiness(array_merge($lead, ['job_group_id' => 3]));
$check(!$mismatch['ok'] && in_array('job_sub_group_id', array_column($mismatch['missing'], 'key'), true), 'Subgroup validation remains enforced');
echo "PASS: {$checks} lead finance readiness checks.\n";
