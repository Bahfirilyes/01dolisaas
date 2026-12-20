<?php
declare(strict_types=1);

require_once __DIR__.'/workforce.class.php';
require_once __DIR__.'/advance.class.php';
require_once __DIR__.'/overtime.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';

/** Record salaries, their payments and bank debits through native Dolibarr objects. */
class HRPayroll
{
    /** @var DoliDB Database connection. */
    private $db;
    /** @var int Current entity. */
    private $entity;
    /** @var HRWorkforce Scheduling service. */
    private $workforce;
    /** @var HROvertime Overtime service. */
    private $overtime;
    /** @var bool Deduct every outstanding advance up to the period end, not only those dated within the period. */
    private $allAdvances = false;

    /** @param DoliDB $db Database. @param int $entity Current entity. */
    public function __construct($db, int $entity)
    {
        $this->db = $db;
        $this->entity = $entity;
        $this->workforce = new HRWorkforce($db, $entity);
        $this->overtime = new HROvertime($db, $entity);
    }

    /** @param bool $all Deduct older outstanding advances too. @return void */
    public function includeAllAdvances(bool $all): void
    {
        $this->allAdvances = $all;
    }

    /** @param string $start First date. @param string $end Last date. @return array<int,object> Outstanding advances to deduct for the period. */
    private function outstandingAdvances(string $start, string $end): array
    {
        return (new HRAdvance($this->db, $this->entity))->list($end, 0, false, $this->allAdvances ? '' : $start);
    }

    /** @return bool Whether the payment upgrade has been installed. */
    public function ready(): bool
    {
        return (bool) $this->db->query('SELECT rowid FROM '.$this->db->prefix().'hrpointage_payment WHERE 1=0')
            && (bool) $this->db->query('SELECT rowid FROM '.$this->db->prefix().'hrpointage_paidday WHERE 1=0')
            && (bool) $this->db->query('SELECT rowid FROM '.$this->db->prefix().'hrpointage_advance WHERE 1=0')
            && (bool) $this->db->query('SELECT rowid FROM '.$this->db->prefix().'hrpointage_recovery WHERE 1=0')
            && (bool) $this->db->query('SELECT rowid FROM '.$this->db->prefix().'hrpointage_deduction WHERE 1=0')
            && $this->overtime->ready();
    }

    /** @return object Valid bank account and payment method configuration. */
    public function configuration(): object
    {
        global $conf;
        if (!isModEnabled('bank') || !isModEnabled('salaries')) {
            throw new RuntimeException('HRPaymentModulesRequired');
        }
        $accountId = getDolGlobalInt('HRPOINTAGE_PAYMENT_ACCOUNT');
        $modeId = getDolGlobalInt('HRPOINTAGE_PAYMENT_MODE');
        $sql = 'SELECT a.rowid,a.ref,a.label,a.currency_code,a.courant,c.id AS mode_id,c.code AS mode_code,c.libelle AS mode_label';
        $sql .= ' FROM '.$this->db->prefix().'bank_account a JOIN '.$this->db->prefix().'c_paiement c ON c.id='.$modeId;
        $sql .= ' WHERE a.rowid='.$accountId.' AND a.entity='.$this->entity.' AND a.clos=0';
        $sql .= ' AND c.active=1 AND c.type IN (1,2,3) AND c.entity IN ('.getEntity('c_paiement').')';
        $account = $this->db->fetch_object($this->workforce->query($sql));
        // Older cash accounts may omit their currency and use the company's currency.
        if ($account && (int) $account->courant === 2 && empty($account->currency_code)) {
            $account->currency_code = $conf->currency;
        }
        if (!$account || $account->currency_code !== $conf->currency || ((int) $account->courant === 2 && $account->mode_code !== 'LIQ') || ((int) $account->courant !== 2 && $account->mode_code === 'LIQ')) {
            throw new RuntimeException('HRPaymentSetupRequired');
        }
        return $account;
    }

