<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

require_once dirname(__DIR__, 3).'/main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once dirname(__DIR__).'/class/zeroonerestosetup.class.php';
require_once dirname(__DIR__).'/class/zeroonerestoclosing.class.php';
require_once dirname(__DIR__).'/class/zeroonerestosupplier.class.php';
require_once dirname(__DIR__).'/class/zeroonerestoreceiptqr.class.php';
require_once dirname(__DIR__).'/class/zeroonerestosupplement.class.php';

if (!$user->admin || !isModEnabled('01resto')) {
    accessforbidden();
}
$langs->loadLangs(array('admin', '01resto@01resto'));
$action = GETPOST('action', 'aZ09');

if (in_array($action, array('apply01resto', 'setTaxFree', 'setSimpleReceipt', 'setTableTransfer', 'setTableDoubleClick', 'setWaiterCopy', 'setCounterToTable', 'setOfflineMenu', 'setDashboard', 'setPosTheme', 'setServiceClosing', 'setClosingCategory', 'setDefaultSupplier', 'setDefaultWarehouse', 'setPayAccount', 'setReceiptQr', 'setSupplementSubcats', 'setSupplementCategory'), true)) {
    // main.inc.php validates the CSRF token; never apply settings via a GET link.
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        accessforbidden();
    }
    $service = new ZeroOneRestoSetup($db);
    if (in_array($action, array('setDefaultSupplier', 'setDefaultWarehouse', 'setPayAccount'), true)) {
        $supplierDefaults = new ZeroOneRestoSupplier($db, $conf->entity);
        $names = array('setDefaultSupplier' => 'ZEROONERESTO_DEFAULT_SUPPLIER', 'setDefaultWarehouse' => 'ZEROONERESTO_DEFAULT_WAREHOUSE', 'setPayAccount' => 'ZEROONERESTO_SUPPLIER_PAY_ACCOUNT');
        $name = $names[$action];
        $report = array('errors' => $supplierDefaults->setDefault($name, GETPOSTINT('defaultid')) ? array() : array($langs->trans('RestoDefaultInvalid')));
    } elseif ($action === 'setClosingCategory') {
        $categoryId=GETPOSTINT('closingcategory');
        $closing=new ZeroOneRestoClosing($db,$conf->entity);
        $valid=false;
        foreach ($closing->ingredientCategories() as $category) if ((int)$category->rowid===$categoryId) $valid=true;
        $report=array('errors'=>array());
        if (!$valid) $report['errors'][]=$langs->trans('RestoClosingCategoryRequired');
        elseif (dolibarr_set_const($db,'ZEROONERESTO_CLOSING_CATEGORY',$categoryId,'chaine',0,'',$conf->entity)<=0) $report['errors'][]=$langs->trans('RestoClosingError');
    } elseif ($action === 'setReceiptQr') {
        $report = array('errors' => array());
        try {
            $qrUrl = ZeroOneRestoReceiptQr::normalizeUrl(GETPOST('receiptqrurl', 'restricthtml'));
            $qrCaption = ZeroOneRestoReceiptQr::normalizeCaption(GETPOST('receiptqrcaption', 'alphanohtml'));
            if (dolibarr_set_const($db, ZeroOneRestoReceiptQr::CONST_URL, $qrUrl, 'chaine', 0, '', $conf->entity) <= 0
                || dolibarr_set_const($db, ZeroOneRestoReceiptQr::CONST_CAPTION, $qrCaption, 'chaine', 0, '', $conf->entity) <= 0) {
                $report['errors'][] = $langs->trans('RestoApplyFailed');
            }
        } catch (RuntimeException $error) {
            $report['errors'][] = $langs->trans($error->getMessage());
        }
    } elseif ($action === 'setSupplementSubcats') {
        $report = $service->setSupplementSubcats($user, GETPOSTINT('supplementsubcats') === 1);
    } elseif ($action === 'setSupplementCategory') {
        // Same TakePOS settings as its own "Bar/Restaurant" page: supplements on, with this root category.
        $categoryId = GETPOSTINT('supplementcategory');
        require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
        $category = new Categorie($db);
        $report = array('errors' => array());
        if ($categoryId <= 0 || $category->fetch($categoryId) <= 0 || (int) $category->type !== 0) {
            $report['errors'][] = $langs->trans('RestoSupplementCategoryRequired');
        } elseif (dolibarr_set_const($db, 'TAKEPOS_SUPPLEMENTS_CATEGORY', $categoryId, 'chaine', 0, '', $conf->entity) <= 0
            || dolibarr_set_const($db, 'TAKEPOS_SUPPLEMENTS', '1', 'chaine', 0, '', $conf->entity) <= 0) {
            $report['errors'][] = $db->lasterror();
        }
    } elseif ($action === 'setTaxFree') {
        $report = $service->setTaxFree($user, GETPOSTINT('taxfree') === 1);
    } elseif ($action === 'setSimpleReceipt') {
        $report = $service->setSimpleReceipt($user, GETPOSTINT('simplereceipt') === 1);
    } elseif ($action === 'setTableTransfer') {
        $report = $service->setTableTransfer($user, GETPOSTINT('tabletransfer') === 1);
    } elseif ($action === 'setTableDoubleClick') {
        $report = $service->setTableDoubleClick($user, GETPOSTINT('tabledoubleclick') === 1);
    } elseif ($action === 'setWaiterCopy') {
        $report = $service->setWaiterCopy($user, GETPOSTINT('waitercopy') === 1);
    } elseif ($action === 'setCounterToTable') {
        $report = $service->setCounterToTable($user, GETPOSTINT('countertotable') === 1);
    } elseif ($action === 'setOfflineMenu') {
        $report = $service->setOfflineMenu($user, GETPOSTINT('offlinemenu') === 1);
    } elseif ($action === 'setDashboard') {
        $report = $service->setDashboard($user, GETPOSTINT('dashboard') === 1);
    } elseif ($action === 'setPosTheme') {
        $report = $service->setPosTheme($user, (string) GETPOST('postheme', 'aZ09'));
    } elseif ($action === 'setServiceClosing') {
        $report = $service->setServiceClosing($user, GETPOSTINT('serviceclosing') === 1);
    } else {
        $report = $service->apply($user);
    }
    if ($report['errors']) {
        setEventMessages($langs->trans('RestoApplyFailed'), $report['errors'], 'errors');
    } else {
        $messages = array('apply01resto'=>'RestoApplied', 'setTaxFree'=>'RestoTaxOptionSaved', 'setSimpleReceipt'=>'RestoReceiptOptionSaved', 'setTableTransfer'=>'RestoTransferOptionSaved', 'setTableDoubleClick'=>'RestoTransferOptionSaved', 'setOfflineMenu'=>'RestoQrOptionSaved', 'setDashboard'=>'RestoDashOptionSaved');
        $messages['setServiceClosing']='RestoClosingOptionSaved';
        $messages['setWaiterCopy']='RestoWaiterCopySaved';
        $messages['setCounterToTable']='RestoCounterToTableSaved';
        $messages['setPosTheme']='RestoPosThemeSaved';
        $messages['setClosingCategory']='RestoClosingCategorySaved';
        $messages['setDefaultSupplier']='RestoDefaultSaved';
        $messages['setDefaultWarehouse']='RestoDefaultSaved';
        $messages['setPayAccount']='RestoDefaultSaved';
        $messages['setReceiptQr']='RestoReceiptQrSaved';
        $messages['setSupplementSubcats']='RestoSupplementSaved';
        $messages['setSupplementCategory']='RestoSupplementSaved';
        $message = $messages[$action];
        setEventMessages($langs->trans($message), null, 'mesgs');
    }
    header('Location: '.$_SERVER['PHP_SELF']);
    exit;
}

