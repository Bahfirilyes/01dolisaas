<?php
declare(strict_types=1);

/** Collective planning and attendance management. */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    define('CSRFCHECK_WITH_TOKEN', '1');
}
require __DIR__.'/../../main.inc.php';
require_once __DIR__.'/class/workforce.class.php';
require_once __DIR__.'/class/payroll.class.php';
require_once __DIR__.'/class/overtime.class.php';

/** @var DoliDB $db */
/** @var Conf $conf */
/** @var User $user */
/** @var Translate $langs */
'@phan-var-force DoliDB $db';
'@phan-var-force Conf $conf';
'@phan-var-force User $user';
'@phan-var-force Translate $langs';
$langs->loadLangs(['workforce@hrpointage', 'banks', 'salaries']);
if (!empty($user->socid) || !isModEnabled('hrpointage')) {
    accessforbidden();
}
$canRead = $user->admin || $user->hasRight('hrpointage', 'workforce', 'read');
$canWrite = $user->admin || $user->hasRight('hrpointage', 'workforce', 'write');
$canPayroll = $user->admin || $user->hasRight('hrpointage', 'workforce', 'payroll');
$canPay = $canPayroll && ($user->admin || $user->hasRight('salaries', 'write'));
$view = GETPOST('view', 'aZ09');
if (!in_array($view, ['planning', 'attendance', 'overtime', 'advances', 'rates', 'payroll', 'history'], true)) {
    $view = 'planning';
}
if (!$canRead || (in_array($view, ['overtime', 'advances', 'rates', 'payroll', 'history'], true) && !$canPayroll)) {
    accessforbidden();
}
$service = new HRWorkforce($db, (int) $conf->entity);
$date = GETPOST('date', 'alphanohtml') ?: dol_print_date(dol_now(), '%Y-%m-%d');
if (!HRWorkforce::validDate($date)) {
    $date = dol_print_date(dol_now(), '%Y-%m-%d');
}
$mode = GETPOST('mode', 'aZ09') === 'month' ? 'month' : 'week';
$calendar = new DateTimeImmutable($date);
[$start, $end] = HRWorkforce::period($date, $mode);
$periodError = false;
if ($view === 'payroll') {
    $from = GETPOST('from', 'alphanohtml');
    $to = GETPOST('to', 'alphanohtml');
    if ($from !== '' || $to !== '') {
        if (!HRWorkforce::validDate($from) || !HRWorkforce::validDate($to) || $to < $from || $to > HRWorkforce::day($from, 366)) {
            $periodError = true;
            setEventMessages($langs->trans('HRInvalidPeriod'), null, 'errors');
        } else {
            $start = $from;
            $end = $to;
        }
    }
}
$baseUrl = dol_buildpath('/hrpointage/workforce.php', 1);
$returnUrl = $baseUrl.'?view='.urlencode($view).'&date='.urlencode($date).'&mode='.$mode;
$action = GETPOST('action', 'aZ09');
$formError = false;
$actionError = '';
$paymentReview = null;
$payrollService = new HRPayroll($db, (int) $conf->entity);
// By default only advances dated within the period are deducted; the box adds older unrecovered ones.
$payrollService->includeAllAdvances((bool) GETPOSTINT('all_advances'));
$advanceService = new HRAdvance($db, (int) $conf->entity);
$overtimeService = new HROvertime($db, (int) $conf->entity);
$paymentsReady = $view === 'payroll' && $payrollService->ready();
$paymentConfig = null;
$paymentSetupError = '';
if ($paymentsReady) {
    try {
        $paymentConfig = $payrollService->configuration();
    } catch (Throwable $error) {
        $paymentSetupError = $langs->trans($error->getMessage());
    }
}
$today = dol_print_date(dol_now(), '%Y-%m-%d');
if ($view === 'attendance') {
    $start = $date;
    $end = $date;
}