    /** @param string $start First date. @param string $end Last date. @return array<int,array<string,object>> Settled dates by employee. */
    public function paidDays(string $start, string $end): array
    {
        if (!HRWorkforce::validDate($start) || !HRWorkforce::validDate($end) || $end < $start) {
            throw new InvalidArgumentException('HRInvalidPeriod');
        }
        $sql = 'SELECT l.*,p.fk_salary,p.fk_payment AS native_payment,p.deduct_late AS paid_deduct_late FROM '.$this->db->prefix().'hrpointage_paidday l';
        $sql .= ' JOIN '.$this->db->prefix().'hrpointage_payment p ON p.rowid=l.fk_payment AND p.entity=l.entity';
        $sql .= ' WHERE l.entity='.$this->entity." AND l.work_date >= '".$this->db->escape($start)."' AND l.work_date <= '".$this->db->escape($end)."'";
        $result = $this->workforce->query($sql);
        $paid = [];
        while ($line = $this->db->fetch_object($result)) {
            $paid[(int) $line->fk_employee][$line->work_date] = $line;
        }
        return $paid;
    }

    /** @param string $start First date. @param string $end Last date. @param bool $deduct Late deduction. @return array<int,array<string,mixed>> Totals with recorded payments and unpaid amounts. */
    public function totals(string $start, string $end, bool $deduct): array
    {
        $totals = $this->workforce->totals($start, $end, $deduct);
        $paid = $this->paidDays($start, $end);
        $advances = $this->outstandingAdvances($start, $end);
        $balances = [];
        foreach ($advances as $advance) {
            $id = (int) $advance->fk_employee;
            $balances[$id] = ($balances[$id] ?? 0.0) + $advance->remaining;
            if (!isset($totals[$id])) {
                $totals[$id] = ['employee' => trim($advance->firstname.' '.$advance->lastname), 'days' => 0, 'absent' => 0, 'pending' => 0, 'late' => 0, 'planned_hours' => 0, 'worked_hours' => 0];
            }
        }
        $overtimeRows = $this->overtime->list($start, $end);
        foreach ($overtimeRows as $row) {
            $id = (int) $row->fk_employee;
            if (!isset($totals[$id])) {
                $totals[$id] = ['employee' => trim($row->firstname.' '.$row->lastname), 'days' => 0, 'absent' => 0, 'pending' => 0, 'late' => 0, 'planned_hours' => 0, 'worked_hours' => 0];
            }
        }
        foreach ($totals as &$total) {
            $total['overtime'] = 0.0;
            $total['overtime_hours'] = 0.0;
            $total['settled_overtime'] = 0;
            $total['paid'] = 0.0;
            $total['remaining'] = 0.0;
            $total['salary_id'] = 0;
            $total['base'] = 0.0;
            $total['deduction'] = 0.0;
            $total['advances_recovered'] = 0.0;
        }
        unset($total);
        foreach ($this->workforce->shifts($start, $end) as $shift) {
            $id = (int) $shift->fk_employee;
            $line = $paid[$id][$shift->work_date] ?? null;
            $valuation = HRWorkforce::valuation($shift, $line ? (bool) $line->paid_deduct_late : $deduct);
            $totals[$id]['base'] += $valuation['base'];
            $totals[$id]['deduction'] += $valuation['deduction'];
            if ($line) {
                $totals[$id]['paid'] += (float) $line->amount;
                $totals[$id]['salary_id'] = (int) $line->fk_salary;
                $totals[$id]['advances_recovered'] += max(0.0, $valuation['amount'] - (float) $line->amount);
            } else {
                $totals[$id]['remaining'] += $valuation['amount'];
            }
        }
        foreach ($overtimeRows as $row) {
            $id = (int) $row->fk_employee;
            $totals[$id]['overtime'] += (float) $row->amount;
            $totals[$id]['overtime_hours'] += $row->hours;
            if ((int) $row->fk_payment) {
                $totals[$id]['paid'] += (float) $row->paid_amount;
                $totals[$id]['settled_overtime']++;
                $totals[$id]['salary_id'] = (int) $row->fk_salary ?: $totals[$id]['salary_id'];
                $totals[$id]['advances_recovered'] += max(0.0, (float) $row->amount - (float) $row->paid_amount);
            } else {
                $totals[$id]['remaining'] += (float) $row->amount;
            }
        }
        foreach ($totals as $id => &$total) {
            $total['paid'] = round($total['paid'], 2);
            $total['unpaid_earnings'] = round($total['remaining'], 2);
            $total['advance_due'] = round(min($total['unpaid_earnings'], $balances[$id] ?? 0.0), 2);
            $total['advance_balance'] = round(max(0.0, ($balances[$id] ?? 0.0) - $total['advance_due']), 2);
            // Only advances still to deduct are shown; recovered ones disappear once paid.
            $total['advances'] = $total['advance_due'];
            $total['remaining'] = round($total['unpaid_earnings'] - $total['advance_due'], 2);
            $total['amount'] = round($total['paid'] + $total['remaining'], 2);
            $total['overtime'] = round($total['overtime'], 2);
            $total['settled_days'] = count($paid[$id] ?? []) + $total['settled_overtime'];
        }
        unset($total);
        return $totals;
    }

