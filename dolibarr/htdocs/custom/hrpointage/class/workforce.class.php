<?php
declare(strict_types=1);

/** Planning, attendance and daily remuneration service. */
class HRWorkforce
{
    /** @var DoliDB Database connection. */
    private $db;
    /** @var int Current entity. */
    private $entity;

    /** @param DoliDB $db Connection. @param int $entity Current entity. */
    public function __construct($db, int $entity)
    {
        $this->db = $db;
        $this->entity = $entity;
    }

    /** @param string $sql Query. @return mixed Result. */
    public function query(string $sql)
    {
        $result = $this->db->query($sql);
        if (!$result) {
            dol_syslog(__METHOD__.': '.$this->db->lasterror(), LOG_ERR);
            throw new RuntimeException('HRDatabaseError');
        }
        return $result;
    }

    /** @return array<int,object> Active internal employees and default rates. */
    public function employees(): array
    {
        $sql = 'SELECT u.rowid, u.firstname, u.lastname, r.daily_rate, r.overtime_rate FROM '.$this->db->prefix().'user u';
        $sql .= ' LEFT JOIN '.$this->db->prefix().'hrpointage_rate r ON r.fk_employee=u.rowid AND r.entity='.$this->entity;
        $sql .= ' WHERE u.entity IN (0,'.$this->entity.') AND u.employee=1 AND u.statut=1 AND (u.fk_soc IS NULL OR u.fk_soc=0) ORDER BY u.lastname,u.firstname';
        $result = $this->query($sql);
        $employees = [];
        while ($employee = $this->db->fetch_object($result)) {
            $employees[(int) $employee->rowid] = $employee;
        }
        return $employees;
    }

