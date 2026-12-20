<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
require_once dirname(__DIR__, 3).'/main.inc.php';
require_once dirname(__DIR__).'/class/zeroonerestoofflinemenu.class.php';
if (!$user->admin || !isModEnabled('01resto') || !getDolGlobalInt('ZEROONERESTO_QR_OFFLINE')) accessforbidden();
$langs->loadLangs(array('admin', '01resto@01resto'));
$action = GETPOST('action', 'aZ09');
if (in_array($action, array('generate', 'download'), true) && $_SERVER['REQUEST_METHOD'] !== 'POST') accessforbidden();
$text = '';
$qr = null;
$errorMessage = '';
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $text = GETPOST('menutext', 'restricthtml');
        // Menu is plain text; never encode markup from an editor.
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
    } else {
        $buyer = new Societe($db);
        $terminal = !empty($_SESSION['takeposterminal']) ? $_SESSION['takeposterminal'] : '1';
        if ($buyer->fetch(getDolGlobalInt('CASHDESK_ID_THIRDPARTY'.$terminal)) <= 0) throw new RuntimeException('RestoQrCatalogError');
        $text = ZeroOneRestoOfflineMenu::catalogText($db, $mysoc, $buyer, $conf->currency);
    }
    $qr = ZeroOneRestoOfflineMenu::encode($text);
    $text = $qr['text'];
} catch (RuntimeException $error) {
    $errorMessage = $langs->trans($error->getMessage());
}
if ($action === 'download' && $qr !== null) {
    top_httphead('image/png', 1);
    header('Content-Disposition: attachment; filename="01resto-menu-hors-connexion.png"');
    header('X-Content-Type-Options: nosniff');
    print $qr['png'];
    $db->close();
    exit;
}
llxHeader('', $langs->trans('RestoQrTitle'));
$back = '<a href="'.dol_buildpath('/01resto/admin/setup.php', 1).'">'.$langs->trans('RestoSetupTitle').'</a>';
print load_fiche_titre($langs->trans('RestoQrTitle'), $back, 'qrcode');
print '<p>'.$langs->trans('RestoQrExplain').'</p>';
if ($errorMessage !== '') print '<div class="error">'.$errorMessage.'</div>';
print '<div class="resto-qr-editor" style="display:flex;gap:24px;flex-wrap:wrap;align-items:flex-start">';
print '<form method="post" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'" style="flex:1;min-width:260px">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<label for="menutext"><strong>'.$langs->trans('RestoQrText').'</strong></label><br>';
print '<textarea id="menutext" name="menutext" rows="18" class="centpercent" style="box-sizing:border-box;white-space:pre-wrap">'.dol_escape_htmltag($text, 0, 1).'</textarea>';
print '<p>'.$langs->trans('RestoQrBudget', ZeroOneRestoOfflineMenu::MAX_BYTES).'</p>';
print '<p><button class="button" name="action" value="generate" type="submit">'.$langs->trans('RestoQrGenerate').'</button> ';
print '<button class="button" name="action" value="download" type="submit">'.$langs->trans('RestoQrDownload').'</button></p>';
print '<p><a href="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'">'.$langs->trans('RestoQrReload').'</a></p>';
print '</form>';
if ($qr !== null) {
    print '<div style="flex:1;min-width:260px;text-align:center">';
    print '<div class="resto-qr-print"><h2>'.dol_escape_htmltag($mysoc->name).'</h2>';
    print '<h3>'.$langs->trans('RestoQrScan').'</h3>';
    print '<img alt="'.dol_escape_htmltag($langs->transnoentities('RestoQrTitle')).'" src="data:image/png;base64,'.base64_encode($qr['png']).'" style="width:100%;max-width:480px;image-rendering:pixelated">';
    print '<p>'.$langs->trans('RestoQrOfflineCaption').'</p></div>';
    print '<p><button class="button" type="button" onclick="window.print()">'.$langs->trans('Print').'</button></p>';
    print '<p class="opacitymedium">'.$langs->trans('RestoQrSnapshot').'</p></div>';
}
print '</div>';
print '<style>@media print {body * {visibility:hidden!important} .resto-qr-print,.resto-qr-print * {visibility:visible!important} .resto-qr-print {position:absolute;left:0;top:0;width:100%;text-align:center} .resto-qr-print img {width:120mm!important;max-width:100%!important}}</style>';
llxFooter();
$db->close();
