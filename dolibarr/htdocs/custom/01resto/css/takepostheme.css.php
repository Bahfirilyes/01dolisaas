<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
/**
 * 01Resto themes for TakePOS: "pizzeria" (below: tomato red, basil green, cream) and "modern" (takepostheme-modern.css).
 * Loaded on every page through module_parts['css'] but only outputs rules when the option is enabled,
 * and every rule targets TakePOS-only elements. Selectors are prefixed with "html body" and use !important
 * so that they win over TakePOS's own "colorful" theme.
 */
if (!defined('NOREQUIREMENU')) define('NOREQUIREMENU', 1);
if (!defined('NOREQUIREHTML')) define('NOREQUIREHTML', 1);
if (!defined('NOREQUIREAJAX')) define('NOREQUIREAJAX', 1);
if (!defined('NOTOKENRENEWAL')) define('NOTOKENRENEWAL', 1);
if (!defined('NOREQUIRESOC')) define('NOREQUIRESOC', 1);
if (!defined('NOREQUIRETRAN')) define('NOREQUIRETRAN', 1);
if (!defined('NOLOGIN')) define('NOLOGIN', 1);
require_once dirname(__DIR__, 3).'/main.inc.php';
top_httphead('text/css');
header('Cache-Control: no-cache');
require_once dirname(__DIR__).'/class/zeroonerestosetup.class.php';
$theme = isModEnabled('01resto') ? ZeroOneRestoSetup::posTheme() : '';
if ($theme === 'modern') {
    include __DIR__.'/takepostheme-modern.css';
    exit;
}
if ($theme !== 'pizzeria') {
    print '/* 01Resto TakePOS theme: standard */';
    exit;
}
?>
/* ===== 01Resto - TakePOS theme "Pizzeria" ===== */
:root {
	--resto-tomato: #c62828;
	--resto-tomato-dark: #8e1b1b;
	--resto-basil: #2e7d32;
	--resto-basil-dark: #1b5e20;
	--resto-cream: #fffaf0;
	--resto-dough: #f6ead6;
	--resto-crust: #e6d2b0;
	--resto-brown: #4e342e;
}

/* Page background */
html body.bodytakepos, html body.bodytakepos .container {
	background: var(--resto-dough) !important;
}

/* Top bar */
html body.bodytakepos .header, html body.bodytakepos .topnav {
	background: linear-gradient(90deg, var(--resto-tomato-dark), var(--resto-tomato)) !important;
}
html body.bodytakepos .topnav a, html body.bodytakepos .topnav .login_block_other a, html body.bodytakepos .topnav span {
	color: #fff !important;
}
html body.bodytakepos .topnav input[type="text"] {
	background: var(--resto-cream) !important;
	color: var(--resto-brown) !important;
	border-radius: 18px !important;
	border: 0 !important;
}

/* Ticket */
html body.bodytakepos .div1 {
	background: var(--resto-cream) !important;
	border: 1px solid var(--resto-crust) !important;
	border-radius: 14px !important;
	box-shadow: 0 2px 6px rgba(78, 52, 46, .12) !important;
}
html body.bodytakepos .div1 table.postablelines, html body.bodytakepos .div1 table.postablelines tr, html body.bodytakepos .div1 table.postablelines td {
	background: transparent !important;
	color: var(--resto-brown) !important;
}
html body.bodytakepos .div1 table.postablelines tr.liste_titre td, html body.bodytakepos .div1 table.postablelines tr.liste_titre th {
	background: var(--resto-dough) !important;
}
html body.bodytakepos tr.selected, html body.bodytakepos tr.selected td {
	background-color: #ffe0b2 !important;
	color: var(--resto-brown) !important;
	font-weight: 600;
}
/* Lines already sent to the kitchen (TakePOS adds class "order"): basil green */
html body.bodytakepos .div1 table.postablelines tr.order td {
	color: var(--resto-basil) !important;
}
html body.bodytakepos .div1 table.postablelines tr.order td:first-child {
	box-shadow: inset 4px 0 0 var(--resto-basil);
}

/* Keypad: digits in basil green, function keys darker, clear in brown, delete in tomato */
html body button.calcbutton, html body button.calcbutton2, html body button.calcbutton3, html body.bodytakepos button.actionbutton,
html body button.productbutton {
	border-radius: 12px !important;
	border: 0 !important;
	box-shadow: 0 2px 0 rgba(0, 0, 0, .15) !important;
	transition: filter .1s, transform .05s;
}
html body button.calcbutton {
	background: var(--resto-basil) !important;
	color: #fff !important;
}
html body button.calcbutton.poscolorblue {
	background: var(--resto-basil-dark) !important;
	color: #fff !important;
}
html body button.calcbutton2 {
	background: var(--resto-brown) !important;
	color: #fff !important;
}
html body button.calcbutton2.poscolordelete, html body button.poscolordelete {
	background: var(--resto-tomato) !important;
	color: #fff !important;
}
html body button.poscolordelete .fa-trash, html body.bodytakepos .fa-trash {
	color: #fff !important;
}

/* Action buttons */
html body.bodytakepos button.actionbutton {
	background: var(--resto-tomato) !important;
	color: #fff !important;
}
html body.bodytakepos button.actionbutton .opacitymedium {
	color: #ffe0b2 !important;
	opacity: 1 !important;
}

html body button.calcbutton:hover, html body button.calcbutton2:hover, html body.bodytakepos button.actionbutton:hover {
	filter: brightness(1.08);
}
html body button.calcbutton:active, html body button.calcbutton2:active, html body.bodytakepos button.actionbutton:active {
	transform: translateY(1px);
	box-shadow: none !important;
}

/* Categories and products: cream cards with rounded corners */
html body.bodytakepos div.wrapper, html body.bodytakepos div.wrapper2 {
	background: var(--resto-cream) !important;
	border: 1px solid var(--resto-crust) !important;
	border-radius: 14px !important;
	box-shadow: 0 1px 4px rgba(78, 52, 46, .10) !important;
}
html body.bodytakepos div.wrapper {
	border-bottom: 4px solid var(--resto-basil) !important;
}
html body.bodytakepos div.wrapper2 {
	border-bottom: 4px solid var(--resto-tomato) !important;
}
html body.bodytakepos div.description, html body.bodytakepos div.description_content {
	color: var(--resto-brown) !important;
	font-weight: 600;
}
html body.bodytakepos div.catwatermark {
	background: var(--resto-basil) !important;
	color: #fff !important;
	border-radius: 6px !important;
}
html body.bodytakepos .div4, html body.bodytakepos .div5 {
	background: transparent !important;
}

/* Empty slots (TakePOS adds "divempty"): no card, no accent, no hover */
html body.bodytakepos div.wrapper.divempty, html body.bodytakepos div.wrapper2.divempty {
	background: transparent !important;
	border: 1px dashed var(--resto-crust) !important;
	box-shadow: none !important;
	cursor: default;
}
