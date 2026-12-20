<?php
/*
 * 01Solutions : connexion à usage unique depuis l'admin central (« Ouvrir son espace »).
 * Le gestionnaire écrit <instance>/sso.json (empreinte du jeton, identifiant, expiration 2 min).
 * Fichier copié par « php artisan dolisaas:code » : ne pas modifier à la main.
 */
if (!defined('NOLOGIN')) {
	define('NOLOGIN', '1');
}
if (!defined('NOCSRFCHECK')) {
	define('NOCSRFCHECK', '1');
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', '1');
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}
require '../../main.inc.php';

$dolisaas_file = $dolisaas_instance_dir.'/sso.json';
$dolisaas_token = (string) GETPOST('t', 'aZ09');
$dolisaas_data = is_file($dolisaas_file) ? json_decode((string) file_get_contents($dolisaas_file), true) : null;

$dolisaas_ok = is_array($dolisaas_data) && $dolisaas_token !== ''
	&& hash_equals((string) $dolisaas_data['hash'], hash('sha256', $dolisaas_token))
	&& time() <= (int) $dolisaas_data['expires'];
if ($dolisaas_ok || (is_array($dolisaas_data) && time() > (int) $dolisaas_data['expires'])) {
	@unlink($dolisaas_file); // usage unique
}
if (!$dolisaas_ok) {
	http_response_code(403);
	print '<!DOCTYPE html><meta charset="utf-8"><p style="font:16px system-ui;margin:40px;text-align:center">Lien de connexion expiré ou déjà utilisé. Relancez « Ouvrir son espace » depuis l\'admin 01Solutions.</p>';
	exit;
}

$_SESSION['dol_login'] = (string) $dolisaas_data['login'];
$_SESSION['dol_entity'] = 1;
$_SESSION['dol_logindate'] = dol_now();
$_SESSION['dol_authmode'] = 'dolibarr';
header('Location: '.DOL_URL_ROOT.'/index.php');
exit;
