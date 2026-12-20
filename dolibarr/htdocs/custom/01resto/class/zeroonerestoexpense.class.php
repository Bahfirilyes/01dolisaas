<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

/**
 * Quick miscellaneous expenses (cleaning products, small purchases...) recorded as standard Dolibarr
 * "various payments" (debit): no supplier, no invoice and no stock, only the money leaving a bank or cash account.
 */
class ZeroOneRestoExpense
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

    /** Bank module on, accounting off (accounting would require an accounting account the shortcut does not ask). */
    public static function available()
    {
        return isModEnabled('bank') && !isModEnabled('accounting');
    }

    /** @return array<int,string> Open accounts in the company currency. */
    public function accounts()
    {
        require_once __DIR__.'/zeroonerestosupplier.class.php';
        return (new ZeroOneRestoSupplier($this->db, $this->entity))->accounts();
    }

    /** @return int Supplier pay account when set, else the first open account. */
    public function defaultAccount()
    {
        $accounts = $this->accounts();
        $id = getDolGlobalInt('ZEROONERESTO_SUPPLIER_PAY_ACCOUNT');
        return isset($accounts[$id]) ? $id : (int) array_key_first($accounts);
    }

    /** @return array<int,string> Bank transaction categories. */
    public function categories()
    {
        if (!isModEnabled('category')) {
            return array();
        }
        require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/bankcateg.class.php';
        $list = array();
        foreach ((new BankCateg($this->db))->fetchAll() as $category) {
            $list[(int) $category->id] = (string) $category->label;
        }
        asort($list);
        return $list;
    }

    /** @return array<string,string> Active payment modes by code. */
    public function modes()
    {
        global $langs;
        $modes = array();
        $res = $this->db->query('SELECT code, libelle FROM '.$this->db->prefix()."c_paiement WHERE active=1 AND type IN (1,2) AND entity IN (".getEntity('c_paiement').") ORDER BY id");
        while ($res && ($obj = $this->db->fetch_object($res))) {
            $key = 'PaymentType'.$obj->code;
            $modes[(string) $obj->code] = $langs->trans($key) !== $key ? $langs->trans($key) : (string) $obj->libelle;
        }
        return $modes;
    }

    /** @return array<int,int> Ids of cash accounts (they only accept cash). */
    public function cashAccounts()
    {
        require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
        $ids = array_map('intval', array_keys($this->accounts()));
        if (!$ids) {
            return array();
        }
        $cash = array();
        $res = $this->db->query('SELECT rowid FROM '.$this->db->prefix().'bank_account WHERE courant='.Account::TYPE_CASH.' AND rowid IN ('.implode(',', $ids).')');
        while ($res && ($obj = $this->db->fetch_object($res))) {
            $cash[] = (int) $obj->rowid;
        }
        return $cash;
    }

    /**
     * Record an expense.
     * @param User $user Author
     * @param string $day Y-m-d
     * @param string $label Description
     * @param string $amount Amount as typed (comma or dot)
     * @param int $account Bank account id
     * @param string $mode Payment mode code (forced to LIQ on a cash account)
     * @param int $category Bank category id, 0 for none
     * @param string $note Optional note
     * @return int Various payment id
     * @throws RuntimeException Translation key or Dolibarr error
     */
    public function create($user, $day, $label, $amount, $account, $mode, $category = 0, $note = '')
    {
        require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/paymentvarious.class.php';
        if (!self::available()) {
            throw new RuntimeException('RestoExpenseUnavailable');
        }
        $label = trim($label);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $day);
        $value = str_replace(array(' ', ','), array('', '.'), trim($amount));
        if ($label === '') {
            throw new RuntimeException('RestoExpenseLabelRequired');
        }
        if (!$date || $date->format('Y-m-d') !== $day || $day > dol_print_date(dol_now(), 'dayrfc', 'tzuserrel')) {
            throw new RuntimeException('RestoExpenseInvalidDate');
        }
        if (!preg_match('/^\d+(\.\d{1,2})?$/', $value) || (float) $value <= 0) {
            throw new RuntimeException('RestoExpenseInvalidAmount');
        }
        if (!isset($this->accounts()[$account])) {
            throw new RuntimeException('RestoExpenseInvalidAccount');
        }
        if (in_array($account, $this->cashAccounts(), true)) {
            $mode = 'LIQ';
        }
        $modeId = isset($this->modes()[$mode]) ? (int) dol_getIdFromCode($this->db, $mode, 'c_paiement', 'code', 'id', 1) : 0;
        if ($modeId <= 0) {
            throw new RuntimeException('RestoExpenseInvalidMode');
        }
        if ($category && !isset($this->categories()[$category])) {
            throw new RuntimeException('RestoExpenseInvalidCategory');
        }
        $timestamp = dol_mktime(12, 0, 0, (int) $date->format('m'), (int) $date->format('d'), (int) $date->format('Y'));
        $payment = new PaymentVarious($this->db);
        $payment->ref = '';
        $payment->fk_account = $account;
        $payment->accountid = $account;
        $payment->datep = $timestamp;
        $payment->datev = $timestamp;
        $payment->amount = (float) $value;
        $payment->label = dol_trunc($label, 255, 'right', 'UTF-8', 1);
        $payment->note = $payment->note_private = trim($note);
        $payment->type_payment = $modeId;
        $payment->num_payment = '';
        $payment->chqemetteur = '';
        $payment->chqbank = '';
        $payment->category_transaction = $category;
        $payment->accountancy_code = '';
        $payment->subledger_account = '';
        $payment->sens = 0; // debit: money leaves the account
        $payment->fk_project = 0;
        $payment->fk_user_author = $user->id;
        $this->db->begin();
        $id = $payment->create($user);
        if ($id <= 0) {
            $this->db->rollback();
            throw new RuntimeException($payment->error ?: implode(', ', $payment->errors));
        }
        $this->db->commit();
        return (int) $id;
    }

    /**
     * Debit various payments of a period, newest first.
     * @return array{rows:array<int,object>,total:float}
     */
    public function period($from, $to)
    {
        $p = $this->db->prefix();
        $sql = 'SELECT v.rowid, v.datep, v.label, v.amount, ba.label AS account, ba.ref AS account_ref,';
        $sql .= ' (SELECT MIN(c.label) FROM '.$p.'category_bankline cb INNER JOIN '.$p.'categorie c ON c.rowid=cb.fk_categ WHERE cb.lineid=v.fk_bank) AS category';
        $sql .= ' FROM '.$p.'payment_various v LEFT JOIN '.$p.'bank b ON b.rowid=v.fk_bank LEFT JOIN '.$p.'bank_account ba ON ba.rowid=b.fk_account';
        $sql .= ' WHERE v.entity='.$this->entity." AND v.sens=0 AND v.datep>='".$this->db->escape($from)." 00:00:00' AND v.datep<='".$this->db->escape($to)." 23:59:59'";
        $sql .= ' ORDER BY v.datep DESC, v.rowid DESC';
        $rows = array();
        $total = 0.0;
        $res = $this->db->query($sql);
        while ($res && ($obj = $this->db->fetch_object($res))) {
            $rows[] = $obj;
            $total += (float) $obj->amount;
        }
        return array('rows' => $rows, 'total' => $total);
    }
}
