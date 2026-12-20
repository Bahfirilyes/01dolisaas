<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

/** Entity-scoped TakePOS sales and allocated cash receipts, without join multiplication. */
class ZeroOneRestoDashboard
{
    private $db;
    private $entity;
    private $currency;

    public function __construct($db, $entity, $currency)
    {
        $this->db = $db;
        $this->entity = (int) $entity;
        $this->currency = $currency;
    }

    public static function range($from, $to)
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $to)) throw new RuntimeException('RestoDashInvalidDates');
        $zone = new DateTimeZone('UTC');
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', $from, $zone);
        $end = DateTimeImmutable::createFromFormat('!Y-m-d', $to, $zone);
        if (!$start || !$end || $start->format('Y-m-d') !== $from || $end->format('Y-m-d') !== $to || $end < $start || $start->diff($end)->days > 365) {
            throw new RuntimeException('RestoDashInvalidDates');
        }
        $days = array();
        for ($date = $start; $date <= $end; $date = $date->modify('+1 day')) $days[] = $date->format('Y-m-d');
        return array('from'=>$from, 'to'=>$to, 'next'=>$end->modify('+1 day')->format('Y-m-d'), 'days'=>$days);
    }

    /**
     * First day of the week containing $date.
     *
     * @param string $date ISO date (Y-m-d)
     * @param int $startWeek First weekday, Dolibarr MAIN_START_WEEK convention (0=Sunday ... 6=Saturday)
     * @return string ISO date of the most recent $startWeek day on or before $date
     */
    public static function weekStart($date, $startWeek)
    {
        $startWeek = (int) $startWeek;
        if ($startWeek < 0 || $startWeek > 6) $startWeek = 1;
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $date, new DateTimeZone('UTC'));
        if (!$day || $day->format('Y-m-d') !== $date) throw new RuntimeException('RestoDashInvalidDates');
        $elapsed = ((int) $day->format('w') - $startWeek + 7) % 7;
        return $day->modify('-'.$elapsed.' days')->format('Y-m-d');
    }

    private function query($sql)
    {
        $result = $this->db->query($sql);
        if (!$result) {
            dol_syslog('01Resto dashboard: '.$this->db->lasterror(), LOG_ERR);
            throw new RuntimeException('RestoDashLoadError');
        }
        return $result;
    }

    private function rows($sql)
    {
        $result = $this->query($sql);
        $rows = array();
        while ($row = $this->db->fetch_object($result)) $rows[] = $row;
        return $rows;
    }

    private function base($terminal)
    {
        if (strlen($terminal) > 32) throw new RuntimeException('RestoDashInvalidTerminal');
        return "f.entity=".$this->entity." AND f.module_source='takepos'".($terminal !== '' ? " AND f.pos_source='".$this->db->escape($terminal)."'" : '');
    }

    private function issued($terminal)
    {
        return $this->base($terminal)." AND f.fk_statut IN (1,2) AND f.type IN (0,1,2) AND COALESCE(f.close_code,'')<>'replaced'";
    }

    public function terminals()
    {
        return $this->rows("SELECT DISTINCT pos_source AS terminal FROM ".MAIN_DB_PREFIX."facture WHERE entity=".$this->entity." AND module_source='takepos' AND pos_source IS NOT NULL AND pos_source<>'' ORDER BY pos_source");
    }

    public function load($from, $to, $terminal = '', $page = 0)
    {
        $range = self::range($from, $to);
        $issued = $this->issued($terminal);
        $where = $issued." AND f.datef>='".$from."' AND f.datef<='".$to."'";
        $ht = 'CASE WHEN f.type=2 THEN -ABS(f.total_ht) ELSE f.total_ht END';
        $ttc = 'CASE WHEN f.type=2 THEN -ABS(f.total_ttc) ELSE f.total_ttc END';
        $summary = $this->db->fetch_object($this->query('SELECT COUNT(*) AS documents, COALESCE(SUM(CASE WHEN f.type=2 THEN 0 ELSE 1 END),0) AS sales, COALESCE(SUM(CASE WHEN f.type=2 THEN 1 ELSE 0 END),0) AS credits, COALESCE(SUM('.$ht.'),0) AS revenue_ht, COALESCE(SUM('.$ttc.'),0) AS revenue_ttc, COALESCE(SUM(CASE WHEN f.type=2 THEN ABS(f.total_ttc) ELSE 0 END),0) AS credit_ttc, COALESCE(SUM(CASE WHEN f.type<>2 THEN f.total_ttc ELSE 0 END),0) AS gross_ttc FROM '.MAIN_DB_PREFIX.'facture f WHERE '.$where));
        $summary->average = $summary->sales > 0 ? (float) $summary->gross_ttc / (int) $summary->sales : 0.0;

        // Payment dates are local business days converted with Dolibarr's timezone helpers.
        $startParts = explode('-', $from);
        $nextParts = explode('-', $range['next']);
        $paymentStart = $this->db->idate(dol_mktime(0,0,0,(int)$startParts[1],(int)$startParts[2],(int)$startParts[0],'tzuserrel'));
        $paymentEnd = $this->db->idate(dol_mktime(0,0,0,(int)$nextParts[1],(int)$nextParts[2],(int)$nextParts[0],'tzuserrel'));
        $payments = $this->rows("SELECT COALESCE(cp.code,'') AS code, SUM(CASE WHEN f.type=2 THEN -ABS(pf.amount) ELSE pf.amount END) AS amount FROM ".MAIN_DB_PREFIX."paiement_facture pf JOIN ".MAIN_DB_PREFIX."paiement p ON p.rowid=pf.fk_paiement JOIN ".MAIN_DB_PREFIX."facture f ON f.rowid=pf.fk_facture LEFT JOIN ".MAIN_DB_PREFIX."c_paiement cp ON cp.id=p.fk_paiement WHERE ".$issued." AND p.entity=".$this->entity." AND p.datep>='".$this->db->escape($paymentStart)."' AND p.datep<'".$this->db->escape($paymentEnd)."' GROUP BY cp.code ORDER BY amount DESC");
        $summary->received = array_sum(array_map(static function ($p) { return (float) $p->amount; }, $payments));

        $pending = $this->db->fetch_object($this->query('SELECT COUNT(*) AS orders,COALESCE(SUM(f.total_ttc),0) AS amount FROM '.MAIN_DB_PREFIX.'facture f WHERE '.$this->base($terminal)." AND f.fk_statut=0 AND f.type IN (0,1) AND EXISTS (SELECT 1 FROM ".MAIN_DB_PREFIX.'facturedet d WHERE d.fk_facture=f.rowid)'));
        $daily = array_fill_keys($range['days'], 0.0);
        foreach ($this->rows('SELECT f.datef AS day,SUM('.$ttc.') AS amount FROM '.MAIN_DB_PREFIX.'facture f WHERE '.$where.' GROUP BY f.datef ORDER BY f.datef') as $day) $daily[$day->day] = (float) $day->amount;

        $products = $this->rows('SELECT d.fk_product,COALESCE(p.label,NULLIF(d.label,\'\'),\'—\') AS label, SUM(CASE WHEN f.type=2 OR d.total_ht<0 THEN -ABS(d.qty) ELSE d.qty END) AS quantity, SUM(CASE WHEN f.type=2 THEN -ABS(d.total_ht) ELSE d.total_ht END) AS revenue_ht FROM '.MAIN_DB_PREFIX.'facturedet d JOIN '.MAIN_DB_PREFIX.'facture f ON f.rowid=d.fk_facture LEFT JOIN '.MAIN_DB_PREFIX.'product p ON p.rowid=d.fk_product WHERE '.$where.' AND d.product_type IN (0,1) AND COALESCE(d.special_code,0)=0 AND d.fk_remise_except IS NULL GROUP BY d.fk_product,p.label,d.label ORDER BY quantity DESC,revenue_ht DESC'.$this->db->plimit(10,0));

        $pageSize = 50;
        $pages = max(1, (int) ceil((int) $summary->documents / $pageSize));
        $page = max(0, min((int) $page, $pages - 1));
        $sales = $this->rows('SELECT f.rowid,f.ref,f.datef,f.type,f.pos_source,f.fk_statut,f.paye,'.$ht.' AS total_ht,'.$ttc.' AS total_ttc FROM '.MAIN_DB_PREFIX.'facture f WHERE '.$where.' ORDER BY f.datef DESC,f.rowid DESC'.$this->db->plimit($pageSize, $page * $pageSize));

        $costs = null;
        if ($terminal === '') {
            require_once __DIR__.'/zeroonerestoprofit.class.php';
            $costs = (new ZeroOneRestoProfit($this->db, $this->entity))->compute($from, $to, (float) $summary->revenue_ht);
        }
        return array('summary'=>$summary,'payments'=>$payments,'pending'=>$pending,'daily'=>$daily,'products'=>$products,'sales'=>$sales,'costs'=>$costs,'page'=>$page,'pages'=>$pages,'range'=>$range);
    }
}
