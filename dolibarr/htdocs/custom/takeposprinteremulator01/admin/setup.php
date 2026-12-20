<?php

declare(strict_types=1);

define('CSRFCHECK_WITH_TOKEN', 1);
require '../../../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once dirname(__DIR__).'/lib/bootstrap.lib.php';
require_once dirname(__DIR__).'/class/EscposRenderer.php';
/** @var Conf $conf @var DoliDB $db @var User $user @var Translate $langs */
'@phan-var-force Conf $conf';
'@phan-var-force DoliDB $db';
'@phan-var-force User $user';
'@phan-var-force Translate $langs';
if (!$user->admin || !isModEnabled('takeposprinteremulator01')) { accessforbidden(); }
$langs->load('takeposprinteremulator01@takeposprinteremulator01');
$labels = ['cash' => 'TpeCash', 'kitchen' => 'TpeKitchen', 'waiter' => 'TpeWaiter'];
$tab = GETPOST('tab', 'aZ09');
if (!isset($labels[$tab])) { $tab = 'cash'; }
$settings = tpeSettings();
$emulator = new Emulator(DOL_DATA_ROOT, (int) $conf->entity, $settings);
$action = GETPOST('action', 'aZ09');
/* Actions */
if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	$port = GETPOSTINT('port');
	$name = trim(GETPOST('printername', 'alphanohtml'));
	$others = array_column(array_diff_key($settings, [$tab => true]), 'port');
	if ($port < 1024 || $port > 65535 || in_array($port, $others, true) || $name === '' || mb_strlen($name) > 80) {
		setEventMessages($langs->trans('TpeInvalid'), null, 'errors');
	} else {
		$db->begin();
		$a = dolibarr_set_const($db, 'TPE01_'.strtoupper($tab).'_PORT', (string) $port, 'chaine', 0, '', $conf->entity);
		$b = dolibarr_set_const($db, 'TPE01_'.strtoupper($tab).'_NAME', $name, 'chaine', 0, '', $conf->entity);
		if ($a > 0 && $b > 0) { $db->commit(); $emulator->log('configuration saved destination='.$tab); header('Location: setup.php?tab='.$tab); exit; }
		$db->rollback(); $emulator->log('configuration failed', 'ERROR'); setEventMessages($langs->trans('Error'), null, 'errors');
	}
}
$files = $emulator->jobs($tab);
$id = GETPOST('job', 'aZ09');
$selected = '';
foreach ($files as $file) { if (pathinfo($file, PATHINFO_FILENAME) === $id) { $selected = $file; break; } }
if (GETPOSTINT('download') && $selected) {
	header('Content-Type: application/octet-stream'); header('X-Content-Type-Options: nosniff');
	header('Content-Disposition: attachment; filename="receipt.bin"'); header('Cache-Control: no-store');
	readfile($selected); exit;
}
$heartbeat = @json_decode((string) @file_get_contents($emulator->root.'/heartbeat.json'), true);
$running = is_array($heartbeat) && time() - ($heartbeat['time'] ?? 0) < 5;
$restart = $running && ($heartbeat['settings'] ?? []) !== $settings;
if ($action === 'displaypoll') {
	header('Content-Type: application/json'); header('Cache-Control: no-store');
	echo json_encode(['latest' => $files ? basename($files[0]) : '', 'running' => $running, 'restart' => $restart]); exit;
}
/* Views */
llxHeader('', $langs->trans('TpeTitle'));
print load_fiche_titre($langs->trans('TpeTitle'));
$head = [];
foreach ($labels as $key => $label) { $head[] = ['setup.php?tab='.$key, $langs->trans($label), $key]; }
print dol_get_fiche_head($head, $tab, '', -1);
print '<p>'.dol_escape_htmltag($langs->trans('TpeIntro')).'</p>';
print '<p id="tpe-status">'.dol_escape_htmltag($langs->trans($running ? 'TpeRunning' : 'TpeStopped')).($restart ? ' — '.dol_escape_htmltag($langs->trans('TpeRestart')) : '').'</p>';
print '<form method="post" action="setup.php?tab='.$tab.'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="save">';
print '<label>'.dol_escape_htmltag($langs->trans('TpeName')).' <input name="printername" maxlength="80" required value="'.dol_escape_htmltag($settings[$tab]['name']).'"></label> ';
print '<label>TCP <input type="number" name="port" min="1024" max="65535" required value="'.$settings[$tab]['port'].'"></label> ';
print '<button class="button" type="submit">'.$langs->trans('Save').'</button></form>';
print '<p><strong>127.0.0.1:'.$settings[$tab]['port'].'</strong> — ESC/POS — XP-Q80K — 80 mm</p>';
print '<p>'.dol_escape_htmltag($langs->trans('TpeNative')).' <a href="'.DOL_URL_ROOT.'/admin/receiptprinter.php">'.$langs->trans('TpePrinters').'</a> · <a href="'.DOL_URL_ROOT.'/takepos/admin/terminal.php">TakePOS</a></p>';
print '<p>'.dol_escape_htmltag($langs->trans('TpeLauncher')).' <code>scripts/start-linux.sh '.((int) $conf->entity).'</code> / <code>scripts/start-windows.bat '.((int) $conf->entity).'</code></p>';
print '<p>'.dol_escape_htmltag($langs->trans('TpeLimits')).'</p>';
print '<div class="tpe-columns"><div><h3>'.$langs->trans('TpeHistory').'</h3>';
foreach ($files as $file) {
	$key = pathinfo($file, PATHINFO_FILENAME);
	print '<p><a href="?tab='.$tab.'&job='.urlencode($key).'">'.dol_escape_htmltag(dol_print_date((int) filemtime($file), 'dayhourlog')).' ('.filesize($file).' B)</a></p>';
}
print '</div><div id="tpe-preview">';
if (!$selected && !$id && $files) { $selected = $files[0]; }
if ($selected) {
	$data = (string) file_get_contents($selected);
	$rendered = (new EscposRenderer())->render($data);
	print '<div class="tpe-paper">'.$rendered['html'].'</div>';
	if ($rendered['warnings']) { print '<p class="warning">'.dol_escape_htmltag($langs->trans('TpeUnsupported')).' '.dol_escape_htmltag(implode(', ', $rendered['warnings'])).'</p>'; }
	print '<p><a href="?tab='.$tab.'&job='.urlencode(pathinfo($selected, PATHINFO_FILENAME)).'&download=1">'.$langs->trans('TpeDownload').'</a></p>';
	print '<details><summary>'.$langs->trans('TpeHex').'</summary><pre class="tpe-hex">'.chunk_split(bin2hex($data), 64, "\n").'</pre></details>';
} else { print '<p>'.$langs->trans('TpeEmpty').'</p>'; }
print '</div></div>';
print '<link rel="stylesheet" href="../css/emulator.css">';
print '<div id="tpe-poll" data-latest="'.dol_escape_htmltag($files ? basename($files[0]) : '').'" data-running="'.($running ? '1' : '0').'" data-restart="'.($restart ? '1' : '0').'"></div><script src="../js/emulator.js"></script>';
print dol_get_fiche_end();
llxFooter();
