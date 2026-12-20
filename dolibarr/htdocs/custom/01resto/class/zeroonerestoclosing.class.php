<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

/** Physical ingredient counts with explicit review, native stock movements and stale-count protection. */
class ZeroOneRestoClosing
{
    private $db;
    private $entity;

    public function __construct($db, $entity) { $this->db=$db; $this->entity=(int)$entity; }

    /** @return bool Whether a sheet records consumed quantities (new) rather than remaining ones (legacy). */
    public static function consumedMode($sheet) { return isset($sheet->count_mode) && $sheet->count_mode==='consumed'; }

    /** @return float Stock change for an entered quantity: consumption is removed, a remaining count is aligned. */
    public static function delta($sheet,$line)
    {
        return self::consumedMode($sheet) ? round(-(float)$line->counted_qty,6) : round((float)$line->counted_qty-(float)$line->expected_qty,6);
    }

    public function authorize($user, $write=false)
    {
        if (!isModEnabled('01resto') || !isModEnabled('stock') || !getDolGlobalInt('ZEROONERESTO_SERVICE_CLOSING',1) || !empty($user->socid)
            || !$user->hasRight('01resto','closing',$write?'write':'read') || !$user->hasRight('stock',$write?'creer':'lire')) throw new RuntimeException('RestoClosingForbidden');
    }

    public static function quantity($value)
    {
        if (!is_string($value)) throw new RuntimeException('RestoClosingInvalidQuantity');
        $value=trim($value);
        if ($value==='') return null;
        $value=preg_replace('/[\s\x{00A0}\x{202F}]/u','',$value);
        if (!preg_match('/^\d{1,9}(?:[.,]\d{1,6})?$/D',$value)) throw new RuntimeException('RestoClosingInvalidQuantity');
        return (float)str_replace(',','.',$value);
    }

    private function query($sql)
    {
        $result=$this->db->query($sql);
        if (!$result) { dol_syslog('01Resto closing: '.$this->db->lasterror(),LOG_ERR); throw new RuntimeException('RestoClosingError'); }
        return $result;
    }

    private function rows($sql)
    {
        $result=$this->query($sql); $rows=array();
        while ($row=$this->db->fetch_object($result)) $rows[]=$row;
        return $rows;
    }

    public function warehouses()
    {
        return $this->rows('SELECT rowid,ref FROM '.MAIN_DB_PREFIX.'entrepot WHERE entity='.$this->entity.' AND statut=1 ORDER BY ref,rowid');
    }

    private function warehouse($id,$lock=false)
    {
        $row=$this->db->fetch_object($this->query('SELECT rowid,ref FROM '.MAIN_DB_PREFIX.'entrepot WHERE rowid='.((int)$id).' AND entity='.$this->entity.' AND statut=1'.($lock?' FOR UPDATE':'')));
        if (!$row) throw new RuntimeException('RestoClosingWarehouse');
        return $row;
    }

    public function sheet($id,$lock=false)
    {
        $row=$this->db->fetch_object($this->query('SELECT * FROM '.MAIN_DB_PREFIX.'01resto_closing WHERE rowid='.((int)$id).' AND entity='.$this->entity.($lock?' FOR UPDATE':'')));
        if (!$row) throw new RuntimeException('RestoClosingNotFound');
        return $row;
    }

    public function lines($id)
    {
        $this->sheet($id);
        return $this->rows('SELECT * FROM '.MAIN_DB_PREFIX.'01resto_closing_line WHERE fk_closing='.((int)$id).' ORDER BY product_label,fk_product');
    }

