<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

/**
 * Remove taxes from purchases too: purchase VAT comes from the supplier's VAT status, product and
 * supplier-price rates and the active VAT dictionary, which the sales-side constants do not cover.
 * Every change is recorded in a snapshot so that disabling the option restores the previous data.
 */
class ZeroOneRestoPurchaseTax
{
    /** @var DoliDB */
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /** @return array<string,mixed> Snapshot of the rows changed. */
    public function disable()
    {
        global $mysoc;
        $p = $this->db->prefix();
        $country = (int) $mysoc->country_id;
        $snapshot = array('rates' => array(), 'zero_rate' => null, 'products' => array(), 'supplier_prices' => array(), 'suppliers' => array());

        // VAT dictionary: keep only a 0% rate selectable for the company's country.
        $where = ' WHERE fk_pays='.$country.' AND entity IN ('.getEntity('c_tva').')';
        foreach ($this->rows('SELECT rowid FROM '.$p.'c_tva'.$where.' AND active=1 AND (taux<>0 OR localtax1<>0 OR localtax2<>0)') as $row) {
            $snapshot['rates'][] = (int) $row->rowid;
        }
        if ($snapshot['rates']) {
            $this->exec('UPDATE '.$p.'c_tva SET active=0 WHERE rowid IN ('.implode(',', $snapshot['rates']).')');
        }
        $zero = $this->rows('SELECT rowid,active FROM '.$p.'c_tva'.$where." AND taux=0 AND localtax1='0' AND localtax2='0' ORDER BY active DESC, rowid");
        if (!$zero) {
            global $conf;
            $this->exec('INSERT INTO '.$p."c_tva (entity,fk_pays,code,taux,localtax1,localtax1_type,localtax2,localtax2_type,recuperableonly,note,active) VALUES (".((int) $conf->entity).','.$country.",'',0,'0','0','0','0',0,'01Resto',1)");
            $snapshot['zero_rate'] = array('id' => (int) $this->db->last_insert_id($p.'c_tva'), 'created' => 1);
        } elseif (!(int) $zero[0]->active) {
            $this->exec('UPDATE '.$p.'c_tva SET active=1 WHERE rowid='.((int) $zero[0]->rowid));
            $snapshot['zero_rate'] = array('id' => (int) $zero[0]->rowid, 'created' => 0);
        }

        // Products and supplier prices: their stored rate is the default on purchase lines.
        $columns = 'rowid,tva_tx,default_vat_code,localtax1_tx,localtax1_type,localtax2_tx,localtax2_type';
        $taxed = ' WHERE (tva_tx<>0 OR localtax1_tx<>0 OR localtax2_tx<>0)';
        $zeroSet = " SET tva_tx=0,default_vat_code=NULL,localtax1_tx=0,localtax1_type='0',localtax2_tx=0,localtax2_type='0'";
        foreach (array('products' => 'product', 'supplier_prices' => 'product_fournisseur_price') as $key => $table) {
            $filter = $taxed.' AND entity IN ('.getEntity($table === 'product' ? 'product' : 'productsupplierprice').')';
            foreach ($this->rows('SELECT '.$columns.' FROM '.$p.$table.$filter) as $row) {
                $snapshot[$key][(int) $row->rowid] = array($row->tva_tx, $row->default_vat_code, $row->localtax1_tx, $row->localtax1_type, $row->localtax2_tx, $row->localtax2_type);
            }
            if ($snapshot[$key]) {
                $this->exec('UPDATE '.$p.$table.$zeroSet.' WHERE rowid IN ('.implode(',', array_keys($snapshot[$key])).')');
            }
        }

        // Suppliers: a supplier not subject to VAT always gives a 0% default rate.
        foreach ($this->rows('SELECT rowid,tva_assuj FROM '.$p.'societe WHERE fournisseur=1 AND (tva_assuj IS NULL OR tva_assuj<>0) AND entity IN ('.getEntity('societe').')') as $row) {
            $snapshot['suppliers'][(int) $row->rowid] = $row->tva_assuj;
        }
        if ($snapshot['suppliers']) {
            $this->exec('UPDATE '.$p.'societe SET tva_assuj=0 WHERE rowid IN ('.implode(',', array_keys($snapshot['suppliers'])).')');
        }
        return $snapshot;
    }

    /**
     * Undo disable(). Rows edited since (rate no longer 0, supplier made VAT liable again) are left as they are.
     * @param array<string,mixed> $snapshot
     */
    public function restore($snapshot)
    {
        $p = $this->db->prefix();
        if (!empty($snapshot['rates'])) {
            $this->exec('UPDATE '.$p.'c_tva SET active=1 WHERE rowid IN ('.implode(',', array_map('intval', $snapshot['rates'])).')');
        }
        if (!empty($snapshot['zero_rate'])) {
            $id = (int) $snapshot['zero_rate']['id'];
            $this->exec($snapshot['zero_rate']['created'] ? 'DELETE FROM '.$p.'c_tva WHERE rowid='.$id : 'UPDATE '.$p.'c_tva SET active=0 WHERE rowid='.$id);
        }
        foreach (array('products' => 'product', 'supplier_prices' => 'product_fournisseur_price') as $key => $table) {
            foreach ((array) ($snapshot[$key] ?? array()) as $id => $v) {
                $sql = 'UPDATE '.$p.$table.' SET tva_tx='.((float) $v[0]).',default_vat_code='.($v[1] === null ? 'NULL' : "'".$this->db->escape($v[1])."'");
                $sql .= ','.'localtax1_tx='.((float) $v[2]).",localtax1_type='".$this->db->escape((string) $v[3])."',localtax2_tx=".((float) $v[4]).",localtax2_type='".$this->db->escape((string) $v[5])."'";
                $this->exec($sql.' WHERE rowid='.((int) $id).' AND tva_tx=0 AND localtax1_tx=0 AND localtax2_tx=0');
            }
        }
        foreach ((array) ($snapshot['suppliers'] ?? array()) as $id => $value) {
            $this->exec('UPDATE '.$p.'societe SET tva_assuj='.($value === null ? 'NULL' : (int) $value).' WHERE rowid='.((int) $id).' AND tva_assuj=0');
        }
    }

    /** @return array<int,object> */
    private function rows($sql)
    {
        $res = $this->exec($sql);
        $rows = array();
        while ($obj = $this->db->fetch_object($res)) {
            $rows[] = $obj;
        }
        return $rows;
    }

    private function exec($sql)
    {
        $res = $this->db->query($sql);
        if (!$res) {
            throw new RuntimeException('01Resto purchase taxes: '.$this->db->lasterror());
        }
        return $res;
    }
}
