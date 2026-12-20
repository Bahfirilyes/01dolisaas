<?php
declare(strict_types=1);

/** Run with php test/workforce_test.php; add --database for rollback-only integration checks. */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require_once __DIR__.'/../class/workforce.class.php';
$checks = 0;
/** @param bool $condition Expected condition. @param string $message Failure description. @return void */
function hrCheck(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    $checks++;
}
/** @param callable $operation Rejected operation. @param string $key Expected error. @return void */
function hrReject(callable $operation, string $key): void
{
    try {
        $operation();
    } catch (Throwable $error) {
        hrCheck($error->getMessage() === $key, 'Unexpected rejection: '.$error->getMessage());
        return;
    }
    throw new RuntimeException('Expected rejection: '.$key);
}
$shift = (object) ['start_minute' => 480, 'end_minute' => 960, 'break_minutes' => 60, 'late_minutes' => 30, 'daily_rate' => 2100, 'attendance' => 'late'];
hrCheck(HRWorkforce::valuation($shift, false)['amount'] === 2100.0, 'Late day without deduction');
hrCheck(HRWorkforce::valuation($shift, true)['amount'] === 1950.0, 'Late deduction excludes break');
hrCheck(HRWorkforce::valuation($shift, true)['worked_hours'] === 6.5, 'Confirmed hours');
foreach (['absent', 'planned'] as $status) {
    $shift->attendance = $status;
    hrCheck(HRWorkforce::valuation($shift, true)['amount'] === 0.0, 'Unpaid '.$status);
}
$shift->attendance = 'paidleave';
hrCheck(HRWorkforce::valuation($shift, true)['amount'] === 2100.0, 'Paid leave');
hrCheck(HRWorkforce::valuation($shift, true)['worked_hours'] === 0.0, 'Leave has no worked hours');
hrCheck(HRWorkforce::validDate('2024-02-29') && !HRWorkforce::validDate('2025-02-29'), 'Leap dates');
hrCheck(HRWorkforce::day('2026-12-31', 1) === '2027-01-01', 'Year transition');
hrCheck(HRWorkforce::clock(1560) === '02:00', 'Overnight clock');
hrCheck(HRWorkforce::minute('23:59') === 1439, 'Clock parsing');
hrReject(static function () { HRWorkforce::minute('24:00'); }, 'HRInvalidTime');
hrCheck(HRWorkforce::period('2026-11-23', 'week', 1) === ['2026-11-23', '2026-11-29'], 'Monday week from Monday');
hrCheck(HRWorkforce::period('2026-11-29', 'week', 1) === ['2026-11-23', '2026-11-29'], 'Monday week from Sunday');
hrCheck(HRWorkforce::period('2026-12-31', 'week', 1) === ['2026-12-28', '2027-01-03'], 'Monday week across years');
hrCheck(HRWorkforce::period('2026-11-28', 'week', 6) === ['2026-11-28', '2026-12-04'], 'Saturday week from Saturday');
hrCheck(HRWorkforce::period('2026-11-29', 'week', 6) === ['2026-11-28', '2026-12-04'], 'Saturday week from Sunday');
hrCheck(HRWorkforce::period('2026-12-04', 'week', 6) === ['2026-11-28', '2026-12-04'], 'Saturday week from Friday');
hrCheck(HRWorkforce::period('2026-12-02', 'week', 6) === ['2026-11-28', '2026-12-04'], 'Saturday week from Wednesday');
hrCheck(HRWorkforce::period('2027-01-01', 'week', 6) === ['2026-12-26', '2027-01-01'], 'Saturday week across years (Friday)');
hrCheck(HRWorkforce::period('2027-01-02', 'week', 6) === ['2027-01-02', '2027-01-08'], 'Saturday week starting in new year');
hrCheck(HRWorkforce::period('2026-11-28', 'week', 0) === ['2026-11-22', '2026-11-28'], 'Sunday week from Saturday');
hrCheck(HRWorkforce::period('2026-11-29', 'week', 0) === ['2026-11-29', '2026-12-05'], 'Sunday week from Sunday');
hrCheck(HRWorkforce::period('2026-11-29', 'week') === HRWorkforce::period('2026-11-29', 'week', HRWorkforce::startWeek()), 'Default uses configured first weekday');
hrCheck(HRWorkforce::period('2026-11-29', 'week', 9) === HRWorkforce::period('2026-11-29', 'week'), 'Invalid first weekday falls back to configuration');
hrCheck(HRWorkforce::period('2024-02-10', 'month') === ['2024-02-01', '2024-02-29'], 'Leap month period');