    /**
     * Filtered, sorted page of sheets for the standard list.
     * @param array{ref?:string,date?:string,slot?:string,warehouse?:int,status?:string} $filters
     * @return array{0:array<int,object>,1:int} Rows (at most $limit+1, as Dolibarr lists expect) and total count
     */
    public function search($filters,$sortfield,$sortorder,$limit,$offset)
    {
        $sorts=array('c.rowid','c.service_date','c.service_slot','w.ref','c.status');
        if (!in_array($sortfield,$sorts,true)) $sortfield='c.service_date';
        $sortorder=strtoupper((string)$sortorder)==='ASC'?'ASC':'DESC';
        $where=' WHERE c.entity='.$this->entity;
        $ref=preg_replace('/\D/','',(string)($filters['ref']??''));
        if ($ref!=='') $where.=' AND c.rowid='.((int)$ref);
        if (!empty($filters['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/D',$filters['date'])) $where.=" AND c.service_date='".$this->db->escape($filters['date'])."'";
        if (!empty($filters['slot']) && in_array($filters['slot'],array('midi','soir','journee'),true)) $where.=" AND c.service_slot='".$filters['slot']."'";
        if (!empty($filters['warehouse'])) $where.=' AND c.fk_warehouse='.((int)$filters['warehouse']);
        if (isset($filters['status']) && in_array((string)$filters['status'],array('0','1'),true)) $where.=' AND c.status='.((int)$filters['status']);
        $from=' FROM '.MAIN_DB_PREFIX.'01resto_closing c LEFT JOIN '.MAIN_DB_PREFIX.'entrepot w ON w.rowid=c.fk_warehouse';
        $total=(int)$this->db->fetch_object($this->query('SELECT COUNT(*) AS n'.$from.$where))->n;
        $rows=$this->rows('SELECT c.*,w.ref AS warehouse'.$from.$where.' ORDER BY '.$sortfield.' '.$sortorder.',c.rowid '.$sortorder.$this->db->plimit((int)$limit+1,(int)$offset));
        return array($rows,$total);
    }

    public function history()
    {
        return $this->rows('SELECT c.*,w.ref AS warehouse FROM '.MAIN_DB_PREFIX.'01resto_closing c LEFT JOIN '.MAIN_DB_PREFIX.'entrepot w ON w.rowid=c.fk_warehouse WHERE c.entity='.$this->entity.' ORDER BY c.rowid DESC'.$this->db->plimit(30,0));
    }

    private function stock($product,$warehouse)
    {
        $row=$this->db->fetch_object($this->query('SELECT reel FROM '.MAIN_DB_PREFIX.'product_stock WHERE fk_product='.((int)$product).' AND fk_entrepot='.((int)$warehouse).' FOR UPDATE'));
        return $row?(float)$row->reel:0.0;
    }

    public function ingredientCategories()
    {
        return $this->rows('SELECT rowid,label,fk_parent FROM '.MAIN_DB_PREFIX.'categorie WHERE type=0 AND entity IN ('.getEntity('category').') ORDER BY label,rowid');
    }

    private function ingredientCategoryIds()
    {
        $selected=getDolGlobalInt('ZEROONERESTO_CLOSING_CATEGORY');
        $categories=$this->ingredientCategories(); $ids=array();
        foreach ($categories as $category) if ((int)$category->rowid===$selected) $ids[$selected]=true;
        if (!$ids) throw new RuntimeException('RestoClosingCategoryRequired');
        do {
            $before=count($ids);
            foreach ($categories as $category) if (isset($ids[(int)$category->fk_parent])) $ids[(int)$category->rowid]=true;
        } while (count($ids)>$before);
        return implode(',',array_keys($ids));
    }

    private function ingredientCategoryFilter($alias='p')
    {
        return 'EXISTS (SELECT 1 FROM '.MAIN_DB_PREFIX.'categorie_product cp WHERE cp.fk_product='.$alias.'.rowid AND cp.fk_categorie IN ('.$this->ingredientCategoryIds().'))';
    }

    private function snapshot($sheet)
    {
        // Category membership determines ingredients, independently of their for-sale status.
        $products=$this->rows('SELECT p.rowid,p.ref,p.label,p.fk_unit,u.short_label FROM '.MAIN_DB_PREFIX.'product p LEFT JOIN '.MAIN_DB_PREFIX.'c_units u ON u.rowid=p.fk_unit WHERE p.entity IN ('.getEntity('product').') AND p.fk_product_type=0 AND p.stockable_product=1 AND COALESCE(p.tobatch,0)=0 AND '.$this->ingredientCategoryFilter().' ORDER BY p.rowid FOR UPDATE');
        $this->query('DELETE FROM '.MAIN_DB_PREFIX.'01resto_closing_line WHERE fk_closing='.((int)$sheet->rowid));
        foreach ($products as $product) {
            $qty=$this->stock($product->rowid,$sheet->fk_warehouse);
            $this->query('INSERT INTO '.MAIN_DB_PREFIX.'01resto_closing_line(fk_closing,fk_product,product_ref,product_label,fk_unit,unit_label,expected_qty) VALUES ('.((int)$sheet->rowid).','.((int)$product->rowid).",'".$this->db->escape($product->ref)."','".$this->db->escape($product->label)."',".($product->fk_unit?(int)$product->fk_unit:'NULL').",'".$this->db->escape((string)$product->short_label)."',".$qty.')');
        }
    }

    public function create($user,$warehouse,$date,$slot)
    {
        $this->authorize($user,true);
        if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)) throw new RuntimeException('RestoClosingInvalidService');
        $parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
        if (!$parsed || $parsed->format('Y-m-d')!==$date || $date>dol_print_date(dol_now(),'dayrfc','tzuserrel') || !in_array($slot,array('midi','soir','journee'),true)) throw new RuntimeException('RestoClosingInvalidService');
        $this->db->begin();
        try {
            $this->warehouse($warehouse,true);
            $existing=$this->db->fetch_object($this->query('SELECT rowid FROM '.MAIN_DB_PREFIX.'01resto_closing WHERE entity='.$this->entity.' AND fk_warehouse='.((int)$warehouse)." AND service_date='".$this->db->escape($date)."' AND service_slot='".$this->db->escape($slot)."' FOR UPDATE"));
            if ($existing) { $this->db->commit(); return (int)$existing->rowid; }
            $this->query('INSERT INTO '.MAIN_DB_PREFIX.'01resto_closing(entity,fk_warehouse,service_date,service_slot,count_mode,fk_user_author,date_creation) VALUES ('.$this->entity.','.((int)$warehouse).",'".$this->db->escape($date)."','".$slot."','consumed',".((int)$user->id).",'".$this->db->idate(dol_now())."')");
            $id=(int)$this->db->last_insert_id(MAIN_DB_PREFIX.'01resto_closing');
            $this->snapshot($this->sheet($id));
            $this->db->commit(); return $id;
        } catch (Throwable $error) { $this->db->rollback(); throw $error; }
    }

    private function draft($id,$revision)
    {
        $sheet=$this->sheet($id,true);
        if ((int)$sheet->status!==0) throw new RuntimeException('RestoClosingAlreadyValidated');
        if ((int)$sheet->revision!==(int)$revision) throw new RuntimeException('RestoClosingRevision');
        return $sheet;
    }

    public function save($user,$id,$revision,$counts,$note)
    {
        $this->authorize($user,true);
        if (!is_array($counts) || !is_string($note) || mb_strlen($note)>500) throw new RuntimeException('RestoClosingInvalidQuantity');
        $this->db->begin();
        try {
            $sheet=$this->draft($id,$revision);
            $lines=$this->lines($id); $known=array();
            foreach ($lines as $line) $known[(int)$line->rowid]=true;
            foreach ($counts as $key=>$value) if (!ctype_digit((string)$key) || !isset($known[(int)$key])) throw new RuntimeException('RestoClosingInvalidQuantity');
            foreach ($lines as $line) {
                $qty=self::quantity($counts[$line->rowid]??'');
                $this->query('UPDATE '.MAIN_DB_PREFIX.'01resto_closing_line SET counted_qty='.($qty===null?'NULL':$qty).' WHERE rowid='.((int)$line->rowid).' AND fk_closing='.((int)$id));
            }
            $this->query('UPDATE '.MAIN_DB_PREFIX."01resto_closing SET note='".$this->db->escape(trim($note))."',revision=revision+1 WHERE rowid=".((int)$id).' AND entity='.$this->entity);
            $this->db->commit();
        } catch (Throwable $error) { $this->db->rollback(); throw $error; }
    }

    /** Delete a draft sheet. Validated sheets carry stock movements and stay as the audit trail. */
    public function delete($user,$id)
    {
        $this->authorize($user,true);
        $this->db->begin();
        try {
            $sheet=$this->sheet($id,true);
            if ((int)$sheet->status!==0) throw new RuntimeException('RestoClosingAlreadyValidated');
            $this->query('DELETE FROM '.MAIN_DB_PREFIX.'01resto_closing_line WHERE fk_closing='.((int)$id));
            $this->query('DELETE FROM '.MAIN_DB_PREFIX.'01resto_closing WHERE rowid='.((int)$id).' AND entity='.$this->entity.' AND status=0');
            $this->db->commit();
            dol_syslog('01Resto closing #'.((int)$id).' deleted by user '.((int)$user->id).' entity '.$this->entity,LOG_INFO);
        } catch (Throwable $error) { $this->db->rollback(); throw $error; }
    }

    public function refresh($user,$id,$revision)
    {
        $this->authorize($user,true);
        $this->db->begin();
        try {
            $sheet=$this->draft($id,$revision);
            $this->warehouse($sheet->fk_warehouse,true);
            $this->snapshot($sheet);
            $this->query('UPDATE '.MAIN_DB_PREFIX.'01resto_closing SET revision=revision+1 WHERE rowid='.((int)$id).' AND entity='.$this->entity);
            $this->db->commit();
        } catch (Throwable $error) { $this->db->rollback(); throw $error; }
    }

    public function validate($user,$id,$revision)
    {
        $this->authorize($user,true);
        require_once DOL_DOCUMENT_ROOT.'/product/stock/class/mouvementstock.class.php';
        $this->db->begin();
        try {
            $sheet=$this->sheet($id,true);
            if ((int)$sheet->status===1) { $this->db->commit(); return; } // Safe retry/double-click.
            if ((int)$sheet->revision!==(int)$revision) throw new RuntimeException('RestoClosingRevision');
            $this->warehouse($sheet->fk_warehouse,true);
            $lines=$this->rows('SELECT * FROM '.MAIN_DB_PREFIX.'01resto_closing_line WHERE fk_closing='.((int)$id).' AND counted_qty IS NOT NULL ORDER BY fk_product FOR UPDATE');
            if (!$lines) throw new RuntimeException('RestoClosingNoCounts');
            // Validate every snapshot before applying any movement.
            foreach ($lines as $line) {
                $product=$this->db->fetch_object($this->query('SELECT rowid,fk_product_type,stockable_product,tosell,tobatch,fk_unit FROM '.MAIN_DB_PREFIX.'product p WHERE rowid='.((int)$line->fk_product).' AND entity IN ('.getEntity('product').') AND '.$this->ingredientCategoryFilter().' FOR UPDATE'));
                if (!$product || (int)$product->fk_product_type!==0 || !(int)$product->stockable_product || (int)$product->tobatch || (int)$product->fk_unit!==(int)$line->fk_unit) throw new RuntimeException('RestoClosingProductChanged');
                if (self::consumedMode($sheet)) {
                    // Consumption is relative: deliveries since preparation do not invalidate it, but using more than the stock needs a reason.
                    if ((float)$line->counted_qty-$this->stock($line->fk_product,$sheet->fk_warehouse)>0.000001 && trim((string)$sheet->note)==='') throw new RuntimeException('RestoClosingOverConsumptionNote');
                    continue;
                }
                if (abs($this->stock($line->fk_product,$sheet->fk_warehouse)-(float)$line->expected_qty)>0.000001) throw new RuntimeException('RestoClosingStockChanged');
                if (round((float)$line->counted_qty-(float)$line->expected_qty,6)>0 && trim((string)$sheet->note)==='') throw new RuntimeException('RestoClosingIncreaseNote');
            }
            foreach ($lines as $line) {
                $delta=self::delta($sheet,$line);
                $movementId=null;
                if ($delta!=0.0) {
                    $before=$this->stock($line->fk_product,$sheet->fk_warehouse);
                    $movement=new MouvementStock($this->db);
                    $label=mb_substr('01Resto fin de service #'.$id.' '.$sheet->service_date.' '.$sheet->service_slot.($sheet->note?' — '.$sheet->note:''),0,255);
                    $movementId=$movement->_create($user,(int)$line->fk_product,(int)$sheet->fk_warehouse,$delta,$delta<0?2:3,0,$label,'01RESTO-FS-'.$id,'',0,0,'',false,0,1);
                    if ($movementId<=0) { dol_syslog('01Resto closing movement: '.$movement->error,LOG_ERR); throw new RuntimeException('RestoClosingError'); }
                    if (abs($this->stock($line->fk_product,$sheet->fk_warehouse)-($before+$delta))>0.000001) throw new RuntimeException('RestoClosingError');
                }
                $this->query('UPDATE '.MAIN_DB_PREFIX.'01resto_closing_line SET adjustment_qty='.$delta.',fk_stock_movement='.($movementId?(int)$movementId:'NULL').' WHERE rowid='.((int)$line->rowid));
            }
            $this->query('UPDATE '.MAIN_DB_PREFIX.'01resto_closing SET status=1,revision=revision+1,fk_user_validator='.((int)$user->id).",date_validation='".$this->db->idate(dol_now())."' WHERE rowid=".((int)$id).' AND entity='.$this->entity);
            $this->db->commit();
            dol_syslog('01Resto closing #'.$id.' validated by user '.((int)$user->id).' entity '.$this->entity,LOG_INFO);
        } catch (Throwable $error) { $this->db->rollback(); throw $error; }
    }
}
