<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

/** Move a TakePOS draft by changing only its provisional table reference. */
class ZeroOneRestoTableTransfer
{
    private $db;

    public function __construct($db) { $this->db = $db; }

    public function authorize($actor, $option = 'ZEROONERESTO_TABLE_TRANSFER')
    {
        if (!isModEnabled('01resto') || !isModEnabled('takepos') || !getDolGlobalInt($option) || !getDolGlobalInt('TAKEPOS_BAR_RESTAURANT')) {
            throw new RuntimeException('RestoTransferDisabled');
        }
        if (!$actor->hasRight('takepos', 'run')) {
            throw new RuntimeException('RestoTransferForbidden');
        }
    }

    private function query($sql)
    {
        $result = $this->db->query($sql);
        if (!$result) {
            dol_syslog('01Resto table transfer: '.$this->db->lasterror(), LOG_ERR);
            throw new RuntimeException('RestoTransferFailed');
        }
        return $result;
    }

    private function reference($terminal, $table)
    {
        if (!preg_match('/^[a-zA-Z0-9_-]+$/', (string) $terminal) || (int) $table < 1) {
            throw new RuntimeException('RestoTransferInvalid');
        }
        $ref = '(PROV-POS'.$terminal.'-'.((int) $table).')';
        if (strlen($ref) > 30) throw new RuntimeException('RestoTransferInvalid');
        return $ref;
    }

    public function source($invoiceId, $source, $terminal, $lock = false)
    {
        $ref = $this->reference($terminal, $source);
        $result = $this->query('SELECT rowid, ref, entity, fk_statut, paye, module_source, pos_source FROM '.MAIN_DB_PREFIX.'facture WHERE rowid='.((int) $invoiceId).' AND entity IN ('.getEntity('invoice').')'.($lock ? ' FOR UPDATE' : ''));
        $invoice = $this->db->fetch_object($result);
        if (!$invoice || $invoice->ref !== $ref || $invoice->module_source !== 'takepos' || (string) $invoice->pos_source !== (string) $terminal) {
            throw new RuntimeException('RestoTransferSourceChanged');
        }
        if ((int) $invoice->fk_statut !== 0 || (int) $invoice->paye !== 0) {
            throw new RuntimeException('RestoTransferDraftOnly');
        }
        $payments = $this->db->fetch_object($this->query('SELECT COUNT(*) AS n FROM '.MAIN_DB_PREFIX.'paiement_facture WHERE fk_facture='.((int) $invoiceId)));
        if ($payments->n > 0) throw new RuntimeException('RestoTransferDraftOnly');
        $lines = $this->db->fetch_object($this->query('SELECT COUNT(*) AS n FROM '.MAIN_DB_PREFIX.'facturedet WHERE fk_facture='.((int) $invoiceId)));
        if (!$lines->n) throw new RuntimeException('RestoTransferEmpty');
        return $invoice;
    }

    public function tables($terminal)
    {
        $this->reference($terminal, 1);
        $sql = 'SELECT t.rowid, t.label, t.floor, (SELECT COUNT(*) FROM '.MAIN_DB_PREFIX.'facture f WHERE f.entity IN ('.getEntity('invoice').') AND f.ref=CONCAT(\'(PROV-POS'.$this->db->escape($terminal).'-\',t.rowid,\')\')) AS occupied';
        $sql .= ' FROM '.MAIN_DB_PREFIX.'takepos_floor_tables t WHERE t.entity IN ('.getEntity('takepos').') ORDER BY t.floor,t.label,t.rowid';
        $result = $this->query($sql);
        $tables = array();
        while ($table = $this->db->fetch_object($result)) $tables[] = $table;
        return $tables;
    }

    public function sourceForTable($actor, $source, $terminal)
    {
        $this->authorize($actor);
        $ref = $this->reference($terminal, $source);
        $table = $this->db->fetch_object($this->query('SELECT label FROM '.MAIN_DB_PREFIX.'takepos_floor_tables WHERE rowid='.((int) $source).' AND entity IN ('.getEntity('takepos').')'));
        if (!$table) throw new RuntimeException('RestoTransferInvalid');
        $row = $this->db->fetch_object($this->query("SELECT rowid FROM ".MAIN_DB_PREFIX."facture WHERE ref='".$this->db->escape($ref)."' AND entity IN (".getEntity('invoice').")"));
        if (!$row) throw new RuntimeException('RestoTransferEmpty');
        $invoice = $this->source((int) $row->rowid, $source, $terminal);
        $label = (string) ($table->label ?? '');
        return array('invoiceid' => (int) $invoice->rowid, 'source' => (int) $source, 'label' => $label !== '' ? $label : (string) $source);
    }