/* Actions */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action !== '') {
    try {
        if ($action === 'addovertime' || $action === 'cancelovertime') {
            if (!$canPayroll || $view !== 'overtime') {
                accessforbidden();
            }
            if ($action === 'cancelovertime') {
                if (!GETPOSTINT('confirm_cancel')) {
                    throw new RuntimeException('HROvertimeCancelConfirm');
                }
                $overtimeService->cancel(GETPOSTINT('overtime_id'), (int) $user->id);
            } else {
                // One duration field (not a time of day): 2, 1:30, 1h30, 1h, 1,5 or 1.5.
                $overtimeInput = str_replace(' ', '', GETPOST('overtime_hours', 'alphanohtml'));
                if (preg_match('/^([0-9]{1,2})(?:[:hH]([0-5]?[0-9])?)?$/D', $overtimeInput, $parts)) {
                    $overtimeMinutes = (int) $parts[1] * 60 + (int) ($parts[2] ?? 0);
                } elseif (preg_match('/^([0-9]{1,2})[.,]([0-9]{1,2})$/D', $overtimeInput, $parts)) {
                    $overtimeMinutes = (int) round(((float) ($parts[1].'.'.$parts[2])) * 60);
                } else {
                    throw new InvalidArgumentException('HRInvalidOvertime');
                }
                $overtimeService->create(GETPOSTINT('overtime_employee'), GETPOST('overtime_date', 'alphanohtml'), $overtimeMinutes / 60, GETPOST('overtime_note', 'alphanohtml'), GETPOST('submission_key', 'aZ09'), (int) $user->id);
            }
        } elseif ($action === 'addadvance' || $action === 'canceladvance') {
            if (!$canPayroll || $view !== 'advances') {
                accessforbidden();
            }
            if ($action === 'canceladvance') {
                if (!GETPOSTINT('confirm_cancel')) {
                    throw new RuntimeException('HRAdvanceCancelConfirm');
                }
                $advanceService->cancel(GETPOSTINT('advance_id'), (int) $user->id);
            } else {
                $amount = str_replace(',', '.', GETPOST('advance_amount', 'alphanohtml'));
                if (!is_numeric($amount)) {
                    throw new InvalidArgumentException('HRInvalidAdvance');
                }
                $advanceService->create(GETPOSTINT('advance_employee'), GETPOST('advance_date', 'alphanohtml'), (float) $amount, GETPOST('advance_note', 'alphanohtml'), GETPOST('submission_key', 'aZ09'), (int) $user->id);
            }
        } elseif ($action === 'reviewpay' || $action === 'confirmpay') {
            if (!$canPay || $view !== 'payroll') {
                accessforbidden();
            }
            if ($periodError || !$paymentsReady) {
                throw new RuntimeException($periodError ? 'HRInvalidPeriod' : 'HRPaymentUpgradeRequired');
            }
            if ($action === 'reviewpay') {
                $paymentReview = $payrollService->quote($start, $end, false, GETPOSTINT('pay_employee'));
            } else {
                if (!GETPOSTINT('confirm_debit')) {
                    throw new RuntimeException('HRPaymentConfirmationRequired');
                }
                $count = $payrollService->pay($start, $end, false, GETPOSTINT('pay_employee'), GETPOST('fingerprint', 'aZ09'), GETPOST('payment_date', 'alphanohtml'), GETPOST('payment_reference', 'alphanohtml'), $user);
                setEventMessages($langs->trans('HRPaymentsRecorded', $count), null, 'mesgs');
                header('Location: '.$baseUrl.'?'.http_build_query(['view' => 'payroll', 'date' => $date, 'mode' => $mode, 'from' => $start, 'to' => $end, 'all_advances' => GETPOSTINT('all_advances')]));
                exit;
            }
        } elseif ($action === 'save' || $action === 'delete') {
            if (!$canWrite) {
                accessforbidden();
            }
            if ($action === 'delete') {
                $service->delete(GETPOSTINT('shiftid'), GETPOSTINT('revision'), (int) $user->id);
            } else {
                $rate = GETPOST('daily_rate', 'alphanohtml');
                if ($rate !== '' && !is_numeric(str_replace(',', '.', $rate))) {
                    throw new InvalidArgumentException('HRInvalidRate');
                }
                $service->save([
                    'employee' => GETPOSTINT('employee'), 'date' => GETPOST('work_date', 'alphanohtml'),
                    'start' => GETPOST('start_time', 'alphanohtml'), 'end' => GETPOST('end_time', 'alphanohtml'),
                    'break' => GETPOSTINT('break_minutes'), 'late' => GETPOSTINT('late_minutes'),
                    'attendance' => GETPOST('attendance', 'aZ09'),
                    'deduction' => str_replace(',', '.', GETPOST('manual_deduction', 'alphanohtml')),
                    'rate' => $canPayroll ? str_replace(',', '.', $rate) : '',
                    'note' => GETPOST('note', 'restricthtml'), 'revision' => GETPOSTINT('revision'),
                ], (int) $user->id);
                $returnUrl = $baseUrl.'?'.http_build_query(['view' => 'planning', 'date' => GETPOST('work_date', 'alphanohtml'), 'mode' => $mode]);
            }
        } elseif ($action === 'attendance') {
            if (!$canWrite) {
                accessforbidden();
            }
            $service->attendance(GETPOSTINT('shiftid'), GETPOSTINT('revision'), GETPOST('attendance', 'aZ09'), GETPOSTINT('late_minutes'), (int) $user->id, GETPOSTISSET('manual_deduction') ? str_replace(',', '.', GETPOST('manual_deduction', 'alphanohtml')) : null);
        } elseif ($action === 'rate') {
            if (!$canPayroll) {
                accessforbidden();
            }
            $rate = str_replace(',', '.', GETPOST('daily_rate', 'alphanohtml'));
            if (!is_numeric($rate)) {
                throw new InvalidArgumentException('HRInvalidRate');
            }
            $overtimeRate = GETPOSTISSET('overtime_rate') ? str_replace(',', '.', GETPOST('overtime_rate', 'alphanohtml')) : null;
            $service->setRate(GETPOSTINT('employee'), (float) $rate, (int) $user->id, $overtimeRate);
        } else {
            throw new InvalidArgumentException('HRInvalidShift');
        }
        if ($action !== 'reviewpay') {
            setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
            header('Location: '.$returnUrl);
            exit;
        }
    } catch (Throwable $error) {
        $formError = true;
        $actionError = $langs->trans($error->getMessage());
        setEventMessages($actionError, null, 'errors');
    }
}