llxHeader('', $langs->trans('RestoSetupTitle'));
$back = '<a href="'.DOL_URL_ROOT.'/admin/modules.php">'.$langs->trans('BackToModuleList').'</a>';
print load_fiche_titre($langs->trans('RestoSetupTitle'), $back, 'utensils');
print '<div class="fichecenter">';
print '<p>'.$langs->trans('RestoIntro').'</p>';
print '<form method="post" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="apply01resto">';
print '<p><button class="button button-save" type="submit">'.$langs->trans('RestoActivatePreset').'</button></p>';
print '</form>';

$options = array(
    array('RestoTaxFreeOption', 'RestoTaxFreeHelp', 'setTaxFree', 'taxfree', ZeroOneRestoSetup::taxesDisabled()),
    array('RestoSimpleReceipt', 'RestoSimpleReceiptHelp', 'setSimpleReceipt', 'simplereceipt', getDolGlobalInt('ZEROONERESTO_SIMPLE_RECEIPT') > 0),
    array('RestoTransferOption', 'RestoTransferHelp', 'setTableTransfer', 'tabletransfer', getDolGlobalInt('ZEROONERESTO_TABLE_TRANSFER') > 0),
    array('RestoDoubleClickOption', 'RestoDoubleClickHelp', 'setTableDoubleClick', 'tabledoubleclick', getDolGlobalInt('ZEROONERESTO_TABLE_DOUBLECLICK', 1) > 0),
    array('RestoCounterToTableOption', 'RestoCounterToTableHelp', 'setCounterToTable', 'countertotable', getDolGlobalInt('ZEROONERESTO_COUNTER_TO_TABLE') > 0),
    array('RestoWaiterCopyOption', 'RestoWaiterCopyHelp', 'setWaiterCopy', 'waitercopy', getDolGlobalInt('ZEROONERESTO_WAITER_COPY') > 0),
    array('RestoQrOption', 'RestoQrHelp', 'setOfflineMenu', 'offlinemenu', getDolGlobalInt('ZEROONERESTO_QR_OFFLINE') > 0),
    array('RestoDashOption', 'RestoDashOptionHelp', 'setDashboard', 'dashboard', getDolGlobalInt('ZEROONERESTO_DASHBOARD', 1) > 0),
    array('RestoClosingOption', 'RestoClosingOptionHelp', 'setServiceClosing', 'serviceclosing', getDolGlobalInt('ZEROONERESTO_SERVICE_CLOSING', 1) > 0),
    array('RestoSupplementSubcatsOption', 'RestoSupplementSubcatsHelp', 'setSupplementSubcats', 'supplementsubcats', ZeroOneRestoSupplement::enabled()),
);
print '<div class="div-table-responsive"><table class="noborder centpercent">';
print '<tr class="liste_titre"><th>'.$langs->trans('RestoOptions').'</th><th class="right">'.$langs->trans('Status').'</th></tr>';
foreach ($options as $option) {
    list($label, $help, $optionAction, $field, $enabled) = $option;
    print '<tr class="oddeven"><td><strong>'.$langs->trans($label).'</strong><br><span class="opacitymedium">'.$langs->trans($help).'</span></td><td class="right nowrap">';
    print '<form method="post" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'">';
    print '<input type="hidden" name="token" value="'.newToken().'">';
    print '<input type="hidden" name="action" value="'.$optionAction.'">';
    print '<input type="hidden" name="'.$field.'" value="'.($enabled ? '0' : '1').'">';
    print '<button type="submit" role="switch" aria-checked="'.($enabled ? 'true' : 'false').'" aria-label="'.dol_escape_htmltag($langs->transnoentities($label)).'" title="'.dol_escape_htmltag($langs->transnoentities($enabled ? 'Disable' : 'Activate')).'" style="background:transparent;border:0;cursor:pointer;padding:0;vertical-align:middle">';
    print img_picto($langs->trans($enabled ? 'Enabled' : 'Disabled'), $enabled ? 'switch_on' : 'switch_off');
    print '</button></form></td></tr>';
}
print '<tr class="oddeven"><td><strong>'.$langs->trans('RestoPosTheme').'</strong><br><span class="opacitymedium">'.$langs->trans('RestoPosThemeHelp').'</span></td><td class="right">';
print '<form method="post" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'">';
print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="setPosTheme">';
print '<select name="postheme" aria-label="'.dol_escape_htmltag($langs->trans('RestoPosTheme')).'">';
foreach (ZeroOneRestoSetup::posThemes() as $themeCode => $themeLabel) {
    print '<option value="'.dol_escape_htmltag($themeCode).'"'.($themeCode === ZeroOneRestoSetup::posTheme() ? ' selected' : '').'>'.$langs->trans($themeLabel).'</option>';
}
print '</select> <button type="submit" class="button">'.$langs->trans('Save').'</button></form></td></tr>';
// Supplement category (TakePOS setting) and the sub-categories shown as tiles in TakePOS.
$supplementRoot = getDolGlobalString('TAKEPOS_SUPPLEMENTS') ? getDolGlobalInt('TAKEPOS_SUPPLEMENTS_CATEGORY') : 0;
require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
$productCategories = (new Categorie($db))->get_full_arbo('product');
print '<tr class="oddeven"><td><strong>'.$langs->trans('RestoSupplementCategory').'</strong><br><span class="opacitymedium">'.$langs->trans('RestoSupplementCategoryHelp').'</span>';
if ($supplementRoot > 0) {
    $supplementTree = ZeroOneRestoSupplement::tree($db, $supplementRoot);
    $counts = ZeroOneRestoSupplement::productCounts($db, array_merge(array($supplementRoot), array_column($supplementTree, 'id')));
    print '<br>'.$langs->trans('RestoSupplementDirect', (int) ($counts[$supplementRoot] ?? 0));
    if ($supplementTree) {
        print '<ul style="margin:4px 0">';
        foreach ($supplementTree as $sub) {
            $nb = (int) ($counts[$sub['id']] ?? 0);
            print '<li>'.dol_escape_htmltag($sub['label']).' : '.$langs->trans('RestoSupplementProducts', $nb).($nb === 0 ? ' <span class="badge badge-status1">'.$langs->trans('RestoSupplementEmpty').'</span>' : '').'</li>';
        }
        print '</ul>';
    } else {
        print '<br><span class="opacitymedium">'.$langs->trans('RestoSupplementNoSub').'</span>';
    }
}
print '</td><td class="right">';
print '<form method="post" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'">';
print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="setSupplementCategory">';
print '<select name="supplementcategory" aria-label="'.dol_escape_htmltag($langs->trans('RestoSupplementCategory')).'" required><option value="">'.$langs->trans('Select').'</option>';
foreach ((is_array($productCategories) ? $productCategories : array()) as $category) {
    print '<option value="'.((int) $category['id']).'"'.((int) $category['id'] === $supplementRoot ? ' selected' : '').'>'.dol_escape_htmltag($category['fulllabel']).'</option>';
}
print '</select> <button type="submit" class="button">'.$langs->trans('Save').'</button></form></td></tr>';
$closing=new ZeroOneRestoClosing($db,$conf->entity);
print '<tr class="oddeven"><td><strong>'.$langs->trans('RestoClosingCategory').'</strong><br><span class="opacitymedium">'.$langs->trans('RestoClosingCategoryHelp').'</span></td><td class="right">';
print '<form method="post" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'">';
print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="setClosingCategory">';
print '<select name="closingcategory" aria-label="'.dol_escape_htmltag($langs->trans('RestoClosingCategory')).'" required><option value="">'.$langs->trans('Select').'</option>';
foreach ($closing->ingredientCategories() as $category) {
    print '<option value="'.((int)$category->rowid).'"'.((int)$category->rowid===getDolGlobalInt('ZEROONERESTO_CLOSING_CATEGORY')?' selected':'').'>'.dol_escape_htmltag($category->label).' (#'.((int)$category->rowid).')</option>';
}
print '</select> <button type="submit" class="button">'.$langs->trans('Save').'</button></form></td></tr>';
$supplierDefaults = new ZeroOneRestoSupplier($db, $conf->entity);
$defaultRows = array(
    array('RestoDefaultSupplier', 'RestoDefaultSupplierHelp', 'setDefaultSupplier', $supplierDefaults->suppliers(), getDolGlobalInt('ZEROONERESTO_DEFAULT_SUPPLIER')),
    array('RestoDefaultWarehouse', 'RestoDefaultWarehouseHelp', 'setDefaultWarehouse', $supplierDefaults->warehouses(), getDolGlobalInt('ZEROONERESTO_DEFAULT_WAREHOUSE')),
    array('RestoPayAccount', 'RestoPayAccountHelp', 'setPayAccount', $supplierDefaults->accounts(), getDolGlobalInt('ZEROONERESTO_SUPPLIER_PAY_ACCOUNT')),
);
foreach ($defaultRows as $row) {
    list($label, $help, $defaultAction, $choices, $current) = $row;
    print '<tr class="oddeven"><td><strong>'.$langs->trans($label).'</strong><br><span class="opacitymedium">'.$langs->trans($help).'</span></td><td class="right">';
    print '<form method="post" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'">';
    print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="'.$defaultAction.'">';
    print '<select name="defaultid" aria-label="'.dol_escape_htmltag($langs->trans($label)).'"><option value="0">'.$langs->trans('RestoNoDefault').'</option>';
    foreach ($choices as $choiceId => $choiceLabel) {
        print '<option value="'.((int) $choiceId).'"'.((int) $choiceId === $current ? ' selected' : '').'>'.dol_escape_htmltag($choiceLabel).'</option>';
    }
    print '</select> <button type="submit" class="button">'.$langs->trans('Save').'</button></form></td></tr>';
}
print '<tr class="oddeven"><td><strong>'.$langs->trans('RestoReceiptQr').'</strong><br><span class="opacitymedium">'.$langs->trans('RestoReceiptQrHelp').'</span></td><td class="right">';
print '<form method="post" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'">';
print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="setReceiptQr">';
print '<input type="url" class="minwidth300" name="receiptqrurl" placeholder="https://" maxlength="'.ZeroOneRestoReceiptQr::MAX_URL_LENGTH.'" value="'.dol_escape_htmltag(getDolGlobalString(ZeroOneRestoReceiptQr::CONST_URL)).'" aria-label="'.dol_escape_htmltag($langs->trans('RestoReceiptQrUrl')).'" title="'.dol_escape_htmltag($langs->trans('RestoReceiptQrUrl')).'"><br>';
print '<input type="text" class="minwidth300" name="receiptqrcaption" maxlength="'.ZeroOneRestoReceiptQr::MAX_CAPTION_LENGTH.'" value="'.dol_escape_htmltag(getDolGlobalString(ZeroOneRestoReceiptQr::CONST_CAPTION, $langs->transnoentities('RestoReceiptQrDefaultCaption'))).'" aria-label="'.dol_escape_htmltag($langs->trans('RestoReceiptQrCaption')).'" title="'.dol_escape_htmltag($langs->trans('RestoReceiptQrCaption')).'"> ';
print '<button type="submit" class="button">'.$langs->trans('Save').'</button></form></td></tr>';
print '</table></div><br>';
if (getDolGlobalInt('ZEROONERESTO_QR_OFFLINE')) {
    print '<p><a class="butAction" href="'.dol_buildpath('/01resto/admin/offlinemenu.php', 1).'">'.$langs->trans('RestoQrManage').'</a></p>';
}

