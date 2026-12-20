<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
require_once DOL_DOCUMENT_ROOT.'/core/triggers/dolibarrtriggers.class.php';

/** 01Resto business triggers. */
class InterfaceZeroOneRestoTriggers extends DolibarrTriggers
{
    public function __construct($db)
    {
        parent::__construct($db);
        $this->family = 'other';
        $this->description = '01Resto triggers';
        $this->version = self::VERSIONS['prod'];
        $this->picto = 'utensils';
    }

    /**
     * @param string $action Trigger code
     * @param CommonObject $object Object
     * @param User $user User
     * @param Translate $langs Langs
     * @param Conf $conf Conf
     * @return int <0 on error, 0 when nothing done, >0 when done
     */
    public function runTrigger($action, $object, User $user, Translate $langs, Conf $conf)
    {
        if (!isModEnabled('01resto')) {
            return 0;
        }
        if ($action === 'PRODUCT_CREATE') {
            return $this->applyStockableFromCreateForm($object);
        }
        if ($action === 'LINEBILL_INSERT') {
            return $this->attachSupplementFromSubCategory($object);
        }
        if ($action === 'BILL_VALIDATE') {
            // Keep the TakePOS table (lost with the draft ref) for the receipt.
            require_once dirname(__DIR__, 2).'/class/zeroonerestoplace.class.php';
            if (ZeroOneRestoPlace::saveFromDraft($this->db, $object) < 0) {
                dol_syslog('01resto: table of invoice '.$object->id.' not saved: '.$this->db->lasterror(), LOG_WARNING);
            }
            return 0;
        }
        return 0;
    }

    /**
     * TakePOS attaches a supplement to the selected line only when the product is directly in
     * TAKEPOS_SUPPLEMENTS_CATEGORY. Do the same for products of its sub-categories (Fromage, Viande...).
     * @param FactureLigne $line Invoice line just inserted
     * @return int
     */
    private function attachSupplementFromSubCategory($line)
    {
        $rootId = getDolGlobalInt('TAKEPOS_SUPPLEMENTS_CATEGORY');
        $selected = GETPOSTINT('selectedline');
        if (!getDolGlobalString('TAKEPOS_SUPPLEMENTS') || $rootId <= 0 || $selected <= 0 || !empty($line->fk_parent_line)
            || empty($line->fk_product) || GETPOST('action', 'aZ09') !== 'addline'
            || strpos((string) ($_SERVER['PHP_SELF'] ?? ''), '/takepos/') === false) {
            return 0;
        }
        require_once dirname(__DIR__, 2).'/class/zeroonerestosupplement.class.php';
        if (!ZeroOneRestoSupplement::enabled() || !ZeroOneRestoSupplement::inSubCategory($this->db, (int) $line->fk_product, $rootId)) {
            return 0;
        }
        // Same rule as TakePOS: a supplement chosen on a supplement line goes to the main product.
        $sql = 'SELECT fk_facture, fk_parent_line FROM '.MAIN_DB_PREFIX.'facturedet WHERE rowid = '.((int) $selected);
        $resql = $this->db->query($sql);
        $obj = $resql ? $this->db->fetch_object($resql) : null;
        if (!$obj || (int) $obj->fk_facture !== (int) $line->fk_facture) {
            return 0;
        }
        $parent = (int) $obj->fk_parent_line > 0 ? (int) $obj->fk_parent_line : $selected;
        if ($parent === (int) $line->id) {
            return 0;
        }
        $sql = 'UPDATE '.MAIN_DB_PREFIX.'facturedet SET fk_parent_line = '.((int) $parent).' WHERE rowid = '.((int) $line->id);
        if (!$this->db->query($sql)) {
            $this->error = $this->db->lasterror();
            return -1;
        }
        $line->fk_parent_line = $parent;
        // Keep child lines right after their parent, as Facture::addline does for native supplements.
        require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
        $invoice = new Facture($this->db);
        $invoice->id = (int) $line->fk_facture;
        $invoice->line_order(true, 'DESC');
        return 1;
    }

    /**
     * Apply the "Stock management" checkbox added by 01Resto to the product creation form.
     * Dolibarr's card.php computes it from the product type only; the form choice wins here.
     * @param Product $product Product just created
     * @return int
     */
    private function applyStockableFromCreateForm($product)
    {
        if (!isModEnabled('stock') || !GETPOSTISSET('zeroonerestostockform') || GETPOST('action', 'aZ09') !== 'add') {
            return 0;
        }
        $stockable = GETPOSTISSET('stockable_product') ? 1 : 0;
        if ($stockable === 0 && !empty($product->status_batch) && isModEnabled('productbatch')) {
            $stockable = 1;	// Batch/serial tracking requires stock management, same rule as the edit form.
        }
        if ((int) $product->stockable_product === $stockable) {
            return 0;
        }
        $sql = 'UPDATE '.MAIN_DB_PREFIX.'product SET stockable_product = '.((int) $stockable).' WHERE rowid = '.((int) $product->id);
        if (!$this->db->query($sql)) {
            $this->error = $this->db->lasterror();
            return -1;
        }
        $product->stockable_product = $stockable;
        return 1;
    }
}
