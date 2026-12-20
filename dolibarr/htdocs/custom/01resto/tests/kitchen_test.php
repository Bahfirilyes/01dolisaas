<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require dirname(__DIR__).'/class/zeroonerestokitchen.class.php';
function kitchenCheck(bool $value, string $message): void { if (!$value) { throw new RuntimeException($message); } }
function kitchenLine(int $id, int $parent, string $name, string $note, int $status): object {
	return (object) ['id' => $id, 'fk_parent_line' => $parent, 'product_label' => $name, 'desc' => $note, 'special_code' => $status, 'qty' => 1, 'ref' => 'REF-MUST-NOT-PRINT', 'total_ttc' => 9876.54];
}
$labels=['title'=>'BON CUISINE','table'=>'Table : 2','user'=>'Utilisateur PdV : Amine','date'=>'19/11/2026 12:35','note'=>'Note :','context'=>'Pour :','orphan'=>'Supplement'];
$lines=[kitchenLine(1,0,'4 Fromage','mi-cuite',2),kitchenLine(2,1,'gouda','gouda',0),kitchenLine(3,0,'Marguerite','Marguerite',2),kitchenLine(4,3,'gouda','',2),kitchenLine(5,0,'OLD-ALREADY-SENT','',4),kitchenLine(6,0,'OTHER-PRINTER','',3)];
$text=ZeroOneRestoKitchen::build($lines,2,$labels);
kitchenCheck(strpos($text,"1 x 4 Fromage\n  Note : mi-cuite\n  + 1 x gouda")!==false,'Group note and supplement');
kitchenCheck(substr_count($text,'gouda')===2,'Each supplement appears once');
kitchenCheck(substr_count($text,'Marguerite')===1,'No label/description duplicate');
foreach (['REF-MUST-NOT-PRINT','9876','OLD-ALREADY-SENT','OTHER-PRINTER','TVA','TTC','\\r\\n'] as $unexpected) { kitchenCheck(strpos($text,$unexpected)===false,'Unexpected '.$unexpected); }
kitchenCheck(strpos($text,'Utilisateur PdV : Amine')!==false,'Current POS user');
$lines[0]->special_code=4;
$lines[1]->special_code=2;
$text=ZeroOneRestoKitchen::build($lines,2,$labels);
kitchenCheck(strpos($text,'Pour : 4 Fromage')!==false,'Previously sent parent shown as context');
kitchenCheck(strpos($text,'mi-cuite')===false,'Old parent note not repeated');
$cycle=[kitchenLine(1,2,'A','',2),kitchenLine(2,1,'B','',2)];
kitchenCheck(strlen(ZeroOneRestoKitchen::build($cycle,2,$labels))<1000,'Cycle bounded');
kitchenCheck(ZeroOneRestoKitchen::plain("<b>cuite</b>\x1b@")==='cuite@','Control bytes removed');
echo "PASS: grouping, notes, quantities, POS user, no refs/prices, destinations, already-sent lines, cycles, controls\n";
