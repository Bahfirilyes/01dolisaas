<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

/** Default supplier and warehouse used to speed up supplier invoices. */
class ZeroOneRestoSupplier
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

    /** @return array<int,string> Active suppliers by id. */
    public function suppliers()
    {
        $sql = 'SELECT rowid, nom FROM '.$this->db->prefix().'societe WHERE fournisseur=1 AND status=1';
        $sql .= ' AND entity IN ('.getEntity('societe').') ORDER BY nom';
        return $this->pairs($sql);
    }

    /** @return array<int,string> Open warehouses by id. */
    public function warehouses()
    {
        $sql = 'SELECT rowid, ref AS nom FROM '.$this->db->prefix().'entrepot WHERE statut=1';
        $sql .= ' AND entity IN ('.getEntity('stock').') ORDER BY ref';
        return $this->pairs($sql);
    }

    /** @return int Configured supplier, or 0 when unset or no longer usable. */
    public function defaultSupplier()
    {
        $id = getDolGlobalInt('ZEROONERESTO_DEFAULT_SUPPLIER');
        return $id > 0 && isset($this->suppliers()[$id]) ? $id : 0;
    }

    /** @return int Configured warehouse, or 0 when unset or closed. */
    public function defaultWarehouse()
    {
        $id = getDolGlobalInt('ZEROONERESTO_DEFAULT_WAREHOUSE');
        return $id > 0 && isModEnabled('stock') && isset($this->warehouses()[$id]) ? $id : 0;
    }

    /**
     * Save a default; 0 clears it.
     * @param string $name ZEROONERESTO_DEFAULT_SUPPLIER or ZEROONERESTO_DEFAULT_WAREHOUSE
     * @param int $id Selected id
     * @return bool
     */
    public function setDefault($name, $id)
    {
        require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
        $lists = array('ZEROONERESTO_DEFAULT_SUPPLIER' => 'suppliers', 'ZEROONERESTO_DEFAULT_WAREHOUSE' => 'warehouses', 'ZEROONERESTO_SUPPLIER_PAY_ACCOUNT' => 'accounts');
        $choices = isset($lists[$name]) ? $this->{$lists[$name]}() : null;
        if ($choices === null || ($id !== 0 && !isset($choices[$id]))) {
            return false;
        }
        $result = $id === 0 ? dolibarr_del_const($this->db, $name, $this->entity) : dolibarr_set_const($this->db, $name, (string) $id, 'chaine', 0, '', $this->entity);
        return $result > 0 || ($id === 0 && $result === 0);
    }

    /**
     * Create a draft standard supplier invoice for the default supplier, dated today.
     * The supplier reference is mandatory and unique per supplier, so a temporary one is generated; it stays editable on the draft.
     * @param User $user Author
     * @return int New invoice id, or <= 0 on error
     */
    public function createDefaultInvoice($user)
    {
        require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.facture.class.php';
        require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
        $socid = $this->defaultSupplier();
        if (!$socid) {
            return 0;
        }
        $supplier = new Societe($this->db);
        if ($supplier->fetch($socid) <= 0) {
            return -1;
        }
        $invoice = new FactureFournisseur($this->db);
        $invoice->socid = $socid;
        $invoice->type = FactureFournisseur::TYPE_STANDARD;
        $invoice->date = dol_now();
        $invoice->cond_reglement_id = (int) $supplier->cond_reglement_supplier_id;
        $invoice->mode_reglement_id = (int) $supplier->mode_reglement_supplier_id;
        $invoice->fk_account = (int) $supplier->fk_account;
        $invoice->ref_supplier = $this->freeSupplierRef($socid, 'AUTO-'.dol_print_date(dol_now(), '%Y%m%d-%H%M%S'));
        $id = $invoice->create($user);
        if ($id <= 0) {
            dol_syslog(__METHOD__.' '.$invoice->error, LOG_ERR);
        }
        return $id;
    }

    /** @return string First supplier reference not yet used for this supplier. */
    private function freeSupplierRef($socid, $base)
    {
        for ($i = 1; $i < 100; $i++) {
            $ref = $i === 1 ? $base : $base.'-'.$i;
            $sql = 'SELECT rowid FROM '.$this->db->prefix().'facture_fourn WHERE fk_soc='.((int) $socid);
            $sql .= " AND entity=".$this->entity." AND ref_supplier='".$this->db->escape($ref)."'";
            $res = $this->db->query($sql);
            if ($res && !$this->db->fetch_object($res)) {
                return $ref;
            }
        }
        return $base.'-'.bin2hex(random_bytes(3));
    }

    /** @return array<int,string> Open bank accounts in the company currency. */
    public function accounts()
    {
        global $conf;
        if (!isModEnabled('bank')) {
            return array();
        }
        $sql = 'SELECT rowid, CONCAT(ref, \' - \', label) AS nom FROM '.$this->db->prefix().'bank_account WHERE clos=0';
        $sql .= ' AND entity IN ('.getEntity('bank_account').")";
        $sql .= " AND (currency_code='".$this->db->escape($conf->currency)."' OR currency_code IS NULL OR currency_code='') ORDER BY ref";
        return $this->pairs($sql);
    }

    /** @return int Account debited when a supplier invoice is validated, 0 when the automatic payment is off. */
    public function payAccount()
    {
        $id = getDolGlobalInt('ZEROONERESTO_SUPPLIER_PAY_ACCOUNT');
        return $id > 0 && isset($this->accounts()[$id]) ? $id : 0;
    }

    /**
     * Validate a draft supplier invoice and pay what remains due from the configured account, all or nothing.
     * @param FactureFournisseur $invoice Draft invoice (fetched)
     * @param User $user Author
     * @param int $warehouse Warehouse for the stock entry, 0 if none
     * @return string Empty on success, otherwise an error message
     */
    public function validateAndPay($invoice, $user, $warehouse)
    {
        require_once DOL_DOCUMENT_ROOT.'/fourn/class/paiementfourn.class.php';
        require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
        $accountId = $this->payAccount();
        $account = new Account($this->db);
        if (!$accountId || $account->fetch($accountId) <= 0) {
            return 'RestoPayAccountMissing';
        }
        $this->db->begin();
        if ($invoice->validate($user, '', $warehouse) < 0) {
            $this->db->rollback();
            return $invoice->error ?: implode(', ', $invoice->errors);
        }
        $invoice->fetch($invoice->id);
        $invoice->fetch_thirdparty();
        $remain = (float) price2num($invoice->getRemainToPay(), 'MT');
        if ($remain > 0) {
            $payment = new PaiementFourn($this->db);
            $payment->datepaye = dol_now();
            $payment->amounts = array($invoice->id => $remain);
            $payment->multicurrency_amounts = array();
            $payment->paiementid = $this->paymentMode($account, (int) $invoice->mode_reglement_id);
            $payment->num_payment = '';
            $payment->note_private = '01Resto';
            $payment->fk_account = $accountId;
            if (!$payment->paiementid || $payment->create($user, 1, $invoice->thirdparty) <= 0
                || $payment->addPaymentToBank($user, 'payment_supplier', '(SupplierInvoicePayment)', $accountId, '', '') <= 0) {
                $this->db->rollback();
                return $payment->error ?: (implode(', ', $payment->errors) ?: 'RestoPayFailed');
            }
        }
        $this->db->commit();
        return '';
    }

    /** Cash accounts only accept cash (LIQ); other accounts keep the invoice mode unless it is cash, else transfer. */
    private function paymentMode($account, $invoiceMode)
    {
        $cash = dol_getIdFromCode($this->db, 'LIQ', 'c_paiement', 'code', 'id', 1);
        if ((int) $account->type === Account::TYPE_CASH) {
            return (int) $cash;
        }
        if ($invoiceMode > 0 && $invoiceMode !== (int) $cash) {
            return $invoiceMode;
        }
        return (int) dol_getIdFromCode($this->db, 'VIR', 'c_paiement', 'code', 'id', 1);
    }

    /** @return array<int,string> */
    private function pairs($sql)
    {
        $rows = array();
        $res = $this->db->query($sql);
        while ($res && ($obj = $this->db->fetch_object($res))) {
            $rows[(int) $obj->rowid] = (string) $obj->nom;
        }
        return $rows;
    }
}
