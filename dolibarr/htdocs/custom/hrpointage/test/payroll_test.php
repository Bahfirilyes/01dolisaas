<?php
declare(strict_types=1);

/** Integration test: all employees, salaries, bank entries and payments are rolled back. */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require __DIR__.'/workforce_test.php';
require dirname(__DIR__, 3).'/master.inc.php';
require_once __DIR__.'/../class/payroll.class.php';

/** Restrict bulk-payment tests to their disposable employees. */
class HRPayrollFixture extends HRPayroll
{
    /** @var array<int,int> Disposable employee ids. */
    public $employeeIds = [];

    /** @param string $start First date. @param string $end Last date. @param bool $deduct Deduction. @return array<int,array<string,mixed>> Disposable employee totals. */
    public function totals(string $start, string $end, bool $deduct): array
    {
        return array_intersect_key(parent::totals($start, $end, $deduct), array_flip($this->employeeIds));
    }
}

$conf->global->MAIN_DISABLE_ALL_MAILS = 1;
$conf->modules['salaries'] = 1;
$conf->modules['bank'] = 1;
$service = new HRWorkforce($db, (int) $conf->entity);
$payroll = new HRPayrollFixture($db, (int) $conf->entity);
$db->begin();
try {
    $employees = [];
    for ($i = 0; $i < 3; $i++) {
        $login = 'hr_pay_'.bin2hex(random_bytes(6));
        $service->query('INSERT INTO '.$db->prefix()."user (entity,login,lastname,employee,statut,admin) VALUES (".(int) $conf->entity.",'".$db->escape($login)."','Payroll integration test',1,1,1)");
        $employees[] = (int) $db->last_insert_id($db->prefix().'user');
    }
    $payroll->employeeIds = $employees;
    $user = new User($db);
    $user->fetch($employees[0]);
    $reference = 'HRT'.bin2hex(random_bytes(4));
    $service->query('INSERT INTO '.$db->prefix()."bank_account (entity,ref,label,fk_pays,currency_code,courant,clos) VALUES (".(int) $conf->entity.",'".$db->escape($reference)."','Payroll test account',1,'".$db->escape($conf->currency)."',1,0)");
    $accountId = (int) $db->last_insert_id($db->prefix().'bank_account');
    $mode = $db->fetch_object($service->query('SELECT id FROM '.$db->prefix()."c_paiement WHERE code='VIR' AND active=1 AND entity IN (".getEntity('c_paiement').') LIMIT 1'));
    hrCheck((bool) $mode, 'Transfer payment mode exists');
    $conf->global->HRPOINTAGE_PAYMENT_ACCOUNT = $accountId;
    $conf->global->HRPOINTAGE_PAYMENT_MODE = (int) $mode->id;
    foreach ($employees as $index => $employee) {
        $service->setRate($employee, 2100, (int) (int) $user->id);
        $service->save(['employee' => $employee, 'date' => '1997-02-01', 'start' => '08:00', 'end' => '16:00', 'break' => 60, 'late' => $index === 0 ? 30 : 0, 'attendance' => $index === 0 ? 'late' : ($index === 2 ? 'planned' : 'present'), 'rate' => '', 'note' => 'Payment test', 'revision' => 0], (int) (int) $user->id);
    }
    $quote = $payroll->quote('1997-02-01', '1997-02-01', true, $employees[0]);
    hrCheck($quote['total'] === 1950.0 && count($quote['people']) === 1, 'Individual quote');
    hrReject(static function () use ($payroll, $employees, $user) { $payroll->pay('1997-02-01', '1997-02-01', true, $employees[0], 'stale', '1997-02-02', 'Test', $user); }, 'HRPaymentChanged');
    hrCheck($payroll->totals('1997-02-01', '1997-02-01', true)[$employees[0]]['paid'] === 0.0, 'Stale confirmation makes no payment');
    hrCheck($payroll->pay('1997-02-01', '1997-02-01', true, $employees[0], $quote['fingerprint'], '1997-02-02', 'Test', $user) === 1, 'Individual salary payment');
    $total = $payroll->totals('1997-02-01', '1997-02-01', false)[$employees[0]];
    hrCheck($total['paid'] === 1950.0 && $total['remaining'] === 0.0 && $total['amount'] === 1950.0 && $total['deduction'] === 150.0, 'Recorded payment remains unchanged when late rule changes');
    $native = $db->fetch_object($service->query('SELECT s.paye,s.amount,p.fk_bank,b.amount AS debit,b.fk_account FROM '.$db->prefix().'salary s JOIN '.$db->prefix().'payment_salary p ON p.fk_salary=s.rowid JOIN '.$db->prefix().'bank b ON b.rowid=p.fk_bank WHERE s.rowid='.(int) $total['salary_id']));
    hrCheck((int) $native->paye === 1 && (float) $native->amount === 1950.0, 'Native salary marked paid');
    hrCheck((float) $native->debit === -1950.0 && (int) $native->fk_account === $accountId, 'Configured bank account debited');
    hrReject(static function () use ($payroll, $quote, $employees, $user) { $payroll->pay('1997-02-01', '1997-02-01', true, $employees[0], $quote['fingerprint'], '1997-02-02', 'Retry', $user); }, 'HRNothingToPay');
    $overlap = $payroll->quote('1997-01-27', '1997-02-02', false, $employees[0]);
    hrCheck($overlap['total'] === 0.0, 'Overlapping period cannot pay a day twice');
    $shift = array_values(array_filter($service->shifts('1997-02-01', '1997-02-01'), static function ($row) use ($employees) { return (int) $row->fk_employee === $employees[0]; }))[0];
    hrReject(static function () use ($service, $shift, $user) { $service->attendance((int) $shift->rowid, 1, 'absent', 0, (int) (int) $user->id); }, 'HRPaidDayLocked');
    hrReject(static function () use ($service, $shift, $user) { $service->delete((int) $shift->rowid, 1, (int) (int) $user->id); }, 'HRPaidDayLocked');
    $bulk = $payroll->quote('1997-02-01', '1997-02-01', true);
    hrCheck(count($bulk['people']) === 1 && isset($bulk['people'][$employees[1]]) && isset($bulk['skipped'][$employees[2]]), 'Bulk quote excludes paid and unconfirmed employees');
    hrCheck($payroll->pay('1997-02-01', '1997-02-01', true, 0, $bulk['fingerprint'], '1997-02-02', 'Bulk test', $user) === 1, 'Bulk payment');
    $bank = $db->fetch_object($service->query('SELECT SUM(amount) AS amount FROM '.$db->prefix().'bank WHERE fk_account='.$accountId));
    hrCheck((float) $bank->amount === -4050.0, 'No duplicate bank debit');
    $service->attendance((int) array_values(array_filter($service->shifts('1997-02-01', '1997-02-01'), static function ($row) use ($employees) { return (int) $row->fk_employee === $employees[2]; }))[0]->rowid, 1, 'present', 0, (int) $user->id);
    require_once DOL_DOCUMENT_ROOT.'/salaries/class/salary.class.php';
    $externalSalary = new Salary($db);
    $externalSalary->fk_user = $employees[2];
    $externalSalary->amount = 2100;
    $externalSalary->label = 'External salary test';
    $externalSalary->datesp = dol_stringtotime('1997-02-01 12:00:00');
    $externalSalary->dateep = $externalSalary->datesp;
    hrCheck($externalSalary->create($user) > 0, 'External native salary fixture');
    $existingQuote = $payroll->quote('1997-02-01', '1997-02-01', false, $employees[2]);
    hrCheck(!$existingQuote['people'] && $existingQuote['skipped'][$employees[2]]['reason'] === 'HRExistingSalary', 'Existing native salary prevents duplicate creation');
    $unauthorized = new User($db);
    $unauthorized->admin = 0;
    hrReject(static function () use ($payroll, $employees, $unauthorized) { $payroll->pay('1997-02-01', '1997-02-01', false, $employees[0], 'invalid', '1997-02-02', '', $unauthorized); }, 'HRPaymentPermissionRequired');
    $cashMode = $db->fetch_object($service->query('SELECT id FROM '.$db->prefix()."c_paiement WHERE code='LIQ' AND active=1 AND entity IN (".getEntity('c_paiement').') LIMIT 1'));
    hrCheck((bool) $cashMode, 'Cash payment mode exists');
    $service->query('UPDATE '.$db->prefix()."bank_account SET courant=2,currency_code='' WHERE rowid=".$accountId);
    $conf->global->HRPOINTAGE_PAYMENT_MODE = (int) $cashMode->id;
    hrCheck($payroll->configuration()->currency_code === $conf->currency, 'Blank legacy cash currency uses company currency');
    $service->save(['employee' => $employees[0], 'date' => '1997-02-03', 'start' => '08:00', 'end' => '16:00', 'break' => 0, 'late' => 0, 'attendance' => 'present', 'rate' => '', 'note' => 'Legacy cash test', 'revision' => 0], (int) $user->id);
    $cashQuote = $payroll->quote('1997-02-03', '1997-02-03', false, $employees[0]);
    hrCheck($payroll->pay('1997-02-03', '1997-02-03', false, $employees[0], $cashQuote['fingerprint'], '1997-02-03', 'Cash test', $user) === 1, 'Salary can debit a legacy cash account');
    $cashLine = $db->fetch_object($service->query('SELECT amount FROM '.$db->prefix()."bank WHERE fk_account=".$accountId." AND fk_type='LIQ'"));
    hrCheck((float) $cashLine->amount === -2100.0, 'Native cash debit recorded with cash payment method');
    $foreignCurrency = $conf->currency === 'USD' ? 'EUR' : 'USD';
    $service->query('UPDATE '.$db->prefix()."bank_account SET currency_code='".$db->escape($foreignCurrency)."' WHERE rowid=".$accountId);
    hrReject(static function () use ($payroll) { $payroll->configuration(); }, 'HRPaymentSetupRequired');
    $service->query('UPDATE '.$db->prefix()."bank_account SET courant=1,currency_code='".$db->escape($conf->currency)."' WHERE rowid=".$accountId);
    $conf->global->HRPOINTAGE_PAYMENT_MODE = (int) $mode->id;
    $service->query('UPDATE '.$db->prefix().'bank_account SET clos=1 WHERE rowid='.$accountId);
    hrReject(static function () use ($payroll) { $payroll->quote('1997-02-01', '1997-02-01', false); }, 'HRPaymentSetupRequired');
    $conf->global->HRPOINTAGE_PAYMENT_ACCOUNT = 0;
    hrReject(static function () use ($payroll) { $payroll->quote('1997-02-01', '1997-02-01', false); }, 'HRPaymentSetupRequired');
} finally {
    while ($db->transaction_opened > 1) {
        $db->rollback();
    }
    $db->rollback();
}
echo 'Payment integration OK: '.$checks." checks (all data rolled back)\n";
