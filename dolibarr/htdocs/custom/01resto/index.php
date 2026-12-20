<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
require_once dirname(__DIR__,2).'/main.inc.php';
if (!isModEnabled('01resto') || !empty($user->socid)) accessforbidden();
if (getDolGlobalInt('ZEROONERESTO_DASHBOARD',1) && $user->hasRight('01resto','stats','read')) {
    header('Location: '.dol_buildpath('/01resto/dashboard.php',1).'?mainmenu=01resto&leftmenu=dashboard'); exit;
}
if (isModEnabled('stock') && getDolGlobalInt('ZEROONERESTO_SERVICE_CLOSING',1) && $user->hasRight('01resto','closing','read') && $user->hasRight('stock','lire')) {
    header('Location: '.dol_buildpath('/01resto/serviceclosing.php',1).'?mainmenu=01resto&leftmenu=serviceclosing'); exit;
}
accessforbidden();
