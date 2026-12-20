<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
// Run with: php tests/supplement_test.php. No Dolibarr database is used.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once dirname(__DIR__).'/class/zeroonerestosupplement.class.php';
function supplementCheck($value, $message) { if (!$value) { throw new RuntimeException($message); } }
$cats = array(
	array('id' => 1, 'fk_parent' => 0), array('id' => 3, 'fk_parent' => 0),
	array('id' => 8, 'fk_parent' => 3), array('id' => 9, 'fk_parent' => 3),
	array('id' => 10, 'fk_parent' => 9), array('id' => 11, 'fk_parent' => 1),
	array('id' => 20, 'fk_parent' => 21), array('id' => 21, 'fk_parent' => 20),
);
$ids = array_keys(ZeroOneRestoSupplement::descendants($cats, 3));
sort($ids);
supplementCheck($ids === array(8, 9, 10), 'Sub-categories at every level, root and foreign trees excluded');
supplementCheck(ZeroOneRestoSupplement::descendants($cats, 0) === array(), 'No root, no tree');
supplementCheck(array_keys(ZeroOneRestoSupplement::descendants($cats, 20)) === array(21), 'Cycles bounded');
echo "PASS: supplement sub-categories, nested levels, foreign trees, cycles\n";
