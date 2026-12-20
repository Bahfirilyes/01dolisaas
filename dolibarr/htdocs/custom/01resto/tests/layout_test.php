<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
define('DOL_DOCUMENT_ROOT', dirname(__DIR__, 3));
require_once dirname(__DIR__).'/class/actions_01resto.class.php';
$mobilePage = null;
function GETPOST($name, $type) { global $mobilePage; return $mobilePage; }
function layoutCheck($value, $message) { if (!$value) throw new RuntimeException($message); }
$hooks=(object) array('contextarray'=>array('main','takeposinvoice'));
$actions=new Actions01resto(null);
$object=null; $action='';
foreach (array(null, '') as $mobilePage) {
    $_SESSION['basiclayout']=1;
    $actions->doActions(array(),$object,$action,$hooks);
    layoutCheck($_SESSION['basiclayout']===0,'Normal cashier must clear stale public layout');
}
echo "PASS: normal cashier clears stale mobile flag, including absent mobilepage\n";
foreach (array('invoice','products','cats','places') as $mobilePage) {
    $_SESSION['basiclayout']=1;
    $actions->doActions(array(),$object,$action,$hooks);
    layoutCheck($_SESSION['basiclayout']===1,'Explicit mobile page must be preserved');
}
$mobilePage=null;
$hooks->contextarray=array('takeposfrontend');
$_SESSION['basiclayout']=1;
$actions->doActions(array(),$object,$action,$hooks);
layoutCheck($_SESSION['basiclayout']===1,'Unrelated hook context must be untouched');
$hooks->contextarray=array('takeposinvoice');
define('INCLUDE_PHONEPAGE_FROM_PUBLIC_PAGE',1);
$actions->doActions(array(),$object,$action,$hooks);
layoutCheck($_SESSION['basiclayout']===1,'Public auto-order must retain its layout');
echo "PASS: mobile pages, public ordering and unrelated contexts preserved\n";
