<?php
declare(strict_types=1);

/** Run payment regression checks, then test advances and fixed deductions in a rollback-only fixture. */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require __DIR__.'/payroll_test.php';
$db->begin();
try {
    $login = 'hr_adv_'.bin2hex(random_bytes(6));
    $service->query('INSERT INTO '.$db->prefix()."user (entity,login,lastname,employee,statut,admin) VALUES (".(int) $conf->entity.",'".$db->escape($login)."','Advance test',1,1,1)");
    $employee = (int) $db->last_insert_id($db->prefix().'user');
    $user = new User($db);
    $user->fetch($employee);
    $author = (int) $user->id;
    $payroll = new HRPayrollFixture($db, (int) $conf->entity);
    $payroll->employeeIds = [$employee];
    // These scenarios exercise the "include older unrecovered advances" option.
    $payroll->includeAllAdvances(true);
    $advances = new HRAdvance($db, (int) $conf->entity);
    $service->query('INSERT INTO '.$db->prefix()."bank_account (entity,ref,label,fk_pays,currency_code,courant,clos) VALUES (".(int) $conf->entity.",'HRA".bin2hex(random_bytes(4))."','Advance test account',1,'".$db->escape($conf->currency)."',1,0)");
    $accountId = (int) $db->last_insert_id($db->prefix().'bank_account');
    $conf->global->HRPOINTAGE_PAYMENT_ACCOUNT = $accountId;
    $service->setRate($employee, 2100, $author);
    $data = ['employee' => $employee, 'date' => '1998-03-01', 'start' => '08:00', 'end' => '16:00', 'break' => 60, 'late' => 30, 'attendance' => 'late', 'rate' => '', 'note' => '', 'revision' => 0, 'deduction' => '200'];
    $service->save($data, $author);
    $shift = array_values(array_filter($service->shifts('1998-03-01', '1998-03-01'), static function ($row) use ($employee) { return (int) $row->fk_employee === $employee; }))[0];
    hrCheck(HRWorkforce::valuation($shift, true)['amount'] === 1900.0 && HRWorkforce::valuation($shift, false)['amount'] === 1900.0, 'Fixed deduction replaces proportional deduction');
    $service->attendance((int) $shift->rowid, 1, 'late', 30, $author, '0');
    hrCheck($payroll->totals('1998-03-01', '1998-03-01', true)[$employee]['deduction'] === 0.0, 'Explicit zero overrides proportional deduction');
    $service->attendance((int) $shift->rowid, 2, 'late', 30, $author, '');
    hrCheck($payroll->totals('1998-03-01', '1998-03-01', true)[$employee]['deduction'] === 150.0, 'Blank restores proportional rule');
    hrReject(static function () use ($service, $shift, $author) { $service->attendance((int) $shift->rowid, 3, 'late', 30, $author, '2101'); }, 'HRInvalidDeduction');
    $service->attendance((int) $shift->rowid, 3, 'late', 30, $author, '200');
    $key = bin2hex(random_bytes(32));
    $advances->create($employee, '1998-02-25', 500, 'Earlier week', $key, $author);
    hrReject(static function () use ($advances, $employee, $key, $author) { $advances->create($employee, '1998-02-25', 500, 'Retry', $key, $author); }, 'HRAdvanceDuplicate');
    $firstAdvance = $advances->list('1998-03-01', $employee)[0];
    $quote = $payroll->quote('1998-03-01', '1998-03-01', true, $employee);
    hrCheck($quote['people'][$employee]['earnings'] === 1900.0 && $quote['people'][$employee]['advance_amount'] === 500.0 && $quote['total'] === 1400.0, 'Earlier outstanding advance reduces current salary');
    $advances->create($employee, '1998-03-01', 100, 'Later entry', bin2hex(random_bytes(32)), $author);
    hrReject(static function () use ($payroll, $quote, $employee, $user) { $payroll->pay('1998-03-01', '1998-03-01', true, $employee, $quote['fingerprint'], '1998-03-02', '', $user); }, 'HRPaymentChanged');
    $quote = $payroll->quote('1998-03-01', '1998-03-01', true, $employee);
    $payroll->pay('1998-03-01', '1998-03-01', true, $employee, $quote['fingerprint'], '1998-03-02', '', $user);
    $total = $payroll->totals('1998-03-01', '1998-03-01', false)[$employee];
    hrCheck($total['paid'] === 1300.0 && $total['deduction'] === 200.0 && $total['advances'] === 0.0 && $total['remaining'] === 0.0, 'Payment deducts advances and manual lateness once; recovered advances no longer shown');
    hrCheck(count($advances->list('1998-03-01', $employee)) === 0, 'Recovered advances no longer outstanding');
    hrReject(static function () use ($advances, $firstAdvance, $author) { $advances->cancel((int) $firstAdvance->rowid, $author); }, 'HRAdvanceLocked');
    hrCheck($payroll->quote('1998-02-25', '1998-03-02', true, $employee)['total'] === 0.0, 'Overlapping salary period does not recover an advance twice');
    $advances->create($employee, '1998-03-02', 3000, 'Carry forward', bin2hex(random_bytes(32)), $author);
    $data['date'] = '1998-03-02';
    $data['attendance'] = 'present';
    $data['late'] = 0;
    $data['deduction'] = '';
    $service->save($data, $author);
    $zero = $payroll->quote('1998-03-02', '1998-03-02', false, $employee);
    hrCheck(count($zero['people']) === 1 && $zero['total'] === 0.0 && $zero['people'][$employee]['advance_amount'] === 2100.0, 'Full advance coverage is still settleable');
    $bankBefore = $db->fetch_object($service->query('SELECT COUNT(*) AS n FROM '.$db->prefix().'bank WHERE fk_account='.$accountId));
    $payroll->pay('1998-03-02', '1998-03-02', false, $employee, $zero['fingerprint'], '1998-03-03', '', $user);
    $bankAfter = $db->fetch_object($service->query('SELECT COUNT(*) AS n FROM '.$db->prefix().'bank WHERE fk_account='.$accountId));
    hrCheck((int) $bankBefore->n === (int) $bankAfter->n, 'Zero cash settlement creates no bank debit');
    $total = $payroll->totals('1998-03-02', '1998-03-02', false)[$employee];
    hrCheck($total['remaining'] === 0.0 && $total['settled_days'] === 1 && $total['advances'] === 0.0 && $total['advance_balance'] === 900.0, 'Excess advance carries forward');
    $data['date'] = '1998-03-03';
    $service->save($data, $author);
    $next = $payroll->quote('1998-03-03', '1998-03-03', false, $employee);
    hrCheck($next['total'] === 1200.0 && $next['people'][$employee]['advance_amount'] === 900.0, 'Next period recovers only the outstanding remainder');
    $payroll->includeAllAdvances(false);
    $periodOnly = $payroll->quote('1998-03-03', '1998-03-03', false, $employee);
    hrCheck($periodOnly['total'] === 2100.0 && $periodOnly['people'][$employee]['advance_amount'] === 0.0 && $payroll->totals('1998-03-03', '1998-03-03', false)[$employee]['advances'] === 0.0, 'Default: advances from earlier periods are not deducted');
    hrCheck($periodOnly['fingerprint'] !== $next['fingerprint'], 'Advance option is part of the confirmed proposal');
    hrReject(static function () use ($payroll, $next, $employee, $user) { $payroll->pay('1998-03-03', '1998-03-03', false, $employee, $next['fingerprint'], '1998-03-04', '', $user); }, 'HRPaymentChanged');
    $advances->create($employee, '1998-03-03', 300, 'Same day', bin2hex(random_bytes(32)), $author);
    hrCheck($payroll->quote('1998-03-03', '1998-03-03', false, $employee)['people'][$employee]['advance_amount'] === 300.0, 'Default: advances dated within the period are deducted');
    $payroll->includeAllAdvances(true);
    $advances->cancel((int) array_values(array_filter($advances->list('1998-03-03', $employee), static function ($a) { return $a->note === 'Same day'; }))[0]->rowid, $author);
    $advances->create($employee, '1998-03-04', 50, 'Outside period', bin2hex(random_bytes(32)), $author);
    hrCheck($payroll->quote('1998-03-03', '1998-03-03', false, $employee)['total'] === 1200.0, 'Advances after cutoff do not affect current salary');
    $latest = $advances->list('1998-03-04', $employee);
    $cancel = $latest[count($latest) - 1];
    $advances->cancel((int) $cancel->rowid, $author);
    hrCheck(count($advances->list('1998-03-04', $employee)) === 1, 'Unrecovered advance cancellation retains earlier balance');
    $otherEntity = new HRAdvance($db, (int) $conf->entity + 1000000);
    hrCheck(count($otherEntity->list('1998-03-04', $employee)) === 0, 'Advance entity isolation');
} finally {
    while ($db->transaction_opened > 1) {
        $db->rollback();
    }
    $db->rollback();
}
echo 'Advances and deductions OK: '.$checks." checks (all data rolled back)\n";
