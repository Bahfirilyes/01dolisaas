<?php
declare(strict_types=1);

require_once __DIR__.'/workforce.class.php';

/** Overtime hours entered manually and valued at each employee's overtime hourly rate. */
class HROvertime
{
    /** @var DoliDB Database connection. */
    private $db;
    /** @var int Current entity. */
    private $entity;
    /** @var HRWorkforce Database service. */
    private $workforce;

    /** @param DoliDB $db Connection. @param int $entity Current entity. */
    public function __construct($db, int $entity)
    {
        $this->db = $db;
        $this->entity = $entity;
        $this->workforce = new HRWorkforce($db, $entity);
    }

    /** @param float|int $minutes Duration in minutes. @return string Readable duration such as "1 h 30". */
    public static function duration($minutes): string
    {
        $minutes = (int) round((float) $minutes);
        if ($minutes < 60) {
            return $minutes.' min';
        }
        return intdiv($minutes, 60).' h'.($minutes % 60 ? ' '.sprintf('%02d', $minutes % 60) : '');
    }

    /** @return bool Whether the overtime upgrade has been installed. */
    public function ready(): bool
    {
        return (bool) $this->db->query('SELECT rowid FROM '.$this->db->prefix().'hrpointage_overtime WHERE 1=0')
            && (bool) $this->db->query('SELECT overtime_rate FROM '.$this->db->prefix().'hrpointage_rate WHERE 1=0');
    }

    /** @param string $start First day. @param string $end Last day. @param int $employee Employee or zero for all. @param bool $includeCanceled Include canceled entries. @return array<int,object> Entries ordered by date. */
    public function list(string $start, string $end, int $employee = 0, bool $includeCanceled = false): array
    {
        if (!HRWorkforce::validDate($start) || !HRWorkforce::validDate($end) || $end < $start) {
            throw new InvalidArgumentException('HRInvalidPeriod');
        }
        $sql = 'SELECT o.*,u.firstname,u.lastname,p.fk_salary FROM '.$this->db->prefix().'hrpointage_overtime o';
        $sql .= ' LEFT JOIN '.$this->db->prefix().'user u ON u.rowid=o.fk_employee';
        $sql .= ' LEFT JOIN '.$this->db->prefix().'hrpointage_payment p ON p.rowid=o.fk_payment AND p.entity=o.entity';
        $sql .= ' WHERE o.entity='.$this->entity." AND o.work_date >= '".$this->db->escape($start)."' AND o.work_date <= '".$this->db->escape($end)."'";
        if ($employee) {
            $sql .= ' AND o.fk_employee='.$employee;
        }
        if (!$includeCanceled) {
            $sql .= ' AND o.canceled=0';
        }
        $sql .= ' ORDER BY o.work_date,o.rowid';
        $result = $this->workforce->query($sql);
        $rows = [];
        while ($row = $this->db->fetch_object($result)) {
            $row->hours = (int) $row->minutes / 60;
            $rows[] = $row;
        }
        return $rows;
    }

    /** @param int $employee Employee. @param string $date Day worked. @param float $hours Overtime hours. @param string $note Note. @param string $key Submission id. @param int $author Author. @return void */
    public function create(int $employee, string $date, float $hours, string $note, string $key, int $author): void
    {
        $minutes = (int) round($hours * 60);
        if (!isset($this->workforce->employees()[$employee]) || !HRWorkforce::validDate($date) || $date > dol_print_date(dol_now(), '%Y-%m-%d') || !is_finite($hours) || $minutes <= 0 || $minutes > 1440 || abs($hours * 60 - $minutes) > 0.001 || !preg_match('/^[a-f0-9]{64}$/D', $key) || dol_strlen($note) > 2000) {
            throw new InvalidArgumentException('HRInvalidOvertime');
        }
        $this->db->begin();
        try {
            $this->workforce->query('SELECT rowid FROM '.$this->db->prefix().'user WHERE rowid='.$employee.' FOR UPDATE');
            $existing = $this->db->fetch_object($this->workforce->query('SELECT rowid FROM '.$this->db->prefix().'hrpointage_overtime WHERE entity='.$this->entity." AND submission_key='".$this->db->escape($key)."' FOR UPDATE"));
            if ($existing) {
                throw new RuntimeException('HROvertimeDuplicate');
            }
            $rate = $this->db->fetch_object($this->workforce->query('SELECT overtime_rate FROM '.$this->db->prefix().'hrpointage_rate WHERE entity='.$this->entity.' AND fk_employee='.$employee));
            if (!$rate || $rate->overtime_rate === null) {
                throw new RuntimeException('HROvertimeRateMissing');
            }
            $hourly = (float) $rate->overtime_rate;
            $amount = round($hourly * $minutes / 60, 2);
            $sql = 'INSERT INTO '.$this->db->prefix().'hrpointage_overtime (entity,fk_employee,work_date,minutes,hourly_rate,amount,note,submission_key,fk_user_author,date_creation) VALUES (';
            $sql .= $this->entity.','.$employee.",'".$this->db->escape($date)."',".$minutes.','.$hourly.','.$amount.",'".$this->db->escape($note)."','".$this->db->escape($key)."',".$author.",'".$this->db->idate(dol_now())."')";
            $this->workforce->query($sql);
            $this->audit($employee, $author, 'overtime', ['date' => $date, 'hours' => $minutes / 60, 'rate' => $hourly, 'amount' => $amount, 'note' => $note]);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    /** @param int $id Overtime entry. @param int $author Author. @return void */
    public function cancel(int $id, int $author): void
    {
        $before = $this->db->fetch_object($this->workforce->query('SELECT fk_employee FROM '.$this->db->prefix().'hrpointage_overtime WHERE entity='.$this->entity.' AND rowid='.$id));
        if (!$before) {
            throw new RuntimeException('HROvertimeLocked');
        }
        $this->db->begin();
        try {
            // Same lock order as payments: employee first, then the entry.
            $this->workforce->query('SELECT rowid FROM '.$this->db->prefix().'user WHERE rowid='.(int) $before->fk_employee.' FOR UPDATE');
            $row = $this->db->fetch_object($this->workforce->query('SELECT * FROM '.$this->db->prefix().'hrpointage_overtime WHERE entity='.$this->entity.' AND rowid='.$id.' FOR UPDATE'));
            if (!$row || $row->canceled || (int) $row->fk_payment) {
                throw new RuntimeException('HROvertimeLocked');
            }
            $this->workforce->query('UPDATE '.$this->db->prefix().'hrpointage_overtime SET canceled=1 WHERE entity='.$this->entity.' AND rowid='.$id);
            $this->audit((int) $row->fk_employee, $author, 'overtimecancel', ['date' => $row->work_date, 'hours' => (int) $row->minutes / 60, 'amount' => (float) $row->amount]);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    /** @param int $employee Employee. @param int $author Author. @param string $action Event. @param array<string,mixed> $detail Details. @return void */
    private function audit(int $employee, int $author, string $action, array $detail): void
    {
        $sql = 'INSERT INTO '.$this->db->prefix().'hrpointage_history (entity,fk_employee,fk_user_author,date_creation,action,detail) VALUES (';
        $sql .= $this->entity.','.$employee.','.$author.",'".$this->db->idate(dol_now())."','".$this->db->escape($action)."','".$this->db->escape(json_encode($detail, JSON_THROW_ON_ERROR))."')";
        $this->workforce->query($sql);
    }
}