print '<div class="div-table-responsive"><table class="noborder centpercent">';
print '<tr class="liste_titre"><th>'.$langs->trans('RestoFeature').'</th><th class="right">'.$langs->trans('Status').'</th></tr>';
$ready = true;
foreach (ZeroOneRestoSetup::modules() as $module => $label) {
    $enabled = ZeroOneRestoSetup::enabled($module);
    $ready = $ready && $enabled;
    print '<tr class="oddeven"><td>'.$langs->trans($label).'</td><td class="right">';
    print '<span class="badge '.($enabled ? 'badge-status4' : 'badge-status0').'">'.$langs->trans($enabled ? 'RestoEnabled' : 'RestoDisabled').'</span>';
    print '</td></tr>';
}
$restaurant = getDolGlobalInt('TAKEPOS_BAR_RESTAURANT') > 0;
$terminal = getDolGlobalInt('TAKEPOS_NUM_TERMINALS') > 0;
foreach (array('RestoRestaurantMode' => $restaurant, 'RestoTerminal' => $terminal) as $label => $enabled) {
    $ready = $ready && $enabled;
    print '<tr class="oddeven"><td>'.$langs->trans($label).'</td><td class="right"><span class="badge '.($enabled ? 'badge-status4' : 'badge-status0').'">'.$langs->trans($enabled ? 'RestoEnabled' : 'RestoDisabled').'</span></td></tr>';
}
print '</table></div>';
print '<p><strong>'.$langs->trans($ready ? 'RestoReady' : 'RestoPending').'</strong></p>';
print '<p>'.$langs->trans('RestoNextSteps').'</p>';
if (ZeroOneRestoSetup::enabled('modTakePos')) {
    print '<div class="tabsAction">';
    print '<a class="butAction" href="'.DOL_URL_ROOT.'/takepos/index.php">'.$langs->trans('RestoOpenPOS').'</a>';
    print '<a class="butAction" href="'.DOL_URL_ROOT.'/takepos/admin/bar.php">'.$langs->trans('RestoConfigureTables').'</a>';
    print '<a class="butAction" href="'.DOL_URL_ROOT.'/takepos/admin/terminal.php?terminal=1">'.$langs->trans('RestoConfigureTerminal').'</a>';
    print '</div>';
}
print '</div>';
llxFooter();
$db->close();