    /** @param string $start First date. @param string $end Last date. @param bool $deduct Late deduction. @param int $employee Employee, or zero for all. @return array<string,mixed> Reviewable payment proposal. */
    public function quote(string $start, string $end, bool $deduct, int $employee = 0): array
    {
        if (!HRWorkforce::validDate($start) || !HRWorkforce::validDate($end) || $end < $start || $end > HRWorkforce::day($start, 366)) {
            throw new InvalidArgumentException('HRInvalidPeriod');
        }
        $account = $this->configuration();
        $totals = $this->totals($start, $end, $deduct);
        $paid = $this->paidDays($start, $end);
        $people = [];
        $skipped = [];
        $sql = 'SELECT DISTINCT s.fk_user FROM '.$this->db->prefix().'salary s LEFT JOIN '.$this->db->prefix().'hrpointage_payment p ON p.fk_salary=s.rowid AND p.entity=s.entity';
        $sql .= ' WHERE s.entity='.$this->entity." AND s.datesp <= '".$this->db->escape($end)."' AND s.dateep >= '".$this->db->escape($start)."' AND p.rowid IS NULL";
        $externalResult = $this->workforce->query($sql);
        $external = [];
        while ($salary = $this->db->fetch_object($externalResult)) {
            $external[(int) $salary->fk_user] = true;
        }
        foreach ($totals as $id => $total) {
            if ($employee && $id !== $employee) {
                continue;
            }
            if (isset($external[$id])) {
                $skipped[$id] = ['name' => $total['employee'], 'reason' => 'HRExistingSalary'];
            } elseif ($total['pending'] > 0) {
                $skipped[$id] = ['name' => $total['employee'], 'reason' => 'HRPaymentPending'];
            } elseif ($total['unpaid_earnings'] > 0) {
                $people[$id] = ['name' => $total['employee'], 'amount' => $total['remaining'], 'earnings' => $total['unpaid_earnings'], 'advance_amount' => $total['advance_due'], 'advances' => [], 'days' => [], 'overtime' => []];
            }
        }
        foreach ($this->workforce->shifts($start, $end) as $shift) {
            $id = (int) $shift->fk_employee;
            if (!isset($people[$id]) || isset($paid[$id][$shift->work_date])) {
                continue;
            }
            $value = HRWorkforce::valuation($shift, $deduct)['amount'];
            // Include confirmed zero-value days to prevent their later modification and repayment.
            if (in_array($shift->attendance, ['present', 'late', 'paidleave'], true)) {
                $people[$id]['days'][] = ['id' => (int) $shift->rowid, 'revision' => (int) $shift->revision, 'date' => $shift->work_date, 'amount' => $value];
            }
        }
        foreach ($this->overtime->list($start, $end) as $row) {
            $id = (int) $row->fk_employee;
            if (isset($people[$id]) && !(int) $row->fk_payment) {
                $people[$id]['overtime'][] = ['id' => (int) $row->rowid, 'date' => $row->work_date, 'amount' => round((float) $row->amount, 2)];
            }
        }
        $advanceRows = $this->outstandingAdvances($start, $end);
        foreach ($people as $id => &$person) {
            $toRecover = $person['advance_amount'];
            foreach ($advanceRows as $advance) {
                if ((int) $advance->fk_employee !== $id || $toRecover <= 0) {
                    continue;
                }
                $amount = round(min($toRecover, $advance->remaining), 2);
                $person['advances'][] = ['id' => (int) $advance->rowid, 'amount' => $amount];
                $toRecover = round($toRecover - $amount, 2);
            }
            $toAllocate = $person['advance_amount'];
            foreach ($person['days'] as &$day) {
                $recovery = min($toAllocate, $day['amount']);
                $day['amount'] = round($day['amount'] - $recovery, 2);
                $toAllocate = round($toAllocate - $recovery, 2);
            }
            unset($day);
            foreach ($person['overtime'] as &$item) {
                $recovery = min($toAllocate, $item['amount']);
                $item['amount'] = round($item['amount'] - $recovery, 2);
                $toAllocate = round($toAllocate - $recovery, 2);
            }
            unset($item);
        }
        unset($person);
        ksort($people, SORT_NUMERIC);
        $proposal = ['start' => $start, 'end' => $end, 'deduct' => $deduct, 'all_advances' => $this->allAdvances, 'employee' => $employee, 'account' => $account, 'people' => $people, 'skipped' => $skipped, 'total' => round(array_sum(array_column($people, 'amount')), 2)];
        $proposal['fingerprint'] = hash('sha256', json_encode($proposal, JSON_THROW_ON_ERROR));
        return $proposal;
    }

