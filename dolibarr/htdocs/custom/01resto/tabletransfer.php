<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
define('NOREQUIREMENU', 1);
require_once dirname(__DIR__, 2).'/main.inc.php';
require_once __DIR__.'/class/zeroonerestotabletransfer.class.php';
$langs->loadLangs(array('main', 'cashdesk', '01resto@01resto'));
$service = new ZeroOneRestoTableTransfer($db);
$action = GETPOST('action', 'aZ09');
try { $service->authorize($user, $action === 'counterToTable' ? 'ZEROONERESTO_COUNTER_TO_TABLE' : 'ZEROONERESTO_TABLE_TRANSFER'); } catch (RuntimeException $error) { accessforbidden($langs->trans($error->getMessage())); }
$terminal = (string) ($_SESSION['takeposterminal'] ?? '');
$invoiceId = GETPOSTINT('invoiceid');
$source = GETPOSTINT('source');
$destination = GETPOSTINT('destination');
if (GETPOSTINT('ajax') === 1) {
    if (!($action === 'sourceInfo' && $_SERVER['REQUEST_METHOD'] === 'GET') && !(in_array($action, array('transfer', 'counterToTable'), true) && $_SERVER['REQUEST_METHOD'] === 'POST')) accessforbidden();
    top_httphead('application/json', 1);
    try {
        if ($action === 'counterToTable') {
            $moved = $service->moveCounter($user, GETPOST('counter', 'alphanohtml'), $destination, $terminal);
            print json_encode(array('success' => true, 'moved' => $moved, 'url' => DOL_URL_ROOT.'/takepos/index.php?place='.$destination));
        } elseif ($action === 'sourceInfo') {
            print json_encode(array('success' => true, 'order' => $service->sourceForTable($user, $source, $terminal)));
        } else {
            $service->transfer($user, $invoiceId, $source, $destination, $terminal);
            print json_encode(array('success' => true, 'url' => DOL_URL_ROOT.'/takepos/index.php?place='.$destination));
        }
    } catch (RuntimeException $error) {
        http_response_code(409);
        print json_encode(array('success' => false, 'code' => $error->getMessage(), 'error' => $langs->transnoentities($error->getMessage())));
    }
    $db->close();
    exit;
}
$errorMessage = '';
$success = false;
$tables = array();
try {
    if ($action === 'transfer') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') accessforbidden();
        $service->transfer($user, $invoiceId, $source, $destination, $terminal);
        $success = true;
    } else {
        $service->source($invoiceId, $source, $terminal);
    }
    if (!$success) $tables = $service->tables($terminal);
} catch (RuntimeException $error) {
    $errorMessage = $langs->trans($error->getMessage());
    try { $tables = $service->tables($terminal); } catch (RuntimeException $ignored) {}
}
top_htmlhead('', $langs->trans('RestoTransferTable'));
print '<body><div class="fichecenter" style="padding:20px">';
print load_fiche_titre($langs->trans('RestoTransferTable'), '', 'exchange-alt');
if ($success) {
    $url = DOL_URL_ROOT.'/takepos/index.php?place='.$destination;
    print '<div class="ok">'.$langs->trans('RestoTransferSuccess').'</div>';
    print '<p><a target="_top" class="button" href="'.dol_escape_htmltag($url).'">'.$langs->trans('RestoOpenPOS').'</a></p>';
    print '<script>window.top.location.assign('.json_encode($url, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT).');</script>';
} else {
    if ($errorMessage !== '') print '<div class="error">'.dol_escape_htmltag($errorMessage).'</div>';
    print '<p>'.$langs->trans('RestoTransferChoose').'</p>';
    print '<form method="post" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'">';
    print '<input type="hidden" name="token" value="'.newToken().'">';
    print '<input type="hidden" name="action" value="transfer">';
    print '<input type="hidden" name="invoiceid" value="'.$invoiceId.'">';
    print '<input type="hidden" name="source" value="'.$source.'">';
    print '<label for="destination">'.$langs->trans('RestoTransferDestination').'</label> ';
    print '<select id="destination" name="destination" required><option value="">'.$langs->trans('Select').'</option>';
    $available = 0;
    foreach ($tables as $table) {
        if ((int) $table->rowid === $source) continue;
        $occupied = (bool) $table->occupied;
        if (!$occupied) $available++;
        $label = $table->label.' — '.$langs->trans('Floor').' '.$table->floor.($occupied ? ' ('.$langs->trans('RestoTransferOccupied').')' : '');
        print '<option value="'.((int) $table->rowid).'"'.($occupied ? ' disabled' : '').((int) $table->rowid === $destination ? ' selected' : '').'>'.dol_escape_htmltag($label).'</option>';
    }
    print '</select><p><button class="button" type="submit"'.(!$available ? ' disabled' : '').'>'.$langs->trans('RestoTransferConfirm').'</button></p></form>';
    if (!$available) print '<p>'.$langs->trans('RestoTransferNoFreeTables').'</p>';
}
print '</div></body></html>';
$db->close();
