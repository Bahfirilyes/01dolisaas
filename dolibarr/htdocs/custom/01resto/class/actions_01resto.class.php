<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
require_once DOL_DOCUMENT_ROOT.'/core/class/commonhookactions.class.php';

/** Receipt extension loaded through TakePOS's native receipt factory. */
class Actions01resto extends CommonHookActions
{
    public $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * TakePOS buttons, applied each time the ticket is (re)loaded:
     * - remove "Free zone" (product/service not predefined);
     * - remove "Payment" (and its partialreturns "Refund" form): sales are cashed with "Direct payment (cash)";
     * - when the ticket is a credit note still to refund (partialreturns "checktype" answers "credit"),
     *   "Direct payment" becomes "Direct refund": one click refunds the whole credit note in cash, then shows it.
     */
    public function completeTakePosInvoiceHeader($parameters, &$object, &$action, $hookmanager)
    {
        if (!in_array('takeposinvoice', $hookmanager->contextarray, true)) {
            return 0;
        }
        global $langs;
        $langs->load('01resto@01resto');
        $json = static function ($value) {
            return json_encode((string) $value, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
        };
        $directLabel = $json('<span class="far fa-money-bill-alt paddingrightonly"></span><div class="trunc">'.dol_escape_htmltag($langs->transnoentities('RestoDirectRefund')).'</div>');
        $token = $json(newToken());
        $supplementLabel = $json($langs->transnoentities('RestoBtnSupplement'));
        $notesLabel = $json($langs->transnoentities('RestoBtnNotes'));
        $this->resprints = $this->supplementCategoriesScript().'<script>jQuery(function($){'
            .'var calls=function(name){return $(".actionbutton").filter(function(){return ($(this).attr("onclick")||"").indexOf(name+"(")===0;});};'
            .'calls("FreeZone").remove();calls("CloseBill").remove();'
            // Shorter labels: the native ones are truncated on the buttons.
            .'calls("LoadProducts").filter(function(){return $(this).attr("onclick").indexOf("supplements")>0;}).find(".trunc").text('.$supplementLabel.');'
            .'calls("TakeposOrderNotes").find(".trunc").text('.$notesLabel.');'
            // TakePOS pages the buttons when it builds more than 12; after the removals they may all fit on one page.
            .'var all=$(".actionbutton").not("#actionnext,#actionprevious");if($("#actionnext").length&&all.length<=12){all.css("display","");$("#actionnext,#actionprevious").remove();}'
            .'var direct=calls("DirectPayment");if(!direct.length){return;}'
            .'if(direct.data("restoHtml")===undefined){direct.data("restoHtml",direct.html());}'
            .'var setMode=function(refund){if(refund!==direct.hasClass("resto-refund-mode")){direct.toggleClass("resto-refund-mode",refund).html(refund?'.$directLabel.':direct.data("restoHtml"));}};'
            .'var id=$("#invoiceid").val();setMode(false);'
            // partialreturns answers "credit" for a credit note still to refund
            .'if(id&&id!=="0"){$.get("invoice.php?action=checktype&token="+'.$token.'+"&invoiceid="+encodeURIComponent(id),function(r){if($("#invoiceid").val()===id){setMode($.trim(r)==="credit");}});}'
            .'if(!window.restoDirectPayment&&typeof window.DirectPayment==="function"){window.restoDirectPayment=window.DirectPayment;'
            .'window.DirectPayment=function(){var btn=calls("DirectPayment");if(!btn.hasClass("resto-refund-mode")){return window.restoDirectPayment();}'
            .'var id=$("#invoiceid").val();if(!id){return;}btn.prop("disabled",true);'
            .'$("#poslines").load("invoice.php?place="+encodeURIComponent(place)+"&action=valid&token="+'.$token.'+"&pay=LIQ&amount=0&excess=0&invoiceid="+encodeURIComponent(id),function(){'
            .'btn.prop("disabled",false);if($("#actionprevious").is(":visible")){$("#actionprevious").click();}'
            .'$("#poslines").load("invoice.php?place="+encodeURIComponent(place)+"&action=history&token="+'.$token.'+"&placeid="+encodeURIComponent(id));});};}'
            .'});</script>';
        return 0;
    }

    /**
     * Supplement sub-categories in TakePOS: the "Supplements" button opens the supplement category like any other
     * category, showing its sub-categories (Fromage, Viande...) as tiles, then the products placed directly in it.
     * Native TakePOS only lists products placed directly in TAKEPOS_SUPPLEMENTS_CATEGORY.
     */
    private function supplementCategoriesScript()
    {
        $rootId = getDolGlobalInt('TAKEPOS_SUPPLEMENTS_CATEGORY');
        require_once dirname(__DIR__).'/class/zeroonerestosupplement.class.php';
        if (!getDolGlobalString('TAKEPOS_SUPPLEMENTS') || $rootId <= 0 || !ZeroOneRestoSupplement::enabled()) {
            return '';
        }
        $tree = ZeroOneRestoSupplement::tree($this->db, $rootId);
        if (!$tree) {
            return '';
        }
        $flags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE;
        return '<script>(function($){'
            .'window.restoSupplementRoot='.((int) $rootId).';'
            // Make the supplement tree known to TakePOS's sub-category navigation (refreshed on each ticket reload).
            .'if(typeof subcategories!=="undefined"&&subcategories){var known={};$.each(subcategories,function(k,v){known[v.rowid]=true;});'
            .'$.each('.json_encode($tree, $flags).',function(i,v){if(known[v.rowid]){return;}if($.isArray(subcategories)){subcategories.push(v);}else{subcategories["resto"+v.rowid]=v;}});}'
            .'if(window.restoLoadProducts||typeof window.LoadProducts!=="function"){return;}'
            .'window.restoLoadProducts=window.LoadProducts;'
            .'window.LoadProducts=function(position,issubcat){'
            .'if(position!=="supplements"){return window.restoLoadProducts.apply(this,arguments);}'
            // Open the root as a regular category: TakePOS reads its id from #catdiv<position>.
            .'var anchor=$("#catdivrestosupplements");if(!anchor.length){anchor=$("<div id=\\"catdivrestosupplements\\" style=\\"display:none\\"></div>").appendTo("body");}'
            .'anchor.data("rowid",window.restoSupplementRoot);'
            .'return window.restoLoadProducts("restosupplements",false);};'
            .'})(jQuery);</script>';
    }

    /**
     * Product creation form: add the native "Stock management" checkbox, which Dolibarr only shows when editing.
     * Its value is applied after creation by the PRODUCT_CREATE trigger (core/triggers).
     */
    public function formObjectOptions($parameters, &$object, &$action, $hookmanager)
    {
        if (!in_array('productcard', $hookmanager->contextarray, true) || $action !== 'create' || !isModEnabled('stock')) {
            return 0;
        }
        global $langs;
        $langs->load('products');
        if (GETPOSTISSET('zeroonerestostockform')) {
            $checked = GETPOSTISSET('stockable_product');
        } else {
            $checked = (GETPOSTINT('type') == 0 || getDolGlobalInt('STOCK_SUPPORTS_SERVICES'));
        }
        $this->resprints = '<tr id="zeroonerestostockrow"><td><label for="stockable_product">'.$langs->trans('StockableProduct').'</label></td><td>'
            .'<input type="hidden" name="zeroonerestostockform" value="1">'
            .'<input type="checkbox" id="stockable_product" name="stockable_product"'.($checked ? ' checked' : '').'>'
            .'</td></tr>'
            .'<script>$(function(){var row=$("#zeroonerestostockrow"),wh=$("select[name=fk_default_warehouse]").closest("tr");'
            .'if(wh.length){row.insertBefore(wh);}'
            .'$("#stockable_product").on("change",function(){wh.toggle(this.checked);}).trigger("change");});</script>';
        return 0;
    }

    public function doActions($parameters, &$object, &$action, $hookmanager)
    {
        // Public auto-order sets a session-wide mobile layout flag. A later normal
        // cashier request must not inherit it, or invoice.php returns before its lines.
        if (in_array('takeposinvoice', $hookmanager->contextarray, true)
            && !defined('INCLUDE_PHONEPAGE_FROM_PUBLIC_PAGE')
            && (string) GETPOST('mobilepage', 'alpha') === ''
            && !empty($_SESSION['basiclayout'])) {
            $_SESSION['basiclayout'] = 0;
        }
        if (in_array('invoicesuppliercard', $hookmanager->contextarray, true)) {
            $this->supplierInvoiceDefaults($action);
            return $this->supplierValidateAndPay($action);
        }
        return 0;
    }

    /**
     * On the validation confirmation, validate and pay the supplier invoice from the configured account.
     * @return int 1 when handled here (the card must not validate again), 0 to let Dolibarr proceed
     */
    private function supplierValidateAndPay(&$action)
    {
        global $conf, $user, $langs;
        if ($action !== 'confirm_valid' || GETPOST('confirm', 'alpha') !== 'yes') {
            return 0;
        }
        require_once dirname(__DIR__).'/class/zeroonerestosupplier.class.php';
        require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.facture.class.php';
        $defaults = new ZeroOneRestoSupplier($this->db, $conf->entity);
        $canCreate = $user->hasRight('fournisseur', 'facture', 'creer') || $user->hasRight('supplier_invoice', 'creer');
        $canValidate = getDolGlobalString('MAIN_USE_ADVANCED_PERMS') ? $user->hasRight('fournisseur', 'supplier_invoice_advance', 'validate') : $canCreate;
        if (!$defaults->payAccount() || !$canValidate || !$canCreate) {
            return 0;
        }
        $invoice = new FactureFournisseur($this->db);
        if ($invoice->fetch(GETPOSTINT('id')) <= 0 || (int) $invoice->status !== FactureFournisseur::STATUS_DRAFT) {
            return 0;
        }
        $warehouse = GETPOSTINT('idwarehouse');
        $stockNeeded = isModEnabled('stock') && getDolGlobalString('STOCK_CALCULATE_ON_SUPPLIER_BILL')
            && $invoice->hasProductsOrServices(getDolGlobalString('STOCK_SUPPORTS_SERVICES') ? 1 : 2);
        if ($stockNeeded && $warehouse <= 0) {
            return 0; // Dolibarr reports the missing warehouse.
        }
        $langs->load('01resto@01resto');
        $error = $defaults->validateAndPay($invoice, $user, $stockNeeded ? $warehouse : 0);
        if ($error !== '') {
            setEventMessages($langs->trans('RestoValidatePayFailed'), array($langs->trans($error)), 'errors');
            $action = '';
            return 1;
        }
        if (!getDolGlobalString('MAIN_DISABLE_PDF_AUTOUPDATE')) {
            $invoice->fetch($invoice->id);
            $invoice->generateDocument($invoice->model_pdf, $langs);
        }
        setEventMessages($langs->trans('RestoValidatedAndPaid'), null, 'mesgs');
        header('Location: '.DOL_URL_ROOT.'/fourn/facture/card.php?id='.((int) $invoice->id));
        exit;
    }

    /** Create supplier invoices directly for the default supplier and preselect the default warehouse. */
    private function supplierInvoiceDefaults($action)
    {
        global $conf, $user, $langs;
        require_once dirname(__DIR__).'/class/zeroonerestosupplier.class.php';
        $defaults = new ZeroOneRestoSupplier($this->db, $conf->entity);
        $canCreate = $user->hasRight('fournisseur', 'facture', 'creer') || $user->hasRight('supplier_invoice', 'creer');
        // Plain "New supplier invoice" only: a chosen supplier, origin document, template, credit note or ?manual=1 keeps the standard form.
        if ($action === 'create' && $canCreate && GETPOSTINT('socid') <= 0 && GETPOST('origin', 'alpha') === '' && GETPOSTINT('fac_rec') <= 0
            && GETPOSTINT('type') === 0 && !GETPOSTINT('manual') && $defaults->defaultSupplier()) {
            $id = $defaults->createDefaultInvoice($user);
            if ($id > 0) {
                header('Location: '.DOL_URL_ROOT.'/fourn/facture/card.php?id='.((int) $id));
                exit;
            }
            $langs->load('01resto@01resto');
            setEventMessages($langs->trans('RestoDefaultInvoiceError'), null, 'errors');
        }
        // The validation and back-to-draft dialogs read idwarehouse from the request.
        if (in_array($action, array('valid', 'edit', 'confirm_valid', 'confirm_edit'), true) && !GETPOSTISSET('idwarehouse')) {
            $warehouse = $defaults->defaultWarehouse();
            if ($warehouse) {
                $_GET['idwarehouse'] = $warehouse;
            }
        }
    }

    public function TakeposReceipt($parameters, &$object, &$action, $hookmanager)
    {
        global $db, $conf, $langs, $mysoc, $user, $nojs;
        if (!getDolGlobalInt('ZEROONERESTO_SIMPLE_RECEIPT')) {
            return 0;
        }
        $gift = GETPOSTINT('gift');
        $facid = GETPOST('specimen') ? 0 : GETPOSTINT('facid');
        if (!$facid && !GETPOST('specimen') && !empty($object->id)) {
            $facid = (int) $object->id;
        }
        $action = GETPOST('action', 'aZ09');
        $place = GETPOST('place', 'aZ09');
        ob_start();
        try {
            include dirname(__DIR__).'/tpl/receipt.tpl.php';
            $this->resprints = ob_get_clean();
        } catch (Throwable $error) {
            ob_end_clean();
            throw $error;
        }
        return 1;
    }

    /**
     * Render the dedicated kitchen template tag using native ESC/POS output.
     * @param array<string,mixed> $parameters Hook parameters including invoice and tag.
     * @param dolReceiptPrinter $object Native printer with selected order destination.
     * @param string $action Hook action.
     * @param HookManager $hookmanager Active hook manager.
     * @return int One when the dedicated tag was rendered, zero otherwise.
     */
    public function sendToPrinterAfter($parameters, &$object, &$action, $hookmanager)
    {
        global $db, $langs, $user, $conf;
        if (($parameters['vals']['tag'] ?? '') === 'ZEROONERESTO_CASH_RECEIPT') {
            return $this->renderCashReceipt($parameters['object'], $object);
        }
        if (($parameters['vals']['tag'] ?? '') === 'ZEROONERESTO_THANKS_QR') {
            return $this->renderThanksQr($object, (int) ($parameters['nbcharactbyline'] ?? 48));
        }
        if (($parameters['vals']['tag'] ?? '') !== 'ZEROONERESTO_KITCHEN_ORDER'
            || !in_array((int) $object->orderprinter, array(1, 2, 3), true)) {
            return 0;
        }
        require_once __DIR__.'/zeroonerestokitchen.class.php';
        $langs->load('01resto@01resto');
        $table = '';
        $place = GETPOSTINT('place');
        if ($place > 0) {
            $sql = 'SELECT label FROM '.$db->prefix().'takepos_floor_tables WHERE rowid='.(int) $place.' AND entity='.(int) $conf->entity;
            $result = $db->query($sql);
            if ($result && ($row = $db->fetch_object($result))) { $table = $row->label; }
        }
        $operator = trim($user->getFullName($langs));
        if ($operator === '') { $operator = $user->login; }
        $labels = array(
            'title' => $langs->transnoentities((int) $object->orderprinter === 3 ? 'ServerOrderTitle' : 'KitchenOrderTitle'),
            // No table (counter order, place 0): print "Emporter" instead of "Table: 0".
            'table' => ($place > 0 ? $langs->transnoentities('KitchenOrderTable').': '.($table !== '' ? $table : (string) $place) : $langs->transnoentities('KitchenOrderTakeaway')),
            'user' => $langs->transnoentities('KitchenOrderUser').': '.$operator,
            'date' => dol_print_date(dol_now(), 'dayhour'),
            'note' => $langs->transnoentities('KitchenOrderNote').':',
            'context' => $langs->transnoentities('KitchenOrderFor').':',
            'orphan' => $langs->transnoentities('KitchenOrderSupplement'),
        );
        $text = ZeroOneRestoKitchen::build($parameters['object']->lines, (int) $object->orderprinter, $labels);
        $object->printer->text($text);
        require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
        require_once __DIR__.'/zeroonerestokitchenlog.class.php';
        ZeroOneRestoKitchenLog::record('rendered', (int) $conf->entity, (int) $parameters['object']->id, (int) $object->orderprinter);
        if ((int) $object->orderprinter === 2
            && getDolGlobalInt('ZEROONERESTO_WAITER_COPY')
            && getDolGlobalString('TAKEPOS_PRINT_METHOD') === 'takeposconnector'
            && GETPOST('action', 'aZ09') === 'order') {
            $labels['title'] = $langs->transnoentities('ServerOrderTitle');
            $copyText = ZeroOneRestoKitchen::build($parameters['object']->lines, 2, $labels);
            $connector = new \Mike42\Escpos\PrintConnectors\DummyPrintConnector();
            $copyPrinter = new \Mike42\Escpos\Printer($connector);
            $copyPrinter->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);
            $copyPrinter->text($copyText);
            $copyPrinter->feed();
            $copyPrinter->cut();
            $encoded = rtrim(strtr(base64_encode($connector->getData()), '+/', '-_'), '=');
            $copyPrinter->close();
            require_once DOL_DOCUMENT_ROOT.'/core/lib/geturl.lib.php';
            $url = rtrim(getDolGlobalString('TAKEPOS_PRINT_SERVER'), '/').'/printer/index.php?printer=3';
            $response = getURLContent($url, 'POST', http_build_query(array('invoice' => $encoded)), 0, array('Content-Type: application/x-www-form-urlencoded'), array('http', 'https'), 1, -1, 3, 20);
            if ((int) ($response['http_code'] ?? 0) !== 200) {
                ZeroOneRestoKitchenLog::record('waiter-copy-failed', (int) $conf->entity, (int) $parameters['object']->id, 3);
                setEventMessages($langs->trans('WaiterCopyFailed'), null, 'errors');
            } else {
                ZeroOneRestoKitchenLog::record('waiter-copy-submitted', (int) $conf->entity, (int) $parameters['object']->id, 3);
            }
        }

        return 1;
    }