/* Views */
try {
    $employees = $service->employees();
    $activeEmployeeIds = array_keys($employees);
    $shifts = $service->shifts($start, $end);
} catch (Throwable $error) {
    llxHeader('', $langs->trans('HRWorkforce'));
    print '<div class="error">'.$langs->trans('HRInstallRequired').'</div>';
    llxFooter();
    $db->close();
    exit;
}
$grid = [];
$counts = array_fill_keys(['planned', 'present', 'late', 'absent', 'paidleave'], 0);
foreach ($shifts as $shift) {
    $grid[(int) $shift->fk_employee][$shift->work_date] = $shift;
    $counts[$shift->attendance]++;
    if (!isset($employees[(int) $shift->fk_employee])) {
        $employees[(int) $shift->fk_employee] = (object) ['rowid' => $shift->fk_employee, 'firstname' => $shift->firstname, 'lastname' => $shift->lastname, 'daily_rate' => null];
    }
}
$statusLabels = ['planned' => 'HRPlanned', 'present' => 'HRPresent', 'late' => 'HRLate', 'absent' => 'HRAbsent', 'paidleave' => 'HRPaidLeave'];
$selectedEmployee = GETPOSTINT('employee');
$selectedDate = GETPOST('work_date', 'alphanohtml');
$selected = $grid[$selectedEmployee][$selectedDate] ?? null;
$paidCalendar = in_array($view, ['planning', 'attendance'], true) && $payrollService->ready() ? $payrollService->paidDays($start, $end) : [];
$showEditor = !isset($paidCalendar[$selectedEmployee][$selectedDate]) && !GETPOSTINT('quick_assign') && $canWrite && (!$selectedEmployee || in_array($selectedEmployee, $activeEmployeeIds, true)) && $view === 'planning' && (GETPOSTINT('new') || $selectedEmployee || ($formError && $action === 'save'));
$draft = [
    'employee' => $selectedEmployee, 'work_date' => HRWorkforce::validDate($selectedDate) ? $selectedDate : $date,
    'start_time' => $selected ? HRWorkforce::clock((int) $selected->start_minute) : '08:00',
    'end_time' => $selected ? HRWorkforce::clock((int) $selected->end_minute) : '16:00',
    'break_minutes' => $selected ? (int) $selected->break_minutes : 0,
    'attendance' => $selected ? $selected->attendance : 'planned',
    'late_minutes' => $selected ? (int) $selected->late_minutes : 0,
    'manual_deduction' => $selected ? ($selected->manual_deduction ?? '') : '',
    'daily_rate' => $selected ? $selected->daily_rate : '', 'note' => $selected ? $selected->note : '',
    'revision' => $selected ? (int) $selected->revision : 0,
];
if ($formError && $action === 'save') {
    foreach (array_keys($draft) as $field) {
        $draft[$field] = GETPOST($field, 'alphanohtml');
    }
}
$days = [];
for ($day = $start; $day <= $end; $day = HRWorkforce::day($day, 1)) {
    $days[] = $day;
}
$previousDate = $view === 'attendance' ? HRWorkforce::day($date, -1) : ($mode === 'week' ? HRWorkforce::day($start, -7) : $calendar->modify('first day of previous month')->format('Y-m-d'));
$nextDate = $view === 'attendance' ? HRWorkforce::day($date, 1) : ($mode === 'week' ? HRWorkforce::day($start, 7) : $calendar->modify('first day of next month')->format('Y-m-d'));
$missingRates = count(array_filter(array_intersect_key($employees, array_flip($activeEmployeeIds)), static function ($employee) { return $employee->daily_rate === null; }));
$totals = $view === 'payroll' && !$periodError ? ($paymentsReady ? $payrollService->totals($start, $end, false) : $service->totals($start, $end, false)) : [];
foreach ($totals as &$total) {
    $total += ['paid' => 0.0, 'remaining' => $total['amount'], 'salary_id' => 0, 'unpaid_earnings' => $total['amount'], 'advances' => 0.0, 'advance_balance' => 0.0, 'settled_days' => 0, 'overtime' => 0.0, 'overtime_hours' => 0.0];
}
unset($total);
$remainingTotal = array_sum(array_column($totals, 'remaining'));
$paidTotal = array_sum(array_column($totals, 'paid'));
$unpaidEarningsTotal = array_sum(array_column($totals, 'unpaid_earnings'));
$advanceTotal = array_sum(array_column($totals, 'advances'));
$advanceRows = $view === 'advances' ? array_values(array_filter($advanceService->list($end, 0, true), static function ($row) use ($start) { return $row->advance_date >= $start || $row->remaining > 0; })) : [];
foreach ($advanceRows as $advance) {
    if (!isset($employees[(int) $advance->fk_employee])) {
        $employees[(int) $advance->fk_employee] = (object) ['rowid' => $advance->fk_employee, 'firstname' => $advance->firstname, 'lastname' => $advance->lastname, 'daily_rate' => null];
    }
}
$overtimeRows = $view === 'overtime' ? array_reverse($overtimeService->list($start, $end, 0, true)) : [];
foreach ($overtimeRows as $overtime) {
    if (!isset($employees[(int) $overtime->fk_employee])) {
        $employees[(int) $overtime->fk_employee] = (object) ['rowid' => $overtime->fk_employee, 'firstname' => $overtime->firstname, 'lastname' => $overtime->lastname, 'daily_rate' => null, 'overtime_rate' => null];
    }
}
$overtimeSubmissionKey = $formError && $action === 'addovertime' && preg_match('/^[a-f0-9]{64}$/D', GETPOST('submission_key', 'aZ09')) ? GETPOST('submission_key', 'aZ09') : bin2hex(random_bytes(32));
$advanceSubmissionKey = $formError && $action === 'addadvance' && preg_match('/^[a-f0-9]{64}$/D', GETPOST('submission_key', 'aZ09')) ? GETPOST('submission_key', 'aZ09') : bin2hex(random_bytes(32));
$grandTotal = array_sum(array_column($totals, 'amount'));
$pending = array_sum(array_column($totals, 'pending'));
$viewLabels = ['planning' => 'HRPlanning', 'attendance' => 'HRAttendance', 'overtime' => 'HROvertime', 'advances' => 'HRAdvances', 'payroll' => 'HRPayroll', 'rates' => 'HRDailyRates', 'history' => 'HRHistory'];
/** @param mixed $value Output. @return string Escaped HTML. */
function hrEsc($value): string
{
    return dol_escape_htmltag((string) $value);
}
/** @param array<string,mixed> $params Navigation parameters. @return string Escaped URL. */
function hrUrl(array $params = []): string
{
    global $baseUrl, $view, $date, $mode;
    return hrEsc($baseUrl.'?'.http_build_query(array_merge(['view' => $view, 'date' => $date, 'mode' => $mode, 'all_advances' => GETPOSTINT('all_advances')], $params)));
}
/** @param string $key Language key. @return string Localized HTML text. */
function hrText(string $key): string
{
    global $langs;
    return $langs->trans($key);
}
/** @param int $employee Employee or zero for all. @param string $action Payment action. @return void */
function hrPaymentFields(int $employee, string $action = 'reviewpay'): void
{
    global $start, $end, $date, $mode;
    $fields = ['token' => newToken(), 'view' => 'payroll', 'action' => $action, 'date' => $date, 'mode' => $mode, 'from' => $start, 'to' => $end, 'all_advances' => GETPOSTINT('all_advances'), 'pay_employee' => $employee];
    foreach ($fields as $name => $value) {
        print '<input type="hidden" name="'.hrEsc($name).'" value="'.hrEsc($value).'">';
    }
}
llxHeader('', $langs->trans($viewLabels[$view]));
require __DIR__.'/tpl/workforce.tpl.php';
llxFooter();
$db->close();
