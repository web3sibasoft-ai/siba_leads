<?php
// Run: php modules/siba_leads/tests/finance_readiness_check.php
if (PHP_SAPI !== 'cli') exit;
define('BASEPATH', __DIR__);
function _l($key) { return $key; }
function db_prefix() { return 'test_'; }
function &get_instance() { return $GLOBALS['financeReadinessCi']; }
$financeReadinessCi = (object)['db' => new class {
    public $updates = [];
    public function table_exists($table) { return true; }
    public function field_exists($field, $table) { return true; }
    public function select($fields) { return $this; }
    public function where(...$args) { return $this; }
    public function order_by($field, $direction) { return $this; }
    public function get($table) { return $this; }
    public function row() { return null; }
    public function result_array() { return [['siba_job_sub_group_id' => 2, 'siba_job_group_id' => 1, 'siba_job_sub_group_name' => 'Retail', 'siba_job_sub_group_status' => 1]]; }
    public function update($table, $data) { $this->updates[] = $data; }
}, 'input' => new class {
    public $data = [];
    public function post($key = null, $clean = false) { return $this->data; }
}];
require dirname(__DIR__) . '/helpers/siba_leads_profile_helper.php';
require dirname(__DIR__) . '/helpers/siba_leads_location_helper.php';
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

$fields = [
    'province_id' => 11, 'city_id' => 102, 'state' => 'Yazd', 'city' => 'Meybod',
    'national_code' => '053453454', 'position_id' => 1, 'job_group_id' => 1, 'job_sub_group_id' => 2,
];
$financeReadinessCi->input->data = ['checkout_action' => 'save_profile', 'profile' => $fields];
siba_leads_persist_location_on_save(1);
siba_leads_persist_profile_on_save(1);
$check($financeReadinessCi->db->updates === [], 'Lead form hooks must leave values already saved by checkout intact');

$financeReadinessCi->input->data = $fields;
siba_leads_persist_location_on_save(1);
siba_leads_persist_profile_on_save(1);
$updates = $financeReadinessCi->db->updates;
$check(count($updates) === 2 && $updates[0]['province_id'] === 11 && $updates[0]['city_id'] === 102, 'The lead form still writes the submitted location');
$check($updates[1]['national_code'] === '053453454' && $updates[1]['job_sub_group_id'] === 2, 'The lead form still writes the submitted profile');
echo "PASS: {$checks} lead finance readiness checks.\n";
