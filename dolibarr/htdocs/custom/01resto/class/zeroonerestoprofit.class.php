<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

/**
 * Estimated profit computed from standard Dolibarr documents, no manual entry:
 * sales (excl. tax) − validated supplier invoices − miscellaneous expenses (debit various payments) − labour.
 * Everything is counted on the date of the fact (invoice date, expense date, day worked), not the payment date.
 */
class ZeroOneRestoProfit
{
    /** @var DoliDB */
    private $db;
    /** @var int */
    private $entity;

    public function __construct($db, $entity)
    {
        $this->db = $db;
        $this->entity = (int) $entity;
    }

    /**
     * @param string $from Y-m-d
     * @param string $to Y-m-d
     * @param float $revenueHt Sales excluding tax over the period
     * @return array{revenue:float,purchases:float,purchase_count:int,expenses:float,expense_count:int,labour:float,labour_source:string,profit:float}
     */
    public function compute($from, $to, $revenueHt)
    {
        $purchases = $this->purchases($from, $to);
        $expenses = $this->expenses($from, $to);
        $labour = $this->labour($from, $to);
        $result = array(
            'revenue' => round((float) $revenueHt, 2),
            'purchases' => $purchases['amount'], 'purchase_count' => $purchases['count'],
            'expenses' => $expenses['amount'], 'expense_count' => $expenses['count'],
            'labour' => $labour['amount'], 'labour_source' => $labour['source'],
        );
        $result['profit'] = round($result['revenue'] - $result['purchases'] - $result['expenses'] - $result['labour'], 2);
        return $result;
    }

    /** Validated or paid supplier invoices (draft and abandoned excluded), credit notes deducted. */
    public function purchases($from, $to)
    {
        if (!isModEnabled('fournisseur') && !isModEnabled('supplier_invoice')) {
            return array('amount' => 0.0, 'count' => 0);
        }
        $sql = 'SELECT COUNT(*) AS nb, COALESCE(SUM(CASE WHEN f.type=2 THEN -ABS(f.total_ht) ELSE f.total_ht END),0) AS amount';
        $sql .= ' FROM '.$this->db->prefix().'facture_fourn f WHERE f.entity='.$this->entity.' AND f.fk_statut IN (1,2)';
        $sql .= " AND f.datef>='".$this->db->escape($from)."' AND f.datef<='".$this->db->escape($to)."'";
        $obj = $this->one($sql);
        return array('amount' => round((float) $obj->amount, 2), 'count' => (int) $obj->nb);
    }

    /** Debit various payments (money out, no invoice). */
    public function expenses($from, $to)
    {
        if (!isModEnabled('bank')) {
            return array('amount' => 0.0, 'count' => 0);
        }
        $sql = 'SELECT COUNT(*) AS nb, COALESCE(SUM(v.amount),0) AS amount FROM '.$this->db->prefix().'payment_various v';
        $sql .= ' WHERE v.entity='.$this->entity." AND v.sens=0 AND v.datep>='".$this->db->escape($from)." 00:00:00' AND v.datep<='".$this->db->escape($to)." 23:59:59'";
        $obj = $this->one($sql);
        return array('amount' => round((float) $obj->amount, 2), 'count' => (int) $obj->nb);
    }

    /**
     * Labour cost: with HR Pointage, gross earnings of the days actually worked in the period (paid or not, advances
     * being only early payment) plus overtime; other Dolibarr salaries are spread over their period's days.
     * @return array{amount:float,source:string} source: hrpointage, salaries or none
     */
    public function labour($from, $to)
    {
        $amount = 0.0;
        $source = 'none';
        $hrSalaries = array();
        $payroll = $this->hrPayroll();
        if ($payroll) {
            foreach ($payroll->totals($from, $to, false) as $total) {
                $amount += (float) $total['paid'] + (float) $total['advances_recovered'] + (float) $total['unpaid_earnings'];
            }
            $source = 'hrpointage';
            $res = $this->db->query('SELECT DISTINCT fk_salary FROM '.$this->db->prefix().'hrpointage_payment WHERE entity='.$this->entity);
            while ($res && ($obj = $this->db->fetch_object($res))) {
                $hrSalaries[] = (int) $obj->fk_salary;
            }
        }
        if (isModEnabled('salaries')) {
            $sql = 'SELECT rowid, amount, datesp, dateep, datep FROM '.$this->db->prefix().'salary WHERE entity='.$this->entity;
            $sql .= " AND COALESCE(datesp,datep)<='".$this->db->escape($to)."' AND COALESCE(dateep,datesp,datep)>='".$this->db->escape($from)."'";
            if ($hrSalaries) {
                $sql .= ' AND rowid NOT IN ('.implode(',', $hrSalaries).')';
            }
            $res = $this->db->query($sql);
            while ($res && ($obj = $this->db->fetch_object($res))) {
                $amount += self::spread((float) $obj->amount, (string) ($obj->datesp ?: $obj->datep), (string) ($obj->dateep ?: $obj->datesp ?: $obj->datep), $from, $to);
                $source = $source === 'none' ? 'salaries' : $source;
            }
        }
        return array('amount' => round($amount, 2), 'source' => $source);
    }

    /** Share of an amount covering [start,end] that falls into [from,to], pro rata of days. */
    public static function spread($amount, $start, $end, $from, $to)
    {
        if ($start === '' || $end < $start) {
            return 0.0;
        }
        $lo = max($start, $from);
        $hi = min($end, $to);
        if ($hi < $lo) {
            return 0.0;
        }
        $days = static function ($a, $b) {
            return (int) (new DateTimeImmutable($a))->diff(new DateTimeImmutable($b))->days + 1;
        };
        return $amount * $days($lo, $hi) / $days($start, $end);
    }

    /** @return HRPayroll|null */
    private function hrPayroll()
    {
        $file = dol_buildpath('/hrpointage/class/payroll.class.php', 0);
        if (!isModEnabled('hrpointage') || !is_file($file)) {
            return null;
        }
        require_once $file;
        $payroll = new HRPayroll($this->db, $this->entity);
        return $payroll->ready() ? $payroll : null;
    }

    private function one($sql)
    {
        $res = $this->db->query($sql);
        if (!$res) {
            throw new RuntimeException('01Resto profit: '.$this->db->lasterror());
        }
        return $this->db->fetch_object($res);
    }
}
