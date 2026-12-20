<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
// Run with: php tests/setup_test.php. No Dolibarr database is used.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require_once dirname(__DIR__).'/class/zeroonerestosetup.class.php';

$values = array();
$calls = array();
$writes = array();
$failure = '';
$writeFailure = '';
function getDolGlobalInt($key) { global $values; return (int) ($values[$key] ?? 0); }
function getDolGlobalString($key) { global $values; return (string) ($values[$key] ?? ''); }
function activateModule($module, $deps) {
    global $values, $calls, $failure;
    $calls[] = $module;
    if ($module === $failure) return array('errors' => array('Simulated activation error'));
    $values['MAIN_MODULE_'.strtoupper(substr($module, 3))] = 1;
    return array('errors' => array());
}
function dolibarr_set_const($db, $key, $value, $type, $visible, $note, $entity) {
    global $values, $writes, $writeFailure;
    $writes[$key] = array($value, $entity);
    if ($key === $writeFailure) return -1;
    $values[$key] = $value;
    return 1;
}
function dolibarr_get_const($db, $key, $entity) { global $values; return (string) ($values[$key] ?? ''); }
function dolibarr_del_const($db, $key, $entity) { global $values, $writes, $writeFailure; $writes[$key] = array(null, $entity); if ($key === $writeFailure) return -1; unset($values[$key]); return 1; }
function dol_syslog($message, $level) {}
class FakeRestoDb {
    private $snapshot;
    public function begin() { global $values; $this->snapshot = $values; }
    public function commit() {}
    public function rollback() { global $values; $values = $this->snapshot; }
    public function lasterror() { return 'Simulated database error'; }
}
class FakeRestoConf {
    public $entity = 7;
    public function setValues($db) {}
}
function check($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
class FakePurchaseTax {
    public $restored = array();
    public function disable() { return array('rates' => array(2, 3)); }
    public function restore($snapshot) { $this->restored[] = $snapshot; }
}
$conf = new FakeRestoConf();
$purchaseTax = new FakePurchaseTax();
$service = new ZeroOneRestoSetup(new FakeRestoDb(), $purchaseTax);
$admin = (object) array('admin' => 1, 'id' => 1);

try {
    $service->apply((object) array('admin' => 0));
    throw new RuntimeException('Non-admin was allowed');
} catch (RuntimeException $error) {
    check($error->getMessage() === 'Administrator access required', 'Admin check failed');
}
check(!$calls && !$writes, 'Non-admin must not change settings');
echo "PASS: non-admin rejected without changes\n";

$values = array('MAIN_MODULE_SOCIETE' => 1, 'TAKEPOS_NUM_TERMINALS' => 3, 'FACTURE_TVAOPTION' => 1, 'FACTURE_LOCAL_TAX1_OPTION' => 'localtax1on', 'FACTURE_LOCAL_TAX2_OPTION' => 'localtax2on');
$result = $service->apply($admin);
check(!$result['errors'], 'Preset must succeed');
check(!in_array('modSociete', $calls, true), 'Existing module must not be reinitialized');
check($values['TAKEPOS_NUM_TERMINALS'] === 3, 'Existing terminals must be preserved');
check($values['FACTURE_TVAOPTION'] === 1, 'Main preset must preserve VAT');
check($values['FACTURE_LOCAL_TAX1_OPTION'] === 'localtax1on', 'Main preset must preserve local taxes');
$expectedWrites = array('TAKEPOS_BAR_RESTAURANT' => array('1', 7));
check($writes === $expectedWrites, 'Only expected settings for current entity may be written');
check(in_array('modStock', $calls, true) && in_array('modFournisseur', $calls, true), 'Restaurant modules missing');
$calls = array();
$result = $service->apply($admin);
check(!$calls && !$result['activated'] && !$result['errors'], 'Repeated application must not reactivate modules');
echo "PASS: main preset preserves taxes, terminals and existing modules on repeated use\n";

$values = array('MAIN_USE_NEW_SUPPLIERMOD' => 1);
$calls = $writes = array();
$result = $service->apply($admin);
check(!$result['errors'], 'Split supplier preset must succeed');
check(in_array('modSupplierOrder', $calls, true) && in_array('modSupplierInvoice', $calls, true) && !in_array('modFournisseur', $calls, true), 'Wrong supplier modules');
check($values['TAKEPOS_NUM_TERMINALS'] === '1', 'Missing terminal count must be initialized');
echo "PASS: split suppliers supported and missing terminal initialized\n";

$values = array();
$calls = $writes = array();
$failure = 'modStock';
$result = $service->apply($admin);
check(count($result['errors']) === 1 && str_contains($result['errors'][0], 'modStock'), 'Activation error must identify module');
check(!$writes && !in_array('modTakePos', $calls, true), 'Must stop after failed module');
echo "PASS: activation failures are reported and stop the preset\n";

$failure = '';
$values = array();
foreach (ZeroOneRestoSetup::modules() as $module => $label) $values['MAIN_MODULE_'.strtoupper(substr($module, 3))] = 1;
$writeFailure = 'TAKEPOS_NUM_TERMINALS';
$result = $service->apply($admin);
check(count($result['errors']) === 1 && !isset($values['TAKEPOS_BAR_RESTAURANT']), 'Settings must roll back on write failure');
echo "PASS: setting failures roll back restaurant settings\n";


$writeFailure = '';
$values = array('FACTURE_TVAOPTION'=>'1', 'FACTURE_LOCAL_TAX1_OPTION'=>'localtax1on', 'MAIN_INFO_VALUE_LOCALTAX1'=>'3.5', 'MAIN_MODULE_STOCK'=>1);
$original = $values;
$result = $service->setTaxFree($admin, true);
check(!$result['errors'] && ZeroOneRestoSetup::taxesDisabled(), 'Switch must enable tax-free sales');
$snapshot = $values['ZEROONERESTO_TAX_BACKUP'];
$result = $service->setTaxFree($admin, true);
check(!$result['errors'] && $values['ZEROONERESTO_TAX_BACKUP'] === $snapshot, 'Repeated ON must preserve original snapshot');
$result = $service->apply($admin);
check(!$result['errors'] && ZeroOneRestoSetup::taxesDisabled(), 'Main preset must preserve switch ON');
$result = $service->setTaxFree($admin, false);
check(!$result['errors'], 'Switch must restore previous settings');
foreach (ZeroOneRestoSetup::taxSettings() as $key => $value) {
    check(($values[$key] ?? null) === ($original[$key] ?? null), 'Restoration mismatch: '.$key);
}
check(!isset($values['ZEROONERESTO_TAX_BACKUP']), 'Snapshot must be removed after restore');
check(!isset($values['ZEROONERESTO_PURCHASE_TAX_BACKUP']) && $purchaseTax->restored === array(array('rates' => array(2, 3))), 'Purchase taxes must be restored once from their snapshot');
echo "PASS: switch round trip restores custom VAT/local taxes and absent settings; repeated ON preserves backup\n";

$values = array();
$writeFailure = 'MAIN_GENERATE_DOCUMENTS_WITHOUT_VAT';
$result = $service->setTaxFree($admin, true);
check($result['errors'] && !$values, 'Failed switch must roll back values and snapshot');
echo "PASS: failed switch rolls back all changes\n";

$writeFailure = '';
$values = ZeroOneRestoSetup::taxSettings();
$result = $service->setTaxFree($admin, false);
check(!$result['errors'] && $values === array('FACTURE_TVAOPTION'=>'1'), 'Legacy no-tax setup must restore standard VAT');
echo "PASS: legacy setup without backup can disable tax-free mode\n";

$calls = $writes = array();
try {
    $service->setTaxFree((object) array('admin'=>0), true);
    throw new RuntimeException('Non-admin tax change allowed');
} catch (RuntimeException $error) {
    check($error->getMessage() === 'Administrator access required', 'Tax switch admin check failed');
}
check(!$calls && !$writes, 'Unauthorized switch must not write');
echo "PASS: tax switch rejects non-admin users\n";

$values = array('FACTURE_TVAOPTION'=>'1');
$result = $service->setSimpleReceipt($admin, true);
check(!$result['errors'] && $values['ZEROONERESTO_SIMPLE_RECEIPT']==='1' && $values['FACTURE_TVAOPTION']==='1', 'Receipt switch must only change receipt presentation');
$result = $service->setSimpleReceipt($admin, false);
check(!$result['errors'] && $values['ZEROONERESTO_SIMPLE_RECEIPT']==='0', 'Receipt switch OFF failed');
$writeFailure = 'ZEROONERESTO_SIMPLE_RECEIPT';
$result = $service->setSimpleReceipt($admin, true);
check($result['errors'] && $values['ZEROONERESTO_SIMPLE_RECEIPT']==='0', 'Failed receipt switch must retain OFF');
try {
    $service->setSimpleReceipt((object) array('admin'=>0), true);
    throw new RuntimeException('Non-admin receipt change allowed');
} catch (RuntimeException $error) {
    check($error->getMessage()==='Administrator access required', 'Receipt admin check failed');
}
echo "PASS: receipt switch is independent, reversible, admin-only and handles write failures\n";

$writeFailure = '';
$values = array('ZEROONERESTO_SIMPLE_RECEIPT'=>'1', 'FACTURE_TVAOPTION'=>'1');
$original=$values;
$result=$service->setTableTransfer($admin,true);
check(!$result['errors'] && $values['ZEROONERESTO_TABLE_TRANSFER']==='1','Transfer switch ON failed');
check($values['ZEROONERESTO_SIMPLE_RECEIPT']===$original['ZEROONERESTO_SIMPLE_RECEIPT'] && $values['FACTURE_TVAOPTION']===$original['FACTURE_TVAOPTION'],'Transfer switch changed another option');
$result=$service->setTableTransfer($admin,false);
check(!$result['errors'] && $values['ZEROONERESTO_TABLE_TRANSFER']==='0','Transfer switch OFF failed');
$writeFailure='ZEROONERESTO_TABLE_TRANSFER';
$result=$service->setTableTransfer($admin,true);
check($result['errors'] && $values['ZEROONERESTO_TABLE_TRANSFER']==='0','Failed transfer switch must preserve OFF');
echo "PASS: transfer switch is independent, reversible and handles write failures\n";

$writeFailure='';
$result=$service->setTableDoubleClick($admin,true);
check(!$result['errors'] && $values['ZEROONERESTO_TABLE_DOUBLECLICK']==='1','Double-click switch ON failed');
$result=$service->setTableDoubleClick($admin,false);
check(!$result['errors'] && $values['ZEROONERESTO_TABLE_DOUBLECLICK']==='0' && $values['ZEROONERESTO_TABLE_TRANSFER']==='0','Double-click switch must be independent');
echo "PASS: double-click switch is independent and reversible\n";

$result=$service->setOfflineMenu($admin,true);
check(!$result['errors'] && $values['ZEROONERESTO_QR_OFFLINE']==='1','Offline menu switch ON failed');
$result=$service->setOfflineMenu($admin,false);
check(!$result['errors'] && $values['ZEROONERESTO_QR_OFFLINE']==='0' && $values['ZEROONERESTO_TABLE_TRANSFER']==='0','Offline menu switch must be independent');
echo "PASS: offline menu switch is independent and reversible\n";

$result=$service->setDashboard($admin,true);
check(!$result['errors'] && $values['ZEROONERESTO_DASHBOARD']==='1','Dashboard switch ON failed');
$result=$service->setDashboard($admin,false);
check(!$result['errors'] && $values['ZEROONERESTO_DASHBOARD']==='0' && $values['ZEROONERESTO_QR_OFFLINE']==='0','Dashboard switch must remain independent');
echo "PASS: dashboard switch is independent and reversible\n";