    /** @param string $start First date. @param string $end Last date. @param bool $deduct Deduction. @param int $employee Employee, zero for all. @param string $fingerprint Confirmed proposal. @param string $paymentDate ISO payment date. @param string $reference Reference. @param User $author Author. @return int Number of recorded salaries. */
    public function pay(string $start, string $end, bool $deduct, int $employee, string $fingerprint, string $paymentDate, string $reference, $author): int
    {
        global $conf;
        if ((int) $conf->entity !== $this->entity || !empty($author->socid)) {
            throw new RuntimeException('HRPaymentPermissionRequired');
        }
        if (!$author->admin && (!$author->hasRight('hrpointage', 'workforce', 'read') || !$author->hasRight('hrpointage', 'workforce', 'payroll') || !$author->hasRight('salaries', 'write'))) {
            throw new RuntimeException('HRPaymentPermissionRequired');
        }
        if (!HRWorkforce::validDate($paymentDate) || $paymentDate > dol_print_date(dol_now(), '%Y-%m-%d') || dol_strlen($reference) > 50) {
            throw new InvalidArgumentException('HRInvalidPaymentDate');
        }
        require_once DOL_DOCUMENT_ROOT.'/salaries/class/salary.class.php';
        require_once DOL_DOCUMENT_ROOT.'/salaries/class/paymentsalary.class.php';
        $before = $this->quote($start, $end, $deduct, $employee);
        if (!$before['people']) {
            throw new RuntimeException('HRNothingToPay');
        }
        $this->db->begin();
        try {
            // Serialize with assignment, attendance and other salary payments for each employee.
            foreach (array_keys($before['people']) as $id) {
                $this->workforce->query('SELECT rowid FROM '.$this->db->prefix().'user WHERE rowid='.(int) $id.' FOR UPDATE');
            }
            // Lock the account so a concurrent closure or currency change cannot invalidate the debit.
            $this->workforce->query('SELECT rowid FROM '.$this->db->prefix().'bank_account WHERE rowid='.(int) $before['account']->rowid.' AND entity='.$this->entity.' FOR UPDATE');
            $proposal = $this->quote($start, $end, $deduct, $employee);
            if (!hash_equals($proposal['fingerprint'], $fingerprint)) {
                throw new RuntimeException('HRPaymentChanged');
            }
            $account = $proposal['account'];
            foreach ($proposal['people'] as $id => $person) {
                $salaryId = 0;
                $paymentId = 0;
                if ($person['amount'] > 0) {
                    $salary = new Salary($this->db);
                    $salary->fk_user = $id;
                    $salary->amount = $person['amount'];
                    $salary->label = 'HR Pointage '.$start.' / '.$end;
                    $salary->datesp = dol_stringtotime($start.' 12:00:00');
                    $salary->dateep = dol_stringtotime($end.' 12:00:00');
                    $salary->type_payment = (int) $account->mode_id;
                    $salary->accountid = (int) $account->rowid;
                    $salary->note = 'HR Pointage; '.($deduct ? 'late deduction enabled' : 'no late deduction');
                    $salaryId = $salary->create($author);
                    if ($salaryId <= 0) {
                        dol_syslog(__METHOD__.' Salary: '.$salary->error, LOG_ERR);
                        throw new RuntimeException('HRPaymentFailed');
                    }
                    $payment = new PaymentSalary($this->db);
                    $payment->fk_salary = $salaryId;
                    $payment->datep = dol_stringtotime($paymentDate.' 12:00:00');
                    $payment->amounts = [$salaryId => $person['amount']];
                    $payment->fk_typepayment = (int) $account->mode_id;
                    $payment->num_payment = $reference;
                    $payment->note = $salary->label;
                    $paymentId = $payment->create($author, 0);
                    if ($paymentId <= 0 || $payment->addPaymentToBank($author, 'payment_salary', '(SalaryPayment)', (int) $account->rowid, '', '') <= 0 || $salary->setPaid($author) <= 0) {
                        dol_syslog(__METHOD__.' Payment: '.$payment->error, LOG_ERR);
                        throw new RuntimeException('HRPaymentFailed');
                    }
                }
                $sql = 'INSERT INTO '.$this->db->prefix().'hrpointage_payment (entity,fk_employee,period_start,period_end,amount,currency_code,deduct_late,fk_account,fk_salary,fk_payment,date_payment,fk_user_author,date_creation) VALUES (';
                $sql .= $this->entity.','.$id.",'".$this->db->escape($start)."','".$this->db->escape($end)."',".(float) $person['amount'].",'".$this->db->escape($conf->currency)."',".(int) $deduct.','.(int) $account->rowid.','.$salaryId.','.$paymentId.",'".$this->db->escape($paymentDate)."',".(int) $author->id.",'".$this->db->idate(dol_now())."')";
                $this->workforce->query($sql);
                $recordId = (int) $this->db->last_insert_id($this->db->prefix().'hrpointage_payment');
                foreach ($person['advances'] as $advance) {
                    $sql = 'INSERT INTO '.$this->db->prefix().'hrpointage_recovery (entity,fk_advance,fk_payment,amount) VALUES (';
                    $sql .= $this->entity.','.$advance['id'].','.$recordId.','.(float) $advance['amount'].')';
                    $this->workforce->query($sql);
                }
                foreach ($person['days'] as $day) {
                    $sql = 'INSERT INTO '.$this->db->prefix().'hrpointage_paidday (entity,fk_employee,work_date,fk_shift,fk_payment,amount) VALUES (';
                    $sql .= $this->entity.','.$id.",'".$this->db->escape($day['date'])."',".$day['id'].','.$recordId.','.(float) $day['amount'].')';
                    $this->workforce->query($sql);
                }
                foreach ($person['overtime'] as $item) {
                    $sql = 'UPDATE '.$this->db->prefix().'hrpointage_overtime SET fk_payment='.$recordId.',paid_amount='.(float) $item['amount'];
                    $sql .= ' WHERE entity='.$this->entity.' AND rowid='.$item['id'].' AND fk_employee='.(int) $id.' AND fk_payment=0 AND canceled=0';
                    if ($this->db->affected_rows($this->workforce->query($sql)) !== 1) {
                        throw new RuntimeException('HRPaymentChanged');
                    }
                }
                $detail = ['start' => $start, 'end' => $end, 'amount' => $person['amount'], 'overtime' => count($person['overtime']), 'advances' => $person['advance_amount'], 'salary' => $salaryId, 'payment' => $paymentId, 'account' => (int) $account->rowid];
                $sql = 'INSERT INTO '.$this->db->prefix().'hrpointage_history (entity,fk_employee,fk_user_author,date_creation,action,detail) VALUES (';
                $sql .= $this->entity.','.$id.','.(int) $author->id.",'".$this->db->idate(dol_now())."','payment','".$this->db->escape(json_encode($detail, JSON_THROW_ON_ERROR))."')";
                $this->workforce->query($sql);
            }
            if (!$this->db->commit()) {
                throw new RuntimeException('HRPaymentFailed');
            }
            return count($proposal['people']);
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }
}
