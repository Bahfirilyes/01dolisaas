<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (PHP_SAPI!=='cli') { http_response_code(403); exit; }
require_once dirname(__DIR__).'/class/zeroonerestoclosing.class.php';
function closingCheck($v,$m) { if (!$v) throw new RuntimeException($m); }
closingCheck(ZeroOneRestoClosing::quantity('')===null,'Blank must be uncounted');
closingCheck(ZeroOneRestoClosing::quantity('0')===0.0,'Zero must be a real count');
closingCheck(ZeroOneRestoClosing::quantity('1 234,125')===1234.125,'French quantity');
closingCheck(ZeroOneRestoClosing::quantity('0.000001')===0.000001,'Six decimals');
foreach(array('-1','1e3','1.1234567','1000000000','NaN',array()) as $bad) {
    try { ZeroOneRestoClosing::quantity($bad); throw new Exception('Expected invalid quantity'); }
    catch (RuntimeException $e) { closingCheck($e->getMessage()==='RestoClosingInvalidQuantity','Expected input error'); }
}
$consumed=(object)array('count_mode'=>'consumed'); $legacy=(object)array('count_mode'=>'remaining');
$line=(object)array('expected_qty'=>10,'counted_qty'=>3.5);
closingCheck(ZeroOneRestoClosing::delta($consumed,$line)===-3.5,'Consumed quantity is removed from stock');
closingCheck(ZeroOneRestoClosing::delta($legacy,$line)===-6.5,'Legacy sheet aligns stock on the remaining count');
closingCheck(ZeroOneRestoClosing::delta($consumed,(object)array('expected_qty'=>2,'counted_qty'=>0))==0,'Zero consumption leaves stock unchanged');
closingCheck(!ZeroOneRestoClosing::consumedMode((object)array()),'Sheets without mode are legacy remaining counts');
echo "PASS: consumed versus legacy remaining mode\n";
echo "PASS: remaining quantities, blank versus zero, decimals and invalid input\n";
