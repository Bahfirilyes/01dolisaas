<?php
declare(strict_types=1);

/** Export the selected daily remuneration period as CSV. */
require __DIR__.'/../../main.inc.php';
require_once __DIR__.'/class/workforce.class.php';
require_once __DIR__.'/class/payroll.class.php';
/** @var DoliDB $db */
/** @var Conf $conf */
/** @var User $user */
/** @var Translate $langs */
'@phan-var-force DoliDB $db';
'@phan-var-force Conf $conf';
'@phan-var-force User $user';
'@phan-var-force Translate $langs';
if (!isModEnabled('hrpointage') || !empty($user->socid) || (!$user->admin && (!$user->hasRight('hrpointage', 'workforce', 'read') || !$user->hasRight('hrpointage', 'workforce', 'payroll')))) {
    accessforbidden();
}
$langs->load('workforce@hrpointage');
$start = GETPOST('from', 'alphanohtml');
$end = GETPOST('to', 'alphanohtml');
if (!HRWorkforce::validDate($start) || !HRWorkforce::validDate($end) || $end < $start || $end > HRWorkforce::day($start, 366)) {
    http_response_code(400);
    print dol_escape_htmltag($langs->transnoentities('HRInvalidPeriod'));
    exit;
}
$service = new HRWorkforce($db, (int) $conf->entity);
try {
    $payroll = new HRPayroll($db, (int) $conf->entity);
    $payroll->includeAllAdvances((bool) GETPOSTINT('all_advances'));
    $totals = $payroll->ready() ? $payroll->totals($start, $end, false) : $service->totals($start, $end, false);
    foreach ($totals as &$total) {
        $total += ['paid' => 0.0, 'remaining' => $total['amount'], 'advances' => 0.0, 'advance_balance' => 0.0, 'overtime' => 0.0, 'overtime_hours' => 0.0];
    }
    unset($total);
} catch (Throwable $error) {
    http_response_code(500);
    print dol_escape_htmltag($langs->transnoentities('HRDatabaseError'));
    exit;
}
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="hrpointage-'.$start.'-'.$end.'.csv"');
header('Cache-Control: private, no-store');
$output = fopen('php://output', 'w');
fwrite($output, "\xEF\xBB\xBF");
fputcsv($output, [$langs->transnoentities('HRFrom'), $start, $langs->transnoentities('HRTo'), $end, $conf->currency], ';', '"', '');
fputcsv($output, [$langs->transnoentities('HRNoDeduction')], ';', '"', '');
$columns = ['employee' => 'HREmployee', 'days' => 'HRPaidDays', 'absent' => 'HRAbsent', 'pending' => 'HRPending', 'late' => 'HRLateMinutes', 'planned_hours' => 'HRPlannedHours', 'worked_hours' => 'HRWorkedHours', 'base' => 'HRBase', 'deduction' => 'HRDeduction', 'overtime_hours' => 'HROvertimeHours', 'overtime' => 'HROvertime', 'advances' => 'HRAdvancesDeducted', 'advance_balance' => 'HRAdvanceCarryover', 'amount' => 'HRAmount', 'paid' => 'HRAlreadyPaid', 'remaining' => 'HRRemainingToPay'];
fputcsv($output, array_map(static function ($label) use ($langs) { return $langs->transnoentities($label); }, array_values($columns)), ';', '"', '');
foreach ($totals as $total) {
    $cells = [];
    foreach ($columns as $key => $label) {
        $value = $key === 'employee' ? $total[$key] : number_format((float) $total[$key], 2, '.', '');
        $cells[] = preg_match('/^[=+\-@\t\r\n]/', $value) ? "'".$value : $value;
    }
    fputcsv($output, $cells, ';', '"', '');
}
fclose($output);
$db->close();