    /**
     * Emit the customer receipt through the native ESC/POS printer.
     * @param Facture $invoice Invoice being printed.
     * @param dolReceiptPrinter $printer Native printer instance.
     * @return int One when handled.
     */
    private function renderCashReceipt($invoice, $printer)
    {
        global $mysoc, $langs, $conf;
        require_once __DIR__.'/zeroonerestocash.class.php';
        require_once __DIR__.'/zeroonerestokitchenlog.class.php';
        $langs->loadLangs(array('bills', '01resto@01resto'));
        $printer->printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_CENTER);
        // Phone number first: taken from the company setup (Setup > Company/Organization) so it can be changed there.
        $phone = ZeroOneRestoKitchen::plain((string) $mysoc->phone);
        if ($phone !== '') {
            $printer->printer->text($langs->transnoentities('RestoReceiptPhone').' : '.$phone."\n");
        }
        $printer->printer->setEmphasis(true);
        $printer->printer->text(ZeroOneRestoKitchen::plain((string) $mysoc->name)."\n");
        $printer->printer->setEmphasis(false);
        $printer->printer->text($langs->transnoentities('Invoice').' '.ZeroOneRestoKitchen::plain((string) $invoice->ref)."\n");
        // Table number, or "Emporter" for a sale without table.
        require_once __DIR__.'/zeroonerestoplace.class.php';
        $place = ZeroOneRestoPlace::find($this->db, $invoice);
        if ($place !== null) {
            $printer->printer->setEmphasis(true);
            $printer->printer->text(ZeroOneRestoKitchen::plain($place > 0 ? $langs->transnoentities('KitchenOrderTable').' : '.ZeroOneRestoPlace::tableLabel($this->db, $place) : $langs->transnoentities('KitchenOrderTakeaway'))."\n");
            $printer->printer->setEmphasis(false);
        }
        // User who created the sale, under the invoice number.
        $seller = $this->receiptSellerLogin($invoice);
        if ($seller !== '') {
            $printer->printer->text($langs->transnoentities('RestoReceiptUser').' : '.$seller."\n");
        }
        $printer->printer->text("\n");
        $printer->printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);
        $multi = isModEnabled('multicurrency') && (float) $invoice->multicurrency_tx !== 1.0;
        $total = (float) ($multi ? $invoice->multicurrency_total_ttc : $invoice->total_ttc);
        $body = ZeroOneRestoCash::build($invoice->lines, $total, static function (float $amount) use ($langs): string { return price($amount, 0, $langs); }, $multi, getDolGlobalInt('RECEIPT_PRINTER_NB_CHARACT_BY_LINE', 48), array($langs->transnoentities('RestoReceiptColQtyArticle'), $langs->transnoentities('RestoReceiptColPrice')));
        $printer->printer->text($body);
        ZeroOneRestoKitchenLog::record('cash-rendered', (int) $conf->entity, (int) $invoice->id, 0);
        return 1;
    }

    /**
     * Login of the user who created the invoice (falls back to the current user).
     * @param Facture $invoice Invoice being printed.
     * @return string Login, or an empty string when unknown.
     */
    private function receiptSellerLogin($invoice)
    {
        global $user;
        $authorId = (int) (!empty($invoice->user_creation_id) ? $invoice->user_creation_id : ($invoice->fk_user_author ?? 0));
        if ($authorId > 0) {
            if (is_object($user) && (int) $user->id === $authorId) {
                return ZeroOneRestoKitchen::plain((string) $user->login);
            }
            require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
            $author = new User($this->db);
            if ($author->fetch($authorId) > 0) {
                return ZeroOneRestoKitchen::plain((string) $author->login);
            }
        }
        return is_object($user) ? ZeroOneRestoKitchen::plain((string) $user->login) : '';
    }

    /**
     * Print the "thank you / follow us" QR configured in the module setup ({zerooneresto_thanks_qr} tag).
     * Prints nothing when no link is configured, so the tag can stay in the template.
     * @param dolReceiptPrinter $printer Native printer instance.
     * @param int $charsPerLine Characters per line of the receipt.
     * @return int One when handled.
     */
    private function renderThanksQr($printer, $charsPerLine)
    {
        global $langs;
        require_once __DIR__.'/zeroonerestoreceiptqr.class.php';
        $url = getDolGlobalString(ZeroOneRestoReceiptQr::CONST_URL);
        if ($url === '') {
            return 1;
        }
        $langs->load('01resto@01resto');
        $caption = getDolGlobalString(ZeroOneRestoReceiptQr::CONST_CAPTION, $langs->transnoentities('RestoReceiptQrDefaultCaption'));
        try {
            ZeroOneRestoReceiptQr::render($printer->printer, $url, ZeroOneRestoReceiptQr::normalizeCaption($caption), $charsPerLine);
        } catch (Throwable $error) {
            // Never block the receipt because of the QR: log and continue.
            dol_syslog('01resto: receipt QR not printed: '.$error->getMessage(), LOG_WARNING);
        }
        return 1;
    }
}
