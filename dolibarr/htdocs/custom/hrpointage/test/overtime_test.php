<?php
declare(strict_types=1);

/** Run payment regression checks, then test overtime entry, valuation and payment in a rollback-only fixture. */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require __DIR__.'/payroll_test.php';
require_once __DIR__.'/../class/overtime.class.php';
$db->begin();
try {
    $login = 'hr_ot_'.bin2hex(random_bytes(6));
    $service->query('INSERT INTO '.$db->prefix()."user (entity,login,lastname,employee,statut,admin) VALUES (".(int) $conf->entity.",'".$db->escape($login)."','Overtime test',1,1,1)");
    $employee = (int) $db->last_insert_id($db->prefix().'user');
    $user = new User($db);
    $user->fetch($employee);
    $author = (int) $user->id;
    $payroll = new HRPayrollFixture($db, (int) $conf->entity);
    $payroll->employeeIds = [$employee];
    $overtime = new HROvertime($db, (int) $conf->entity);
    $advances = new HRAdvance($db, (int) $conf->entity);
    $service->query('INSERT INTO '.$db->prefix()."bank_account (entity,ref,label,fk_pays,currency_code,courant,clos) VALUES (".(int) $conf->entity.",'HRO".bin2hex(random_bytes(4))."','Overtime test account',1,'".$db->escape($conf->currency)."',1,0)");
    $conf->global->HRPOINTAGE_PAYMENT_ACCOUNT = (int) $db->last_insert_id($db->prefix().'bank_account');
    hrCheck($overtime->ready(), 'Overtime tables installed');

    // Rate configuration: no overtime rate means no overtime entry.
    $service->setRate($employee, 2000, $author);
    hrReject(static function () use ($overtime, $employee, $author) { $overtime->create($employee, '1996-04-01', 2, '', bin2hex(random_bytes(32)), $author); }, 'HROvertimeRateMissing');
    hrReject(static function () use ($service, $employee, $author) { $service->setRate($employee, 2000, $author, '-5'); }, 'HRInvalidOvertimeRate');
    $service->setRate($employee, 2000, $author, '300');
    hrCheck((float) $service->employees()[$employee]->overtime_rate === 300.0, 'Overtime rate saved with daily rate');
    $service->setRate($employee, 2000, $author);
    hrCheck((float) $service->employees()[$employee]->overtime_rate === 300.0, 'Daily rate update keeps overtime rate');

    // Entry validation.
    foreach ([0.0, -1.0, 24.5, 1.3333] as $bad) {
        hrReject(static function () use ($overtime, $employee, $author, $bad) { $overtime->create($employee, '1996-04-01', $bad, '', bin2hex(random_bytes(32)), $author); }, 'HRInvalidOvertime');
    }
    hrReject(static function () use ($overtime, $employee, $author) { $overtime->create($employee, HRWorkforce::day(dol_print_date(dol_now(), '%Y-%m-%d'), 1), 1, '', bin2hex(random_bytes(32)), $author); }, 'HRInvalidOvertime');
    $key = bin2hex(random_bytes(32));
    $overtime->create($employee, '1996-04-01', 1.5, 'Service du soir', $key, $author);
    hrReject(static function () use ($overtime, $employee, $key, $author) { $overtime->create($employee, '1996-04-01', 1.5, 'Retry', $key, $author); }, 'HROvertimeDuplicate');
    $row = $overtime->list('1996-04-01', '1996-04-01', $employee)[0];
    hrCheck((int) $row->minutes === 90 && (float) $row->amount === 450.0 && (float) $row->hourly_rate === 300.0, 'Amount = hours x overtime rate');
    $service->setRate($employee, 2000, $author, '400');
    hrCheck((float) $overtime->list('1996-04-01', '1996-04-01', $employee)[0]->amount === 450.0, 'Recorded overtime keeps its rate');

    // Payroll: overtime alone, and overtime added to a worked day.
    $total = $payroll->totals('1996-04-01', '1996-04-01', false)[$employee];
    hrCheck($total['overtime'] === 450.0 && $total['overtime_hours'] === 1.5 && $total['remaining'] === 450.0, 'Overtime-only employee appears in payroll');
    hrCheck(!isset($payroll->totals('1996-04-02', '1996-04-02', false)[$employee]) || $payroll->totals('1996-04-02', '1996-04-02', false)[$employee]['overtime'] === 0.0, 'Overtime outside period excluded');
    $service->save(['employee' => $employee, 'date' => '1996-04-01', 'start' => '08:00', 'end' => '16:00', 'break' => 0, 'late' => 0, 'attendance' => 'present', 'rate' => '', 'note' => '', 'revision' => 0], $author);
    $overtime->create($employee, '1996-04-01', 2, 'Erreur', bin2hex(random_bytes(32)), $author);
    $mistake = $overtime->list('1996-04-01', '1996-04-01', $employee)[1];
    hrCheck($payroll->totals('1996-04-01', '1996-04-01', false)[$employee]['overtime'] === 1250.0, 'Several entries add up');
    $overtime->cancel((int) $mistake->rowid, $author);
    hrReject(static function () use ($overtime, $mistake, $author) { $overtime->cancel((int) $mistake->rowid, $author); }, 'HROvertimeLocked');
    hrCheck($payroll->totals('1996-04-01', '1996-04-01', false)[$employee]['remaining'] === 2450.0, 'Canceled overtime excluded, day + overtime summed');

    // Advance recovered across day and overtime, then payment locks the overtime.
    $advances->create($employee, '1996-04-01', 2200, 'Avance', bin2hex(random_bytes(32)), $author);
    $quote = $payroll->quote('1996-04-01', '1996-04-01', false, $employee);
    hrCheck($quote['people'][$employee]['earnings'] === 2450.0 && $quote['total'] === 250.0 && $quote['people'][$employee]['overtime'][0]['amount'] === 250.0, 'Advance allocated over day then overtime');
    $overtime->create($employee, '1996-04-01', 0.25, 'Late entry', bin2hex(random_bytes(32)), $author);
    hrReject(static function () use ($payroll, $quote, $employee, $user) { $payroll->pay('1996-04-01', '1996-04-01', false, $employee, $quote['fingerprint'], '1996-04-02', '', $user); }, 'HRPaymentChanged');
    $quote = $payroll->quote('1996-04-01', '1996-04-01', false, $employee);
    hrCheck($quote['total'] === 350.0, 'New overtime changes the proposal');
    $payroll->pay('1996-04-01', '1996-04-01', false, $employee, $quote['fingerprint'], '1996-04-02', '', $user);
    $total = $payroll->totals('1996-04-01', '1996-04-01', false)[$employee];
    hrCheck($total['paid'] === 350.0 && $total['remaining'] === 0.0 && $total['advances'] === 0.0 && $total['amount'] === 350.0 && $total['overtime'] === 550.0 && $total['salary_id'] > 0, 'Paid overtime totals');
    $paidRows = $overtime->list('1996-04-01', '1996-04-01', $employee);
    hrCheck(count(array_filter($paidRows, static function ($r) { return (int) $r->fk_payment > 0; })) === 2, 'Overtime linked to payment');
    hrReject(static function () use ($overtime, $paidRows, $author) { $overtime->cancel((int) $paidRows[0]->rowid, $author); }, 'HROvertimeLocked');
    hrReject(static function () use ($payroll, $employee) { $payroll->quote('1996-04-01', '1996-04-01', false, $employee)['people'][$employee] ?? throw new RuntimeException('HRNothingToPay'); }, 'HRNothingToPay');

    // Overtime added after a paid day is paid by the next payment of that period.
    $overtime->create($employee, '1996-04-01', 1, 'Oubli', bin2hex(random_bytes(32)), $author);
    $late = $payroll->quote('1996-04-01', '1996-04-01', false, $employee);
    hrCheck($late['total'] === 400.0 && !$late['people'][$employee]['days'], 'Forgotten overtime paid later without the settled day');
    $otherEntity = new HROvertime($db, (int) $conf->entity + 1000000);
    hrCheck(count($otherEntity->list('1996-04-01', '1996-04-01', $employee)) === 0, 'Overtime entity isolation');
} finally {
    while ($db->transaction_opened > 1) {
        $db->rollback();
    }
    $db->rollback();
}
echo 'Overtime OK: '.$checks." checks (all data rolled back)\n";
