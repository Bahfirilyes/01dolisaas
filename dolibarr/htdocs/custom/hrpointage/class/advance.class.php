<?php
declare(strict_types=1);

require_once __DIR__.'/workforce.class.php';

/** Track advances already handed to employees and their salary recoveries. */
class HRAdvance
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

    /** @param string $until Inclusive cutoff. @param int $employee Employee or zero for all. @param bool $includeClosed Include recovered and canceled advances. @param string $from Optional inclusive start date; blank for no lower bound. @return array<int,object> Advances ordered oldest first. */
    public function list(string $until, int $employee = 0, bool $includeClosed = false, string $from = ''): array
    {
        if (!HRWorkforce::validDate($until) || ($from !== '' && !HRWorkforce::validDate($from))) {
            throw new InvalidArgumentException('HRInvalidPeriod');
        }
        $sql = 'SELECT a.*,u.firstname,u.lastname,COALESCE(r.recovered,0) AS recovered FROM '.$this->db->prefix().'hrpointage_advance a';
        $sql .= ' LEFT JOIN '.$this->db->prefix().'user u ON u.rowid=a.fk_employee';
        $sql .= ' LEFT JOIN (SELECT fk_advance,SUM(amount) AS recovered FROM '.$this->db->prefix().'hrpointage_recovery WHERE entity='.$this->entity.' GROUP BY fk_advance) r ON r.fk_advance=a.rowid';
        $sql .= ' WHERE a.entity='.$this->entity." AND a.advance_date <= '".$this->db->escape($until)."'";
        if ($from !== '') {
            $sql .= " AND a.advance_date >= '".$this->db->escape($from)."'";
        }
        if ($employee) {
            $sql .= ' AND a.fk_employee='.$employee;
        }
        if (!$includeClosed) {
            $sql .= ' AND a.canceled=0 AND a.amount>COALESCE(r.recovered,0)';
        }
        $sql .= ' ORDER BY a.advance_date,a.rowid';
        $result = $this->workforce->query($sql);
        $rows = [];
        while ($row = $this->db->fetch_object($result)) {
            $row->remaining = $row->canceled ? 0.0 : round(max(0.0, (float) $row->amount - (float) $row->recovered), 2);
            $rows[] = $row;
        }
        return $rows;
    }

    /** @param int $employee Employee. @param string $date Day already disbursed. @param float $amount Advance. @param string $note Note. @param string $key Submission id. @param int $author Author. @return void */
    public function create(int $employee, string $date, float $amount, string $note, string $key, int $author): void
    {
        if (!isset($this->workforce->employees()[$employee]) || !HRWorkforce::validDate($date) || $date > dol_print_date(dol_now(), '%Y-%m-%d') || !is_finite($amount) || $amount <= 0 || $amount > 100000000 || abs($amount - round($amount, 2)) > 0.000001 || !preg_match('/^[a-f0-9]{64}$/D', $key) || dol_strlen($note) > 2000) {
            throw new InvalidArgumentException('HRInvalidAdvance');
        }
        $this->db->begin();
        try {
            $this->workforce->query('SELECT rowid FROM '.$this->db->prefix().'user WHERE rowid='.$employee.' FOR UPDATE');
            $existing = $this->db->fetch_object($this->workforce->query('SELECT rowid FROM '.$this->db->prefix().'hrpointage_advance WHERE entity='.$this->entity." AND submission_key='".$this->db->escape($key)."' FOR UPDATE"));
            if ($existing) {
                throw new RuntimeException('HRAdvanceDuplicate');
            }
            $sql = 'INSERT INTO '.$this->db->prefix().'hrpointage_advance (entity,fk_employee,advance_date,amount,note,submission_key,fk_user_author,date_creation) VALUES (';
            $sql .= $this->entity.','.$employee.",'".$this->db->escape($date)."',".(float) $amount.",'".$this->db->escape($note)."','".$this->db->escape($key)."',".$author.",'".$this->db->idate(dol_now())."')";
            $this->workforce->query($sql);
            $this->audit($employee, $author, 'advance', ['date' => $date, 'amount' => $amount, 'note' => $note]);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    /** @param int $id Advance. @param int $author Author. @return void */
    public function cancel(int $id, int $author): void
    {
        $before = $this->db->fetch_object($this->workforce->query('SELECT * FROM '.$this->db->prefix().'hrpointage_advance WHERE entity='.$this->entity.' AND rowid='.$id));
        if (!$before) {
            throw new RuntimeException('HRAdvanceLocked');
        }
        $this->db->begin();
        try {
            $this->workforce->query('SELECT rowid FROM '.$this->db->prefix().'user WHERE rowid='.(int) $before->fk_employee.' FOR UPDATE');
            $row = $this->db->fetch_object($this->workforce->query('SELECT * FROM '.$this->db->prefix().'hrpointage_advance WHERE entity='.$this->entity.' AND rowid='.$id.' FOR UPDATE'));
            $recovery = $this->db->fetch_object($this->workforce->query('SELECT rowid FROM '.$this->db->prefix().'hrpointage_recovery WHERE entity='.$this->entity.' AND fk_advance='.$id.' FOR UPDATE'));
            if (!$row || $row->canceled || $recovery) {
                throw new RuntimeException('HRAdvanceLocked');
            }
            $this->workforce->query('UPDATE '.$this->db->prefix().'hrpointage_advance SET canceled=1 WHERE entity='.$this->entity.' AND rowid='.$id);
            $this->audit((int) $row->fk_employee, $author, 'advancecancel', ['date' => $row->advance_date, 'amount' => (float) $row->amount]);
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