if (in_array('--database', $argv, true)) {
    require dirname(__DIR__, 3).'/master.inc.php';
    $service = new HRWorkforce($db, (int) $conf->entity);
    $db->begin();
    try {
        $login = 'hr_test_'.bin2hex(random_bytes(6));
        $service->query('INSERT INTO '.$db->prefix()."user (entity,login,lastname,employee,statut) VALUES (".(int) $conf->entity.",'".$db->escape($login)."','Workforce test',1,1)");
        $employee = (int) $db->last_insert_id($db->prefix().'user');
        $service->setRate($employee, 2100, $employee);
        $data = ['employee' => $employee, 'date' => '2020-02-01', 'start' => '08:00', 'end' => '16:00', 'break' => 60, 'late' => 0, 'attendance' => 'present', 'rate' => '', 'note' => 'Test', 'revision' => 0];
        $service->save($data, $employee);
        $service->setRate($employee, 3000, $employee);
        $rows = $service->shifts('2020-02-01', '2020-02-01');
        $row = array_values(array_filter($rows, static function ($row) use ($employee) { return (int) $row->fk_employee === $employee; }))[0];
        hrCheck((float) $row->daily_rate === 2100.0, 'Historical rate retained');
        $data['revision'] = 1;
        $data['attendance'] = 'late';
        $data['late'] = 30;
        $service->save($data, $employee);
        hrCheck($service->totals('2020-02-01', '2020-02-01', true)[$employee]['amount'] === 1950.0, 'Period salary');
        hrCheck($service->totals('2020-02-02', '2020-02-03', true)[$employee]['amount'] == 0, 'Other dates excluded');
        $other = new HRWorkforce($db, (int) $conf->entity + 1000000);
        hrCheck(count(array_filter($other->shifts('2020-02-01', '2020-02-01'), static function ($row) use ($employee) { return (int) $row->fk_employee === $employee; })) === 0, 'Entity isolation');
        hrReject(static function () use ($service, $data, $employee) { $service->save($data, $employee); }, 'HRConcurrentChange');
        $data['revision'] = 2;
        $data['attendance'] = 'absent';
        $service->save($data, $employee);
        hrCheck($service->totals('2020-02-01', '2020-02-01', true)[$employee]['amount'] === 0.0, 'Absence excludes daily rate');
        $night = $data;
        $night['date'] = '2020-02-02';
        $night['revision'] = 0;
        $night['attendance'] = 'present';
        $night['start'] = '22:00';
        $night['end'] = '06:00';
        $night['break'] = 0;
        $service->save($night, $employee);
        hrCheck($service->totals('2020-02-02', '2020-02-02', false)[$employee]['worked_hours'] === 8.0, 'Overnight duration');
        $overlap = $night;
        $overlap['date'] = '2020-02-03';
        $overlap['start'] = '05:00';
        $overlap['end'] = '13:00';
        hrReject(static function () use ($service, $overlap, $employee) { $service->save($overlap, $employee); }, 'HROverlap');
        $service->delete((int) $row->rowid, 3, $employee);
        hrCheck($service->totals('2020-02-01', '2020-02-01', true)[$employee]['days'] == 0, 'Deletion');
        $result = $service->query('SELECT COUNT(*) AS n FROM '.$db->prefix().'hrpointage_history WHERE fk_employee='.$employee.' AND entity='.(int) $conf->entity);
        hrCheck((int) $db->fetch_object($result)->n === 7, 'Audit trail');
        $nightRows = array_values(array_filter($service->shifts('2020-02-02', '2020-02-02'), static function ($item) use ($employee) { return (int) $item->fk_employee === $employee; }));
        $nightRow = $nightRows[0];
        $service->attendance((int) $nightRow->rowid, 1, 'late', 60, $employee);
        $updatedRows = array_values(array_filter($service->shifts('2020-02-02', '2020-02-02'), static function ($item) use ($employee) { return (int) $item->fk_employee === $employee; }));
        hrCheck($updatedRows[0]->attendance === 'late' && (int) $updatedRows[0]->late_minutes === 60, 'Quick attendance updates status');
        hrCheck((float) $updatedRows[0]->daily_rate === (float) $nightRow->daily_rate && $updatedRows[0]->note === $nightRow->note && (int) $updatedRows[0]->end_minute === 1800, 'Quick attendance preserves rate, note and overnight hours');
        hrReject(static function () use ($service, $nightRow, $employee) { $service->attendance((int) $nightRow->rowid, 1, 'absent', 0, $employee); }, 'HRConcurrentChange');
        $service->attendance((int) $nightRow->rowid, 2, 'absent', 0, $employee);
        hrCheck($service->totals('2020-02-02', '2020-02-02', true)[$employee]['amount'] === 0.0, 'Quick absence recalculates salary');
    } finally {
        $db->rollback();
    }
}
echo 'OK: '.$checks." checks\n";