    /**
     * Move the counter ticket (place 0, or 0-N with multiple sales) to a free table.
     * @return bool true if a ticket with lines was moved, false if there was nothing to move.
     */
    public function moveCounter($actor, $source, $destination, $terminal)
    {
        $this->authorize($actor, 'ZEROONERESTO_COUNTER_TO_TABLE');
        $source = (string) $source;
        if (!preg_match('/^0(-[0-9]{1,6})?$/', $source)) throw new RuntimeException('RestoTransferInvalid');
        $destinationRef = $this->reference($terminal, $destination);
        $sourceRef = '(PROV-POS'.$terminal.'-'.$source.')';
        $this->db->begin();
        try {
            $locked = $this->query('SELECT rowid FROM '.MAIN_DB_PREFIX.'takepos_floor_tables WHERE entity IN ('.getEntity('takepos').') AND rowid='.((int) $destination).' FOR UPDATE');
            if ($this->db->num_rows($locked) !== 1) throw new RuntimeException('RestoTransferInvalid');
            $result = $this->query("SELECT rowid, entity, fk_statut, paye, module_source, pos_source FROM ".MAIN_DB_PREFIX."facture WHERE ref='".$this->db->escape($sourceRef)."' AND entity IN (".getEntity('invoice').") FOR UPDATE");
            $invoice = $this->db->fetch_object($result);
            $moved = false;
            if ($invoice && $invoice->module_source === 'takepos' && (string) $invoice->pos_source === (string) $terminal && (int) $invoice->fk_statut === 0 && (int) $invoice->paye === 0) {
                $lines = $this->db->fetch_object($this->query('SELECT COUNT(*) AS n FROM '.MAIN_DB_PREFIX.'facturedet WHERE fk_facture='.((int) $invoice->rowid)));
                $payments = $this->db->fetch_object($this->query('SELECT COUNT(*) AS n FROM '.MAIN_DB_PREFIX.'paiement_facture WHERE fk_facture='.((int) $invoice->rowid)));
                if ($lines->n > 0 && !$payments->n) {
                    $occupied = $this->query("SELECT rowid FROM ".MAIN_DB_PREFIX."facture WHERE ref='".$this->db->escape($destinationRef)."' AND entity IN (".getEntity('invoice').") FOR UPDATE");
                    if ($this->db->num_rows($occupied)) throw new RuntimeException('RestoTransferDestinationBusy');
                    $updated = $this->db->query("UPDATE ".MAIN_DB_PREFIX."facture SET ref='".$this->db->escape($destinationRef)."',fk_user_modif=".((int) $actor->id)." WHERE rowid=".((int) $invoice->rowid)." AND fk_statut=0 AND ref='".$this->db->escape($sourceRef)."'");
                    if (!$updated || $this->db->affected_rows($updated) !== 1) {
                        dol_syslog('01Resto counter move failed: '.$this->db->lasterror(), LOG_ERR);
                        throw new RuntimeException('RestoTransferFailed');
                    }
                    $moved = true;
                }
            }
            $this->db->commit();
            if ($moved) dol_syslog('01Resto moved counter ticket '.((int) $invoice->rowid).' from place '.$source.' to table '.((int) $destination).' terminal '.$terminal.' by user '.((int) $actor->id), LOG_INFO);
            return $moved;
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    public function transfer($actor, $invoiceId, $source, $destination, $terminal)
    {
        $this->authorize($actor);
        if ($invoiceId < 1 || $source < 1 || $destination < 1 || $source === $destination) {
            throw new RuntimeException('RestoTransferInvalid');
        }
        $sourceRef = $this->reference($terminal, $source);
        $destinationRef = $this->reference($terminal, $destination);
        $this->db->begin();
        try {
            // Lock table rows in a stable order to serialize simultaneous transfers.
            $locked = $this->query('SELECT rowid FROM '.MAIN_DB_PREFIX.'takepos_floor_tables WHERE entity IN ('.getEntity('takepos').') AND rowid IN ('.((int) $source).','.((int) $destination).') ORDER BY rowid FOR UPDATE');
            if ($this->db->num_rows($locked) !== 2) throw new RuntimeException('RestoTransferInvalid');
            $invoice = $this->source($invoiceId, $source, $terminal, true);
            $occupied = $this->query("SELECT rowid FROM ".MAIN_DB_PREFIX."facture WHERE ref='".$this->db->escape($destinationRef)."' AND entity IN (".getEntity('invoice').") FOR UPDATE");
            if ($this->db->num_rows($occupied)) throw new RuntimeException('RestoTransferDestinationBusy');

            // The unique (ref, entity) index also protects against a concurrent native POS sale.
            $updated = $this->db->query("UPDATE ".MAIN_DB_PREFIX."facture SET ref='".$this->db->escape($destinationRef)."',fk_user_modif=".((int) $actor->id)." WHERE rowid=".((int) $invoiceId)." AND entity=".((int) $invoice->entity)." AND fk_statut=0 AND ref='".$this->db->escape($sourceRef)."'");
            if (!$updated) {
                dol_syslog('01Resto transfer update failed: '.$this->db->lasterror(), LOG_ERR);
                throw new RuntimeException('RestoTransferFailed');
            }
            if ($this->db->affected_rows($updated) !== 1) throw new RuntimeException('RestoTransferSourceChanged');
            $this->db->commit();
            dol_syslog('01Resto moved invoice '.((int) $invoiceId).' from table '.((int) $source).' to '.((int) $destination).' terminal '.$terminal.' by user '.((int) $actor->id), LOG_INFO);
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }
}
