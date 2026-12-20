<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
define('NOREQUIREMENU', 1);
define('NOREQUIREHTML', 1);
define('NOREQUIREAJAX', 1);
define('NOTOKENRENEWAL', 1);
require_once dirname(__DIR__, 3).'/main.inc.php';
top_httphead('application/javascript', 1);
if (!isModEnabled('01resto') || !isModEnabled('takepos') || (!getDolGlobalInt('ZEROONERESTO_TABLE_TRANSFER') && !getDolGlobalInt('ZEROONERESTO_COUNTER_TO_TABLE')) || !getDolGlobalInt('TAKEPOS_BAR_RESTAURANT') || !$user->hasRight('takepos', 'run')) exit;
$langs->load('01resto@01resto');
$messages = array();
foreach (array('RestoMoveThisOrder','RestoMovePickOnMap','RestoTransferDestinationBusy','RestoTransferInvalid','RestoTransferFailed','Cancel','RestoMovingOrder','RestoMoveSelectedTable','RestoMoveOpenOrder','RestoMoveSelectedHelp','RestoMoveLoading','RestoMoveClose') as $key) $messages[$key] = $langs->transnoentities($key);
$config = array('url' => dol_buildpath('/01resto/tabletransfer.php', 1), 'posUrl' => DOL_URL_ROOT.'/takepos/index.php', 'terminal' => (string) ($_SESSION['takeposterminal'] ?? ''), 'tableTransfer' => (bool) getDolGlobalInt('ZEROONERESTO_TABLE_TRANSFER'), 'counterToTable' => (bool) getDolGlobalInt('ZEROONERESTO_COUNTER_TO_TABLE'), 'doubleClickOpen' => (bool) getDolGlobalInt('ZEROONERESTO_TABLE_DOUBLECLICK', 1), 'token' => currentToken(), 'messages' => $messages);
print 'window.restoTableTransfer = '.json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT).';' . "\n";
readfile(__DIR__.'/tabletransfer.js');
