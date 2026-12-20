<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require dirname(__DIR__).'/class/zeroonerestocash.class.php';
function cashCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
$parent=(object) ['id'=>1,'fk_parent_line'=>0,'qty'=>2,'product_label'=>'Pizza','desc'=>'NOTE-HIDDEN','ref'=>'REF-HIDDEN','total_ttc'=>900.00,'multicurrency_total_ttc'=>9];
$child=(object) ['id'=>2,'fk_parent_line'=>1,'qty'=>1,'product_label'=>'gouda','desc'=>'gouda','ref'=>'SUP-REF-HIDDEN','total_ttc'=>100.00,'multicurrency_total_ttc'=>1];
$format=static function(float $amount): string { return number_format($amount,2,'.',''); };
$text=ZeroOneRestoCash::build([$child,$parent],1000,$format);
cashCheck(strpos($text,'2 x Pizza')<strpos($text,'+ 1 x gouda'),'Grouping independent of row order');
cashCheck(strpos($text,'900.00')!==false && strpos($text,'100.00')!==false,'Gross line amounts');
cashCheck(substr_count($text,'Total')===1 && strpos($text,'1000.00')!==false,'One total');
foreach(['REF-HIDDEN','NOTE-HIDDEN','TVA','TTC','HT'] as $bad){cashCheck(strpos($text,$bad)===false,'Unexpected '.$bad);}
cashCheck(strpos(ZeroOneRestoCash::build([$parent,$child],10,$format,true),'10.00')!==false,'Multicurrency');
$child->fk_parent_line=999;
cashCheck(strpos(ZeroOneRestoCash::build([$child],100,$format),'gouda')!==false,'Orphan kept');
$withHeader=ZeroOneRestoCash::build([$parent,$child],1000,$format,false,32,['Qté x Article','Prix']);
$rows=explode("\n",$withHeader);
cashCheck(strpos($rows[0],'Qté x Article')===0 && substr($rows[0],-4)==='Prix' && mb_strwidth($rows[0],'UTF-8')===32,'Header row aligned');
cashCheck($rows[1]===str_repeat('-',32) && strpos($rows[2],'2 x Pizza')===0,'Header above the lines');
cashCheck(strpos($text,'Prix')===false,'No header by default');
echo "PASS: header row, grouped supplements, names only, quantities, gross discounted amounts, one total, multicurrency, orphan\n";