    /** @param string $date ISO calendar date. @return bool Validity. */
    public static function validDate(string $date): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)) {
            return false;
        }
        return (int) $parts[1] >= 1970 && (int) $parts[1] <= 2100 && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    /** @param string $time HH:mm. @return int Minutes since midnight. */
    public static function minute(string $time): int
    {
        if (!preg_match('/^([01][0-9]|2[0-3]):([0-5][0-9])$/D', $time, $parts)) {
            throw new InvalidArgumentException('HRInvalidTime');
        }
        return (int) $parts[1] * 60 + (int) $parts[2];
    }

    /** @param int $minutes Minutes. @return string Clock value. */
    public static function clock(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes % 1440, 60), $minutes % 60);
    }

    /** @param string $date ISO date. @param int $offset Calendar days. @return string ISO date. */
    public static function day(string $date, int $offset): string
    {
        $value = new DateTimeImmutable($date.' 12:00:00');
        return $value->modify(sprintf('%+d days', $offset))->format('Y-m-d');
    }

    /** @return int First day of the week configured in Dolibarr (MAIN_START_WEEK: 0=Sunday ... 6=Saturday, default Monday). */
    public static function startWeek(): int
    {
        $value = function_exists('getDolGlobalInt') ? getDolGlobalInt('MAIN_START_WEEK', 1) : 1;
        return ($value >= 0 && $value <= 6) ? $value : 1;
    }

    /**
     * @param string $date Valid ISO reference date.
     * @param string $mode Either 'week' or 'month'.
     * @param int|null $startWeek First day of the week (0=Sunday ... 6=Saturday), null to use MAIN_START_WEEK.
     * @return array{0:string,1:string} First and last day of the displayed period.
     */
    public static function period(string $date, string $mode, ?int $startWeek = null): array
    {
        $calendar = new DateTimeImmutable($date);
        if ($mode === 'month') {
            return [$calendar->format('Y-m-01'), $calendar->format('Y-m-t')];
        }
        $first = ($startWeek === null || $startWeek < 0 || $startWeek > 6) ? self::startWeek() : $startWeek;
        // Number of days elapsed since the last configured first weekday (0 when the date is that day).
        $elapsed = ((int) $calendar->format('w') - $first + 7) % 7;
        $start = self::day($date, -$elapsed);
        return [$start, self::day($start, 6)];
    }

    /** @param string $date ISO date. @return bool True when the day is a non-working day according to Dolibarr MAIN_NON_WORKING_DAYS_INCLUDE_* settings. */
    public static function nonWorkingDay(string $date): bool
    {
        $names = ['SUNDAY', 'MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY'];
        $weekday = (int) (new DateTimeImmutable($date.' 12:00:00'))->format('w');
        $default = ($weekday === 0 || $weekday === 6) ? 1 : 0;
        return function_exists('getDolGlobalInt') ? getDolGlobalInt('MAIN_NON_WORKING_DAYS_INCLUDE_'.$names[$weekday], $default) === 1 : $default === 1;
    }

    /** @param string $start First day. @param string $end Last day. @return array<int,object> Shifts, including inactive employees. */
    public function shifts(string $start, string $end): array
    {
        if (!self::validDate($start) || !self::validDate($end) || $end < $start) {
            throw new InvalidArgumentException('HRInvalidPeriod');
        }
        $sql = 'SELECT s.*, d.amount AS manual_deduction, u.firstname, u.lastname FROM '.$this->db->prefix().'hrpointage_shift s';
        $sql .= ' LEFT JOIN '.$this->db->prefix().'hrpointage_deduction d ON d.entity=s.entity AND d.fk_shift=s.rowid';
        $sql .= ' LEFT JOIN '.$this->db->prefix().'user u ON u.rowid=s.fk_employee';
        $sql .= ' WHERE s.entity='.$this->entity." AND s.work_date >= '".$this->db->escape($start)."' AND s.work_date <= '".$this->db->escape($end)."' ORDER BY s.work_date,s.start_minute";
        $result = $this->query($sql);
        $rows = [];
        while ($row = $this->db->fetch_object($result)) {
            $rows[] = $row;
        }
        return $rows;
    }

    /** @param int $employee Employee. @param int $author Author. @param string $action Operation. @param array<string,mixed> $detail Changes. @return void */
    private function audit(int $employee, int $author, string $action, array $detail): void
    {
        $sql = 'INSERT INTO '.$this->db->prefix().'hrpointage_history (entity,fk_employee,fk_user_author,date_creation,action,detail) VALUES (';
        $sql .= $this->entity.','.$employee.','.$author.",'".$this->db->idate(dol_now())."','".$this->db->escape($action)."','".$this->db->escape(json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))."')";
        $this->query($sql);
    }

    /** @param int $employee Employee. @param float $rate Daily rate. @param int $author Author. @param null|string $overtimeRate Hourly overtime rate; null keeps it, blank clears it. @return void */
    public function setRate(int $employee, float $rate, int $author, ?string $overtimeRate = null): void
    {
        if (!isset($this->employees()[$employee]) || !is_finite($rate) || $rate < 0 || $rate > 100000000) {
            throw new InvalidArgumentException('HRInvalidRate');
        }
        if ($overtimeRate !== null && $overtimeRate !== '' && (!is_numeric($overtimeRate) || !is_finite((float) $overtimeRate) || (float) $overtimeRate < 0 || (float) $overtimeRate > 100000000)) {
            throw new InvalidArgumentException('HRInvalidOvertimeRate');
        }
        $this->db->begin();
        try {
            $sql = 'SELECT rowid,daily_rate'.($overtimeRate !== null ? ',overtime_rate' : '').' FROM '.$this->db->prefix().'hrpointage_rate WHERE entity='.$this->entity.' AND fk_employee='.$employee.' FOR UPDATE';
            $old = $this->db->fetch_object($this->query($sql));
            $overtimeSql = $overtimeRate === null ? '' : ($overtimeRate === '' ? 'NULL' : (string) (float) $overtimeRate);
            if ($old) {
                $sql = 'UPDATE '.$this->db->prefix().'hrpointage_rate SET daily_rate='.(float) $rate.($overtimeSql !== '' ? ',overtime_rate='.$overtimeSql : '').' WHERE rowid='.(int) $old->rowid.' AND entity='.$this->entity;
            } elseif ($overtimeSql !== '') {
                $sql = 'INSERT INTO '.$this->db->prefix().'hrpointage_rate (entity,fk_employee,daily_rate,overtime_rate) VALUES ('.$this->entity.','.$employee.','.(float) $rate.','.$overtimeSql.')';
            } else {
                $sql = 'INSERT INTO '.$this->db->prefix().'hrpointage_rate (entity,fk_employee,daily_rate) VALUES ('.$this->entity.','.$employee.','.(float) $rate.')';
            }
            $this->query($sql);
            $detail = ['before' => $old ?: null, 'daily_rate' => $rate];
            if ($overtimeRate !== null) {
                $detail['overtime_rate'] = $overtimeRate === '' ? null : (float) $overtimeRate;
            }
            $this->audit($employee, $author, 'rate', $detail);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    /** @param array<string,mixed> $data Shift values. @param int $author Author. @return void */
    public function save(array $data, int $author): void
    {
        $employee = (int) $data['employee'];
        $employees = $this->employees();
        if (!isset($employees[$employee]) || !self::validDate($data['date'])) {
            throw new InvalidArgumentException('HRInvalidEmployeeDate');
        }
        $start = self::minute($data['start']);
        $end = self::minute($data['end']);
        if ($end <= $start) {
            $end += 1440;
        }
        $break = (int) $data['break'];
        $late = (int) $data['late'];
        $duration = $end - $start - $break;
        if ($end - $start > 1440 || $break < 0 || $duration <= 0 || $late < 0 || $late > $duration || !in_array($data['attendance'], ['planned', 'present', 'late', 'absent', 'paidleave'], true) || ($data['attendance'] === 'late' && $late === 0)) {
            throw new InvalidArgumentException('HRInvalidShift');
        }
        if ($data['attendance'] !== 'late') {
            $late = 0;
        }
        if ($data['attendance'] !== 'planned' && $data['date'] > dol_print_date(dol_now(), '%Y-%m-%d')) {
            throw new InvalidArgumentException('HRFutureAttendance');
        }
        $this->db->begin();
        try {
            $this->query('SELECT rowid FROM '.$this->db->prefix().'user WHERE rowid='.$employee.' FOR UPDATE');
            $this->assertUnpaid($employee, $data['date']);
            $sql = 'SELECT * FROM '.$this->db->prefix().'hrpointage_shift WHERE entity='.$this->entity.' AND fk_employee='.$employee." AND work_date='".$this->db->escape($data['date'])."' FOR UPDATE";
            $old = $this->db->fetch_object($this->query($sql));
            if (($old && (int) $old->revision !== (int) $data['revision']) || (!$old && (int) $data['revision'] !== 0)) {
                throw new RuntimeException('HRConcurrentChange');
            }
            $rate = $data['rate'] === '' ? ($old ? $old->daily_rate : $employees[$employee]->daily_rate) : $data['rate'];
            if ($rate === null || !is_numeric($rate) || !is_finite((float) $rate) || (float) $rate < 0 || (float) $rate > 100000000) {
                throw new InvalidArgumentException('HRInvalidRate');
            }
            $oldDeduction = $old ? $this->db->fetch_object($this->query('SELECT amount FROM '.$this->db->prefix().'hrpointage_deduction WHERE entity='.$this->entity.' AND fk_shift='.(int) $old->rowid)) : null;
            $deduction = array_key_exists('deduction', $data) ? $data['deduction'] : ($oldDeduction ? $oldDeduction->amount : '');
            if ($data['attendance'] !== 'late') {
                $deduction = '';
            }
            if ($deduction !== '' && (!is_numeric($deduction) || !is_finite((float) $deduction) || (float) $deduction < 0 || (float) $deduction > (float) $rate || abs((float) $deduction - round((float) $deduction, 2)) > 0.000001)) {
                throw new InvalidArgumentException('HRInvalidDeduction');
            }
            // Reject shifts overlapping the previous or next calendar day.
            $neighbors = $this->shifts(self::day($data['date'], -1), self::day($data['date'], 1));
            foreach ($neighbors as $neighbor) {
                if ((int) $neighbor->fk_employee !== $employee || $neighbor->work_date === $data['date']) {
                    continue;
                }
                $offset = $neighbor->work_date < $data['date'] ? -1440 : 1440;
                if ($start < $offset + (int) $neighbor->end_minute && $end > $offset + (int) $neighbor->start_minute) {
                    throw new InvalidArgumentException('HROverlap');
                }
            }
            $sqlValues = 'start_minute='.$start.',end_minute='.$end.',break_minutes='.$break.',late_minutes='.$late;
            $sqlValues .= ",attendance='".$this->db->escape($data['attendance'])."',daily_rate=".(float) $rate.",note='".$this->db->escape($data['note'])."',fk_user_modif=".$author;
            if ($old) {
                $sql = 'UPDATE '.$this->db->prefix().'hrpointage_shift SET '.$sqlValues.',revision=revision+1 WHERE entity='.$this->entity.' AND rowid='.(int) $old->rowid;
            } else {
                $sql = 'INSERT INTO '.$this->db->prefix().'hrpointage_shift SET '.$sqlValues.',entity='.$this->entity.',fk_employee='.$employee.",work_date='".$this->db->escape($data['date'])."'";
            }
            $this->query($sql);
            $shiftId = $old ? (int) $old->rowid : (int) $this->db->last_insert_id($this->db->prefix().'hrpointage_shift');
            $this->query('DELETE FROM '.$this->db->prefix().'hrpointage_deduction WHERE entity='.$this->entity.' AND fk_shift='.$shiftId);
            if ($deduction !== '') {
                $this->query('INSERT INTO '.$this->db->prefix().'hrpointage_deduction (entity,fk_shift,amount) VALUES ('.$this->entity.','.$shiftId.','.(float) $deduction.')');
            }
            if ($old) {
                $old->manual_deduction = $oldDeduction ? $oldDeduction->amount : null;
            }
            $data['deduction'] = $deduction;
            $this->audit($employee, $author, 'shift', ['before' => $old ?: null, 'after' => $data]);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    /** @param int $id Shift. @param int $revision Expected revision. @param string $status Attendance. @param int $late Late minutes. @param int $author Author. @param null|string $deduction Optional manual amount; null preserves it, blank restores automatic deduction. @return void */
    public function attendance(int $id, int $revision, string $status, int $late, int $author, ?string $deduction = null): void
    {
        $shift = $this->db->fetch_object($this->query('SELECT * FROM '.$this->db->prefix().'hrpointage_shift WHERE entity='.$this->entity.' AND rowid='.$id));
        if (!$shift || (int) $shift->revision !== $revision) {
            throw new RuntimeException('HRConcurrentChange');
        }
        $data = [
            'employee' => (int) $shift->fk_employee, 'date' => $shift->work_date,
            'start' => self::clock((int) $shift->start_minute), 'end' => self::clock((int) $shift->end_minute),
            'break' => (int) $shift->break_minutes, 'late' => $late, 'attendance' => $status,
            'rate' => '', 'note' => $shift->note, 'revision' => $revision,
        ];
        if ($deduction !== null) {
            $data['deduction'] = $deduction;
        }
        $this->save($data, $author);
    }

    /** @param int $id Shift. @param int $revision Expected revision. @param int $author Author. @return void */
    public function delete(int $id, int $revision, int $author): void
    {
        $this->db->begin();
        try {
            $old = $this->db->fetch_object($this->query('SELECT * FROM '.$this->db->prefix().'hrpointage_shift WHERE entity='.$this->entity.' AND rowid='.$id));
            if ($old) {
                $this->query('SELECT rowid FROM '.$this->db->prefix().'user WHERE rowid='.(int) $old->fk_employee.' FOR UPDATE');
            }
            $old = $this->db->fetch_object($this->query('SELECT * FROM '.$this->db->prefix().'hrpointage_shift WHERE entity='.$this->entity.' AND rowid='.$id.' FOR UPDATE'));
            if (!$old || (int) $old->revision !== $revision) {
                throw new RuntimeException('HRConcurrentChange');
            }
            $this->assertUnpaid((int) $old->fk_employee, $old->work_date);
            $this->query('DELETE FROM '.$this->db->prefix().'hrpointage_deduction WHERE entity='.$this->entity.' AND fk_shift='.$id);
            $this->query('DELETE FROM '.$this->db->prefix().'hrpointage_shift WHERE entity='.$this->entity.' AND rowid='.$id);
            $this->audit((int) $old->fk_employee, $author, 'delete', ['before' => $old]);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    /** @param int $employee Employee. @param string $date Day. @return void */
    private function assertUnpaid(int $employee, string $date): void
    {
        $sql = 'SELECT rowid FROM '.$this->db->prefix().'hrpointage_paidday WHERE entity='.$this->entity.' AND fk_employee='.$employee." AND work_date='".$this->db->escape($date)."' FOR UPDATE";
        if ($this->db->fetch_object($this->query($sql))) {
            throw new RuntimeException('HRPaidDayLocked');
        }
    }

    /** @param object $shift Stored shift. @param bool $deductLate Apply proportional late deduction. @return array<string,float> Daily calculation. */
    public static function valuation(object $shift, bool $deductLate): array
    {
        $minutes = (int) $shift->end_minute - (int) $shift->start_minute - (int) $shift->break_minutes;
        $paid = in_array($shift->attendance, ['present', 'late', 'paidleave'], true);
        $deduction = $deductLate && $shift->attendance === 'late' && $minutes > 0 ? (float) $shift->daily_rate * (int) $shift->late_minutes / $minutes : 0.0;
        if ($shift->attendance === 'late' && isset($shift->manual_deduction)) {
            $deduction = (float) $shift->manual_deduction;
        }
        $worked = in_array($shift->attendance, ['present', 'late'], true) ? max(0, $minutes - (int) $shift->late_minutes) : 0;
        return ['planned_hours' => (float) ($minutes / 60), 'worked_hours' => (float) ($worked / 60), 'days' => $paid ? 1.0 : 0.0, 'base' => $paid ? (float) $shift->daily_rate : 0.0, 'deduction' => $deduction, 'amount' => round(($paid ? (float) $shift->daily_rate : 0.0) - $deduction, 2)];
    }

    /** @param string $start First day. @param string $end Last day. @param bool $deductLate Apply late deduction. @return array<int,array<string,mixed>> Employee totals. */
    public function totals(string $start, string $end, bool $deductLate): array
    {
        $totals = [];
        foreach ($this->employees() as $id => $employee) {
            $totals[$id] = ['employee' => trim($employee->firstname.' '.$employee->lastname), 'days' => 0, 'absent' => 0, 'pending' => 0, 'late' => 0, 'planned_hours' => 0, 'worked_hours' => 0, 'base' => 0, 'deduction' => 0, 'amount' => 0];
        }
        foreach ($this->shifts($start, $end) as $shift) {
            $id = (int) $shift->fk_employee;
            if (!isset($totals[$id])) {
                $totals[$id] = ['employee' => trim($shift->firstname.' '.$shift->lastname), 'days' => 0, 'absent' => 0, 'pending' => 0, 'late' => 0, 'planned_hours' => 0, 'worked_hours' => 0, 'base' => 0, 'deduction' => 0, 'amount' => 0];
            }
            foreach (self::valuation($shift, $deductLate) as $key => $value) {
                $totals[$id][$key] += $value;
            }
            $totals[$id]['absent'] += $shift->attendance === 'absent' ? 1 : 0;
            $totals[$id]['pending'] += $shift->attendance === 'planned' ? 1 : 0;
            $totals[$id]['late'] += (int) $shift->late_minutes;
        }
        return $totals;
    }
}
